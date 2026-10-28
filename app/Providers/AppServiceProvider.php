<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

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
        \Illuminate\Support\Facades\Mail::extend('ems_gateway', fn (array $config = []) =>
            new \App\Mail\Transport\EmsGatewayTransport(trim($config['endpoint'] ?? ''), trim($config['secret'] ?? '')));
        \App\Models\WorkflowEvent::created(fn ($e) => app(\App\Domain\Notifications\WorkflowMail::class)->workflow($e));
        \App\Models\PayrollEvent::created(fn ($e) => app(\App\Domain\Notifications\WorkflowMail::class)->payroll($e));
        \App\Models\MasterAuditLog::created(fn ($e) => app(\App\Domain\Notifications\WorkflowMail::class)->schedule($e));
    }
}
