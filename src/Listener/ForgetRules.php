<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Listener;

use ErnestDefoe\Pacer\Rules;
use Flarum\Tags\Event\Creating;
use Flarum\Tags\Event\Deleting;
use Flarum\Tags\Event\Saving;

/**
 * A tag is being saved or deleted: which tags a rule covers may change. The cached list is dropped
 * once the change is written, so a request in between cannot cache the old list again.
 */
class ForgetRules
{
    public function __construct(private readonly Rules $rules)
    {
    }

    public function handle(Creating|Saving|Deleting $event): void
    {
        $forget = fn () => $this->rules->forget();
        $event instanceof Deleting ? $event->tag->afterDelete($forget) : $event->tag->afterSave($forget);
    }
}
