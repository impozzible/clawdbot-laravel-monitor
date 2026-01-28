<?php

namespace Clawdbot\Monitor\Handlers;

use Clawdbot\Monitor\ClawdbotMonitor;
use Illuminate\Contracts\Debug\ExceptionHandler as ExceptionHandlerContract;
use Throwable;

class ExceptionHandler implements ExceptionHandlerContract
{
    protected ExceptionHandlerContract $originalHandler;
    protected ClawdbotMonitor $monitor;

    public function __construct(ExceptionHandlerContract $originalHandler, ClawdbotMonitor $monitor)
    {
        $this->originalHandler = $originalHandler;
        $this->monitor = $monitor;
    }

    public function report(Throwable $e): void
    {
        $this->originalHandler->report($e);

        if ($this->shouldReport($e)) {
            $context = $this->buildContext();
            $this->monitor->reportException($e, $context);
        }
    }

    public function shouldReport(Throwable $e): bool
    {
        $ignoreClasses = config('clawdbot-monitor.exceptions.ignore', []);
        foreach ($ignoreClasses as $class) {
            if ($e instanceof $class) {
                return false;
            }
        }

        $onlyClasses = config('clawdbot-monitor.exceptions.only', []);
        if (!empty($onlyClasses)) {
            foreach ($onlyClasses as $class) {
                if ($e instanceof $class) {
                    return true;
                }
            }
            return false;
        }

        return true;
    }

    public function render($request, Throwable $e)
    {
        return $this->originalHandler->render($request, $e);
    }

    public function renderForConsole($output, Throwable $e): void
    {
        $this->originalHandler->renderForConsole($output, $e);
    }

    protected function buildContext(): array
    {
        $context = [];

        if (config('clawdbot-monitor.exceptions.include_request') && app()->runningInConsole() === false) {
            try {
                $request = request();
                $context['request'] = [
                    'url' => $request->fullUrl(),
                    'method' => $request->method(),
                    'ip' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'input' => $this->sanitizeInput($request->except([
                        'password', 'password_confirmation', 'token',
                        'secret', 'api_key', 'credit_card', 'cvv',
                    ])),
                    'headers' => collect($request->headers->all())
                        ->except(['cookie', 'authorization', 'x-csrf-token'])
                        ->map(fn($v) => is_array($v) ? implode(', ', $v) : $v)
                        ->toArray(),
                ];
            } catch (\Throwable) {
                // Can't access request in some contexts
            }
        }

        if (config('clawdbot-monitor.exceptions.include_user')) {
            try {
                $user = auth()->user();
                if ($user) {
                    $context['user'] = [
                        'id' => $user->getAuthIdentifier(),
                        'email' => $user->email ?? null,
                        'name' => $user->name ?? null,
                    ];
                }
            } catch (\Throwable) {
                // Auth not available
            }
        }

        return $context;
    }

    protected function sanitizeInput(array $input): array
    {
        $sanitized = [];
        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $sanitized[$key] = $this->sanitizeInput($value);
            } elseif (is_string($value) && strlen($value) > 1000) {
                $sanitized[$key] = substr($value, 0, 1000) . '... [truncated]';
            } else {
                $sanitized[$key] = $value;
            }
        }
        return $sanitized;
    }

    // Proxy all other methods to the original handler
    public function __call(string $name, array $arguments)
    {
        return $this->originalHandler->{$name}(...$arguments);
    }
}
