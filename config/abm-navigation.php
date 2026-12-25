<?php

// Shared labels and ordering for the Superadmin sidebar, mobile navigation and Utama shortcuts.
return [
    'pentadbiran' => [
        'cycles' => ['label' => 'Kitaran ABM', 'route' => 'cycles.index', 'icon' => 'calendar', 'active' => ['cycles.*', 'phases.*']],
        'permissions' => ['label' => 'Aktiviti Kewangan', 'route' => 'permissions.index', 'icon' => 'settings', 'active' => ['permissions.*']],
        'proposals' => ['label' => 'Item Baharu', 'route' => 'item-proposals.index', 'icon' => 'file-plus', 'active' => ['item-proposals.*']],
        'users' => ['label' => 'Pengguna & Peranan', 'route' => 'users.index', 'icon' => 'users', 'active' => ['users.*', 'security-events.*']],
    ],
    'rujukan' => [
        'rpm' => ['label' => 'Objektif RPM', 'route' => 'rpm.index', 'icon' => 'target'],
        'aktiviti' => ['label' => 'Aktiviti', 'route' => 'references', 'parameters' => ['section' => 'aktiviti'], 'icon' => 'list'],
        'os' => ['label' => 'OS', 'route' => 'references', 'parameters' => ['section' => 'os'], 'icon' => 'book'],
        'ptj' => ['label' => 'PTJ', 'route' => 'references', 'parameters' => ['section' => 'ptj'], 'icon' => 'building'],
        'tempat-bertugas' => ['label' => 'Tempat Bertugas', 'route' => 'references', 'parameters' => ['section' => 'tempat-bertugas'], 'icon' => 'map-pin'],
        'perbelanjaan-sejarah' => ['label' => 'Perbelanjaan Terdahulu', 'route' => 'historical.index', 'icon' => 'file'],
    ],
];
