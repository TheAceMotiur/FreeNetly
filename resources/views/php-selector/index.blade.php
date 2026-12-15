@extends($adminPanel ? 'layouts.whm' : 'layouts.app')

@section('title', 'PHP selector')

@section('content')
    <div class="panel">
        <h2>PHP selector</h2>
        <p class="muted" style="font-size:14px;margin:0 0 10px">
            Pick the PHP version and the limits of each website. Each site has its own
            PHP-FPM pool, so a change on one site does not touch the other sites.
        </p>
        <p class="muted" style="font-size:13px;margin:0">
            A site uses the server default extensions unless you choose its own set.
            Installed PHP versions: <strong>{{ implode(', ', $phpVersions) }}</strong>.
        </p>
    </div>

    @forelse ($websites as $website)
        @php
            $isOld = (int) old('website_id') === $website->id;
            $currentMode = $website->php_extensions === null ? 'default' : 'custom';
            $mode = $isOld ? old('php_extensions_mode', $currentMode) : $currentMode;
            $defaultNames = array_values(array_map(
                fn ($option) => $option['name'],
                array_filter($website->php_extension_options, fn ($option) => $option['default']),
            ));
            $selectedExtensions = $isOld
                ? (array) old('php_extensions', [])
                : ($website->php_extensions ?? $defaultNames);
        @endphp

        <div class="panel" id="site-{{ $website->id }}">
            <h2>
                {{ $website->domain }}
                <span class="badge ok">PHP {{ $website->php_version }}</span>
                @if ($website->php_extensions === null)
                    <span class="badge off">server default extensions</span>
                @else
                    <span class="badge ok">custom extensions</span>
                @endif
                @if (auth()->user()->isAdmin() && $website->user)
                    <span class="muted" style="font-size:12px;font-weight:400">{{ $website->user->email }}</span>
                @endif
            </h2>

            <p class="muted" style="font-size:13px;margin:0 0 12px">
                @if ($website->php_extensions === null)
                    Current extensions: all extensions installed for PHP {{ $website->php_version }}.
                @elseif ($website->php_extensions === [])
                    Current extensions: custom, none selected.
                @else
                    Current extensions:
                    {{ implode(', ', array_map(fn ($name) => \App\Services\PhpExtensions::label($name), $website->php_extensions)) }}.
                @endif
            </p>

            <form method="POST" action="{{ $adminPanel ? route('admin.php-selector.update', $website) : route('websites.php-selector.update', $website) }}">
                @csrf
                <input type="hidden" name="website_id" value="{{ $website->id }}">

                <div class="field">
                    <label style="max-width:160px">
                        PHP version
                        <select name="php_version" required>
                            @foreach ($phpVersions as $version)
                                <option value="{{ $version }}" @selected(($isOld ? old('php_version', $website->php_version) : $website->php_version) === $version)>
                                    PHP {{ $version }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        Memory limit (MB)
                        <input type="number" name="php_memory_mb" min="64" max="2048"
                               value="{{ $isOld ? old('php_memory_mb', $website->php_memory_mb) : $website->php_memory_mb }}" required>
                    </label>
                    <label>
                        Time limit (seconds)
                        <input type="number" name="php_max_execution" min="30" max="900"
                               value="{{ $isOld ? old('php_max_execution', $website->php_max_execution) : $website->php_max_execution }}" required>
                    </label>
                    <label>
                        Upload limit (MB)
                        <input type="number" name="php_upload_mb" min="1" max="512"
                               value="{{ $isOld ? old('php_upload_mb', $website->php_upload_mb) : $website->php_upload_mb }}" required>
                    </label>
                    <label>
                        PHP processes
                        <input type="number" name="php_max_children" min="1" max="32"
                               value="{{ $isOld ? old('php_max_children', $website->php_max_children) : $website->php_max_children }}" required>
                    </label>
                </div>

                <fieldset style="border:1px solid #d9dee7;border-radius:10px;padding:12px 14px;margin:0 0 14px">
                    <legend style="font-weight:600;padding:0 6px">PHP extensions</legend>

                    <label style="display:flex;gap:8px;align-items:flex-start;margin-bottom:8px">
                        <input type="radio" name="php_extensions_mode" value="default" style="width:auto;margin-top:3px"
                               @checked($mode === 'default')>
                        <span>
                            <strong>Server default</strong><br>
                            <span class="muted" style="font-size:12px">
                                Use every extension installed for the chosen PHP version.
                            </span>
                        </span>
                    </label>

                    <label style="display:flex;gap:8px;align-items:flex-start;margin-bottom:10px">
                        <input type="radio" name="php_extensions_mode" value="custom" style="width:auto;margin-top:3px"
                               @checked($mode === 'custom')>
                        <span>
                            <strong>Choose extensions</strong><br>
                            <span class="muted" style="font-size:12px">
                                Start a private PHP service for this site with only the selected modules.
                                Database drivers load their support modules (PDO, MySQLnd, SQLite or PostgreSQL) automatically.
                            </span>
                        </span>
                    </label>

                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:6px 14px">
                        @forelse ($website->php_extension_options as $option)
                            <label style="display:flex;gap:7px;align-items:center;font-weight:400;font-size:13px">
                                <input type="checkbox" name="php_extensions[]" value="{{ $option['name'] }}" style="width:auto"
                                       @checked(in_array($option['name'], $selectedExtensions, true))>
                                <span>
                                    {{ $option['label'] }}
                                    <span class="muted" style="font-size:11px">{{ $option['name'] }}</span>
                                </span>
                            </label>
                        @empty
                            <p class="muted" style="font-size:13px;margin:0">
                                No PHP extensions are installed for this version.
                            </p>
                        @endforelse
                    </div>

                    <p class="muted" style="font-size:12px;margin:10px 0 0">
                        The checkboxes are used only with "Choose extensions". Most sites need
                        <code>mysqli</code>, <code>curl</code>, <code>mbstring</code> and <code>xml</code>.
                        Changing the PHP version keeps the settings. Check the extension list again
                        after a version change. FFI, pcntl and Xdebug are not offered, because they
                        can bypass the site limits.
                    </p>
                </fieldset>

                <button type="submit" class="btn">Save PHP settings</button>

                @unless ($adminPanel)
                    <a class="btn ghost small" style="margin-left:6px" href="{{ route('websites.php-settings', $website) }}">
                        Simple settings page
                    </a>
                @endunless
            </form>
        </div>
    @empty
        <div class="panel">
            <p class="muted" style="margin:0">No websites yet. Add a website first.</p>
        </div>
    @endforelse
@endsection
