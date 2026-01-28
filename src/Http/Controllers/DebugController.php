<?php

namespace Clawdbot\Monitor\Http\Controllers;

use Clawdbot\Monitor\Http\Middleware\VerifyClawdbotSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DebugController extends Controller
{
    public function __construct()
    {
        $this->middleware(VerifyClawdbotSignature::class);
    }

    /**
     * Execute a read-only query for debugging.
     *
     * POST /api/clawdbot/debug/query
     */
    public function query(Request $request): JsonResponse
    {
        if (!config('clawdbot-monitor.debug.allow_queries')) {
            return response()->json(['error' => 'Debug queries not enabled'], 403);
        }

        $validated = $request->validate([
            'sql' => 'required|string|max:5000',
            'bindings' => 'nullable|array',
            'connection' => 'nullable|string',
        ]);

        $sql = trim($validated['sql']);

        // Only allow SELECT queries
        if (!preg_match('/^\s*SELECT\s/i', $sql)) {
            return response()->json(['error' => 'Only SELECT queries are allowed'], 400);
        }

        // Block dangerous patterns
        $blocked = ['DROP', 'DELETE', 'UPDATE', 'INSERT', 'ALTER', 'TRUNCATE', 'CREATE', 'GRANT', 'EXECUTE', 'INTO OUTFILE', 'LOAD_FILE'];
        foreach ($blocked as $keyword) {
            if (preg_match('/\b' . preg_quote($keyword, '/') . '\b/i', $sql)) {
                return response()->json(['error' => "Blocked keyword: {$keyword}"], 400);
            }
        }

        try {
            $connection = $validated['connection'] ?? config('database.default');
            $results = DB::connection($connection)
                ->select($sql, $validated['bindings'] ?? []);

            Log::info('ClawdbotMonitor: Debug query executed', [
                'sql' => $sql,
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'results' => array_slice($results, 0, 100), // Limit results
                'count' => count($results),
                'truncated' => count($results) > 100,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get user context for debugging.
     *
     * POST /api/clawdbot/debug/user-context
     */
    public function userContext(Request $request): JsonResponse
    {
        if (!config('clawdbot-monitor.debug.allow_impersonation')) {
            return response()->json(['error' => 'User context not enabled'], 403);
        }

        $validated = $request->validate([
            'user_id' => 'required|integer',
            'include' => 'nullable|array',
            'include.*' => 'string',
        ]);

        try {
            $userModel = config('auth.providers.users.model', 'App\\Models\\User');
            $user = $userModel::find($validated['user_id']);

            if (!$user) {
                return response()->json(['error' => 'User not found'], 404);
            }

            $context = [
                'id' => $user->id,
                'email' => $user->email ?? null,
                'name' => $user->name ?? null,
                'created_at' => $user->created_at?->toISOString(),
                'updated_at' => $user->updated_at?->toISOString(),
            ];

            // Include additional relationships if requested
            $allowed = $validated['include'] ?? [];
            foreach ($allowed as $relation) {
                // Sanitize - only allow alphanumeric + underscore
                if (preg_match('/^[a-zA-Z_]+$/', $relation) && method_exists($user, $relation)) {
                    try {
                        $context[$relation] = $user->{$relation}()->latest()->take(20)->get()->toArray();
                    } catch (\Throwable) {
                        $context[$relation] = '[error loading]';
                    }
                }
            }

            Log::info('ClawdbotMonitor: User context requested', [
                'user_id' => $validated['user_id'],
                'ip' => $request->ip(),
            ]);

            return response()->json($context);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Get recent application logs.
     *
     * POST /api/clawdbot/debug/logs
     */
    public function logs(Request $request): JsonResponse
    {
        if (!config('clawdbot-monitor.debug.allow_queries')) {
            return response()->json(['error' => 'Debug not enabled'], 403);
        }

        $validated = $request->validate([
            'lines' => 'nullable|integer|min:1|max:500',
            'search' => 'nullable|string|max:200',
            'level' => 'nullable|string|in:emergency,alert,critical,error,warning,notice,info,debug',
        ]);

        try {
            $logFile = storage_path('logs/laravel.log');
            if (!file_exists($logFile)) {
                return response()->json(['error' => 'Log file not found'], 404);
            }

            $lines = $validated['lines'] ?? 100;
            $output = [];

            // Read last N lines
            $file = new \SplFileObject($logFile, 'r');
            $file->seek(PHP_INT_MAX);
            $totalLines = $file->key();
            $startLine = max(0, $totalLines - $lines);

            $file->seek($startLine);
            while (!$file->eof()) {
                $line = $file->fgets();
                if (!empty(trim($line))) {
                    // Filter by search term
                    if (!empty($validated['search'])) {
                        if (stripos($line, $validated['search']) === false) {
                            continue;
                        }
                    }
                    // Filter by level
                    if (!empty($validated['level'])) {
                        if (stripos($line, '.' . $validated['level']) === false) {
                            continue;
                        }
                    }
                    $output[] = trim($line);
                }
            }

            return response()->json([
                'lines' => array_slice($output, -$lines),
                'total_lines' => $totalLines,
                'log_file' => basename($logFile),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
}
