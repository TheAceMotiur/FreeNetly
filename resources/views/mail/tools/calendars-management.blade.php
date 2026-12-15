@extends($layout)

@section('title', 'Calendars and Contacts Management')

@section('content')
    @include('mail._nav', ['prefix' => $prefix, 'active' => 'calendars-management'])

    <div class="panel">
        <h2>Calendars and Contacts Management</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            Every mailbox has one calendar collection and one contacts collection on the
            calendar server. A mailbox can give a collection to another mailbox and can
            receive collections from another mailbox.
        </p>

        @if ($davUrl !== '')
            <p class="muted" style="font-size:12px;margin:0 0 12px">Service address: <code>{{ $davUrl }}</code></p>
        @else
            <p class="muted" style="font-size:12px;margin:0 0 12px">The calendar service is not installed yet.</p>
        @endif

        <table class="mail-table">
            <thead>
            <tr>
                <th>Mailbox</th>
                <th>Calendar password</th>
                <th>Collections</th>
                <th>Shared by this mailbox</th>
                <th>Received from others</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($mailboxes as $mailbox)
                <tr>
                    <td data-label="Mailbox">{{ $mailbox->email }}</td>
                    <td data-label="Calendar password">
                        <span class="badge {{ $mailbox->dav_password !== null ? 'ok' : 'off' }}">
                            {{ $mailbox->dav_password !== null ? 'set' : 'not set' }}
                        </span>
                    </td>
                    <td data-label="Collections" class="muted">Calendar, Contacts</td>
                    <td data-label="Shared by this mailbox">
                        @forelse ($shares[$mailbox->email] ?? [] as $share)
                            <div style="font-size:12px">
                                {{ \App\Models\DavShare::COLLECTIONS[$share->collection] ?? $share->collection }}
                                → {{ $share->grantee }} ({{ $share->access }})
                            </div>
                        @empty
                            <span class="muted">none</span>
                        @endforelse
                    </td>
                    <td data-label="Received from others">
                        @forelse ($used[$mailbox->email] ?? [] as $share)
                            <div style="font-size:12px">
                                {{ $share->owner_email }}:
                                {{ \App\Models\DavShare::COLLECTIONS[$share->collection] ?? $share->collection }}
                                ({{ $share->access }})
                            </div>
                        @empty
                            <span class="muted">none</span>
                        @endforelse
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="muted mail-empty">Add a mailbox first.</td>
                </tr>
            @endforelse
            </tbody>
        </table>

        <p class="muted" style="font-size:12px;padding:10px 10px 0">
            Set a password on the <a href="{{ route($prefix.'.calendars-config') }}">Configuration page</a>.
            Change a share on the <a href="{{ route($prefix.'.calendars-sharing') }}">Sharing page</a>.
        </p>
    </div>
@endsection
