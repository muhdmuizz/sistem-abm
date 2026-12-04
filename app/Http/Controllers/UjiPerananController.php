<?php

namespace App\Http\Controllers;

use App\Models\AktivitiKewangan;
use App\Services\JejakAudit;
use App\Services\UjiPeranan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class UjiPerananController extends Controller
{
    public function index(Request $request, UjiPeranan $mode)
    {
        abort_unless($mode->available($request->user()), 403);

        return view('abm.uji-peranan', [
            'profiles' => $mode->profiles(),
            'activities' => AktivitiKewangan::orderBy('nama')->get(),
        ]);
    }

    public function createProfiles(Request $request, UjiPeranan $mode, JejakAudit $audit)
    {
        abort_unless($mode->available($request->user()), 403);
        $data = $request->validate(['activity_id' => ['required', 'integer']]);
        $mode->createProfiles($request->user(), AktivitiKewangan::findOrFail($data['activity_id']), $audit);

        return redirect()->route('role-test.index');
    }

    public function start(Request $request, UjiPeranan $mode)
    {
        abort_unless($mode->available($request->user()), 403);
        $data = $request->validate(['profile_id' => ['required', 'integer']]);
        $profile = $mode->profiles()->find((int) $data['profile_id']);
        abort_unless($profile, 403);

        $request->session()->put(UjiPeranan::SESSION_KEY, [
            'id' => $profile->id, 'revision' => $profile->access_revision,
        ]);
        $request->session()->regenerateToken();
        Log::info('ABM role test started', ['actor_id' => $request->user()->id, 'profile_id' => $profile->id]);

        return redirect()->route('home');
    }

    public function stop(Request $request)
    {
        $profile = $request->session()->pull(UjiPeranan::SESSION_KEY);
        $request->session()->regenerateToken();
        if ($profile !== null) {
            Log::info('ABM role test ended', ['actor_id' => $request->user()->id, 'profile_id' => $profile['id']]);
        }

        return redirect()->route('home');
    }
}
