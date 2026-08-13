<?php

namespace App\Console\Commands;

use App\Services\OlxCategorySyncService;
use Illuminate\Console\Command;
use Throwable;

class SyncOlxCategories extends Command
{
    protected $signature = 'olx:sync-categories';

    protected $description = 'Download OLX categories and fields, then save them in the database';

    /**
     * Run the sync now and print useful progress in the terminal.
     */
    public function handle(OlxCategorySyncService $syncService): int
    {
        $this->info('Starting OLX category sync...');
        $this->line('Clearing old OLX cache and downloading fresh data...');

        try {
            $summary = $syncService->sync(function (string $message): void {
                $this->line($message);
            }, refreshCache: true);
        } catch (Throwable $exception) {
            $this->error("Sync failed: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('OLX category sync finished.');
        $this->table(
            ['Type', 'Created', 'Updated'],
            [
                ['Categories', $summary['categories']['created'], $summary['categories']['updated']],
                ['Fields', $summary['fields']['created'], $summary['fields']['updated']],
                ['Options', $summary['options']['created'], $summary['options']['updated']],
            ],
        );

        return self::SUCCESS;
    }
}
