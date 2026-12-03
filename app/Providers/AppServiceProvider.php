<?php

namespace App\Providers;

use App\Imports\ProductRowWriter;
use App\Imports\RowWriter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RowWriter::class, ProductRowWriter::class);
    }

    public function boot(): void
    {
        //
    }
}
