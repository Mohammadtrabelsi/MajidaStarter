<?php

use App\Services\DataQualityService;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * On-demand incomplete-data check, for any admin page:
 * <livewire:admin.data-check model="post" />, or without a model for every
 * model the user may manage.
 */
new class extends Component
{
    #[Locked]
    public ?string $model = null;

    /** @var list<array<string, mixed>>|null */
    public ?array $reports = null;

    public function mount(): void
    {
        abort_if($this->allowedKeys() === [], 403);
    }

    public function run(DataQualityService $quality): void
    {
        $keys = $this->allowedKeys();
        abort_if($keys === [], 403);

        $this->reports = $quality->check($keys);
    }

    /**
     * @return list<string>
     */
    private function allowedKeys(): array
    {
        $keys = $this->model !== null ? [$this->model] : app(DataQualityService::class)->keys();

        return array_values(array_filter($keys, function (string $key): bool {
            $permission = config("data_quality.models.{$key}.permission");

            return $permission !== null && (bool) auth()->user()?->can($permission);
        }));
    }
};
?>

<div class="card ms-stack-16 ms-mb-24">
    <div class="ms-page-head ms-mb-0">
        <div>
            <h3 class="ms-mb-0">{{ __('data_quality.heading') }}</h3>
            <p class="text-muted ms-note">{{ __('data_quality.description') }}</p>
        </div>
        <button type="button" wire:click="run" wire:loading.attr="disabled" class="btn">
            <span wire:loading.remove wire:target="run">{{ __('data_quality.run') }}</span>
            <span wire:loading wire:target="run">{{ __('data_quality.running') }}</span>
        </button>
    </div>

    @if ($reports === [])
        <p class="text-muted ms-fs-13" role="status">{{ __('data_quality.complete') }}</p>
    @endif

    @foreach ($reports ?? [] as $report)
        <div wire:key="data-check-{{ $report['key'] }}" role="status">
            <div class="ms-strong-13">
                {{ __('data_quality.alert_many', ['label' => __('data_quality.models.'.$report['key']), 'count' => $report['total']]) }}
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:80px">ID</th>
                            <th>{{ __('data_quality.record') }}</th>
                            <th>{{ __('data_quality.missing') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($report['records'] as $record)
                            <tr>
                                <td class="text-muted">{{ $record['id'] }}</td>
                                <td>{{ $record['name'] }}</td>
                                <td>{{ implode(', ', $record['missing']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($report['total'] > count($report['records']))
                <p class="text-muted ms-fs-13">{{ __('data_quality.more', ['count' => $report['total'] - count($report['records'])]) }}</p>
            @endif
        </div>
    @endforeach
</div>
