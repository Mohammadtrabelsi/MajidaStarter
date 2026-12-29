<?php

namespace App\Support\DataQuality;

use App\Notifications\IncompleteDataNotification;
use App\Services\DataQualityService;
use App\Support\Notifications\CrudNotificationRecipients;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

/**
 * Sends the incomplete-data alerts. A single save alerts for that record;
 * inside batch() (imports) the saved records are collected and reported as one
 * alert per model.
 */
class IncompleteDataAlerts
{
    private int $depth = 0;

    /** @var array<string, array<int|string, int|string>> ids saved during a batch, per model key */
    private array $pending = [];

    public function __construct(
        private DataQualityService $quality,
        private CrudNotificationRecipients $recipients,
    ) {}

    public function saved(string $key, int|string $id): void
    {
        if ($this->depth > 0) {
            $this->pending[$key][$id] = $id;

            return;
        }

        // Skipped altogether when the surrounding transaction rolls back.
        DB::afterCommit(fn () => rescue(fn () => $this->alert(
            $this->quality->check([$key], [$id], onDemand: false)
        )));
    }

    /**
     * Runs $callback and alerts once for everything it saved.
     *
     * @return list<array{key: string, total: int, records: list<array{id: int, name: string, missing: list<string>}>}>
     *                                                                                                                  the incomplete records found (empty for a nested batch)
     */
    public function batch(Closure $callback): array
    {
        $this->depth++;
        $reports = [];

        try {
            $callback();
        } finally {
            // Runs on failure too: rows written before it are still stored.
            if (--$this->depth === 0) {
                [$pending, $this->pending] = [$this->pending, []];

                foreach ($pending as $key => $ids) {
                    array_push($reports, ...$this->quality->check([$key], array_values($ids), onDemand: false));
                }

                rescue(fn () => $this->alert($reports));
            }
        }

        return $reports;
    }

    /**
     * Notifies the admins, the acting user included, once per report.
     *
     * @param  list<array{key: string, total: int, records: list<array{id: int, name: string, missing: list<string>}>}>  $reports
     */
    public function alert(array $reports): void
    {
        if ($reports === []) {
            return;
        }

        $recipients = $this->recipients->forEvent();

        foreach ($reports as $report) {
            Notification::send($recipients, new IncompleteDataNotification($this->payload($report)));
        }
    }

    /**
     * @param  array{key: string, total: int, records: list<array{id: int, name: string, missing: list<string>}>}  $report
     * @return array<string, mixed>
     */
    private function payload(array $report): array
    {
        $definition = config("data_quality.models.{$report['key']}");
        $label = __("data_quality.models.{$report['key']}");
        $first = $report['records'][0];
        $single = $report['total'] === 1;

        $route = $definition['routes'][$single ? 'edit' : 'index'] ?? $definition['routes']['index'];
        $takesRecord = Route::getRoutes()->getByName($route)?->parameterNames() !== [];

        return [
            'title' => __('data_quality.alert_title', ['label' => $label]),
            'message' => $single
                ? __('data_quality.alert_one', ['label' => $label, 'name' => $first['name'], 'fields' => implode(', ', $first['missing'])])
                : __('data_quality.alert_many', ['label' => $label, 'count' => $report['total']]),
            'action_url' => $takesRecord ? route($route, $first['id']) : route($route),
            'type' => 'warning',
            'icon' => 'incomplete',
            'event' => 'incomplete',
            'model_type' => $definition['model'],
            'model_id' => $single ? $first['id'] : null,
            'sender_id' => auth()->id(),
        ];
    }
}
