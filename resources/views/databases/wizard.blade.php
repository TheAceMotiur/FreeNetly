@extends($admin ? 'layouts.whm' : 'layouts.app')

@section('title', 'Database Wizard')

@section('content')
    @include('databases._tabs', ['routePrefix' => $routePrefix])

    @php($credentials = session('credentials'))
    @php($phpmyadmin = is_file((string) config('panel.phpmyadmin_index')))
    @php($panelBase = $admin ? \App\Services\PanelPorts::adminBase(request()) : \App\Services\PanelPorts::userBase(request()))

    @if (is_array($credentials))
        <div class="flash ok">
            <strong>Step 1 is done. Your database is ready.</strong> Copy the password now: it is shown only once.
            <div style="margin-top:8px">
                Database: <code>{{ $credentials['name'] }}</code><br>
                User: <code>{{ $credentials['username'] }}</code><br>
                Host: <code>{{ $credentials['host'] }}</code><br>
                Password: <code>{{ $credentials['password'] }}</code>
            </div>
        </div>
    @endif

    <div class="panel">
        <h2>Create a database and its user</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            This guide has three steps. Make the database, copy the login details, then connect your website.
        </p>
        <ol class="muted" style="font-size:13px;line-height:1.7;margin:0 0 14px;padding-left:20px">
            <li><strong>Make the database.</strong> Type a name. Use lowercase letters, numbers and underscores.</li>
            <li><strong>Copy the login details.</strong> The panel makes the database and a user named <code>&lt;name&gt;_u</code> with a strong password. The password is shown only once.</li>
            <li><strong>Connect your website.</strong> Put the database name, user name and password in the config file of your site.</li>
        </ol>

        <form method="POST" action="{{ route($routePrefix.'.wizard.store') }}">
            @csrf
            <div class="field">
                <label>
                    Database name
                    <input type="text" name="name" value="{{ old('name') }}" placeholder="mysite_db" required>
                </label>
                <button type="submit" class="btn">Create database</button>
            </div>
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                The panel gives the user access to this database only. If the name is in use, pick another name.
            </p>
        </form>
    </div>

    <div class="panel">
        <h2>Step 2: Copy the login details</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            Use these values in the config file of your website. Replace the sample name with the name you chose.
            This is an example for WordPress and most PHP sites.
        </p>
        <pre style="font-size:12.5px;line-height:1.6;padding:12px;border-radius:8px;background:#f5f6fa;border:1px solid #e3e6f0;overflow-x:auto;margin:0 0 12px">DB_HOST={{ is_array($credentials) ? $credentials['host'] : $dbHost }}
DB_NAME={{ is_array($credentials) ? $credentials['name'] : 'mysite_db' }}
DB_USER={{ is_array($credentials) ? $credentials['username'] : 'mysite_db_u' }}
DB_PASSWORD={{ is_array($credentials) ? $credentials['password'] : 'the password shown after you create the database' }}</pre>
        <p class="muted" style="font-size:13px;margin:0">
            If you lose the password, press <strong>New password</strong> on the Databases page.
            The panel shows a new password one time. Put the new password in the config file too.
        </p>
    </div>

    <div class="panel">
        <h2>Step 3: Add tables or connect more tools</h2>
        <div class="row-actions" style="margin-bottom:10px">
            @if ($phpmyadmin)
                <a class="btn" href="{{ $panelBase }}/phpmyadmin-signon" target="_blank" rel="noopener">
                    Open phpMyAdmin &#8599;
                </a>
            @endif
            <a class="btn ghost" href="{{ route($routePrefix.'.remote') }}">Remote Database</a>
            <a class="btn ghost" href="{{ route($routePrefix.'.index') }}">Databases</a>
            <a class="btn ghost" href="{{ $admin ? route('admin.backups.index') : route('backups.index') }}">Backups</a>
        </div>
        <p class="muted" style="font-size:13px;margin:0">
            @if ($phpmyadmin)
                phpMyAdmin opens with your database user. You see only the databases of this account.
                Use it to add tables or to import data from a file.
            @else
                phpMyAdmin is not installed. Use your database user in a database program to add tables.
            @endif
            Use the Databases page to make a database backup, reset a password or allow a remote host.
        </p>
    </div>

    @if ($databases->isNotEmpty())
        <div class="panel">
            <h2>{{ $admin ? 'Databases on this server' : 'Your databases' }}</h2>
            <table>
                <thead>
                <tr>
                    <th>Database</th>
                    <th>User</th>
                    <th>Created</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($databases as $database)
                    <tr>
                        <td data-label="Database">{{ $database->name }}</td>
                        <td class="muted" data-label="User">{{ $database->username }}</td>
                        <td class="muted" data-label="Created">{{ $database->created_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p style="margin-top:14px">
                <a class="btn ghost small" href="{{ route($routePrefix.'.index') }}">Open the Databases page</a>
            </p>
        </div>
    @endif
@endsection
