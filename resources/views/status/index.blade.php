@extends('layouts.app')

@section('title', 'System status')

@section('meta_description', 'Live status of FreeNetly services, active incidents and past updates.')
@section('canonical', route('status.index'))

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Status</span>
        <h1>System status.</h1>
        <p>{{ $headline }}</p>
        <p>
            <span class="badge badge-{{ $overall === 'operational' ? 'active' : ($overall === 'outage' ? 'cancelled' : 'pending') }}">
                {{ ['operational' => 'All systems operational', 'degraded' => 'Some services affected', 'outage' => 'Major outage'][$overall] }}
            </span>
        </p>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); align-items: start;">
            <div>
                @if ($active->isNotEmpty())
                    <div class="card" style="margin-bottom: 18px;">
                        <span class="eyebrow">Active incidents</span>

                        @foreach ($active as $incident)
                            <div style="margin-top: 18px; padding-top: 18px; border-top: 1px solid var(--border-soft);">
                                <div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: baseline; justify-content: space-between;">
                                    <h2 style="font-size: 20px;">{{ $incident->title }}</h2>
                                    <span class="badge badge-pending">{{ $incident->statusLabel() }}</span>
                                </div>
                                <p class="hint" style="margin-top: 6px;">
                                    Severity: {{ $incident->severityLabel() }} · Started {{ $incident->started_at?->format('M j, Y H:i') ?? 'just now' }}
                                </p>
                                @php
                                    $names = $incident->componentNames();
                                @endphp
                                @if ($names !== [])
                                    <p class="hint" style="margin-top: 4px;">Services: {{ implode(', ', $names) }}</p>
                                @endif

                                <div style="margin-top: 12px;">
                                    @foreach ($incident->updates as $update)
                                        <div style="padding: 10px 0; border-top: 1px dashed var(--border-soft);">
                                            <div class="cell-title" style="font-size: 14px;">{{ $update->statusLabel() }} <span class="muted" style="font-weight: 400;">· {{ $update->created_at->format('M j, H:i') }}</span></div>
                                            <p style="margin-top: 6px; white-space: pre-line;">{{ $update->body }}</p>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="card">
                    <span class="eyebrow">Services</span>
                    @forelse ($components as $component)
                        <div style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; padding: 14px 0; border-bottom: 1px solid var(--border-soft);">
                            <div>
                                <div class="cell-title">{{ $component->name }}</div>
                                @if ($component->description)
                                    <div class="cell-sub">{{ $component->description }}</div>
                                @endif
                            </div>
                            <span class="badge {{ $component->badgeClass() }}">{{ $component->statusLabel() }}</span>
                        </div>
                    @empty
                        <p class="hint" style="margin-top: 12px;">No services are listed yet. Check back soon for updates.</p>
                    @endforelse
                </div>
            </div>

            <div>
                <div class="card" style="margin-bottom: 18px;">
                    <span class="eyebrow">Get updates by email</span>
                    <h2 style="margin-top: 12px; font-size: 22px;">Incident notices</h2>
                    <p class="hint" style="margin-top: 8px;">We send you an email when we post an incident and when we post an update. Each email has a link to stop the notices.</p>
                    <form method="POST" action="{{ route('status.subscribe') }}" style="margin-top: 14px;">
                        @csrf
                        <div class="field">
                            <label for="status_email">Email address</label>
                            <input id="status_email" type="email" name="email" class="input" value="{{ old('email') }}" required maxlength="190" autocomplete="email">
                        </div>
                        <div class="form-actions" style="margin-top: 10px;">
                            <button type="submit" class="btn btn-light btn-sm">Subscribe to status emails</button>
                        </div>
                    </form>
                </div>

                <div class="card">
                    <span class="eyebrow">Past incidents</span>
                    @forelse ($past as $incident)
                        <div style="padding: 12px 0; border-bottom: 1px solid var(--border-soft);">
                            <div class="cell-title">{{ $incident->title }}</div>
                            <div class="cell-sub">
                                Resolved {{ $incident->resolved_at?->format('M j, Y H:i') ?? $incident->updated_at->format('M j, Y') }} · Severity: {{ $incident->severityLabel() }}
                            </div>
                            @php
                                $lastUpdate = $incident->updates->last();
                            @endphp
                            @if ($lastUpdate)
                                <p class="hint" style="margin-top: 6px; white-space: pre-line;">{{ $lastUpdate->body }}</p>
                            @endif
                        </div>
                    @empty
                        <p class="hint" style="margin-top: 10px;">No past incidents.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
