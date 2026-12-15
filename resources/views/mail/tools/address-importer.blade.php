@extends($layout)

@section('title', 'Address Importer')

@section('content')
    @include('mail._nav', ['prefix' => $prefix, 'active' => 'address-importer'])

    <div class="panel">
        <h2>Address Importer</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            Add many forwarders at once. Write one forwarder on each line:
            <code>address@your-domain,destination@example.com</code>. A domain of your websites
            must be in the address. Empty lines and lines that start with # are skipped.
        </p>

        <form method="POST" action="{{ route($prefix.'.address-importer.import') }}">
            @csrf
            <div class="field">
                <label style="flex:1;min-width:280px">
                    Forwarders
                    <textarea name="addresses" rows="8" maxlength="20000" required
                              placeholder="sales@example.com,owner@example.net&#10;support@example.com,help@example.org">{{ old('addresses') }}</textarea>
                </label>
                <button type="submit" class="btn">Import forwarders</button>
            </div>
        </form>

        @if (! empty($results))
            <table class="alias-table" style="margin-top:14px">
                <thead>
                <tr>
                    <th>Line</th>
                    <th>Text</th>
                    <th>Result</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($results as $result)
                    <tr>
                        <td data-label="Line">{{ $result['line'] }}</td>
                        <td class="muted" data-label="Text">{{ $result['text'] }}</td>
                        <td data-label="Result">
                            <span class="badge {{ $result['ok'] ? 'ok' : 'off' }}">{{ $result['ok'] ? 'added' : 'skipped' }}</span>
                            {{ $result['message'] }}
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
