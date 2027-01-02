@extends('layouts.app')

@section('title', 'Change plan')

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Hosting</span>
        <h1>Change plan.</h1>
        <p>{{ $order->item_name }}{{ $order->domain ? ' · '.$order->domain : '' }} · Current plan: {{ $current?->name ?? 'Unknown' }} (${{ number_format((float) ($current?->price ?? $order->amount), 2) }}/mo)</p>

        <div class="form-actions" style="margin-top: 18px;">
            <a href="{{ route('dashboard') }}" class="btn btn-outline btn-sm">Back to dashboard</a>
        </div>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        @if ($pendingPlanName)
            <div class="card" style="margin-bottom: 18px; border-left: 4px solid #b45309;">
                <span class="eyebrow">Scheduled switch</span>
                <div style="display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; align-items: center; margin-top: 8px;">
                    <p class="muted" style="margin: 0;">
                        Your service switches to <b>{{ $pendingPlanName }}</b> at the next renewal on {{ $order->renews_at?->format('M j, Y') ?? 'the renewal date' }}. No charge now. An upgrade you pay today replaces this switch.
                    </p>
                    <form method="POST" action="{{ route('hosting.change.cancel', $order) }}" onsubmit="return confirm('Cancel the scheduled switch to {{ $pendingPlanName }}? Your service stays on the current plan.');">
                        @csrf
                        <button type="submit" class="btn btn-outline btn-sm">Cancel switch</button>
                    </form>
                </div>
            </div>
        @endif

        <div class="card" style="margin-bottom: 18px;">
            <span class="eyebrow">Current plan</span>
            <div style="display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; align-items: baseline; margin-top: 10px;">
                <h2 style="margin: 0; font-size: 24px;">{{ $current?->name ?? 'Current plan' }}</h2>
                <div class="price" style="margin: 0;">
                    <b>${{ rtrim(rtrim(number_format((float) ($current?->price ?? $order->amount), 2, '.', ''), '0'), '.') }}</b>
                    <span>/ month</span>
                </div>
            </div>
            <p class="hint" style="margin-top: 8px;">
                {{ $days }} day{{ $days === 1 ? '' : 's' }} left until {{ $order->renews_at?->format('M j, Y') ?? 'your next renewal' }}.
                @if ((float) ($current?->price ?? 0) <= 0)
                    Upgrades start at once: you pay the first month at the new plan price.
                @else
                    Upgrades start at once: you pay only the price difference for the rest of this month. Downgrades switch at the next renewal, with no charge now.
                @endif
                The panel package changes with the plan. Your files stay in place.
            </p>
            @if ($current && ! empty($current->features))
                <ul class="plan-features" style="margin-top: 12px;">
                    @foreach ($current->features as $feature)
                        <li>{{ $feature }}</li>
                    @endforeach
                </ul>
            @endif
        </div>

        @if ($upgrades->isEmpty() && $downgrades->isEmpty())
            <div class="card empty">There are no other active plans to switch to right now.</div>
        @endif

        @if ($upgrades->isNotEmpty())
            <h2 style="font-size: 22px; margin: 26px 0 12px;">Upgrade — starts when you pay</h2>
            <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px;">
                @foreach ($upgrades as $option)
                    <div class="card">
                        <span class="eyebrow">Upgrade</span>
                        <h3 style="margin: 10px 0 4px; font-size: 22px;">{{ $option['plan']->name }}</h3>
                        <div class="price" style="margin-bottom: 10px;">
                            <b>${{ rtrim(rtrim(number_format((float) $option['plan']->price, 2, '.', ''), '0'), '.') }}</b>
                            <span>/ month</span>
                        </div>
                        @if (! empty($option['plan']->features))
                            <ul class="plan-features" style="margin-bottom: 10px;">
                                @foreach ($option['plan']->features as $feature)
                                    <li>{{ $feature }}</li>
                                @endforeach
                            </ul>
                        @endif
                        <p class="muted" style="font-size: 14px;">
                            Pay <b>${{ number_format($option['amount'], 2) }}</b> now
                            @if ((float) ($current?->price ?? 0) <= 0)
                                for your first month.
                            @else
                                for the rest of this month.
                            @endif
                            The new plan starts when the invoice is paid.
                        </p>

                        <form method="POST" action="{{ route('hosting.change.apply', $order) }}" style="margin-top: 14px;" onsubmit="return confirm('Upgrade {{ $order->item_name }} to {{ $option['plan']->name }}?');">
                            @csrf
                            <input type="hidden" name="plan_id" value="{{ $option['plan']->id }}">
                            <button type="submit" class="btn btn-light btn-sm btn-block">Upgrade to {{ $option['plan']->name }}</button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($downgrades->isNotEmpty())
            <h2 style="font-size: 22px; margin: 26px 0 12px;">Downgrade — switches at the next renewal</h2>
            <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px;">
                @foreach ($downgrades as $option)
                    @php $isPending = $pendingPlanId === $option['plan']->id; @endphp
                    <div class="card">
                        <span class="eyebrow">Downgrade</span>
                        <h3 style="margin: 10px 0 4px; font-size: 22px;">{{ $option['plan']->name }}</h3>
                        <div class="price" style="margin-bottom: 10px;">
                            <b>${{ rtrim(rtrim(number_format((float) $option['plan']->price, 2, '.', ''), '0'), '.') }}</b>
                            <span>/ month</span>
                        </div>
                        @if (! empty($option['plan']->features))
                            <ul class="plan-features" style="margin-bottom: 10px;">
                                @foreach ($option['plan']->features as $feature)
                                    <li>{{ $feature }}</li>
                                @endforeach
                            </ul>
                        @endif
                        <p class="muted" style="font-size: 14px;">No charge now. Switches to this plan at the next renewal on {{ $order->renews_at?->format('M j, Y') ?? 'the renewal date' }}.</p>

                        @if ($isPending)
                            <p class="hint" style="margin-top: 12px;"><b>Scheduled.</b> This plan starts at the next renewal. You can cancel the switch above.</p>
                        @else
                            <form method="POST" action="{{ route('hosting.change.apply', $order) }}" style="margin-top: 14px;" onsubmit="return confirm('Switch {{ $order->item_name }} to {{ $option['plan']->name }} at the next renewal?');">
                                @csrf
                                <input type="hidden" name="plan_id" value="{{ $option['plan']->id }}">
                                <button type="submit" class="btn btn-outline btn-sm btn-block">
                                    {{ $pendingPlanId ? 'Switch to '.$option['plan']->name.' instead' : 'Schedule switch to '.$option['plan']->name }}
                                </button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        <p class="hint" style="margin-top: 18px;">If the panel refuses the new package because the account uses more than it allows, the plan still changes and our team gets a note to fix the package.</p>
    </div>
</section>
@endsection
