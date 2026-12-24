<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\KodAktiviti;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\User;
use App\Services\BacaPerbelanjaanSejarah;
use App\Services\ImportPerbelanjaanSejarah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

final class HistoricalExpenditureImportTest extends TestCase
{
    use RefreshDatabase;
    private array $paths = [];

    private function actor(Peranan $role = Peranan::Superadmin): User
    {
        $activity = AktivitiKewangan::firstOrCreate(['nama'=>'Pengurusan Pentadbiran Negeri'], ['singkatan'=>'PPN']);
        $ptj = Ptj::firstOrCreate(['kod_ptj'=>'41620101'], ['nama'=>'JPNT Ujian','kategori'=>'JPNT','daerah'=>'JPNT']);
        KodAktiviti::firstOrCreate(['kod_aktiviti'=>'010801'], ['aktiviti_kewangan_id'=>$activity->id]);
        RujukanOs::firstOrCreate(['kod_objek'=>'11000','butiran_perbelanjaan'=>'Gaji Ujian']);
        $user = User::factory()->create(['is_active'=>true, 'ptj_id'=>$ptj->id, 'google_subject'=>'history-'.$role->value]);
        $user->penugasanPeranan()->create(['peranan'=>$role, 'ptj_id'=>$role === Peranan::Superadmin ? null : $ptj->id,
            'aktiviti_kewangan_id'=>$role === Peranan::Superadmin ? null : $activity->id]);
        $this->actingAs($user->fresh())->withSession(['abm_authenticated_at'=>now()->timestamp, 'abm_last_activity'=>now()->timestamp,
            'abm_access_revision'=>$user->fresh()->access_revision]);
        return $user;
    }

    private function row(int $month, mixed $annual, string $ptj = '41620101', string $code = '010801'): array
    {
        return ['PPN', $ptj, 'JPNT (asal)', $code, '11000', 'Gaji Ujian', $month, 900, 100, $annual, 10];
    }

