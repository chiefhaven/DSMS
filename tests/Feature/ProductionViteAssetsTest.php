<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Vite;
use Tests\TestCase;

class ProductionViteAssetsTest extends TestCase
{
    public function test_production_uses_the_built_manifest_instead_of_the_public_hot_file(): void
    {
        $this->app['env'] = 'production';

        (new AppServiceProvider($this->app))->boot();

        $this->assertSame(storage_path('framework/vite.hot'), app(Vite::class)->hotFile());
    }
}
