@extends('layouts.whm')

@section('title', 'Panel users')

@section('content')
    <div class="panel">
        <h2>Add a panel user</h2>
        <form method="POST" action="{{ route('users.store') }}">
            @csrf
            <div class="field">
                <label>
                    Name
                    <input type="text" name="name" value="{{ old('name') }}" required>
                </label>
                <label>
                    Email
                    <input type="email" name="email" value="{{ old('email') }}" required>
                </label>
                <label>
                    Password
                    <input type="password" name="password" required minlength="12" autocomplete="new-password"
                           placeholder="12 characters, letters and numbers">
                </label>
                <label style="max-width:160px">
                    Role
                    <select name="role">
                        <option value="operator" @selected(old('role') === 'operator')>Operator</option>
                        <option value="admin" @selected(old('role') === 'admin')>Admin</option>
                    </select>
                </label>
                <button type="submit" class="btn">Add user</button>
            </div>
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                Panel users are separate from hosting accounts. An admin can open WHM. An
                operator can use the user panel only. To give a person a website, create a
                hosting account on the <a href="{{ route('accounts.index') }}">Accounts</a> page.
            </p>
        </form>
    </div>

    <div class="panel">
        <h2>Panel users ({{ $users->total() }})</h2>

        <form method="GET" action="{{ route('users.index') }}" class="field" style="margin-bottom:12px">
            <label style="max-width:300px">
                Search
                <input type="search" name="q" value="{{ $search }}" placeholder="name or email">
            </label>
            <label style="max-width:180px">
                Role
                <select name="role">
                    <option value="">Every role</option>
                    <option value="admin" @selected($role === 'admin')>Admin</option>
                    <option value="operator" @selected($role === 'operator')>Operator</option>
                </select>
            </label>
            <button type="submit" class="btn small">Filter</button>
            @if ($search !== '' || $role !== '')
                <a class="btn ghost small" href="{{ route('users.index') }}">Clear</a>
            @endif
        </form>

        <table class="panel-user-table">
            <thead>
            <tr>
                <th>Name</th>
                <th>Login</th>
                <th>Role</th>
                <th>2FA</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($users as $user)
                <tr>
                    <td data-label="Name">{{ $user->name }}</td>
                    <td class="muted" data-label="Login">
                        @if ($user->isSystemUser())
                            Server user: {{ $user->system_username }}
                        @else
                            {{ $user->email }}
                        @endif
                        <div style="font-size:12px">
                            Last in: {{ $user->last_login_at?->format('Y-m-d H:i') ?? 'never' }}
                            @if ($user->last_login_ip)
                                from {{ $user->last_login_ip }}
                            @endif
                        </div>
                    </td>
                    <td data-label="Role">{{ ucfirst($user->role) }}</td>
                    <td data-label="2FA">
                        @if ($user->hasTwoFactor())
                            <span class="badge ok">on</span>
                        @else
                            <span class="badge off">off</span>
                        @endif
                    </td>
                    <td class="user-actions">
                        <div class="row-actions">
                            @unless ($user->isSystemUser())
                                <details class="more">
                                    <summary class="btn ghost small">Edit</summary>
                                    <div class="more-box">
                                        <form method="POST" action="{{ route('users.update', $user) }}">
                                            @csrf
                                            <label>
                                                Name
                                                <input type="text" name="name" value="{{ $user->name }}" required maxlength="100">
                                            </label>
                                            <label>
                                                Email
                                                <input type="email" name="email" value="{{ $user->email }}" required>
                                            </label>
                                            <label>
                                                Role
                                                <select name="role">
                                                    <option value="operator" @selected($user->role === 'operator')>Operator</option>
                                                    <option value="admin" @selected($user->role === 'admin')>Admin</option>
                                                </select>
                                            </label>
                                            <label>
                                                New password (leave empty to keep it)
                                                <input type="password" name="password" minlength="12" autocomplete="new-password"
                                                       placeholder="12 characters or more">
                                            </label>
                                            <button type="submit" class="btn small">Save user</button>
                                        </form>
                                    </div>
                                </details>
                            @else
                                <span class="muted" style="font-size:12px">Server login</span>
                            @endunless

                            @if ($user->hasTwoFactor())
                                <form method="POST" action="{{ route('users.two-factor.reset', $user) }}" class="inline"
                                      onsubmit="return confirm('Turn two factor off for {{ $user->email }}? Use this only when the phone is lost.');">
                                    @csrf
                                    <button type="submit" class="btn ghost small">Reset 2FA</button>
                                </form>
                            @endif

                            @if (! auth()->user()->is($user))
                                @unless ($user->isSystemUser())
                                    <form method="POST" action="{{ route('users.destroy', $user) }}" class="inline"
                                          onsubmit="return confirm('Delete user {{ $user->email }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn danger small">Delete</button>
                                    </form>
                                @endunless
                            @else
                                <span class="muted" style="font-size:12px">This is you</span>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="muted user-empty">
                        {{ $search !== '' || $role !== '' ? 'No panel user matches this filter.' : 'No panel user exists yet.' }}
                    </td>
                </tr>
            @endforelse
            </tbody>
        </table>

        @if ($users->hasPages())
            <div class="pager">
                <div>
                    @if ($users->previousPageUrl())
                        <a class="btn ghost small" href="{{ $users->previousPageUrl() }}">Previous</a>
                    @endif
                </div>
                <div class="muted" style="font-size:13px">Page {{ $users->currentPage() }} of {{ $users->lastPage() }}</div>
                <div>
                    @if ($users->nextPageUrl())
                        <a class="btn ghost small" href="{{ $users->nextPageUrl() }}">Next</a>
                    @endif
                </div>
            </div>
        @endif
    </div>
@endsection
