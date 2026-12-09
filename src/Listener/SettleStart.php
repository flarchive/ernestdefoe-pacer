<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Listener;

use ErnestDefoe\Pacer\Credits\CreditBank;
use ErnestDefoe\Pacer\Pending;
use Flarum\Discussion\Event\Started;
use Flarum\Tags\Event\DiscussionWasTagged;
use Psr\Log\LoggerInterface;

/**
 * The discussion is saved (its first post too): now spend the credits it used, and let the
 * member's next request in.
 */
class SettleStart
{
    public function __construct(
        private readonly Pending $pending,
        private readonly CreditBank $bank,
        private readonly LoggerInterface $log,
    ) {
    }

    public function handle(Started|DiscussionWasTagged $event): void
    {
        $item = $this->pending->pull($event->discussion);
        if ($item === null) {
            return;
        }

        $actor = $event->actor;

        try {
            if ($actor === null) {
                return;
            }
            foreach ($item['spend'] as $tagIds) {
                if (! $this->bank->spend($actor, $tagIds)) {
                    // Only possible if the credit went between the check and now (refunded, say).
                    $this->log->warning('[ernestdefoe/pacer] no credit left to spend for discussion '.$event->discussion->id.' by user '.$actor->id);
                }
            }
        } finally {
            $item['lock']?->release();
        }
    }
}
