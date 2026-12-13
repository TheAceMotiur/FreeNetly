@php($adminPanel = $prefix === 'admin.mail')

<div class="panel">
    <h2>Add a mailbox</h2>
    <p class="muted" style="font-size:13px;margin:0 0 14px">
        A mailbox is an address on one of your websites. The panel adds the MX, SPF and DMARC
        records to the DNS zone. Mail is stored on this server. A forgotten password or a
        quota that is too small can be changed below: the mailbox and its mail stay.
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
                            <option value="{{ $website->id }}" @selected(old('website_id') == $website->id)>{{ $website->domain }}</option>
                        @endforeach
                    </select>
                </label>
                <label>
                    Address
                    <input type="text" name="local" value="{{ old('local') }}" placeholder="info" required>
                </label>
                <label>
                    Password
                    <input type="password" name="password" minlength="8" maxlength="64" required autocomplete="new-password">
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

<div class="panel">
    <h2>Mailboxes ({{ $mailboxes->count() }})</h2>
    <table>
        <thead>
        <tr>
            <th>Address</th>
            <th>Domain</th>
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
                <td>{{ $mailbox->email }}</td>
                <td class="muted">{{ $mailbox->website?->domain ?? 'removed' }}</td>
                <td>
                    {{ \App\Services\SystemInfo::formatBytes($bytes) }}
                    @if ($quotaBytes > 0 && $bytes * 100 >= $quotaBytes * 90)
                        <span class="badge off">almost full</span>
                    @endif
                </td>
                <td>
                    <form method="POST" action="{{ route($prefix.'.quota', $mailbox) }}" class="inline">
                        @csrf
                        <input type="number" name="quota_mb" value="{{ $mailbox->quota_mb }}" min="128" max="10240"
                               required style="width:90px"> MB
                        <button type="submit" class="btn ghost small">Set</button>
                    </form>
                </td>
                <td style="text-align:right">
                    <div class="row-actions">
                        <form method="POST" action="{{ route($prefix.'.password', $mailbox) }}" class="inline"
                              onsubmit="return confirm('Set a new password for {{ $mailbox->email }}? The mail stays.');">
                            @csrf
                            <input type="password" name="password" minlength="8" maxlength="64" required
                                   placeholder="New password" autocomplete="new-password" style="width:150px">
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
                <td colspan="5" class="muted">No mailboxes yet.</td>
            </tr>
        @endforelse
        </tbody>
    </table>

    <p class="muted" style="font-size:12px;padding:10px 10px 0">
        Mail on this server: {{ \App\Services\SystemInfo::formatBytes($totalBytes) }}
        in {{ $mailboxes->count() }} mailbox(es).
    </p>
</div>

<div class="panel">
    <h2>Aliases and forwarders</h2>
    <p class="muted" style="font-size:13px;margin:0 0 14px">
        An alias sends mail for one address to another address. Use it for a role address
        such as <code>sales@</code> or for a forwarder.
    </p>

    @if (! $websites->isEmpty())
        <form method="POST" action="{{ route($prefix.'.aliases.store') }}">
            @csrf
            <div class="field">
                <label>
                    Domain
                    <select name="website_id" required>
                        @foreach ($websites as $website)
                            <option value="{{ $website->id }}" @selected(old('website_id') == $website->id)>{{ $website->domain }}</option>
                        @endforeach
                    </select>
                </label>
                <label>
                    Alias
                    <input type="text" name="local" value="{{ old('local') }}" placeholder="sales" required>
                </label>
                <label>
                    Goes to
                    <input type="email" name="destination" value="{{ old('destination') }}" placeholder="you@example.com" required>
                </label>
                <button type="submit" class="btn">Add alias</button>
            </div>
        </form>
    @endif

    <table>
        <thead>
        <tr>
            <th>Alias</th>
            <th>Goes to</th>
            <th></th>
        </tr>
        </thead>
        <tbody>
        @forelse ($aliases as $alias)
            <tr>
                <td>{{ $alias->alias }}</td>
                <td class="muted">{{ $alias->destination }}</td>
                <td style="text-align:right">
                    <form method="POST" action="{{ route($prefix.'.aliases.destroy', $alias) }}" class="inline"
                          onsubmit="return confirm('Remove the alias {{ $alias->alias }}?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn danger small">Remove</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="3" class="muted">No aliases yet.</td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="panel">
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
        The panel adds the DKIM key and the SPF and DMARC records to the DNS zone.
    </p>
</div>
