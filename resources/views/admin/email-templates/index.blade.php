@extends('layouts.admin')

@section('title', 'Email templates')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">System</span>
        <h1>Email templates.</h1>
        <p>Change the subject and text of system emails. No code change is needed. Leave a template empty to use the built-in text.</p>
    </div>
    <a href="{{ route('admin.emails.index') }}" class="btn btn-outline btn-sm">Email log</a>
</div>

<div class="card" style="margin-bottom: 18px;">
    <p class="hint">
        A custom template replaces the built-in email text for that type. Use placeholders like <span class="mono">{customer_name}</span> or <span class="mono">{invoice_number}</span>. Open a template to see all placeholders for it. HTML is allowed in the body. The body you write is used as the full email content, so add a greeting and a sign-off.
    </p>
</div>

<div class="table-wrap">
    <table class="table">
        <thead>
            <tr>
                <th>Email</th>
                <th>Custom template</th>
                <th>Status</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($list as $key => $name)
                @php
                    $template = $templates->get($key);
                    $hasCustom = $template && (trim((string) $template->subject) !== '' || trim((string) $template->body) !== '');
                @endphp
                <tr>
                    <td>
                        <div class="cell-title">{{ $name }}</div>
                        <div class="cell-sub mono">{{ $key }}</div>
                    </td>
                    <td>
                        @if ($hasCustom)
                            <span class="badge badge-active">Custom</span>
                        @else
                            <span class="badge">Built-in text</span>
                        @endif
                    </td>
                    <td>
                        @if ($hasCustom)
                            <span class="badge badge-{{ $template->is_active ? 'active' : 'cancelled' }}">{{ $template->is_active ? 'On' : 'Off' }}</span>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td>
                        <a href="{{ route('admin.email-templates.edit', $key) }}" class="btn btn-outline btn-sm">Edit</a>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
