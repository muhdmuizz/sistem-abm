@props(['name'])
<svg {{ $attributes->merge(['class' => 'icon', 'width' => 18, 'height' => 18]) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
@switch($name)
@case('plus')<path d="M12 5v14M5 12h14"/>@break
@case('save')<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h12l4 4v12a2 2 0 0 1-2 2Z"/><path d="M17 21v-8H7v8M7 3v5h8"/>@break
@case('pencil')<path d="m16 3 5 5M4 16 17 3a3.5 3.5 0 0 1 5 5L9 21l-7 1 2-6Z"/>@break
@case('logout')<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>@break
@case('chevron')<path d="m9 18 6-6-6-6"/>@break
@case('trash')<path d="M3 6h18M19 6l-1 14H6L5 6M9 6V3h6v3M10 10v7M14 10v7"/>@break
@case('calendar')<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18M12 14v4M10 16h4"/>@break
@case('lock')<rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>@break
@case('unlock')<rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/>@break
@case('eye')<path d="M2 12s3.64-7 10-7 10 7 10 7-3.64 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>@break
@case('archive')<path d="M4 8v11a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1V8M10 12h4"/><rect width="20" height="4" x="2" y="4" rx="1"/>@break
@case('archive-restore')<path d="M4 8v11a1 1 0 0 0 1 1h2m10 0h2a1 1 0 0 0 1-1V8M12 21v-8m-3 3 3-3 3 3"/><rect width="20" height="4" x="2" y="4" rx="1"/>@break
@case('ellipsis')<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>@break
@case('search')<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>@break
@case('arrow-left')<path d="M19 12H5m7-7-7 7 7 7"/>@break
@case('home')<path d="m3 10 9-7 9 7v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 21v-7h6v7"/>@break
@case('wallet')<rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 9h18M16 14h2"/>@break
@case('review')<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8m-8 4 2 2 4-4"/>@break
@case('users')<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M16 4a4 4 0 0 1 0 8M20 21v-2a4 4 0 0 0-3-3.87"/><circle cx="10" cy="7" r="4"/>@break
@case('settings')<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>@break
@case('file-plus')<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M12 12v6m-3-3h6"/>@break
@case('building')<path d="M3 21h18M5 21V7l7-4 7 4v14M9 10h.01M15 10h.01M9 14h.01M15 14h.01M10 21v-4h4v4"/>@break
@case('list')<path d="M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01"/>@break
@case('map-pin')<path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2"/>@break
@case('book')<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/>@break
@case('panel-toggle')<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16m7-11-3 3 3 3"/>@break
@case('sidebar-chevron')<path d="m14 7-5 5 5 5"/>@break
@endswitch
</svg>
