<?php

namespace Clawdbot\Monitor\Listeners;

use Clawdbot\Monitor\ClawdbotMonitor;
use Illuminate\Database\Events\QueryExecuted;

class QueryListener
{
    protected ClawdbotMonitor $monitor;
    protected array $batch = [];
    protected ?int $lastFlush = null;

    public function __construct(ClawdbotMonitor $monitor)
    {
        $this->monitor = $monitor;
        $this->lastFlush = time();

        // Flush on shutdown
        register_shutdown_function(function () {
            $this->flush();
        });
    }

    public function handle(QueryExecuted $event): void
    {
        $thresholdMs = config('clawdbot-monitor.slow_queries.threshold_ms', 500);

        if ($event->time < $thresholdMs) {
            return;
        }

        // Check if query is on an ignored table
        $ignoredTables = config('clawdbot-monitor.slow_queries.ignore_tables', []);
        $sql = strtolower($event->sql);
        foreach ($ignoredTables as $table) {
            if (str_contains($sql, strtolower($table))) {
                return;
            }
        }

        $this->batch[] = [
            'sql' => $event->sql,
            'bindings' => $this->sanitizeBindings($event->bindings),
            'time_ms' => round($event->time, 2),
            'connection' => $event->connectionName,
            'timestamp' => now()->toISOString(),
            'source' => $this->resolveSource(),
        ];

        $batchSize = config('clawdbot-monitor.slow_queries.batch_size', 10);
        $batchTimeout = config('clawdbot-monitor.slow_queries.batch_timeout', 60);

        if (
            count($this->batch) >= $batchSize ||
            (time() - ($this->lastFlush ?? 0)) >= $batchTimeout
        ) {
            $this->flush();
        }
    }

    protected function flush(): void
    {
        if (empty($this->batch)) {
            return;
        }

        $this->monitor->reportSlowQueries($this->batch);
        $this->batch = [];
        $this->lastFlush = time();
    }

    protected function sanitizeBindings(array $bindings): array
    {
        return array_map(function ($binding) {
            if ($binding instanceof \DateTimeInterface) {
                return $binding->format('Y-m-d H:i:s');
            }
            if (is_string($binding) && strlen($binding) > 200) {
                return substr($binding, 0, 200) . '... [truncated]';
            }
            return $binding;
        }, $bindings);
    }

    protected function resolveSource(): ?array
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 20);

        foreach ($trace as $frame) {
            $file = $frame['file'] ?? '';
            // Skip framework internals
            if (
                str_contains($file, '/vendor/') ||
                str_contains($file, '/clawdbot-monitor/')
            ) {
                continue;
            }
            return [
                'file' => $file,
                'line' => $frame['line'] ?? null,
                'class' => $frame['class'] ?? null,
                'function' => $frame['function'] ?? null,
            ];
        }

        return null;
    }
}
