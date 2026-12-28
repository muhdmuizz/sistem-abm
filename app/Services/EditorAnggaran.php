<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\TempatBertugas;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class EditorAnggaran
{
    public function __construct(private KatalogDefinisiAnggaran $definitions, private DrafButiranAnggaran $drafts,
        private KawalanPenyediaanKewangan $guard, private SkopPeranan $roles, private RuangBidaPeruntukan $workspace) {}

    /** Presentation eligibility only. Live transactional guards independently authorise saves. */
    public function access(User $actor, Bidaan $bid, Anggaran $estimate): array
    {
        $places = TempatBertugas::where('ptj_id',$bid->ptj_id)->where('jenis','!=','ipg');
        if ($bid->aktivitiKewangan->skopTerhad()) $places->whereKey($bid->aktivitiKewangan->tempat_bertugas_terhad_id);
        if (!$this->roles->meliputi($actor->id,Peranan::PenyediaAnggaran,$bid->ptj_id,$bid->aktiviti_kewangan_id)) {
            $own=$actor->tempat_bertugas_id;
            if ($own && $this->roles->meliputi($actor->id,Peranan::PenyediaAnggaran,$bid->ptj_id,$bid->aktiviti_kewangan_id,$own)) {
                $places->whereKey($own);
            } else { $places->whereRaw('1=0'); }
        }
        $places=$places->orderBy('nama')->get(['id','nama']);
        $open=$this->workspace->open($bid->kitaran_id,$bid->ptj_id,$bid->aktiviti_kewangan_id);
        $permissions = app(AksesPeruntukan::class);
        $central = $permissions->bolehAksesOs($bid->ptj_id, $bid->aktiviti_kewangan_id, $estimate->rujukan_os_id,
            $permissions->tempatSkopPenyedia($actor, $bid->ptj_id, $bid->aktiviti_kewangan_id));
        $admin=$this->workspace->admin($actor);
        return ['places'=>$places,'editable'=>$places->isNotEmpty() && $bid->diaktifkan && $estimate->diaktifkan &&
            in_array($bid->status,[StatusBidaan::DalamPenyediaan,StatusBidaan::Dikembalikan],true) && ($admin || ($open && $central)),
            'needsReason'=>$admin && (!$open || !$central)];
    }

    public function save(int $estimateId, array $input, ?int $programId = null): void
    {
        DB::transaction(function () use ($estimateId,$input,$programId) {
            $actor=$this->guard->actor();
            $estimateContext=Anggaran::findOrFail($estimateId);
            $bidContext=Bidaan::findOrFail($estimateContext->bidaan_id);
            $this->guard->prepareLocks($bidContext->kitaran_id);
            $bid=Bidaan::whereKey($bidContext->id)->lockForUpdate()->firstOrFail();
            $estimate=$bid->anggaran()->whereKey($estimateId)->lockForUpdate()->firstOrFail();
            $os=$this->guard->catalogue($bid,$estimate->rujukan_os_id);
            $definition=$this->definitions->untuk($os,$bid);
            abort_unless($definition,404);
            abort_if(app(PakaianSeragamJik::class)->applies($bid, $os), 422,
                'Pakaian Seragam dan Kasut dijana daripada JIK. Pindaan manual tidak dibenarkan.');
            abort_if($definition instanceof DefinisiPerjalanan, 422, 'Sediakan tuntutan melalui Program/ Aktiviti.');
            $list=function($attribute,$value,$fail){if(!is_array($value)||!array_is_list($value)){$fail('Gunakan senarai baris tersusun.');}};
            $data=Validator::make(['editor'=>$input],[
                'editor'=>'required|array:semakan_bidaan,semakan_anggaran,reason,rekod,padam,draft_context,operation_id',
                'editor.semakan_bidaan'=>'required|integer|min:0','editor.semakan_anggaran'=>'required|integer|min:0',
                'editor.draft_context'=>'required_with:editor.operation_id|string|max:65536','editor.operation_id'=>'required_with:editor.draft_context|uuid',
                'editor.reason'=>'nullable|string|max:1000','editor.rekod'=>['present','array',$list],
                'editor.padam'=>['present','array',$list],'editor.padam.*'=>'required|array:butiran_id,semakan_butiran,sahkan_meter,semakan_meter',
                'editor.padam.*.sahkan_meter'=>'sometimes|boolean','editor.padam.*.semakan_meter'=>'sometimes|integer|min:0',
                'editor.padam.*.butiran_id'=>'required|integer|min:1|distinct','editor.padam.*.semakan_butiran'=>'required|integer|min:0',
            ])->validate()['editor'];
            $receiptData = $data;
            $safe = app(DrafSimpanSelamat::class);
            $scope = 'grid:'.$bid->id.':'.$estimate->id.':'.($programId ?? 'all');
            // A replay acknowledges an already committed operation, not a new write.
            $this->guard->authorise($actor,Peranan::PenyediaAnggaran,$bid->kitaran_id,$bid->ptj_id,
                $bid->aktiviti_kewangan_id,$estimate->rujukan_os_id,$data['reason'] ?? null);
            if ($safe->replay($scope, $data)) return;
            $ticket = $safe->ticket($bid, $data, [$estimate]);
            if ($ticket === null) {
                $this->guard->current($bid,(int)$data['semakan_bidaan'],[StatusBidaan::DalamPenyediaan,StatusBidaan::Dikembalikan]);
                abort_unless($estimate->semakan===(int)$data['semakan_anggaran'],409);
            }
            abort_unless($bid->diaktifkan && $estimate->diaktifkan,409);
            $program = $programId === null ? null : $bid->programAktiviti()->whereKey($programId)->lockForUpdate()->firstOrFail();
            if ($program) {
                $safe->programme($ticket, $program);
                abort_unless((PilihanOsProgram::supports($os) || ($existing && $os->kod_objek === '25000')) && in_array($estimate->rujukan_os_id,$program->os_terpilih ?? [],true),404);
                $this->guard->authorise($actor,Peranan::PenyediaAnggaran,$bid->kitaran_id,$bid->ptj_id,$bid->aktiviti_kewangan_id,$estimate->rujukan_os_id,$data['reason'] ?? null,$program->tempat_bertugas_id);
            }
            $rowPrograms = [];
            $preservedRentalPrices = [];
            $preservedMystepMonths = [];
            foreach ($data['rekod'] as $i => &$row) {
                if (!is_array($row)) continue;
                $choice = $row['program_choice'] ?? null;
                unset($row['program_choice']);
                $existing = isset($row['butiran_id']) ? $estimate->butiran()->whereKey($row['butiran_id'])->first() : null;
                if (isset($row['butiran_id']) && !$existing) $safe->unavailable($ticket, $row['butiran_id']);
                $linkedId = $program?->id ?? $existing?->program_aktiviti_id ?? $choice;
                // The medical grid omits contract dates. Do not erase stored details on a same-category edit.
                if ($definition instanceof DefinisiPerubatan && $existing
                    && ($row['kategori1'] ?? null) === DefinisiPerubatan::KIDNEY
                    && ($existing->data_sumber->kategori1 ?? null) === DefinisiPerubatan::KIDNEY) {
                    foreach (['tarikh_mula', 'tarikh_tamat'] as $dateField) {
                        if (!array_key_exists($dateField, $row)) {
                            $row[$dateField] = $existing->data_sumber->{$dateField} ?? null;
                        }
                    }
                }
                if ($definition instanceof DefinisiAlatPejabat && ($linkedId === null || $linkedId === '')) {
                    abort_if(isset($row['tujuan']) && $row['tujuan'] !== 'Operasi Pejabat',422,'Pilih Operasi Pejabat atau Program/ Aktiviti yang sah.');
                    $row['tujuan'] = 'Operasi Pejabat';
                }
                if (!$existing && $definition instanceof DefinisiLebihMasa && is_string($row['tujuan'] ?? null) && str_starts_with($row['tujuan'],'Program #')) {
                    abort(422,'Butiran Program/ Aktiviti dijana melalui Seksyen D.');
                }
                if ($linkedId !== null && $linkedId !== '') {
                    abort_unless(is_scalar($linkedId) && ctype_digit((string)$linkedId),422);
                    $linked = $bid->programAktiviti()->whereKey($linkedId)->lockForUpdate()->firstOrFail();
                    $safe->programme($ticket, $linked);
                    abort_unless(PilihanOsProgram::supports($os) && in_array($estimate->rujukan_os_id,$linked->os_terpilih ?? [],true),422);
                    abort_if($existing && $existing->program_aktiviti_id !== $linked->id,409);
                    $this->guard->authorise($actor,Peranan::PenyediaAnggaran,$bid->kitaran_id,$bid->ptj_id,$bid->aktiviti_kewangan_id,$estimate->rujukan_os_id,$data['reason'] ?? null,$linked->tempat_bertugas_id);
                    if ($definition instanceof DefinisiSewaanUmum) {
                        $category = $row['kategori1'] ?? null;
                        if (($existing?->data_sumber->kategori1 ?? null) === 'Berkontrak'
                            || ($category !== null && $category !== '' && $category !== DefinisiSewaanUmum::PROGRAMME_CATEGORY)) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "rekod.$i.kategori1" => DefinisiSewaanUmum::PROGRAMME_CATEGORY_MESSAGE,
                            ]);
                        }
                        if (!$existing || empty($existing->data_sumber->kategori1)) {
                            $row = $definition->programmeDefaults($row, $linked);
                        } else {
                            $row['kategori1'] = DefinisiSewaanUmum::PROGRAMME_CATEGORY;
                        }
                    }
                    $row = JanaButiranProgram::inherit($row,$linked,$definition,$existing?->program_grade === null ? null : (int)$existing->program_grade);
                    $rowPrograms[$i] = $linked->id;
                }
                if ($definition instanceof DefinisiSewaanUmum && $definition->preservesPrice($existing?->data_sumber, $row)) {
                    $preservedRentalPrices[$i] = $existing->data_sumber;
                }
                if ($definition instanceof DefinisiMystep && $definition->preservesMonths($existing?->data_sumber, $row)) {
                    $preservedMystepMonths[$i] = $existing->data_sumber;
                }
            }
            unset($row);
            $rows = match (true) {
                $definition instanceof DefinisiSewaanUmum => $definition->validate($data['rekod'], $preservedRentalPrices),
                $definition instanceof DefinisiMystep => $definition->validate($data['rekod'], $preservedMystepMonths),
                default => $definition->validate($data['rekod']),
            };
            $ids=array_map('intval',array_column($rows,'butiran_id'));
            abort_if(array_intersect($ids,array_map('intval',array_column($data['padam'],'butiran_id'))),422);
            // Exact role/OS/Fasa checks also apply to an empty or no-op request.
            $this->guard->authorise($actor,Peranan::PenyediaAnggaran,$bid->kitaran_id,$bid->ptj_id,
                $bid->aktiviti_kewangan_id,$estimate->rujukan_os_id,$data['reason'] ?? null);
            $conflicts = [];
            foreach (array_merge($rows,$data['padam']) as $row) {
                if (!isset($row['butiran_id'])) { continue; }
                $existing=$estimate->butiran()->whereKey($row['butiran_id'])->lockForUpdate()->first();
                if (!$existing) $safe->unavailable($ticket, $row['butiran_id']);
                abort_if($program && $existing->program_aktiviti_id !== $program->id,404);
                $this->guard->authorise($actor,Peranan::PenyediaAnggaran,$bid->kitaran_id,$bid->ptj_id,
                    $bid->aktiviti_kewangan_id,$estimate->rujukan_os_id,$data['reason'] ?? null,$existing->tempat_bertugas_id);
                abort_unless($definition->readable($existing->data_sumber),409,'Rekod asal memerlukan penyesuaian; tiada perubahan disimpan.');
                if ($existing->program_aktiviti_id) {
                    $linked = $bid->programAktiviti()->whereKey($existing->program_aktiviti_id)->lockForUpdate()->firstOrFail();
                    $safe->programme($ticket, $linked);
                }
                if ($ticket !== null && $existing->semakan !== (int) ($row['semakan_butiran'] ?? -1)) {
                    $current = $definition->project($existing->data_sumber);
                    // Only the authorised source's visible inputs are returned. Do not expose
                    // raw source envelopes, other rows, derived outputs or hidden metadata.
                    $fields = array_column(array_filter($definition->displayColumns(), fn ($c) =>
                        $c['type'] !== 'output' && ! ($c['hidden'] ?? false)), 'key');
                    if (isset($current['komponen'])) $fields[] = 'komponen';
                    $conflicts[] = ['butiran_id' => $existing->id, 'semakan_butiran' => $existing->semakan,
                        'tempat_bertugas_id' => $existing->tempat_bertugas_id, 'tempat_bertugas' => $existing->tempatBertugas->nama,
                        'saved' => array_intersect_key($current, array_flip($fields))];
                }
            }
            if ($conflicts) throw new DrafKonflik('Butiran yang sama telah berubah. Perubahan anda belum disimpan.', $conflicts);
            $save=[];
            foreach($rows as $i => $row) {
                $source = match (true) {
                    $definition instanceof DefinisiSewaanUmum => $definition->source($row, $preservedRentalPrices[$i] ?? null),
                    $definition instanceof DefinisiMystep => $definition->source($row, $preservedMystepMonths[$i] ?? null),
                    default => $definition->source($row),
                };
                $entry=['tempat_bertugas_id'=>$row['tempat_bertugas_id'],'data_sumber'=>$source];
                if(isset($row['butiran_id'])) {
                    $entry['butiran_id']=$row['butiran_id'];
                    $entry['semakan_butiran']=$row['semakan_butiran'] ?? -1;
                } else {
                    abort_if(isset($row['semakan_butiran']),422);
                    if(!$definition->hasInput($row) && !isset($rowPrograms[$i])) { continue; }
                }
                if ($program) {
                    abort_unless((int)$entry['tempat_bertugas_id'] === $program->tempat_bertugas_id,422);
                    $entry['program_aktiviti_id'] = $program->id;
                }
                if (isset($rowPrograms[$i])) $entry['program_aktiviti_id']=$rowPrograms[$i];
                $save[]=$entry;
            }
            if($save) { $this->drafts->simpanBanyak($estimateId,['semakan_bidaan'=>$bid->semakan,
                'semakan_anggaran'=>$estimate->semakan,'reason'=>$data['reason'] ?? null,'rekod'=>$save]); }
            foreach($data['padam'] as $row) {
                $this->drafts->padam($estimateId,(int)$row['butiran_id'],['semakan_bidaan'=>$bid->fresh()->semakan,
                    'semakan_anggaran'=>$estimate->fresh()->semakan,'semakan_butiran'=>$row['semakan_butiran'],'reason'=>$data['reason'] ?? null,...array_intersect_key($row,array_flip(['sahkan_meter','semakan_meter']))]);
            }
            $safe->complete($scope, $receiptData);
        });
    }
}
