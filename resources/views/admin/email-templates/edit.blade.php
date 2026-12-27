@extends('layouts.admin')

@section('title', 'Email template: '.$name)

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Email templates</span>
        <h1>{{ $name }}.</h1>
        <p>Change the subject or the body. Leave both empty to use the built-in text again.</p>
    </div>
    <a href="{{ route('admin.email-templates.index') }}" class="btn btn-outline btn-sm">Back to templates</a>
</div>

<div class="grid grid-2" style="align-items: start;">
    <form method="POST" action="{{ route('admin.email-templates.update', $key) }}" class="card">
        @csrf
        @php
            $isActive = old('is_active', $template ? $template->is_active : true);
        @endphp
        <div class="field">
            <label for="subject">Subject line</label>
            <input id="subject" type="text" name="subject" class="input" value="{{ old('subject', $template->subject ?? '') }}" maxlength="255" placeholder="Leave empty for the built-in subject">
            @error('subject') <p class="error-text">{{ $message }}</p> @enderror
        </div>
        <div class="field" style="margin-top: 14px;">
            <label for="body">Body (HTML)</label>
            <textarea id="body" name="body" class="input mono" rows="16" maxlength="20000" placeholder="Leave empty for the built-in body">{{ old('body', $template->body ?? '') }}</textarea>
            @error('body') <p class="error-text">{{ $message }}</p> @enderror
            <p class="hint" style="margin-top: 6px;">The body is the full email content. Wrap it in simple HTML like &lt;p&gt; and &lt;a href="..."&gt;. Placeholders are replaced when the email is sent.</p>
        </div>
        <div class="field" style="margin-top: 14px;">
            <input type="hidden" name="is_active" value="0">
            <label class="check">
                <input type="checkbox" name="is_active" value="1" @checked($isActive)>
                Use this template for new emails
            </label>
            <p class="hint">Turn it off to keep your text but send the built-in email for now.</p>
        </div>
        <div class="form-actions" style="margin-top: 16px;">
            <button type="submit" class="btn btn-light btn-sm">Save template</button>
        </div>
    </form>

    <div>
        <div class="card" style="margin-bottom: 18px;">
            <span class="eyebrow">Placeholders</span>
            <p class="hint" style="margin-top: 8px;">Copy a placeholder into the subject or body. The real value is filled in for each email.</p>
            <div class="table-wrap" style="margin-top: 12px;">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Placeholder</th>
                            <th>What it shows</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($placeholders as $token => $about)
                            <tr>
                                <td class="mono">{{ $token }}</td>
                                <td class="muted">{{ $about }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if ($template)
            <form method="POST" action="{{ route('admin.email-templates.destroy', $key) }}" class="card" onsubmit="return confirm('Reset this email to the built-in text? Your custom text is removed.');">
                @csrf
                @method('DELETE')
                <span class="eyebrow">Reset</span>
                <p class="hint" style="margin-top: 8px;">Remove your custom text and use the built-in subject and body again.</p>
                <div class="form-actions" style="margin-top: 12px;">
                    <button type="submit" class="btn btn-outline btn-sm">Reset to built-in text</button>
                </div>
            </form>
        @endif
    </div>
</div>
@endsection
