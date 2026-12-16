@extends($admin ? 'layouts.whm' : 'layouts.app')

@section('title', 'Database Wizard')

@section('content')
    @include('databases._tabs', ['routePrefix' => $routePrefix])

    <div class="panel">
        <h2>Create a database and its user</h2>
        <ol class="muted" style="font-size:13px;line-height:1.7;margin:0 0 14px;padding-left:20px">
            <li>Type a name for the database. Use lowercase letters, numbers and underscores.</li>
            <li>The panel makes the database and a user named <code>&lt;name&gt;_u</code> with a strong password.</li>
            <li>Copy the password. It is shown only once. Then open phpMyAdmin to add tables.</li>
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

        @if (is_file((string) config('panel.phpmyadmin_index')))
            <p style="font-size:13px;margin:0 0 10px">
                <a href="{{ ($admin ? \App\Services\PanelPorts::adminBase(request()) : \App\Services\PanelPorts::userBase(request())).'/phpmyadmin-signon' }}"
                   target="_blank" rel="noopener">Open phpMyAdmin in a new tab &#8599;</a>
            </p>
        @endif
    </div>
@endsection
