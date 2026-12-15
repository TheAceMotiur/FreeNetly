@extends($layout)

@section('title', 'Track Delivery')

@section('content')
    @include('mail._nav', ['prefix' => $prefix, 'active' => 'track-delivery'])

    <div class="panel">
        <h2>Track Delivery</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            The last lines of the mail log that touch your domains: mail sent, mail received and
            errors. Press the button to read the log again. The password and the message text
            never appear here.
        </p>

        @if ($problem)
            <p class="muted" style="font-size:13px">{{ $problem }}</p>
        @endif

        <p class="muted" style="font-size:12px;margin:0 0 12px">
            Domains: {{ $domains === [] ? 'none yet' : implode(', ', $domains) }}
        </p>

        <p style="margin:0 0 12px">
            <a class="btn small" href="{{ route($prefix.'.track-delivery') }}">Read the log again</a>
        </p>

        @if ($lines === [])
            <p class="muted" style="font-size:14px;margin:0">No mail log line for your domains yet.</p>
        @else
            <pre class="mail-log">{{ implode("\n", $lines) }}</pre>
        @endif
    </div>
@endsection
