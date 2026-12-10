<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Services\GitDeploy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * GitHub, GitLab or Gitea posts here after a push. The signature must match
 * the site secret before anything is queued.
 */
class GitWebhookController extends Controller
{
    public function __construct(private readonly GitDeploy $git) {}

    public function handle(Request $request, Website $website): JsonResponse
    {
        $signature = (string) ($request->header('X-Hub-Signature-256') ?: $request->header('X-Gitea-Signature') ?: '');

        try {
            $deployment = $this->git->webhook($website, $signature, $request->getContent());
        } catch (ValidationException $exception) {
            return response()->json(['message' => $exception->validator->errors()->first()], 403);
        }

        return response()->json(['deployment' => $deployment->id, 'status' => $deployment->status], 202);
    }
}
