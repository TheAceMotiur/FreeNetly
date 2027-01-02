<?php

namespace App\Http\Controllers;

use App\Models\SubdomainReport;
use App\Support\Notifier;
use App\Support\Subdomains;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Public pages: report a free subdomain for abuse, and the short rules for
 * free subdomains.
 */
class SubdomainReportController extends Controller
{
    public function create(): View
    {
        return view('report-subdomain', [
            'reasons' => SubdomainReport::REASONS,
            'bases' => Subdomains::bases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253'],
            'reason' => ['required', 'string', Rule::in(array_keys(SubdomainReport::REASONS))],
            'details' => ['nullable', 'string', 'max:2000'],
            'reporter_email' => ['nullable', 'email', 'max:190'],
        ], [
            'domain.required' => 'Enter the subdomain you want to report, for example mysite.netly.im.',
            'reason.required' => 'Pick the reason for the report.',
        ]);

        $domain = strtolower(trim((string) $data['domain']));
        $domain = preg_replace('~^https?://~i', '', $domain) ?? $domain;
        $domain = rtrim($domain, '/');

        if (! Subdomains::isSubdomain($domain)) {
            return back()->withInput()->withErrors([
                'domain' => 'Enter a free subdomain like mysite.'.(Subdomains::bases()[0] ?? 'netly.im').'. Only free subdomains can be reported here.',
            ]);
        }

        SubdomainReport::create([
            'domain' => $domain,
            'reason' => $data['reason'],
            'details' => trim((string) ($data['details'] ?? '')) ?: null,
            'reporter_email' => trim((string) ($data['reporter_email'] ?? '')) ?: null,
            'ip' => $request->ip(),
            'status' => 'open',
        ]);

        Notifier::adminAlert(
            'subdomain-report:'.$domain,
            'New abuse report for '.$domain.'. Reason: '.SubdomainReport::REASONS[$data['reason']].'. Open Admin -> Subdomains to review it.'
        );

        return back()->with('status', 'Thank you. Your report about '.$domain.' is sent to our team. We check every report.');
    }

    public function rules(): View
    {
        return view('legal.subdomains', [
            'bases' => Subdomains::bases(),
        ]);
    }
}
