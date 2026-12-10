<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\PanelImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ImportController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/Import', [
            'accounts' => User::query()->orderBy('name')->get(['id', 'name', 'email'])->map(fn (User $user): array => [
                'id' => $user->id,
                'label' => $user->name.' ('.$user->email.')',
            ])->values(),
            'formats' => ['cPanel tar.gz', 'DirectAdmin tar.gz'],
        ]);
    }

    public function store(Request $request, PanelImporter $importer): RedirectResponse
    {
        $data = $request->validate([
            'archive' => ['required', 'file', 'max:204800'],
            'account_id' => ['required', 'integer', 'exists:users,id'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $owner = User::query()->findOrFail((int) $data['account_id']);
        $path = $request->file('archive')?->getRealPath();

        if (! is_string($path)) {
            throw ValidationException::withMessages(['archive' => 'The upload could not be read.']);
        }

        if ($request->boolean('dry_run')) {
            $preview = $importer->preview($path);

            return back()
                ->with('info', 'Nothing was imported. The archive holds '.count($preview['domains']).' domain(s), '.$preview['mailboxes'].' mailbox(es) and '.$preview['sql_files'].' SQL file(s).')
                ->with('dryRun', [
                    'Panel: '.$preview['panel'],
                    'Domains: '.(implode(', ', $preview['domains']) ?: 'none'),
                    'New sites: '.$preview['websites'],
                    'Already on this server: '.(implode(', ', $preview['known']) ?: 'none'),
                    'Mailboxes: '.$preview['mailboxes'],
                    'SQL files: '.$preview['sql_files'],
                ]);
        }

        $result = $importer->import($path, $owner);

        ActivityLog::record(
            'account.imported',
            $result['websites'].' site(s), '.$result['mailboxes'].' mailbox(es), '.$result['databases'].' database(s) and '.$result['crons'].' cron job(s) were imported for '.$owner->email.'.',
            $owner,
            $result,
            $this->currentUser($request)->email,
            $this->currentUser($request)->id,
        );

        return back()
            ->with('success', $result['websites'].' site(s) and '.$result['mailboxes'].' mailbox(es) imported from the '.$result['panel'].' archive.')
            ->with('importSummary', $result)
            ->with('importNote', $result['note']);
    }
}
