<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\PemetaanOs;
use App\Models\Ptj;
use App\Models\TempatBertugas;
use App\Services\RujukanStrukturBerkitaran;
use App\Services\UrusRujukanOrganisasi;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class RujukanStrukturController extends Controller
{
    public function __construct(private RujukanStrukturBerkitaran $service) {}
    private function admin(Request $request): void
    {
        abort_unless($request->user()->penugasanPeranan()->where('peranan',Peranan::Superadmin)->exists(),403);
    }
    public function index(Request $request)
    {
        $scope = app(\App\Services\SkopRujukan::class);
        abort_unless($scope->canView($request->user()), 403);
        $canManage = $scope->canManage($request->user());
        $filters=$request->validate(['aktiviti'=>'nullable|integer|min:1','q'=>'nullable|string|max:255']);
        $query=PemetaanOs::with(['kodAktiviti','aktivitiKewangan','rujukanOs']);
        if (!$canManage) {
            $mappings = $scope->mappings($request->user());
            $query->whereIn('id', $mappings->pluck('id'));
        }
        if (!empty($filters['aktiviti'])) {
            $selected = AktivitiKewangan::find($filters['aktiviti']);
            if (!$selected || (!$canManage && !$mappings->contains('aktiviti_kewangan_id',$selected->id))) $query->whereRaw('1 = 0');
            else $query->where('aktiviti_kewangan_id',$selected->idPemetaan());
        }
        if (!empty($filters['q'])) {
            $term='%'.trim($filters['q']).'%';
            $query->where(fn($q)=>$q->whereHas('kodAktiviti',fn($k)=>$k->where('kod_aktiviti','ilike',$term))
                ->orWhereHas('rujukanOs',fn($k)=>$k->where('kod_objek','ilike',$term)->orWhere('butiran_perbelanjaan','ilike',$term))
                ->orWhereExists(fn($v)=>$v->selectRaw('1')->from(RujukanStrukturBerkitaran::TABLE)->whereColumn('rujukan_id','pemetaan_os.id')->where('jenis','pemetaan')->whereNull('kitaran_id')->whereRaw("data->>'kod_aktiviti' ilike ?",[$term])));
        }
        $records=$query->orderBy('aktiviti_kewangan_id')->orderBy('id')->paginate(25)->withQueryString();
        $activities=AktivitiKewangan::orderBy('nama')->when(!$canManage, fn ($q) => $q->whereIn('id', $mappings->pluck('aktiviti_kewangan_id')->unique()))->get(['id','nama']);
        return view('abm.structure.index',compact('records','activities','filters','canManage'));
    }
    private function record(string $kind,int $id)
    {
        return match($kind){'ptj'=>Ptj::findOrFail($id),'tempat-bertugas'=>TempatBertugas::findOrFail($id),
            'pemetaan'=>PemetaanOs::with(['kodAktiviti','aktivitiKewangan','rujukanOs'])->findOrFail($id),default=>abort(404)};
    }
    public function form(Request $request,string $kind,int $id)
    {
        $this->admin($request);$record=$this->record($kind,$id);
        $before=match($kind){'ptj'=>$this->service->ptj($record),'pemetaan'=>$this->service->mapping($record),default=>['jenis'=>$record->jenis,'ptj_id'=>$record->ptj_id]};
        $districts=app(UrusRujukanOrganisasi::class)->daerah();
        $ptjs=Ptj::whereNull('nyahaktif_pada')->susunHierarki()->get(['id','nama']);
        return view('abm.structure.form',compact('kind','id','record','before','districts','ptjs'));
    }
    public function preview(Request $request,string $kind,int $id)
    {
        $this->admin($request);$record=$this->record($kind,$id);
        $rules=['alasan'=>'required|string|max:1000']+match($kind){
            'ptj'=>['kod_ptj'=>['required','string','regex:/^[A-Za-z0-9]{8}$/D'],'kategori'=>['required',Rule::in(UrusRujukanOrganisasi::KATEGORI)],'daerah'=>['required',Rule::in(array_keys(app(UrusRujukanOrganisasi::class)->daerah()))]],
            'pemetaan'=>['kod_aktiviti'=>['required','string','regex:/^[0-9]{6}$/D']],
            'tempat-bertugas'=>['jenis'=>['required',Rule::in(array_keys(UrusRujukanOrganisasi::JENIS))],'ptj_id'=>'required|integer|exists:ptjs,id'],
        };
        $input=$request->validate($rules);
        $reason=$input['alasan'];unset($input['alasan']);
        $impact=$this->service->preview($kind,$id,$input);$confirmation=(string)Str::uuid();
        $request->session()->put('abm_structure_confirmation',['confirmation'=>$confirmation,'actor'=>$request->user()->id,'kind'=>$kind,'id'=>$id,'input'=>$input,'reason'=>$reason,'fingerprint'=>$impact['fingerprint']]);
        $labels=match($kind){
            'ptj'=>['kod_ptj'=>'Kod PTJ','kategori'=>'Kategori','daerah'=>'Daerah'],
            'pemetaan'=>['kod_aktiviti'=>'Kod Aktiviti'],
            'tempat-bertugas'=>['jenis'=>'Jenis Tempat Bertugas','ptj_id'=>'PTJ'],
        };
        $before=$impact['before'];$after=$impact['after'];
        if ($kind==='ptj') {
            $before['kategori']=$record->kategori;
            $after['kategori']=$input['kategori'];
        }
        $display=function(array $values) use($labels) {
            $result=[];
            foreach ($labels as $key=>$label) {
                $value=$values[$key]??null;
                $result[$label]=match($key){
                    'ptj_id'=>Ptj::find($value)?->nama ?? '—',
                    'jenis'=>UrusRujukanOrganisasi::JENIS[$value]??$value,
                    default=>$value,
                };
            }
            return $result;
        };
        $beforeDisplay=$display($before);$afterDisplay=$display($after);
        return view('abm.structure.preview',compact('kind','id','record','impact','confirmation','reason','beforeDisplay','afterDisplay'));
    }
    public function publish(Request $request,string $kind,int $id)
    {
        $this->admin($request);$data=$request->validate(['confirmation'=>'required|string','disahkan'=>'required|accepted']);
        $pending=$request->session()->pull('abm_structure_confirmation');
        abort_unless(is_array($pending)&&$pending['actor']===$request->user()->id&&$pending['kind']===$kind&&$pending['id']===$id&&hash_equals($pending['confirmation'],$data['confirmation']),409,'Semakan impak sudah tamat. Semak semula.');
        $this->service->publish($kind,$id,$pending['input'],$pending['fingerprint'],$pending['reason']);
        return redirect()->route($kind==='pemetaan'?'structure.index':'references',$kind==='pemetaan'?[]:['section'=>$kind])->with('status','Rujukan berkuat kuasa diterbitkan; Kitaran yang dilindungi kekal.');
    }
}
