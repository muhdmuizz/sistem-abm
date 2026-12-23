<?php

namespace App\Providers;

use App\Services\PautanFotostat;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(PautanFotostat::class);
        $this->app->scoped(\App\Services\RujukanPilihanOs::class);
        $this->app->scoped(\App\Services\RujukanStrukturBerkitaran::class);
        $this->app->scoped(\App\Services\RujukanJawatan::class, fn () => new \App\Services\RujukanJawatan(true));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
