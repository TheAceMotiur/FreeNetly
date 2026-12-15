@extends('layouts.app')

@section('title', 'Activity')

@section('content')
    <div class="panel">
        <h2>Your activity</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            This list shows the changes and sign-ins on your login.
            <a href="{{ route('account.show') }}">Back to account</a>
        </p>

        <table>
            <thead>
            <tr>
                <th>Time</th>
                <th>Action</th>
                <th>Details</th>
                <th>IP</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($entries as $entry)
                <tr>
                    <td class="muted" style="white-space:nowrap">{{ $entry->created_at?->format('Y-m-d H:i:s') }}</td>
                    <td><code>{{ $entry->action }}</code></td>
                    <td>{{ $entry->description }}</td>
                    <td class="muted">{{ $entry->ip ?? '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="muted">No activity yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>

        @if ($entries->hasPages())
            <div class="pager">
                <div>
                    @if ($entries->previousPageUrl())
                        <a class="btn ghost small" href="{{ $entries->previousPageUrl() }}">Newer</a>
                    @endif
                </div>
                <div class="muted" style="font-size:13px">Page {{ $entries->currentPage() }} of {{ $entries->lastPage() }}</div>
                <div>
                    @if ($entries->nextPageUrl())
                        <a class="btn ghost small" href="{{ $entries->nextPageUrl() }}">Older</a>
                    @endif
                </div>
            </div>
        @endif
    </div>
@endsection
