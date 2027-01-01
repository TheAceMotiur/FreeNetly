@extends('layouts.admin')

@section('title', 'Customers')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Customers.</h1>
        <p>All accounts. Set the role: Customer, Support (tickets and help articles), Billing (orders, invoices, plans, promo codes) or Administrator (everything).</p>
    </div>
    <div class="actions">
        <a href="{{ route('admin.customers.privacy') }}" class="btn btn-outline btn-sm">Delete requests</a>
        <a href="{{ route('admin.customers.export', array_filter(['q' => $q])) }}" class="btn btn-outline btn-sm">Export CSV</a>
    </div>
</div>

<form method="GET" action="{{ route('admin.customers.index') }}" class="actions" style="margin-bottom: 16px; max-width: 460px;">
    <input type="search" name="q" value="{{ $q }}" class="input" placeholder="Name or email" aria-label="Search customers" style="flex: 1; min-width: 0;">
    <button type="submit" class="btn btn-outline btn-sm">Search</button>
    @if ($q !== '')
        <a href="{{ route('admin.customers.index') }}" class="btn btn-outline btn-sm">Clear</a>
    @endif
</form>

@if ($users->isEmpty())
    <div class="card empty">No customers in this view.</div>
@else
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
                        <span class="badge {{ $user->isAdmin() ? 'badge-white' : '' }}">{{ $user->roleLabel() }}</span>
                    </td>
                    <td>
                        @if ($user->id === auth()->id())
                            <span class="hint">—</span>
                        @elseif (auth()->user()->isAdmin())
                            <form method="POST" action="{{ route('admin.customers.role', $user) }}" class="actions">
                                @csrf
                                @method('PATCH')
                                <select name="role" class="select select-sm" aria-label="Role for {{ $user->name }}">
                                    @foreach (\App\Models\User::ROLE_LABELS as $value => $label)
                                        <option value="{{ $value }}" @selected($user->roleName() === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-outline btn-sm">Save</button>
                            </form>
                        @else
                            <span class="hint">Only an administrator can change roles.</span>
                        @endif
                        @if (auth()->user()->isStaff() && ! $user->isStaff())
                            <form method="POST" action="{{ route('admin.customers.impersonate', $user) }}" style="margin-top: 8px;" onsubmit="return confirm('Open FreeNetly as {{ $user->name }}? You stay logged in as staff and can return with one click.');">
                                @csrf
                                <button type="submit" class="btn btn-outline btn-sm">Open as customer</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

{{ $users->links('partials.pagination') }}
@endif
@endsection
