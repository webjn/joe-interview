<?php

namespace Database\Seeders;

use App\Services\OlxCategorySyncService;
use Illuminate\Database\Seeder;

class OlxCategorySeeder extends Seeder
{
    /**
     * Use the same sync code as the Artisan command.
     */
    public function run(OlxCategorySyncService $syncService): void
    {
        $syncService->sync(function (string $message): void {
            $this->command?->line($message);
        });
    }
}
