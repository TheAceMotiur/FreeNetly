@extends('layouts.app')

@section('title', 'New support ticket')

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Support</span>
        <h1>Open a new ticket.</h1>
        <p>Tell us what you need help with. Add as much detail as you can. Many answers are already in the <a href="{{ route('kb.index') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">help center</a>.</p>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        <form method="POST" action="{{ route('tickets.store') }}" class="card" style="max-width: 760px;" enctype="multipart/form-data">
            @csrf

            <div class="form-grid">
                <div class="field full">
                    <label for="subject">Subject</label>
                    <input id="subject" type="text" name="subject" value="{{ old('subject') }}" class="input" required maxlength="150" placeholder="Short summary of your question">
                </div>
                <div class="field">
                    <label for="priority">Priority</label>
                    <select id="priority" name="priority" class="select">
                        @foreach (['low', 'normal', 'high'] as $priority)
                            <option value="{{ $priority }}" @selected(old('priority', 'normal') === $priority)>{{ ucfirst($priority) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field full">
                    <label for="body">Message</label>
                    <textarea id="body" name="body" class="input" rows="7" required maxlength="5000" placeholder="Describe your question or problem">{{ old('body') }}</textarea>
                </div>
                <div class="field full">
                    <label for="attachment">Attachment (optional)</label>
                    <input id="attachment" type="file" name="attachment" class="input" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.txt,.zip,.doc,.docx">
                    <p class="hint" style="margin-top: 6px;">Max 5 MB. Add a picture, PDF, text file, ZIP or Word document.</p>
                </div>
            </div>

            <div class="form-actions" style="margin-top: 20px;">
                <button type="submit" class="btn btn-light">Send ticket</button>
                <a href="{{ route('tickets.index') }}" class="btn btn-outline">Back to tickets</a>
            </div>
        </form>
    </div>
</section>
@endsection
