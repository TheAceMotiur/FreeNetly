<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Website;
use App\Services\AccountLimits;
use App\Services\DomainManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WebsiteDomainController extends Controller
{
    public function __construct(
        private readonly DomainManager $domains,
        private readonly AccountLimits $limits,
    ) {}

    public function store(Request $request, Website $website): RedirectResponse
    {
        $user = $this->currentUser($request);
        abort_unless($website->isVisibleTo($user), 403);

        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253'],
            'kind' => ['required', Rule::in(DomainManager::KINDS)],
        ]);

        $this->limits->ensure($user, 'websites', 'domain', 'This account reached its website limit.');

        try {
            $created = $this->domains->add($website, (string) $data['domain'], (string) $data['kind']);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        ActivityLog::record(
            'domain.created',
            $created->domain.' was added as a '.$data['kind'].' of '.$website->domain.'.',
            $created,
            ['kind' => $data['kind']],
            $user->email,
            $user->id,
        );

        return back()->with('success', $created->domain.' was added. It has its own DNS zone and certificate.');
    }

    public function destroy(Request $request, Website $website, Website $domain): RedirectResponse
    {
        $user = $this->currentUser($request);
        abort_unless($website->isVisibleTo($user), 403);
        abort_unless($domain->parent_id === $website->id, 404);

        $name = $domain->domain;
        $domain->delete();

        ActivityLog::record(
            'domain.deleted',
            $name.' was removed from '.$website->domain.'.',
            $website,
            [],
            $user->email,
            $user->id,
        );

        return back()->with('success', $name.' was removed.');
    }
}
