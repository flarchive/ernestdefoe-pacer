<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer;

use Carbon\Carbon;
use ErnestDefoe\Pacer\Credits\CreditBank;
use Flarum\Foundation\ValidationException;
use Flarum\Group\Group;
use Flarum\Locale\TranslatorInterface;
use Flarum\User\User;

/**
 * The one place that decides whether a member may start (or move) a discussion into ruled tags.
 *
 * A member's limit for a rule is the rule's own, or the most generous of the overrides for the
 * groups they are in. Only their own unpaid starts inside the rolling window count; hidden and
 * deleted discussions keep their ledger row, so they count too.
 *
 * @phpstan-type RuleRow array{id: int, tagId: int, tagName: string, tagIds: list<int>, max: int, periodHours: int, groups: list<array{groupId: int, max: int|null, periodHours: int}>}
 * @phpstan-type Status array{rule: RuleRow, max: int, periodHours: int, used: int, nextAt: Carbon|null, credits: int, pass: bool}
 */
class Limiter
{
    public function __construct(
        private readonly Rules $rules,
        private readonly CreditBank $bank,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function bypasses(User $actor): bool
    {
        return $actor->hasPermission('ernestdefoe-pacer.bypass');
    }

    /**
     * The rules covering any of these tags.
     *
     * @param list<int> $tagIds
     * @return list<RuleRow>
     */
    public function rulesFor(array $tagIds): array
    {
        return array_values(array_filter(
            $this->rules->all(),
            fn (array $rule): bool => array_intersect($rule['tagIds'], $tagIds) !== []
        ));
    }

    /**
     * This member's limit under a rule, or null when one of their groups has none.
     *
     * @param RuleRow $rule
     * @return array{max: int, periodHours: int}|null
     */
    public function limitFor(User $actor, array $rule): ?array
    {
        $groupIds = array_map('intval', $actor->groups->pluck('id')->all());
        if ($actor->is_email_confirmed) {
            $groupIds[] = Group::MEMBER_ID;
        }

        $best = ['max' => $rule['max'], 'periodHours' => max(1, $rule['periodHours'])];
        foreach ($rule['groups'] as $override) {
            if (! in_array((int) $override['groupId'], $groupIds, true)) {
                continue;
            }
            if ($override['max'] === null) {
                return null;
            }
            $candidate = ['max' => (int) $override['max'], 'periodHours' => max(1, (int) $override['periodHours'])];
            if ($this->moreGenerous($candidate, $best)) {
                $best = $candidate;
            }
        }

        return $best;
    }

    /**
     * Where this member stands under each rule that limits them. One query for all of them.
     *
     * @param list<RuleRow> $rules
     * @return list<Status>
     */
    public function status(User $actor, array $rules): array
    {
        $limited = [];
        foreach ($rules as $rule) {
            $limit = $this->limitFor($actor, $rule);
            if ($limit !== null) {
                $limited[] = [$rule, $limit];
            }
        }
        if ($limited === []) {
            return [];
        }

        $now = Carbon::now();
        $longest = max(array_map(fn (array $pair): int => $pair[1]['periodHours'], $limited));

        /** @var array<int, list<Carbon>> $starts rule id => free starts, oldest first */
        $starts = [];
        foreach (Start::query()
            ->where('user_id', $actor->id)
            ->where('paid', false)
            ->whereIn('rule_id', array_map(fn (array $pair): int => $pair[0]['id'], $limited))
            ->where('created_at', '>', $now->copy()->subHours($longest))
            ->orderBy('created_at')
            ->get(['rule_id', 'created_at']) as $start) {
            $starts[$start->rule_id][] = $start->created_at;
        }

        $out = [];
        foreach ($limited as [$rule, $limit]) {
            $since = $now->copy()->subHours($limit['periodHours']);
            $inWindow = array_values(array_filter($starts[$rule['id']] ?? [], fn (Carbon $at): bool => $at->gt($since)));
            $used = count($inWindow);

            // At the limit, a slot opens when the oldest start that keeps them there leaves the window.
            // A limit of 0 never opens (only a credit or a pass gets in).
            $nextAt = $limit['max'] > 0 && $used >= $limit['max']
                ? $inWindow[$used - $limit['max']]->copy()->addHours($limit['periodHours'])
                : null;

            $out[] = ['rule' => $rule, 'max' => $limit['max'], 'periodHours' => $limit['periodHours'], 'used' => $used, 'nextAt' => $nextAt, 'credits' => 0, 'pass' => false];
        }

        return $this->withCredits($actor, $out);
    }

    /**
     * What they hold to post past the limit, for the rules where they are at it: one ask for all.
     *
     * @param list<Status> $statuses
     * @return list<Status>
     */
    private function withCredits(User $actor, array $statuses): array
    {
        $tagIds = [];
        foreach ($statuses as $status) {
            if ($status['used'] >= $status['max']) {
                array_push($tagIds, ...$status['rule']['tagIds']);
            }
        }
        if ($tagIds === []) {
            return $statuses;
        }

        $held = $this->bank->holding($actor, array_values(array_unique($tagIds)));
        foreach ($statuses as $i => $status) {
            if ($status['used'] < $status['max']) {
                continue;
            }
            foreach ($status['rule']['tagIds'] as $tagId) {
                $statuses[$i]['credits'] += $held[$tagId]['credits'] ?? 0;
                $statuses[$i]['pass'] = $statuses[$i]['pass'] || ($held[$tagId]['pass'] ?? false);
            }
        }

        return $statuses;
    }

    /**
     * May this member put a discussion into these tags now? Throws a 422 when not.
     *
     * @param list<int> $tagIds the tags it is entering (on a move: only the new ones)
     * @return list<array{ruleId: int, paid: bool, spend: list<int>}> what to record; spend = the
     *         tags to spend a credit for once the discussion is saved (empty for free or a pass)
     */
    public function check(User $actor, array $tagIds, bool $useCredit): array
    {
        if ($this->bypasses($actor)) {
            return [];
        }

        $rules = $this->rulesFor($tagIds);
        if ($rules === []) {
            return [];
        }

        $byRule = [];
        foreach ($this->status($actor, $rules) as $status) {
            $byRule[$status['rule']['id']] = $status;
        }

        $plan = [];
        foreach ($rules as $rule) {
            $status = $byRule[$rule['id']] ?? null;
            if ($status === null || $status['used'] < $status['max']) {
                $plan[] = ['ruleId' => $rule['id'], 'paid' => false, 'spend' => []];
                continue;
            }
            if ($status['pass']) {
                $plan[] = ['ruleId' => $rule['id'], 'paid' => true, 'spend' => []];
                continue;
            }
            if ($useCredit && $status['credits'] > 0) {
                $plan[] = ['ruleId' => $rule['id'], 'paid' => true, 'spend' => $rule['tagIds']];
                continue;
            }

            throw new ValidationException([], ['tags' => $this->refusal($status)]);
        }

        return $plan;
    }

    /** @param Status $status */
    public function refusal(array $status): string
    {
        $tag = $status['rule']['tagName'];

        $message = $status['nextAt'] === null
            ? $this->translator->trans('ernestdefoe-pacer.api.not_allowed', ['tag' => $tag])
            : $this->translator->trans('ernestdefoe-pacer.api.wait', ['tag' => $tag, 'time' => $this->until($status['nextAt'])]);

        if ($status['credits'] > 0) {
            $message .= ' '.$this->translator->trans('ernestdefoe-pacer.api.use_credit', ['count' => $status['credits']]);
        }

        return $message;
    }

    /** "in 2 days", "in 5 hours", "in 12 minutes": rounded up, so it is never too early. */
    private function until(Carbon $at): string
    {
        $minutes = max(1, (int) ceil(Carbon::now()->diffInSeconds($at, false) / 60));

        if ($minutes >= 2 * 24 * 60) {
            return $this->translator->trans('ernestdefoe-pacer.lib.in_days', ['count' => (int) ceil($minutes / 1440)]);
        }
        if ($minutes >= 120) {
            return $this->translator->trans('ernestdefoe-pacer.lib.in_hours', ['count' => (int) ceil($minutes / 60)]);
        }

        return $this->translator->trans('ernestdefoe-pacer.lib.in_minutes', ['count' => $minutes]);
    }

    /**
     * More discussions per hour wins; at the same rate, the larger allowance (more at once).
     *
     * @param array{max: int, periodHours: int} $a
     * @param array{max: int, periodHours: int} $b
     */
    private function moreGenerous(array $a, array $b): bool
    {
        $rateA = $a['max'] * $b['periodHours'];
        $rateB = $b['max'] * $a['periodHours'];

        return $rateA > $rateB || ($rateA === $rateB && $a['max'] > $b['max']);
    }
}
