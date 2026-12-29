<?php

namespace App\Observers;

use App\Services\DataQualityService;
use App\Support\DataQuality\IncompleteDataAlerts;
use Illuminate\Database\Eloquent\Model;

/**
 * Registered against every model in config/data_quality.php. An update is only
 * re-checked when it touched one of the watched fields, so an incomplete record
 * does not alert again on every unrelated save.
 */
class IncompleteDataObserver
{
    public function __construct(
        private DataQualityService $quality,
        private IncompleteDataAlerts $alerts,
    ) {}

    public function created(Model $model): void
    {
        $this->check($model);
    }

    public function updated(Model $model): void
    {
        $key = $this->quality->keyFor($model);

        if ($key !== null && $model->wasChanged(config("data_quality.models.{$key}.fields"))) {
            $this->check($model);
        }
    }

    public function restored(Model $model): void
    {
        $this->check($model);
    }

    private function check(Model $model): void
    {
        $key = $this->quality->keyFor($model);

        if ($key !== null && config('data_quality.alerts')) {
            $this->alerts->saved($key, $model->getKey());
        }
    }
}
