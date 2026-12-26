@extends('layouts.app')

@section('title', 'Support tickets')

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Support</span>
        <h1>Support tickets.</h1>
        <p>Ask a question and our team will answer. You can track every ticket here.</p>

        <a href="{{ route('tickets.create') }}" class="btn btn-light" style="margin-top: 20px;">Open a new ticket</a>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        @if ($tickets->isEmpty())
            <div class="card empty">No tickets yet. Open one when you need help.</div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Subject</th>
                            <th>Messages</th>
                            <th>Status</th>
                            <th>Updated</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tickets as $ticket)
                            <tr>
                                <td class="num">#{{ $ticket->id }}</td>
                                <td class="cell-title">{{ $ticket->subject }}</td>
                                <td class="num muted">{{ $ticket->messages_count }}</td>
                                <td><span class="badge badge-{{ $ticket->status === 'open' ? 'pending' : ($ticket->status === 'answered' ? 'active' : 'cancelled') }}">{{ $ticket->statusLabel() }}</span></td>
                                <td class="num muted">{{ $ticket->updated_at->format('M j, Y H:i') }}</td>
                                <td><a href="{{ route('tickets.show', $ticket) }}" class="btn btn-outline btn-sm">View</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $tickets->links('partials.pagination') }}
        @endif
    </div>
</section>
@endsection
