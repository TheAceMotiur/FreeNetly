@extends('layouts.admin')

@section('title', 'Settings')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">System</span>
        <h1>Settings.</h1>
        <p>Email delivery and the address that gets admin alerts.</p>
    </div>
</div>

<div class="card" style="margin-bottom: 18px;">
    <span class="eyebrow">Email delivery</span>
    <h2 style="margin-top: 14px; font-size: 24px;">Mail settings</h2>
    <p class="hint" style="margin-top: 10px;">
        Order, invoice and ticket emails use these settings. "PHP Mail" sends with the mail function of your server. You do not need SMTP details for it. The SMTP fields stay saved and are only used when you choose SMTP later. "Log" writes emails to the Laravel log file and sends nothing.
    </p>

    <form method="POST" action="{{ route('admin.settings.update') }}" style="margin-top: 18px;">
        @csrf
        <div class="form-grid">
            <div class="field">
                <label for="mailer">Mailer</label>
                <select class="select" id="mailer" name="mailer">
                    <option value="phpmail" @selected(old('mailer', $mail['mailer']) === 'phpmail')>PHP Mail (send with the server, no SMTP needed)</option>
                    <option value="log" @selected(old('mailer', $mail['mailer']) === 'log')>Log (write to file, do not send)</option>
                    <option value="smtp" @selected(old('mailer', $mail['mailer']) === 'smtp')>SMTP (send through your mail server)</option>
                </select>
                @error('mailer') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="encryption">SMTP encryption</label>
                <select class="select" id="encryption" name="encryption">
                    @foreach (['tls' => 'TLS (usually port 587)', 'ssl' => 'SSL (usually port 465)', 'none' => 'None'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('encryption', $mail['encryption']) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('encryption') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="host">SMTP host</label>
                <input class="input" id="host" name="host" type="text" value="{{ old('host', $mail['host']) }}" placeholder="smtp.example.com">
                <p class="hint">Only used when the mailer is SMTP.</p>
                @error('host') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="port">SMTP port</label>
                <input class="input" id="port" name="port" type="number" min="1" max="65535" value="{{ old('port', $mail['port']) }}" placeholder="587">
                @error('port') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="username">SMTP username</label>
                <input class="input" id="username" name="username" type="text" value="{{ old('username', $mail['username']) }}" placeholder="you@example.com" autocomplete="off">
                @error('username') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="password">SMTP password</label>
                <input class="input" id="password" name="password" type="password" placeholder="{{ $mail['has_password'] ? 'Saved — leave empty to keep it' : '' }}" autocomplete="new-password">
                @error('password') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="from_address">From address</label>
                <input class="input" id="from_address" name="from_address" type="email" value="{{ old('from_address', $mail['from_address']) }}" placeholder="hello@freenetly.com">
                @error('from_address') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="from_name">From name</label>
                <input class="input" id="from_name" name="from_name" type="text" value="{{ old('from_name', $mail['from_name']) }}" placeholder="FreeNetly">
                @error('from_name') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field full">
                <label for="admin_email">Admin alert email</label>
                <input class="input" id="admin_email" name="admin_email" type="email" value="{{ old('admin_email', $adminEmail) }}" placeholder="you@example.com">
                <p class="hint">New orders and new ticket messages go to this address.</p>
                @error('admin_email') <p class="error-text">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-light">Save email settings</button>
        </div>
    </form>
</div>

<div class="card" style="margin-bottom: 18px;">
    <span class="eyebrow">Business &amp; billing</span>
    <h2 style="margin-top: 14px; font-size: 24px;">Invoices, tax and automation</h2>
    <p class="hint" style="margin-top: 10px;">These details show on every invoice. Tax is added after the discount. Leave the tax rate at 0 to turn tax off.</p>

    <form method="POST" action="{{ route('admin.settings.business') }}" style="margin-top: 18px;">
        @csrf
        <div class="form-grid">
            <div class="field">
                <label for="business_name">Business name</label>
                <input class="input" id="business_name" name="business_name" type="text" value="{{ old('business_name', $business['name']) }}" maxlength="150">
            </div>
            <div class="field">
                <label for="business_email">Business email on invoices</label>
                <input class="input" id="business_email" name="business_email" type="email" value="{{ old('business_email', $business['email']) }}" maxlength="190">
            </div>
            <div class="field full">
                <label for="business_address">Business address</label>
                <textarea class="input" id="business_address" name="business_address" rows="2" maxlength="500">{{ old('business_address', $business['address']) }}</textarea>
            </div>
            <div class="field">
                <label for="business_tax_number">Business tax number (VAT / GST, optional)</label>
                <input class="input" id="business_tax_number" name="business_tax_number" type="text" value="{{ old('business_tax_number', $business['tax_number']) }}" maxlength="80">
            </div>
            <div class="field">
                <label for="tax_label">Tax label</label>
                <input class="input" id="tax_label" name="tax_label" type="text" value="{{ old('tax_label', $tax['label']) }}" maxlength="30" placeholder="Tax, VAT or GST">
            </div>
            <div class="field">
                <label for="tax_rate">Tax rate (%)</label>
                <input class="input" id="tax_rate" name="tax_rate" type="number" step="0.01" min="0" max="50" value="{{ old('tax_rate', $tax['rate']) }}">
                <p class="hint">0 turns tax off. Prices stay as shown; tax is added on top at checkout and on renewal invoices.</p>
            </div>
            <div class="field">
                <label for="referral_reward">Referral credit value (USD)</label>
                <input class="input" id="referral_reward" name="referral_reward" type="number" step="0.01" min="0" max="500" value="{{ old('referral_reward', $referralReward) }}">
                <p class="hint">Account credit a customer gets when a friend places a first paid order. The credit comes off their next invoice. 0 turns rewards off.</p>
            </div>
            <div class="field">
                <label for="retention_offer_percent">Save offer on cancel requests (% of price)</label>
                <input class="input" id="retention_offer_percent" name="retention_offer_percent" type="number" min="0" max="90" value="{{ old('retention_offer_percent', $retentionOffer ?? 20) }}">
                <p class="hint">When a customer asks to cancel a service, the dashboard offers account credit worth this share of the monthly price. If they accept, the cancel request is withdrawn and the service stays. 0 turns the offer off. Max 90.</p>
            </div>
            <div class="field full">
                <label class="check">
                    <input type="checkbox" name="auto_suspend_overdue" value="1" @checked(old('auto_suspend_overdue', $autoSuspend))>
                    Suspend hosting automatically on day 7 of an unpaid renewal invoice
                </label>
                <p class="hint">When it is off, overdue customers still get notices on day 1, 3 and 7, but no service is suspended. A paid invoice turns the service back on.</p>
            </div>
            <div class="field full">
                <label class="check">
                    <input type="checkbox" name="staff_digest" value="1" @checked(old('staff_digest', $staffDigest ?? true))>
                    Send the daily staff digest email
                </label>
                <p class="hint">One email each morning to admins, support and billing staff: new tickets, paid orders, stuck payments, refund requests and open domain transfers.</p>
            </div>
            <div class="field">
                <label for="sla_hours_high">Reply time for high priority tickets (hours)</label>
                <input class="input" id="sla_hours_high" name="sla_hours_high" type="number" min="1" max="720" value="{{ old('sla_hours_high', $sla['high'] ?? 8) }}">
                <p class="hint">Customers see the reply due time on their ticket. Staff get an alert when a ticket passes it without a reply.</p>
            </div>
            <div class="field">
                <label for="sla_hours_normal">Reply time for normal priority tickets (hours)</label>
                <input class="input" id="sla_hours_normal" name="sla_hours_normal" type="number" min="1" max="720" value="{{ old('sla_hours_normal', $sla['normal'] ?? 24) }}">
            </div>
            <div class="field">
                <label for="sla_hours_low">Reply time for low priority tickets (hours)</label>
                <input class="input" id="sla_hours_low" name="sla_hours_low" type="number" min="1" max="720" value="{{ old('sla_hours_low', $sla['low'] ?? 48) }}">
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-light">Save business settings</button>
        </div>
    </form>
</div>

<div class="card" style="margin-bottom: 18px;">
    <span class="eyebrow">Free subdomains</span>
    <h2 style="margin-top: 14px; font-size: 24px;">Subdomains for hosting plans</h2>
    <p class="hint" style="margin-top: 10px;">
        Customers can pick a free subdomain under these domains instead of using their own domain, for example <span class="mono">mysite.netly.im</span>. The name is checked against orders and hosting accounts, so the same subdomain cannot be ordered twice. Abusive sites are listed in <a href="{{ route('admin.subdomains.index') }}" style="text-decoration: underline;">Admin &rarr; Subdomains</a>, where you can suspend or remove them.
    </p>

    <form method="POST" action="{{ route('admin.settings.subdomains') }}" style="margin-top: 18px;">
        @csrf
        <div class="form-grid">
            <div class="field full">
                <label class="check">
                    <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $subdomains['enabled']))>
                    Offer free subdomains on the website
                </label>
            </div>
            <div class="field full">
                <label for="subdomain_bases">Base domains</label>
                <textarea class="input" id="subdomain_bases" name="bases" rows="2" maxlength="1000" placeholder="netly.im">{{ old('bases', $subdomains['bases']) }}</textarea>
                <p class="hint">One domain per line or separated by commas. Each domain must be yours and point to your hosting server.</p>
                @error('bases') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="subdomain_hosting_ip">Hosting server IP</label>
                <input class="input" id="subdomain_hosting_ip" name="hosting_ip" type="text" value="{{ old('hosting_ip', $subdomains['hosting_ip']) }}" maxlength="45" placeholder="66.29.148.193">
                <p class="hint">The wildcard DNS record must point to this IP. The setup check compares them.</p>
                @error('hosting_ip') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="subdomain_limit_free">Free subdomains per account (Free plan)</label>
                <input class="input" id="subdomain_limit_free" name="limit_free" type="number" min="0" max="100" value="{{ old('limit_free', $subdomains['limit_free']) }}">
                <p class="hint">0 means no free subdomains on the Free plan.</p>
                @error('limit_free') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="subdomain_limit_paid">Free subdomains per account (Paid plans)</label>
                <input class="input" id="subdomain_limit_paid" name="limit_paid" type="number" min="0" max="100" value="{{ old('limit_paid', $subdomains['limit_paid']) }}">
                <p class="hint">Cancelled or removed subdomains do not count.</p>
                @error('limit_paid') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="spaceship_api_key">Spaceship API key (optional)</label>
                <input class="input" id="spaceship_api_key" name="spaceship_api_key" type="password" value="" maxlength="200" autocomplete="new-password" placeholder="{{ $subdomains['spaceship_key_set'] ? 'Saved. Leave empty to keep it' : 'From Spaceship API Manager' }}">
                <p class="hint">Needs the dnsrecords:write permission to save the wildcard record for you.</p>
            </div>
            <div class="field">
                <label for="spaceship_api_secret">Spaceship API secret (optional)</label>
                <input class="input" id="spaceship_api_secret" name="spaceship_api_secret" type="password" value="" maxlength="200" autocomplete="new-password" placeholder="{{ $subdomains['spaceship_secret_set'] ? 'Saved. Leave empty to keep it' : 'From Spaceship API Manager' }}">
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-light">Save subdomain settings</button>
        </div>
    </form>

    <hr style="border: 0; border-top: 1px solid var(--border-soft); margin: 22px 0;">

    <div style="display: flex; flex-wrap: wrap; gap: 10px;">
        <form method="POST" action="{{ route('admin.settings.subdomains.check') }}">
            @csrf
            <button type="submit" class="btn btn-outline">Check DNS and SSL now</button>
        </form>
        <form method="POST" action="{{ route('admin.settings.subdomains.wildcard') }}">
            @csrf
            <button type="submit" class="btn btn-outline">Create wildcard DNS record in Spaceship</button>
        </form>
    </div>

    @if (session('subdomain_checks'))
        <div style="margin-top: 16px;">
            <span class="eyebrow">Check results</span>
            <ul style="margin-top: 10px; padding-left: 0; list-style: none;">
                @foreach (session('subdomain_checks') as $check)
                    <li style="padding: 8px 0; border-top: 1px solid var(--border-soft);">
                        <b>{{ $check['ok'] ? 'PASS' : 'FAIL' }}</b> · {{ $check['name'] }}
                        <div class="hint" style="margin-top: 4px;">{{ $check['detail'] }}</div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <p class="hint" style="margin-top: 16px;">
        <b>DNS setup at your registrar (Spaceship):</b> add a wildcard record for each base domain: type <span class="mono">A</span>, host <span class="mono">*</span>, value = the IP address of your hosting server. Without it, custom subdomains do not open. Also check that the panel issues a free SSL certificate for each subdomain.
    </p>
