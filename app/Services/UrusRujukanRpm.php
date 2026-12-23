<?php
namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Models\ProgramAktiviti;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Prospective lifecycle, never replace a historical RPM identity or rewrite source titles. */
final class UrusRujukanRpm
{
    public const LEVELS = [
        'teras'=>['teras_strategik','Teras Strategik',null,null,'strategi_rpm','teras_strategik_id','teras_strategik_id'],
        'strategi'=>['strategi_rpm','Strategi','teras_strategik_id','teras_strategik','prakarsa_rpm','strategi_id','strategi_id'],
        'prakarsa'=>['prakarsa_rpm','Prakarsa','strategi_id','strategi_rpm',null,null,'prakarsa_id'],
    ];
    public function __construct(private JejakAudit $audit,private KawalanPenyediaanKewangan $guard) {}
    public function level(string $level): array { return self::LEVELS[$level] ?? abort(404); }
    public function row(string $level,int $id): object { return DB::table($this->level($level)[0])->where('id',$id)->first() ?? abort(404); }
    public function revision(object $row): string { return hash('sha256',json_encode([(int)$row->id,(int)$row->semakan,$row->digunakan_pada],JSON_THROW_ON_ERROR)); }
    public function canDelete(string $level,object $row): bool
    {
        [, , , ,$child,$childFk,$programFk]=$this->level($level);
        return !$row->sumber_asal && $row->digunakan_pada===null
            && (!$child || !DB::table($child)->where($childFk,$row->id)->exists())
            && !DB::table('program_aktiviti')->where($programFk,$row->id)->exists();
    }
    private function lock(): void
    {
        abort_unless($this->guard->actor()->penugasanPeranan->contains('peranan',Peranan::Superadmin),403);
        DB::select('select pg_advisory_xact_lock(41620101, 8020)');
    }
    public function create(string $level,array $data): void
    {
        DB::transaction(function () use ($level,$data){
            $this->lock();
            $this->audit->jalankan(Peranan::Superadmin,function () use ($level,$data){
                [$table,,$fk,$parent]=$this->level($level);
                $identity=['nombor'=>(int)$data['nombor']];
                if ($fk) {
                    $parentRow=DB::table($parent)->where('id',$data['induk'] ?? 0)->whereNull('nyahaktif_pada')->first();
                    if (!$parentRow || ($level==='prakarsa' && DB::table('teras_strategik')->where('id',$parentRow->teras_strategik_id)->whereNotNull('nyahaktif_pada')->exists())) {
                        throw ValidationException::withMessages(['induk'=>'Pilih rujukan induk yang aktif.']);
                    }
                    $identity[$fk]=(int)$parentRow->id;
                }
                if (DB::table($table)->where($identity)->exists()) { throw ValidationException::withMessages(['nombor'=>'Nombor rujukan ini telah digunakan dalam skop induk.']); }
                $new=$identity+['tajuk'=>trim($data['nama']),'sumber_asal'=>false,'rujukan_kelulusan'=>trim($data['rujukan_kelulusan']),'created_at'=>now()->toIso8601String(),'updated_at'=>now()->toIso8601String()];
                $id=DB::table($table)->insertGetId($new);
                return new PeristiwaAudit('rpm.reference.created',$table,(string)$id,[],$new,$data['alasan'],true);
            });
        });
    }
    public function change(string $level,int $id,string $revision,string $action,?string $label,string $reason): void
    {
        DB::transaction(function () use ($level,$id,$revision,$action,$label,$reason){
            $this->lock();
            $this->audit->jalankan(Peranan::Superadmin,function () use ($level,$id,$revision,$action,$label,$reason){
                [$table]=$this->level($level);$row=$this->row($level,$id);
                abort_unless(hash_equals($this->revision($row),$revision),409,'Rujukan berubah. Muat semula.');
                $before=['nama_paparan'=>$row->nama_paparan,'nyahaktif_pada'=>$row->nyahaktif_pada];
                if ($action==='pinda') { $after=['nama_paparan'=>trim((string)$label)]; }
                elseif ($action==='padam') {
                    abort_unless($this->canDelete($level,$row),409,'Rujukan asal atau berkaitan rekod lain tidak boleh dipadam.');
                    DB::table($table)->where('id',$id)->delete();
                    return new PeristiwaAudit('rpm.reference.deleted',$table,(string)$id,(array)$row,[],$reason,true);
                } else {
                    abort_unless($action===($row->nyahaktif_pada===null?'nyahaktifkan':'aktifkan-semula'),409);
                    $after=['nyahaktif_pada'=>$row->nyahaktif_pada===null?now()->toIso8601String():null];
                }
                DB::table($table)->where('id',$id)->update($after+['semakan'=>(int)$row->semakan+1,'updated_at'=>now()]);
                return new PeristiwaAudit('rpm.reference.'.$action,$table,(string)$id,$before,$after,$reason,true);
            });
        });
    }
    public function validateProgram(array $metadata,?ProgramAktiviti $old): void
    {
        DB::select('select pg_advisory_xact_lock_shared(41620101, 8020)');
        $retained=$old!==null;
        foreach (self::LEVELS as [,,,,,,$fk]) { $retained=$retained && (int)($old?->{$fk} ?? 0)===(int)$metadata[$fk]; }
        foreach (self::LEVELS as [$table,,,,,,$fk]) {
            $row=DB::table($table)->where('id',$metadata[$fk])->first();
            if (!$row || (!$retained && $row->nyahaktif_pada!==null)) { throw ValidationException::withMessages(['rekod.maklumat.'.$fk=>'Pilih rujukan RPM aktif untuk penggunaan baharu.']); }
            if (!$row->sumber_asal && $row->digunakan_pada===null) { DB::table($table)->where('id',$row->id)->whereNull('digunakan_pada')->update(['digunakan_pada'=>now()]); }
        }
    }
}
