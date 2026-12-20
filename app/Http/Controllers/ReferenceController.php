<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class ReferenceController extends Controller
{
    public function index(Request $request, string $section)
    {
        abort_unless($request->user()->penugasanPeranan()->where('peranan', Peranan::Superadmin->value)->exists(), 403);
        $definitions = [
            'ptj' => ['PTJ', Ptj::query()->orderBy('kod_ptj'), ['Kod PTJ', 'Nama PTJ', 'Kategori', 'Daerah']],
            'aktiviti' => ['Aktiviti Kewangan', AktivitiKewangan::query()->withCount('kodAktiviti')->orderBy('nama'), ['Aktiviti Kewangan', 'Singkatan', 'Bil. Kod Aktiviti']],
            'tempat-bertugas' => ['Tempat Bertugas', TempatBertugas::query()->with('ptj')->orderBy('nama'), ['Tempat Bertugas', 'Jenis', 'PTJ']],
            'os' => ['OS', RujukanOs::query()->withCount('pemetaan')->denganPenggunaan(), ['Kod Objek', 'Butiran Perbelanjaan', 'Pemetaan', 'Status Rujukan']],
        ];
        abort_unless(isset($definitions[$section]), 404);
        [$title, $query, $headers] = $definitions[$section];
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 255) : '';
        if ($search !== '') {
            $query->where(function ($query) use ($section, $search) {
                $term = '%'.$search.'%';
                match ($section) {
                    'ptj' => $query->where('kod_ptj', 'ilike', $term)->orWhere('nama', 'ilike', $term)
                        ->orWhere('kategori', 'ilike', $term)->orWhere('daerah', 'ilike', $term),
                    'aktiviti' => $query->where('nama', 'ilike', $term)->orWhere('singkatan', 'ilike', $term),
                    'tempat-bertugas' => $query->where('nama', 'ilike', $term)->orWhere('jenis', 'ilike', $term)
                        ->orWhereHas('ptj', fn ($ptj) => $ptj->where('nama', 'ilike', $term)->orWhere('kod_ptj', 'ilike', $term)),
                    'os' => $query->where('kod_objek', 'ilike', $term)->orWhere('butiran_perbelanjaan', 'ilike', $term),
                };
            });
        }
        $filters = [];
        if ($section === 'os') {
            $status = $request->query('status');
            $sort = $request->query('susun');
            if (in_array($status, ['tersedia', 'dikecualikan'], true)) {
                $filters['status'] = $status;
                $query->where('dikecualikan', $status === 'dikecualikan');
            }
            if ($sort === 'kod-turun') {
                $filters['susun'] = $sort;
            }
            if ($search !== '') {
                $filters['q'] = $search;
            }
            $query->orderBy('kod_objek', $sort === 'kod-turun' ? 'desc' : 'asc')
                ->orderBy('butiran_perbelanjaan')->orderBy('id');
            $count = $query->toBase()->getCountForPagination();
            $last = max(1, (int) ceil($count / 25));
            if (LengthAwarePaginator::resolveCurrentPage() > $last) {
                $request->session()->keep('status');
                return redirect()->route('references', ['section' => 'os'] + $filters + ($last > 1 ? ['page' => $last] : []));
            }
            $records = $query->paginate(25, total: $count)->appends($filters);
        } else {
            $records = $query->paginate(25)->withQueryString();
        }
        $rows = $records->getCollection()->map(fn ($record) => match ($section) {
            'ptj' => [$record->kod_ptj, $record->nama, $record->kategori, $record->daerah ?? '—'],
            'aktiviti' => [$record->nama, $record->singkatan ?? '—', $record->kod_aktiviti_count],
            'tempat-bertugas' => [$record->nama, match ($record->jenis) {
                'sektor' => 'Sektor', 'sekolah_non_ptj' => 'Sekolah Bukan PTJ', 'smk_ptj' => 'SMK PTJ', default => $record->jenis,
            }, $record->ptj->nama],
            'os' => [$record->kod_objek, $record->butiran_perbelanjaan, $record->pemetaan_count,
                $record->dikecualikan ? 'Dikecualikan' : 'Rujukan tersedia'],
        });
        return view('abm.references', compact('title', 'section', 'headers', 'records', 'rows', 'search', 'filters'));
    }
}
