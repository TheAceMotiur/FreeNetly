@extends('layouts.app')

@section('title', 'API tokens')

@section('content')
    @if (session('plain_token'))
        <div class="panel" style="border-color:#0f8a5f">
            <h2>Copy the new token now</h2>
            <p class="muted" style="font-size:13px;margin:0 0 10px">
                The panel shows this value one time. Store it in your script, not in a public place.
            </p>
            <p><code style="word-break:break-all;font-size:14px">{{ session('plain_token') }}</code></p>
        </div>
    @endif

    <div class="panel">
        <h2>Create a token</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            A token lets a script use the API. Choose read only for reports, or read and write
            to change data. Send it as <code>Authorization: Bearer fn_...</code> to <code>/api/v1</code>.
            Routes for an account: <code>GET /sites</code>, <code>GET /usage</code>,
            <code>GET /mailboxes</code>, <code>POST /sites</code>, <code>POST /mailboxes</code>
            and <code>DELETE /mailboxes/{id}</code>. A removed token stops at once.
            <a href="{{ route('account.show') }}">Back to account</a>
        </p>
        <form method="POST" action="{{ route('api-tokens.store') }}">
            @csrf
            <div class="field">
                <label>
                    Token name
                    <input type="text" name="name" value="{{ old('name') }}" placeholder="backup script" required maxlength="80">
                </label>
                <label style="max-width:220px">
                    Access
                    <select name="scopes">
                        <option value="read" @selected(old('scopes', 'read') === 'read')>Read only</option>
                        <option value="read,write" @selected(old('scopes') === 'read,write')>Read and write</option>
                    </select>
                </label>
                <button type="submit" class="btn">Create token</button>
            </div>
            <p class="muted" style="font-size:12px;margin:0 0 12px">
                A read-only token can list data and cannot change anything. A read and write token can also create and remove items.
            </p>
        </form>
    </div>

    <div class="panel">
        <h2>Your tokens ({{ $tokens->count() }})</h2>
        <table>
            <thead>
            <tr>
                <th>Name</th>
                <th>Access</th>
                <th>Created</th>
                <th>Last used</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($tokens as $token)
                <tr>
                    <td>{{ $token->name }}</td>
                    <td><span class="badge {{ $token->canWrite() ? 'ok' : 'off' }}">{{ $token->scopeLabel() }}</span></td>
                    <td class="muted">{{ $token->created_at?->format('Y-m-d H:i') }}</td>
                    <td class="muted">{{ $token->last_used_at?->format('Y-m-d H:i') ?? 'never' }}</td>
                    <td style="text-align:right">
                        <form method="POST" action="{{ route('api-tokens.destroy', $token) }}" class="inline"
                              onsubmit="return confirm('Remove the token {{ $token->name }}? Scripts that use it stop at once.');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn danger small">Remove</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="muted">No tokens yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
