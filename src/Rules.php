<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer;

use Flarum\Tags\Tag;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Every rule with the tag ids it covers, cached until a rule or a tag changes (an hour at most,
 * in case a tag moved under another without an event we hear).
 */
class Rules
{
    private const KEY = 'ernestdefoe-pacer.rules';

    /** @var list<array{id: int, tagId: int, tagName: string, tagIds: list<int>, max: int, periodHours: int, groups: list<array{groupId: int, max: int|null, periodHours: int}>}>|null */
    private ?array $rules = null;

    public function __construct(private readonly Cache $cache)
    {
    }

    /** @return list<array{id: int, tagId: int, tagName: string, tagIds: list<int>, max: int, periodHours: int, groups: list<array{groupId: int, max: int|null, periodHours: int}>}> */
    public function all(): array
    {
        if ($this->rules !== null) {
            return $this->rules;
        }

        /** @var list<array{id: int, tagId: int, tagName: string, tagIds: list<int>, max: int, periodHours: int, groups: list<array{groupId: int, max: int|null, periodHours: int}>}> $rules */
        $rules = $this->cache->remember(self::KEY, 3600, fn (): array => $this->load());

        return $this->rules = $rules;
    }

    /**
     * Every tag some rule covers.
     *
     * @return list<int>
     */
    public function tagIds(): array
    {
        $ids = [];
        foreach ($this->all() as $rule) {
            array_push($ids, ...$rule['tagIds']);
        }

        return array_values(array_unique($ids));
    }

    public function forget(): void
    {
        $this->rules = null;
        $this->cache->forget(self::KEY);
    }

    /** @return list<array{id: int, tagId: int, tagName: string, tagIds: list<int>, max: int, periodHours: int, groups: list<array{groupId: int, max: int|null, periodHours: int}>}> */
    private function load(): array
    {
        $rules = Rule::query()->with('tag:id,name')->orderBy('id')->get();
        if ($rules->isEmpty()) {
            return [];
        }

        // Children of every rule's tag, in one query.
        $children = [];
        $parents = $rules->where('include_children', true)->pluck('tag_id')->all();
        if ($parents !== []) {
            foreach (Tag::query()->whereIn('parent_id', $parents)->orderBy('id')->get(['id', 'parent_id']) as $tag) {
                $children[(int) $tag->parent_id][] = (int) $tag->id;
            }
        }

        $out = [];
        foreach ($rules as $rule) {
            $out[] = [
                'id' => $rule->id,
                'tagId' => $rule->tag_id,
                'tagName' => (string) $rule->tag?->name,
                'tagIds' => [$rule->tag_id, ...($rule->include_children ? ($children[$rule->tag_id] ?? []) : [])],
                'max' => $rule->max_discussions,
                'periodHours' => $rule->period_hours,
                'groups' => array_values($rule->group_limits ?? []),
            ];
        }

        return $out;
    }
}
