@php($adminPanel = $prefix === 'admin.mail')

@include('mail._nav', ['prefix' => $prefix, 'active' => 'index'])

@if ($webmail !== '')
    <div class="panel" id="webmail">
        <h2>Webmail</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            Roundcube reads your mail in the browser. The Webmail button of a mailbox
            signs that mailbox in, so you do not type the password. The link works for
            two minutes. To sign in by hand, type the full e-mail address and the mailbox
            password. A mailbox that you made before this update needs a new password
            first.
        </p>
        <p style="margin:0">
            <a class="btn" href="{{ $webmail }}" target="_blank" rel="noopener">Open Roundcube webmail</a>
        </p>
    </div>
@endif

<div class="panel">
    <h2>Add a mailbox</h2>
    <p class="muted" style="font-size:13px;margin:0 0 14px">
        @if ($adminPanel)
            A mailbox is an address on a website of an account. The panel adds the MX, SPF and
            DMARC records to the DNS zone. Mail is stored on this server.
        @else
            A mailbox is an address on one of your websites. The panel adds the MX, SPF and
            DMARC records to the DNS zone. Mail is stored on this server.
        @endif
        A forgotten password or a quota that is too small can be changed below: the mailbox
        and its mail stay.
    </p>

    @if ($websites->isEmpty())
        <p class="muted" style="font-size:14px;margin:0">Add a website first. A mailbox needs a domain.</p>
    @else
        <form method="POST" action="{{ route($prefix.'.store') }}">
            @csrf
            <div class="field">
                <label>
                    Domain
                    <select name="website_id" required>
                        @foreach ($websites as $website)
                            <option value="{{ $website->id }}" @selected(old('website_id') == $website->id)>
                                {{ $website->domain }}@if ($adminPanel && $website->user) ({{ $website->user->email }})@endif
                            </option>
                        @endforeach
                    </select>
                </label>
                <label>
                    Address
                    <input type="text" name="local" value="{{ old('local') }}" placeholder="info" required>
                </label>
                <label>
                    Password
                    <input type="password" name="password" minlength="12" maxlength="64" required autocomplete="new-password"
                           placeholder="12 characters, letters and numbers">
                </label>
                <label>
                    Quota (MB)
                    <input type="number" name="quota_mb" value="{{ old('quota_mb', 1024) }}" min="128" max="10240" required>
                </label>
                <button type="submit" class="btn">Create mailbox</button>
            </div>
        </form>
    @endif
</div>

