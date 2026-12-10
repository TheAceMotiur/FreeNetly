<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ApiSurface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class ApiDocsController extends Controller
{
    public function __construct(private readonly ApiSurface $api) {}

    public function openapi(): JsonResponse
    {
        return response()->json($this->api->openapi());
    }

    public function download(): Response
    {
        return response(json_encode($this->api->openapi(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), 200, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => 'attachment; filename="freenetly-openapi.json"',
        ]);
    }
}
