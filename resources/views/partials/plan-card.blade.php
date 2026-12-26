@php
    $featured = $loop->count >= 3 ? $loop->index === 1 : ($loop->first && $loop->count > 1);
@endphp
<article class="plan {{ $featured ? 'featured' : '' }}">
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
    <form method="POST" action="{{ route('cart.plans.add', $plan) }}">
        @csrf
        <div class="field" style="margin-bottom: 10px;">
            <label for="domain-{{ $plan->id }}-{{ $loop->index }}">Your domain</label>
            <input id="domain-{{ $plan->id }}-{{ $loop->index }}" type="text" name="domain" value="{{ old('domain') }}" class="input" placeholder="yourname.com" required maxlength="253" autocomplete="off">
        </div>
        <button type="submit" class="btn {{ $featured ? 'btn-light' : 'btn-outline' }} btn-block">Add {{ $plan->name }} to cart</button>
    </form>
</article>
