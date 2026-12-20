<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer;

use Flarum\Database\AbstractModel;

/**
 * A ledger row: a member started (or moved) a discussion into a rule's tags.
 *
 * @property int $id
 * @property int $user_id
 * @property int $rule_id
 * @property int|null $discussion_id
 * @property bool $paid
 * @property \Carbon\Carbon $created_at
 */
class Start extends AbstractModel
{
    protected $table = 'pacer_starts';

    protected $casts = [
        'id' => 'integer',
        'user_id' => 'integer',
        'rule_id' => 'integer',
        'discussion_id' => 'integer',
        'paid' => 'boolean',
        'created_at' => 'datetime',
    ];
}
