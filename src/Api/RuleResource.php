<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Api;

use ErnestDefoe\Pacer\Job\BackfillRule;
use ErnestDefoe\Pacer\Rule;
use ErnestDefoe\Pacer\Rules;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Database\Eloquent\Builder;
use Tobyz\JsonApiServer\Context as BaseContext;

/**
 * The `pacer-rules` type, administrators only.
 *
 * GET    /api/pacer-rules       every rule, with its tag
 * POST   /api/pacer-rules       {tagId, includeChildren, max, periodHours, groupLimits}
 * PATCH  /api/pacer-rules/{id}  the same, except the tag
 * DELETE /api/pacer-rules/{id}
 *
 * @extends AbstractDatabaseResource<Rule>
 */
class RuleResource extends AbstractDatabaseResource
{
    public const MAX_DISCUSSIONS = 1000;

    public const MAX_PERIOD_HOURS = 8760;

    public function __construct(
        private readonly Rules $rules,
        private readonly TranslatorInterface $translator,
        private readonly Queue $queue,
    ) {
    }

    public function type(): string
    {
        return 'pacer-rules';
    }

    public function model(): string
    {
        return Rule::class;
    }

    /** @param Builder<Rule> $query */
    public function scope(Builder $query, BaseContext $context): void
    {
        $query->orderBy('id');
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()->authenticated()->admin()->defaultInclude(['tag']),
            Endpoint\Create::make()->authenticated()->admin()->defaultInclude(['tag']),
            Endpoint\Update::make()->authenticated()->admin()->defaultInclude(['tag']),
            Endpoint\Delete::make()->authenticated()->admin(),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Integer::make('tagId')
                ->property('tag_id')
                ->requiredOnCreate()
                ->writableOnCreate()
                ->rule('exists:tags,id')
                ->rule('unique:pacer_rules,tag_id'),
            Schema\Boolean::make('includeChildren')
                ->property('include_children')
                ->writable(),
            Schema\Integer::make('max')
                ->property('max_discussions')
                ->requiredOnCreate()
                ->writable()
                ->min(0)
                ->max(self::MAX_DISCUSSIONS),
            Schema\Integer::make('periodHours')
                ->property('period_hours')
                ->requiredOnCreate()
                ->writable()
                ->min(1)
                ->max(self::MAX_PERIOD_HOURS),
            Schema\Arr::make('groupLimits')
                ->writable()
                ->get(fn (Rule $rule): array => $rule->group_limits ?? [])
                ->set(function (Rule $rule, mixed $value): void {
                    $rule->group_limits = $this->groupLimits($value);
                }),
            Schema\Relationship\ToOne::make('tag')
                ->type('tags')
                ->includable(),
        ];
    }

    /** @param Context $context */
    public function created(object $model, BaseContext $context): ?object
    {
        $this->queue->push(new BackfillRule($model->id));
        $this->rules->forget();

        return $model;
    }

    /** @param Context $context */
    public function updated(object $model, BaseContext $context): ?object
    {
        $this->rules->forget();

        // Wider than before (its child tags, or a longer window, a group's included): count what it
        // now covers too. The job skips discussions already in the ledger.
        $before = $model->getPrevious();
        $longestBefore = Rule::longestHours(
            is_numeric($before['period_hours'] ?? null) ? (int) $before['period_hours'] : $model->period_hours,
            array_key_exists('group_limits', $before) ? $before['group_limits'] : $model->group_limits
        );
        if (($model->wasChanged('include_children') && $model->include_children)
            || Rule::longestHours($model->period_hours, $model->group_limits) > $longestBefore) {
            $this->queue->push(new BackfillRule($model->id));
        }

        return $model;
    }

    /** @param Context $context */
    public function deleted(object $model, BaseContext $context): void
    {
        $this->rules->forget();
    }

    /** @return list<array{groupId: int, max: int|null, periodHours: int}> */
    private function groupLimits(mixed $value): array
    {
        if ($value === null) {
            return [];
        }
        if (! is_array($value) || count($value) > 50) {
            throw new ValidationException(['groupLimits' => $this->translator->trans('ernestdefoe-pacer.api.invalid_group_limits')]);
        }

        $out = [];
        foreach ($value as $row) {
            $group = is_array($row) ? ($row['groupId'] ?? null) : null;
            $max = is_array($row) ? ($row['max'] ?? null) : null;
            $period = is_array($row) ? ($row['periodHours'] ?? null) : null;

            // Whole numbers only: is_numeric would let '1.5' or '1e3' through.
            if (! is_int($group) || $group < 1
                || ($max !== null && (! is_int($max) || $max < 0 || $max > self::MAX_DISCUSSIONS))
                || ! is_int($period) || $period < 1 || $period > self::MAX_PERIOD_HOURS) {
                throw new ValidationException(['groupLimits' => $this->translator->trans('ernestdefoe-pacer.api.invalid_group_limits')]);
            }

            $out[$group] = ['groupId' => $group, 'max' => $max, 'periodHours' => $period];
        }

        return array_values($out);
    }
}
