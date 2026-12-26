@extends('layouts.admin')

@section('title', 'Domains')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Domains.</h1>
        <p>Registered and reserved domain names. Release a domain to make the name available again.</p>
    </div>
    <a href="{{ route('admin.domains.export') }}" class="btn btn-outline btn-sm">Export CSV</a>
</div>

@if ($domains->isEmpty())
    <div class="card empty">No domains have been ordered yet.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Domain</th>
                    <th>Owner</th>
                    <th>Status</th>
                    <th>Registered</th>
                    <th>Expires</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($domains as $domain)
                    <tr>
                        <td class="num" style="font-size: 14px;">{{ $domain->name }}</td>
                        <td>
                            <div class="cell-title">{{ $domain->user->name ?? 'Deleted user' }}</div>
                            <div class="cell-sub">{{ $domain->user->email ?? '' }}</div>
                        </td>
                        <td>
                            @if ($domain->status === 'active')
                                <span class="badge badge-active">Active</span>
                            @else
                                <span class="badge badge-pending">Pending</span>
                            @endif
                        </td>
                        <td class="num muted">{{ $domain->registered_at?->format('M j, Y') ?? '—' }}</td>
                        <td class="num muted">{{ $domain->expires_at?->format('M j, Y') ?? '—' }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.domains.destroy', $domain) }}" onsubmit="return confirm('Release {{ $domain->name }}? The name becomes available to other customers.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger btn-sm">Release</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{ $domains->links('partials.pagination') }}
@endif
@endsection
