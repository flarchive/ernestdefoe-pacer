<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer;

use Flarum\Discussion\Discussion;
use Illuminate\Contracts\Cache\Lock;
use WeakMap;

/**
 * Within one request, for a discussion being saved: whether the member chose to spend a credit,
 * then (between "allowed" and "saved") the credits to spend once it is really there, and the
 * member's lock.
 */
class Pending
{
    /** @var WeakMap<Discussion, array{spend: list<list<int>>, lock: Lock|null}> */
    private WeakMap $items;

    /** @var WeakMap<Discussion, bool> the member chose to spend a credit (Api\DiscussionFields) */
    private WeakMap $creditWanted;

    public function __construct()
    {
        $this->items = new WeakMap();
        $this->creditWanted = new WeakMap();
    }

    public function wantCredit(Discussion $discussion, bool $want): void
    {
        $this->creditWanted[$discussion] = $want;
    }

    public function wantsCredit(Discussion $discussion): bool
    {
        return $this->creditWanted[$discussion] ?? false;
    }

    /** @param list<list<int>> $spend one entry per credit, each the tags it may be spent for */
    public function put(Discussion $discussion, array $spend, ?Lock $lock): void
    {
        $this->items[$discussion] = ['spend' => $spend, 'lock' => $lock];
    }

    /** @return array{spend: list<list<int>>, lock: Lock|null}|null */
    public function pull(Discussion $discussion): ?array
    {
        $item = $this->items[$discussion] ?? null;
        unset($this->items[$discussion]);

        return $item;
    }
}
