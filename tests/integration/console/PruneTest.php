<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Tests\integration\console;

use Carbon\Carbon;
use Flarum\Testing\integration\ConsoleTestCase;
use PHPUnit\Framework\Attributes\Test;

/** pacer:prune drops only ledger rows older than the longest window any rule or group limit has. */
class PruneTest extends ConsoleTestCase
{
    #[Test]
    public function only_rows_no_window_can_reach_are_deleted(): void
    {
        $this->extension('flarum-tags', 'ernestdefoe-pacer');
        $this->prepareDatabase([
            'tags' => [['id' => 2, 'name' => 'Buy/Sell/Trade', 'slug' => 'bst', 'position' => 0]],
            'pacer_rules' => [['id' => 1, 'tag_id' => 2, 'include_children' => true, 'max_discussions' => 1, 'period_hours' => 72, 'group_limits' => '[{"groupId":5,"max":3,"periodHours":240}]']],
            'pacer_starts' => [
                ['id' => 1, 'user_id' => 1, 'rule_id' => 1, 'paid' => false, 'created_at' => Carbon::now()->subHours(100)],
                ['id' => 2, 'user_id' => 1, 'rule_id' => 1, 'paid' => false, 'created_at' => Carbon::now()->subHours(300)],
            ],
        ]);

        // More than one batch of old rows, so the loop runs past its first delete.
        $old = Carbon::now()->subHours(400);
        foreach (array_chunk(range(3, 2 + 2 * \ErnestDefoe\Pacer\Console\PruneCommand::BATCH + 5), 500) as $ids) {
            $this->database()->table('pacer_starts')->insert(array_map(fn (int $id): array => ['id' => $id, 'user_id' => 1, 'rule_id' => 1, 'paid' => false, 'created_at' => $old], $ids));
        }

        $this->assertStringContainsString((2 * \ErnestDefoe\Pacer\Console\PruneCommand::BATCH + 6).' old records deleted.', $this->runCommand(['command' => 'pacer:prune']));
        $this->assertSame([1], $this->database()->table('pacer_starts')->pluck('id')->map(fn ($id) => (int) $id)->all(), 'Inside the 240-hour group window: kept');
    }

    #[Test]
    public function with_no_limits_nothing_is_deleted(): void
    {
        $this->extension('flarum-tags', 'ernestdefoe-pacer');
        $this->prepareDatabase([
            'tags' => [['id' => 2, 'name' => 'Buy/Sell/Trade', 'slug' => 'bst', 'position' => 0]],
            'pacer_rules' => [['id' => 1, 'tag_id' => 2, 'include_children' => true, 'max_discussions' => 1, 'period_hours' => 72, 'group_limits' => '[]']],
            'pacer_starts' => [
                ['id' => 1, 'user_id' => 1, 'rule_id' => 1, 'paid' => false, 'created_at' => Carbon::now()->subHours(1)],
                ['id' => 2, 'user_id' => 1, 'rule_id' => 1, 'paid' => false, 'created_at' => Carbon::now()->subHours(500)],
            ],
        ]);
        // Every limit removed while rows remain (on SQLite, where foreign keys are not enforced, the
        // ledger outlives its rules; on MySQL and PostgreSQL the rule's rows go with it). The rule
        // list is what the cleanup measures against: here it is empty.
        $this->app()->getContainer()->make(\Illuminate\Contracts\Cache\Repository::class)->forever('ernestdefoe-pacer.rules', []);

        $this->assertStringContainsString('No posting limits', $this->runCommand(['command' => 'pacer:prune']));
        $this->assertSame(2, $this->database()->table('pacer_starts')->count());
    }
}
