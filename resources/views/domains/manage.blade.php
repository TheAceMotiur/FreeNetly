@extends(auth()->user()->isAdmin() ? 'layouts.admin' : 'layouts.app')

@section('title', $domain->name.' management')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Domain management</span>
        <h1 class="mono" style="word-break: break-word;">{{ $domain->name }}</h1>
        <p>DNS records, nameservers and domain settings at NameSilo.</p>
    </div>
    <div class="actions">
        @if ($isStaff)
            <a href="{{ route('admin.domains.index') }}" class="btn btn-outline btn-sm">Back to domains</a>
        @else
            <a href="{{ route('dashboard') }}" class="btn btn-outline btn-sm">Back to dashboard</a>
        @endif
    </div>
</div>

@if ($error)
    <div class="alert alert-error" role="alert">{{ $error }}</div>
@endif

<div class="card" style="margin-bottom: 18px;">
    <div style="display: flex; flex-wrap: wrap; gap: 14px; align-items: center; justify-content: space-between;">
        <div>
            <span class="eyebrow">Overview</span>
            <h2 style="margin-top: 14px; font-size: 22px;">Registry details</h2>
        </div>
        <span class="badge badge-{{ $domain->status === 'active' ? 'active' : 'pending' }}">{{ ucfirst($domain->status) }}</span>
    </div>

    <dl class="kv">
        <dt>Registrar</dt>
        <dd class="muted">{{ $domain->registrar === 'namesilo' ? 'NameSilo' : ($domain->registrar ?: 'Manual') }}</dd>
        <dt>Registered</dt>
        <dd class="muted">{{ $domain->registered_at?->format('M j, Y') ?? '—' }}</dd>
        <dt>Expires</dt>
        <dd class="muted">{{ $domain->expires_at?->format('M j, Y') ?? '—' }}@if ($registrar['expires'] !== '') · NameSilo: {{ $registrar['expires'] }}@endif</dd>
        @if ($details)
            <dt>NameSilo status</dt>
            <dd class="muted">{{ $registrar['status'] !== '' ? $registrar['status'] : '—' }}</dd>
            <dt>Domain lock</dt>
            <dd class="muted">
                @if ($registrar['locked'] === true)
                    <span class="badge badge-active">Locked</span>
                @elseif ($registrar['locked'] === false)
                    <span class="badge badge-pending">Unlocked</span>
                @else
                    —
                @endif
            </dd>
            <dt>WHOIS privacy</dt>
            <dd class="muted">
                @if ($registrar['private'] === true)
                    <span class="badge badge-active">On</span>
                @elseif ($registrar['private'] === false)
                    <span class="badge badge-pending">Off</span>
                @else
                    —
                @endif
            </dd>
            <dt>Auto-renew at NameSilo</dt>
            <dd class="muted">
                @if ($registrar['auto_renew'] === true)
                    <span class="badge badge-active">On</span>
                @elseif ($registrar['auto_renew'] === false)
                    <span class="badge badge-pending">Off</span>
                @else
                    —
                @endif
            </dd>
            @if ($registrar['verification'] !== '')
                <dt>Registrant email verification</dt>
                <dd class="muted">{{ $registrar['verification'] }}</dd>
            @endif
            @if ($registrar['forward_url'] !== '' && strtolower($registrar['forward_url']) !== 'n/a')
                <dt>Forwarding</dt>
                <dd class="mono muted" style="word-break: break-all;">{{ $registrar['forward_url'] }}</dd>
            @endif
            <dt>Nameservers</dt>
            <dd class="mono muted" style="word-break: break-word;">{{ $registrar['nameservers'] !== [] ? implode(', ', $registrar['nameservers']) : '—' }}</dd>
        @endif
    </dl>

    @if ($managed)
        <div class="actions" style="margin-top: 16px; flex-wrap: wrap;">
            <form method="POST" action="{{ route('domains.lock', $domain) }}">
                @csrf
                <input type="hidden" name="action" value="{{ $registrar['locked'] === true ? 'unlock' : 'lock' }}">
                <button type="submit" class="btn btn-outline btn-sm">{{ $registrar['locked'] === true ? 'Unlock domain' : 'Lock domain' }}</button>
            </form>
            <form method="POST" action="{{ route('domains.privacy', $domain) }}">
                @csrf
                <input type="hidden" name="action" value="{{ $registrar['private'] === true ? 'remove' : 'add' }}">
                <button type="submit" class="btn btn-outline btn-sm">{{ $registrar['private'] === true ? 'Turn off WHOIS privacy' : 'Turn on WHOIS privacy' }}</button>
            </form>
            <form method="POST" action="{{ route('domains.auto-renew', $domain) }}">
                @csrf
                <input type="hidden" name="action" value="{{ $registrar['auto_renew'] === true ? 'off' : 'on' }}">
                <button type="submit" class="btn btn-outline btn-sm">{{ $registrar['auto_renew'] === true ? 'Turn off auto-renew' : 'Turn on auto-renew' }}</button>
            </form>
            <form method="POST" action="{{ route('domains.auth-code', $domain) }}" onsubmit="return confirm('Send the transfer code of {{ $domain->name }} to the registrant contact email?');">
                @csrf
                <button type="submit" class="btn btn-outline btn-sm">Email transfer code</button>
            </form>
            <form method="POST" action="{{ route('domains.sync', $domain) }}">
                @csrf
                <button type="submit" class="btn btn-outline btn-sm">Refresh from NameSilo</button>
            </form>
        </div>

        <p class="hint" style="margin-top: 12px;">
            Auto-renew at NameSilo is separate from the FreeNetly renewal invoice. When auto-renew is on, NameSilo charges your NameSilo account near the expiry date.
            The transfer code goes to the registrant contact email saved at NameSilo. Unlock the domain before you start a transfer at another registrar.
        </p>
    @endif
