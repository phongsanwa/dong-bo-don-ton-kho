<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Paginator::defaultView('partials.pagination');

        View::composer('layouts.app', fn ($view) => $view->with(
            'alertCount', DB::table('low_stock')->count(),
        ));
    }
}
