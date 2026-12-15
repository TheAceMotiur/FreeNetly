@extends($layout)

@section('title', $mode === 'global' ? 'Global Email Filters' : 'Email Filters')

@section('content')
    @include('mail._nav', ['prefix' => $prefix, 'active' => $mode === 'global' ? 'global-filters' : 'email-filters'])

    <div class="panel">
        <h2>{{ $mode === 'global' ? 'Global Email Filters' : 'Email Filters' }}</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            @if ($mode === 'global')
                A global filter runs for every mailbox of your account. The mail program stores
                or sends the message as the rule says, before the message reaches the inbox.
            @else
                A filter of one mailbox runs only for that mailbox. Pick the mailbox, add the
                rule, and the rule works at once.
            @endif
        </p>

        @if ($mode === 'mailbox')
            @if ($mailboxes->isEmpty())
                <p class="muted" style="font-size:14px;margin:0 0 12px">Add a mailbox first.</p>
            @else
                <form method="GET" action="{{ route($prefix.'.email-filters') }}" class="field" style="margin-bottom:14px">
                    <label style="max-width:340px">
                        Mailbox
                        <select name="mailbox" onchange="this.form.submit()">
                            @foreach ($mailboxes as $box)
                                <option value="{{ $box->id }}" @selected($selected?->id === $box->id)>{{ $box->email }}</option>
                            @endforeach
                        </select>
                    </label>
                    <noscript><button type="submit" class="btn small">Show</button></noscript>
                </form>
            @endif
        @endif

        @if ($mode === 'global' || $selected !== null)
            <form method="POST" action="{{ route($prefix.'.filters.store') }}">
                @csrf
                @if ($mode === 'mailbox' && $selected !== null)
                    <input type="hidden" name="mailbox_id" value="{{ $selected->id }}">
                @endif
                <div class="field">
                    <label>
                        Look at
                        <select name="field" required>
                            @foreach (['from', 'to', 'subject', 'any'] as $field)
                                <option value="{{ $field }}" @selected(old('field') === $field)>{{ \App\Models\MailFilter::$labels[$field] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        Match
                        <select name="operator" required>
                            @foreach (['contains', 'is', 'starts'] as $operator)
                                <option value="{{ $operator }}" @selected(old('operator', 'contains') === $operator)>{{ \App\Models\MailFilter::$labels[$operator] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        Text
                        <input type="text" name="value" value="{{ old('value') }}" placeholder="newsletter" required>
                    </label>
                    <label>
                        Action
                        <select name="action" required>
                            @foreach (['move', 'discard', 'redirect'] as $action)
                                <option value="{{ $action }}" @selected(old('action', 'move') === $action)>{{ \App\Models\MailFilter::$labels[$action] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        Folder or address
                        <input type="text" name="target" value="{{ old('target') }}" placeholder="News or you@example.com">
                    </label>
                    <button type="submit" class="btn">Save filter</button>
                </div>
                <p class="muted" style="font-size:12px;margin:0 0 12px">
                    Use a folder name for "Move to folder" and a full e-mail address for "Forward to".
                    Leave the last field empty for "Delete the message".
                </p>
            </form>
        @endif

        <table class="alias-table">
            <thead>
            <tr>
                <th>Look at</th>
                <th>Match</th>
                <th>Text</th>
                <th>Action</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($rules as $rule)
                <tr>
                    <td data-label="Look at">{{ \App\Models\MailFilter::$labels[$rule->field] ?? $rule->field }}</td>
                    <td data-label="Match">{{ \App\Models\MailFilter::$labels[$rule->operator] ?? $rule->operator }}</td>
                    <td data-label="Text">{{ $rule->value }}</td>
                    <td data-label="Action">
                        {{ \App\Models\MailFilter::$labels[$rule->action] ?? $rule->action }}
                        @if ($rule->target)
                            <span class="muted">→ {{ $rule->target }}</span>
                        @endif
                    </td>
                    <td style="text-align:right">
                        <form method="POST" action="{{ route($prefix.'.filters.destroy', $rule) }}" class="inline"
                              onsubmit="return confirm('Remove this filter?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn danger small">Remove</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="muted alias-empty">No filters yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
