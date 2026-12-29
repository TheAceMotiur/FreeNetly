@extends('layouts.admin')

@section('title', 'Hosting account '.$account->domain)

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Hosting account</span>
        <h1>{{ $account->domain }}.</h1>
        <p>Live details and controls for this account on the FreeNetly panel.</p>
    </div>
    <div class="actions" style="flex-wrap: wrap;">
        <a href="{{ route('admin.hosting-accounts.index') }}" class="btn btn-outline btn-sm">Back to accounts</a>
        @unless ($account->isSuspended())
            <form method="POST" action="{{ route('admin.hosting-accounts.login', [$account, 'panel']) }}">
                @csrf
                <button type="submit" class="btn btn-dark btn-sm">Open panel</button>
            </form>
            <form method="POST" action="{{ route('admin.hosting-accounts.login', [$account, 'webmail']) }}">
                @csrf
                <button type="submit" class="btn btn-outline btn-sm">Open webmail</button>
            </form>
        @endunless
    </div>
</div>

@if (session('reset_link'))
    <div class="card" style="margin-bottom: 16px;">
        <span class="eyebrow">Password reset link</span>
        <p class="mono" style="margin-top: 8px; word-break: break-all;">{{ session('reset_link') }}</p>
    </div>
@endif

<div class="admin-stats">
    <div class="mini-stat">
        <b>{{ $account->username }}</b>
        <span>Panel username</span>
    </div>
    <div class="mini-stat">
        <b>{{ $account->package ?? '—' }}</b>
        <span>Package</span>
    </div>
    <div class="mini-stat">
        <b>{{ $details['disk_used'] ?? ($account->disk_used ?? '—') }}</b>
        <span>Disk used @if (! empty($details['disk_limit'])) of {{ $details['disk_limit'] }} @endif</span>
    </div>
    <div class="mini-stat">
        <b>{{ $account->isSuspended() ? 'Suspended' : 'Active' }}</b>
        <span>Status</span>
    </div>
</div>

<div class="card" style="margin-bottom: 18px;">
    <span class="eyebrow">Account actions</span>
    <div class="form-grid" style="margin-top: 14px;">
        <div class="field">
            <label>New password</label>
            <form method="POST" action="{{ route('admin.hosting-accounts.password', $account) }}" onsubmit="return confirm('Set a new password for {{ $account->domain }} and email it to the customer?');">
                @csrf
                <button type="submit" class="btn btn-outline btn-sm">New password and email it</button>
            </form>
            <p class="hint">The panel makes a strong password and sends it to {{ $account->email ?? 'the customer' }}.</p>
        </div>
        <div class="field">
            <label>Password reset link</label>
            <form method="POST" action="{{ route('admin.hosting-accounts.reset-link', $account) }}">
                @csrf
                <button type="submit" class="btn btn-outline btn-sm">Make reset link</button>
            </form>
            <p class="hint">A one-time link that opens the panel password page.</p>
        </div>
        <div class="field">
            <label for="package">Change package</label>
            @if ($packages->isEmpty())
                <p class="hint">No packages are synced. Use Sync packages in Integrations first.</p>
            @else
                <form method="POST" action="{{ route('admin.hosting-accounts.package', $account) }}" class="actions">
                    @csrf
                    <select name="package" id="package" class="select select-sm" aria-label="New package for {{ $account->domain }}">
                        @foreach ($packages as $package)
                            <option value="{{ $package }}" @selected(strcasecmp($account->package ?? '', $package) === 0)>{{ $package }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-outline btn-sm">Change package</button>
                </form>
                <p class="hint">The account must fit in the new package.</p>
            @endif
        </div>
        <div class="field">
            <label>Suspend or resume</label>
            @if ($account->isSuspended())
                <form method="POST" action="{{ route('admin.hosting-accounts.resume', $account) }}">
                    @csrf
                    <button type="submit" class="btn btn-outline btn-sm">Resume account</button>
                </form>
            @else
                <form method="POST" action="{{ route('admin.hosting-accounts.suspend', $account) }}" onsubmit="return confirm('Suspend {{ $account->domain }} on the panel?');">
                    @csrf
                    <button type="submit" class="btn btn-danger btn-sm">Suspend account</button>
                </form>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ route('admin.hosting-accounts.terminate', $account) }}" style="margin-top: 18px; border-top: 1px solid #e5e5e5; padding-top: 14px;" onsubmit="return confirm('Remove {{ $account->domain }} from the panel? This cannot be undone.');">
        @csrf
        <label class="check">
            <input type="checkbox" name="delete_files" value="1"> Delete the site files on the panel
        </label>
        <p class="hint">Without this tick, the panel archives the site files.</p>
        <button type="submit" class="btn btn-danger btn-sm" style="margin-top: 8px;">Remove from panel</button>
    </form>
</div>

<div class="card" style="margin-bottom: 18px;">
    <span class="eyebrow">Sites</span>
    @if (empty($details['sites']))
        <p class="hint" style="margin-top: 10px;">No websites on this account.</p>
    @else
        <div class="table-wrap" style="margin-top: 12px;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Domain</th>
                        <th>PHP</th>
                        <th>HTTPS</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($details['sites'] as $site)
                        <tr>
                            <td class="cell-title">{{ $site['domain'] ?? '—' }}</td>
                            <td class="muted">{{ $site['php_version'] ?? '—' }}</td>
                            <td>
                                @if (! empty($site['https']))
                                    <span class="badge badge-active">On</span>
                                @else
                                    <span class="badge badge-pending">Off</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<div class="card" style="margin-bottom: 18px;">
    <span class="eyebrow">Databases</span>
    @if (empty($details['databases']))
        <p class="hint" style="margin-top: 10px;">No databases on this account.</p>
    @else
        <div class="table-wrap" style="margin-top: 12px;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Database</th>
                        <th>User</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($details['databases'] as $database)
                        <tr>
                            <td class="cell-title">{{ $database['name'] ?? '—' }}</td>
                            <td class="mono muted">{{ $database['username'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<div class="card">
    <span class="eyebrow">Mailboxes</span>
    @if (empty($details['mailboxes']))
        <p class="hint" style="margin-top: 10px;">No mailboxes on this account.</p>
    @else
        <div class="table-wrap" style="margin-top: 12px;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Email</th>
                        <th>Quota</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($details['mailboxes'] as $mailbox)
                        <tr>
                            <td class="cell-title">{{ $mailbox['email'] ?? '—' }}</td>
                            <td class="num muted">{{ $mailbox['quota_mb'] ?? '—' }} MB</td>
                            <td>
                                @if (! empty($mailbox['active']))
                                    <span class="badge badge-active">Active</span>
                                @else
                                    <span class="badge badge-pending">Off</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
