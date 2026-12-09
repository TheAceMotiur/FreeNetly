<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiRequestLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ApiLogController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $status = $request->query('status');
        $query = ApiRequestLog::query()->with(['token:id,name', 'user:id,email'])->latest('id');

        if ($status !== null && $status !== '' && ctype_digit((string) $status)) {
            $query->where('status', (int) $status);
        }

        return Inertia::render('admin/ApiLog', [
            'calls' => $query->limit(200)->get()->map(fn (ApiRequestLog $log): array => [
                'id' => $log->id,
                'method' => $log->method,
                'path' => $log->path,
                'status' => $log->status,
                'ip' => $log->ip,
                'token' => $log->token?->name,
                'account' => $log->user?->email,
                'at' => $log->created_at?->format('M j, Y H:i:s'),
            ])->values(),
            'summary' => [
                'today' => ApiRequestLog::query()->where('created_at', '>=', now()->startOfDay())->count(),
                'failed' => ApiRequestLog::query()->where('status', '>=', 400)->where('created_at', '>=', now()->subDay())->count(),
                'tokens' => ApiRequestLog::query()->whereNotNull('api_token_id')->distinct()->count('api_token_id'),
            ],
            'filter' => $status,
        ]);
    }
}
