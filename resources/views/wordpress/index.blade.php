@extends('layouts.app')

@section('title', 'WordPress')

@section('content')
    @include('partials.task-list', ['tasks' => $tasks, 'heading' => 'WordPress installs'])

    <div class="panel">
        <h2>Install WordPress</h2>

        @if ($websites->isEmpty())
            <p class="muted" style="font-size:13px;margin:0">
                Create a website first. The site folder must be empty, except for the default page.
            </p>
        @else
            <form method="POST" action="{{ route('wordpress.store') }}">
                @csrf
                <div class="field">
                    <label style="max-width:240px">
                        Website
                        <select name="website_id" required>
                            @foreach ($websites as $site)
                                <option value="{{ $site->id }}">{{ $site->domain }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        Site title
                        <input type="text" name="title" value="{{ old('title') }}" required maxlength="200">
                    </label>
                    <label>
                        Admin email
                        <input type="email" name="email" value="{{ old('email', auth()->user()->email) }}" required>
                    </label>
                    <label style="max-width:240px">
                        Language
                        <select name="locale">
                            @foreach ($locales as $code => $label)
                                <option value="{{ $code }}" @selected(old('locale', 'en_US') === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        Admin user
                        <input type="text" name="admin_user" value="{{ old('admin_user', 'admin') }}" maxlength="30"
                               pattern="[a-z0-9._\-]{3,30}" autocomplete="off">
                    </label>
                    <label>
                        Admin password
                        <input type="password" name="admin_password" minlength="12" maxlength="64" autocomplete="new-password"
                               placeholder="leave empty to make a strong one">
                    </label>
                    <label style="max-width:240px">
                        Table prefix
                        <input type="text" name="table_prefix" value="{{ old('table_prefix', 'wp_') }}" maxlength="12"
                               pattern="[A-Za-z0-9_]{1,12}" autocomplete="off">
                    </label>
                    <label style="max-width:none;display:flex;align-items:center;gap:6px;font-size:13px;margin-bottom:8px">
                        <input type="checkbox" name="noindex" value="1" style="width:auto;margin:0" @checked(old('noindex'))>
                        Ask search engines not to list this site yet
                    </label>
                    <button type="submit" class="btn">Install WordPress</button>
                </div>
                <p class="muted" style="font-size:13px;margin:0 0 12px">
                    The panel creates a database, downloads WordPress and finishes the install.
                    The admin user needs 3 to 30 lowercase letters, numbers, dots, dashes or underscores.
                    Leave the admin password empty and the panel makes a strong one.
                    A password you type needs 12 characters or more, with letters and numbers.
                    The task runs in the background and needs an empty site folder.
                </p>
            </form>
        @endif
    </div>
@endsection
