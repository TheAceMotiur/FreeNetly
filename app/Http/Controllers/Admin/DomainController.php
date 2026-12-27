<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DomainController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $domains = Domain::with('user')
            ->when($q !== '', function ($query) use ($like) {
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like));
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.domains.index', [
            'domains' => $domains,
            'q' => $q,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $domains = Domain::with('user')
            ->when($q !== '', function ($query) use ($like) {
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like));
                });
            })
            ->latest()
            ->get();

        return response()->streamDownload(function () use ($domains) {
            $out = fopen('php://output', 'w');

            fputcsv($out, ['ID', 'Domain', 'TLD', 'Owner', 'Email', 'Status', 'Registrar', 'Registered', 'Expires']);

            foreach ($domains as $domain) {
                fputcsv($out, [
                    $domain->id,
                    $domain->name,
                    $domain->tld,
                    $domain->user->name ?? 'Deleted user',
                    $domain->user->email ?? '',
                    $domain->status,
                    $domain->registrar ?? '',
                    $domain->registered_at?->format('Y-m-d') ?? '',
                    $domain->expires_at?->format('Y-m-d') ?? '',
                ]);
            }

            fclose($out);
        }, 'domains-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function destroy(Domain $domain): RedirectResponse
    {
        $name = $domain->name;
        $domain->delete();
        Activity::log('domain.released', 'Released domain '.$name);

        return back()->with('status', $name.' is released and can be sold again.');
    }
}
