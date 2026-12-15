@extends($layout)

@section('title', 'Email Deliverability')

@section('content')
    @include('mail._nav', ['prefix' => $prefix, 'active' => 'deliverability'])

    <div class="panel">
        <h2>Email Deliverability</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            Other mail servers read these DNS records before they accept your mail. The panel
            adds MX, SPF and DMARC when you make a mailbox. DKIM signs each message with a key
            of the domain.
        </p>

        <table class="mail-table">
            <thead>
                <tr>
                    <th>Domain</th>
                    <th>MX</th>
                    <th>SPF</th>
                    <th>DKIM</th>
                    <th>DMARC</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td data-label="Domain">{{ $row['domain'] }}</td>
                    <td data-label="MX">
                        <span class="badge {{ $row['mx'] ? 'ok' : 'off' }}">{{ $row['mx'] ? 'ok' : 'missing' }}</span>
                    </td>
                    <td data-label="SPF">
                        <span class="badge {{ $row['spf'] ? 'ok' : 'off' }}">{{ $row['spf'] ? 'ok' : 'missing' }}</span>
                    </td>
                    <td data-label="DKIM">
                        <span class="badge {{ $row['dkim'] ? 'ok' : 'off' }}">{{ $row['dkim'] ? 'ok' : 'missing' }}</span>
                    </td>
                    <td data-label="DMARC">
                        <span class="badge {{ $row['dmarc'] ? 'ok' : 'off' }}">{{ $row['dmarc'] ? 'ok' : 'missing' }}</span>
                    </td>
                    <td style="text-align:right">
                        @if ($adminPanel && ! $row['dkim'])
                            <form method="POST" action="{{ route('admin.mail-delivery.dkim') }}" class="inline">
                                @csrf
                                <input type="hidden" name="domain" value="{{ $row['domain'] }}">
                                <button type="submit" class="btn small">Make DKIM key</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="muted mail-empty">Add a website first. Deliverability needs a domain.</td>
                </tr>
            @endforelse
            </tbody>
        </table>

        <p class="muted" style="font-size:12px;padding:10px 10px 0">
            @if ($adminPanel)
                Press "Make DKIM key" to sign the mail of a domain. The record goes to the DNS zone of the panel.
            @else
                Ask the server admin to make the DKIM key of a domain. The other records come from the panel
                or from your DNS provider. The Domain column reads the DNS zone on this server.
            @endif
        </p>
    </div>
@endsection