<div class="panel" id="mailboxes">
    <h2>Mailboxes ({{ $mailboxes->total() }}@if ($package) of {{ $package->mailboxes }}@endif)</h2>

    <form method="GET" action="{{ route($prefix.'.index') }}" class="field" style="margin-bottom:12px">
        <label style="max-width:320px">
            Search
            <input type="search" name="q" value="{{ $search }}" placeholder="address, domain or owner">
        </label>
        <button type="submit" class="btn small">Search</button>
        @if ($search !== '')
            <a class="btn ghost small" href="{{ route($prefix.'.index') }}">Clear</a>
        @endif
    </form>

    <table class="mail-table">
        <thead>
        <tr>
            <th>Address</th>
            @if ($adminPanel)
                <th>Owner</th>
            @endif
            <th>Domain</th>
            <th>Status</th>
            <th>Used</th>
            <th>Quota</th>
            <th></th>
        </tr>
        </thead>
        <tbody>
        @forelse ($mailboxes as $mailbox)
            @php($bytes = (int) ($sizes[$mailbox->id] ?? 0))
            @php($quotaBytes = (int) $mailbox->quota_mb * 1024 * 1024)
            <tr>
                <td data-label="Address">{{ $mailbox->email }}</td>
                @if ($adminPanel)
                    <td class="muted" data-label="Owner">{{ $mailbox->user?->domain ?? $mailbox->user?->email ?? '—' }}</td>
                @endif
                <td class="muted" data-label="Domain">{{ $mailbox->website?->domain ?? 'removed' }}</td>
                <td data-label="Status">
                    @if ($mailbox->active)
                        <span class="badge ok">on</span>
                    @else
                        <span class="badge off">off</span>
                    @endif
                </td>
                <td data-label="Used">
                    {{ \App\Services\SystemInfo::formatBytes($bytes) }}
                    @if ($quotaBytes > 0 && $bytes * 100 >= $quotaBytes * 90)
                        <span class="badge off">almost full</span>
                    @endif
                </td>
                <td data-label="Quota">
                    <form method="POST" action="{{ route($prefix.'.quota', $mailbox) }}" class="inline">
                        @csrf
                        <input type="number" name="quota_mb" value="{{ $mailbox->quota_mb }}" min="128" max="10240"
                               required style="width:90px"> MB
                        <button type="submit" class="btn ghost small">Set</button>
                    </form>
                </td>
                <td class="mail-actions" style="text-align:right">
                    <div class="row-actions">
                        @if ($webmail !== '')
                            <a class="btn small" href="{{ route($prefix.'.webmail', $mailbox) }}"
                               target="_blank" rel="noopener">Webmail</a>
                        @endif
                        <form method="POST" action="{{ route($prefix.'.toggle', $mailbox) }}" class="inline"
                              onsubmit="return confirm('{{ $mailbox->active ? 'Turn off' : 'Turn on' }} mailbox {{ $mailbox->email }}?');">
                            @csrf
                            <button type="submit" class="btn ghost small">{{ $mailbox->active ? 'Disable' : 'Enable' }}</button>
                        </form>
                        <form method="POST" action="{{ route($prefix.'.password', $mailbox) }}" class="inline"
                              onsubmit="return confirm('Set a new password for {{ $mailbox->email }}? The mail stays.');">
                            @csrf
                            <input type="password" name="password" minlength="12" maxlength="64" required
                                   placeholder="New password (12+)" autocomplete="new-password" style="width:150px">
                            <button type="submit" class="btn ghost small">Set password</button>
                        </form>
                        <form method="POST" action="{{ route($prefix.'.destroy', $mailbox) }}" class="inline"
                              onsubmit="return confirm('Delete {{ $mailbox->email }} and all its mail?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn danger small">Delete</button>
                        </form>
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ $adminPanel ? 7 : 6 }}" class="muted mail-empty">
                    {{ $search !== '' ? 'No mailbox matches this search.' : 'No mailboxes yet.' }}
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>

    <p class="muted" style="font-size:12px;padding:10px 10px 0">
        Mail on this page: {{ \App\Services\SystemInfo::formatBytes($totalBytes) }}
        in {{ $mailboxes->count() }} mailbox(es).
    </p>

    @if ($mailboxes->hasPages())
        <div class="pager">
            <div>
                @if ($mailboxes->previousPageUrl())
                    <a class="btn ghost small" href="{{ $mailboxes->previousPageUrl() }}">Previous</a>
                @endif
            </div>
            <div class="muted" style="font-size:13px">
                Page {{ $mailboxes->currentPage() }} of {{ $mailboxes->lastPage() }}
                · {{ $mailboxes->total() }} mailboxes
            </div>
            <div>
                @if ($mailboxes->nextPageUrl())
                    <a class="btn ghost small" href="{{ $mailboxes->nextPageUrl() }}">Next</a>
                @endif
            </div>
        </div>
    @endif
</div>

<div class="panel" id="settings">
    <h2>Mail client settings</h2>
    <table>
        <tbody>
        <tr>
            <td>Incoming (IMAP)</td>
            <td><code>mail.your-domain</code>, port 993, SSL/TLS</td>
        </tr>
        <tr>
            <td>Incoming (POP3)</td>
            <td><code>mail.your-domain</code>, port 995, SSL/TLS</td>
        </tr>
        <tr>
            <td>Outgoing (SMTP)</td>
            <td><code>mail.your-domain</code>, port 587, STARTTLS, login required</td>
        </tr>
        <tr>
            <td>User name</td>
            <td>The full address, for example <code>info@your-domain</code></td>
        </tr>
        </tbody>
    </table>
    <p class="muted" style="font-size:12px;padding:8px 10px 0">
        The domain must point to this server, and port 25 must be open for incoming mail.
        The panel adds the MX, SPF and DMARC records to the DNS zone. An admin can make the
        DKIM key on the Mail delivery page.
    </p>
</div>