</div>

<div class="card" style="margin-bottom: 18px;">
    <span class="eyebrow">SEO</span>
    <h2 style="margin-top: 14px; font-size: 24px;">Search engines and link previews</h2>
    <p class="hint" style="margin-top: 10px;">
        The sitemap is ready at <a href="{{ route('seo.sitemap') }}" style="text-decoration: underline;">{{ route('seo.sitemap') }}</a> and the robots rules at <a href="{{ route('seo.robots') }}" style="text-decoration: underline;">{{ route('seo.robots') }}</a>. You do not need to edit them.
    </p>

    <form method="POST" action="{{ route('admin.settings.seo') }}" style="margin-top: 18px;">
        @csrf
        <div class="form-grid">
            <div class="field full">
                <label for="seo_default_description">Default page description</label>
                <textarea class="input" id="seo_default_description" name="seo_default_description" rows="2" maxlength="300">{{ old('seo_default_description', $seo['default_description']) }}</textarea>
                <p class="hint">About 150 to 160 characters works best. This shows under your site name in search results when a page has no own description. Hosting, domains, help articles and the FAQ have their own text.</p>
                @error('seo_default_description') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field full">
                <label for="seo_og_image">Share image address (optional)</label>
                <input class="input" id="seo_og_image" name="seo_og_image" type="text" value="{{ old('seo_og_image', $seo['og_image']) }}" maxlength="500" placeholder="https://your-site.com/images/share.png or /images/share.png">
                <p class="hint">A wide picture (1200 x 630 pixels) that shows when people share your links. You can also upload it to public/images and use /images/share.png.</p>
                @error('seo_og_image') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="seo_google_verification">Google Search Console code (optional)</label>
                <input class="input" id="seo_google_verification" name="seo_google_verification" type="text" value="{{ old('seo_google_verification', $seo['google_verification']) }}" maxlength="100" placeholder="abc123...">
                <p class="hint">Choose the HTML tag method in Search Console and paste only the content value.</p>
                @error('seo_google_verification') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="seo_bing_verification">Bing Webmaster code (optional)</label>
                <input class="input" id="seo_bing_verification" name="seo_bing_verification" type="text" value="{{ old('seo_bing_verification', $seo['bing_verification']) }}" maxlength="100" placeholder="ABC123...">
                @error('seo_bing_verification') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="seo_twitter_handle">X / Twitter handle (optional)</label>
                <input class="input" id="seo_twitter_handle" name="seo_twitter_handle" type="text" value="{{ old('seo_twitter_handle', $seo['twitter_handle']) }}" maxlength="50" placeholder="@freenetly">
                <p class="hint">Shows as the site name on shared links.</p>
                @error('seo_twitter_handle') <p class="error-text">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-light">Save SEO settings</button>
        </div>
    </form>

    <hr style="border: 0; border-top: 1px solid var(--border-soft); margin: 24px 0;">

    <span class="eyebrow">SEO checklist</span>
    <ol class="hint" style="margin-top: 10px; padding-left: 18px; line-height: 1.9;">
        <li>Add your site in Google Search Console and Bing Webmaster Tools. Paste the codes above.</li>
        <li>Send the sitemap address to both tools. They then know your pages.</li>
        <li>Write help articles that answer real customer questions. Each article gets its own title, description and structured data.</li>
        <li>Keep plan names, prices and the business details in Settings up to date. They feed the product data for search.</li>
        <li>Ask happy customers for reviews on public sites. Search engines and new visitors trust them.</li>
        <li>Share your offers and status page links on social media. Check that the link preview looks right.</li>
        <li>Check Search Console every month for broken pages and queries with many views but few clicks.</li>
    </ol>
