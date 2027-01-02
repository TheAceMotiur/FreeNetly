@extends('layouts.admin')

@section('title', 'Integrations')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">System</span>
        <h1>Integrations.</h1>
        <p>Connections to the FreeNetly control panel and the NameSilo domain registrar.</p>
    </div>
</div>

<div class="card" style="margin-bottom: 18px;">
    <div style="display: flex; flex-wrap: wrap; gap: 14px; align-items: center; justify-content: space-between;">
        <div>
            <span class="eyebrow">FreeNetly Control Panel</span>
            <h2 style="margin-top: 14px; font-size: 24px;">Hosting accounts</h2>
        </div>
        @if ($panel['ok'] === true)
            <span class="badge badge-active">Connected</span>
        @elseif ($panel['ok'] === false)
            <span class="badge badge-cancelled">Connection failed</span>
        @elseif ($panel['configured'])
            <span class="badge badge-pending">Saved</span>
        @else
            <span class="badge badge-pending">Not configured</span>
        @endif
    </div>

    <dl class="kv">
        <dt>Panel URL</dt>
        <dd>{{ $panel['url'] !== '' ? $panel['url'] : '—' }}</dd>
        <dt>WHM username</dt>
        <dd class="muted">{{ $panel['username'] !== '' ? $panel['username'] : 'Not saved' }}</dd>
        <dt>WHM password</dt>
        <dd class="muted">{{ $panel['has_password'] ? 'Saved' : 'Not saved' }}</dd>
        <dt>API token</dt>
        <dd class="muted">{{ $panel['has_token'] ? 'Saved' : 'Not saved' }}</dd>
        <dt>Connection</dt>
        <dd class="muted">{{ $panel['mode'] }}@if ($panel['insecure']) · SSL check off @endif</dd>
        <dt>Status</dt>
        <dd class="muted">{{ $panel['message'] }}</dd>
    </dl>

    <form method="POST" action="{{ route('admin.integrations.freenetly.update') }}" style="margin-top: 18px;">
        @csrf
        <div class="form-grid">
            <div class="field">
                <label for="freenetly_url">Panel URL</label>
                <input class="input" id="freenetly_url" name="url" type="url" placeholder="https://your-server:2087" value="{{ old('url', $panel['url']) }}">
                <p class="hint">The WHM address, usually <span class="mono">https://server-ip:2087</span>.</p>
                @error('url') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="freenetly_username">WHM username</label>
                <input class="input" id="freenetly_username" name="username" type="text" placeholder="root or a reseller username" value="{{ old('username', $panel['username']) }}" autocomplete="off">
                <p class="hint">The username you use to log in to WHM.</p>
                @error('username') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="freenetly_password">WHM password</label>
                <input class="input" id="freenetly_password" name="password" type="password" placeholder="{{ $panel['has_password'] ? 'Saved — leave empty to keep it' : 'WHM password' }}" autocomplete="new-password">
                <p class="hint">Used with the username when no API token is set.</p>
                @error('password') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="freenetly_token">API token</label>
                <input class="input" id="freenetly_token" name="token" type="password" placeholder="{{ $panel['has_token'] ? 'Saved — leave empty to keep it' : 'WHM API token (optional)' }}" autocomplete="new-password">
                <p class="hint">Make one in WHM → Development → Manage API Tokens. It is used instead of the password.</p>
                @error('token') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field full">
                <label class="check">
                    <input type="checkbox" name="insecure" value="1" @checked(old('insecure', $panel['insecure']))> Allow self-signed certificate (skip SSL check)
                </label>
                <p class="hint">Tick this when the panel shows a certificate error for your server IP.</p>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-light">Save FreeNetly</button>
        </div>
    </form>

    @if ($panel['configured'])
        <div class="actions" style="margin-top: 12px;">
            <form method="POST" action="{{ route('admin.integrations.freenetly.test') }}">
                @csrf
                <button type="submit" class="btn btn-outline btn-sm">Test connection</button>
            </form>
            <form method="POST" action="{{ route('admin.integrations.freenetly.packages.sync') }}">
                @csrf
                <button type="submit" class="btn btn-outline btn-sm">Sync packages from WHM</button>
            </form>
            <form method="POST" action="{{ route('admin.hosting-accounts.import') }}">
                @csrf
                <button type="submit" class="btn btn-outline btn-sm">Import accounts from panel</button>
            </form>
            <a href="{{ route('admin.hosting-accounts.index') }}" class="btn btn-outline btn-sm">View imported accounts</a>
        </div>
    @endif

    <p class="hint" style="margin-top: 14px;">
        FreeNetly connects to WHM at <span class="mono">/json-api</span> with these details. When an admin sets a hosting order to active, FreeNetly finds the WHM account with the order's domain and resumes it. Cancelling the order suspends that account. Create the account in WHM (List Accounts) before you activate the order. If WHM answers 404, the server is not WHM: clear the WHM username and WHM password, keep only the panel API token, save, and test again.
    </p>

    @if (($packages ?? collect())->isNotEmpty())
        <div style="margin-top: 16px;">
            <span class="eyebrow">Synced packages</span>
            <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px;">
                @foreach ($packages as $package)
                    <span class="badge">{{ $package->name }}</span>
                @endforeach
            </div>
            <p class="hint" style="margin-top: 8px;">Pick one of these packages on each hosting plan (Hosting plans → Edit).</p>
        </div>
    @elseif ($panel['configured'])
        <p class="hint" style="margin-top: 16px;">No packages are synced yet. Use <b>Sync packages from WHM</b> above, then select a package on each hosting plan.</p>
    @endif

    @if ($panel['ok'] === true)
        @if (empty($accounts))
            <div class="empty" style="padding-bottom: 0;">The panel has no hosting accounts yet.</div>
        @else
            <div class="table-wrap" style="margin-top: 18px;">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Domain</th>
                            <th>Owner</th>
                            <th>Package</th>
                            <th>State</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($accounts as $account)
                            <tr>
                                <td class="num" style="font-size: 14px;">{{ $account['domain'] ?? '—' }}</td>
                                <td>
                                    <div class="cell-title">{{ $account['name'] ?? '—' }}</div>
                                    <div class="cell-sub">{{ $account['email'] ?? '' }}</div>
                                </td>
                                <td class="muted">{{ is_array($account['package'] ?? null) ? ($account['package']['name'] ?? '—') : ($account['package'] ?? '—') }}</td>
                                <td>
                                    @if (! empty($account['suspended_at']))
                                        <span class="badge badge-cancelled">Suspended</span>
                                    @else
                                        <span class="badge badge-active">Active</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="actions" style="flex-wrap: wrap;">
                                        @if (empty($account['suspended_at']))
                                            <form method="POST" action="{{ route('admin.integrations.freenetly.login', [$account['id'], 'panel']) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-dark btn-sm">Open panel</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.integrations.freenetly.login', [$account['id'], 'webmail']) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-outline btn-sm">Webmail</button>
                                            </form>
                                        @endif
                                        @if (! empty($account['suspended_at']))
                                            <form method="POST" action="{{ route('admin.integrations.freenetly.resume', $account['id']) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-outline btn-sm">Resume</button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('admin.integrations.freenetly.suspend', $account['id']) }}" onsubmit="return confirm('Suspend {{ $account['domain'] ?? 'this account' }} on the FreeNetly panel?');">
                                                @csrf
                                                <button type="submit" class="btn btn-danger btn-sm">Suspend</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</div>

