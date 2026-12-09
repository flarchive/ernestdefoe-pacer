<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Job;

use Carbon\Carbon;
use ErnestDefoe\Pacer\Rule;
use ErnestDefoe\Pacer\Start;
use Flarum\Discussion\Discussion;
use Flarum\Queue\AbstractJob;
use Flarum\Tags\Tag;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * A new rule starts from what members already posted in its window, so turning it on does not
 * hand everyone a fresh allowance. It looks back over the longest window, a group's included.
 * Queued: one INSERT … SELECT over up to a year of discussions.
 */
class BackfillRule extends AbstractJob
{
    public function __construct(private readonly int $ruleId)
    {
        parent::__construct();
    }

    public function handle(): void
    {
        $rule = Rule::query()->find($this->ruleId);
        if ($rule === null) {
            return;
        }

        $tagIds = [$rule->tag_id];
        if ($rule->include_children) {
            $tagIds = [...$tagIds, ...array_map('intval', Tag::query()->where('parent_id', $rule->tag_id)->pluck('id')->all())];
        }

        $source = Discussion::query()
            ->whereNotNull('user_id')
            ->where('created_at', '>', Carbon::now()->subHours(Rule::longestHours($rule->period_hours, $rule->group_limits)))
            ->whereExists(fn (QueryBuilder $query) => $query->select('discussion_tag.discussion_id')
                ->from('discussion_tag')
                ->whereColumn('discussion_tag.discussion_id', 'discussions.id')
                ->whereIn('discussion_tag.tag_id', $tagIds))
            // Posted after the rule was saved, before this job ran: already in the ledger.
            ->whereNotExists(fn (QueryBuilder $query) => $query->select('pacer_starts.id')
                ->from('pacer_starts')
                ->whereColumn('pacer_starts.discussion_id', 'discussions.id')
                ->where('pacer_starts.rule_id', $rule->id))
            ->toBase()
            // The rule id is the same in every row: a bound value, the only raw part. `paid` is left to
            // its column default (false): a bound boolean is an integer to PostgreSQL under emulated prepares.
            ->select(['user_id'])
            ->selectRaw('? as rule_id', [$rule->id])
            ->addSelect(['id', 'created_at']);

        Start::query()->insertUsing(['user_id', 'rule_id', 'discussion_id', 'created_at'], $source);
    }
}
