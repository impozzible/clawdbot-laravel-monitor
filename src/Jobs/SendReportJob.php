<?php

namespace Clawdbot\Monitor\Jobs;

use Clawdbot\Monitor\ClawdbotMonitor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [10, 30, 60];

    public function __construct(
        public array $payload
    ) {}

    public function handle(ClawdbotMonitor $monitor): void
    {
        $monitor->sendSync($this->payload);
    }

    public function failed(\Throwable $exception): void
    {
        \Illuminate\Support\Facades\Log::error('ClawdbotMonitor: Failed to send report after retries', [
            'type' => $this->payload['type'] ?? 'unknown',
            'error' => $exception->getMessage(),
        ]);
    }
}
