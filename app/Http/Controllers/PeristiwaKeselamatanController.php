<?php

namespace App\Http\Controllers;

use App\Services\PengurusanPengguna;
use App\Services\PeristiwaKeselamatan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PeristiwaKeselamatanController extends Controller
{
    public function index(Request $request, PengurusanPengguna $users)
    {
        abort_unless($users->bolehUrus($request->user()), 403);
        $filter = $request->validate(['paparan' => 'nullable|in:semua,perhatian'])['paparan'] ?? 'semua';

        // Explicit read projection omits correlation keys, emails and raw audit payloads.
        $events = DB::table('peristiwa_keselamatan as e')
            ->leftJoin('users as actor', 'actor.id', '=', 'e.actor_id')
            ->leftJoin('users as target', 'target.id', '=', 'e.target_id')
            ->select('e.id', 'e.event_type', 'e.last_seen_at', 'e.occurrences', 'e.alert_required_at',
                'e.alert_audience', 'e.route_name', 'e.audit_id', 'e.actor_id', 'e.target_id', 'actor.name as actor_name', 'target.name as target_name')
            ->when($filter === 'perhatian', fn ($query) => $query->whereNotNull('e.alert_required_at'))
            ->orderByDesc('e.last_seen_at')->orderByDesc('e.id')->paginate(25)->withQueryString();

        return view('abm.users.security-events', ['events' => $events, 'filter' => $filter,
            'labels' => PeristiwaKeselamatan::LABELS]);
    }
}
