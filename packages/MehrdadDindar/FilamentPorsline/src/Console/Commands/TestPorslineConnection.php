<?php

namespace MehrdadDindar\FilamentPorsline\Console\Commands;

use Illuminate\Console\Command;
use MehrdadDindar\FilamentPorsline\Services\PorslineService;

class TestPorslineConnection extends Command
{
    protected $signature = 'porsline:test-connection';
    protected $description = 'Test connection to Porsline API';

    public function handle(PorslineService $porslineService): int
    {
        $this->info('Testing Porsline API connection...');

        if (!$porslineService->isConfigured()) {
            $this->error('PORSLINE_API_KEY is not set in your .env file.');
            return self::FAILURE;
        }

        $surveys = $porslineService->getSurveys();

        if ($porslineService->lastError) {
            $this->error('Porsline API Error:');
            $this->line($porslineService->lastError);
            return self::FAILURE;
        }

        if (empty($surveys)) {
            $this->warn('Connection successful, but no surveys found in your Porsline account.');
            return self::SUCCESS;
        }

        $this->info('✔ Connection established successfully! Available surveys:');
        $this->table(
            ['ID', 'Name', 'Folder', 'Slug / Code', 'Responses', 'Status'],
            collect($surveys)->map(fn ($s) => [
                $s['id'],
                $s['name'],
                $s['folder_name'] ?? 'N/A',
                $s['preview_code'],
                $s['submitted_responses'] ?? 0,
                ($s['active'] ?? true) ? 'Active' : 'Inactive',
            ])
        );

        return self::SUCCESS;
    }
}
