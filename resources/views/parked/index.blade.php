@extends('layouts.app')

@section('title', request()->routeIs('aliases.*') ? 'Aliases' : 'Parked domains')

@section('content')
    <div class="panel">
        <h2>Park a domain</h2>

        @if ($websites->isEmpty())
            <p class="muted" style="font-size:13px;margin:0">Create a website first.</p>
        @else
            <form method="POST" action="{{ route('parked.store') }}">
                @csrf
                <div class="field">
                    <label>
                        Domain
                        <input type="text" name="domain" value="{{ old('domain') }}" placeholder="another-name.com" required>
                    </label>
                    <label style="max-width:240px">
                        Shows the site
                        <select name="website_id" required>
                            @foreach ($websites as $site)
                                <option value="{{ $site->id }}">{{ $site->domain }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn">Park domain</button>
                </div>
                <p class="muted" style="font-size:13px;margin:0 0 12px">
                    An alias (parked domain) shows the same files as the site. Point its DNS record to this server.
                    @if ($package)
                        Your package allows {{ $package->parked_domains }} parked domains.
                    @endif
                </p>
            </form>
        @endif
    </div>

    <div class="panel">
        <h2>{{ request()->routeIs('aliases.*') ? 'Aliases' : 'Parked domains' }}</h2>
        <table>
            <thead>
            <tr>
                <th>Domain</th>
                <th>Shows the site</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($parked as $item)
                <tr>
                    <td>{{ $item->domain }}</td>
                    <td class="muted">{{ $item->website?->domain }}</td>
                    <td>
                        <form method="POST" action="{{ route('parked.destroy', $item) }}" class="inline"
                              onsubmit="return confirm('Remove the parked domain {{ $item->domain }}?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn danger small">Remove</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="muted">No parked domain yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
