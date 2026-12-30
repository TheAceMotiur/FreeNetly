<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Exceptions\IntegrationException;
use App\Models\Domain;
use App\Support\Activity;
use App\Support\DomainSync;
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

        $domains = $this->applySelection(
            Domain::with('user')
                ->when($q !== '', function ($query) use ($like) {
                    $query->where(function ($inner) use ($like) {
                        $inner->where('name', 'like', $like)
                            ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like));
                    });
                }),
            $request,
        )->latest()->get();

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

    /**
     * Refresh expiry dates and states from the registrar now.
     */
    public function sync(DomainSync $sync): RedirectResponse
    {
        try {
            $result = $sync->sync();
        } catch (IntegrationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        Activity::log(
            'domains.synced',
            'Domain sync checked '.$result['checked'].' domain(s): '.$result['updated'].' updated, '.$result['failed'].' failed.',
        );

        $message = 'Domain sync checked '.$result['checked'].' domain(s): '.$result['updated'].' updated, '.$result['skipped'].' unchanged, '.$result['failed'].' failed.';

        if ($result['errors'] !== []) {
            return back()->with('error', $message.' First error: '.$result['errors'][0]);
        }

        return back()->with('status', $message);
    }

    public function destroy(Domain $domain): RedirectResponse
    {
        $name = $domain->name;
        $domain->delete();
        Activity::log('domain.released', 'Released domain '.$name);

        return back()->with('status', $name.' is released and can be sold again.');
    }

    /**
     * Release several domains from the list page so the names can be sold again.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ], [
            'ids.required' => 'Tick at least one domain.',
            'ids.min' => 'Tick at least one domain.',
        ]);

        $domains = Domain::whereIn('id', $data['ids'])->get();

        foreach ($domains as $domain) {
            $name = $domain->name;
            $domain->delete();
            Activity::log('domain.released', 'Released domain '.$name);
        }

        return back()->with('status', $domains->count().' domain(s) are released and can be sold again.');
    }

    /**
     * Restrict a query to the ticked IDs from the list page.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Domain>  $query
     * @return \Illuminate\Database\Eloquent\Builder<Domain>
     */
    private function applySelection($query, Request $request)
    {
        $ids = array_values(array_filter(
            (array) $request->query('ids', []),
            fn ($id) => is_scalar($id) && ctype_digit((string) $id),
        ));

        if ($ids !== []) {
            $query->whereIn('id', array_map('intval', $ids));
        }

        return $query;
    }
}
