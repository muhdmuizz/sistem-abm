<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\PermohonanPendaftaran;
use App\Models\Ptj;
use App\Models\TempatBertugas;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class UrusPermohonanPendaftaran
{
    public function __construct(
        private AksesPermohonanPendaftaran $access,
        private PengurusanPengguna $users,
        private JejakAudit $audit,
    ) {}

    public function activities(User $actor)
    {
        $ids = $actor->penugasanPeranan()->whereIn('peranan', [Peranan::PenyediaBidaan->value, Peranan::PenolongPenyediaBidaan->value])
            ->where('ptj_id',$actor->ptj_id)->pluck('aktiviti_kewangan_id')->unique();
        return AktivitiKewangan::whereIn('id',$ids)->whereNull('nyahaktif_pada')->susunHierarki()->get()
            ->filter(fn ($a) => $this->access->perananPemohon($actor, $actor->ptj_id, $a->id) !== null)->values();
    }

    private function actor(bool $admin = false): User
    {
        $actor = User::whereKey(Auth::id())->lockForUpdate()->first();
        $profile=request()->attributes->get(UjiPeranan::PROFILE);
        $operator=request()->attributes->get(UjiPeranan::ACTOR);
        $sandbox=$actor && $profile?->id===$actor->id && UjiPeranan::isSynthetic($actor) && $operator && app(UjiPeranan::class)->available($operator);
        $authenticated=session('abm_authenticated_at'); $active=session('abm_last_activity'); $now=now()->timestamp;
        abort_unless($actor && $actor->is_active && $actor->ptj_id !== null && ($sandbox || filled($actor->google_subject))
            && session('abm_access_revision') === $actor->access_revision && $actor->penugasanPeranan()->exists()
            && is_int($authenticated) && is_int($active) && $authenticated <= $active && $active <= $now
            && $now-$authenticated<28800 && $now-$active<1800,403);
        abort_if($admin && !$this->users->bolehUrus($actor),403);
        return $actor;
    }

    private function scope(int $ptjId, int $activityId, int $placeId): void
    {
        $ptj = Ptj::whereKey($ptjId)->whereNull('nyahaktif_pada')->sharedLock()->first();
        $activity = AktivitiKewangan::whereKey($activityId)->whereNull('nyahaktif_pada')->sharedLock()->first();
        $place = TempatBertugas::whereKey($placeId)->where('ptj_id',$ptjId)->whereNull('nyahaktif_pada')->sharedLock()->first();
        if (!$ptj || !$activity || !$place || !$activity->membenarkanPtj($ptjId)
            || !$activity->membenarkanTempat($placeId) || !RujukanIpg::allowsActivity($ptj,$activity)
            || !RujukanIpg::allowsWorkplaceActivity($place,$activity)) {
            throw ValidationException::withMessages(['tempat_bertugas_id'=>'Pilih Aktiviti Kewangan dan Tempat Bertugas aktif dalam skop PTJ.']);
        }
    }

    public function create(array $input): PermohonanPendaftaran
    {
        $data=Validator::make($input,[
            'nama'=>['required','string','max:255'], 'email'=>['required','email','max:255'],
            'aktiviti_kewangan_id'=>['required','integer','min:1'], 'tempat_bertugas_id'=>['required','integer','min:1'],
        ])->validate();
        $name=trim($data['nama']); $email=strtolower(trim($data['email']));
        $domain=substr(strrchr($email,'@') ?: '',1);
        $operator=request()->attributes->get(UjiPeranan::ACTOR);
        $syntheticAllowed=$operator && app(UjiPeranan::class)->available($operator) && str_ends_with($email,UjiPeranan::PROFILE_DOMAIN);
        if ($name==='' || (!$syntheticAllowed && (!in_array($domain,config('google.workspace_domains',[]),true)
            || str_ends_with($email,UjiPeranan::PROFILE_DOMAIN)))) {
            throw ValidationException::withMessages(['email'=>'Gunakan nama dan e-mel MyGovUC rasmi yang sah.']);
        }
        try {
            return DB::transaction(function () use ($name,$email,$data) {
                DB::select('select pg_advisory_xact_lock(41620101, 8010)');
                $actor=$this->actor();
                $ptjId=$actor->ptj_id; $activityId=(int)$data['aktiviti_kewangan_id']; $placeId=(int)$data['tempat_bertugas_id'];
                $role=$this->access->perananPemohon($actor,$ptjId,$activityId);
                abort_unless($role,403);
                $this->scope($ptjId,$activityId,$placeId);
                $request=new PermohonanPendaftaran;
                $this->audit->jalankan($role,function () use ($request,$actor,$role,$name,$email,$ptjId,$activityId,$placeId) {
                    $request->forceFill(['pemohon_id'=>$actor->id,'peranan_pemohon'=>$role->value,'nama'=>$name,'email'=>$email,
                        'ptj_id'=>$ptjId,'aktiviti_kewangan_id'=>$activityId,'tempat_bertugas_id'=>$placeId,'status'=>'menunggu'])->save();
                    return $this->event('access.registration_requested',$request,[],['status'=>'menunggu','pemohon_id'=>$actor->id,'peranan_pemohon'=>$role->value],
                        'Permohonan penugasan Penyedia Anggaran.');
                });
                return $request;
            },3);
        } catch (QueryException $e) {
            if ($e->getCode()==='23505') {
                throw ValidationException::withMessages(['email'=>'Permohonan untuk penugasan ini sudah menunggu kelulusan.']);
            }
            throw $e;
        }
    }

    public function decide(int $id, string $action, string $reason): void
    {
        $reason=trim($reason);
        Validator::make(['alasan'=>$reason],['alasan'=>'required|string|max:1000'])->validate();
        abort_unless(in_array($action,['diluluskan','ditolak','ditarik_balik'],true),404);
        try {
            DB::transaction(function () use ($id,$action,$reason) {
                DB::select('select pg_advisory_xact_lock(41620101, 8010)');
                $request=PermohonanPendaftaran::whereKey($id)->lockForUpdate()->firstOrFail();
                // Match the existing user administration lock order. Never replace a user's existing roles.
                $targetId=User::whereRaw('lower(email) = ?',[$request->email])->value('id');
                User::whereIn('id',array_filter([Auth::id(),$request->pemohon_id,$targetId]))->orderBy('id')->lockForUpdate()->get();
                $actor=$this->actor($action!=='ditarik_balik');
                $role=Peranan::Superadmin;
                if ($action==='ditarik_balik') {
                    abort_unless($request->pemohon_id===$actor->id,403);
                    $role=$this->access->perananPemohon($actor,$request->ptj_id,$request->aktiviti_kewangan_id);
                    abort_unless($role,403);
                }
                abort_unless($request->status==='menunggu',409,'Permohonan ini telah diputuskan.');
                $this->audit->jalankan($role,function () use ($request,$actor,$action,$reason) {
                    $target=null; $assignment=null; $created=false;
                    if ($action==='diluluskan') {
                        $requester=User::findOrFail($request->pemohon_id);
                        if (!$this->access->perananPemohon($requester,$request->ptj_id,$request->aktiviti_kewangan_id)) {
                            throw ValidationException::withMessages(['alasan'=>'Skop pemohon tidak lagi sah. Tolak permohonan ini dan minta permohonan baharu.']);
                        }
                        $this->scope($request->ptj_id,$request->aktiviti_kewangan_id,$request->tempat_bertugas_id);
                        $synthetic=str_ends_with($request->email,UjiPeranan::PROFILE_DOMAIN);
                        $domain=substr(strrchr($request->email,'@') ?: '',1);
                        if (($synthetic && !app(UjiPeranan::class)->available($actor))
                            || (!$synthetic && !in_array($domain,config('google.workspace_domains',[]),true))) {
                            throw ValidationException::withMessages(['alasan'=>'Domain e-mel tidak lagi dibenarkan.']);
                        }
                        $target=User::whereRaw('lower(email) = ?',[$request->email])->lockForUpdate()->first();
                        if ($target) {
                            if (!$target->is_active || $target->ptj_id!==$request->ptj_id || $target->tempat_bertugas_id!==$request->tempat_bertugas_id
                                || mb_strtolower(trim($target->name))!==mb_strtolower(trim($request->nama))) {
                                throw ValidationException::withMessages(['alasan'=>'Identiti, organisasi atau status akaun sedia ada tidak sepadan. Semak Senarai Pengguna terlebih dahulu.']);
                            }
                        } else {
                            $target=new User;
                            $target->forceFill(['name'=>$request->nama,'email'=>$request->email,'is_active'=>true,'ptj_id'=>$request->ptj_id,
                                'tempat_bertugas_id'=>$request->tempat_bertugas_id])->save();
                            $created=true;
                        }
                        if ($target->penugasanPeranan()->where('peranan',Peranan::PenyediaAnggaran->value)
                            ->where('ptj_id',$request->ptj_id)->where('aktiviti_kewangan_id',$request->aktiviti_kewangan_id)
                            ->where(fn ($q)=>$q->whereNull('tempat_bertugas_id')->orWhere('tempat_bertugas_id',$request->tempat_bertugas_id))->exists()) {
                            throw ValidationException::withMessages(['alasan'=>'Penugasan ini sudah tersedia. Tolak permohonan pendua.']);
                        }
                        $assignment=$target->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaAnggaran->value,'ptj_id'=>$request->ptj_id,
                            'aktiviti_kewangan_id'=>$request->aktiviti_kewangan_id,'tempat_bertugas_id'=>$request->tempat_bertugas_id]);
                        if (!$created) {
                            $target->increment('access_revision');
                            DB::table('sessions')->where('user_id',$target->id)->delete();
                        }
                    }
                    $request->forceFill(['status'=>$action,'pelaku_keputusan_id'=>$actor->id,'alasan_keputusan'=>$reason,
                        'diputuskan_pada'=>now(),'pengguna_diluluskan_id'=>$target?->id,'penugasan_diluluskan_id'=>$assignment?->id])->save();
                    $eventAction=match($action) {
                        'diluluskan'=>'access.registration_approved','ditolak'=>'access.registration_rejected',default=>'access.registration_withdrawn',
                    };
                    return $this->event($eventAction,$request,['status'=>'menunggu'],[
                        'status'=>$action,'pemohon_id'=>$request->pemohon_id,'peranan_pemohon'=>$request->peranan_pemohon,
                        'pengguna_id'=>$target?->id,'penugasan_id'=>$assignment?->id,'akaun_baharu'=>$created,
                        'peranan'=>$assignment?->peranan?->value,
                    ],$reason);
                });
            },3);
        } catch (QueryException $e) {
            if ($e->getCode()==='23505') {
                throw ValidationException::withMessages(['alasan'=>'Akaun atau penugasan telah berubah. Muat semula dan semak sebelum meluluskan.']);
            }
            throw $e;
        }
    }

    private function event(string $action,PermohonanPendaftaran $request,array $before,array $after,string $reason): PeristiwaAudit
    {
        return new PeristiwaAudit($action,PermohonanPendaftaran::class,(string)$request->id,$before,$after,$reason,true,
            ptjId:$request->ptj_id,aktivitiId:$request->aktiviti_kewangan_id,tempatBertugasId:$request->tempat_bertugas_id);
    }
}
