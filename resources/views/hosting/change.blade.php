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
        <p class="hint" style="max-width: 760px; margin-bottom: 18px;">
            Upgrades start at once: pay the price difference for the rest of this month ({{ $days }} day{{ $days === 1 ? '' : 's' }} left until {{ $order->renews_at?->format('M j, Y') ?? 'the next renewal' }}). Downgrades switch at the next renewal, with no charge now. The plan and the panel package change together. Your files stay in place. If the panel refuses the new package because the account uses more than it allows, the plan still changes and our team gets a note to fix the package.
        </p>

        @if ($options->isEmpty())
            <div class="card empty">There are no other active plans to switch to right now.</div>
        @else
            <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px;">
                @foreach ($options as $option)
                    <div class="card">
                        <span class="eyebrow">{{ $option['diff'] > 0 ? 'Upgrade' : 'Downgrade' }}</span>
                        <h3 style="margin: 10px 0 4px; font-size: 22px;">{{ $option['plan']->name }}</h3>
                        <div class="price" style="margin-bottom: 10px;">
                            <b>${{ rtrim(rtrim(number_format((float) $option['plan']->price, 2, '.', ''), '0'), '.') }}</b>
                            <span>/ month</span>
                        </div>
                        @if ($option['diff'] > 0)
                            <p class="muted" style="font-size: 14px;">Pay <b>${{ number_format($option['amount'], 2) }}</b> now for the rest of this month. The new plan starts when the invoice is paid.</p>
                        @else
                            <p class="muted" style="font-size: 14px;">No charge now. Switches to this plan at the next renewal on {{ $order->renews_at?->format('M j, Y') ?? 'the renewal date' }}.</p>
                        @endif

                        <form method="POST" action="{{ route('hosting.change.apply', $order) }}" style="margin-top: 14px;" onsubmit="return confirm('Switch {{ $order->item_name }} to {{ $option['plan']->name }}?');">
                            @csrf
                            <input type="hidden" name="plan_id" value="{{ $option['plan']->id }}">
                            <button type="submit" class="btn {{ $option['diff'] > 0 ? 'btn-light' : 'btn-outline' }} btn-sm btn-block">
                                {{ $option['diff'] > 0 ? 'Upgrade to '.$option['plan']->name : 'Schedule switch to '.$option['plan']->name }}
                            </button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</section>
@endsection
