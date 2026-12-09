<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Tests\unit;

use ErnestDefoe\Pacer\Credits\NoCredits;
use ErnestDefoe\Pacer\Limiter;
use ErnestDefoe\Pacer\Rules;
use Flarum\Group\Group;
use Flarum\Locale\TranslatorInterface;
use Flarum\User\User;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Which limit a member gets: the rule's own, or the most generous of their groups' overrides. */
class LimiterTest extends TestCase
{
    private function limiter(): Limiter
    {
        return new Limiter(new Rules(new Repository(new ArrayStore())), new NoCredits(), $this->createStub(TranslatorInterface::class));
    }

    /** @param list<int> $groupIds */
    private function member(array $groupIds, bool $confirmed = true): User
    {
        $user = new User();
        $user->is_email_confirmed = $confirmed;
        $user->setRelation('groups', new Collection(array_map(function (int $id): Group {
            $group = new Group();
            $group->id = $id;

            return $group;
        }, $groupIds)));

        return $user;
    }

    /**
     * @param list<array{groupId: int, max: int|null, periodHours: int}> $groups
     * @return array{id: int, tagId: int, tagName: string, tagIds: list<int>, max: int, periodHours: int, groups: list<array{groupId: int, max: int|null, periodHours: int}>}
     */
    private function rule(array $groups): array
    {
        return ['id' => 1, 'tagId' => 2, 'tagName' => 'Buy/Sell/Trade', 'tagIds' => [2], 'max' => 1, 'periodHours' => 72, 'groups' => $groups];
    }

    #[Test]
    public function the_rule_applies_without_a_matching_override(): void
    {
        $this->assertSame(['max' => 1, 'periodHours' => 72], $this->limiter()->limitFor($this->member([]), $this->rule([['groupId' => 5, 'max' => 9, 'periodHours' => 1]])));
    }

    #[Test]
    public function the_most_generous_override_wins(): void
    {
        $rule = $this->rule([
            ['groupId' => 5, 'max' => 2, 'periodHours' => 24],
            ['groupId' => 6, 'max' => 10, 'periodHours' => 168],
            ['groupId' => Group::MEMBER_ID, 'max' => 1, 'periodHours' => 24],
        ]);

        $this->assertSame(['max' => 2, 'periodHours' => 24], $this->limiter()->limitFor($this->member([5, 6]), $rule), '2 a day beats 10 a week');
        $this->assertSame(['max' => 1, 'periodHours' => 24], $this->limiter()->limitFor($this->member([]), $rule), 'Members, from a confirmed email');
        $this->assertSame(['max' => 1, 'periodHours' => 72], $this->limiter()->limitFor($this->member([], false), $rule), 'Not a member yet');
    }

    #[Test]
    public function the_same_rate_prefers_more_at_once_and_a_stricter_override_is_ignored(): void
    {
        $rule = $this->rule([['groupId' => 5, 'max' => 3, 'periodHours' => 216], ['groupId' => 6, 'max' => 1, 'periodHours' => 720]]);

        $this->assertSame(['max' => 3, 'periodHours' => 216], $this->limiter()->limitFor($this->member([5]), $rule));
        $this->assertSame(['max' => 1, 'periodHours' => 72], $this->limiter()->limitFor($this->member([6]), $rule), 'Stricter than the rule: the rule stands');
    }

    #[Test]
    public function no_limit_wins_outright(): void
    {
        $this->assertNull($this->limiter()->limitFor($this->member([5]), $this->rule([['groupId' => 5, 'max' => null, 'periodHours' => 1]])));
    }
}
