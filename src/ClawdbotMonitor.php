<?php

namespace Clawdbot\Monitor;

use Clawdbot\Monitor\Jobs\SendReportJob;
use Illuminate\Support\Facades\Log;

class ClawdbotMonitor
{
    protected ?string $projectId;
    protected ?string $webhookUrl;
    protected ?string $webhookSecret;

    public function __construct(?string $projectId, ?string $webhookUrl, ?string $webhookSecret)
    {
        $this->projectId = $projectId;
        $this->webhookUrl = $webhookUrl;
        $this->webhookSecret = $webhookSecret;
    }

    /**
     * Report an exception.
     */
    public function reportException(\Throwable $exception, array $context = []): void
    {
        $this->send('exception', [
            'class' => get_class($exception),
            'message' => $exception->getMessage(),
            'code' => $exception->getCode(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => $this->formatTrace($exception),
            'previous' => $exception->getPrevious() ? [
                'class' => get_class($exception->getPrevious()),
                'message' => $exception->getPrevious()->getMessage(),
            ] : null,
            'context' => $context,
        ]);
    }

    /**
     * Report slow queries.
     */
    public function reportSlowQueries(array $queries): void
    {
        $this->send('slow_queries', [
            'queries' => $queries,
            'count' => count($queries),
        ]);
    }

    /**
     * Report a failed job.
     */
    public function reportFailedJob(string $jobClass, string $connection, string $queue, \Throwable $exception, array $payload = []): void
    {
        $this->send('failed_job', [
            'job' => $jobClass,
            'connection' => $connection,
            'queue' => $queue,
            'exception' => [
                'class' => get_class($exception),
                'message' => $exception->getMessage(),
                'trace' => $this->formatTrace($exception),
            ],
            'payload' => $this->sanitizePayload($payload),
        ]);
    }

    /**
     * Report a user complaint.
     */
    public function reportComplaint(array $data): void
    {
        $this->send('complaint', $data);
    }

    /**
     * Report a custom event.
     */
    public function reportEvent(string $event, array $data = []): void
    {
        $this->send('custom_event', [
            'event' => $event,
            'data' => $data,
        ]);
    }

    /**
     * Report application health metrics.
     */
    public function reportHealth(array $metrics): void
    {
        $this->send('health', $metrics);
    }

    /**
     * Send a report to Clawdbot.
     */
    protected function send(string $type, array $data): void
    {
        if (!$this->webhookUrl) {
            Log::warning('ClawdbotMonitor: No webhook URL configured');
            return;
        }

        $payload = [
            'type' => $type,
            'project_id' => $this->projectId,
            'environment' => app()->environment(),
            'server' => [
                'hostname' => gethostname(),
                'ip' => request()?->server('SERVER_ADDR'),
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
            ],
            'timestamp' => now()->toISOString(),
            'data' => $data,
        ];

        if (config('clawdbot-monitor.reporting.queue')) {
            SendReportJob::dispatch($payload)
                ->onQueue(config('clawdbot-monitor.reporting.queue_name', 'default'));
        } else {
            $this->sendSync($payload);
        }
    }

    /**
     * Send payload synchronously.
     */
    public function sendSync(array $payload): bool
    {
        try {
            $json = json_encode($payload, JSON_THROW_ON_ERROR);
            $signature = hash_hmac('sha256', $json, $this->webhookSecret ?? '');

            $response = \Illuminate\Support\Facades\Http::timeout(
                config('clawdbot-monitor.reporting.timeout', 30)
            )
                ->connectTimeout(
                    config('clawdbot-monitor.reporting.connect_timeout', 10)
                )
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Clawdbot-Signature' => $signature,
                    'X-Clawdbot-Project' => $this->projectId ?? '',
                ])
                ->retry(
                    config('clawdbot-monitor.reporting.retries', 3),
                    100,
                    throw: false
                )
                ->post($this->webhookUrl, $payload);

            if (!$response->successful()) {
                Log::warning('ClawdbotMonitor: Failed to send report', [
                    'status' => $response->status(),
                    'type' => $payload['type'] ?? 'unknown',
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('ClawdbotMonitor: Error sending report', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Format exception trace.
     */
    protected function formatTrace(\Throwable $exception): array
    {
        $limit = config('clawdbot-monitor.exceptions.stack_trace_limit', 50);

        return collect($exception->getTrace())
            ->take($limit)
            ->map(function ($frame) {
                return [
                    'file' => $frame['file'] ?? null,
                    'line' => $frame['line'] ?? null,
                    'class' => $frame['class'] ?? null,
                    'function' => $frame['function'] ?? null,
                ];
            })
            ->toArray();
    }

    /**
     * Sanitize sensitive data from payloads.
     */
    protected function sanitizePayload(array $payload): array
    {
        $sensitive = ['password', 'secret', 'token', 'key', 'api_key', 'authorization', 'credit_card', 'card_number', 'cvv'];

        return collect($payload)->map(function ($value, $key) use ($sensitive) {
            if (is_string($key)) {
                foreach ($sensitive as $pattern) {
                    if (stripos($key, $pattern) !== false) {
                        return '[REDACTED]';
                    }
                }
            }

            if (is_array($value)) {
                return $this->sanitizePayload($value);
            }

            return $value;
        })->toArray();
    }
}
