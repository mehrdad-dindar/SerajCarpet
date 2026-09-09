<?php

namespace MehrdadDindar\FilamentPorsline\Console\Commands;

use Illuminate\Console\Command;
use MehrdadDindar\FilamentPorsline\Models\Survey;
use MehrdadDindar\FilamentPorsline\Services\PorslineService;

class SyncPorslineSurveys extends Command
{
    protected $signature = 'porsline:sync';
    protected $description = 'Sync surveys list from Porsline API into local database';

    public function handle(PorslineService $service): int
    {
        $this->info('Fetching surveys from Porsline API...');

        $surveys = $service->getSurveys();

        if ($service->lastError) {
            $this->error($service->lastError);
            return self::FAILURE;
        }

        if (empty($surveys)) {
            $this->warn('No surveys found in your Porsline account.');
            return self::FAILURE;
        }

        $syncedCount = 0;
        foreach ($surveys as $item) {
            Survey::updateOrCreate(
                ['porsline_id' => $item['id']],
                [
                    'name'                => $item['name'],
                    'folder_id'           => $item['folder_id'] ?? null,
                    'language'            => $item['language'] ?? 2,
                    'preview_code'        => $item['preview_code'],
                    'report_code'         => $item['report_code'] ?? null,
                    'url_slug'            => $item['url_slug'] ?? null,
                    'active'              => $item['active'] ?? true,
                    'is_stopped'          => $item['is_stopped'] ?? false,
                    'views'               => $item['views'] ?? 0,
                    'submitted_responses' => $item['submitted_responses'] ?? 0,
                    'question_count'      => $item['question_count'] ?? 0,
                ]
            );
            $syncedCount++;
        }

        $this->info("✔ Successfully synced {$syncedCount} surveys into database.");
        return self::SUCCESS;
    }
}
