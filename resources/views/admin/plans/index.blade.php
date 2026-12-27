@extends('layouts.admin')

@section('title', 'Hosting plans')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Hosting plans.</h1>
        <p>Plans shown on the website. Inactive plans stay hidden from customers.</p>
    </div>
    <a href="{{ route('admin.plans.create') }}" class="btn btn-light btn-sm">+ New plan</a>
</div>

@if ($plans->isEmpty())
    <div class="card empty">No plans yet. Create your first hosting plan.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Plan</th>
                    <th>Price</th>
                    <th>Panel package</th>
                    <th>Polar product ID</th>
                    <th>Features</th>
                    <th>Orders</th>
                    <th>Visibility</th>
                    <th>Sort</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($plans as $plan)
                    <tr>
                        <td>
                            <div class="cell-title">{{ $plan->name }}</div>
                            <div class="cell-sub">{{ $plan->tagline }}</div>
                        </td>
                        <td class="num">${{ number_format((float) $plan->price, 2) }}/mo</td>
                        <td class="mono muted" style="font-size: 13px;">{{ $plan->whm_package ?: '—' }}</td>
                        <td class="mono muted" style="font-size: 13px; max-width: 220px; word-break: break-all;">
                            {{ $plan->polar_product_id ?: '—' }}
                            @if ($plan->polar_product_id && isset($polarSync[$plan->id]))
                                <div style="margin-top: 6px;">
                                    @if ($polarSync[$plan->id]['in_sync'])
                                        <span class="badge badge-active">In sync</span>
                                    @else
                                        <span class="badge badge-cancelled">Out of sync</span>
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td class="num muted">{{ count($plan->features ?? []) }}</td>
                        <td class="num muted">{{ $plan->orders_count }}</td>
                        <td>
                            @if ($plan->is_active)
                                <span class="badge badge-active">Active</span>
                            @else
                                <span class="badge badge-cancelled">Hidden</span>
                            @endif
                        </td>
                        <td class="num muted">{{ $plan->sort_order }}</td>
                        <td>
                            <div class="actions">
                                <a href="{{ route('admin.plans.edit', $plan) }}" class="btn btn-outline btn-sm">Edit</a>
                                <form method="POST" action="{{ route('admin.plans.destroy', $plan) }}" onsubmit="return confirm('Delete the {{ $plan->name }} plan? Existing orders keep their history.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
@endsection
