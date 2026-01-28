<?php

namespace Clawdbot\Monitor\Listeners;

use Clawdbot\Monitor\ClawdbotMonitor;
use Illuminate\Queue\Events\JobFailed;

class FailedJobListener
{
    protected ClawdbotMonitor $monitor;

    public function __construct(ClawdbotMonitor $monitor)
    {
        $this->monitor = $monitor;
    }

    public function handle(JobFailed $event): void
    {
        $jobClass = $event->job->resolveName();

        // Check ignore list
        $ignored = config('clawdbot-monitor.failed_jobs.ignore', []);
        foreach ($ignored as $class) {
            if ($jobClass === $class || is_subclass_of($jobClass, $class)) {
                return;
            }
        }

        $this->monitor->reportFailedJob(
            $jobClass,
            $event->connectionName,
            $event->job->getQueue(),
            $event->exception,
            $event->job->payload()
        );
    }
}
