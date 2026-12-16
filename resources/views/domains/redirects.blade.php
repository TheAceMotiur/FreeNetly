@extends('layouts.app')

@section('title', 'Redirects')

@section('content')
    <div class="panel">
        <h2>Add a redirect</h2>

        @if ($websites->isEmpty())
            <p class="muted" style="font-size:13px;margin:0">Create a website first.</p>
        @else
            <form method="POST" action="{{ route('redirects.store') }}">
                @csrf
                <div class="field">
                    <label style="max-width:240px">
                        Domain
                        <select name="website_id" required>
                            @foreach ($websites as $site)
                                <option value="{{ $site->id }}" @selected((int) old('website_id') === $site->id)>{{ $site->domain }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        From path
                        <input type="text" name="path" value="{{ old('path') }}" placeholder="/old-page" required>
                    </label>
                    <label>
                        To address
                        <input type="text" name="target" value="{{ old('target') }}" placeholder="https://example.com/new-page" required>
                    </label>
                    <label style="max-width:130px">
                        Code
                        <select name="code">
                            @foreach ($codes as $code)
                                <option value="{{ $code }}" @selected((int) old('code', 301) === $code)>{{ $code }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn">Add redirect</button>
                </div>
                <p class="muted" style="font-size:13px;margin:0 0 12px">
                    A visitor who opens the path on the chosen domain goes to the full address.
                    Use <code>/</code> to send the whole site to another address.
                </p>
            </form>
        @endif
    </div>

    <div class="panel">
        <h2>Redirects ({{ $rules->count() }})</h2>
        <table>
            <thead>
            <tr>
                <th>Domain</th>
                <th>From</th>
                <th>To</th>
                <th>Code</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($rules as $rule)
                <tr>
                    <td data-label="Domain">{{ $rule->website?->domain }}</td>
                    <td data-label="From"><code>{{ $rule->path }}</code></td>
                    <td class="muted" style="word-break:break-all" data-label="To">{{ $rule->target }}</td>
                    <td data-label="Code"><span class="badge ok">{{ $rule->code }}</span></td>
                    <td style="text-align:right">
                        <form method="POST" action="{{ route('redirects.destroy', $rule->id) }}" class="inline"
                              onsubmit="return confirm('Remove this redirect?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn danger small">Remove</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="muted">No redirect yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <p><a class="btn ghost small" href="{{ route('domains.index') }}">Back to Manage Domains</a></p>
@endsection
