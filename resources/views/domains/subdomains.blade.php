@extends('layouts.app')

@section('title', 'Subdomains')

@section('content')
    <div class="panel">
        <h2>Add a subdomain</h2>

        @if ($websites->isEmpty())
            <p class="muted" style="font-size:13px;margin:0">Create a website first.</p>
        @else
            <form method="POST" action="{{ route('subdomains.store') }}">
                @csrf
                <div class="field">
                    <label style="max-width:170px">
                        Name
                        <input type="text" name="prefix" value="{{ old('prefix') }}" placeholder="blog" required maxlength="63">
                    </label>
                    <label style="max-width:260px">
                        Parent domain
                        <select name="website_id" required>
                            @foreach ($websites as $site)
                                <option value="{{ $site->id }}" @selected((int) old('website_id') === $site->id)>{{ $site->domain }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn">Create subdomain</button>
                </div>
                <p class="muted" style="font-size:13px;margin:0 0 12px">
                    A subdomain such as <code>blog.example.com</code> has its own folder inside the parent site:
                    <code>/var/www/&lt;parent&gt;/public_html/blog</code>. The panel adds an A record to the parent zone.
                </p>
            </form>
        @endif
    </div>

    <div class="panel">
        <h2>Subdomains ({{ $subdomains->count() }})</h2>
        <table>
            <thead>
            <tr>
                <th>Subdomain</th>
                <th>Parent domain</th>
                <th>Folder</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($subdomains as $item)
                <tr>
                    <td data-label="Subdomain"><strong>{{ $item->domain }}</strong></td>
                    <td class="muted" data-label="Parent domain">{{ $item->website?->domain }}</td>
                    <td class="muted" data-label="Folder"><code>{{ $item->documentRoot() }}</code></td>
                    <td style="text-align:right">
                        <form method="POST" action="{{ route('subdomains.destroy', $item) }}" class="inline"
                              onsubmit="return confirm('Remove the subdomain {{ $item->domain }}? Its files stay on disk.');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn danger small">Remove</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="muted">No subdomain yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <p><a class="btn ghost small" href="{{ route('domains.index') }}">Back to Manage Domains</a></p>
@endsection
