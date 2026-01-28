<?php

namespace Clawdbot\Monitor\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static void reportException(\Throwable $exception, array $context = [])
 * @method static void reportSlowQueries(array $queries)
 * @method static void reportFailedJob(string $jobClass, string $connection, string $queue, \Throwable $exception, array $payload = [])
 * @method static void reportComplaint(array $data)
 * @method static void reportEvent(string $event, array $data = [])
 * @method static void reportHealth(array $metrics)
 *
 * @see \Clawdbot\Monitor\ClawdbotMonitor
 */
class ClawdbotMonitor extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'clawdbot-monitor';
    }
}
