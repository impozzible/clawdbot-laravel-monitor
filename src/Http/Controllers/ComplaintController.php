<?php

namespace Clawdbot\Monitor\Http\Controllers;

use Clawdbot\Monitor\ClawdbotMonitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class ComplaintController extends Controller
{
    /**
     * Store a user complaint.
     *
     * POST /api/clawdbot/complaint
     *
     * Body:
     * - description: string (required) - What the user is experiencing
     * - category: string (optional) - e.g., "balance", "payment", "login"
     * - steps: string (optional) - Steps to reproduce
     * - expected: string (optional) - What they expected
     * - actual: string (optional) - What actually happened
     * - screenshot_url: string (optional) - Screenshot URL
     */
    public function store(Request $request, ClawdbotMonitor $monitor): JsonResponse
    {
        $validated = $request->validate([
            'description' => 'required|string|max:5000',
            'category' => 'nullable|string|max:100',
            'steps' => 'nullable|string|max:5000',
            'expected' => 'nullable|string|max:2000',
            'actual' => 'nullable|string|max:2000',
            'screenshot_url' => 'nullable|url|max:500',
        ]);

        $user = $request->user();

        $monitor->reportComplaint([
            'complaint' => $validated,
            'user' => $user ? [
                'id' => $user->getAuthIdentifier(),
                'email' => $user->email ?? null,
                'name' => $user->name ?? null,
            ] : null,
            'request' => [
                'url' => $request->header('Referer'),
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ],
        ]);

        return response()->json([
            'message' => 'Complaint received. Our team will investigate.',
            'reference' => uniqid('CLW-'),
        ], 201);
    }
}
