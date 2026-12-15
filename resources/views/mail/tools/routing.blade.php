@extends($layout)

@section('title', 'Email Routing')

@section('content')
    @include('mail._nav', ['prefix' => $prefix, 'active' => 'routing'])

    <div class="panel">
        <h2>Email Routing</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            Local means this server takes the mail for the domain and stores it in the mailboxes
            of the panel. Remote means another mail server takes the mail: this server stops
            accepting mail for the domain, and the MX record of the domain points to that server.
        </p>

        @forelse ($websites as $website)
            @php($current = $routing[$website->id] ?? 'local')
            <form method="POST" action="{{ route($prefix.'.routing.save', $website) }}"
                  style="padding:14px 0;border-top:1px solid rgba(255,255,255,.06)">
                @csrf
                <div class="field">
                    <strong style="min-width:200px">{{ $website->domain }}</strong>
                    <select name="routing" required>
                        <option value="local" @selected($current === 'local')>Local Mail Exchanger: this server takes the mail</option>
                        <option value="remote" @selected($current === 'remote')>Remote Mail Exchanger: another server takes the mail</option>
                    </select>
                    <button type="submit" class="btn small">Save routing</button>
                </div>
            </form>
        @empty
            <p class="muted" style="font-size:14px;margin:0">Add a website first. Mail routing needs a domain.</p>
        @endforelse
    </div>
@endsection
