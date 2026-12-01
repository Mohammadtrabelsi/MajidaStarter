<?php

namespace Tests\Feature\Api;

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Keeps docs/openapi.yaml honest: every /api route must be documented, and
 * every documented operation must still exist.
 */
class OpenApiSpecTest extends TestCase
{
    /** @return array<int, string> "method /path" for every route the app serves under /api */
    private function appOperations(): array
    {
        $operations = [];

        foreach (Route::getRoutes() as $route) {
            /** @var LaravelRoute $route */
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            foreach ($route->methods() as $method) {
                if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
                    continue;
                }
                $operations[] = strtolower($method).' /'.substr($route->uri(), 4);
            }
        }

        sort($operations);

        return array_values(array_unique($operations));
    }

    /**
     * Read the operations straight from the YAML layout (paths at two spaces,
     * methods at four) so the check needs no YAML library.
     *
     * @return array<int, string>
     */
    private function specOperations(): array
    {
        $operations = [];
        $path = null;
        $inPaths = false;

        foreach (file(base_path('docs/openapi.yaml'), FILE_IGNORE_NEW_LINES) as $line) {
            if ($line === 'paths:') {
                $inPaths = true;

                continue;
            }

            if (! $inPaths) {
                continue;
            }

            if (preg_match('#^  (/\S*):$#', $line, $m)) {
                $path = $m[1];
            } elseif ($path !== null && preg_match('/^    (get|post|put|patch|delete):$/', $line, $m)) {
                $operations[] = $m[1].' '.$path;
            }
        }

        sort($operations);

        return $operations;
    }

    public function test_every_api_route_is_documented(): void
    {
        $this->assertSame([], array_values(array_diff($this->appOperations(), $this->specOperations())), 'Routes missing from docs/openapi.yaml');
    }

    public function test_every_documented_operation_exists(): void
    {
        $this->assertSame([], array_values(array_diff($this->specOperations(), $this->appOperations())), 'docs/openapi.yaml documents routes that no longer exist');
    }
}
