<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class OpenApiTest extends TestCase
{
    public function test_documentation_matches_the_routes(): void
    {
        $documented = [];
        foreach (json_decode(file_get_contents(base_path('docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR)['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $documented[] = strtoupper($method).' api/v1'.$path;
            }
        }
        $actual = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1'))
            ->map(fn ($r) => $r->methods()[0].' '.$r->uri())->values()->all();
        $this->assertEqualsCanonicalizing($actual, $documented);
    }
}