</div>

<div class="card" style="margin-bottom: 18px;">
    <span class="eyebrow">AdSense</span>
    <h2 style="margin-top: 14px; font-size: 24px;">Google ads on the website</h2>
    <p class="hint" style="margin-top: 10px;">
        Ads show only on public pages with content: home, hosting, domains, help center, FAQ and the subdomain rules. They never show on cart, checkout, login, dashboard, invoices, tickets or admin pages. Staff and signed-in customers with an active paid hosting plan do not see ads. The Free plan still sees ads. Auto ads for <span class="mono">freenetly.com</span> is turned on in AdSense, so Google also picks extra places.
    </p>

    <form method="POST" action="{{ route('admin.settings.ads') }}" style="margin-top: 18px;">
        @csrf
        <div class="form-grid">
            <div class="field full">
                <label class="check">
                    <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $ads['enabled']))>
                    Show ads on the website
                </label>
            </div>
            <div class="field full">
                <label for="adsense_publisher_id">AdSense publisher ID</label>
                <input class="input" id="adsense_publisher_id" name="publisher_id" type="text" value="{{ old('publisher_id', $ads['publisher_id']) }}" maxlength="40" placeholder="ca-pub-1234567890123456">
                <p class="hint">From AdSense &rarr; Account &rarr; Settings &rarr; Account information. The ads.txt file is ready at <a href="{{ route('seo.adstxt') }}" style="text-decoration: underline;" target="_blank">{{ route('seo.adstxt') }}</a>. Leave the field empty to turn all ads off.</p>
                @error('publisher_id') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="adsense_slot_banner">Display banner ad unit ID</label>
                <input class="input" id="adsense_slot_banner" name="slot_banner" type="text" value="{{ old('slot_banner', $ads['slot_banner']) }}" maxlength="30" placeholder="1234567890">
                <p class="hint">Responsive banner on home, hosting, domains, help center and rules pages.</p>
                @error('slot_banner') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="adsense_slot_in_article">In-article ad unit ID</label>
                <input class="input" id="adsense_slot_in_article" name="slot_in_article" type="text" value="{{ old('slot_in_article', $ads['slot_in_article']) }}" maxlength="30" placeholder="1234567890">
                <p class="hint">Inside each help article, after the text.</p>
                @error('slot_in_article') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="adsense_slot_multiplex">Multiplex ad unit ID</label>
                <input class="input" id="adsense_slot_multiplex" name="slot_multiplex" type="text" value="{{ old('slot_multiplex', $ads['slot_multiplex']) }}" maxlength="30" placeholder="1234567890">
                <p class="hint">Recommendation grid at the end of help articles and the FAQ.</p>
                @error('slot_multiplex') <p class="error-text">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-light">Save AdSense settings</button>
        </div>
    </form>
</div>

<div class="card">
    <span class="eyebrow">Check</span>
    <h2 style="margin-top: 14px; font-size: 24px;">Send a test email</h2>
    <p class="hint" style="margin-top: 10px;">Save your settings first, then send a test to check the connection.</p>

    <form method="POST" action="{{ route('admin.settings.test') }}" style="margin-top: 18px;">
        @csrf
        <div class="form-grid">
            <div class="field full">
                <label for="test_to">Send to</label>
                <input class="input" id="test_to" name="to" type="email" value="{{ old('to', $adminEmail) }}" placeholder="you@example.com">
                @error('to') <p class="error-text">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-outline">Send test email</button>
        </div>
    </form>
</div>
@endsection
