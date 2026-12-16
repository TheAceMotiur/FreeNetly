@extends('layouts.app')

@section('title', 'Setup check')

@section('content')
    <div class="panel">
        <h2>Setup check for {{ $website->domain }}</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            This page checks the DNS record, the HTTP and HTTPS answers, the certificate, the site files
            and the mail records of the domain.
        </p>

        <table>
            <thead>
            <tr>
                <th>Check</th>
                <th>State</th>
                <th>Details</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td data-label="Check"><strong>{{ $row['label'] }}</strong></td>
                    <td data-label="State">
                        @if ($row['status'] === 'ok')
                            <span class="badge ok">OK</span>
                        @elseif ($row['status'] === 'warn')
                            <span class="badge off">Check</span>
                        @else
                            <span class="badge off" style="background:#b42318;color:#fff">Problem</span>
                        @endif
                    </td>
                    <td class="muted" data-label="Details">{{ $row['text'] }}</td>
                    <td style="text-align:right" data-label="">
                        @if (! empty($row['fix_url']))
                            <a class="btn ghost small" href="{{ $row['fix_url'] }}">{{ $row['fix_label'] ?? 'Fix' }}</a>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <p>
        <a class="btn ghost small" href="{{ route('websites.index') }}">Back to Websites</a>
    </p>
@endsection