<div class="card" style="margin-bottom: 18px;">
    <div style="display: flex; flex-wrap: wrap; gap: 14px; align-items: center; justify-content: space-between;">
        <div>
            <span class="eyebrow">Polar</span>
            <h2 style="margin-top: 14px; font-size: 24px;">Card payments</h2>
        </div>
        @if ($polar['configured'])
            <span class="badge badge-active">Configured · {{ $polar['environment'] }}</span>
        @else
            <span class="badge badge-pending">Not configured</span>
        @endif
    </div>

    <dl class="kv">
        <dt>Environment</dt>
        <dd class="muted">{{ $polar['environment'] === 'production' ? 'Production (live)' : 'Sandbox (test)' }}</dd>
        <dt>Access token</dt>
        <dd class="muted">{{ $polar['has_token'] ? 'Saved' : 'Not saved' }}</dd>
        <dt>Webhook secret</dt>
        <dd class="muted">{{ $polar['has_webhook'] ? 'Saved' : 'Not saved' }}</dd>
        <dt>Default product ID</dt>
        <dd class="mono muted">{{ $polar['product_id'] !== '' ? $polar['product_id'] : '—' }}</dd>
        <dt>Webhook URL</dt>
        <dd class="mono muted" style="word-break: break-all;">{{ $polar['webhook_url'] }}</dd>
    </dl>

    <form method="POST" action="{{ route('admin.integrations.polar.update') }}" style="margin-top: 18px;">
        @csrf
        <div class="form-grid">
            <div class="field">
                <label for="polar_environment">Environment</label>
                <select class="select" id="polar_environment" name="environment">
                    <option value="sandbox" @selected(old('environment', $polar['environment']) === 'sandbox')>Sandbox (test)</option>
                    <option value="production" @selected(old('environment', $polar['environment']) === 'production')>Production (live)</option>
                </select>
                @error('environment') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="polar_product_id">Default product ID</label>
                <input class="input mono" id="polar_product_id" name="product_id" type="text" value="{{ old('product_id', $polar['product_id']) }}" placeholder="00000000-0000-0000-0000-000000000000">
                <p class="hint">Used when an invoice has no hosting plan with its own Polar product ID, for example a domain-only invoice. A plan product ID is set on each plan.</p>
                @error('product_id') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="polar_access_token">Access token</label>
                <input class="input" id="polar_access_token" name="access_token" type="password" placeholder="{{ $polar['has_token'] ? 'Saved — leave empty to keep it' : 'polar_oat_...' }}" autocomplete="new-password">
                <p class="hint">Make an organization access token in Polar → Settings → Developers → Access tokens.</p>
                @error('access_token') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="polar_webhook_secret">Webhook secret</label>
                <input class="input" id="polar_webhook_secret" name="webhook_secret" type="password" placeholder="{{ $polar['has_webhook'] ? 'Saved — leave empty to keep it' : 'whsec_...' }}" autocomplete="new-password">
                <p class="hint">In Polar → Settings → Webhooks, add the URL above for the event <span class="mono">order.paid</span> and copy the secret here.</p>
                @error('webhook_secret') <p class="error-text">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-light">Save Polar</button>
        </div>
    </form>

    @if ($polar['configured'])
        <form method="POST" action="{{ route('admin.integrations.polar.test') }}" style="margin-top: 12px;">
            @csrf
            <button type="submit" class="btn btn-outline btn-sm">Test connection</button>
        </form>
    @endif

    <p class="hint" style="margin-top: 14px;">
        Customers see a <b>Pay with Polar</b> button on unpaid invoices. Polar sends an <span class="mono">order.paid</span> webhook to the URL above; FreeNetly checks the signature, marks the invoice paid, and activates the orders (it creates the hosting account with the plan's package and registers domains). Checkout is opened in USD with the invoice amount.
    </p>
</div>

<div class="card">
    <div style="display: flex; flex-wrap: wrap; gap: 14px; align-items: center; justify-content: space-between;">
        <div>
            <span class="eyebrow">NameSilo</span>
            <h2 style="margin-top: 14px; font-size: 24px;">Domain registrar</h2>
        </div>
        @if ($registrar['configured'])
            <span class="badge badge-active">Configured · {{ $registrar['environment'] }}</span>
        @else
            <span class="badge badge-pending">Not configured</span>
        @endif
    </div>

    <dl class="kv">
        <dt>API base</dt>
        <dd class="mono muted">{{ $registrar['base_url'] }}</dd>
        <dt>API key</dt>
        <dd class="muted">{{ $registrar['has_key'] ? 'Saved' : 'Not saved' }}</dd>
        <dt>Nameservers</dt>
        <dd class="mono muted">{{ implode(', ', $registrar['nameservers']) }}</dd>
        <dt>Imported extensions</dt>
        <dd class="muted">{{ $registrar['tld_count'] > 0 ? $registrar['tld_count'].' extension(s) · last import '.($registrar['tld_imported_at'] ?? '—') : 'Not imported yet' }}</dd>
        <dt>Status</dt>
        <dd class="muted">{{ $registrar['message'] }}</dd>
    </dl>

    <form method="POST" action="{{ route('admin.integrations.namesilo.update') }}" style="margin-top: 18px;">
        @csrf
        <div class="form-grid">
            <div class="field">
                <label for="api_key">API key</label>
                <input class="input" id="api_key" name="api_key" type="password" placeholder="{{ $registrar['has_key'] ? 'Saved — leave empty to keep it' : '' }}" autocomplete="new-password">
                <p class="hint">Make an API key in your NameSilo account (API Manager).</p>
                @error('api_key') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="environment">Environment</label>
                <select class="select" id="environment" name="environment">
                    @foreach (['sandbox' => 'Sandbox', 'live' => 'Live'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('environment', $registrar['environment']) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="hint">Use sandbox with your NameSilo sandbox key first, then live.</p>
                @error('environment') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="ns1">Nameserver 1</label>
                <input class="input" id="ns1" name="ns1" type="text" value="{{ old('ns1', $registrar['nameservers'][0] ?? 'ns1.freenetly.com') }}">
                @error('ns1') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="ns2">Nameserver 2</label>
                <input class="input" id="ns2" name="ns2" type="text" value="{{ old('ns2', $registrar['nameservers'][1] ?? 'ns2.freenetly.com') }}">
                @error('ns2') <p class="error-text">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-light">Save NameSilo</button>
        </div>
    </form>

    <p class="hint" style="margin-top: 14px;">
        With NameSilo connected, the domain search checks names at the registrar. When an admin sets a domain order to active, FreeNetly sends the registrant contact and registers the domain at NameSilo for the order's years.
    </p>

    @if ($registrar['configured'])
        <div class="actions" style="margin-top: 18px; flex-wrap: wrap;">
            <form method="POST" action="{{ route('admin.integrations.namesilo.test') }}">
                @csrf
                <button type="submit" class="btn btn-outline btn-sm">Test connection</button>
            </form>
            <form method="POST" action="{{ route('admin.integrations.namesilo.import-tlds') }}">
                @csrf
                <button type="submit" class="btn btn-light btn-sm">Import all TLDs and prices</button>
            </form>
        </div>
        <p class="hint" style="margin-top: 12px;">The import reads every extension and price from NameSilo. Sale price = (NameSilo cost + ${{ number_format((float) config('domains.profit', 1.00), 2) }} profit + ${{ number_format((float) config('polar.fee_fixed', 0.50), 2) }} Polar fixed fee) ÷ (1 − {{ rtrim(rtrim(number_format(\App\Support\DomainPricing::polarFeePercent(), 2), '0'), '.') }}% Polar fee), rounded up to the next cent. The Polar fee is {{ rtrim(rtrim(number_format((float) config('polar.fee_percent', 5.0), 2), '0'), '.') }}% plus {{ rtrim(rtrim(number_format((float) config('polar.non_us_fee_percent', 1.5), 2), '0'), '.') }}% non-US card fee for every sale. It runs daily at 04:45 too.</p>
    @endif
</div>

<div class="card" style="margin-top: 18px;">
    <div style="display: flex; flex-wrap: wrap; gap: 14px; align-items: center; justify-content: space-between;">
        <div>
            <span class="eyebrow">Support</span>
            <h2 style="margin-top: 10px; font-size: 24px;">Email replies to tickets</h2>
        </div>
        @if ($inbound['enabled'])
            <span class="badge badge-active">Ready</span>
        @else
            <span class="badge badge-pending">Needs setup</span>
        @endif
    </div>

    <p class="hint" style="margin-top: 12px;">
        When this is set up, each email we send to a customer about a ticket gets a <b>Reply-To</b> address like <span class="mono">reply+12-a1b2c3d4e5f6a7b8@{{ $inbound['effective_domain'] !== '' ? $inbound['effective_domain'] : 'replies.yourdomain.com' }}</span>.
        The customer can answer that email like any other mail. Your mail service forwards mail for that domain to the webhook URL below. The reply becomes a new message on the ticket and reopens it if it was closed.
        The sender must be the email address on the ticket. Attachments are not read from email replies.
    </p>

    <dl class="kv" style="margin-top: 14px;">
        <dt>Reply domain</dt>
        <dd class="muted">{{ $inbound['effective_domain'] !== '' ? $inbound['effective_domain'] : 'Not set' }}@if ($inbound['reply_domain'] === '' && $inbound['effective_domain'] !== '') (taken from your From address)@endif</dd>
        <dt>Webhook secret</dt>
        <dd class="muted">{{ $inbound['has_secret'] ? 'Created' : 'Not created yet' }}</dd>
        <dt>Webhook URL</dt>
        <dd class="mono muted" style="word-break: break-all;">{{ $inbound['webhook_url'] ?? 'Create a webhook secret first' }}</dd>
    </dl>

    <form method="POST" action="{{ route('admin.integrations.inbound.update') }}" style="margin-top: 18px;">
        @csrf
        <div class="form-grid">
            <div class="field">
                <label for="inbound_reply_domain">Reply domain</label>
                <input class="input" id="inbound_reply_domain" name="reply_domain" type="text" value="{{ old('reply_domain', $inbound['reply_domain']) }}" maxlength="190" placeholder="replies.freenetly.com">
                <p class="hint">Use a domain or subdomain where your mail service can receive mail and forward it to the webhook URL. Leave empty to use the domain of your From address.</p>
                @error('reply_domain') <p class="error-text">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="form-actions" style="margin-top: 12px;">
            <button type="submit" class="btn btn-light btn-sm">Save reply domain</button>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.integrations.inbound.secret') }}" style="margin-top: 12px;" onsubmit="return confirm('Make a new webhook secret? The old webhook URL stops working at once.');">
        @csrf
        <button type="submit" class="btn btn-outline btn-sm">{{ $inbound['has_secret'] ? 'New webhook secret' : 'Create webhook secret' }}</button>
    </form>

    <p class="hint" style="margin-top: 14px;">
        How to connect: make a forwarding rule at your mail service for the reply domain. Forward all mail to the webhook URL and keep the original recipient address.
        The forwarder must send a POST with these fields in the body: <span class="mono">to</span>, <span class="mono">from</span> (or <span class="mono">sender</span>), <span class="mono">subject</span> and <span class="mono">text</span> (or <span class="mono">body-plain</span>). JSON or form data works.
        If the original recipient address is lost, the ticket number in the subject is used instead.
    </p>
</div>

<div class="card" style="margin-top: 18px;" id="billing-api">
    <div style="display: flex; flex-wrap: wrap; gap: 14px; align-items: center; justify-content: space-between;">
        <div>
            <span class="eyebrow">Billing</span>
            <h2 style="margin-top: 10px; font-size: 24px;">Shared billing API</h2>
        </div>
        @if ($billingApi['has_key'])
            <span class="badge badge-active">Ready</span>
        @else
            <span class="badge badge-pending">Needs setup</span>
        @endif
    </div>

    <p class="hint" style="margin-top: 12px;">
        Other apps, such as OneNetly Billing, use this API to put invoices, payments and renewals in one place.
        An invoice made here shows in the customer account on this site, can be paid with Polar, and follows the same email and overdue rules.
    </p>

    <dl class="kv" style="margin-top: 14px;">
        <dt>Base URL</dt>
        <dd class="mono muted" style="word-break: break-all;">{{ $billingApi['base_url'] }}</dd>
        <dt>API key</dt>
        <dd class="muted">{{ $billingApi['has_key'] ? 'Created' : 'Not created yet' }}</dd>
    </dl>

    @if (session('new_billing_key'))
        <div class="card" style="margin-top: 14px; background: var(--surface-soft, #f7f7f8);">
            <span class="eyebrow">New API key</span>
            <p class="hint" style="margin-top: 8px;">Copy this key now. It is not shown again. Put it in the other app as the billing API key.</p>
            <p class="mono" style="margin-top: 10px; word-break: break-all;">{{ session('new_billing_key') }}</p>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.integrations.billing.key') }}" style="margin-top: 12px;" onsubmit="return confirm('Make a new billing API key? The old key stops working at once.');">
        @csrf
        <button type="submit" class="btn btn-outline btn-sm">{{ $billingApi['has_key'] ? 'New API key' : 'Create API key' }}</button>
    </form>

    <p class="hint" style="margin-top: 14px;">
        Send the key in the header <span class="mono">Authorization: Bearer &lt;key&gt;</span>.
        Endpoints: <span class="mono">GET /ping</span>, <span class="mono">GET /invoices</span>, <span class="mono">POST /invoices</span>,
        <span class="mono">GET /invoices/{number}</span>, <span class="mono">POST /invoices/{number}/paid</span>, <span class="mono">POST /invoices/{number}/checkout</span> (returns a Polar checkout link for an unpaid invoice) and <span class="mono">POST /invoices/{number}/cancel</span>.
        For card payment, set the Polar access token, webhook secret and default product ID in the Polar card on this page. The webhook URL is the one shown there.
        Post an invoice with <span class="mono">external_ref</span>, <span class="mono">customer.email</span> and <span class="mono">items</span> (a list of <span class="mono">description</span> and <span class="mono">amount</span>).
        Post the same <span class="mono">external_ref</span> again to get the same invoice. No duplicate invoice is made.
    </p>
</div>
@endsection
