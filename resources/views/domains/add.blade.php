@extends('layouts.app')

@section('title', $addon ? 'Add Addon Domain' : 'Add Domain')

@section('content')
    <div class="panel">
        <h2>{{ $addon ? 'Add an addon domain' : 'Add a domain' }}</h2>

        @if ($limitReached)
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                Your package allows {{ $package->addon_domains }} addon domains and all slots are in use.
                Remove one website first.
            </p>
        @else
            <form method="POST" action="{{ route('websites.store') }}">
                @csrf
                <div class="field">
                    <label>
                        Domain name
                        <input type="text" name="domain" value="{{ old('domain') }}" placeholder="example.com" required>
                    </label>
                    <label style="max-width:150px">
                        PHP version
                        <select name="php_version">
                            @foreach ($phpVersions as $version)
                                <option value="{{ $version }}" @selected(old('php_version') === $version)>{{ $version }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn">{{ $addon ? 'Add addon domain' : 'Add domain' }}</button>
                </div>
                <p class="muted" style="font-size:13px;margin:0 0 12px">
                    @if ($addon)
                        An addon domain is an extra website on this account. It gets its own folder and Linux user.
                        Each addon domain uses one addon slot of your package.
                        @if ($package)
                            Addon domains used: {{ $addonUsed }} of {{ $package->addon_domains }}.
                        @endif
                    @else
                        A domain is a website on this server. It gets its own folder and Linux user.
                        Files go to <code>/var/www/&lt;domain&gt;/public_html</code>.
                    @endif
                    Point the DNS record to this server first.
                </p>
            </form>
        @endif
    </div>

    <p>
        <a class="btn ghost small" href="{{ route('domains.index') }}">Back to Manage Domains</a>
    </p>
@endsection
