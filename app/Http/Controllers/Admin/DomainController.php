<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DomainController extends Controller
{
    public function index(): View
    {
        return view('admin.domains.index', [
            'domains' => Domain::with('user')->latest()->paginate(15),
        ]);
    }

    public function export(): StreamedResponse
    {
        $domains = Domain::with('user')->latest()->get();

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
