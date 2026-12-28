<?php

namespace App\Http\Controllers;

use App\Models\AktivitiKewangan;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use App\Services\KitarHayatRujukanOrganisasi;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class ReferenceController extends Controller
{
    public function index(Request $request, string $section, KitarHayatRujukanOrganisasi $lifecycle, \App\Services\SkopRujukan $scope)
    {
        $actor = $request->user();
        abort_unless($scope->canView($actor), 403);
        $canManage = $scope->canManage($actor);
        $definitions = [
            'ptj' => ['PTJ', Ptj::query()->susunHierarki(), ['Kod PTJ', 'Nama PTJ', 'Kategori', 'Daerah']],
            'aktiviti' => ['Aktiviti Kewangan', AktivitiKewangan::query()->select('aktiviti_kewangans.*')->addSelect(['kod_aktiviti_count' => \App\Models\KodAktiviti::selectRaw('count(*)')->whereRaw('kod_aktivitis.aktiviti_kewangan_id = COALESCE(aktiviti_kewangans.kod_aktiviti_induk_id, aktiviti_kewangans.id)')])->orderBy('nama'), ['Aktiviti Kewangan', 'Singkatan', 'Bil. Kod Aktiviti']],
            'tempat-bertugas' => ['Tempat Bertugas', TempatBertugas::query()->with('ptj')->orderBy('nama'), ['Tempat Bertugas', 'Jenis', 'PTJ']],
            'os' => ['OS', RujukanOs::query()->withCount('pemetaan')->denganPenggunaan(), ['Kod Objek', 'Butiran Perbelanjaan', 'Pemetaan', 'Status Rujukan']],
        ];
        abort_unless(isset($definitions[$section]), 404);
        [$title, $query, $headers] = $definitions[$section];
        if (!$canManage) {
            if ($section === 'aktiviti' || $section === 'os') {
                $mappings = $scope->mappings($actor);
                if ($section === 'aktiviti') {
                    $query = AktivitiKewangan::query()->whereIn('id', $mappings->pluck('aktiviti_kewangan_id')->unique())
                        ->select('aktiviti_kewangans.*')->addSelect(['kod_aktiviti_count' => \App\Models\KodAktiviti::selectRaw('count(*)')->whereRaw('kod_aktivitis.aktiviti_kewangan_id = COALESCE(aktiviti_kewangans.kod_aktiviti_induk_id, aktiviti_kewangans.id)')->whereIn('id', $mappings->pluck('kod_aktiviti_id')->filter()->unique())])
                        ->whereNull('nyahaktif_pada')->orderBy('nama');
                } else {
                    $query = RujukanOs::untukPelaksanaan()->whereIn('id', $mappings->pluck('rujukan_os_id')->unique())
                        ->withCount(['pemetaan' => fn ($q) => $q->whereIn('id', $mappings->pluck('id'))]);
                }
            } else {
                $query->whereNull('nyahaktif_pada');
            }
        }
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 255) : '';
        if ($search !== '') {
            $query->where(function ($query) use ($section, $search) {
                $term = '%'.$search.'%';
                match ($section) {
                    'ptj' => $query->where('kod_ptj', 'ilike', $term)->orWhere('nama', 'ilike', $term)
                        ->orWhere('kategori', 'ilike', $term)->orWhere('daerah', 'ilike', $term)
                        ->orWhereExists(fn($v)=>$v->selectRaw('1')->from('rujukan_struktur_kitaran')->whereColumn('rujukan_id','ptjs.id')->where('jenis','ptj')->whereNull('kitaran_id')->whereRaw("(data->>'kod_ptj' ilike ? or data->>'daerah' ilike ?)",[$term,$term])),
                    'aktiviti' => $query->where('nama', 'ilike', $term)->orWhere('singkatan', 'ilike', $term),
                    'tempat-bertugas' => $query->where('nama', 'ilike', $term)->orWhere('jenis', 'ilike', $term)
                        ->orWhereHas('ptj', fn ($ptj) => $ptj->where('nama', 'ilike', $term)->orWhere('kod_ptj', 'ilike', $term)),
                    'os' => $query->where('kod_objek', 'ilike', $term)->orWhere('butiran_perbelanjaan', 'ilike', $term)->orWhere('nama_paparan','ilike',$term),
                };
            });
        }
        $filters = $section === 'os' || $search === '' ? [] : ['q' => $search];
        $filterOptions = match ($section) {
            'ptj' => [
                'kategori' => ['Kategori', 'kategori', $this->ptjLabels('kategori')],
                'daerah' => ['Daerah', 'daerah', $this->ptjLabels('daerah')],
            ],
            'tempat-bertugas' => [
                'jenis' => ['Jenis', 'jenis', TempatBertugas::query()->select('jenis')->distinct()->orderBy('jenis')->get()
                    ->mapWithKeys(fn (TempatBertugas $row) => [$row->jenis => $row->labelJenis()])->sort(SORT_NATURAL)->all()],
                'ptj' => ['PTJ', 'ptj_id', Ptj::query()->whereHas('tempatBertugas')->susunHierarki()->pluck('nama', 'id')->all()],
            ],
            default => [],
        };
        foreach ($filterOptions as $field => [, $column, $choices]) {
            $value = $request->query($field);
            if (is_string($value) && array_key_exists($value, $choices)) {
                if ($section === 'ptj' && $column === 'daerah') {
                    $query->whereRaw("COALESCE((SELECT data->>'daerah' FROM rujukan_struktur_kitaran WHERE jenis = 'ptj' AND rujukan_id = ptjs.id AND kitaran_id IS NULL), ptjs.daerah) = ?", [$value]);
                } else {
                    $query->where($column, $value);
                }
                $filters[$field] = $value;
            }
        }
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
        }
        $count = $query->toBase()->getCountForPagination();
        $last = max(1, (int) ceil($count / 25));
        if (LengthAwarePaginator::resolveCurrentPage() > $last) {
            $request->session()->keep('status');

            return redirect()->route('references', ['section' => $section] + $filters + ($last > 1 ? ['page' => $last] : []));
        }
        $records = $query->paginate(25, total: $count)->appends($filters);
        $scopedCodeCounts = !$canManage && $section === 'aktiviti'
            ? $mappings->groupBy('aktiviti_kewangan_id')->map(fn ($rows) => $rows->pluck('kod_aktiviti_id')->filter()->unique()->count()) : collect();
        $rows = $records->getCollection()->map(fn ($record) => match ($section) {
            'ptj' => [app(\App\Services\RujukanStrukturBerkitaran::class)->ptj($record)['kod_ptj'], $record->nama, $record->kategori, app(\App\Services\RujukanStrukturBerkitaran::class)->ptj($record)['daerah'] ?? '—'],
            'aktiviti' => [$record->nama, $record->singkatan ?? '—', $record->kod_aktiviti_count],
            'tempat-bertugas' => [$record->nama, $record->labelJenis(), $record->ptj->nama],
            'os' => [$record->kod_objek, $record->label(), $record->pemetaan_count,
                $record->dikecualikan ? 'Dikecualikan' : 'Rujukan tersedia'],
        });
        $lifecycleActions = !$canManage || $section === 'os' ? [] : $lifecycle->tindakanUntukSenarai($records->getCollection());

        return view('abm.references', compact('title', 'section', 'headers', 'records', 'rows', 'search', 'filters', 'filterOptions', 'lifecycleActions', 'canManage'));
    }

    private function ptjLabels(string $column): array
    {
        $labels = Ptj::query()->select($column)->whereNotNull($column)->where($column, '<>', '')
            ->distinct()->orderBy($column)->pluck($column, $column)->all();
        if ($column !== 'kategori') return $labels;
        return array_intersect_key(array_combine(Ptj::CATEGORY_ORDER, Ptj::CATEGORY_ORDER), $labels) + $labels;
    }
}
