<?php
namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Services\UrusRujukanRpm;
use App\Services\KitarHayatRujukanOrganisasi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class RujukanRpmController extends Controller
{
    public function __construct(private UrusRujukanRpm $service) {}
    private function admin(Request $r): void { abort_unless($r->user()->penugasanPeranan()->where('peranan',Peranan::Superadmin)->exists(),403); }
    public function index(Request $r)
    {
        $scope = app(\App\Services\SkopRujukan::class); abort_unless($scope->canView($r->user()), 403);
        $canManage = $scope->canManage($r->user()); $query=$r->validate(['jenis'=>'nullable|in:teras,strategi,prakarsa','q'=>'nullable|string|max:255','status'=>'nullable|in:aktif,nyahaktif']);
        $level=$query['jenis'] ?? 'teras'; [$table,$title,$fk,$parent]=$this->service->level($level);
        $q=DB::table($table);
        if (!empty($query['q'])) { $term='%'.trim($query['q']).'%';$q->where(fn($row)=>$row->where('tajuk','ilike',$term)->orWhere('nama_paparan','ilike',$term)); }
        if (($query['status'] ?? null)==='aktif') $q->whereNull('nyahaktif_pada');
        if (($query['status'] ?? null)==='nyahaktif') $q->whereNotNull('nyahaktif_pada');
        if ($fk) $q->orderBy($fk);
        $records=$q->orderBy('nombor')->paginate(25)->withQueryString();
        $parents=$parent?DB::table($parent)->whereIn('id',$records->pluck($fk))->get()->keyBy('id'):collect();
        return view('abm.rpm.index',compact('query','level','title','fk','parents','records','canManage'));
    }
    public function create(Request $r,string $level)
    {
        $this->admin($r); [, $title,$fk,$parent]=$this->service->level($level);
        $parents=$parent?DB::table($parent)->whereNull('nyahaktif_pada')->orderBy('nombor')->get():collect();
        if ($level==='prakarsa') { $parents=$parents->filter(fn($p)=>DB::table('teras_strategik')->where('id',$p->teras_strategik_id)->whereNull('nyahaktif_pada')->exists()); }
        return view('abm.rpm.form',['level'=>$level,'title'=>$title,'fk'=>$fk,'parents'=>$parents,'row'=>null]);
    }
    public function store(Request $r,string $level)
    {
        $this->admin($r); [,,$fk]=$this->service->level($level);
        $data=$r->validate(['nama'=>'required|string|max:1000','nombor'=>'required|integer|min:1|max:9999','induk'=>$fk?'required|integer|min:1':'prohibited','rujukan_kelulusan'=>'required|string|max:1000','alasan'=>'required|string|max:1000']);
        $this->service->create($level,$data);return $this->backToIndex($level);
    }
    public function edit(Request $r,string $level,int $id)
    {
        $this->admin($r); [,$title,$fk]=$this->service->level($level);$row=$this->service->row($level,$id);$revision=$this->service->revision($row);
        return view('abm.rpm.form',compact('level','title','row','revision','fk'));
    }
    public function update(Request $r,string $level,int $id)
    {
        $this->admin($r);$data=$r->validate(['nama'=>'required|string|max:1000','semakan'=>'required|string|size:64','alasan'=>'required|string|max:1000']);
        $this->service->change($level,$id,$data['semakan'],'pinda',$data['nama'],$data['alasan']);return $this->backToIndex($level);
    }
    public function confirm(Request $r,string $level,int $id,string $action)
    {
        $this->admin($r);$row=$this->service->row($level,$id);
        abort_unless($action===($row->nyahaktif_pada===null?'nyahaktifkan':'aktifkan-semula') || ($action==='padam'&&$this->service->canDelete($level,$row)),409);
        $revision=$this->service->revision($row);[$label,$icon,$message]=KitarHayatRujukanOrganisasi::TINDAKAN[$action];
        return view('abm.rpm.lifecycle',compact('level','row','revision','action','label','icon','message'));
    }
    public function apply(Request $r,string $level,int $id,string $action)
    {
        $this->admin($r);$data=$r->validate(['semakan'=>'required|string|size:64','alasan'=>'required|string|max:1000','disahkan'=>'required|accepted']);
        $this->service->change($level,$id,$data['semakan'],$action,null,$data['alasan']);return $this->backToIndex($level);
    }
    private function backToIndex(string $level) { return redirect()->route('rpm.index',['jenis'=>$level])->with('status','Rujukan RPM dikemas kini.'); }
}
