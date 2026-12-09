<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\FlarumDevKit\AssertsQueryCount;
use ErnestDefoe\Pacer\Tests\integration\PacerTestCase;
use PHPUnit\Framework\Attributes\Test;

/** 1 limited tag or 20 costs the same: the rules come cached, the member's starts in one query. */
class QueryCountTest extends PacerTestCase
{
    use AssertsQueryCount;

    private function seedRules(int $count, int $existing, int $max = 1): void
    {
        for ($i = $existing + 1; $i <= $count; $i++) {
            $tagId = 100 + $i;
            $this->database()->table('tags')->insert(['id' => $tagId, 'name' => "Market $i", 'slug' => "market-$i", 'position' => 10 + $i]);
            $this->database()->table('tags')->insert(['id' => 200 + $i, 'name' => "Child $i", 'slug' => "child-$i", 'position' => 0, 'parent_id' => $tagId]);
            $ruleId = $this->database()->table('pacer_rules')->insertGetId(['tag_id' => $tagId, 'include_children' => true, 'max_discussions' => $max, 'period_hours' => 72]);
            // The member is at the limit in every one of them.
            $this->database()->table('pacer_starts')->insert(['user_id' => self::MEMBER, 'rule_id' => $ruleId, 'paid' => false, 'created_at' => Carbon::now()->subHour()]);
        }
        // A rule saved through the API forgets the cache; warm it again, as the next page would.
        $rules = $this->app()->getContainer()->make(\ErnestDefoe\Pacer\Rules::class);
        $rules->forget();
        $rules->all();
    }

    #[Test]
    public function allowances_do_not_query_per_tag(): void
    {
        $counts = $this->assertQueryCountStable(
            seed: fn (int $count, int $existing) => $this->seedRules($count, $existing),
            makeRequest: fn (?int $actor) => $this->request('GET', '/api/pacer-allowances', ['authenticatedAs' => $actor]),
            actors: [self::MEMBER, 1],
        );

        $this->assertSame(['user 2', 'user 1'], array_keys($counts));
    }

    #[Test]
    public function the_rules_list_does_not_query_per_rule(): void
    {
        $this->assertQueryCountStable(
            seed: fn (int $count, int $existing) => $this->seedRules($count, $existing),
            makeRequest: fn (?int $actor) => $this->request('GET', '/api/pacer-rules', ['authenticatedAs' => $actor]),
            actors: [1],
        );
    }

    #[Test]
    public function starting_a_discussion_does_not_query_per_rule(): void
    {
        $this->assertQueryCountStable(
            // Roomy limits: every counted request is a real start, past all the checks.
            seed: fn (int $count, int $existing) => $this->seedRules($count, $existing, 1000),
            makeRequest: function (?int $actor) {
                $this->database()->table('posts')->where('user_id', self::VIP)->update(['created_at' => Carbon::now()->subMinute()]);

                return $this->request('POST', '/api/discussions', ['authenticatedAs' => $actor, 'json' => ['data' => [
                    'type' => 'discussions',
                    'attributes' => ['title' => 'A listing', 'content' => 'Selling my old bike, barely used.'],
                    'relationships' => ['tags' => ['data' => [['type' => 'tags', 'id' => '101']]]],
                ]]]);
            },
            actors: [self::VIP],
            tolerance: 0,
        );
    }
}
