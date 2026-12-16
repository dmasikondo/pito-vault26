<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('pitovault:prune-cache')]
#[Description('Delete expired cache entries, including the counts used to limit reports and tracking')]
class PruneCache extends Command
{
    /**
     * Execute the console command. The database cache keeps expired entries
     * until something reads them again; other cache stores clean up themselves.
     */
    public function handle(): int
    {
        $stores = collect([config('cache.default'), config('cache.limiter')])
            ->filter()
            ->unique()
            ->map(fn (string $name): array => config("cache.stores.{$name}", []))
            ->where('driver', 'database');

        $deleted = $stores->sum(fn (array $store): int => DB::connection($store['connection'] ?? null)
            ->table($store['table'])
            ->where('expiration', '<=', now()->getTimestamp())
            ->delete());

        $this->info("Deleted {$deleted} expired cache entries.");

        return self::SUCCESS;
    }
}
