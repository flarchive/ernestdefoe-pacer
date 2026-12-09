<?php

declare(strict_types=1);

/*
 * Pacer for Flarum 2: a per-tag limit on new discussions.
 *
 * An administrator sets, per tag, how many new discussions a member may start there in a rolling
 * window (Api\RuleResource), with more generous limits for chosen groups. Listener\CheckTags
 * refuses a start or a move over the limit with a 422 and writes the ledger (pacer_starts); the
 * composer asks Api\AllowanceResource where the member stands before they write.
 *
 * With Kiosk, a member over the limit can spend a "Posting in a tag" credit (spent only once the
 * discussion is saved, Listener\SettleStart), and a posting pass covers them.
 *
 * String literals only below, never one of our class constants read at load time: it would
 * autoload during boot and fatal every request while a deploy swaps composer's autoload map.
 */

use ErnestDefoe\Pacer\Api\AllowanceResource;
use ErnestDefoe\Pacer\Api\DiscussionFields;
use ErnestDefoe\Pacer\Api\RuleResource;
use ErnestDefoe\Pacer\Console\PruneCommand;
use ErnestDefoe\Pacer\Kiosk\KioskServiceProvider;
use ErnestDefoe\Pacer\Kiosk\MeteredTags;
use ErnestDefoe\Pacer\Listener\CheckTags;
use ErnestDefoe\Pacer\Listener\ForgetRules;
use ErnestDefoe\Pacer\Listener\SettleStart;
use ErnestDefoe\Pacer\PacerServiceProvider;
use Flarum\Api\Resource\DiscussionResource;
use Flarum\Discussion\Event\Saving;
use Flarum\Discussion\Event\Started;
use Flarum\Extend;
use Flarum\Tags\Event\DiscussionWasTagged;
use Illuminate\Console\Scheduling\Event;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->css(__DIR__.'/less/forum.less'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/less/admin.less'),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\ServiceProvider())
        ->register(PacerServiceProvider::class),

    new Extend\ApiResource(RuleResource::class),
    new Extend\ApiResource(AllowanceResource::class),

    (new Extend\ApiResource(DiscussionResource::class))
        ->fields(DiscussionFields::class),

    (new Extend\Event())
        ->listen(Saving::class, CheckTags::class)
        ->listen(Started::class, SettleStart::class)
        ->listen(DiscussionWasTagged::class, SettleStart::class)
        ->listen(\Flarum\Tags\Event\Creating::class, ForgetRules::class)
        ->listen(\Flarum\Tags\Event\Saving::class, ForgetRules::class)
        ->listen(\Flarum\Tags\Event\Deleting::class, ForgetRules::class),

    // Daily: ledger rows older than every window are dropped.
    (new Extend\Console())
        ->command(PruneCommand::class)
        ->schedule(PruneCommand::class, function (Event $event): void {
            $event->daily()->withoutOverlapping();
        }),

    // Kiosk: listing credits and posting passes let a member past the limit. Its tags with a rule
    // are "metered": Kiosk leaves them to us instead of locking them or charging every post.
    (new Extend\Conditional())
        ->whenExtensionEnabled('ernestdefoe-kiosk', fn (): array => [
            (new Extend\ServiceProvider())->register(KioskServiceProvider::class),
            new \ErnestDefoe\Kiosk\Extend\MeteredPosting(MeteredTags::class),
        ]),
];
