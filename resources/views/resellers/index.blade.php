@extends('layouts.whm')

@section('title', 'Resellers')

@section('content')
    <div class="panel">
        <h2>Make an account a reseller</h2>

        @if ($accounts->isEmpty())
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                Every hosting account is already a reseller, or no account exists yet.
                Create an account on the <a href="{{ route('accounts.index') }}">Accounts</a> page first.
            </p>
        @else
            <form method="POST" action="{{ route('resellers.store') }}">
                @csrf
                <div class="field">
                    <label>
                        Account
                        <select name="account_id" required>
                            @foreach ($accounts as $account)
                                <option value="{{ $account->id }}" @selected(old('account_id') == $account->id)>
                                    {{ $account->domain }} ({{ $account->email }})
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label style="max-width:150px">
                        Max accounts
                        <input type="number" name="max_accounts" value="{{ old('max_accounts', 5) }}" min="1" max="1000" required>
                    </label>
                    <label style="max-width:150px">
                        Disk budget (MB)
                        <input type="number" name="disk_mb" value="{{ old('disk_mb', 10240) }}" min="100" required>
                    </label>
                    <label style="max-width:170px">
                        Bandwidth budget (MB)
                        <input type="number" name="bandwidth_mb" value="{{ old('bandwidth_mb', 102400) }}" min="1024" required>
                    </label>
                    <button type="submit" class="btn">Make reseller</button>
                </div>
                <p class="muted" style="font-size:13px;margin:0 0 12px">
                    The reseller makes accounts on port {{ config('panel.port') }}. The disk and
                    bandwidth budgets cover the packages of the accounts it makes. The
                    reseller's own website does not use these budgets.
                </p>
            </form>
        @endif
    </div>

    <div class="panel">
        <h2>Resellers</h2>
        <table class="admin-reseller-table">
            <thead>
            <tr>
                <th>Account</th>
                <th>Accounts</th>
                <th>Disk</th>
                <th>Bandwidth</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($resellers as $reseller)
                <tr>
                    <td data-label="Account">
                        {{ $reseller->domain }}
                        <div class="muted" style="font-size:12px">{{ $reseller->email }}</div>
                    </td>
                    <td class="muted" data-label="Accounts">
                        {{ $reseller->sub_accounts_count }}/{{ $reseller->reseller_max_accounts }}
                    </td>
                    <td class="muted" data-label="Disk">
                        {{ number_format($reseller->resellerDiskUsedMb() / 1024, 1) }} /
                        {{ number_format($reseller->reseller_disk_mb / 1024, 0) }} GB
                    </td>
                    <td class="muted" data-label="Bandwidth">
                        {{ number_format($reseller->resellerBandwidthUsedMb() / 1024, 0) }} /
                        {{ number_format($reseller->reseller_bandwidth_mb / 1024, 0) }} GB
                    </td>
                    <td class="admin-reseller-actions">
                        <details class="more">
                            <summary class="btn ghost small">Manage</summary>
                            <div class="more-box">
                                <form method="POST" action="{{ route('resellers.limits', $reseller) }}" class="inline">
                                    @csrf
                                    <div style="display:flex;flex-direction:column;gap:4px;font-size:11px;color:var(--muted)">
                                        Max accounts
                                        <input type="number" name="max_accounts" value="{{ $reseller->reseller_max_accounts }}"
                                               min="1" max="1000" aria-label="Max accounts for {{ $reseller->domain }}">
                                    </div>
                                    <div style="display:flex;flex-direction:column;gap:4px;font-size:11px;color:var(--muted)">
                                        Disk MB
                                        <input type="number" name="disk_mb" value="{{ $reseller->reseller_disk_mb }}"
                                               min="100" max="10485760" aria-label="Disk MB for {{ $reseller->domain }}">
                                    </div>
                                    <div style="display:flex;flex-direction:column;gap:4px;font-size:11px;color:var(--muted)">
                                        Bandwidth MB
                                        <input type="number" name="bandwidth_mb" value="{{ $reseller->reseller_bandwidth_mb }}"
                                               min="1024" max="10485760" aria-label="Bandwidth MB for {{ $reseller->domain }}">
                                    </div>
                                    <button type="submit" class="btn ghost small">Save limits</button>
                                </form>

                                <form method="POST" action="{{ route('resellers.revoke', $reseller) }}" class="inline"
                                      onsubmit="return confirm('Take the reseller rights away from {{ $reseller->domain }}?');">
                                    @csrf
                                    <button type="submit" class="btn danger small">Remove reseller</button>
                                </form>
                            </div>
                        </details>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="muted admin-reseller-empty">No reseller exists yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
