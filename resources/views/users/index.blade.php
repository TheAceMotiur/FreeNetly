@extends('layouts.whm')

@section('title', 'Users')

@section('content')
    <div class="panel">
        <h2>Add a user</h2>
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
                    <input type="password" name="password" required minlength="8" autocomplete="new-password">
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
                Operators manage websites, databases, backups and cron jobs.
                Only admins can manage users, read the activity log and restore a backup.
            </p>
        </form>
    </div>

    <div class="panel">
        <h2>Users</h2>
        <table>
            <thead>
            <tr>
                <th>Name</th>
                <th>Email</th>
                <th>Role</th>
                <th>2FA</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @foreach ($users as $user)
                <tr>
                    <td>{{ $user->name }}</td>
                    <td class="muted">{{ $user->email }}</td>
                    <td>{{ ucfirst($user->role) }}</td>
                    <td>
                        @if ($user->hasTwoFactor())
                            <span class="badge ok">on</span>
                        @else
                            <span class="badge off">off</span>
                        @endif
                    </td>
                    <td>
                        <div class="row-actions">
                            @if (! auth()->user()->is($user))
                                <form method="POST" action="{{ route('users.destroy', $user) }}" class="inline"
                                      onsubmit="return confirm('Delete user {{ $user->email }}?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn danger small">Delete</button>
                                </form>
                            @else
                                <span class="muted" style="font-size:12px">This is you</span>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
