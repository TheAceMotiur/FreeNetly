@php($adminPanel = $prefix === 'admin.mail')

@if ($webmail !== '')
    <div class="panel" id="webmail">
        <h2>Webmail</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            Roundcube reads your mail in the browser. The Webmail button of a mailbox
            signs that mailbox in, so you do not type the password. The link works for
            two minutes. A mailbox that you made before this update needs a new password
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
                        <details class="more">
                            <summary class="btn ghost small">Auto-reply</summary>
                            <div class="more-box" style="max-width:420px">
                                <form method="POST" action="{{ route($prefix.'.autoresponder', $mailbox) }}">
                                    @csrf
                                    <label style="flex-direction:row;align-items:center;gap:8px">
                                        <input type="checkbox" name="enabled" value="1" @checked($mailbox->autoresponder_enabled)>
                                        Autoresponder is on
                                    </label>
                                    <label>
                                        Subject
                                        <input type="text" name="subject" maxlength="190"
                                               value="{{ old('subject', $mailbox->autoresponder_subject) }}"
                                               placeholder="Out of office">
                                    </label>
                                    <label>
                                        Message
                                        <textarea name="body" rows="4" maxlength="2000">{{ old('body', $mailbox->autoresponder_body) }}</textarea>
                                    </label>
                                    <label>
                                        Stop on (optional)
                                        <input type="date" name="until" value="{{ $mailbox->autoresponder_until?->format('Y-m-d') }}">
                                    </label>
                                    <button type="submit" class="btn small">Save autoresponder</button>
                                </form>
                            </div>
                        </details>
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

<div class="panel" id="aliases">
    <h2>Aliases and forwarders ({{ $aliases->count() }}@if ($package) of {{ $package->mail_aliases }}@endif)</h2>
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
                            <option value="{{ $website->id }}" @selected(old('website_id') == $website->id)>
                                {{ $website->domain }}@if ($adminPanel && $website->user) ({{ $website->user->email }})@endif
                            </option>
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

        <form method="POST" action="{{ route($prefix.'.catch-all') }}" style="margin-bottom:14px">
            @csrf
            <div class="field">
                <label>
                    Catch-all for
                    <select name="website_id" required>
                        @foreach ($websites as $website)
                            <option value="{{ $website->id }}" @selected(old('website_id') == $website->id)>
                                {{ $website->domain }}@if ($adminPanel && $website->user) ({{ $website->user->email }})@endif
                            </option>
                        @endforeach
                    </select>
                </label>
                <label>
                    Send unknown addresses to
                    <input type="email" name="destination" value="{{ old('destination') }}" placeholder="you@example.com" required>
                </label>
                <button type="submit" class="btn">Set catch-all</button>
            </div>
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                Every address of the domain that does not exist goes to this inbox.
                The catch-all shows in the list below as <code>@domain</code>. Use its
                Remove button to turn it off.
            </p>
        </form>
    @endif

    <table class="alias-table">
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
                <td data-label="Alias">{{ $alias->alias }}</td>
                <td class="muted" data-label="Goes to">{{ $alias->destination }}</td>
                <td class="alias-actions" style="text-align:right">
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
                <td colspan="3" class="muted alias-empty">
                    {{ $search !== '' ? 'No alias matches this search.' : 'No aliases yet.' }}
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="panel" id="protection">
    <h2>Spam and virus protection</h2>
    <p class="muted" style="font-size:13px;margin:0 0 14px">
        Set the spam score and the virus check for each mail domain. A lower score
        catches more spam. Add an allow or block rule for one address or a whole domain.
    </p>

    @forelse ($websites as $website)
        @php($protection = $protections[$website->id] ?? null)
        @php($rules = $filterRules[$website->id] ?? collect())
        <div style="padding:14px 0;border-top:1px solid rgba(255,255,255,.06)">
            <strong>{{ $website->domain }}</strong>
            @if ($protection?->enabled)
                <span class="badge ok">on</span>
            @else
                <span class="badge off">off</span>
            @endif

            <form method="POST" action="{{ route($prefix.'.protection', $website) }}" style="margin-top:10px">
                @csrf
                <div class="field">
                    <label style="flex-direction:row;align-items:center;gap:8px">
                        <input type="checkbox" name="enabled" value="1" @checked($protection?->enabled ?? true)>
                        Protection is on
                    </label>
                    <label style="flex-direction:row;align-items:center;gap:8px">
                        <input type="checkbox" name="virus_filter" value="1" @checked($protection?->virus_filter ?? true)>
                        Virus check
                    </label>
                    <label>
                        Spam score (1-10)
                        <input type="number" name="spam_score" min="1" max="10" required
                               value="{{ old('spam_score', $protection?->spam_score ?? 5) }}" style="width:80px">
                    </label>
                    <button type="submit" class="btn small">Save protection</button>
                </div>
            </form>

            @if ($rules->isNotEmpty())
                <div style="margin:8px 0">
                    @foreach ($rules as $rule)
                        <span class="badge {{ $rule->kind === 'block' ? 'off' : 'ok' }}" style="margin:0 6px 6px 0">
                            {{ $rule->kind }}: {{ $rule->value }}
                            <form method="POST" action="{{ route($prefix.'.protection.rules.destroy', $rule) }}" class="inline">
                                @csrf
                                @method('DELETE')
                                <button type="submit" style="background:none;border:0;color:inherit;cursor:pointer;padding:0 0 0 4px"
                                        aria-label="Remove rule">×</button>
                            </form>
                        </span>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route($prefix.'.protection.rules.store', $website) }}" class="field">
                @csrf
                <label>
                    Rule
                    <select name="kind">
                        <option value="block">Block</option>
                        <option value="allow">Allow</option>
                    </select>
                </label>
                <label>
                    Address or domain
                    <input type="text" name="value" placeholder="spam@example.com or bad.example" required>
                </label>
                <button type="submit" class="btn ghost small">Add rule</button>
            </form>
        </div>
    @empty
        <p class="muted" style="font-size:14px;margin:0">Add a website first. Mail protection needs a domain.</p>
    @endforelse
</div>

<div class="panel" id="settings">
    <h2>Mail client settings</h2>
    @if ($webmail !== '')
        <p style="margin:0 0 12px">
            <a class="btn small" href="{{ $webmail }}" target="_blank" rel="noopener">Open Roundcube webmail</a>
        </p>
    @endif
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
