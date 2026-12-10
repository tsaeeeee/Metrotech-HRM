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
        \Illuminate\Support\Facades\View::composer(['dashboard', 'partials.navigation'], function ($view) {
            $user = auth()->user();
            if (!$user) return;
            // Reuse one count for the dashboard plus desktop/mobile navigation in this response.
            $key = 'hrm.pending_tasks.'.$user->id;
            $summary = request()->attributes->get($key);
            if ($summary === null) {
                $summary = app(\App\Domain\Workflows\PendingTasks::class)->summary($user);
                request()->attributes->set($key, $summary);
            }
            $view->with('pendingTasks', $summary);
        });
        \Illuminate\Support\Facades\Mail::extend('ems_gateway', fn (array $config = []) =>
            new \App\Mail\Transport\EmsGatewayTransport(trim($config['endpoint'] ?? ''), trim($config['secret'] ?? '')));
        \App\Models\WorkflowEvent::created(fn ($e) => app(\App\Domain\Notifications\WorkflowMail::class)->workflow($e));
        \App\Models\PayrollEvent::created(fn ($e) => app(\App\Domain\Notifications\WorkflowMail::class)->payroll($e));
        \App\Models\MasterAuditLog::created(function ($event) {
            $mail = app(\App\Domain\Notifications\WorkflowMail::class);
            $mail->schedule($event);
            $mail->attendance($event);
        });
    }
}
