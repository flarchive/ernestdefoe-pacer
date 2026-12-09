<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\Pacer\Tests\integration\PacerTestCase;
use PHPUnit\Framework\Attributes\Test;

class LimitTest extends PacerTestCase
{
    #[Test]
    public function one_every_three_days_refuses_the_second_with_a_clear_422(): void
    {
        $this->rule(self::BST, 1, 72);

        $this->assertSame(201, $this->start(self::MEMBER, [self::BST, self::SELLING])->getStatusCode());

        $second = $this->start(self::MEMBER, [self::BST, self::BUYING], 'Another');
        $this->assertSame(422, $second->getStatusCode());
        // The test forum's catalogue has no extension strings: the key says which message it is.
        $this->assertSame('ernestdefoe-pacer.api.wait', $this->error($second));

        $this->assertSame(201, $this->start(self::MEMBER, [self::GENERAL], 'Elsewhere')->getStatusCode(), 'Other tags are untouched');
        $this->assertSame(201, $this->start(self::VIP, [self::BST], 'Someone else')->getStatusCode(), 'Each member has their own count');
    }

    #[Test]
    public function the_window_rolls(): void
    {
        $this->rule(self::BST, 2, 24);
        $this->assertSame(201, $this->start(self::MEMBER, [self::BST], 'One')->getStatusCode());
        $this->assertSame(201, $this->start(self::MEMBER, [self::BST], 'Two')->getStatusCode());
        $this->assertSame(422, $this->start(self::MEMBER, [self::BST], 'Three')->getStatusCode());

        // The oldest leaves the window: one slot opens.
        $first = $this->database()->table('pacer_starts')->orderBy('id')->value('id');
        $this->database()->table('pacer_starts')->where('id', $first)->update(['created_at' => Carbon::now()->subHours(25)]);
        $this->assertSame(201, $this->start(self::MEMBER, [self::BST], 'Three')->getStatusCode());
        $this->assertSame(422, $this->start(self::MEMBER, [self::BST], 'Four')->getStatusCode());
    }

    #[Test]
    public function child_tags_count_only_when_the_rule_includes_them(): void
    {
        $this->rule(self::BST, 1, 72, false);
        $this->rule(self::SELLING, 1, 72, false);

        // Selling is a child of BST, so a discussion there is in both: both rules count it.
        $this->assertSame(201, $this->start(self::MEMBER, [self::BST, self::SELLING])->getStatusCode());
        $this->assertSame(2, $this->database()->table('pacer_starts')->count());
        $this->assertSame(422, $this->start(self::MEMBER, [self::BST, self::BUYING], 'Buying')->getStatusCode(), 'BST counts its own');
    }

    #[Test]
    public function deleting_or_hiding_the_thread_does_not_give_the_slot_back(): void
    {
        $this->rule(self::BST, 1, 72);
        $id = $this->json($this->start(self::MEMBER, [self::BST]))['data']['id'];

        $this->assertSame(204, $this->api('DELETE', '/discussions/'.$id, 1)->getStatusCode());
        $this->assertSame(0, $this->database()->table('discussions')->where('id', $id)->count());
        $this->assertSame(1, $this->database()->table('pacer_starts')->count(), 'The ledger row outlives it');
        $this->assertSame(422, $this->start(self::MEMBER, [self::BST], 'Reposted')->getStatusCode());
    }

    #[Test]
    public function moving_a_discussion_into_the_tag_is_checked_and_counted(): void
    {
        $this->rule(self::BST, 1, 72);
        $this->assertSame(201, $this->start(self::MEMBER, [self::BST])->getStatusCode());
        $id = $this->json($this->start(self::MEMBER, [self::GENERAL], 'Sneaky'))['data']['id'];

        $move = fn (int $as): int => $this->api('PATCH', '/discussions/'.$id, $as, [
            'type' => 'discussions', 'id' => (string) $id,
            'relationships' => ['tags' => ['data' => [['type' => 'tags', 'id' => (string) self::BST]]]],
        ])->getStatusCode();

        $this->assertSame(422, $move(self::MEMBER), 'The author moving it in is starting one there');
        $this->assertSame(200, $move(self::MOD), 'A moderator moving it is not limited');
        $this->assertSame(1, $this->database()->table('pacer_starts')->count(), "The moderator's move is not counted against the member");
    }

