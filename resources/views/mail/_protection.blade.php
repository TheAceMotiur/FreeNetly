<div class="panel" id="protection">
    <h2>Spam and virus protection</h2>
    <p class="muted" style="font-size:13px;margin:0 0 14px">
        Set the spam score and the virus check for each mail domain. A lower score
        catches more spam. Spam goes to the Junk folder in webmail. Add an allow or
        block rule for one address or a whole domain.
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
                <input type="hidden" name="return" value="spam-filters">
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
                                <input type="hidden" name="return" value="spam-filters">
                                <button type="submit" style="background:none;border:0;color:inherit;cursor:pointer;padding:0 0 0 4px"
                                        aria-label="Remove rule">×</button>
                            </form>
                        </span>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route($prefix.'.protection.rules.store', $website) }}" class="field">
                @csrf
                <input type="hidden" name="return" value="spam-filters">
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