    private function upload(array $rows, int $year = 2024, bool $optional = false)
    {
        $path = tempnam(sys_get_temp_dir(), 'abm-hist-');
        $this->paths[] = $path;
        $writer = new Writer();
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName((string) $year);
        $headers = BacaPerbelanjaanSejarah::HEADERS;
        if ($optional) $headers[] = 'Permohonan';
        $writer->addRow(Row::fromValues($headers));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($optional ? [...$row, 'NOT IMPORTED'] : $row));
        }
        $writer->close();
        return $this->post(route('historical.store'), ['tahun'=>$year,
            'catatan_sumber'=>'Sumber sintetik akhir tahun', 'fail'=>new UploadedFile($path, 'source.xlsx', null, null, true)]);
    }

    private function verify(int $id)
    {
        return $this->post(route('historical.verify', $id), ['lengkap'=>1,'alasan'=>'Sumber sintetik lengkap dan disemak']);
    }

    private function capture(string $name, $response): void
    {
        if (getenv('ABM_UI_CAPTURE') !== '1') return;
        $directory = storage_path('app/ui-qa');
        if (!is_dir($directory)) mkdir($directory, 0775, true);
        file_put_contents($directory.'/'.$name.'.html', preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time() + 1800).'"', str_replace('http://localhost', 'http://127.0.0.1:4173', $response->getContent())));
    }

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            if (is_file($path)) unlink($path);
        }
        parent::tearDown();
    }

    public function test_preview_verification_and_full_replacement_use_only_december_cumulative_amount(): void
    {
        $actor = $this->actor();
        $this->capture('historical-import', $this->get(route('historical.index'))->assertOk()->assertSee('Perbelanjaan Terdahulu'));
        $this->upload([$this->row(11, 100), $this->row(12, '800.25')], optional:true)->assertSessionHasNoErrors()->assertRedirect();
        $id = DB::table(ImportPerbelanjaanSejarah::IMPORT)->value('id');
        $this->assertDatabaseHas(ImportPerbelanjaanSejarah::IMPORT, ['id'=>$id,'status'=>'draf','bil_baris'=>1,
            'jumlah_belanja'=>'800.25','bil_bukan_disember'=>1,'bil_ralat'=>0]);
        $this->assertDatabaseHas(ImportPerbelanjaanSejarah::DETAIL, ['import_id'=>$id,'belanja_bersih'=>'800.25','belanja_bulanan'=>'10.00','peruntukan_kemaskini'=>'900.00']);
        $this->capture('historical-preview', $this->get(route('historical.show', $id))->assertOk()->assertSee('800.25')->assertSee('Pengesahan Data Akhir Tahun'));
        $this->assertSame(0, app(ImportPerbelanjaanSejarah::class)->disahkan()->count());
        $this->post(route('historical.verify', $id), ['alasan'=>'Tidak lengkap'])->assertSessionHasErrors('lengkap');
        $this->verify($id)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, app(ImportPerbelanjaanSejarah::class)->disahkan()->count());
        $this->upload([$this->row(12, '800.25')])->assertSessionHasErrors('fail');
        $this->upload([$this->row(12, '850.00')])->assertSessionHasNoErrors()->assertRedirect();
        $replacement = DB::table(ImportPerbelanjaanSejarah::IMPORT)->max('id');
        // The sixth POST in the shared five-per-minute throttle must wait.
        $this->verify($replacement)->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->verify($replacement)->assertSessionHasNoErrors()->assertRedirect();
        $this->travelBack();
        $this->assertDatabaseHas(ImportPerbelanjaanSejarah::IMPORT, ['id'=>$id,'status'=>'diganti']);
        $this->assertDatabaseHas(ImportPerbelanjaanSejarah::IMPORT, ['id'=>$replacement,'status'=>'disahkan','menggantikan_id'=>$id,'disahkan_oleh'=>$actor->id]);
        $this->assertSame('850.00', (string) app(ImportPerbelanjaanSejarah::class)->disahkan()->sum('belanja_bersih'));
        $this->assertDatabaseCount(ImportPerbelanjaanSejarah::DETAIL, 2);
        $this->assertDatabaseHas('rekod_audit',['tindakan'=>'perbelanjaan_sejarah.disahkan','pelaku_id'=>$actor->id,'id_entiti'=>(string)$replacement]);
        $this->assertDatabaseCount('bidaan', 0);
        $this->assertDatabaseCount('anggaran', 0);
    }

    public function test_invalid_rows_and_duplicate_december_records_never_become_eligible(): void
    {
        $this->actor();
        $this->upload([$this->row(12, '0'), $this->row(12, 90), $this->row(12, 25,'99999999'), $this->row(12,null,'41620101','010802')])
            ->assertSessionHasNoErrors()->assertRedirect();
        $id=DB::table(ImportPerbelanjaanSejarah::IMPORT)->value('id');
        $this->assertDatabaseHas(ImportPerbelanjaanSejarah::IMPORT,['id'=>$id,'bil_baris'=>1,'bil_ralat'=>3,'jumlah_belanja'=>'0.00']);
        $this->capture('historical-invalid', $this->get(route('historical.show',$id))->assertOk()->assertSee('Ralat Import')->assertSee('bertindih')->assertSee('99999999'));
        $this->verify($id)->assertSessionHasErrors('pengesahan');
        $this->assertSame(0, app(ImportPerbelanjaanSejarah::class)->disahkan()->count());
    }

    public function test_non_admin_cannot_read_or_mutate_historical_admin_records(): void
    {
        $this->actor(Peranan::PenyediaBidaan);
        $this->get(route('historical.index'))->assertForbidden();
        $this->get(route('historical.show', 1))->assertForbidden();
        $this->post(route('historical.store'), [])->assertForbidden();
        $this->post(route('historical.verify', 1), [])->assertForbidden();
        $this->assertDatabaseCount(ImportPerbelanjaanSejarah::IMPORT, 0);
    }
}
