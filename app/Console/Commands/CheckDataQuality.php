<?php

namespace App\Console\Commands;

use App\Services\DataQualityService;
use App\Support\DataQuality\IncompleteDataAlerts;
use Illuminate\Console\Command;

class CheckDataQuality extends Command
{
    protected $signature = 'data:check
        {--model=* : Models to check (post, category, tag, user, setting); all when omitted}
        {--id=* : Record ids, together with exactly one --model}
        {--notify : Also send the alert to the admins}';

    protected $description = 'Report records with missing data (exit code 1 when any is found)';

    public function handle(DataQualityService $quality, IncompleteDataAlerts $alerts): int
    {
        $models = (array) $this->option('model');
        $ids = (array) $this->option('id');
        $unknown = array_diff($models, $quality->keys());

        if ($unknown !== []) {
            $this->error('Unknown model: '.implode(', ', $unknown).'. Available: '.implode(', ', $quality->keys()));

            return self::INVALID;
        }

        if ($ids !== [] && count($models) !== 1) {
            $this->error('--id needs exactly one --model.');

            return self::INVALID;
        }

        $reports = $quality->check($models ?: null, $ids ?: null);

        if ($reports === []) {
            $this->info('No incomplete data found.');

            return self::SUCCESS;
        }

        foreach ($reports as $report) {
            $this->warn("{$report['key']}: {$report['total']} incomplete");
            $this->table(['ID', 'Name', 'Missing'], array_map(
                fn (array $record): array => [$record['id'], $record['name'], implode(', ', $record['missing'])],
                $report['records'],
            ));
        }

        if ($this->option('notify')) {
            $alerts->alert($reports);
        }

        return self::FAILURE;
    }
}
