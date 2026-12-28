<?php

namespace App\Services;

use App\Models\Bidaan;
use App\Models\PemetaanOs;

/** Read-side attribution only. Never split an estimate across more than one possible activity code. */
final class PemetaanAnalisisBidaan
{
    private array $cache=[];

    public function __construct(private RujukanStrukturBerkitaran $structure) {}

    public function current(Bidaan $bid,int $reference): ?array
    {
        $key=$bid->kitaran_id.':'.$bid->aktiviti_kewangan_id.':'.$reference;
        if (array_key_exists($key,$this->cache)) return $this->cache[$key];
        $rows=PemetaanOs::untukPelaksanaan()->with('kodAktiviti')
            ->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$reference)->get();
        $codes=[];$labels=[];
        foreach ($rows as $row) {
            if (!$row->kodAktiviti || (int)$row->kodAktiviti->aktiviti_kewangan_id!==$bid->aktivitiKewangan->idPemetaan()) return $this->cache[$key]=null;
            $code=$this->structure->mapping($row,$bid->kitaran_id)['kod_aktiviti']??null;
            if (!is_string($code)||!preg_match('/^[0-9]{6}$/D',$code)) return $this->cache[$key]=null;
            $codes[$code]=$code;
            $labels[(string)$row->butiran_asal]=(string)$row->butiran_asal;
        }
        if (count($codes)!==1) return $this->cache[$key]=null;
        return $this->cache[$key]=['code'=>array_values($codes)[0],'source'=>count($labels)===1?array_values($labels)[0]:null];
    }

    /** Freeze display identities independently of the sealed financial content. */
    public function freeze(Bidaan $bid,array $snapshot): array
    {
        $rows=[];
        foreach ($snapshot['anggaran']??[] as $estimate) {
            $ref=(int)$estimate['rujukan_os_id'];
            $rows[(string)$estimate['id']]=['ref'=>$ref,'os'=>(string)$estimate['kod_os'],'mapping'=>$this->current($bid,$ref)];
        }
        return ['version'=>1,'activity'=>(int)$bid->aktiviti_kewangan_id,'rows'=>$rows];
    }

    /** Legacy immutable versions lacking this metadata remain unattributed, never recast using today's references. */
    public function sealed(Bidaan $bid,array $snapshot,array $estimate): ?array
    {
        $context=$snapshot['analisis']??null;
        if (!is_array($context)||($context['version']??null)!==1||($context['activity']??null)!==(int)$bid->aktiviti_kewangan_id) return null;
        $row=$context['rows'][(string)$estimate['id']]??null;
        if (!is_array($row)||($row['ref']??null)!==(int)$estimate['rujukan_os_id']||($row['os']??null)!==(string)$estimate['kod_os']) return null;
        $map=$row['mapping']??null;
        if (!is_array($map)||!is_string($map['code']??null)||!preg_match('/^[0-9]{6}$/D',$map['code'])) return null;
        return ['code'=>$map['code'],'source'=>is_string($map['source']??null)?$map['source']:null];
    }
}
