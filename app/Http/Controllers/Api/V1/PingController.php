<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class PingController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => [
                'ok' => true,
                'panel' => config('panel.version'),
                'host' => gethostname() ?: 'localhost',
                'time' => now()->toIso8601String(),
            ],
        ]);
    }
}
