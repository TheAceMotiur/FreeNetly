@extends($layout)

@section('title', 'Forwarders')

@section('content')
    @include('mail._nav', ['prefix' => $prefix, 'active' => 'forwarders'])

    <div class="panel">
        <h2>Add a forwarder</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            A forwarder sends mail for one address to another address. Use it for a role
            address such as <code>sales@</code> or to send the mail of a mailbox to a private inbox.
        </p>

        @if ($websites->isEmpty())
            <p class="muted" style="font-size:14px;margin:0">Add a website first. A forwarder needs a domain.</p>
        @else
            <form method="POST" action="{{ route($prefix.'.aliases.store') }}">
                @csrf
                <input type="hidden" name="return" value="forwarders">
                <div class="field">
                    <label>
                        Domain
                        <select name="website_id" required>
                            @foreach ($websites as $website)
                                <option value="{{ $website->id }}" @selected(old('website_id') == $website->id)>
                                    {{ $website->domain }}@if ($prefix === 'admin.mail' && $website->user) ({{ $website->user->email }})@endif
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        Address
                        <input type="text" name="local" value="{{ old('local') }}" placeholder="sales" required>
                    </label>
                    <label>
                        Goes to
                        <input type="email" name="destination" value="{{ old('destination') }}" placeholder="you@example.com" required>
                    </label>
                    <button type="submit" class="btn">Add forwarder</button>
                </div>
            </form>
        @endif
    </div>

    <div class="panel" id="forwarders">
        <h2>Forwarders ({{ $aliases->count() }}@if ($package) of {{ $package->mail_aliases }}@endif)</h2>

        <form method="GET" action="{{ route($prefix.'.forwarders') }}" class="field" style="margin-bottom:12px">
            <label style="max-width:320px">
                Search
                <input type="search" name="q" value="{{ $search }}" placeholder="address or destination">
            </label>
            <button type="submit" class="btn small">Search</button>
            @if ($search !== '')
                <a class="btn ghost small" href="{{ route($prefix.'.forwarders') }}">Clear</a>
            @endif
        </form>

        <table class="alias-table">
            <thead>
            <tr>
                <th>Forwarder</th>
                <th>Goes to</th>
                <th>Domain</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($aliases as $alias)
                <tr>
                    <td data-label="Forwarder">{{ $alias->alias }}</td>
                    <td class="muted" data-label="Goes to">{{ $alias->destination }}</td>
                    <td class="muted" data-label="Domain">{{ $alias->website?->domain ?? '—' }}</td>
                    <td class="alias-actions" style="text-align:right">
                        <form method="POST" action="{{ route($prefix.'.aliases.destroy', $alias) }}" class="inline"
                              onsubmit="return confirm('Remove the forwarder {{ $alias->alias }}?');">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="return" value="forwarders">
                            <button type="submit" class="btn danger small">Remove</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="muted alias-empty">
                        {{ $search !== '' ? 'No forwarder matches this search.' : 'No forwarders yet.' }}
                    </td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
