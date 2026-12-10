<?php

namespace App\Http\Controllers;

use App\Models\DatabaseInstance;
use App\Models\DatabaseUser;
use App\Models\RemoteMysqlHost;
use App\Models\User;
use App\Services\RemoteDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Remote database access hosts and the privileges of one database user.
 */
class RemoteDatabaseController extends Controller
{
    public function __construct(private readonly RemoteDatabase $remote) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['hosts' => $this->remote->payload($this->actor($request))]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'host' => ['required', 'string', 'max:45'],
            'note' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $task = $this->remote->allow($this->actor($request), (string) $data['host'], $data['note'] ?? null);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Remote access is host task #'.$task->id.'.');
    }

    public function destroy(Request $request, RemoteMysqlHost $remote): RedirectResponse
    {
        try {
            $task = $this->remote->revoke($this->actor($request), $remote);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'The address was removed as host task #'.$task->id.'.');
    }

    public function privileges(Request $request, DatabaseInstance $database, DatabaseUser $databaseUser): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($databaseUser->database_id === $database->id, 404);
        abort_unless($user->isAdmin() || (int) $database->user_id === $user->id, 403);

        $data = $request->validate([
            'privileges' => ['required', 'array', 'min:1'],
            'privileges.*' => ['string', 'max:24'],
        ]);

        try {
            $this->remote->privileges($databaseUser, $user, (array) $data['privileges']);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'The privileges of '.$databaseUser->username.' were queued.');
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
