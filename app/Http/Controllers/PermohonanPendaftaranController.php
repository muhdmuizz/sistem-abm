<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Models\PermohonanPendaftaran;
use App\Models\User;
use App\Models\TempatBertugas;
use App\Services\PengurusanPengguna;
use App\Services\UrusPermohonanPendaftaran;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class PermohonanPendaftaranController extends Controller
{
    private function requester(Request $request, UrusPermohonanPendaftaran $service)
    {
        $activities=$service->activities($request->user());
        abort_if($activities->isEmpty(),403);
        return $activities;
    }

    private function own(Request $request,UrusPermohonanPendaftaran $service,int $id): PermohonanPendaftaran
    {
        $activities=$this->requester($request,$service);
        return PermohonanPendaftaran::where('pemohon_id',$request->user()->id)
            ->where('ptj_id',$request->user()->ptj_id)->whereIn('aktiviti_kewangan_id',$activities->modelKeys())
            ->with(['ptj','aktivitiKewangan','tempatBertugas','pelakuKeputusan'])->findOrFail($id);
    }

    public function index(Request $request,UrusPermohonanPendaftaran $service)
    {
        $activities=$this->requester($request,$service);
        $rows=PermohonanPendaftaran::with(['ptj','aktivitiKewangan','tempatBertugas','pemohon'])
            ->where('pemohon_id',$request->user()->id)->where('ptj_id',$request->user()->ptj_id)
            ->whereIn('aktiviti_kewangan_id',$activities->modelKeys())->latest('id')->paginate(25);
        return view('abm.users.registration-index',['rows'=>$rows,'admin'=>false,'status'=>'']);
    }

    public function form(Request $request,UrusPermohonanPendaftaran $service)
    {
        $activities=$this->requester($request,$service);
        $ptj=$request->user()->ptj;
        $places=TempatBertugas::where('ptj_id',$ptj->id)->whereNull('nyahaktif_pada')
            ->when($activities->every(fn ($a)=>$a->skopTerhad()),fn ($q)=>$q->whereIn('id',$activities->pluck('tempat_bertugas_terhad_id')))
            ->orderBy('nama')->get();
        return view('abm.users.registration-form',compact('activities','ptj','places'));
    }

    public function store(Request $request,UrusPermohonanPendaftaran $service)
    {
        $this->requester($request,$service);
        try {
            $service->create($request->only(['nama','email','aktiviti_kewangan_id','tempat_bertugas_id']));
        } catch (QueryException $e) {
            Log::notice('abm.registration.request_failed',['sql_state'=>$e->getCode()]);
            return back()->withInput($request->only(['nama','email','aktiviti_kewangan_id','tempat_bertugas_id']))
                ->withErrors(['save'=>'Permohonan belum dihantar. Muat semula dan cuba lagi.']);
        }
        return redirect()->route('registration.index')->with('status','Permohonan dihantar kepada Superadmin.');
    }

    public function show(Request $request,UrusPermohonanPendaftaran $service,int $registration)
    {
        $entry=$this->own($request,$service,$registration);
        return view('abm.users.registration-detail',['entry'=>$entry,'admin'=>false]);
    }

    public function withdraw(Request $request,UrusPermohonanPendaftaran $service,int $registration)
    {
        $this->own($request,$service,$registration);
        $data=$request->validate(['alasan'=>'required|string|max:1000']);
        $service->decide($registration,'ditarik_balik',$data['alasan']);
        return redirect()->route('registration.index')->with('status','Permohonan ditarik balik.');
    }

    public function adminIndex(Request $request,PengurusanPengguna $service)
    {
        abort_unless($service->bolehUrus($request->user()),403);
        $filters=$request->validate(['status'=>'nullable|in:menunggu,diluluskan,ditolak,ditarik_balik']);
        // An explicitly empty status means all records; the absent filter defaults to pending.
        $status=array_key_exists('status',$filters)?(string)$filters['status']:'menunggu';
        $rows=PermohonanPendaftaran::with(['ptj','aktivitiKewangan','tempatBertugas','pemohon'])
            ->when($status!=='',fn($q)=>$q->where('status',$status))->latest('id')->paginate(25)->withQueryString();
        return view('abm.users.registration-index',['rows'=>$rows,'admin'=>true,'status'=>$status]);
    }

    public function adminShow(Request $request,PengurusanPengguna $service,int $registration)
    {
        abort_unless($service->bolehUrus($request->user()),403);
        $entry=PermohonanPendaftaran::with(['pemohon','ptj','aktivitiKewangan','tempatBertugas','pelakuKeputusan'])->findOrFail($registration);
        $coverage=$entry->status==='menunggu'?$this->decisionContext($entry):null;
        return response()->view('abm.users.registration-detail',['entry'=>$entry,'admin'=>true,'coverage'=>$coverage])->header('Cache-Control','private, no-store');
    }

    /** Advisory current registration context; adminShow authorises before querying. */
    private function decisionContext(PermohonanPendaftaran $entry): array
    {
        $scope=fn ($q)=>$q->where('peranan',Peranan::PenyediaAnggaran->value)
            ->where('ptj_id',$entry->ptj_id)->where('aktiviti_kewangan_id',$entry->aktiviti_kewangan_id);
        $accounts=User::query()->select(['id','name','email'])->where('is_active',true)
            ->whereHas('penugasanPeranan',$scope)
            ->with(['penugasanPeranan'=>fn ($q)=>$scope($q)->with('tempatBertugas:id,nama')])
            ->orderBy('name')->orderBy('id')->get()->map(function ($user) use ($entry) {
                $assignments=$user->penugasanPeranan;
                return ['name'=>$user->name,'email'=>$user->email,
                    'same'=>$assignments->contains(fn ($a)=>$a->tempat_bertugas_id===$entry->tempat_bertugas_id),
                    'wide'=>$assignments->contains(fn ($a)=>$a->tempat_bertugas_id===null),
                    'other'=>$assignments->filter(fn ($a)=>$a->tempat_bertugas_id!==null&&$a->tempat_bertugas_id!==$entry->tempat_bertugas_id)
                        ->pluck('tempatBertugas.nama')->filter()->unique()->sort()->values()->all()];
            });
        $target=User::query()->select(['id','name','email','is_active','ptj_id','tempat_bertugas_id'])
            ->whereRaw('lower(email) = ?',[$entry->email])->first();
        $applicant=null;
        if ($target) {
            $matching=$scope($target->penugasanPeranan())->where(fn ($q)=>$q->whereNull('tempat_bertugas_id')
                ->orWhere('tempat_bertugas_id',$entry->tempat_bertugas_id))->exists();
            $applicant=['active'=>$target->is_active,'matches'=>($target->ptj_id===$entry->ptj_id&&
                $target->tempat_bertugas_id===$entry->tempat_bertugas_id&&
                mb_strtolower(trim($target->name))===mb_strtolower(trim($entry->nama))),
                'matchingAssignment'=>$matching];
        }
        return ['accounts'=>$accounts,'total'=>$accounts->count(),'same'=>$accounts->where('same',true)->count(),
            'wide'=>$accounts->where('wide',true)->count(),'applicant'=>$applicant];
    }

    public function adminDecide(Request $request,PengurusanPengguna $users,UrusPermohonanPendaftaran $service,int $registration)
    {
        abort_unless($users->bolehUrus($request->user()),403);
        $data=$request->validate(['tindakan'=>'required|in:diluluskan,ditolak','alasan'=>'required|string|max:1000']);
        try {
            $service->decide($registration,$data['tindakan'],$data['alasan']);
        } catch (QueryException $e) {
            Log::notice('abm.registration.decision_failed',['sql_state'=>$e->getCode()]);
            return back()->withErrors(['save'=>'Keputusan belum disimpan. Muat semula dan semak permohonan.']);
        }
        return redirect()->route('users.registrations.show',$registration)->with('status','Keputusan permohonan disimpan.');
    }
}
