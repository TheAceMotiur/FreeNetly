@extends('layouts.admin')

@section('title', 'Privacy requests')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Delete requests.</h1>
        <p>Customers who asked to delete their account. Deleting removes the name, email and login, closes open services and tickets, and keeps invoices for the books.</p>
    </div>
    <a href="{{ route('admin.customers.index') }}" class="btn btn-outline btn-sm">Back to customers</a>
</div>

@if ($pending->isEmpty())
    <div class="card empty">No open delete requests.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Customer</th>
                    <th>Email</th>
                    <th>Asked on</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($pending as $user)
                    <tr>
                        <td class="cell-title">{{ $user->name }}</td>
                        <td class="muted">{{ $user->email }}</td>
                        <td class="num muted">{{ $user->deletion_requested_at?->format('M j, Y H:i') }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.customers.anonymize', $user) }}" onsubmit="return confirm('Delete this account? The login stops working and personal details are removed. This cannot be undone.');">
                                @csrf
                                <button type="submit" class="btn btn-danger btn-sm">Delete account</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

@if ($deleted->isNotEmpty())
    <h2 style="font-size: 20px; margin-top: 30px;">Recently deleted</h2>
    <div class="table-wrap" style="margin-top: 12px;">
        <table class="table">
            <thead>
                <tr>
                    <th>Account</th>
                    <th>Email now</th>
                    <th>Deleted on</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($deleted as $user)
                    <tr>
                        <td class="muted">#{{ $user->id }} · {{ $user->name }}</td>
                        <td class="muted mono" style="font-size: 12px;">{{ $user->email }}</td>
                        <td class="num muted">{{ $user->anonymized_at?->format('M j, Y H:i') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
@endsection