    #[Test]
    public function the_most_generous_group_limit_wins_and_staff_are_never_limited(): void
    {
        $this->rule(self::BST, 1, 72, true, [
            ['groupId' => self::VIP_GROUP, 'max' => 3, 'periodHours' => 72],
            ['groupId' => 3, 'max' => 1, 'periodHours' => 24], // Members: 1 a day beats 1 every 3 days
        ]);

        $this->assertSame(201, $this->start(self::MEMBER, [self::BST])->getStatusCode());
        $this->database()->table('pacer_starts')->update(['created_at' => Carbon::now()->subHours(25)]);
        $this->assertSame(201, $this->start(self::MEMBER, [self::BST], 'Next day')->getStatusCode(), 'The members override (1/day) is more generous than 1 every 3 days');

        foreach (['Bike', 'Lamp', 'Desk'] as $title) {
            $r = $this->start(self::VIP, [self::BST], $title);
            $this->assertSame(201, $r->getStatusCode(), (string) $r->getBody());
        }
        $this->assertSame(422, $this->start(self::VIP, [self::BST], 'Sofa')->getStatusCode());

        foreach (['Bike', 'Lamp'] as $title) {
            $this->assertSame(201, $this->start(self::MOD, [self::BST], $title)->getStatusCode(), 'Moderators have the bypass permission');
            $this->assertSame(201, $this->start(1, [self::BST], $title)->getStatusCode(), 'Administrators always bypass');
        }
        $this->assertSame(3, $this->database()->table('pacer_starts')->where('user_id', self::VIP)->count());
        $this->assertSame(0, $this->database()->table('pacer_starts')->whereIn('user_id', [1, self::MOD])->count());
    }

    #[Test]
    public function a_group_with_no_limit_is_free(): void
    {
        $this->rule(self::BST, 0, 72, true, [['groupId' => self::VIP_GROUP, 'max' => null, 'periodHours' => 1]]);

        $refused = $this->start(self::MEMBER, [self::BST]);
        $this->assertSame(422, $refused->getStatusCode());
        $this->assertSame('ernestdefoe-pacer.api.not_allowed', $this->error($refused));

        foreach (['Bike', 'Lamp', 'Desk'] as $title) {
            $r = $this->start(self::VIP, [self::BST], $title);
            $this->assertSame(201, $r->getStatusCode(), (string) $r->getBody());
        }
    }

    #[Test]
    public function a_new_rule_counts_what_was_already_posted_in_its_window(): void
    {
        $this->assertSame(201, $this->start(self::MEMBER, [self::BST, self::SELLING], 'Before the rule')->getStatusCode());
        $this->assertSame(201, $this->start(self::MEMBER, [self::GENERAL], 'Not in it')->getStatusCode());

        $this->rule(self::BST, 1, 72);

        $this->assertSame(1, $this->database()->table('pacer_starts')->count());
        $this->assertSame(422, $this->start(self::MEMBER, [self::BST], 'After')->getStatusCode());
    }

    #[Test]
    public function the_backfill_query_needs_no_typed_bindings(): void
    {
        // Under emulated prepares PostgreSQL sees bound values as typed literals: a bound false (sent
        // as 0) can't go into the boolean `paid` column. The backfill leaves `paid` to its default.
        $this->start(self::MEMBER, [self::BST], 'Posted before the rule');
        $rule = $this->rule(self::BST, 1, 72);
        $this->database()->table('pacer_starts')->delete();

        $pdo = $this->app()->getContainer()->make(\Illuminate\Database\ConnectionInterface::class)->getPdo();
        $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, true);

