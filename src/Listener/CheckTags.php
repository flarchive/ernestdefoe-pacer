<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Listener;

use Carbon\Carbon;
use ErnestDefoe\Pacer\Limiter;
use ErnestDefoe\Pacer\Pending;
use ErnestDefoe\Pacer\Start;
use Flarum\Discussion\Discussion;
use Flarum\Discussion\Event\Saving;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Arr;

/**
 * Before a discussion is started in, or moved by its author into, tags with a rule: refuse it
 * with a 422 when the member is at their limit (unless they asked to use a credit and hold
 * one), and write the ledger rows as it is saved.
 *
 * A member's own requests are serialised by a short lock, so two tabs posting at once cannot
 * both take the last slot. Moves by anyone but the author are neither checked nor counted.
 */
class CheckTags
{
    public function __construct(
        private readonly Limiter $limiter,
        private readonly Pending $pending,
        private readonly Cache $cache,
        private readonly TranslatorInterface $translator,
        private readonly ConnectionInterface $db,
    ) {
    }

    public function handle(Saving $event): void
    {
        $discussion = $event->discussion;
        $actor = $event->actor;
        $tagData = Arr::get($event->data, 'relationships.tags.data');

        if (! is_array($tagData) || $actor->isGuest() || $this->limiter->bypasses($actor)) {
            return;
        }
        if ($discussion->exists && (int) $discussion->user_id !== (int) $actor->id) {
            return;
        }

        $tagIds = $this->entering($discussion, $tagData);
        if ($tagIds === [] || $this->limiter->rulesFor($tagIds) === []) {
            return;
        }

        $lock = $this->lock((int) $actor->id);

        try {
            $plan = $this->limiter->check($actor, $tagIds, $this->pending->wantsCredit($discussion));
        } catch (ValidationException $e) {
            $lock?->release();

            throw $e;
        }

        $this->pending->put($discussion, array_values(array_filter(array_column($plan, 'spend'))), $lock);

        $userId = (int) $actor->id;
        $discussion->afterSave(function (Discussion $saved) use ($plan, $userId): void {
            $now = Carbon::now();
            Start::query()->insert(array_map(fn (array $step): array => [
                'user_id' => $userId,
                'rule_id' => $step['ruleId'],
                'discussion_id' => $saved->id,
                'paid' => $step['paid'],
                'created_at' => $now,
            ], $plan));
        });
    }

    /**
     * The tags this save puts the discussion into: all of them when starting, the new ones when moving.
     *
     * @param array<mixed> $tagData
     * @return list<int>
     */
    private function entering(Discussion $discussion, array $tagData): array
    {
        $ids = [];
        foreach ($tagData as $item) {
            if (is_array($item) && is_numeric($item['id'] ?? null)) {
                $ids[] = (int) $item['id'];
            }
        }

        if ($discussion->exists && $ids !== []) {
            $old = array_map('intval', $this->db->table('discussion_tag')->where('discussion_id', $discussion->id)->pluck('tag_id')->all());
            $ids = array_diff($ids, $old);
        }

        return array_values(array_unique($ids));
    }

    /**
     * Held until the discussion is saved (SettleStart releases it). If the save fails after this
     * point (an invalid first post), it lapses by itself in five seconds.
     */
    private function lock(int $userId): ?\Illuminate\Contracts\Cache\Lock
    {
        $store = $this->cache->getStore();
        if (! $store instanceof LockProvider) {
            return null;
        }

        $lock = $store->lock('ernestdefoe-pacer.user.'.$userId, 5);
        if ($lock->get() !== true) {
            throw new ValidationException([], ['tags' => $this->translator->trans('ernestdefoe-pacer.api.busy')]);
        }

        return $lock;
    }
}
