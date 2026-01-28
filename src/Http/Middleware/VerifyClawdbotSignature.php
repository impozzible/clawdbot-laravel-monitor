<?php

namespace Clawdbot\Monitor\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyClawdbotSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $signature = $request->header('X-Clawdbot-Signature');
        $secret = config('clawdbot-monitor.webhook_secret');

        if (!$signature || !$secret) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $expectedSignature = hash_hmac('sha256', $request->getContent(), $secret);

        if (!hash_equals($expectedSignature, $signature)) {
            return response()->json(['error' => 'Invalid signature'], 403);
        }

        // Check IP allowlist if configured
        $allowedIps = config('clawdbot-monitor.debug.allowed_ips', []);
        if (!empty($allowedIps) && !in_array($request->ip(), $allowedIps)) {
            return response()->json(['error' => 'IP not allowed'], 403);
        }

        return $next($request);
    }
}
