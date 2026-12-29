<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;

/**
 * Finds records with missing values, using the rules in config/data_quality.php.
 * Soft-deleted records are not checked.
 *
 * @phpstan-type Report array{
 *     key: string,
 *     total: int,
 *     records: list<array{id: int, name: string, missing: list<string>}>
 * }
 */
class DataQualityService
{
    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys((array) config('data_quality.models', []));
    }

    public function keyFor(Model $model): ?string
    {
        foreach ((array) config('data_quality.models', []) as $key => $definition) {
            if ($definition['model'] === $model::class) {
                return $key;
            }
        }

        return null;
    }

    /**
     * One report per model that has incomplete records.
     *
     * @param  list<string>|null  $keys  models to check, all when null
     * @param  list<int|string>|null  $ids  restrict to these records
     * @param  bool  $onDemand  also check the "on_demand" fields
     * @return list<Report>
     */
    public function check(?array $keys = null, ?array $ids = null, bool $onDemand = true): array
    {
        $limit = (int) config('data_quality.max_listed', 50);
        $reports = [];

        foreach ($keys ?? $this->keys() as $key) {
            $definition = config("data_quality.models.{$key}");

            if ($definition === null) {
                continue;
            }

            $fields = array_merge($definition['fields'], $onDemand ? ($definition['on_demand'] ?? []) : []);
            $report = ['key' => $key, 'total' => 0, 'records' => []];
            $query = $definition['model']::query();

            if ($ids !== null) {
                $query->whereKey($ids);
            }

            foreach ($query->lazyById(500) as $record) {
                $missing = $this->missingFields($record, $fields);

                if ($missing === []) {
                    continue;
                }

                if (++$report['total'] <= $limit) {
                    $report['records'][] = [
                        'id' => (int) $record->getKey(),
                        'name' => $this->nameOf($record, $definition['title_attribute']),
                        'missing' => $missing,
                    ];
                }
            }

            if ($report['total'] > 0) {
                $reports[] = $report;
            }
        }

        return $reports;
    }

    /**
     * Missing fields; a translatable one lists the empty locales: "title (fr, ar)".
     *
     * @param  list<string>  $fields
     * @return list<string>
     */
    public function missingFields(Model $record, array $fields): array
    {
        $locales = config('data_quality.locales') ?? array_keys((array) config('app.available_locales'));
        $missing = [];

        foreach ($fields as $field) {
            if (method_exists($record, 'getTranslation') && method_exists($record, 'isTranslatableAttribute') && $record->isTranslatableAttribute($field)) {
                $empty = array_filter($locales, fn (string $locale): bool => $this->isBlank(
                    $record->getTranslation($field, $locale, false)
                ));

                if ($empty !== []) {
                    $missing[] = $field.' ('.implode(', ', $empty).')';
                }
            } elseif ($this->isBlank($record->getAttribute($field))) {
                $missing[] = $field;
            }
        }

        return $missing;
    }

    private function isBlank(mixed $value): bool
    {
        // Markup with no text ("<p></p>") counts as empty, an image does not.
        return blank(is_string($value) ? trim(strip_tags($value, ['img', 'video', 'iframe'])) : $value);
    }

    private function nameOf(Model $record, string $attribute): string
    {
        $value = $record->getAttribute($attribute);

        return filled($value) && is_scalar($value) ? (string) $value : '#'.$record->getKey();
    }
}
