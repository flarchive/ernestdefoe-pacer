<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Api;

use ErnestDefoe\Pacer\Credits\CreditBank;
use ErnestDefoe\Pacer\Limiter;
use ErnestDefoe\Pacer\Rules;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractResource;
use Flarum\Api\Resource\Contracts\Findable;
use Flarum\Api\Schema;
use Flarum\Tags\Tag;
use Flarum\User\User;
use stdClass;
use Tobyz\JsonApiServer\Context as BaseContext;

/**
 * GET /api/pacer-allowances: where the signed-in member stands in every limited tag. The
 * composer asks when a discussion is being written, so no page load pays for it.
 *
 * @extends AbstractResource<object>
 */
class AllowanceResource extends AbstractResource implements Findable
{
    public function __construct(
        private readonly Limiter $limiter,
        private readonly Rules $rules,
        private readonly CreditBank $bank,
    ) {
    }

    public function type(): string
    {
        return 'pacer-allowances';
    }

    public function getId(object $model, BaseContext $context): string
    {
        return '1';
    }

    public function id(BaseContext $context): ?string
    {
        return '1';
    }

    public function find(string $id, BaseContext $context): ?object
    {
        return new stdClass();
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Show::make()
                ->route('GET', '/')
                ->authenticated(),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Arr::make('limits')
                ->get(fn (object $model, Context $context): array => $this->limits($context)),
            Schema\Str::make('storeUrl')
                ->nullable()
                ->get(fn (): ?string => $this->bank->storeUrl()),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function limits(Context $context): array
    {
        $actor = $context->getActor();
        if ($this->limiter->bypasses($actor)) {
            return [];
        }

        return array_map(fn (array $status): array => [
            'tagId' => $status['rule']['tagId'],
            'tagIds' => $status['rule']['tagIds'],
            'tagName' => $status['rule']['tagName'],
            'max' => $status['max'],
            'periodHours' => $status['periodHours'],
            'used' => $status['used'],
            'nextAt' => $status['nextAt']?->toIso8601String(),
            'credits' => $status['credits'],
            'pass' => $status['pass'],
        ], $this->limiter->status($actor, $this->visibleRules($actor)));
    }

    /**
     * Only rules on tags this member can see, and only the child tags they can see: a restricted
     * tag's name and limits are nobody else's business. One query.
     *
     * @return list<array{id: int, tagId: int, tagName: string, tagIds: list<int>, max: int, periodHours: int, groups: list<array{groupId: int, max: int|null, periodHours: int}>}>
     */
    private function visibleRules(User $actor): array
    {
        $rules = $this->rules->all();
        if ($rules === []) {
            return [];
        }

        $visible = array_map('intval', Tag::whereVisibleTo($actor)->whereIn('id', $this->rules->tagIds())->pluck('id')->all());

        $out = [];
        foreach ($rules as $rule) {
            if (in_array($rule['tagId'], $visible, true)) {
                $rule['tagIds'] = array_values(array_intersect($rule['tagIds'], $visible));
                $out[] = $rule;
            }
        }

        return $out;
    }
}
