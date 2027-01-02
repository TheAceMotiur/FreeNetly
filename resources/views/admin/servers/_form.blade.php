@php
    $isEdit = $server->exists;
    $uid = $uid ?? 'new';
    $serverGroups = $groups ?? collect();
@endphp

<form method="POST" action="{{ $action }}" style="margin-top: 12px;">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div class="form-grid">
        <div class="field">
            <label for="name_{{ $uid }}">Server name</label>
            <input class="input" id="name_{{ $uid }}" name="name" type="text" value="{{ old('name', $server->name) }}" maxlength="100" placeholder="e.g. EU-1" required>
            @error('name') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="server_group_id_{{ $uid }}">Server group</label>
            <select class="select" id="server_group_id_{{ $uid }}" name="server_group_id">
                <option value="">— No group —</option>
                @foreach ($serverGroups as $group)
                    <option value="{{ $group->id }}" @selected((string) old('server_group_id', $server->server_group_id) === (string) $group->id)>{{ $group->name }}@if (! $group->is_active) (off)@endif</option>
                @endforeach
            </select>
            @error('server_group_id') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="base_url_{{ $uid }}">Panel URL</label>
            <input class="input" id="base_url_{{ $uid }}" name="base_url" type="url" value="{{ old('base_url', $server->base_url) }}" maxlength="255" placeholder="https://server-ip:2087">
            <p class="hint">WHM on port 2087, or the FreeNetly panel URL.</p>
            @error('base_url') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="max_accounts_{{ $uid }}">Account quota</label>
            <input class="input" id="max_accounts_{{ $uid }}" name="max_accounts" type="number" min="0" max="1000000" value="{{ old('max_accounts', $server->max_accounts) }}" placeholder="0 = no limit">
            <p class="hint">Maximum active accounts on this server. Leave empty or 0 for no limit. New accounts stop when the quota is full.</p>
            @error('max_accounts') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="token_{{ $uid }}">API token</label>
            <input class="input" id="token_{{ $uid }}" name="token" type="password" value="" autocomplete="new-password" placeholder="{{ $server->token ? 'Saved — leave empty to keep it' : 'fn_... (FreeNetly panel token)' }}">
            <p class="hint">With a token and no username, the FreeNetly panel API is used.</p>
            @error('token') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="username_{{ $uid }}">WHM username</label>
            <input class="input" id="username_{{ $uid }}" name="username" type="text" value="{{ old('username', $server->username) }}" maxlength="120" placeholder="root or a reseller" autocomplete="off">
            <p class="hint">Only for WHM. Leave empty to use the FreeNetly panel API token.</p>
            @error('username') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="password_{{ $uid }}">WHM password</label>
            <input class="input" id="password_{{ $uid }}" name="password" type="password" value="" autocomplete="new-password" placeholder="{{ $server->password ? 'Saved — leave empty to keep it' : 'WHM password' }}">
            @error('password') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="priority_{{ $uid }}">Priority</label>
            <input class="input" id="priority_{{ $uid }}" name="priority" type="number" min="0" max="9999" value="{{ old('priority', $server->priority ?? 0) }}">
            <p class="hint">Lower numbers are tried first when two servers have the same load.</p>
            @error('priority') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="field full">
            <label class="check">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $isEdit ? $server->is_active : true))>
                Use this server for new accounts
            </label>
            <label class="check" style="margin-top: 6px;">
                <input type="checkbox" name="insecure" value="1" @checked(old('insecure', $server->insecure ?? false))>
                Allow self-signed certificate (skip SSL check)
            </label>
        </div>

        <div class="field full">
            <label for="notes_{{ $uid }}">Notes</label>
            <textarea class="textarea" id="notes_{{ $uid }}" name="notes" maxlength="1000" placeholder="Optional: datacenter, location, owner">{{ old('notes', $server->notes) }}</textarea>
            @error('notes') <p class="error-text">{{ $message }}</p> @enderror
        </div>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-light btn-sm">{{ $submitLabel }}</button>
    </div>
</form>
