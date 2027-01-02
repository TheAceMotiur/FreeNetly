@extends('layouts.app')

@section('title', 'Report a subdomain')

@section('content')
<section class="section-tight">
    <div class="wrap" style="max-width: 720px;">
        <span class="eyebrow">Abuse</span>
        <h1 style="margin-top: 10px; font-size: 34px;">Report a free subdomain</h1>
        <p class="muted" style="margin-top: 10px;">Sites under {{ implode(', ', $bases) ?: 'our free subdomain domains' }} are run by our customers. Tell us about a site that breaks the rules. We check every report and can suspend or remove the site.</p>

        <div class="card" style="margin-top: 20px;">
            <form method="POST" action="{{ route('subdomains.report.store') }}">
                @csrf
                <div class="form-grid">
                    <div class="field full">
                        <label for="domain">Subdomain to report</label>
                        <input id="domain" type="text" name="domain" value="{{ old('domain', request('domain')) }}" class="input" placeholder="mysite.{{ $bases[0] ?? 'netly.im' }}" maxlength="253" required autocomplete="off">
                        @error('domain') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div class="field full">
                        <label for="reason">Reason</label>
                        <select id="reason" name="reason" class="select" required>
                            <option value="">Pick a reason</option>
                            @foreach ($reasons as $key => $label)
                                <option value="{{ $key }}" @selected(old('reason') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('reason') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div class="field full">
                        <label for="details">What is wrong? (optional)</label>
                        <textarea id="details" name="details" class="input" rows="4" maxlength="2000" placeholder="Add links or details that help us check the site.">{{ old('details') }}</textarea>
                        @error('details') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div class="field full">
                        <label for="reporter_email">Your email (optional)</label>
                        <input id="reporter_email" type="email" name="reporter_email" value="{{ old('reporter_email') }}" class="input" maxlength="190" placeholder="you@example.com">
                        <p class="hint">We only use it if we need more details about this report.</p>
                        @error('reporter_email') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-light">Send report</button>
                </div>
            </form>
        </div>

        <p class="hint" style="margin-top: 14px;">Read the <a href="{{ route('subdomains.rules') }}" style="text-decoration: underline;">free subdomain rules</a>.</p>
    </div>
</section>
@endsection
