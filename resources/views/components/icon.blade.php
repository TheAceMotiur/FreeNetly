@props(['name' => 'grid'])

<svg {{ $attributes->merge(['class' => 'icon', 'width' => '20', 'height' => '20', 'viewBox' => '0 0 24 24', 'fill' => 'none', 'stroke' => 'currentColor', 'stroke-width' => '1.7', 'stroke-linecap' => 'round', 'stroke-linejoin' => 'round', 'aria-hidden' => 'true']) }}>
    @switch($name)
        @case('globe')
            <circle cx="12" cy="12" r="9"/>
            <path d="M3 12h18"/>
            <path d="M12 3c2.5 2.4 3.8 5.5 3.8 9s-1.3 6.6-3.8 9c-2.5-2.4-3.8-5.5-3.8-9S9.5 5.4 12 3Z"/>
            @break
        @case('database')
            <ellipse cx="12" cy="6" rx="7" ry="3"/>
            <path d="M5 6v12c0 1.7 3.1 3 7 3s7-1.3 7-3V6"/>
            <path d="M5 12c0 1.7 3.1 3 7 3s7-1.3 7-3"/>
            @break
        @case('archive')
            <rect x="4" y="4" width="16" height="5" rx="1"/>
            <path d="M5 9v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9"/>
            <path d="M10 13h4"/>
            @break
        @case('clock')
            <circle cx="12" cy="12" r="9"/>
            <path d="M12 7v5l3 2"/>
            @break
        @case('server')
            <rect x="3" y="4" width="18" height="7" rx="2"/>
            <rect x="3" y="13" width="18" height="7" rx="2"/>
            <path d="M7 7.5h.01M7 16.5h.01"/>
            @break
        @case('shield')
            <path d="M12 3 5 6v6c0 4.4 3 7.6 7 9 4-1.4 7-4.6 7-9V6l-7-3Z"/>
            <path d="m9 12 2 2 4-4"/>
            @break
        @case('box')
            <path d="M4 8.5 12 4l8 4.5V16L12 20l-8-4V8.5Z"/>
            <path d="M4 8.5 12 13l8-4.5M12 13v7"/>
            @break
        @case('users')
            <circle cx="9" cy="8" r="3.2"/>
            <path d="M3.5 20a5.5 5.5 0 0 1 11 0"/>
            <path d="M16 5.5a3 3 0 0 1 0 5.6M17.5 14.5A5.5 5.5 0 0 1 20.5 20"/>
            @break
        @case('list')
            <path d="M9 6h11M9 12h11M9 18h11"/>
            <path d="M4.5 6h.01M4.5 12h.01M4.5 18h.01"/>
            @break
        @case('lock')
            <rect x="5" y="10" width="14" height="10" rx="2"/>
            <path d="M8 10V7a4 4 0 0 1 8 0v3"/>
            <path d="M12 14v2"/>
            @break
        @case('search')
            <circle cx="11" cy="11" r="6.5"/>
            <path d="m16 16 4 4"/>
            @break
        @case('mail')
            <rect x="3" y="5" width="18" height="14" rx="2"/>
            <path d="m3 7 9 6 9-6"/>
            @break
        @case('folder')
            <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"/>
            @break
        @case('chart')
            <path d="M3 20h18"/>
            <path d="M7 20v-6M12 20V8M17 20v-9"/>
            @break
        @case('document')
            <path d="M7 3h7l4 4v14H7V3Z"/>
            <path d="M14 3v5h4M10 12h6M10 16h6"/>
            @break
        @case('chevron')
            <path d="m6 9 6 6 6-6"/>
            @break
        @case('home')
            <path d="M4 10.5 12 4l8 6.5V20H4v-9.5Z"/>
            <path d="M10 20v-5h4v5"/>
            @break
        @case('plus')
            <path d="M12 5v14M5 12h14"/>
            @break
        @case('close')
            <path d="m6 6 12 12M18 6 6 18"/>
            @break
        @case('more')
            <path d="M12 5v.01M12 12v.01M12 19v.01"/>
            @break
        @case('upload')
            <path d="M12 16V4"/>
            <path d="m7 9 5-5 5 5"/>
            <path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>
            @break
        @case('download')
            <path d="M12 4v11"/>
            <path d="m7 10 5 5 5-5"/>
            <path d="M4 19h16"/>
            @break
        @case('refresh')
            <path d="M20 11a8 8 0 0 0-14.5-4"/>
            <path d="M4 4v4h4"/>
            <path d="M4 13a8 8 0 0 0 14.5 4"/>
            <path d="M20 20v-4h-4"/>
            @break
        @case('file')
            <path d="M7 3h7l4 4v14H7V3Z"/>
            <path d="M14 3v5h4"/>
            @break
        @case('file-plus')
            <path d="M7 3h7l4 4v14H7V3Z"/>
            <path d="M14 3v5h4"/>
            <path d="M12 11v6M9 14h6"/>
            @break
        @case('folder-plus')
            <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"/>
            <path d="M12 11v6M9 14h6"/>
            @break
        @case('save')
            <path d="M5 3h11l3 3v15H5V3Z"/>
            <path d="M8 3v6h7V3"/>
            <rect x="8" y="13" width="8" height="5" rx="1"/>
            @break
        @case('eye')
            <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/>
            <circle cx="12" cy="12" r="2.5"/>
            @break
        @case('copy')
            <rect x="8" y="8" width="12" height="12" rx="2"/>
            <path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>
            @break
        @case('trash')
            <path d="M4 7h16"/>
            <path d="M9 7V4h6v3"/>
            <path d="M6 7l1 13h10l1-13"/>
            <path d="M10 11v5M14 11v5"/>
            @break
        @case('arrow-right')
            <path d="M4 12h16M14 6l6 6-6 6"/>
            @break
        @default
            <rect x="4" y="4" width="7" height="7" rx="1.5"/>
            <rect x="13" y="4" width="7" height="7" rx="1.5"/>
            <rect x="4" y="13" width="7" height="7" rx="1.5"/>
            <rect x="13" y="13" width="7" height="7" rx="1.5"/>
    @endswitch
</svg>
