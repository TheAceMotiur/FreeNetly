@extends('layouts.app')

@section('title', 'Contact us')

@section('meta_description', 'Contact the FreeNetly team about hosting, domains, billing or your account.')
@section('canonical', route('contact.show'))

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Contact</span>
        <h1>Send us a message.</h1>
        <p>Have a question? Tell us what you need. If you have an account, we save your message as a support ticket.</p>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 24px; align-items: start;">
            <form method="POST" action="{{ route('contact.send') }}" class="card">
                @csrf

                <div class="form-grid">
                    <div class="field">
                        <label for="name">Your name</label>
                        <input id="name" type="text" name="name" value="{{ old('name', auth()->user()->name ?? '') }}" class="input" required maxlength="100" autocomplete="name">
                        @error('name') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="email">Email</label>
                        <input id="email" type="email" name="email" value="{{ old('email', auth()->user()->email ?? '') }}" class="input" required maxlength="190" autocomplete="email">
                        @error('email') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div class="field full">
                        <label for="subject">Subject</label>
                        <input id="subject" type="text" name="subject" value="{{ old('subject') }}" class="input" required maxlength="150" placeholder="How can we help?">
                        @error('subject') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div class="field full">
                        <label for="message">Message</label>
                        <textarea id="message" name="message" class="input" rows="7" required maxlength="5000" placeholder="Write your question here">{{ old('message') }}</textarea>
                        @error('message') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="form-actions" style="margin-top: 20px;">
                    <button type="submit" class="btn btn-light">Send message</button>
                </div>
            </form>

            <div class="card">
                <span class="eyebrow">Before you write</span>
                <p class="muted" style="font-size: 14px; margin-top: 10px;">Many answers are already in our help center.</p>
                <div class="form-actions" style="margin-top: 14px;">
                    <a href="{{ route('kb.index') }}" class="btn btn-outline btn-sm">Open help center</a>
                </div>

                @auth
                    <p class="hint" style="margin-top: 16px;">You are logged in as {{ auth()->user()->email }}. You can also open a ticket from your dashboard to track the answer.</p>
                @else
                    <p class="hint" style="margin-top: 16px;">No account yet? <a href="{{ route('register') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">Create one</a> to track your tickets and invoices.</p>
                @endauth
            </div>
        </div>
    </div>
</section>
@endsection
