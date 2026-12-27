@extends('layouts.app')

@section('title', 'API keys')

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Account</span>
        <h1>API keys.</h1>
        <p>Use a key to read your domains, invoices, hosting accounts, orders and tickets from your own script.</p>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        <div style="max-width: 860px;">
            @if ($newKey)
                <div class="card" style="margin-bottom: 18px; border-color: rgba(250, 204, 21, 0.45);">
                    <span class="eyebrow">Copy your new key now</span>
                    <div class="cell-title" style="margin-top: 10px;">{{ $newKeyName }}</div>
                    <p class="hint" style="margin-top: 6px;">This key is shown only one time. Store it in a safe place.</p>
                    <div class="mono" style="margin-top: 10px; padding: 12px; border: 1px solid var(--border-soft); border-radius: 8px; word-break: break-all;">{{ $newKey }}</div>
                </div>
            @endif

            <form method="POST" action="{{ route('api-keys.store') }}" class="card" style="margin-bottom: 18px;">
                @csrf
                <span class="eyebrow">New key</span>
                <h2 style="margin-top: 12px; font-size: 22px;">Make an API key</h2>
                <div class="form-grid" style="margin-top: 14px;">
                    <div class="field full">
                        <label for="key_name">Name</label>
                        <input id="key_name" type="text" name="name" class="input" value="{{ old('name') }}" required maxlength="80" placeholder="Backup script or billing export">
                        @error('name') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="form-actions" style="margin-top: 12px;">
                    <button type="submit" class="btn btn-light btn-sm">Create API key</button>
                </div>
            </form>

            <div class="card" style="margin-bottom: 18px;">
                <span class="eyebrow">Your keys</span>
                @if ($keys->isEmpty())
                    <p class="hint" style="margin-top: 12px;">You have no API keys yet.</p>
                @else
                    <div class="table-wrap" style="margin-top: 14px;">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Key start</th>
                                    <th>Status</th>
                                    <th>Last used</th>
                                    <th>Created</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($keys as $key)
                                    <tr>
                                        <td class="cell-title">{{ $key->name }}</td>
                                        <td class="mono muted">{{ $key->token_prefix }}…</td>
                                        <td>
                                            <span class="badge badge-{{ $key->isActive() ? 'active' : 'cancelled' }}">{{ $key->isActive() ? 'Active' : 'Revoked' }}</span>
                                        </td>
                                        <td class="num muted">{{ $key->last_used_at?->format('M j, Y H:i') ?? 'Never' }}</td>
                                        <td class="num muted">{{ $key->created_at->format('M j, Y') }}</td>
                                        <td>
                                            @if ($key->isActive())
                                                <form method="POST" action="{{ route('api-keys.revoke', $key) }}" onsubmit="return confirm('Revoke API key {{ $key->name }}? Apps that use it stop working.');">
                                                    @csrf
                                                    <button type="submit" class="btn btn-outline btn-sm">Revoke</button>
                                                </form>
                                            @else
                                                <span class="muted">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="card">
                <span class="eyebrow">How to use it</span>
                <h2 style="margin-top: 12px; font-size: 22px;">Read your data</h2>
                <p class="hint" style="margin-top: 8px;">Send the key in the <span class="mono">Authorization</span> header with the word Bearer, or in the <span class="mono">X-API-Key</span> header. The API only reads data. It cannot change anything.</p>
                <div class="mono" style="margin-top: 12px; padding: 12px; border: 1px solid var(--border-soft); border-radius: 8px; white-space: pre-wrap; font-size: 13px;">curl {{ url('/api/v1/me') }} \
  -H "Authorization: Bearer YOUR_KEY"</div>
                <ul class="hint" style="margin-top: 12px; padding-left: 18px; line-height: 1.9;">
                    <li><span class="mono">GET /api/v1/me</span> — your name, email and credit</li>
                    <li><span class="mono">GET /api/v1/domains</span> — your domain names</li>
                    <li><span class="mono">GET /api/v1/invoices</span> — your invoices</li>
                    <li><span class="mono">GET /api/v1/hosting-accounts</span> — your hosting accounts</li>
                    <li><span class="mono">GET /api/v1/orders</span> — your orders and services</li>
                    <li><span class="mono">GET /api/v1/tickets</span> — your support tickets</li>
                </ul>
                <p class="hint" style="margin-top: 12px;">Each key is limited to 60 requests per minute. Keep your key private. If a key leaks, revoke it and make a new one.</p>
            </div>
        </div>
    </div>
</section>
@endsection
