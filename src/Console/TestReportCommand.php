<?php

namespace Clawdbot\Monitor\Console;

use Clawdbot\Monitor\ClawdbotMonitor;
use Illuminate\Console\Command;

class TestReportCommand extends Command
{
    protected $signature = 'clawdbot:test
        {--type=exception : Report type (exception|slow_query|failed_job|event)}
        {--message= : Custom message for the test report}';

    protected $description = 'Send a test report to Clawdbot to verify connectivity';

    public function handle(ClawdbotMonitor $monitor): int
    {
        $type = $this->option('type');
        $message = $this->option('message') ?? 'Test report from clawdbot:test command';

        $this->info("Sending test {$type} report...");

        try {
            match ($type) {
                'exception' => $monitor->reportException(
                    new \RuntimeException($message),
                    ['source' => 'clawdbot:test', 'is_test' => true]
                ),
                'slow_query' => $monitor->reportSlowQueries([
                    [
                        'sql' => 'SELECT * FROM users WHERE id = ?',
                        'bindings' => [1],
                        'time_ms' => 1500.00,
                        'connection' => 'mysql',
                        'timestamp' => now()->toISOString(),
                        'source' => ['file' => 'test', 'line' => 0],
                    ],
                ]),
                'failed_job' => $monitor->reportFailedJob(
                    'App\\Jobs\\TestJob',
                    'redis',
                    'default',
                    new \RuntimeException($message),
                    ['test' => true]
                ),
                'event' => $monitor->reportEvent('test.event', [
                    'message' => $message,
                    'is_test' => true,
                ]),
                default => throw new \InvalidArgumentException("Unknown type: {$type}"),
            };

            $this->info('✓ Report sent successfully!');
            $this->info('Check your Clawdbot webhook endpoint for the report.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error("✗ Failed to send report: {$e->getMessage()}");
            return self::FAILURE;
        }
    }
}
