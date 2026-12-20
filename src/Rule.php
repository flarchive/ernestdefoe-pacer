<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer;

use Flarum\Database\AbstractModel;
use Flarum\Tags\Tag;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How many new discussions a member may start in a tag (and, if set, its child tags) in a
 * rolling window. group_limits overrides it for groups; the most generous one a member has wins.
 *
 * @property int $id
 * @property int $tag_id
 * @property bool $include_children
 * @property int $max_discussions
 * @property int $period_hours
 * @property list<array{groupId: int, max: int|null, periodHours: int}>|null $group_limits
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property Tag|null $tag
 */
class Rule extends AbstractModel
{
    protected $table = 'pacer_rules';

    public $timestamps = true;

    protected $casts = [
        'id' => 'integer',
        'tag_id' => 'integer',
        'include_children' => 'boolean',
        'max_discussions' => 'integer',
        'period_hours' => 'integer',
        'group_limits' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * The longest window this rule counts over: its own, or a group's if that is longer. Backfill and
     * pruning go this far back, or a group with a longer window would see old starts as fresh.
     *
     * @param mixed $groups group_limits, decoded or as stored (a JSON string)
     */
    public static function longestHours(int $periodHours, mixed $groups): int
    {
        if (is_string($groups)) {
            $groups = json_decode($groups, true);
        }
        $longest = $periodHours;
        foreach (is_array($groups) ? $groups : [] as $group) {
            if (is_array($group) && is_numeric($group['periodHours'] ?? null)) {
                $longest = max($longest, (int) $group['periodHours']);
            }
        }

        return $longest;
    }

    /** @return BelongsTo<Tag, $this> */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }
}
