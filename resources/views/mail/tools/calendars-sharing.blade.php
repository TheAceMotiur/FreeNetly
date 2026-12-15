@extends($layout)

@section('title', 'Calendars and Contacts Sharing')

@section('content')
    @include('mail._nav', ['prefix' => $prefix, 'active' => 'calendars-sharing'])

    <div class="panel">
        <h2>Calendars and Contacts Sharing</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            Share your calendar or your contacts with another mailbox of this server. Read
            lets the other mailbox open the collection. Write lets it also add and change
            items. Both mailboxes must have a calendar password.
        </p>

        @if ($davUrl === '')
            <p class="muted" style="font-size:14px;margin:0 0 12px">
                The calendar and contacts service is not installed yet. Install it on the
                Calendars and Contacts Configuration page first.
            </p>
        @endif

        @if ($owners->isEmpty())
            <p class="muted" style="font-size:14px;margin:0">
                Set a calendar password for a mailbox on the Calendars and Contacts Configuration page first.
            </p>
        @else
            <form method="POST" action="{{ route($prefix.'.calendars-sharing.store') }}">
                @csrf
                <div class="field">
                    <label>
                        Share from
                        <select name="owner_email" required>
                            @foreach ($owners as $owner)
                                <option value="{{ $owner }}" @selected(old('owner_email') === $owner)>{{ $owner }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        Collection
                        <select name="collection" required>
                            @foreach (\App\Models\DavShare::COLLECTIONS as $key => $label)
                                <option value="{{ $key }}" @selected(old('collection') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        With mailbox
                        <input type="email" name="grantee" list="mailbox-list" value="{{ old('grantee') }}"
                               placeholder="other@your-domain" required>
                    </label>
                    <label>
                        Access
                        <select name="access" required>
                            <option value="read" @selected(old('access', 'read') === 'read')>Read</option>
                            <option value="write" @selected(old('access') === 'write')>Read and write</option>
                        </select>
                    </label>
                    <button type="submit" class="btn">Share</button>
                </div>
                <datalist id="mailbox-list">
                    @foreach ($emails as $email)
                        <option value="{{ $email }}"></option>
                    @endforeach
                </datalist>
            </form>
        @endif
    </div>

    <div class="panel">
        <h2>Active shares ({{ $shares->count() }})</h2>
        <table class="alias-table">
            <thead>
            <tr>
                <th>From mailbox</th>
                <th>Collection</th>
                <th>With mailbox</th>
                <th>Access</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($shares as $share)
                <tr>
                    <td data-label="From mailbox">{{ $share->owner_email }}</td>
                    <td data-label="Collection">{{ \App\Models\DavShare::COLLECTIONS[$share->collection] ?? $share->collection }}</td>
                    <td class="muted" data-label="With mailbox">{{ $share->grantee }}</td>
                    <td data-label="Access">
                        <span class="badge ok">{{ $share->access === 'write' ? 'read and write' : 'read' }}</span>
                    </td>
                    <td style="text-align:right">
                        <form method="POST" action="{{ route($prefix.'.calendars-sharing.destroy', $share) }}" class="inline"
                              onsubmit="return confirm('Stop sharing with {{ $share->grantee }}?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn danger small">Remove</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="muted alias-empty">No shares yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
