@extends('layouts.admin')

@section('title', 'Customers')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Customers.</h1>
        <p>All accounts. Give or remove admin access with the is_admin flag.</p>
    </div>
</div>

<div class="table-wrap">
    <table class="table">
        <thead>
            <tr>
                <th>Name</th>
                <th>Email</th>
                <th>Orders</th>
                <th>Domains</th>
                <th>Joined</th>
                <th>Role</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($users as $user)
                <tr>
                    <td class="cell-title">{{ $user->name }} @if ($user->id === auth()->id())<span class="muted" style="font-weight: 400;">(you)</span>@endif</td>
                    <td class="muted">{{ $user->email }}</td>
                    <td class="num muted">{{ $user->orders_count }}</td>
                    <td class="num muted">{{ $user->domains_count }}</td>
                    <td class="num muted">{{ $user->created_at->format('M j, Y') }}</td>
                    <td>
                        @if ($user->is_admin)
                            <span class="badge badge-white">Admin</span>
                        @else
                            <span class="badge">Customer</span>
                        @endif
                    </td>
                    <td>
                        @if ($user->id === auth()->id())
                            <span class="hint">—</span>
                        @else
                            <form method="POST" action="{{ route('admin.customers.admin', $user) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn {{ $user->is_admin ? 'btn-danger' : 'btn-outline' }} btn-sm">
                                    {{ $user->is_admin ? 'Remove admin' : 'Make admin' }}
                                </button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

{{ $users->links('partials.pagination') }}
@endsection
