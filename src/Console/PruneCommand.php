<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Console;

use Carbon\Carbon;
use ErnestDefoe\Pacer\Rule;
use ErnestDefoe\Pacer\Rules;
use ErnestDefoe\Pacer\Start;
use Illuminate\Console\Command;

/**
 * Daily: forget ledger rows no window can reach any more (older than the longest period of any
 * rule or group limit), a thousand at a time.
 */
class PruneCommand extends Command
{
    protected $signature = 'pacer:prune';

    protected $description = 'Delete posting-limit records older than the longest limit window.';

    public function handle(Rules $rules): int
    {
        // No limits, no window to measure age against: keep everything rather than empty the ledger.
        if ($rules->all() === []) {
            $this->info('No posting limits, so nothing was deleted.');

            return self::SUCCESS;
        }

        $longest = 0;
        foreach ($rules->all() as $rule) {
            $longest = max($longest, Rule::longestHours($rule['periodHours'], $rule['groups']));
        }

        $before = Carbon::now()->subHours($longest);
        $deleted = 0;
        do {
            $ids = Start::query()->where('created_at', '<', $before)->orderBy('id')->limit(1000)->pluck('id')->all();
            if ($ids !== []) {
                Start::query()->whereIn('id', $ids)->delete();
                $deleted += count($ids);
            }
        } while (count($ids) === 1000);

        $this->info($deleted.' old records deleted.');

        return self::SUCCESS;
    }
}
