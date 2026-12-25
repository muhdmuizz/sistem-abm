<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Models\RekodAudit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Bounded, server-classified security signals; never accept raw request input,
 * OAuth identities, credentials, exception text, session IDs or route parameters.
 * A durable attention marker is NOT an email delivery or a confirmed intrusion.
 */
final class PeristiwaKeselamatan
{
    public const LABELS = [
        'sign_in_rejected' => 'Log masuk ditolak',
        'oauth_throttled' => 'Had percubaan log masuk',
        'access_denied' => 'Akses ditolak',
        'signed_in' => 'Log masuk',
        'signed_out' => 'Log keluar',
        'all_devices_signed_out' => 'Log keluar semua peranti',
        'superadmin_granted' => 'Peranan Superadmin diberikan',
        'superadmin_removed' => 'Peranan Superadmin ditarik balik',
        'sessions_revoked' => 'Sesi pengguna ditamatkan',
        'account_deactivated' => 'Akaun dinyahaktifkan',
    ];

    public const WINDOW_SECONDS = 900;
    public const ATTENTION_THRESHOLD = 5;

    /** Rejected paths must stay rejected even if security-event persistence fails. */
    public function percubaan(Request $request, string $type): void
    {
        if (! in_array($type, ['sign_in_rejected', 'oauth_throttled', 'access_denied', 'signed_out'], true)) {
            return;
        }

        $realActor = $request->attributes->get(UjiPeranan::ACTOR) ?? $request->user();
        $actorId = in_array($type, ['access_denied', 'signed_out'], true) && $realActor instanceof User
            ? (int) $realActor->id : null;
        if (in_array($type, ['access_denied', 'signed_out'], true) && $actorId === null) {
            return;
        }
        $route = $request->route()?->getName();
        // Only route names declared by this application; no paths or route values.
        if (! is_string($route) || strlen($route) > 100 || ! preg_match('/^[a-zA-Z0-9_.-]+$/D', $route)) {
            $route = null;
        }
        $now = now()->utc();
        $window = intdiv($now->timestamp, self::WINDOW_SECONDS);
        // Keyed, time-bounded correlation; the source address itself is never persisted.
        $identity = $actorId === null ? 'network:'.($request->ip() ?? 'unknown') : 'actor:'.$actorId;
        $key = hash_hmac('sha256', implode('|', [$type, $identity, $window]), (string) config('app.key'));
        $threshold = $type === 'signed_out' ? PHP_INT_MAX : self::ATTENTION_THRESHOLD;

        try {
            // PostgreSQL single atomic statement: concurrent requests share one
            // count and one first attention timestamp; no duplicate notifications.
            DB::transaction(function () use ($key, $type, $actorId, $route, $now, $threshold) {
                DB::statement(
                    'INSERT INTO peristiwa_keselamatan
                        (group_key,event_type,actor_id,route_name,occurrences,first_seen_at,last_seen_at)
                     VALUES (?,?,?,?,1,?,?)
                     ON CONFLICT (group_key) DO UPDATE SET
                        occurrences = LEAST(peristiwa_keselamatan.occurrences::bigint + 1, 2147483647),
                        last_seen_at = GREATEST(peristiwa_keselamatan.last_seen_at, EXCLUDED.last_seen_at),
                        route_name = EXCLUDED.route_name,
                        alert_required_at = CASE WHEN peristiwa_keselamatan.occurrences::bigint + 1 >= ?
                            THEN COALESCE(peristiwa_keselamatan.alert_required_at, EXCLUDED.last_seen_at)
                            ELSE peristiwa_keselamatan.alert_required_at END,
                        alert_audience = CASE WHEN peristiwa_keselamatan.occurrences::bigint + 1 >= ?
                            THEN COALESCE(peristiwa_keselamatan.alert_audience, \'superadmin\')
                            ELSE peristiwa_keselamatan.alert_audience END',
                    [$key, $type, $actorId, $route, $now, $now, $threshold, $threshold]
                );
            });
        } catch (Throwable) {
            // Never expose SQL, raw exception details, credentials or request payloads.
            Log::warning('abm.security.event_record_failed', ['event_type' => $type]);
        }
    }

    /** Privileged changes and their security indicators commit with the source audit. */
    public function daripadaAudit(RekodAudit $audit): void
    {
        if ($audit->jenis_entiti !== User::class || ! ctype_digit((string) $audit->id_entiti)) {
            return;
        }
        $types = [];
        switch ($audit->tindakan) {
            case 'auth.google.signed_in':
                $types['signed_in'] = null;
                break;
            case 'auth.all_devices_signed_out':
                $types['all_devices_signed_out'] = null;
                break;
            case 'access.sessions_revoked':
                $types['sessions_revoked'] = 'superadmin';
                break;
            case 'access.user_registered':
            case 'access.user_updated':
                $before = $this->superadmin($audit->sebelum);
                $after = $this->superadmin($audit->selepas);
                if ($before !== $after) {
                    $types[$after ? 'superadmin_granted' : 'superadmin_removed'] = 'superadmin';
                }
                if (($audit->sebelum['is_active'] ?? false) && ! ($audit->selepas['is_active'] ?? false)) {
                    $types['account_deactivated'] = 'affected_user';
                }
                break;
        }
        foreach ($types as $type => $audience) {
            DB::table('peristiwa_keselamatan')->insertOrIgnore([
                'group_key' => hash('sha256', 'audit:'.$audit->id.':'.$type),
                'event_type' => $type,
                'actor_id' => $audit->pelaku_id,
                'target_id' => (int) $audit->id_entiti,
                'audit_id' => $audit->id,
                'occurrences' => 1,
                'first_seen_at' => $audit->berlaku_pada,
                'last_seen_at' => $audit->berlaku_pada,
                'alert_required_at' => $audience === null ? null : $audit->berlaku_pada,
                'alert_audience' => $audience,
            ]);
        }
    }


    public static function konteks(?string $route, ?int $auditId): string
    {
        if ($auditId !== null) return 'Rekod Audit #'.$auditId;
        return match (strtok($route ?? '', '.')) {
            'google', 'login', 'logout' => 'Log Masuk / Keluar',
            'users' => 'Pengguna & Peranan',
            'security-events' => 'Peristiwa Keselamatan',
            'bids','estimates','gaji','programs','fotostat' => 'Bida Peruntukan',
            'analysis','comparison' => 'Analisis Bidaan',
            'reviews' => 'Semakan Bidaan',
            'exports','reports' => 'Jana Laporan',
            'cycles','phases' => 'Kitaran ABM',
            default => 'Sistem ABM',
        };
    }
    private function superadmin(array $snapshot): bool
    {
        return collect($snapshot['assignments'] ?? [])->contains('peranan', Peranan::Superadmin->value);
    }
}
