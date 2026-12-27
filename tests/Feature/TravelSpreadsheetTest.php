<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\AktivitiKewangan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\Fasa;
use App\Models\Kitaran;
use App\Models\PemetaanOs;
use App\Models\Ptj;
use App\Models\RekodAudit;
use App\Models\RujukanOs;
use App\Models\TetapanAksesPtj;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TravelSpreadsheetTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;
    private Ptj $owner;
    private Ptj $other;
    private AktivitiKewangan $activity;
    private Kitaran $cycle;
    private Fasa $phase;
    private RujukanOs $os;
    private RujukanOs $unconfigured;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2028-05-15 12:00:00', 'Asia/Kuala_Lumpur'));
        $this->owner = Ptj::create(['kod_ptj' => 'WORK-001', 'nama' => 'JPNT', 'kategori' => 'JPNT']);
        $this->other = Ptj::create(['kod_ptj' => 'WORK-002', 'nama' => 'PPD Kuala Nerus', 'kategori' => 'PPD']);
        $this->activity = AktivitiKewangan::create(['nama' => 'Pengurusan Pentadbiran Negeri', 'singkatan' => 'PPN']);
        $this->cycle = Kitaran::create(['tahun' => 2028]);
        $this->phase = Fasa::forceCreate(['kitaran_id' => $this->cycle->id, 'tahun_kitaran' => 2028,
            'jenis' => 'bidaan_awal', 'tarikh_mula' => '2028-05-01', 'tarikh_tamat' => '2028-05-31',
            'jenis_skop' => 'global', 'dibuka' => true, 'pernah_dibuka' => true]);
        $this->phase->skop()->create(['jenis_skop' => 'global']);
        $this->os = RujukanOs::create(['kod_objek' => '21000', 'butiran_perbelanjaan' => 'Perjalanan Sara Hidup (Umum)']);
        $this->unconfigured = RujukanOs::create(['kod_objek' => '15000', 'butiran_perbelanjaan' => 'Faedah-faedah Kewangan Yang Lain']);
        $code=\App\Models\KodAktiviti::create(['aktiviti_kewangan_id'=>$this->activity->id,'kod_aktiviti'=>'010801']);
        foreach ([$this->os, $this->unconfigured] as $os) {
            PemetaanOs::create(['aktiviti_kewangan_id' => $this->activity->id, 'rujukan_os_id' => $os->id,
                'kod_aktiviti_id'=>$code->id,'singkatan_sumber' => 'PPN', 'butiran_asal' => $os->butiran_perbelanjaan, 'status_sumber' => 'Aktif']);
        }
        foreach ([null, $this->os->id] as $osId) {
            TetapanAksesPtj::create(['kategori_ptj' => 'JPNT', 'aktiviti_kewangan_id' => $this->activity->id,
                'rujukan_os_id' => $osId, 'dibenarkan' => true]);
        }
        $this->operator = User::factory()->create(['name' => 'Penyedia Anggaran']);
        $this->operator->forceFill(['is_active' => true, 'ptj_id' => $this->owner->id, 'google_subject' => 'workspace-fixture'])->save();
        $this->workspaceRole(Peranan::PenyediaBidaan);
        $this->workspaceRole(Peranan::PenyediaAnggaran);
        $this->actingAs($this->operator)->withSession(['abm_access_revision' => $this->operator->fresh()->access_revision,
            'abm_authenticated_at' => now()->timestamp, 'abm_last_activity' => now()->timestamp]);
    }

    private function workspaceRole(Peranan $role): void
    {
        $scope = ['peranan' => $role];
        if (in_array($role, [Peranan::PenyediaBidaan, Peranan::PenyediaAnggaran], true)) {
            $scope += ['ptj_id' => $this->owner->id, 'aktiviti_kewangan_id' => $this->activity->id];
        } elseif (in_array($role, [Peranan::KetuaBidaan, Peranan::PenyeliaBidaan], true)) {
            $scope['aktiviti_kewangan_id'] = $this->activity->id;
        } elseif ($role === Peranan::PemantauBidaan) {
            $scope['ptj_id'] = $this->owner->id;
        }
        $this->operator->penugasanPeranan()->create($scope);
    }

    private function workspaceIndex(): string
    {
        return route('bids.index', ['kitaran_id' => $this->cycle->id, 'ptj_id' => $this->owner->id]);
    }

    private function workspaceActivateUrl(): string
    {
        return route('bids.activate', [$this->cycle->id, $this->owner->id, $this->activity->id]);
    }

    private function workspaceBid(): Bidaan
    {
        return Bidaan::forceCreate(['kitaran_id' => $this->cycle->id, 'ptj_id' => $this->owner->id,
            'aktiviti_kewangan_id' => $this->activity->id, 'diaktifkan' => true, 'semakan' => 1])->fresh();
    }

    private function workspaceCapture(string $name, $response): void
    {
        if (getenv('ABM_UI_CAPTURE') !== '1') { return; }
        $directory = storage_path('app/ui-qa');
        if (! is_dir($directory)) { mkdir($directory, 0775, true); }
        // Static browser fixtures run on the real clock, not this test's future Kitaran clock.
        $html = preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time() + 3600).'"', $response->getContent());
        file_put_contents($directory.'/'.$name.'.html',
            str_replace(['http://localhost', 'http://127.0.0.1:3000'], 'http://127.0.0.1:4173', $html));
        foreach (['abm.css', 'abm.js'] as $asset) { copy(public_path($asset), $directory.'/'.$asset); }
    }

    private function gridContext(): array
    {
        $bid=$this->workspaceBid();
        $estimate=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$bid->ptj_id,'rujukan_os_id'=>$this->os->id,'diaktifkan'=>true,'semakan'=>1]);
        $place=\App\Models\TempatBertugas::create(['ptj_id'=>$bid->ptj_id,'nama'=>'Sektor Pembangunan Murid','jenis'=>'sektor']);
        $this->operator->forceFill(['tempat_bertugas_id'=>$place->id])->save();
        $this->withCookie(session()->getName(),session()->getId());
        return [$bid,$estimate,$place];
    }
    private function gridUrl(Bidaan $bid,Anggaran $estimate): string { return route('estimates.editor',[$bid->id,$estimate->id]); }
    private function payload(Bidaan $bid,Anggaran $estimate,array $rows,array $deleted=[]): array
    {
        return ['semakan_bidaan'=>$bid->fresh()->semakan,'semakan_anggaran'=>$estimate->fresh()->semakan,'rekod'=>$rows,'padam'=>$deleted];
    }
    private function row($place,array $extra=[]): array
    {
        return array_replace(['tempat_bertugas_id'=>$place->id,'tujuan'=>'Urusan rasmi','nama'=>'AHMAD UJIAN','jawatan'=>'JURUTERA','gred'=>'J9','tarikh_mula'=>'2028-02-01','tarikh_tamat'=>'2028-02-29','kategori1'=>\App\Services\DefinisiPerjalanan::MEALS,'kategori2'=>null,'lokasi'=>'Semenanjung','kadar'=>null,'jarak'=>null,'bil_hari'=>'3','kekerapan'=>'2','bil_bulan'=>'12'],$extra);
    }
    private function claimRow($place,string $category,?string $component=null,array $extra=[]): array
    {
        $r=['kategori1'=>$category,'kategori2'=>$component,'lokasi'=>'Semenanjung/ Sabah/ Sarawak/ WP Labuan','bil_hari'=>null,'kadar'=>'180.12345','jarak'=>null];
        if($category===\App\Services\DefinisiPerjalanan::HOTEL)$r=array_replace($r,['lokasi'=>'Semenanjung','bil_hari'=>'2','kadar'=>null]);
        if($component===\App\Services\DefinisiPerjalanan::VEHICLE)$r=array_replace($r,['jarak'=>'150','kadar'=>null]);
        return $this->row($place,array_replace($r,$extra));
    }
    private function legacyRow(Bidaan $bid, Anggaran $estimate, array $row): \App\Models\ButiranAnggaran
    {
        $definition = new \App\Services\DefinisiPerjalanan(2028);
        return \App\Models\ButiranAnggaran::forceCreate(['anggaran_id'=>$estimate->id,'ptj_id'=>$bid->ptj_id,
            'tempat_bertugas_id'=>$row['tempat_bertugas_id'],'semakan'=>1,'data_sumber'=>$definition->source($definition->validate([$row])[0])]);
    }

    private function programme(Bidaan $bid, $place): \App\Models\ProgramAktiviti
    {
        $this->seed(\Database\Seeders\RpmReferenceSeeder::class);
        $teras = \App\Models\TerasStrategik::firstOrFail();
        $strategy = $teras->strategi()->firstOrFail();
        $program = \App\Models\ProgramAktiviti::forceCreate([
            'nama' => 'Mesyuarat UAT', 'jenis' => 'Umum', 'kategori' => 'Mesyuarat', 'bidaan_id' => $bid->id, 'tempat_bertugas_id' => $place->id,
            'ptj_id' => $bid->ptj_id, 'kitaran_id' => $bid->kitaran_id, 'tahun_kitaran' => 2028,
            'created_by' => $this->operator->id, 'teras_strategik_id' => $teras->id, 'strategi_id' => $strategy->id,
            'prakarsa_id' => $strategy->prakarsa()->firstOrFail()->id, 'os_terpilih' => [$this->os->id],
            'tarikh_mula' => '2028-04-30', 'tarikh_tamat' => '2028-05-02',
        ]);
        foreach ([
            ['jemputan', 'Jemputan — Pegawai', 9, 23, 1],
            ['jemputan', 'Jemputan — Pegawai', 9, 17, 2],
            ['jemputan', 'Urus Setia — Pegawai', 10, 2, 3],
            ['peserta', 'Pegawai', 9, 3, 1],
        ] as [$group, $category, $grade, $count, $order]) {
            $program->bilangan()->forceCreate([
                'kumpulan' => $group, 'kategori' => $category, 'turutan' => $order,
                'klasifikasi' => $grade, 'bilangan' => $count,
            ]);
        }

        return $program;
    }

    private function programmeClaim(Bidaan $bid, Anggaran $estimate, array $extra = []): array
    {
        return array_replace([
            'tindakan' => 'simpan', 'semakan_bidaan' => $bid->fresh()->semakan,
            'semakan_anggaran' => $estimate->fresh()->semakan,
            'claim' => [
                'group' => 'jemputan|Jemputan — Pegawai|9', 'claim' => 'Makanan dan Minuman|',
                'lokasi' => 'Semenanjung', 'eligible' => 10,
            ],
        ], $extra);
    }

    public function test_group_claims_use_section_d_and_exact_formulas_without_month_multipliers(): void
    {
        [$bid, $estimate, $place] = $this->gridContext();
        $program = $this->programme($bid, $place);
        $definition = new \App\Services\DefinisiPerjalanan(2028);
        app(\App\Services\JanaButiranProgram::class)->sync($bid, $program, null);
        $this->assertSame(0, $estimate->butiran()->count());

        $url = route('estimates.program-category', [$bid->id, $estimate->id, 'program' => $program->id]);
        $editor = $this->gridUrl($bid, $estimate).'?program='.$program->id;
        $empty = $this->get($editor)->assertOk()
            ->assertSee('Jemputan — Pegawai · Gred 9 · 40 orang')->assertSee('Peserta — Pegawai');
        $choices = collect($empty->viewData('choices'));
        $this->assertCount(7, $choices);
        $this->assertSame(4, $choices->where('category','Tambang Pengangkutan Awam')->count());
        $this->assertSame(0, $choices->where('category','Belanja Pelbagai')->count());
        $this->assertSame(0, $choices->filter(fn($choice)=>str_contains($choice['label'],'Tambang Gantian'))->count());
        $this->gridCapture('travel-empty', $empty);
        $this->post($url, $this->programmeClaim($bid, $estimate))->assertSessionHasNoErrors()->assertRedirect($editor);
        $meal = $estimate->butiran()->sole();
        $this->assertSame(40, $meal->data_sumber->headcount);
        $this->assertSame('1350', $definition->preview($meal->data_sumber));
        $summaryView = $this->get(route('estimates.show', [$bid->id,$estimate->id]))->assertOk()->assertSee('Kategori Tuntutan');
        $summary = $summaryView->viewData('expenseSummary');
        $this->assertSame('Elaun Makan',$summary['rows'][0]['first']);
        $this->assertSame('1350',$summary['total']);
        $this->workspaceCapture('rumusan-perjalanan',$summaryView);

        $this->assertObjectNotHasProperty('nama', $meal->data_sumber);
        $this->assertObjectNotHasProperty('jawatan', $meal->data_sumber);
        $this->assertObjectNotHasProperty('bil_bulan', $meal->data_sumber);
        $this->assertObjectNotHasProperty('kekerapan', $meal->data_sumber);

        $group = $meal->data_sumber->group;
        $copy = $this->get($editor.'&salin='.$meal->id)->assertOk()->assertSee('Salin untuk Tuntutan Lain');
        $this->assertNotContains($meal->data_sumber->claim, $copy->viewData('editableChoices')[$group]);
        $this->assertContains($meal->data_sumber->claim, $copy->viewData('editableChoices')['peserta|Pegawai|9']);
        $this->gridCapture('travel-copy', $copy);
        $cases = [
            ['Penginapan|', 'Semenanjung', ['eligible' => 2], '880'],
            [$definition::COMBINED.'|'.$definition::VEHICLE, 'Semenanjung/ Sabah/ Sarawak/ WP Labuan', ['jarak' => '150'], '6000'],
            [$definition::COMBINED.'|'.$definition::TAXI, 'Semenanjung/ Sabah/ Sarawak/ WP Labuan', ['eligible' => 2, 'kadar' => '180.12345'], '360.2469'],
            ['Bayaran Tambang Kereta Api|', 'Semenanjung/ Sabah/ Sarawak/ WP Labuan', ['eligible' => 2, 'kadar' => '180.12345'], '360.2469'],
            ['Bayaran Tambang Kapal/ Bot|', 'Semenanjung/ Sabah/ Sarawak/ WP Labuan', ['eligible' => 2, 'kadar' => '180.12345'], '360.2469'],
            ['Bayaran Kapal Terbang|', 'Semenanjung/ Sabah/ Sarawak/ WP Labuan', ['eligible' => 2, 'kadar' => '180.12345'], '360.2469'],
        ];
        foreach ($cases as [$claim, $location, $factors, $amount]) {
            $this->post($url, $this->programmeClaim($bid, $estimate, ['claim' => [
                'group' => 'jemputan|Jemputan — Pegawai|9', 'claim' => $claim, 'lokasi' => $location,
            ] + $factors]))->assertSessionHasNoErrors()->assertRedirect($editor);
            $this->assertSame($amount, $definition->preview($estimate->butiran()->latest('id')->firstOrFail()->data_sumber));
        }
        $sharedSummary = $this->get(route('estimates.show',[$bid->id,$estimate->id]))->assertOk()->viewData('expenseSummary');
        $this->assertSame('9670.9876',$sharedSummary['total']);
        $this->assertSame([
            'Bayaran Sewa Penginapan'=>'880',
            'Elaun Makan'=>'1350',
            'Elaun Perjalanan Kenderaan'=>'6000',
            'Tambang Pengangkutan Awam'=>'1440.9876',
        ],array_column($sharedSummary['rows'],'amount','first'));
        $this->assertSame(4,collect($sharedSummary['rows'])->firstWhere('first','Tambang Pengangkutan Awam')['count']);
        $hotel = $estimate->butiran()->where('data_sumber->claim', 'Penginapan|')->sole();
        $this->post($url, $this->programmeClaim($bid, $estimate, [
            'butiran_id' => $hotel->id, 'semakan_butiran' => $hotel->semakan, 'claim' => [
                'group' => 'jemputan|Jemputan — Pegawai|9', 'claim' => 'Penginapan|', 'lokasi' => 'Semenanjung',
                'eligible' => 2, 'quantity' => '1',
            ],
        ]))->assertSessionHasNoErrors();
        $program->forceFill(['tarikh_tamat' => '2028-05-03'])->save();
        app(\App\Services\JanaButiranProgram::class)->sync($bid->fresh(), $program->fresh(), null);
        $this->assertSame('440', $definition->preview($hotel->fresh()->data_sumber));
        $this->assertSame('1800', $definition->preview($meal->fresh()->data_sumber));
        $full = $this->get($editor)->assertOk()->assertSee('<dt>Bilangan Malam</dt><dd>1</dd>', false)
            ->assertDontSee('Salin Tuntutan')->assertSee('Semua tuntutan telah ditambah');
        $this->assertSame([], $full->viewData('available')[$group]);
        $this->gridCapture('travel-programme', $full);
        $edit = $this->get($editor.'&pinda='.$meal->id)->assertOk();
        $this->assertSame([$meal->data_sumber->claim], $edit->viewData('editableChoices')[$group]);
        $this->gridCapture('travel-edit', $edit);
        $offPage = $this->get($editor.'&page=2')->assertOk();
        $this->assertSame([], $offPage->viewData('available')[$group]);
        $this->gridCapture('travel-filtered-empty', $offPage->assertSee('Tiada butiran tuntutan.'));
        $this->gridCapture('program-travel-budget', $this->get(route('programs.edit', [$bid->id, $program->id]))
            ->assertOk()->assertSee('Buka OS21000 Perjalanan Sara Hidup (Umum)'));

        $program->bilangan()->where('kategori', '<>', 'Jemputan — Pegawai')->delete();
        $this->get($editor)->assertOk()->assertSee('Semua tuntutan bagi setiap kumpulan telah ditambah.')
            ->assertDontSee('data-travel-claim', false)->assertSee('Pinda')->assertSee('Padam');
        $this->get($editor.'&pinda='.$meal->id)->assertOk()->assertSee('data-travel-claim', false);

        $this->phase->forceFill(['dibuka' => false])->save();
        $this->gridCapture('travel-readonly', $this->get($editor)->assertOk()
            ->assertSee('Paparan sahaja')->assertDontSee('data-travel-claim', false));
        $this->workspaceRole(Peranan::Superadmin);
        $this->withSession(['abm_access_revision' => $this->operator->fresh()->access_revision]);
        $this->gridCapture('travel-override', $this->get($editor)->assertOk()
            ->assertSee('Pintasan Superadmin · Padam tuntutan · Alasan wajib'));
        $this->from($editor)->post($url, [
            'tindakan' => 'padam', 'butiran_id' => $meal->id, 'semakan_butiran' => $meal->semakan,
            'semakan_bidaan' => $bid->fresh()->semakan, 'semakan_anggaran' => $estimate->fresh()->semakan,
        ])->assertSessionHasErrors('reason');
        $this->gridCapture('travel-override-error', $this->get($editor)->assertOk()->assertSee('Alasan sah diperlukan'));
        $this->assertNotNull($meal->fresh());
    }

    public function test_all_groups_saves_only_missing_claims_with_their_own_counts_and_rates(): void
    {
        [$bid, $estimate, $place] = $this->gridContext();
        $program = $this->programme($bid, $place);
        $definition = new \App\Services\DefinisiPerjalanan(2028);
        $url = route('estimates.program-category', [$bid->id, $estimate->id, 'program' => $program->id]);
        $editor = $this->gridUrl($bid, $estimate).'?program='.$program->id;
        $this->postJson($url, $this->programmeClaim($bid, $estimate))->assertRedirect($editor);
        $existing = $estimate->butiran()->sole();
        $this->gridCapture('travel-bulk', $this->get($editor)->assertOk()->assertSee('Semua Kumpulan'));
        $this->get($editor.'&pinda='.$existing->id)->assertOk()->assertDontSee('value="semua"', false);

        $meal = ['group' => 'semua', 'claim' => 'Makanan dan Minuman|', 'lokasi' => 'Semenanjung'];
        $payload = $this->programmeClaim($bid, $estimate, ['claim' => $meal]);
        $this->postJson($url, $payload)->assertRedirect($editor);
        $meals = $estimate->butiran()->get()->keyBy(fn ($row) => $row->data_sumber->group);
        $this->assertCount(3, $meals);
        $this->assertEquals($existing->data_sumber, $existing->fresh()->data_sumber);
        foreach (['peserta|Pegawai|9' => 3, 'jemputan|Urus Setia — Pegawai|10' => 2] as $key => $count) {
            $source = $meals[$key]->data_sumber;
            $this->assertSame($count, $source->eligible);
            $rate = app(\App\Services\TuntutanPerjalananBerkumpulan::class)->rate($source, $definition)['value'];
            $this->assertSame((float) $rate * $count * 3, (float) $definition->preview($source));
        }
        $this->postJson($url, $payload)->assertConflict();
        $this->postJson($url, $this->programmeClaim($bid, $estimate, ['claim' => $meal]))
            ->assertUnprocessable()->assertJsonValidationErrors('claim.group');

        $fare = [
            'group' => 'semua', 'claim' => 'Bayaran Kapal Terbang|', 'lokasi' => 'Semenanjung/ Sabah/ Sarawak/ WP Labuan',
            'group_rates' => ['peserta|Pegawai|9' => '100.01', 'jemputan|Urus Setia — Pegawai|10' => '200', 'jemputan|Jemputan — Pegawai|9' => '300'],
        ];
        $invalid = $fare;
        $invalid['group_rates']['jemputan|Jemputan — Pegawai|9'] = 'tidak sah';
        $this->postJson($url, $this->programmeClaim($bid, $estimate, ['claim' => $invalid]))->assertUnprocessable();
        $this->assertSame(3, $estimate->butiran()->count());
        $this->postJson($url, $this->programmeClaim($bid, $estimate, ['claim' => $fare]))->assertRedirect($editor);
        $fares = $estimate->butiran()->where('data_sumber->claim', $fare['claim'])->get()->keyBy(fn ($row) => $row->data_sumber->group);
        $this->assertCount(3, $fares);
        foreach (['peserta|Pegawai|9' => '300.03', 'jemputan|Urus Setia — Pegawai|10' => '400', 'jemputan|Jemputan — Pegawai|9' => '12000'] as $key => $amount) {
            $this->assertSame($amount, $definition->preview($fares[$key]->data_sumber));
        }
    }

    public function test_group_duplicate_stale_and_invalid_writes_are_rejected(): void
    {
        [$bid, $estimate, $place] = $this->gridContext();
        $program = $this->programme($bid, $place);
        $url = route('estimates.program-category', [$bid->id, $estimate->id, 'program' => $program->id]);

        $payload = $this->programmeClaim($bid, $estimate);
        $this->postJson($url, $payload)->assertRedirect();
        $this->postJson($url, $payload)->assertConflict();
        $this->postJson($url, $this->programmeClaim($bid, $estimate))->assertUnprocessable()->assertJsonValidationErrors('claim.claim');

        foreach ([
            ['eligible' => 41], ['eligible' => -1], ['group' => 'not-a-section-d-group'],
            ['claim' => 'Tambang Gantian|'], ['lokasi' => 'Invalid'], ['kadar' => '99'],
            ['vehicles' => 1], ['jarak' => '10'], ['kekerapan' => '12'], ['bil_bulan' => '2'], ['nama' => 'AHMAD'],
        ] as $change) {
            $fresh = $this->programmeClaim($bid, $estimate);
            $fresh['claim'] = array_replace($fresh['claim'], $change);
            $this->postJson($url, $fresh)->assertUnprocessable();
        }

        $other = $this->programmeClaim($bid, $estimate);
        $other['claim']['group'] = 'peserta|Pegawai|9';
        $other['claim']['eligible'] = 3;
        $this->postJson($url, $other)->assertRedirect();
        $second = $estimate->butiran()->latest('id')->firstOrFail();
        $this->postJson($url, $this->programmeClaim($bid, $estimate, [
            'butiran_id' => $second->id, 'semakan_butiran' => $second->semakan,
        ]))->assertUnprocessable()->assertJsonValidationErrors('claim.claim');
        $this->assertSame(2, $estimate->butiran()->count());

        $delete = $this->programmeClaim($bid, $estimate, [
            'butiran_id' => $second->id, 'semakan_butiran' => $second->semakan, 'tindakan' => 'padam',
        ]);
        unset($delete['claim']);
        $this->postJson($url, $delete)->assertRedirect();
        $this->assertSame(1, $estimate->butiran()->count());
        $available = $this->get($this->gridUrl($bid, $estimate).'?program='.$program->id)->assertOk()->viewData('available');
        $this->assertContains('Makanan dan Minuman|', $available['peserta|Pegawai|9']);
        $this->assertNotContains('Makanan dan Minuman|', $available['jemputan|Jemputan — Pegawai|9']);
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['Umum'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['Sukan'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['Kokurikulum'])]
    public function test_mileage_uses_live_section_d_count_and_replaces_older_vehicle_drafts(string $variant): void
    {
        if ($variant !== 'Umum') {
            $label = 'Perjalanan Sara Hidup ('.$variant.')';
            $this->os->forceFill(['butiran_perbelanjaan' => $label])->save();
            $mapping = $this->os->pemetaan()->sole();
            $mapping->forceFill(['butiran_asal' => $label])->save();
            \App\Models\KodAktiviti::findOrFail($mapping->kod_aktiviti_id)->forceFill(['kod_aktiviti' => '010803'])->save();
        }
        [$bid, $estimate, $place] = $this->gridContext();
        $program = $this->programme($bid, $place);
        $program->forceFill(['jenis' => $variant])->save();
        $definition = new \App\Services\DefinisiPerjalanan(2028);
        $url = route('estimates.program-category', [$bid->id, $estimate->id, 'program' => $program->id]);
        $claim = [
            'group' => 'jemputan|Jemputan — Pegawai|9',
            'claim' => $definition::COMBINED.'|'.$definition::VEHICLE,
            'lokasi' => 'Semenanjung/ Sabah/ Sarawak/ WP Labuan', 'jarak' => '150',
        ];
        $extra = fn (array $fields) => $this->programmeClaim($bid, $estimate, ['claim' => $fields]);
        $this->postJson($url, $extra($claim + ['vehicles' => 2]))->assertUnprocessable();
        $this->postJson($url, $extra(array_replace($claim, ['eligible' => 41])))->assertUnprocessable();
        $this->postJson($url, $extra($claim + ['eligible' => 3]))->assertUnprocessable()->assertJsonValidationErrors('claim.eligible');
        $this->postJson($url, $extra($claim))->assertRedirect();

        $row = $estimate->butiran()->sole();
        $previous = $row->data_sumber;
        $this->assertSame(40, $previous->eligible);
        $this->assertSame('6000', $definition->preview($previous));
        unset($previous->automatic);
        $previous->eligible = null;
        $previous->vehicles = 2;
        $row->forceFill(['data_sumber' => $previous])->save();
        app(\App\Services\JanaButiranProgram::class)->sync($bid->fresh(), $program->fresh(), null);
        $this->assertNull($row->fresh()->data_sumber->vehicles);
        $this->assertSame(40, $row->fresh()->data_sumber->eligible);
        $response = $this->get($this->gridUrl($bid, $estimate).'?program='.$program->id)
            ->assertOk()->assertSeeTextInOrder(['Bilangan Peserta Layak', '40 (Seksyen D)']);
        $labels = array_column($response->viewData('choices'), 'label');
        $this->assertEqualsCanonicalizing([
            'Elaun Makan', 'Bayaran Sewa Penginapan', 'Tambang Pengangkutan Awam (Kereta Api)',
            'Tambang Pengangkutan Awam (Bas/ Teksi)', 'Tambang Pengangkutan Awam (Kapal/ Bot)',
            'Tambang Pengangkutan Awam (Kapal Terbang)', 'Elaun Perjalanan Kenderaan',
        ], $labels);
        $this->gridCapture('travel-labels-'.strtolower($variant), $response);

        $program->bilangan()->where('bilangan', 23)->update(['bilangan' => 4]);
        app(\App\Services\JanaButiranProgram::class)->sync($bid->fresh(), $program->fresh(), null);
        $this->assertSame(21, $row->fresh()->data_sumber->eligible);
        $this->assertSame('3150', $definition->preview($row->fresh()->data_sumber));
        $this->get($this->gridUrl($bid, $estimate).'?program='.$program->id.'&pinda='.$row->id)
            ->assertOk()->assertSeeTextInOrder(['Bilangan Peserta Layak', '21 (Seksyen D)'])->assertSee('3,150.00');
        $claim['group'] = 'peserta|Pegawai|9';
        $this->postJson($url, $extra($claim) + [
            'butiran_id' => $row->id, 'semakan_butiran' => $row->fresh()->semakan,
        ])->assertRedirect();
        $this->assertNull($row->fresh()->data_sumber->vehicles);
        $this->assertSame('450', $definition->preview($row->fresh()->data_sumber));
    }

    public function test_automatic_counts_follow_section_d_and_smaller_entitlements_stay_fixed(): void
    {
        [$bid, $estimate, $place] = $this->gridContext();
        $program = $this->programme($bid, $place);
        $url = route('estimates.program-category', [$bid->id, $estimate->id, 'program' => $program->id]);
        foreach (['Makanan dan Minuman|' => null, 'Penginapan|' => 2, 'Bayaran Kapal Terbang|' => 0] as $claim => $count) {
            $data = $this->programmeClaim($bid, $estimate);
            $data['claim']['claim'] = $claim;
            $data['claim']['eligible'] = $count;
            if ($count === 0) {
                $data['claim']['lokasi'] = 'Semenanjung/ Sabah/ Sarawak/ WP Labuan';
                $data['claim']['kadar'] = '120';
            }
            $this->postJson($url, $data)->assertRedirect();
        }
        $counts = fn () => $estimate->butiran()->orderBy('id')->get()->pluck('data_sumber.eligible')->all();
        $this->assertSame([40, 2, 0], $counts());
        $program->bilangan()->where('bilangan', 17)->update(['bilangan' => 19]);
        app(\App\Services\JanaButiranProgram::class)->sync($bid->fresh(), $program->fresh(), null);
        $this->assertSame([42, 2, 0], $counts());
    }

    public function test_database_unique_slot_defends_the_group_claim_identity(): void
    {
        [$bid, $estimate, $place] = $this->gridContext();
        $program = $this->programme($bid, $place);
        $url = route('estimates.program-category', [$bid->id, $estimate->id, 'program' => $program->id]);
        $this->postJson($url, $this->programmeClaim($bid, $estimate))->assertRedirect();
        $row = $estimate->butiran()->sole();

        try {
            DB::transaction(fn () => $row->replicate()->save());
            $this->fail('A second claim for the same slot must violate the unique constraint.');
        } catch (\Illuminate\Database\QueryException $error) {
            $this->assertSame('23505', $error->errorInfo[0]);
            $this->assertStringContainsString('program_generated_slot_unique', $error->getMessage());
        }
        $this->assertSame(1, $estimate->butiran()->count());
    }

    private function gridCapture(string $name,$response): void
    {
        $this->workspaceCapture($name,$response);
        if(getenv('ABM_UI_CAPTURE')==='1')foreach(['abm-money.js','anggaran-grid.css','anggaran-grid.js','programs.css','programs.js','tuntutan-perjalanan.js'] as $asset)copy(public_path($asset),storage_path('app/ui-qa/'.$asset));
    }
    public function test_original_83_rows_shared_rate_matching_and_no_special_c_guess(): void
    {
        [$bid,$estimate,$place]=$this->gridContext();$d=new \App\Services\DefinisiPerjalanan(2028);$rows=$d->rateRows();$this->assertCount(83,$rows);$this->assertCount(6,$d->references());$this->assertCount(5,array_filter($rows,fn($r)=>$r[0]==='C'));$this->assertCount(3,array_filter($rows,fn($r)=>$r[3]===''));
        $jobs=app(\App\Services\RujukanJawatan::class)->grades();$mapped=0;
        foreach($rows as $r){if($r[0]==='C')continue;$chosen=null;foreach($jobs as $job=>$grades)foreach($grades as $grade){if($r[0]===''||($grade!=='VU7'&&preg_match('/^[A-Z]+([1-9]|1[0-5])$/D',$grade,$m)&&$m[1]===$r[0])){$chosen=[$job,$grade];break 2;}}
            if(!$chosen){$this->assertContains($r[0],['11','15']);continue;}
            $x=$this->claimRow($place,$r[1],$r[1]===$d::COMBINED?$d::VEHICLE:null,['jawatan'=>$chosen[0],'gred'=>$chosen[1],'lokasi'=>$r[2],'kadar'=>$r[3]===''?'10':null,'bil_hari'=>in_array($r[1],[$d::MEALS,$d::HOTEL],true)?'2':null]);$ref=$d->rowReference($x);$this->assertTrue($ref['matched']);$this->assertSame($r[3]===''?null:$r[3],$ref['kadar']);$this->assertTrue($d->readable($d->source($d->validate([$x])[0])));$mapped++;
        }$this->assertGreaterThan(60,$mapped);
        $s=$d->source($this->row($place,['jawatan'=>'PENGARAH PENDIDIKAN NEGERI','gred'=>'VU7']));$this->assertNull($d->preview($s));$this->assertFalse($d->rowReference(get_object_vars($s))['matched']);
        foreach($jobs as $job=>$grades)foreach($grades as $grade){$x=$this->row($place,['jawatan'=>$job,'gred'=>$grade]);$ref=$d->rowReference($x);$this->assertSame($grade!=='VU7',$ref['matched']);}
    }
    public function test_seven_component_formulas_and_exact_manual_fare_precision(): void
    {
        [$bid,$estimate,$place]=$this->gridContext();$d=new \App\Services\DefinisiPerjalanan(2028);
        $cases=[[$this->row($place),'3240'],[$this->claimRow($place,$d::HOTEL),'10560'],[$this->claimRow($place,$d::COMBINED,$d::VEHICLE),'3600']];
        foreach([$d::TAXI,'Bayaran Tambang Kereta Api','Bayaran Tambang Kapal/ Bot','Bayaran Kapal Terbang'] as $c)$cases[]=[$this->claimRow($place,$c===$d::TAXI?$d::COMBINED:$c,$c===$d::TAXI?$c:null),'4322.9628'];
        foreach($cases as [$x,$amount]){$ref=$d->rowReference($x);if(!$ref['days'])$this->assertSame('',$ref['quantity_help']);$s=$d->source($d->validate([$x])[0]);$this->assertSame($amount,$d->preview($s));$this->assertTrue($d->readable($s));}
        $this->assertSame('4680',$d->preview($d->source($this->row($place,['lokasi'=>'Sabah/ Sarawak/ WP Labuan']))));
        $this->assertSame('12000',$d->preview($d->source($this->claimRow($place,$d::HOTEL,null,['lokasi'=>'Sabah/ Sarawak/ WP Labuan']))));
        $x=$this->claimRow($place,'Bayaran Kapal Terbang',null,['kadar'=>'4,320.12345']);$s=$d->source($d->validate([$x])[0]);$this->assertSame('4320.12345',$s->kadar);$this->assertSame('103682.9628',$d->preview($s));
        foreach(['nama','jawatan','gred','kategori1','lokasi','bil_hari','kekerapan','bil_bulan'] as $k)$this->assertNull($d->preview($d->source($this->row($place,[$k=>null]))));
        $this->assertNull($d->preview($d->source($this->row($place,['nama'=>'   ']))));$this->assertSame('0',$d->preview($d->source($this->row($place,['bil_hari'=>'0']))));
    }
    public function test_inclusive_duration_independent_days_nights_and_months(): void
    {
        [$bid,$estimate,$place]=$this->gridContext();$d=new \App\Services\DefinisiPerjalanan(2028);
        foreach([['2028-02-01','2028-02-29','29'],['2028-02-29','2028-02-29','1'],['2028-01-01','2028-12-31','366']] as [$a,$b,$days]){
            $s=$d->source($d->validate([$this->row($place,['tarikh_mula'=>$a,'tarikh_tamat'=>$b])])[0]);$this->assertSame($days,$d->project($s)['tempoh']);$this->assertSame('3240',$d->preview($s));$this->assertSame('3',$s->bil_hari);$this->assertSame('12',$s->bil_bulan);
        }
    }
    public function test_legacy_named_records_remain_readable_without_new_overlapping_group_claims(): void
    {
        [$bid, $estimate, $place] = $this->gridContext();
        $program = $this->programme($bid, $place);
        $source = $this->legacyRow($bid, $estimate, $this->row($place));
        $source->forceFill(['program_aktiviti_id' => $program->id, 'program_slot' => 'person:1:1'])->save();
        $before = $source->fresh()->getRawOriginal('data_sumber');

        app(\App\Services\JanaButiranProgram::class)->sync($bid, $program, null);
        $editor = $this->gridUrl($bid, $estimate).'?program='.$program->id;
        $this->gridCapture('travel-legacy', $this->get($editor)->assertOk()
            ->assertSee('Butiran individu lama')->assertSee('3,240.00')->assertDontSee('Tambah Tuntutan'));
        $url = route('estimates.program-category', [$bid->id, $estimate->id, 'program' => $program->id]);
        $this->postJson($url, $this->programmeClaim($bid, $estimate))->assertUnprocessable();
        $this->postJson($editor, $this->payload($bid, $estimate, [
            $this->row($place, ['butiran_id' => $source->id, 'semakan_butiran' => $source->semakan, 'bil_hari' => '4']),
        ]))->assertUnprocessable();
        $this->assertSame($before, $source->fresh()->getRawOriginal('data_sumber'));
        $this->assertSame(1, $estimate->butiran()->count());

        $this->get(route('programs.delete-form', [$bid->id, $program->id]))->assertOk()
            ->assertSee('Butiran Anggaran yang akan dipadam')->assertSee('Perjalanan Sara Hidup (Umum)');
        $this->delete(route('programs.destroy', [$bid->id, $program->id]), [
            'semakan_bidaan' => $bid->fresh()->semakan,
            'semakan_program' => $program->fresh()->semakan,
        ])->assertRedirect(route('programs.index', $bid->id));
        $this->assertDatabaseMissing('butiran_anggaran', ['id' => $source->id]);
        $this->assertDatabaseMissing('program_aktiviti', ['id' => $program->id]);
        $this->assertDatabaseHas('anggaran', ['id' => $estimate->id, 'diaktifkan' => true]);
        $this->assertDatabaseHas('rekod_audit', ['tindakan' => 'source.draft_deleted', 'id_entiti' => (string) $source->id]);
    }

    public function test_group_writes_respect_phase_and_role(): void
    {
        [$bid, $estimate, $place] = $this->gridContext();
        $program = $this->programme($bid, $place);
        $url = route('estimates.program-category', [$bid->id, $estimate->id, 'program' => $program->id]);
        $this->phase->forceFill(['dibuka' => false])->save();
        $this->postJson($url, $this->programmeClaim($bid, $estimate))->assertForbidden();
        $this->phase->forceFill(['dibuka' => true])->save();
        $this->operator->penugasanPeranan()->delete();
        $this->workspaceRole(Peranan::PemantauBidaan);
        $this->get($this->gridUrl($bid, $estimate).'?program='.$program->id)->assertOk()->assertSee('Paparan sahaja');
        $this->postJson($url, $this->programmeClaim($bid, $estimate))->assertForbidden();
        $this->assertSame(0, $estimate->butiran()->count());
    }

    public function test_superadmin_reviews_global_rates_and_preserves_submitted_snapshots(): void
    {
        [$bid, $estimate, $place] = $this->gridContext();
        $program = $this->programme($bid, $place);
        $claim = route('estimates.program-category', [$bid->id, $estimate->id, 'program' => $program->id]);
        $this->postJson($claim, $this->programmeClaim($bid, $estimate))->assertRedirect();
        $row = $estimate->butiran()->sole();
        $key = '9|Makanan dan Minuman|Semenanjung';
        $index = route('os-rates.index', ['kitaran' => $this->cycle->id, 'gred' => '9']);
        $edit = route('os-rates.edit', [$this->cycle, 'padanan' => $key]);
        $preview = route('os-rates.preview', $this->cycle);
        $publish = route('os-rates.publish', $this->cycle);
        $input = ['padanan' => $key, 'kadar' => '50', 'alasan' => 'Rujukan kelulusan ujian'];
        $this->get($index)->assertForbidden();
        $this->post($preview, $input)->assertForbidden();
        $this->post($publish, ['confirmation' => 'missing'])->assertForbidden();

        $this->workspaceRole(Peranan::Superadmin);
        $this->withSession(['abm_access_revision' => $this->operator->fresh()->access_revision]);
        $this->gridCapture('os-rates-index', $this->get($index)->assertOk()->assertSee('Elaun Makan')->assertSee('Pinda'));
        $this->gridCapture('os-rates-edit', $this->get($edit)->assertOk()->assertSee('Pinda Kadar OS21000'));
        $this->get(route('os-rates.edit', [$this->cycle, 'padanan' => 'C|Makanan dan Minuman|Semenanjung']))->assertOk()->assertSee('belum dipadankan');
        $unmapped=$this->post($preview,['padanan'=>'C|Makanan dan Minuman|Semenanjung','kadar'=>'116.00','alasan'=>'Ujian rujukan tanpa padanan'])->assertOk();
        $this->assertSame([],$unmapped->viewData('result')['changes']);
        session()->forget('abm_os21000_rate_confirmation');
        $this->post($publish, ['confirmation' => 'missing'])->assertConflict();
        $previewResponse = $this->post($preview, $input)->assertOk()->assertSee('1,350.00')->assertSee('1,500.00');
        $this->gridCapture('os-rates-preview', $previewResponse);
        $first = $previewResponse->viewData('confirmation');
        $this->assertDatabaseCount('penerbitan_kadar_os21000', 0);

        $this->postJson($claim, $this->programmeClaim($bid, $estimate, [
            'butiran_id' => $row->id, 'semakan_butiran' => $row->semakan,
            'claim' => [
                'group' => $row->data_sumber->group, 'claim' => $row->data_sumber->claim,
                'lokasi' => 'Semenanjung', 'eligible' => 11,
            ],
        ]))->assertRedirect();
        $this->post($publish, ['confirmation' => $first])->assertConflict();
        $this->assertDatabaseCount('penerbitan_kadar_os21000', 0);
        $fresh = $this->post($preview, $input)->assertOk()->assertSee('1,485.00')->assertSee('1,650.00');
        $revision = $estimate->fresh()->semakan;
        $this->post($publish, ['confirmation' => $fresh->viewData('confirmation')])->assertRedirect();
        $this->post($publish, ['confirmation' => $fresh->viewData('confirmation')])->assertConflict();
        $this->assertDatabaseCount('penerbitan_kadar_os21000', 1);
        $this->assertSame($revision + 1, $estimate->fresh()->semakan);
        $event = RekodAudit::where('tindakan', 'os21000.rate.published')->sole();
        $this->assertEquals([['id' => $row->id, 'sebelum' => '1485', 'selepas' => '1650']], $event->selepas['butiran']);
        $this->assertSame($input['alasan'], $event->alasan);

        $catalogue = app(\App\Services\KatalogDefinisiAnggaran::class);
        $definition = $catalogue->untuk($this->os, $bid->fresh());
        $this->assertSame('1650', $definition->preview($row->fresh()->data_sumber));
        $this->assertSame('50.00', $definition->hasilRasmi($row->fresh()->data_sumber, '1650')[0]['data_output']['kadar_rujukan']);
        $other = app(\App\Services\PengurusanKitaran::class)->ciptaKitaran(['tahun' => 2029]);
        $reference = app(\App\Services\RujukanKadarPerjalanan::class);
        $this->assertSame('50.00', collect($reference->rows($other->id))
            ->first(fn (array $source) => $reference::key($source) === $key)[3]);

        // Real immutable snapshot shape with two versions. The second publication
        // updates the current value, not the latest or previous submitted bytes.
        $pin = DB::table('penerbitan_kadar_os21000')->value('id');
        $snapshot = ['anggaran' => [[
            'id' => $estimate->id, 'rujukan_os_id' => $this->os->id, 'kod_os' => '21000',
            'tajuk_os' => $this->os->butiran_perbelanjaan, 'amaun_gaji' => null,
            'butiran' => [[
                'id' => $row->id, 'tempat_bertugas_id' => $row->tempat_bertugas_id,
                'program_aktiviti_id' => $row->program_aktiviti_id, 'semakan' => $row->fresh()->semakan,
                'data_sumber' => $row->fresh()->data_sumber, 'hasil' => [[
                    'amaun' => '1650', 'turutan' => 1, 'data_output' => ['penerbitan_kadar_id' => $pin],
                ]],
            ]],
        ]]];
        $encrypted = \Illuminate\Support\Facades\Crypt::encryptString(json_encode($snapshot, JSON_THROW_ON_ERROR));
        foreach ([1, 2] as $version) {
            DB::table('penghantaran_bidaan')->insert([
                'bidaan_id' => $bid->id, 'penghantar_id' => $this->operator->id, 'versi' => $version,
                'dihantar_pada' => now(), 'snapshot' => $encrypted, 'penerbitan_kadar_os21000_id' => $pin,
            ]);
        }
        // Old draft-only publications do not silently reprice earlier submissions.
        DB::table('penerbitan_kadar_os21000')->insert([
            'kitaran_id' => $this->cycle->id, 'padanan' => $key, 'kadar' => '52.00', 'diterbitkan_pada' => now(),
        ]);
        $bid->forceFill(['status' => StatusBidaan::DalamSemakan])->save();
        $this->get(route('reviews.show', $bid))->assertOk()->assertViewHas('currentTotal', fn ($total) => $total === null);
        $stale = $this->post($preview, array_replace($input, ['kadar' => '55']))
            ->assertOk()->assertSee('1,650.00')->assertSee('1,815.00')->assertSee('Dalam Semakan');
        $bid->forceFill(['status' => StatusBidaan::Muktamad])->save();
        $this->post($publish, ['confirmation' => $stale->viewData('confirmation')])->assertConflict();

        $submittedRevision = $bid->fresh()->semakan;
        $next = $this->post($preview, array_replace($input, ['kadar' => '55']))
            ->assertOk()->assertSee('1,650.00')->assertSee('1,815.00')->assertSee('Muktamad');
        $this->post($publish, ['confirmation' => $next->viewData('confirmation')])->assertRedirect();
        $this->assertDatabaseCount('penerbitan_kadar_os21000', 5);
        $freshBid = $bid->fresh();
        $this->assertSame($submittedRevision + 1, $freshBid->semakan);
        $this->get(route('reviews.show', $bid))->assertOk()->assertViewHas('currentTotal', '1815')->assertViewHas('total', '1650');
        $this->get(route('reviews.show', ['bid' => $bid->id, 'versi' => 1]))->assertOk()->assertViewHas('currentTotal', fn ($total) => $total === null);
        $this->get(route('reviews.index'))->assertOk()->assertViewHas('amounts', fn ($amounts) => $amounts[$bid->id] === '1815');
        $this->get(route('reviews.threads', $bid))->assertOk()->assertViewHas('currentTotal', '1815');
        $locked = $catalogue->untuk($this->os, $freshBid);
        $this->assertSame('1650', $locked->preview($row->fresh()->data_sumber));
        $this->assertSame([$encrypted, $encrypted], DB::table('penghantaran_bidaan')
            ->where('bidaan_id', $bid->id)->orderBy('versi')->pluck('snapshot')->all());
        $this->assertSame('55.00', collect($reference->rows($other->id))
            ->first(fn (array $source) => $reference::key($source) === $key)[3]);

        $this->phase->forceFill(['dibuka' => false])->save();
        $this->get($edit)->assertConflict();
        $this->post($preview, array_replace($input, ['kadar' => '56']))->assertConflict();
        $this->get($index)->assertOk()->assertSee('Kitaran ini tidak mempunyai fasa aktif.');
    }

    public function test_programme_selection_protects_an_os_even_without_a_relational_reference(): void
    {
        [$bid, , $place] = $this->gridContext();
        $program = $this->programme($bid, $place);
        $os = RujukanOs::create(['kod_objek' => '98000', 'butiran_perbelanjaan' => 'Rujukan Ujian Program']);
        $program->forceFill(['os_terpilih' => [$this->os->id, $os->id]])->save();
        $this->workspaceRole(Peranan::Superadmin);
        $this->withSession(['abm_access_revision' => $this->operator->fresh()->access_revision]);

        $this->get(route('os-catalogue.delete-form', $os))->assertConflict();
        $this->delete(route('os-catalogue.destroy', $os), ['semakan' => $os->semakanIdentiti(), 'disahkan' => 1])->assertConflict();
        $this->assertDatabaseHas('rujukan_os', ['id' => $os->id]);
        $this->assertContains($os->id, $program->fresh()->os_terpilih);
    }

    public function test_three_variants_exact_mappings_and_pertukaran_separation(): void
    {
        [$bid,$estimate]=$this->gridContext();$c=app(\App\Services\KatalogDefinisiAnggaran::class);$this->assertInstanceOf(\App\Services\DefinisiPerjalanan::class,$c->untuk($this->os,$bid));
        foreach(['Sukan','Kokurikulum'] as $suffix){$os=RujukanOs::create(['kod_objek'=>'21000','butiran_perbelanjaan'=>'Perjalanan Sara Hidup ('.$suffix.')']);$code=\App\Models\KodAktiviti::firstOrCreate(['aktiviti_kewangan_id'=>$this->activity->id,'kod_aktiviti'=>'010803']);$m=PemetaanOs::create(['aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$os->id,'kod_aktiviti_id'=>$code->id,'singkatan_sumber'=>'PPN','butiran_asal'=>$os->butiran_perbelanjaan,'status_sumber'=>'Aktif']);$this->assertInstanceOf(\App\Services\DefinisiPerjalanan::class,$c->untuk($os,$bid));$code->forceFill(['kod_aktiviti'=>'010899'])->save();$this->assertNull($c->untuk($os,$bid));$m->delete();$code->delete();}
        $os=RujukanOs::create(['kod_objek'=>'21000','butiran_perbelanjaan'=>'Tuntutan Perbelanjaan Pertukaran']);$this->assertFalse((new \App\Services\DefinisiPerjalanan(2028))->supports($os));
        $this->os->pemetaan()->delete();$this->assertNull($c->untuk($this->os,$bid));
    }
    public function test_distinct_programme_travel_drafts_save_from_old_bid_views_and_retry_safely(): void
    {
        [$bid,$estimate,$place]=$this->gridContext();
        $first=$this->programme($bid,$place);
        $second=$first->replicate();$second->nama='Mesyuarat kedua';$second->save();
        foreach($first->bilangan as $row){$copy=$row->replicate();$second->bilangan()->save($copy);}
        $safe=app(\App\Services\DrafSimpanSelamat::class);
        $a=$this->programmeClaim($bid,$estimate,['draft_context'=>$safe->issue($bid->fresh(),[$estimate->fresh()],[],$first),
            'operation_id'=>(string)\Illuminate\Support\Str::uuid()]);
        $b=$this->programmeClaim($bid,$estimate,['draft_context'=>$safe->issue($bid->fresh(),[$estimate->fresh()],[],$second),
            'operation_id'=>(string)\Illuminate\Support\Str::uuid()]);
        $urlA=route('estimates.program-category',[$bid->id,$estimate->id,'program'=>$first->id]);
        $urlB=route('estimates.program-category',[$bid->id,$estimate->id,'program'=>$second->id]);
        $this->post($urlA,$a)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($urlB,$b)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($urlB,$b)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('butiran_anggaran',2);
        $this->assertSame(1,$estimate->butiran()->where('program_aktiviti_id',$second->id)->count());
        $a['operation_id']=(string)\Illuminate\Support\Str::uuid();
        $this->postJson($urlA,$a)->assertConflict();
        $this->assertDatabaseCount('butiran_anggaran',2);
    }
}
