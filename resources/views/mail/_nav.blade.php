@php
    $mailPages = [
        ['key' => 'index', 'label' => 'Email Accounts', 'route' => $prefix.'.index', 'icon' => 'mail'],
        ['key' => 'forwarders', 'label' => 'Forwarders', 'route' => $prefix.'.forwarders', 'icon' => 'users'],
        ['key' => 'routing', 'label' => 'Email Routing', 'route' => $prefix.'.routing', 'icon' => 'server'],
        ['key' => 'autoresponders', 'label' => 'Autoresponders', 'route' => $prefix.'.autoresponders', 'icon' => 'mail'],
        ['key' => 'default-address', 'label' => 'Default Address', 'route' => $prefix.'.default-address', 'icon' => 'mail'],
        ['key' => 'lists', 'label' => 'Mailing Lists', 'route' => $prefix.'.lists', 'icon' => 'list'],
        ['key' => 'track-delivery', 'label' => 'Track Delivery', 'route' => $prefix.'.track-delivery', 'icon' => 'chart'],
        ['key' => 'global-filters', 'label' => 'Global Email Filters', 'route' => $prefix.'.global-filters', 'icon' => 'shield'],
        ['key' => 'email-filters', 'label' => 'Email Filters', 'route' => $prefix.'.email-filters', 'icon' => 'shield'],
        ['key' => 'deliverability', 'label' => 'Email Deliverability', 'route' => $prefix.'.deliverability', 'icon' => 'globe'],
        ['key' => 'address-importer', 'label' => 'Address Importer', 'route' => $prefix.'.address-importer', 'icon' => 'folder'],
        ['key' => 'spam-filters', 'label' => 'Spam Filters', 'route' => $prefix.'.spam-filters', 'icon' => 'shield'],
        ['key' => 'encryption', 'label' => 'Encryption', 'route' => $prefix.'.encryption', 'icon' => 'lock'],
        ['key' => 'boxtrapper', 'label' => 'BoxTrapper', 'route' => $prefix.'.boxtrapper', 'icon' => 'box'],
        ['key' => 'calendars-config', 'label' => 'Calendars and Contacts Configuration', 'route' => $prefix.'.calendars-config', 'icon' => 'clock'],
        ['key' => 'calendars-sharing', 'label' => 'Calendars and Contacts Sharing', 'route' => $prefix.'.calendars-sharing', 'icon' => 'users'],
        ['key' => 'calendars-management', 'label' => 'Calendars and Contacts Management', 'route' => $prefix.'.calendars-management', 'icon' => 'database'],
        ['key' => 'email-disk-usage', 'label' => 'Email Disk Usage', 'route' => $prefix.'.email-disk-usage', 'icon' => 'chart'],
    ];
@endphp

<div class="panel" id="email-tools">
    <h2>Email tools</h2>
    <div class="tool-grid">
        @foreach ($mailPages as $page)
            <a class="tool-tile {{ ($active ?? '') === $page['key'] ? 'active' : '' }}" href="{{ route($page['route']) }}">
                <x-icon :name="$page['icon']" /> {{ $page['label'] }}
            </a>
        @endforeach
    </div>
</div>
