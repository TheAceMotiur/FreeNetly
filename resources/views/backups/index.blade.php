@extends('layouts.app')

@section('title', 'Backups')

@section('content')
    @if (auth()->user()->package && ! auth()->user()->isAdmin())
        <div class="notice">
            Your package allows {{ auth()->user()->package->backups }} site {{ auth()->user()->package->backups === 1 ? 'backup' : 'backups' }}.
            Old backups are removed after {{ (int) \App\Models\BackupSchedule::current()->keep_days }} days.
            <a href="{{ route('databases.index') }}">Database backups</a> have their own list.
        </div>
    @endif

    @include('backups._panel', ['prefix' => 'backups'])
@endsection
