@props(['name'])
<svg {{ $attributes->merge(['class' => 'icon', 'width' => 18, 'height' => 18]) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
@switch($name)
@case('plus')<path d="M12 5v14M5 12h14"/>@break
@case('save')<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h12l4 4v12a2 2 0 0 1-2 2Z"/><path d="M17 21v-8H7v8M7 3v5h8"/>@break
@case('pencil')<path d="m16 3 5 5M4 16 17 3a3.5 3.5 0 0 1 5 5L9 21l-7 1 2-6Z"/>@break
@case('logout')<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>@break
@case('chevron')<path d="m9 18 6-6-6-6"/>@break
@case('expand-all')<path d="m8 7 4-4 4 4M8 17l4 4 4-4M4 12h16"/>@break
@case('collapse-all')<path d="m8 3 4 4 4-4M8 21l4-4 4 4M4 12h16"/>@break
@case('trash')<path d="M3 6h18M19 6l-1 14H6L5 6M9 6V3h6v3M10 10v7M14 10v7"/>@break
@case('calendar')<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18M12 14v4M10 16h4"/>@break
@case('lock')<rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>@break
@case('unlock')<rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/>@break
@case('eye')<path d="M2 12s3.64-7 10-7 10 7 10 7-3.64 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>@break
@case('archive')<path d="M4 8v11a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1V8M10 12h4"/><rect width="20" height="4" x="2" y="4" rx="1"/>@break
@case('archive-restore')<path d="M4 8v11a1 1 0 0 0 1 1h2m10 0h2a1 1 0 0 0 1-1V8M12 21v-8m-3 3 3-3 3 3"/><rect width="20" height="4" x="2" y="4" rx="1"/>@break
@case('ellipsis')<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>@break
@case('search')<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>@break
@case('arrow-down')<path d="M12 5v14m-7-7 7 7 7-7"/>@break
@case('arrow-left')<path d="M19 12H5m7-7-7 7 7 7"/>@break
@case('briefcase')<rect x="3" y="7" width="18" height="14" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 13h18M10 13v3h4v-3"/>@break
@case('chart-line')<path d="M3 3v18h18M7 15l4-4 4 2 5-7"/>@break
@case('landmark')<path d="M4 7h16M7 7v11M17 7v11M4 18h16M3 4h18M3 21h18M10 7v11M14 7v11"/>@break
@case('book-open')<path d="M4 4h6a2 2 0 0 1 2 2v15a3 3 0 0 0-3-3H4zM20 4h-6a2 2 0 0 0-2 2v15a3 3 0 0 1 3-3h5z"/>@break
@case('flask')<path d="M9 3h6M10 3v7l-6 9a1.5 1.5 0 0 0 1.3 2h13.4a1.5 1.5 0 0 0 1.3-2l-6-9V3M7 15h10"/>@break
@case('user-plus')<circle cx="9" cy="7" r="4"/><path d="M2 21v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2M19 8v6m-3-3h6"/>@break
@case('home')<path d="m3 10 9-7 9 7v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 21v-7h6v7"/>@break
@case('wallet')<rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 9h18M16 14h2"/>@break
@case('review')<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8m-8 4 2 2 4-4"/>@break
@case('users')<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M16 4a4 4 0 0 1 0 8M20 21v-2a4 4 0 0 0-3-3.87"/><circle cx="10" cy="7" r="4"/>@break
@case('settings')<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>@break
@case('report-file')<path d="M7 2h8l5 5v15H7zM15 2v6h5M10 12h7M10 16h7"/><path d="M4 6v12"/>@break
@case('pdf-file')<path d="M6 2h8l5 5v15H6zM14 2v6h5" /><path d="M8 17c3-1 5-6 4-6-2 0 0 6 5 5 1-2-7-2-9 1Z" stroke="#a4332b"/>@break
@case('file-plus')<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M12 12v6m-3-3h6"/>@break
@case('building')<path d="M3 21h18M5 21V7l7-4 7 4v14M9 10h.01M15 10h.01M9 14h.01M15 14h.01M10 21v-4h4v4"/>@break
@case('analysis-table')<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M3 14h18M9 9v11M15 9v11"/>@break
@case('list')<path d="M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01"/>@break
@case('map-pin')<path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2"/>@break
@case('book')<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/>@break
@case('panel-toggle')<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16m7-11-3 3 3 3"/>@break
@case('sidebar-chevron')<path d="m14 7-5 5 5 5"/>@break
@case('target')<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>@break
@case('user-check')<circle cx="9" cy="7" r="4"/><path d="M2 21v-2a6 6 0 0 1 6-6h2a6 6 0 0 1 4 1.5m2 3.5 2 2 4-4"/>@break
@case('x')<path d="m6 6 12 12M18 6 6 18"/>@break
@case('filter')<path d="M3 4h18l-7 8v7l-4 2v-9z"/>@break
@case('reset')<path d="M3 11a9 9 0 1 1 2 7M3 4v7h7"/>@break
@case('power')<path d="M12 2v10M5.6 5.6a9 9 0 1 0 12.8 0"/>@break
@case('power-off')<path d="M12 2v4M5.6 5.6a9 9 0 1 0 12.8 0M3 3l18 18"/>@break
@case('copy-calendar')<path d="M15 17H4a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1h13a1 1 0 0 1 1 1v4M7 2v4m7-4v4M3 8h15"/><rect x="13" y="12" width="8" height="9" rx="1"/>@break
@case('copy-component')<rect x="3" y="3" width="8" height="8" rx="1"/><path d="M14 5h5v5M5 14v5h5"/><rect x="13" y="13" width="8" height="8" rx="1"/>@break
@case('copy-row')<rect x="3" y="4" width="15" height="6" rx="1"/><path d="M8 4v6"/><rect x="6" y="14" width="15" height="6" rx="1"/><path d="M11 14v6"/>@break
@case('copy')<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/>@break
@case('info')<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7h.01"/>@break
@case('warning')<path d="M10.3 4.6 3 18a1.5 1.5 0 0 0 1.3 2.2h15.4A1.5 1.5 0 0 0 21 18L13.7 4.6a2 2 0 0 0-3.4 0ZM12 9v4m0 3h.01"/>@break
@case('check')<path d="m5 12 4 4L19 6"/>@break
@case('upload')<path d="M12 16V3m-5 5 5-5 5 5M4 16v4h16v-4"/>@break
@case('send')<path d="m22 2-7 20-4-9-9-4zM22 2 11 13"/>@break
@case('menu')<path d="M4 6h16M4 12h16M4 18h16"/>@break
@case('arrow-right')<path d="M5 12h14m-7-7 7 7-7 7"/>@break
@case('excel-file')<path d="M5 3h10l4 4v14H5zM15 3v5h4M8 11h8M8 15h8M8 19h8M12 11v8"/>@break
@case('download')<path d="M12 3v13m-5-5 5 5 5-5M4 16v4h16v-4"/>@break
@case('link')<path d="M10 13a4 4 0 0 0 6 0l4-4a4 4 0 0 0-6-6l-2 2m2 6a4 4 0 0 0-6 0l-4 4a4 4 0 0 0 6 6l2-2"/>@break
@case('play')<path d="m8 4 12 8-12 8z"/>@break
@case('clock')<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>@break
@case('message-plus')<path d="M4 4h16v12H9l-5 5zM8 10h8m-4-4v8"/>@break
@case('reply')<path d="m9 10-5 5 5 5M4 15h11a5 5 0 0 0 0-10h-3"/>@break
@case('message')<path d="M4 4h16v12H9l-5 5zM8 8h8M8 12h5"/>@break
@case('minus')<path d="M5 12h14"/>@break
@case('file')<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 12h8M8 16h8"/>@break
@case('shield-check')<path d="m12 2 9 4v6c0 5-9 10-9 10S3 17 3 12V6zM8 12l3 3 5-6"/>@break
@case('impact')<path d="M4 20V4M4 20h16M8 16l4-5 3 2 5-7M16 6h4v4"/>@break
@case('ban')<circle cx="12" cy="12" r="9"/><path d="m6 6 12 12"/>@break
@case('refresh')<path d="M20 8a8 8 0 0 0-13-3L3 9m0-6v6h6m-5 7a8 8 0 0 0 13 3l4-4m0 6v-6h-6"/>@break
@case('folder-open')<path d="M3 6h7l2 2h9v3M3 6v14h16l3-9H6l-3 9"/>@break
@endswitch
</svg>
