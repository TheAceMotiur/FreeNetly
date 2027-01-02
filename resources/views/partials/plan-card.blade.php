@php
    $featured = $loop->count >= 3 ? $loop->index === 1 : ($loop->first && $loop->count > 1);
@endphp
<article id="plan-{{ $plan->id }}" class="plan {{ $featured ? 'featured' : '' }}">
    @if ($featured)
        <span class="plan-flag">Most popular</span>
    @endif
    <h3>{{ $plan->name }}</h3>
    @if ($plan->tagline)
        <p class="tagline">{{ $plan->tagline }}</p>
    @endif
    <div class="price">
        <b>${{ rtrim(rtrim(number_format((float) $plan->price, 2, '.', ''), '0'), '.') }}</b>
        <span>/ month</span>
    </div>
    <ul>
        @foreach ($plan->features as $feature)
            <li>{{ $feature }}</li>
        @endforeach
    </ul>
    @php
        $subdomainBases = \App\Support\Subdomains::enabled() ? \App\Support\Subdomains::bases() : [];
    @endphp
    <form method="POST" action="{{ route('cart.plans.add', $plan) }}">
        @csrf
        <div class="field" style="margin-bottom: 10px;">
            <label for="domain-{{ $plan->id }}-{{ $loop->index }}">Your domain</label>
            <input id="domain-{{ $plan->id }}-{{ $loop->index }}" type="text" name="domain" value="{{ old('domain') }}" class="input" placeholder="yourname.com" maxlength="253" autocomplete="off">
        </div>
        @if ($subdomainBases !== [])
            <div class="field" style="margin-bottom: 10px; text-align: left;">
                <label for="subdomain-{{ $plan->id }}-{{ $loop->index }}">Or use a free subdomain</label>
                <div style="display: flex; gap: 6px; align-items: center;">
                    <input id="subdomain-{{ $plan->id }}-{{ $loop->index }}" type="text" name="subdomain" value="{{ old('subdomain') }}" class="input" placeholder="mysite" maxlength="30" autocomplete="off" pattern="[a-z0-9]([a-z0-9-]*[a-z0-9])?" title="Letters, numbers and hyphens only" data-subdomain-check>
                    @if (count($subdomainBases) === 1)
                        <input type="hidden" name="subdomain_base" value="{{ $subdomainBases[0] }}">
                        <span class="mono muted" style="white-space: nowrap;">.{{ $subdomainBases[0] }}</span>
                    @else
                        <select name="subdomain_base" class="select" aria-label="Subdomain ending">
                            @foreach ($subdomainBases as $base)
                                <option value="{{ $base }}" @selected(old('subdomain_base') === $base)>{{ $base }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>
                <p class="hint" style="margin-top: 4px;">Free with your hosting plan. Leave empty to use your own domain above. <a href="{{ route('subdomains.rules') }}" style="text-decoration: underline;">Subdomain rules</a></p>
                <p class="hint" data-subdomain-status aria-live="polite" style="margin-top: 4px;"></p>
            </div>
        @endif
        @if (! empty($addons) && $addons->isNotEmpty())
            <div style="margin-bottom: 12px; text-align: left;">
                <span class="hint" style="display: block; margin-bottom: 6px;">Add extras (one-time):</span>
                @foreach ($addons as $addon)
                    <label style="display: flex; gap: 8px; align-items: flex-start; font-size: 14px; margin-bottom: 6px;">
                        <input type="checkbox" name="addons[]" value="{{ $addon->id }}" style="margin-top: 3px;" @checked(in_array($addon->id, array_map('intval', (array) old('addons', []))))>
                        <span>
                            {{ $addon->name }} <b>+${{ number_format((float) $addon->price, 2) }}</b>
                            @if ($addon->description)
                                <span class="hint" style="display: block;">{{ $addon->description }}</span>
                            @endif
                        </span>
                    </label>
                @endforeach
            </div>
        @endif
        <button type="submit" class="btn {{ $featured ? 'btn-light' : 'btn-outline' }} btn-block">Add {{ $plan->name }} to cart</button>
    </form>

    @once
        <script>
            (function () {
                var timer = null;

                document.addEventListener('input', function (event) {
                    var input = event.target.closest('[data-subdomain-check]');

                    if (!input || !input.form) {
                        return;
                    }

                    var form = input.form;
                    var baseField = form.querySelector('[name="subdomain_base"]');
                    var status = form.querySelector('[data-subdomain-status]');
                    var label = input.value.trim().toLowerCase();

                    clearTimeout(timer);
                    status.textContent = '';
                    status.style.color = '';

                    if (label.length < 3 || label.indexOf('.') !== -1) {
                        return;
                    }

                    timer = setTimeout(function () {
                        var base = baseField ? baseField.value : '';
                        var url = '{{ route('subdomains.check') }}?label=' + encodeURIComponent(label) + '&base=' + encodeURIComponent(base);

                        fetch(url, { headers: { 'Accept': 'application/json' } })
                            .then(function (response) { return response.json(); })
                            .then(function (data) {
                                if (input.value.trim().toLowerCase() !== label) {
                                    return;
                                }

                                status.textContent = data.message + (data.suggestions && data.suggestions.length ? ' Try: ' + data.suggestions.join(', ') : '');
                                status.style.color = data.ok ? '#15803d' : '#b91c1c';
                            })
                            .catch(function () {});
                    }, 400);
                });
            })();
        </script>
    @endonce
</article>
