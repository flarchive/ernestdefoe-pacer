<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Api;

use ErnestDefoe\Pacer\Pending;
use Flarum\Api\Schema;
use Flarum\Discussion\Discussion;

/**
 * pacerUseCredit: sent by the composer when a member at their limit chooses to spend a credit.
 * Kept for this request in Pending, where Listener\CheckTags reads it; never stored or shown.
 */
class DiscussionFields
{
    public function __construct(private readonly Pending $pending)
    {
    }

    /** @return list<Schema\Boolean> */
    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('pacerUseCredit')
                ->writable()
                ->visible(false)
                ->set(fn (Discussion $discussion, mixed $value) => $this->pending->wantCredit($discussion, $value === true)),
        ];
    }
}
