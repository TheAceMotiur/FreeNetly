<div class="tool-sections">
    @foreach ($sections as $section)
        @continue(empty($section['tools']))
        <details class="tool-section" open>
            <summary>
                <span class="section-title">
                    <x-icon :name="$section['icon'] ?? 'grid'" />
                    {{ $section['title'] }}
                </span>
                <x-icon name="chevron" class="chevron" />
            </summary>
            <div class="tool-grid">
                @foreach ($section['tools'] as $tool)
                    <a class="tool-tile" href="{{ $tool['url'] }}"
                       @if (! empty($tool['external'])) target="_blank" rel="noopener" @endif>
                        <span class="tile-icon"><x-icon :name="$tool['icon'] ?? 'grid'" /></span>
                        <span>{{ $tool['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </details>
    @endforeach
</div>

<div id="noTools" class="muted" style="display:none;padding:18px 4px">No tool matches your search.</div>
