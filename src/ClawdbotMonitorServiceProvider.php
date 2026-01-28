<?php

namespace Clawdbot\Monitor;

use Clawdbot\Monitor\Console\TestReportCommand;
use Clawdbot\Monitor\Handlers\ExceptionHandler;
use Clawdbot\Monitor\Http\Controllers\ComplaintController;
use Clawdbot\Monitor\Http\Controllers\DebugController;
use Clawdbot\Monitor\Listeners\FailedJobListener;
use Clawdbot\Monitor\Listeners\QueryListener;
use Illuminate\Contracts\Debug\ExceptionHandler as ExceptionHandlerContract;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ClawdbotMonitorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/clawdbot-monitor.php', 'clawdbot-monitor');

        $this->app->singleton(ClawdbotMonitor::class, function ($app) {
            return new ClawdbotMonitor(
                config('clawdbot-monitor.project_id'),
                config('clawdbot-monitor.webhook_url'),
                config('clawdbot-monitor.webhook_secret')
            );
        });

        $this->app->alias(ClawdbotMonitor::class, 'clawdbot-monitor');
    }

    public function boot(): void
    {
        if (!config('clawdbot-monitor.enabled')) {
            return;
        }

        $this->publishes([
            __DIR__ . '/../config/clawdbot-monitor.php' => config_path('clawdbot-monitor.php'),
        ], 'clawdbot-monitor-config');

        $this->registerExceptionHandler();
        $this->registerQueryListener();
        $this->registerFailedJobListener();
        $this->registerRoutes();
        $this->registerCommands();
    }

    protected function registerExceptionHandler(): void
    {
        if (!config('clawdbot-monitor.exceptions.enabled')) {
            return;
        }

        $this->app->extend(ExceptionHandlerContract::class, function ($handler, $app) {
            return new ExceptionHandler($handler, $app->make(ClawdbotMonitor::class));
        });
    }

    protected function registerQueryListener(): void
    {
        if (!config('clawdbot-monitor.slow_queries.enabled')) {
            return;
        }

        DB::listen(function ($query) {
            app(QueryListener::class)->handle($query);
        });

        $this->app->singleton(QueryListener::class, function ($app) {
            return new QueryListener($app->make(ClawdbotMonitor::class));
        });
    }

    protected function registerFailedJobListener(): void
    {
        if (!config('clawdbot-monitor.failed_jobs.enabled')) {
            return;
        }

        Event::listen(JobFailed::class, FailedJobListener::class);
    }

    protected function registerRoutes(): void
    {
        if (config('clawdbot-monitor.complaint_api.enabled')) {
            Route::middleware(config('clawdbot-monitor.complaint_api.middleware'))
                ->prefix('api/clawdbot')
                ->group(function () {
                    Route::post('/complaint', [ComplaintController::class, 'store'])
                        ->name('clawdbot.complaint');
                });
        }

        if (config('clawdbot-monitor.debug.allow_queries') || config('clawdbot-monitor.debug.allow_impersonation')) {
            Route::middleware(['api'])
                ->prefix('api/clawdbot/debug')
                ->group(function () {
                    Route::post('/query', [DebugController::class, 'query'])
                        ->name('clawdbot.debug.query');
                    Route::post('/user-context', [DebugController::class, 'userContext'])
                        ->name('clawdbot.debug.user-context');
                    Route::post('/logs', [DebugController::class, 'logs'])
                        ->name('clawdbot.debug.logs');
                });
        }
    }

    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                TestReportCommand::class,
            ]);
        }
    }
}