        try {
            $this->app()->getContainer()->call([new \ErnestDefoe\Pacer\Job\BackfillRule((int) $rule['id']), 'handle']);
        } finally {
            $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, false);
        }

        $this->assertSame(1, $this->database()->table('pacer_starts')->count());
        $this->assertFalse((bool) $this->database()->table('pacer_starts')->value('paid'));
    }

    #[Test]
    public function widening_a_rule_counts_what_it_now_covers(): void
    {
        $id = $this->json($this->start(self::MEMBER, [self::BST], 'Posted a while ago'))['data']['id'];
        $this->database()->table('discussions')->where('id', $id)->update(['created_at' => Carbon::now()->subHours(30)]);

        $rule = $this->rule(self::BST, 1, 24);
        $this->assertSame(0, $this->database()->table('pacer_starts')->count(), 'Outside the 24-hour window');

        $this->assertSame(200, $this->api('PATCH', '/pacer-rules/'.$rule['id'], 1, ['type' => 'pacer-rules', 'id' => $rule['id'], 'attributes' => ['periodHours' => 72]])->getStatusCode());
        $this->assertSame(1, $this->database()->table('pacer_starts')->count(), 'Inside the 72-hour window now');
        $this->assertSame(422, $this->start(self::MEMBER, [self::BST], 'Too soon')->getStatusCode());

        $this->assertSame(200, $this->api('PATCH', '/pacer-rules/'.$rule['id'], 1, ['type' => 'pacer-rules', 'id' => $rule['id'], 'attributes' => ['periodHours' => 96]])->getStatusCode());
        $this->assertSame(1, $this->database()->table('pacer_starts')->count(), 'Never counted twice');
    }

    #[Test]
    public function a_group_window_longer_than_the_rule_is_backfilled_too(): void
    {
        foreach (['Bike', 'Lamp', 'Desk'] as $title) {
            $id = $this->json($this->start(self::VIP, [self::BST], $title))['data']['id'];
            $this->database()->table('discussions')->where('id', $id)->update(['created_at' => Carbon::now()->subHours(100)]);
        }

        $rule = $this->rule(self::BST, 1, 72);
        $this->assertSame(0, $this->database()->table('pacer_starts')->count(), 'Outside the rule\'s 72-hour window');

        $groups = [['groupId' => self::VIP_GROUP, 'max' => 3, 'periodHours' => 168]];
        $this->assertSame(200, $this->api('PATCH', '/pacer-rules/'.$rule['id'], 1, ['type' => 'pacer-rules', 'id' => $rule['id'], 'attributes' => ['groupLimits' => $groups]])->getStatusCode());
        $this->assertSame(3, $this->database()->table('pacer_starts')->where('user_id', self::VIP)->count(), 'Inside the VIP group\'s week');
        $this->assertSame(422, $this->start(self::VIP, [self::BST], 'Sofa')->getStatusCode(), 'VIPs used their 3 this week');

        $this->database()->table('pacer_rules')->delete();
        $this->database()->table('pacer_starts')->delete();
        $this->rule(self::BST, 1, 72, true, $groups);
        $this->assertSame(3, $this->database()->table('pacer_starts')->where('user_id', self::VIP)->count(), 'A new rule looks back over the group\'s week too');
    }

    #[Test]
    public function updating_a_limit_recounts_only_when_it_widens(): void
    {
        $rule = $this->rule(self::BST, 1, 24, false);
        $backfills = 0;
        $this->app()->getContainer()->make('events')->listen(\Illuminate\Queue\Events\JobProcessing::class, function ($event) use (&$backfills): void {
            if (str_contains($event->job->getRawBody(), 'BackfillRule')) {
                $backfills++;
            }
        });
        $patch = fn (array $attributes) => $this->api('PATCH', '/pacer-rules/'.$rule['id'], 1, ['type' => 'pacer-rules', 'id' => $rule['id'], 'attributes' => $attributes]);
        $cases = [
            'a longer period' => [['periodHours' => 48], 1],
            'a group with a longer window' => [['groupLimits' => [['groupId' => self::VIP_GROUP, 'max' => 3, 'periodHours' => 96]]], 1],
            'its child tags' => [['includeChildren' => true], 1],
            'a shorter period' => [['periodHours' => 12], 0],
            'a shorter group window' => [['groupLimits' => [['groupId' => self::VIP_GROUP, 'max' => 3, 'periodHours' => 24]]], 0],
            'a larger allowance only' => [['max' => 5], 0],
            'no child tags' => [['includeChildren' => false], 0],
        ];
        foreach ($cases as $label => [$attributes, $queued]) {
            $backfills = 0;
            $response = $patch($attributes);
            $this->assertSame(200, $response->getStatusCode(), $label.': '.$response->getBody());
            $this->assertSame($queued, $backfills, $label);
        }
    }

    #[Test]
    public function the_composer_can_ask_where_a_member_stands(): void
    {
        $this->rule(self::BST, 1, 72);
        $this->assertSame(401, $this->api('GET', '/pacer-allowances', null)->getStatusCode());

        $before = $this->json($this->api('GET', '/pacer-allowances', self::MEMBER))['data']['attributes']['limits'][0];
        $this->assertSame(['tagId' => self::BST, 'tagIds' => [self::BST, self::SELLING, self::BUYING], 'tagName' => 'Buy/Sell/Trade', 'max' => 1, 'periodHours' => 72, 'used' => 0, 'nextAt' => null, 'credits' => 0, 'pass' => false], $before);

        $this->start(self::MEMBER, [self::BST]);
        $after = $this->json($this->api('GET', '/pacer-allowances', self::MEMBER))['data']['attributes']['limits'][0];
        $this->assertSame(1, $after['used']);
        $this->assertNotNull($after['nextAt']);
        $this->assertEqualsWithDelta(Carbon::now()->addHours(72)->getTimestamp(), Carbon::parse($after['nextAt'])->getTimestamp(), 5);

        $this->assertSame([], $this->json($this->api('GET', '/pacer-allowances', self::MOD))['data']['attributes']['limits']);
    }

    #[Test]
    public function a_rule_on_a_tag_the_member_cannot_see_stays_hidden(): void
    {
        $this->database()->table('tags')->insert(['id' => 9, 'name' => 'Staff market', 'slug' => 'staff-market', 'position' => 5, 'is_restricted' => true]);
        $this->rule(9, 1, 24);
        $this->rule(self::BST, 1, 72);

        $limits = $this->json($this->api('GET', '/pacer-allowances', self::MEMBER))['data']['attributes']['limits'];
        $this->assertSame([self::BST], array_column($limits, 'tagId'));
        $this->assertStringNotContainsString('Staff market', json_encode($limits) ?: '');
    }

    #[Test]
    public function only_administrators_manage_rules(): void
    {
        $rule = $this->rule(self::BST, 1, 72);
        $body = ['type' => 'pacer-rules', 'attributes' => ['tagId' => self::GENERAL, 'max' => 1, 'periodHours' => 1]];

        $this->assertContains($this->api('POST', '/pacer-rules', null, $body)->getStatusCode(), [400, 401], 'A guest is turned away');
        $this->assertSame(403, $this->api('POST', '/pacer-rules', self::MOD, $body)->getStatusCode());
        $this->assertSame(401, $this->api('GET', '/pacer-rules', null)->getStatusCode(), 'A guest is asked to log in');
        $this->assertSame(403, $this->api('GET', '/pacer-rules', self::MEMBER)->getStatusCode());
        $this->assertSame(403, $this->api('DELETE', '/pacer-rules/'.$rule['id'], self::MOD)->getStatusCode());

        $this->assertSame(422, $this->api('POST', '/pacer-rules', 1, ['type' => 'pacer-rules', 'attributes' => ['tagId' => self::BST, 'max' => 1, 'periodHours' => 1]])->getStatusCode(), 'One rule per tag');
        $this->assertSame(422, $this->api('POST', '/pacer-rules', 1, ['type' => 'pacer-rules', 'attributes' => ['tagId' => self::GENERAL, 'max' => 1, 'periodHours' => 0]])->getStatusCode());
        $this->assertSame(422, $this->api('PATCH', '/pacer-rules/'.$rule['id'], 1, ['type' => 'pacer-rules', 'id' => $rule['id'], 'attributes' => ['groupLimits' => [['groupId' => 5, 'max' => -1, 'periodHours' => 1]]]])->getStatusCode());

        foreach ([['groupId' => 5, 'max' => '1.5', 'periodHours' => 24], ['groupId' => 5, 'max' => 1, 'periodHours' => '1e3'], ['groupId' => 5.5, 'max' => 1, 'periodHours' => 24], ['groupId' => '5', 'max' => 1, 'periodHours' => 24]] as $bad) {
            $this->assertSame(422, $this->api('PATCH', '/pacer-rules/'.$rule['id'], 1, ['type' => 'pacer-rules', 'id' => $rule['id'], 'attributes' => ['groupLimits' => [$bad]]])->getStatusCode(), 'Whole numbers only: '.json_encode($bad));
        }
        $unknown = $this->api('PATCH', '/pacer-rules/'.$rule['id'], 1, ['type' => 'pacer-rules', 'id' => $rule['id'], 'attributes' => ['groupLimits' => [['groupId' => 5, 'max' => 3, 'periodHours' => 24], ['groupId' => 99, 'max' => 3, 'periodHours' => 24]]]]);
        $this->assertSame(422, $unknown->getStatusCode(), 'A group that does not exist');
        $this->assertSame('ernestdefoe-pacer.api.unknown_group', $this->error($unknown));
        $this->assertSame('[]', (string) $this->database()->table('pacer_rules')->where('id', $rule['id'])->value('group_limits'), 'Nothing saved');
        $this->assertSame(200, $this->api('PATCH', '/pacer-rules/'.$rule['id'], 1, ['type' => 'pacer-rules', 'id' => $rule['id'], 'attributes' => ['groupLimits' => [['groupId' => 5, 'max' => 3, 'periodHours' => 24]]]])->getStatusCode());

        $this->assertSame(200, $this->api('PATCH', '/pacer-rules/'.$rule['id'], 1, ['type' => 'pacer-rules', 'id' => $rule['id'], 'attributes' => ['max' => 2]])->getStatusCode());
        $this->assertSame(2, $this->database()->table('pacer_rules')->value('max_discussions'));
        $this->assertSame(204, $this->api('DELETE', '/pacer-rules/'.$rule['id'], 1)->getStatusCode());
    }
}
