<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\Fasa;
use App\Models\Kitaran;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use App\Models\TetapanAksesPtj;
use App\Models\User;
use App\Services\RujukanIpg;
use App\Services\RujukanPusatKokurikulum;
use Database\Seeders\AktivitiPermissionDefaultSeeder;
use Database\Seeders\OrganisationalReferenceSeeder;
use Database\Seeders\OsReferenceSeeder;
use Database\Seeders\RpmReferenceSeeder;
use Database\Seeders\TempatBertugasReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class UtamaReferenceReadOnlyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Kuala_Lumpur')->setDate(2026,12,26));
        $this->seed([OrganisationalReferenceSeeder::class,TempatBertugasReferenceSeeder::class,OsReferenceSeeder::class,
            AktivitiPermissionDefaultSeeder::class,RpmReferenceSeeder::class]);
    }

    private function actor(Ptj $ptj, array $assignments, ?TempatBertugas $place = null): User
    {
        $user = User::factory()->create(['is_active'=>true,'ptj_id'=>$ptj->id,
            'tempat_bertugas_id'=>$place?->id,'google_subject'=>'utama-'.uniqid()]);
        foreach ($assignments as $assignment) $user->penugasanPeranan()->create($assignment);
        $this->actingAs($user->fresh())->withSession(['abm_authenticated_at'=>now()->timestamp,
            'abm_last_activity'=>now()->timestamp,'abm_access_revision'=>$user->fresh()->access_revision]);
        return $user;
    }

    private function phase(Kitaran $cycle, string $start='2026-12-01', string $end='2027-01-15', bool $open=true): Fasa
    {
        $phase=Fasa::forceCreate(['kitaran_id'=>$cycle->id,'tahun_kitaran'=>$cycle->tahun,'jenis'=>'bidaan_awal',
            'tarikh_mula'=>$start,'tarikh_tamat'=>$end,'jenis_skop'=>'global','dibuka'=>$open,'pernah_dibuka'=>$open]);
        $phase->skop()->create(['jenis_skop'=>'global']);
        return $phase;
    }

    private function assertSidebarHierarchy($response, bool $admin, string $active = 'Utama', string $current = 'page'): void
    {
        $doc = new \DOMDocument();
        @$doc->loadHTML($response->getContent());
        $xpath = new \DOMXPath($doc);
        $navs = $xpath->query('//nav[@aria-label="Navigasi utama"]');
        $this->assertCount(2, $navs);
        $copies = [];
        $ordering = ['Ruang Kerja','Analisis & Laporan','Pentadbiran','Rujukan','Alat Ujian'];
        foreach ($navs as $nav) {
            $home = $xpath->query('./a[@aria-label="Utama"]', $nav);
            $this->assertCount(1, $home);
            $groups = [];
            foreach ($xpath->query('./details[@data-nav-group]', $nav) as $group) {
                $this->assertTrue($group->hasAttribute('open'));
                $this->assertCount(1, $xpath->query('./summary', $group));
                $links = $xpath->query('./div/a', $group);
                $this->assertGreaterThan(0, $links->length);
                $labels = [];
                foreach ($links as $link) {
                    $labels[] = $link->getAttribute('aria-label');
                    $this->assertCount(1, $xpath->query('./svg', $link));
                }
                $groups[$group->getAttribute('aria-label')] = $labels;
            }
            $this->assertSame(array_values(array_intersect($ordering, array_keys($groups))), array_keys($groups));
            $this->assertSame($admin, isset($groups['Pentadbiran']));
            $this->assertSame($admin ? ['Objektif RPM','Aktiviti','OS','PTJ','Tempat Bertugas','Perbelanjaan Terdahulu'] : ['Objektif RPM','Aktiviti','OS','PTJ','Tempat Bertugas'], $groups['Rujukan']);
            if ($admin) $this->assertSame(['Kitaran ABM','Aktiviti Kewangan','Item Baharu','Pengguna & Peranan'], $groups['Pentadbiran']);
            $selected = $xpath->query('.//a[@aria-current]', $nav);
            $this->assertCount(1, $selected);
            $this->assertSame($active, $selected->item(0)->getAttribute('aria-label'));
            $this->assertSame($current, $selected->item(0)->getAttribute('aria-current'));
            $this->assertCount($active === 'Utama' ? 0 : 1, $xpath->query('./details[@data-active-group="true"]', $nav));
            $copies[] = $groups;
        }
        $this->assertSame($copies[0], $copies[1]);
    }
    public static function roles(): array
    {
        return array_map(fn ($role)=>[$role], Peranan::cases());
    }

    #[DataProvider('roles')]
    public function test_current_layout_and_reference_actions_are_role_appropriate(Peranan $role): void
    {
        $jpnt=Ptj::where('kategori','JPNT')->sole();
        $ppn=AktivitiKewangan::where('singkatan','PPN')->sole();
        $assignment = match ($role) {
            Peranan::Superadmin => [],
            Peranan::KetuaBidaan, Peranan::PenyeliaBidaan, Peranan::PemantauBidaan => ['aktiviti_kewangan_id'=>$ppn->id],
            default => ['ptj_id'=>$jpnt->id,'aktiviti_kewangan_id'=>$ppn->id],
        };
        $this->actor($jpnt,[['peranan'=>$role] + $assignment]);
        $admin=$role===Peranan::Superadmin;
        $this->phase(Kitaran::create(['tahun'=>2028]));
        $home=$this->get(route('home'))->assertOk()->assertSee('Kitaran ABM 2028')
            ->assertSee('id="home-references-heading"',false);
        $admin ? $home->assertSee('id="home-admin-heading"',false) : $home->assertDontSee('id="home-admin-heading"',false);
        if (!$admin) $home->assertDontSee(route('historical.index'));
        $analisis = $role !== Peranan::PenyediaAnggaran;
        $laporan = $analisis && $role !== Peranan::PemantauBidaan;
        foreach (['Analisis Bidaan' => $analisis, 'Jana Laporan' => $laporan] as $label => $allowed) {
            $allowed ? $home->assertSee('aria-label="'.$label.'"', false) : $home->assertDontSee('aria-label="'.$label.'"', false);
        }
        if ($role === Peranan::PenolongPenyediaBidaan) {
            $home->assertSee('title="Buka Analisis Bidaan"', false)
                ->assertSee('title="Buka Jana Laporan"', false)
                ->assertDontSee('Tiada modul kerja')
                ->assertDontSee('title="Buka Bida Peruntukan"', false)
                ->assertDontSee('title="Buka Semakan Bidaan"', false);
        }
        $this->get(route('analysis.index'))->assertStatus($analisis ? 200 : 403);
        $this->postJson(route('comparison.preference'), [])->assertStatus($analisis ? 422 : 403);
        foreach (['reports.index', 'exports.index'] as $route) {
            $this->get(route($route))->assertStatus($laporan ? 200 : 403);
        }
        foreach (['reports.pdf', 'exports.download'] as $route) {
            $this->postJson(route($route), [])->assertStatus($laporan ? 422 : 403);
        }
        $ptj=$this->get(route('references','ptj'))->assertOk();
        $rpm=$this->get(route('rpm.index'))->assertOk();
        $this->assertSidebarHierarchy($home, $admin);
        $this->assertSidebarHierarchy($ptj, $admin, 'PTJ');
        $admin ? $ptj->assertSee('Tambah PTJ') : $ptj->assertDontSee('Tambah PTJ')->assertDontSee('reference-action-heading',false);
        $admin ? $rpm->assertSee('Tambah Rujukan') : $rpm->assertDontSee('Tambah Rujukan')->assertDontSee('reference-action-heading',false);
        if (!$admin) {
            $this->get(route('references','aktiviti'))->assertOk()->assertDontSee('PPN - Pusat Kokurikulum');
            $this->get(route('references','os'))->assertOk()->assertDontSee('Tambah OS');
            $this->get(route('structure.index'))->assertOk()->assertDontSee('010802');
            $this->get(route('historical.index'))->assertForbidden();
            $this->get(route('organisational-references.create','ptj'))->assertForbidden();
            $this->post(route('organisational-references.store','ptj'))->assertForbidden();
            $this->get(route('rpm.create','teras'))->assertForbidden();
            $this->post(route('rpm.store','teras'))->assertForbidden();
            $this->get(route('os-catalogue.create'))->assertForbidden();
            $this->get(route('structure.form',['ptj',$jpnt->id]))->assertForbidden();
            $this->get(route('personnel.create'))->assertForbidden();
            $this->get(route('os-rates.edit',0))->assertForbidden();
        }
        if (getenv('ABM_UI_CAPTURE')==='1') {
            $directory=storage_path('app/ui-qa');
            if (!is_dir($directory)) mkdir($directory,0775,true);
            foreach (['abm.css','abm.js','jata-negara.png'] as $asset) copy(public_path($asset), $directory.'/'.$asset);
            foreach (['home'=>$home,'directory'=>$ptj,'rpm'=>$rpm] as $name=>$response)
                file_put_contents($directory.'/utama-'.$role->value.'-'.$name.'.html',
                    preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+1800).'"',str_replace('http://localhost','http://127.0.0.1:4173',$response->getContent())));
        }
    }

    public function test_permitted_os_source_options_and_current_rates_are_read_only(): void
    {
        $ptj=Ptj::where('kategori','JPNT')->sole();
        $ppn=AktivitiKewangan::where('singkatan','PPN')->sole();
        $this->actor($ptj,[['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$ppn->id]]);
        $utility=RujukanOs::where('kod_objek','23000')->where('butiran_perbelanjaan','Perhubungan dan Utiliti')->sole();
        $rate=RujukanOs::where('kod_objek','21000')->where('dikecualikan',false)
            ->whereHas('pemetaan',fn($q)=>$q->where('aktiviti_kewangan_id',$ppn->id))->firstOrFail();
        foreach ([$utility,$rate] as $os) {
            \App\Models\TetapanAksesPtj::create(['ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$ppn->id,
                'rujukan_os_id'=>$os->id,'dibenarkan'=>true]);
        }
        $this->get(route('os-options.index',[$utility,'kumpulan'=>'utility-pukal']))->assertOk()
            ->assertSee('Elektrik')->assertDontSee('Tambah Rujukan')->assertDontSee('reference-action-heading',false);
        $this->get(route('os-catalogue.source',$utility))->assertOk();
        $this->get(route('os-options.create',[$utility,'utility-pukal']))->assertForbidden();
        $this->post(route('os-options.store',[$utility,'utility-pukal']))->assertForbidden();
        $this->get(route('os-rates.index',['os'=>$rate->id]))->assertOk()
            ->assertDontSee('reference-action-heading',false)->assertDontSee('id="rates-cycle"',false);
        $this->get(route('os-rates.index'))->assertForbidden();
        $this->get(route('os-rates.edit',[0,'os'=>$rate->id]))->assertForbidden();
        $this->post(route('os-rates.preview',[0,'os'=>$rate->id]))->assertForbidden();
        $this->post(route('os-rates.publish',[0,'os'=>$rate->id]))->assertForbidden();
    }

    public function test_ppd_and_smk_cannot_search_restricted_mapping_and_multi_role_union_is_bounded(): void
    {
        $ppn=AktivitiKewangan::where('singkatan','PPN')->sole();
        $pk=AktivitiKewangan::whereNotNull('aktiviti_induk_id')->sole();
        foreach (['PPD','SMK PTJ'] as $category) {
            $ptj=Ptj::where('kategori',$category)->firstOrFail();
            $this->actor($ptj,[['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$ppn->id],
                ['peranan'=>Peranan::PemantauBidaan,'ptj_id'=>$ptj->id]]);
            $combined=$this->get(route('home'))->assertOk();
            $this->assertSidebarHierarchy($combined, false);
            $combined->assertSee('aria-label="Bida Peruntukan"',false)
                ->assertSee('aria-label="Analisis Bidaan"',false)
                ->assertSee('aria-label="Jana Laporan"',false)
                ->assertDontSee('aria-label="Pentadbiran"',false);
            if (getenv('ABM_UI_CAPTURE')==='1') {
                $directory=storage_path('app/ui-qa');
                if (!is_dir($directory)) mkdir($directory,0775,true);
                foreach (['abm.css','abm.js','jata-negara.png'] as $asset) copy(public_path($asset), $directory.'/'.$asset);
                file_put_contents($directory.'/utama-combined-'.($category==='PPD'?'ppd':'smk').'-home.html',
                    preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+1800).'"',str_replace('http://localhost','http://127.0.0.1:4173',$combined->getContent())));
            }
            $this->get(route('structure.index',['aktiviti'=>$pk->id,'q'=>'010802']))->assertOk()
                ->assertViewHas('records',fn($records)=>$records->total()===0)->assertDontSee('PPN - Pusat Kokurikulum');
            $this->get(route('references','aktiviti'))->assertOk()->assertDontSee('PPN - Pusat Kokurikulum');
        }
    }

    public function test_training_only_navigation_group_renders_when_authorised(): void
    {
        $this->actor(Ptj::where('kategori','JPNT')->sole(),[['peranan'=>Peranan::Superadmin]]);
        $this->phase(Kitaran::create(['tahun'=>2028]));
        // Exercise presentation of the existing training-only capability without
        // using the live training DB or enabling role switching in this test.
        $this->partialMock(\App\Services\UjiPeranan::class, function ($mock) {
            $mock->shouldReceive('available')->andReturn(true);
        });
        $response=$this->get(route('home'))->assertOk();
        $this->assertSidebarHierarchy($response, true);
        $this->assertSame(2, substr_count($response->getContent(), 'data-nav-group="test-tools"'));
        $this->assertSame(2, substr_count($response->getContent(), 'aria-label="Uji sebagai Peranan"'));
        if (getenv('ABM_UI_CAPTURE')==='1') {
            $directory=storage_path('app/ui-qa');
            if (!is_dir($directory)) mkdir($directory,0775,true);
            foreach (['abm.css','abm.js','jata-negara.png'] as $asset) copy(public_path($asset), $directory.'/'.$asset);
            file_put_contents($directory.'/utama-superadmin-training-home.html',
                preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+1800).'"',str_replace('http://localhost','http://127.0.0.1:4173',$response->getContent())));
        }
    }
    public function test_single_active_annual_cycle_fallback_without_a_selector(): void
    {
        $this->actor(Ptj::where('kategori','JPNT')->sole(),[['peranan'=>Peranan::Superadmin]]);
        $this->get('/utama')->assertOk()->assertSee('Tiada Kitaran Aktif');
        $this->phase(Kitaran::create(['tahun'=>2027]),'2026-01-01','2026-01-31');
        $this->phase(Kitaran::create(['tahun'=>2029]),'2027-01-01','2027-01-31',false);
        $cycle=Kitaran::create(['tahun'=>2028]);
        $phase=$this->phase($cycle);
        $this->get('/utama')->assertOk()->assertSee('Kitaran ABM 2028')->assertDontSee('name="kitaran_id"',false);
        $this->get(route('references','ptj'))->assertOk()->assertSee('Kitaran ABM 2028');
        $phase->forceFill(['dibuka'=>false])->save();
        $this->get('/utama')->assertOk()->assertSee('Tiada Kitaran Aktif');
    }

    public function test_mobile_header_uses_utama_active_cycle_without_altering_desktop_page_context(): void
    {
        $jpnt=Ptj::where('kategori','JPNT')->sole();
        $this->actor($jpnt,[['peranan'=>Peranan::Superadmin]]);
        $cases=[];
        $verify=function(string $name, string $url, string $mobile, string $desktop) use (&$cases): void {
            $response=$this->get($url)->assertOk()
                ->assertSee('<span class="mobile-cycle">'.e($mobile).'</span>', false)
                ->assertSee('<span class="cycle">'.e($desktop).'</span>', false);
            $cases[$name]=$response;
        };
        $verify('header-empty-utama','/utama','Tiada Kitaran Aktif','Tiada Kitaran Aktif');
        $verify('header-empty-bids',route('bids.index'),'Tiada Kitaran Aktif','Bida Peruntukan');
        $verify('header-empty-review',route('reviews.index'),'Tiada Kitaran Aktif','Semua Kitaran');
        $historic=Kitaran::create(['tahun'=>2027]);
        $this->phase($historic,'2026-01-01','2026-01-31');
        $current=Kitaran::create(['tahun'=>2028]);
        $phase=$this->phase($current);
        $verify('header-active-utama','/utama','Kitaran ABM 2028','Kitaran ABM 2028');
        $verify('header-active-bids',route('bids.index'),'Kitaran ABM 2028','Kitaran ABM 2027');
        $verify('header-active-review',route('reviews.index'),'Kitaran ABM 2028','Semua Kitaran');
        $verify('header-history-bids',route('bids.index',['kitaran_id'=>$historic->id,'ptj_id'=>$jpnt->id]),'Kitaran ABM 2028','Kitaran ABM 2027');
        $cases['header-history-bids']->assertViewHas('cycle',fn($cycle)=>$cycle->tahun===2027);
        $phase->forceFill(['dibuka'=>false])->save();
        $verify('header-inactive-utama','/utama','Tiada Kitaran Aktif','Tiada Kitaran Aktif');
        if (getenv('ABM_UI_CAPTURE')==='1') {
            $directory=storage_path('app/ui-qa');
            if (!is_dir($directory)) mkdir($directory,0775,true);
            foreach (['abm.css','abm.js','jata-negara.png'] as $asset) copy(public_path($asset), $directory.'/'.$asset);
            foreach ($cases as $name=>$response) file_put_contents($directory.'/'.$name.'.html',
                preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+1800).'"',str_replace('http://localhost','http://127.0.0.1:4173',$response->getContent())));
        }
    }

    public function test_mobile_account_avatar_uses_first_two_name_words_and_preserves_full_identity(): void
    {
        $jpnt=Ptj::where('kategori','JPNT')->sole();
        $user=$this->actor($jpnt,[['peranan'=>Peranan::Superadmin]]);
        foreach ([
            ['Maya Maryam binti Ahmad','MM'],
            ['  ali   bin   abu  ','AB'],
            ['Rina','R'],
            ['Élodie 李','É李'],
        ] as $index=>[$name,$initials]) {
            $user->forceFill(['name'=>$name])->save();
            $this->actingAs($user->fresh());
            $response=$this->get(route('home'))->assertOk()
                ->assertSee('<span class="account-name" title="'.e($name).'">'.e($name).'</span>',false)
                ->assertSee('<span class="account-avatar" role="img" aria-label="'.e($name).'" title="'.e($name).'">'.e($initials).'</span>',false)
                ->assertSee('<div class="mobile-navigation-identity"><strong>Sistem ABM</strong><span>'.e($name).'</span>',false);
            if (getenv('ABM_UI_CAPTURE')==='1') {
                $directory=storage_path('app/ui-qa');
                if (!is_dir($directory)) mkdir($directory,0775,true);
                foreach (['abm.css','abm.js','jata-negara.png'] as $asset) copy(public_path($asset),$directory.'/'.$asset);
                file_put_contents($directory.'/header-avatar-'.$index.'.html',
                    preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+1800).'"',str_replace('http://localhost','http://127.0.0.1:4173',$response->getContent())));
            }
        }
    }

    public function test_ipg_and_restricted_activity_cannot_leak_via_catalogue_counts_search_or_direct_links(): void
    {
        $parent=Ptj::where('kod_ptj',RujukanIpg::PARENT_PPD_CODE)->sole();
        $early=AktivitiKewangan::where('nama_kanonik','Pendidikan Awal')->sole();
        $place=$parent->tempatBertugas()->where('jenis','ipg')->sole();
        // Parent authorises the consolidated bid; the campus itself is limited to the payroll trio.
        foreach (RujukanOs::untukPelaksanaan()->whereHas('pemetaan',fn($q)=>$q->where('aktiviti_kewangan_id',$early->id))->get() as $os) {
            TetapanAksesPtj::firstOrCreate(['ptj_id'=>$parent->id,'aktiviti_kewangan_id'=>$early->id,
                'rujukan_os_id'=>$os->id],['dibenarkan'=>true]);
        }
        $this->actor($parent,[['peranan'=>Peranan::PenyediaAnggaran,'ptj_id'=>$parent->id,
            'aktiviti_kewangan_id'=>$early->id,'tempat_bertugas_id'=>$place->id]],$place);
        $response=$this->get(route('references','os'))->assertOk();
        $this->assertSame([RujukanIpg::ACTIVITY_CODE],app(\App\Services\SkopRujukan::class)->mappings(auth()->user())->pluck('kodAktiviti.kod_aktiviti')->unique()->values()->all());
        $this->assertSame(RujukanIpg::OBJECTS,$response->viewData('records')->pluck('kod_objek')->all());
        $this->get(route('structure.index',['q'=>'010802']))->assertOk()->assertViewHas('records',fn($r)=>$r->total()===0);
        $this->get(route('references','aktiviti'))->assertOk()->assertDontSee('PPN - Pusat Kokurikulum');
        $forbidden=RujukanOs::where('kod_objek','25000')->firstOrFail();
        $this->get(route('os-rates.index',['os'=>$forbidden->id]))->assertForbidden();
        $this->get(route('os-catalogue.source',$forbidden))->assertForbidden();
        $this->get(route('os-options.index',$forbidden))->assertForbidden();
        $permitted=RujukanOs::where('kod_objek','11000')->firstOrFail();
        $this->get(route('os-rates.index',['os'=>$permitted->id]))->assertOk()->assertDontSee('Pinda rujukan');
        $this->get(route('personnel.index'))->assertOk()->assertDontSee('Tambah Jawatan dan Gred');
        $this->get(route('os-rates.index',['os'=>$permitted->id,'kitaran'=>'asal']))->assertForbidden();
        $pk=AktivitiKewangan::whereNotNull('aktiviti_induk_id')->sole();
        $jpnt=Ptj::findOrFail($pk->ptj_terhad_id);
        $pkPlace=TempatBertugas::findOrFail($pk->tempat_bertugas_terhad_id);
        $this->actor($jpnt,[['peranan'=>Peranan::PenyediaAnggaran,'ptj_id'=>$jpnt->id,'aktiviti_kewangan_id'=>$pk->id,
            'tempat_bertugas_id'=>$pkPlace->id]],$pkPlace);
        $this->get(route('structure.index',['q'=>'010802']))->assertOk()->assertViewHas('records',fn($r)=>$r->total()===8);
        $this->assertSame(RujukanPusatKokurikulum::OBJECTS,$this->get(route('references','os'))->assertOk()->viewData('records')->pluck('kod_objek')->all());
    }
}
