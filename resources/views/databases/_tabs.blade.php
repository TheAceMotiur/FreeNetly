<div class="tabs">
    <a href="{{ route($routePrefix.'.index') }}" class="{{ request()->routeIs($routePrefix.'.index') ? 'active' : '' }}">Databases</a>
    <a href="{{ route($routePrefix.'.wizard') }}" class="{{ request()->routeIs($routePrefix.'.wizard*') ? 'active' : '' }}">Database Wizard</a>
    <a href="{{ route($routePrefix.'.remote') }}" class="{{ request()->routeIs($routePrefix.'.remote*') ? 'active' : '' }}">Remote Database</a>
</div>
