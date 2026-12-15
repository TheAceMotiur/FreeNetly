@extends($layout)

@section('title', 'Default Address')

@section('content')
    @include('mail._nav', ['prefix' => $prefix, 'active' => 'default-address'])

    <div class="panel">
        <h2>Default Address</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            Every address of a domain that does not exist goes to the default address of that
            domain. Without a default address, mail to an unknown address is refused.
        </p>

        @forelse ($websites as $website)
            @php($row = $catchAll['@'.$website->domain] ?? null)
            <div style="padding:14px 0;border-top:1px solid rgba(255,255,255,.06)">
                <strong>{{ $website->domain }}</strong>
                @if ($row)
                    <span class="badge ok">on</span>
                    <span class="muted" style="font-size:13px">→ {{ $row->destination }}</span>
                @else
                    <span class="badge off">off</span>
                @endif

                <form method="POST" action="{{ route($prefix.'.catch-all') }}" class="field" style="margin-top:10px">
                    @csrf
                    <input type="hidden" name="website_id" value="{{ $website->id }}">
                    <input type="hidden" name="return" value="default-address">
                    <label>
                        Send unknown addresses of {{ $website->domain }} to
                        <input type="email" name="destination" value="{{ old('destination', $row?->destination) }}"
                               placeholder="you@example.com" required>
                    </label>
                    <button type="submit" class="btn small">{{ $row ? 'Change default address' : 'Set default address' }}</button>
                </form>

                @if ($row)
                    <form method="POST" action="{{ route($prefix.'.catch-all.delete', $website) }}" class="inline"
                          onsubmit="return confirm('Turn off the default address of {{ $website->domain }}?');">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="return" value="default-address">
                        <button type="submit" class="btn danger small">Turn off</button>
                    </form>
                @endif
            </div>
        @empty
            <p class="muted" style="font-size:14px;margin:0">Add a website first. A default address needs a domain.</p>
        @endforelse
    </div>
@endsection
