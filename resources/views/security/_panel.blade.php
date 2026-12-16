    @if (session('recovery_codes'))
        <div class="panel" style="border-color:#0f8a5f">
            <h2>Recovery codes</h2>
            <p class="muted" style="font-size:13px;margin:0 0 10px">
                Save these 10 codes in a safe place. Each code works one time when you cannot open your app.
                The panel shows them only once.
            </p>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:8px">
                @foreach (session('recovery_codes') as $code)
                    <code>{{ $code }}</code>
                @endforeach
            </div>
        </div>
    @endif

<div class="panel">
    <h2>Two factor login</h2>

    @if ($user->hasTwoFactor())
        <p class="muted" style="font-size:14px;margin:0 0 14px">
            Two factor login is on. You need a code from your app each time you sign in.
            Recovery codes left: <strong>{{ $recoveryRemaining ?? 0 }}</strong>.
        </p>
        <form method="POST" action="{{ route($prefix.'.disable') }}"
              onsubmit="return confirm('Turn off two factor login?');">
            @csrf
            <div class="field">
                <label style="max-width:320px">
                    Your password
                    <input type="password" name="password" required autocomplete="current-password">
                </label>
                <button type="submit" class="btn danger">Turn off</button>
            </div>
        </form>
        <form method="POST" action="{{ route($prefix.'.recovery-codes') }}"
              onsubmit="return confirm('Make new recovery codes? The old codes stop working.');">
            @csrf
            <div class="field">
                <label style="max-width:320px">
                    Your password
                    <input type="password" name="password" required autocomplete="current-password">
                </label>
                <button type="submit" class="btn ghost">Make new recovery codes</button>
            </div>
        </form>
    @elseif ($pendingSecret)
        <p class="muted" style="font-size:14px;margin:0 0 14px">
            Add this secret to your authenticator app (for example Aegis, Google Authenticator or 1Password).
            Then enter the 6 digit code below.
        </p>
        <div class="notice">
            Secret: <code>{{ $pendingSecret }}</code><br>
            <span style="font-size:12px;word-break:break-all">{{ $pendingUri }}</span>
        </div>
        <form method="POST" action="{{ route($prefix.'.confirm') }}">
            @csrf
            <div class="field">
                <label style="max-width:200px">
                    6 digit code
                    <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" required>
                </label>
                <button type="submit" class="btn">Turn on</button>
            </div>
        </form>
    @else
        <p class="muted" style="font-size:14px;margin:0 0 14px">
            Two factor login is off. A code from your phone makes a stolen password useless.
        </p>
        <form method="POST" action="{{ route($prefix.'.enable') }}">
            @csrf
            <button type="submit" class="btn">Set up two factor login</button>
        </form>
    @endif
</div>

<div class="panel">
    <h2>Account</h2>
    <table>
        <tbody>
        <tr>
            <td>Name</td>
            <td>{{ $user->name }}</td>
        </tr>
        <tr>
            <td>Email</td>
            <td>{{ $user->email }}</td>
        </tr>
        <tr>
            <td>Role</td>
            <td>{{ ucfirst($user->role) }}</td>
        </tr>
        </tbody>
    </table>
</div>
