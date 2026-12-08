<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Consent screen shown when an MCP client (e.g. Claude) asks to connect.
        Passport::authorizationView(fn (array $parameters) => view('mcp.authorize', $parameters));
    }
}
