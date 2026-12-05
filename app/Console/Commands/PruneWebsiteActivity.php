<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/*
 * Website activity keeps daily counts only, but they still grow forever
 * without a limit. Keep two years by default; older days are deleted.
 * Also clears expired "already counted today" markers from a database cache,
 * which Laravel's database cache store never deletes on its own.
 */
class PruneWebsiteActivity extends Command
{
    protected $signature = 'website-activity:prune {--keep-days=730 : Number of days of history to keep}';

    protected $description = 'Delete website activity counts older than the retention period';

    public function handle(): int
    {
        $keepDays = max(30, (int) $this->option('keep-days'));
        $cutoff = today()->subDays($keepDays)->toDateString();

        $deleted = 0;
        foreach (['website_activity_daily', 'website_visitors_daily', 'website_campaign_daily'] as $table) {
            $deleted += DB::table($table)->where('day', '<', $cutoff)->delete();
        }

        $store = config('cache.default');
        if (config("cache.stores.{$store}.driver") === 'database') {
            $connection = config("cache.stores.{$store}.connection");
            $table = config("cache.stores.{$store}.table", 'cache');
            $prefix = (string) config('cache.prefix');

            DB::connection($connection)->table($table)
                ->where('key', 'like', $prefix.'website-activity:%')
                ->where('expiration', '<', now()->getTimestamp())
                ->delete();
        }

        $this->info("Deleted {$deleted} website activity rows older than {$cutoff}.");

        return self::SUCCESS;
    }
}
