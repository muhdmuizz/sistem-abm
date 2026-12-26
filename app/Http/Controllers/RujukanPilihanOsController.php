<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Models\RujukanOs;
use App\Services\RujukanPilihanOs;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class RujukanPilihanOsController extends Controller
{
    public function __construct(private RujukanPilihanOs $service) {}

    private function context(Request $request, int $os, ?string $group = null, bool $readOnly = false): array
    {
        $scope = app(\App\Services\SkopRujukan::class);
        abort_unless($readOnly ? $scope->canView($request->user()) : $scope->canManage($request->user()),403);
        $os = RujukanOs::findOrFail($os);
        if ($readOnly) $scope->authoriseOs($request->user(), $os);
        $groups = RujukanPilihanOs::groupsFor($os);
        abort_unless($groups !== [],404);
        $group ??= $groups[0];
        abort_unless(in_array($group,$groups,true),404);
        return [$os,$group,$groups];
    }

    public function index(Request $request,int $os)
    {
        $query = $request->validate(['kumpulan'=>'nullable|string|max:60','q'=>'nullable|string|max:255','status'=>'nullable|in:aktif,nyahaktif','page'=>'nullable|integer|min:1']);
        [$os,$group,$groups] = $this->context($request,$os,$query['kumpulan'] ?? null, true);
        $canManage = app(\App\Services\SkopRujukan::class)->canManage($request->user());
        $rows = collect(array_values($this->service->rows($group)))->filter(function ($r) use ($query) {
            if (($query['status'] ?? null) === 'aktif' && $r->nyahaktif_pada !== null) return false;
            if (($query['status'] ?? null) === 'nyahaktif' && $r->nyahaktif_pada === null) return false;
            $q = trim($query['q'] ?? '');
            return $q === '' || mb_stripos($r->nama,$q) !== false || mb_stripos($r->kanonik,$q) !== false;
        })->values();
        $page = min((int)($query['page'] ?? 1),max(1,(int)ceil($rows->count()/25)));
        $records = new LengthAwarePaginator($rows->forPage($page,25)->values(),$rows->count(),25,$page,['path'=>$request->url(),'query'=>$query]);
        return view('abm.os-options.index',compact('os','group','groups','records','query','canManage'));
    }

    public function create(Request $request,int $os,string $group)
    {
        [$os,$group] = $this->context($request,$os,$group);
        abort_unless($this->service->groupInfo($group)[4],422);
        return view('abm.os-options.form',['os'=>$os,'group'=>$group,'row'=>null]);
    }

    public function store(Request $request,int $os,string $group)
    {
        [$os,$group] = $this->context($request,$os,$group);
        $data = $request->validate(['nama'=>['required','string','max:255','regex:/[^0-9\\s]/u'], 'rujukan_kelulusan'=>'required|string|max:1000','alasan'=>'required|string|max:1000']);
        $this->service->create($group,$data['nama'],$data['rujukan_kelulusan'],$data['alasan']);
        return $this->backToIndex($os,$group,'Rujukan baharu disimpan.');
    }

    public function edit(Request $request,int $os,string $group,string $key)
    {
        [$os,$group] = $this->context($request,$os,$group);
        $row = $this->service->row($group,$key); $revision = $this->service->revision($row);
        return view('abm.os-options.form',compact('os','group','row','key','revision'));
    }

    public function update(Request $request,int $os,string $group,string $key)
    {
        [$os,$group] = $this->context($request,$os,$group);
        $data = $request->validate(['nama'=>'required|string|max:255','semakan'=>'required|string|size:64','alasan'=>'required|string|max:1000']);
        $this->service->change($group,$key,$data['semakan'],'pinda',$data['nama'],$data['alasan']);
        return $this->backToIndex($os,$group,'Pindaan rujukan disimpan.');
    }

    public function confirm(Request $request,int $os,string $group,string $key,string $action)
    {
        [$os,$group] = $this->context($request,$os,$group);
        $row = $this->service->row($group,$key);
        abort_unless($action === ($row->nyahaktif_pada === null ? 'nyahaktifkan' : 'aktifkan-semula') || ($action === 'padam' && !$row->sumber_asal && $row->digunakan_pada === null),409);
        $revision = $this->service->revision($row);
        [$label,$icon,$message] = \App\Services\KitarHayatRujukanOrganisasi::TINDAKAN[$action];
        return view('abm.os-options.lifecycle',compact('os','group','row','key','revision','action','label','icon','message'));
    }

    public function apply(Request $request,int $os,string $group,string $key,string $action)
    {
        [$os,$group] = $this->context($request,$os,$group);
        $data = $request->validate(['semakan'=>'required|string|size:64','alasan'=>'required|string|max:1000','disahkan'=>'required|accepted']);
        $this->service->change($group,$key,$data['semakan'],$action,null,$data['alasan']);
        return $this->backToIndex($os,$group,'Status rujukan dikemas kini.');
    }

    private function backToIndex(RujukanOs $os,string $group,string $message)
    {
        return redirect()->route('os-options.index',[$os,'kumpulan'=>$group])->with('status',$message);
    }
}