</div>

@if ($managed)
    <div class="card" style="margin-bottom: 18px;">
        <span class="eyebrow">Nameservers</span>
        <h2 style="margin-top: 12px; font-size: 22px;">DNS servers</h2>
        <p class="hint" style="margin-top: 8px;">Change the nameservers that the registry uses for {{ $domain->name }}. Enter at least two nameservers. Use custom nameservers instead of the records below when another DNS service holds your records.</p>

        <form method="POST" action="{{ route('domains.nameservers', $domain) }}" style="margin-top: 16px;">
            @csrf
            <div class="form-grid">
                @for ($i = 0; $i < 5; $i++)
                    <div class="field">
                        <label for="ns_{{ $i }}">Nameserver {{ $i + 1 }}@if ($i < 2) <span class="muted">(required)</span>@endif</label>
                        <input class="input mono" id="ns_{{ $i }}" name="ns[]" type="text" placeholder="ns{{ $i + 1 }}.example.com" value="{{ old('ns.'.$i, $nameservers[$i] ?? ($i < 2 ? config('namesilo.nameservers.'.$i) : '')) }}" @if ($i < 2) required @endif>
                        @error('ns.'.$i) <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                @endfor
            </div>
            @error('ns') <p class="error-text">{{ $message }}</p> @enderror
            <div class="form-actions">
                <button type="submit" class="btn btn-light btn-sm">Save nameservers</button>
            </div>
        </form>
    </div>

    <div class="card">
        <span class="eyebrow">DNS records</span>
        <h2 style="margin-top: 12px; font-size: 22px;">Records</h2>
        <p class="hint" style="margin-top: 8px;">Leave the host empty or use @ for the root domain. Enter a relative host like <span class="mono">www</span> for a subdomain. TTL and distance are optional; the TTL default is 7207 and the MX distance default is 10.</p>

        @if ($dnsError)
            <div class="alert alert-error" role="alert" style="margin-top: 14px;">{{ $dnsError }}</div>
        @endif

        <form method="POST" action="{{ route('domains.dns.add', $domain) }}" style="margin-top: 16px;">
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="rrtype">Type</label>
                    <select class="select" id="rrtype" name="rrtype" required>
                        @foreach (['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA'] as $type)
                            <option value="{{ $type }}" @selected(old('rrtype', 'A') === $type)>{{ $type }}</option>
                        @endforeach
                    </select>
                    @error('rrtype') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="rrhost">Host</label>
                    <input class="input mono" id="rrhost" name="rrhost" type="text" maxlength="255" placeholder="www" value="{{ old('rrhost') }}">
                    @error('rrhost') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="rrvalue">Value</label>
                    <input class="input mono" id="rrvalue" name="rrvalue" type="text" maxlength="2048" required placeholder="203.0.113.10" value="{{ old('rrvalue') }}">
                    @error('rrvalue') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="rrttl">TTL</label>
                    <input class="input mono" id="rrttl" name="rrttl" type="number" min="60" max="86400" placeholder="7207" value="{{ old('rrttl') }}">
                    @error('rrttl') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="rrdistance">MX distance</label>
                    <input class="input mono" id="rrdistance" name="rrdistance" type="number" min="0" max="1000" placeholder="10" value="{{ old('rrdistance') }}">
                    @error('rrdistance') <p class="error-text">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-light btn-sm">Add DNS record</button>
            </div>
        </form>

        @if ($records === [])
            <div class="empty" style="padding-bottom: 0; margin-top: 16px;">No DNS records are loaded. Use Refresh from NameSilo above or add the first record.</div>
        @else
            <div class="table-wrap" style="margin-top: 18px;">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Host</th>
                            <th>Value</th>
                            <th>TTL</th>
                            <th>Distance</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($records as $record)
                            <tr>
                                <td><span class="badge">{{ $record['type'] }}</span></td>
                                <td class="mono" style="font-size: 13.5px; word-break: break-word;">{{ $record['host_relative'] !== '' ? $record['host_relative'] : '@' }}</td>
                                <td class="mono muted" style="font-size: 13.5px; word-break: break-all; max-width: 340px;">{{ $record['value'] }}</td>
                                <td class="num muted">{{ $record['ttl'] !== '' ? $record['ttl'] : '—' }}</td>
                                <td class="num muted">{{ $record['distance'] !== '' ? $record['distance'] : '—' }}</td>
                                <td>
                                    <details>
                                        <summary class="hint" style="cursor: pointer;">Edit</summary>
                                        <form method="POST" action="{{ route('domains.dns.update', [$domain, $record['record_id']]) }}" style="margin-top: 8px; min-width: 240px;">
                                            @csrf
                                            @method('PATCH')
                                            <div class="field">
                                                <label for="edit_host_{{ $record['record_id'] }}">Host</label>
                                                <input class="input mono" id="edit_host_{{ $record['record_id'] }}" name="rrhost" type="text" maxlength="255" value="{{ $record['host_relative'] }}" placeholder="Leave empty for root">
                                            </div>
                                            <div class="field" style="margin-top: 8px;">
                                                <label for="edit_value_{{ $record['record_id'] }}">Value</label>
                                                <input class="input mono" id="edit_value_{{ $record['record_id'] }}" name="rrvalue" type="text" maxlength="2048" required value="{{ $record['value'] }}">
                                            </div>
                                            <div class="field" style="margin-top: 8px;">
                                                <label for="edit_ttl_{{ $record['record_id'] }}">TTL</label>
                                                <input class="input mono" id="edit_ttl_{{ $record['record_id'] }}" name="rrttl" type="number" min="60" max="86400" value="{{ $record['ttl'] }}">
                                            </div>
                                            <div class="field" style="margin-top: 8px;">
                                                <label for="edit_distance_{{ $record['record_id'] }}">MX distance</label>
                                                <input class="input mono" id="edit_distance_{{ $record['record_id'] }}" name="rrdistance" type="number" min="0" max="1000" value="{{ $record['distance'] }}">
                                            </div>
                                            <button type="submit" class="btn btn-light btn-sm" style="margin-top: 8px;">Save record</button>
                                        </form>
                                    </details>
                                    <form method="POST" action="{{ route('domains.dns.delete', [$domain, $record['record_id']]) }}" style="margin-top: 8px;" onsubmit="return confirm('Delete this {{ $record['type'] }} record? This can stop your website or email from working.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="hint" style="margin-top: 12px;">Changes go live after the old TTL runs out. If the domain uses custom nameservers above, these records do not apply.</p>
        @endif
    </div>
@endif
@endsection
