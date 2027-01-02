@php
    // $slot: banner | in_article | multiplex (set in config/ads.php or Admin -> Settings -> AdSense)
    // $format: display (default) | in_article | multiplex
    $adSlotId = \App\Support\Ads::slot($slot ?? '');
    $adShow = $adSlotId !== ''
        && \App\Support\Ads::shouldShow(request()->routeIs(...\App\Support\Ads::CONTENT_ROUTES));
    $adFormat = $format ?? 'display';
@endphp
@if ($adShow)
    <div class="ad-slot {{ ! empty($card) ? 'ad-slot-card' : '' }}" role="complementary" aria-label="Advertisement">
        <span class="ad-label">Advertisement</span>
        @if ($adFormat === 'in_article')
            <ins class="adsbygoogle ad-in-article"
                 style="display:block; text-align:center;"
                 data-ad-layout="in-article"
                 data-ad-format="fluid"
                 data-ad-client="{{ \App\Support\Ads::client() }}"
                 data-ad-slot="{{ $adSlotId }}"></ins>
        @elseif ($adFormat === 'multiplex')
            <ins class="adsbygoogle ad-multiplex"
                 style="display:block"
                 data-ad-format="autorelaxed"
                 data-ad-client="{{ \App\Support\Ads::client() }}"
                 data-ad-slot="{{ $adSlotId }}"></ins>
        @else
            <ins class="adsbygoogle ad-display"
                 style="display:block"
                 data-ad-client="{{ \App\Support\Ads::client() }}"
                 data-ad-slot="{{ $adSlotId }}"
                 data-ad-format="auto"
                 data-full-width-responsive="true"></ins>
        @endif
        <script>(adsbygoogle = window.adsbygoogle || []).push({});</script>
    </div>
@endif
