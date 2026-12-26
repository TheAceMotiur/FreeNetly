@extends('layouts.admin')

@section('title', 'Announcements')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Announcements.</h1>
        <p>Short notices shown at the top of the home page and the customer dashboard.</p>
    </div>
    <a href="{{ route('admin.announcements.create') }}" class="btn btn-light btn-sm">+ New announcement</a>
</div>

@if ($announcements->isEmpty())
    <div class="card empty">No announcements yet.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Status</th>
                    <th>Expires</th>
                    <th>Updated</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($announcements as $announcement)
                    <tr>
                        <td>
                            <div class="cell-title">{{ $announcement->title }}</div>
                            <div class="cell-sub">{{ \Illuminate\Support\Str::limit($announcement->body, 90) }}</div>
                        </td>
                        <td>
                            @if ($announcement->isLive())
                                <span class="badge badge-active">Live</span>
                            @elseif ($announcement->expires_at && $announcement->expires_at->isPast())
                                <span class="badge badge-cancelled">Expired</span>
                            @else
                                <span class="badge badge-cancelled">Hidden</span>
                            @endif
                        </td>
                        <td class="num muted">{{ $announcement->expires_at?->format('M j, Y') ?? 'Never' }}</td>
                        <td class="num muted">{{ $announcement->updated_at->format('M j, Y') }}</td>
                        <td>
                            <div class="actions">
                                <a href="{{ route('admin.announcements.edit', $announcement) }}" class="btn btn-outline btn-sm">Edit</a>
                                <form method="POST" action="{{ route('admin.announcements.toggle', $announcement) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn btn-outline btn-sm">{{ $announcement->is_active ? 'Hide' : 'Show' }}</button>
                                </form>
                                <form method="POST" action="{{ route('admin.announcements.destroy', $announcement) }}" onsubmit="return confirm('Delete announcement {{ $announcement->title }}?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{ $announcements->links('partials.pagination') }}
@endif
@endsection
