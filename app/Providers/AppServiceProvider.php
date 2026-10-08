<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Fail loudly on lazy loading, unfillable attributes and missing
        // attributes everywhere except production, so N+1 queries and
        // silent mass-assignment drops surface in tests instead of in logs.
        Model::shouldBeStrict(! $this->app->isProduction());
    }
}
