<?php

namespace App\Services;

use App\Models\Bidaan;
use App\Models\ProgramAktiviti;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/** Programme-scoped, read-only totals from saved source rows, never independent financial storage. */
class KelengkapanProgram
{
    /** Scope and definition templates live only within this one read projection. */
    public function ringkasanSenarai(User $actor, Bidaan $bid, Collection $programs, Collection $choices, Collection $estimates): Collection
    {
        $templates = [];
        return $programs->mapWithKeys(function (ProgramAktiviti $program) use ($actor, $bid, $choices, $estimates, &$templates) {
            abort_unless($program->bidaan_id === $bid->id && $program->ptj_id === $bid->ptj_id, 403);
            $os = $choices->whereIn('id', $program->os_terpilih ?? []);
            return [$program->id => [
                'os' => $os,
                'total' => $os->isEmpty() ? null : $this->ringkasanProjection($actor, $bid, $program, $choices, $estimates, $templates)['total'],
            ]];
        });
    }

    public function ringkasan(User $actor, Bidaan $bid, ?ProgramAktiviti $program, Collection $choices, Collection $estimates): array
    {
        $templates = [];
        return $this->ringkasanProjection($actor, $bid, $program, $choices, $estimates, $templates);
    }

    private function ringkasanProjection(User $actor, Bidaan $bid, ?ProgramAktiviti $program, Collection $choices, Collection $estimates, array &$templates): array
    {
        $total = BigDecimal::zero();
        $results = [];
        if (!$program) return ['status'=>'Belum Mula','total'=>'0','os'=>[]];
        $selected = $program->os_terpilih ?? [];
        // Historical food-supply associations no longer belong to the programme checklist.
        $excluded = \App\Models\RujukanOs::whereIn('id',$selected)->where('kod_objek','25000')->pluck('id')->all();
        $selected = array_values(array_diff($selected,$excluded));
        $incomplete = $program->kekuranganMaklumat() !== [];
        $headcounts = $program->bilangan()->get();
        if ($headcounts->contains(fn($line)=>$line->kumpulan==='jemputan'&&in_array($line->kategori,['Pegawai','AKP'],true))) $incomplete=true;
        $package = $program->komponen()->pluck('komponen')->all();
        $services = $program->perkhidmatan_terpilih ?? [];
        foreach ($selected as $id) {
            $os = $choices->firstWhere('id',$id);
            $estimate = $estimates->get($id);
            if (!$os || !$estimate?->diaktifkan) {
                $results[$id] = ['status'=>'Belum Lengkap','total'=>'0','count'=>0,'incomplete'=>0,'issue'=>'OS belum tersedia.'];
                $incomplete = true;
                continue;
            }
            if (! array_key_exists($id, $templates)) {
                $definition = app(KatalogDefinisiAnggaran::class)->untuk($os,$bid);
                $templates[$id] = $definition ? [
                    'definition' => $definition,
                    'references' => $definition->references(),
                    'fields' => array_column($definition->columns(),'key'),
                    'sources' => app(RuangAnggaran::class)->sources($actor,$bid,$estimate),
                ] : null;
            }
            $template = $templates[$id];
            $definition = $template['definition'] ?? null;
            if (!$definition) { $incomplete=true; continue; }
            $references = $template['references'];
            $travel = $definition instanceof DefinisiPerjalanan;
            $claims = $travel ? app(TuntutanPerjalananBerkumpulan::class) : null;
            $groups = $claims?->groups($program);
            $personnel = $definition instanceof DefinisiLebihMasa;
            $legacyTravel = $travel && app(KategoriPerjalananProgram::class)->hasLegacy($estimate, $program);
            $expected = [];
            $requiredCount=0;
            if ($personnel || $legacyTravel) {
                foreach ($headcounts as $line) {
                    $eligible = $legacyTravel
                        ? in_array($line->kategori, ['Pegawai','Guru','AKP','Jemputan — Pegawai','Jemputan — AKP','Urus Setia — Pegawai','Urus Setia — AKP'], true)
                        : ($line->kumpulan === 'jemputan' && $line->kategori === 'Urus Setia — AKP');
                    if (!$eligible) continue;
                    if ($line->bilangan>10000 || $requiredCount+$line->bilangan>10000) { $requiredCount=10001; break; }
                    $requiredCount+=(int)$line->bilangan;
                    for($i=1;$i<=$line->bilangan;$i++) $expected['person:'.$line->id.':'.$i]=(int)$line->klasifikasi;
                }
            }
            $found = [];
            $covered = [];
            $osTotal = BigDecimal::zero();
            $count=0; $invalid=0;
            $rows = (clone $template['sources'])
                ->where('program_aktiviti_id',$program->id)->where('tempat_bertugas_id',$program->tempat_bertugas_id)
                ->addSelect(['data_sumber','program_slot','program_grade'])->without('tempatBertugas')->orderBy('id')->cursor();
            $fields = $template['fields'];
            foreach ($rows as $row) {
                $count++;
                $source = $row->data_sumber;
                [$amount,$issue] = app(KelengkapanAnggaran::class)->semak($definition,$source,$references);
                if ($travel && ($source->definition ?? null) === TuntutanPerjalananBerkumpulan::VERSION) {
                    $group = $groups->get($source->group ?? '');
                    if (!$group || ($source->headcount ?? null) !== $group['count'] || ($source->grade ?? null) !== $group['grade']) {
                        $issue = 'Semak kumpulan dan bilangan Seksyen D.';
                    }
                }
                if ($personnel || $legacyTravel) {
                    $grade = $expected[$row->program_slot] ?? null;
                    if ($grade===null || (int)$row->program_grade!==$grade || isset($found[$row->program_slot])
                        || !is_string($source->gred??null) || !JanaButiranProgram::matches($source->gred,$grade)) $issue='Semak bilangan dan Gred Seksyen D.';
                    else $found[$row->program_slot]=true;
                }
                if (in_array('tujuan',$fields,true) && !$definition instanceof DefinisiAlatPejabat
                    && (trim($program->nama??'')==='' || ($source->tujuan??null)!==JanaButiranProgram::purpose($program,$definition))) $issue='Semak Tujuan Program/ Aktiviti.';
                foreach (['tarikh_mula','tarikh_tamat'] as $field) {
                    if (!in_array($field,$fields,true) || $definition instanceof DefinisiSewaanUmum) continue;
                    if (($source->{$field}??null)!==$program->{$field}?->toDateString() || $program->{$field}===null) $issue='Semak tarikh Program/ Aktiviti.';
                }
                if ($issue===null && ($definition instanceof DefinisiPakejBerkumpulan || $definition instanceof DefinisiUmumBerkumpulan)) {
                    $components=$definition->project($source)['komponen']??[];
                    foreach ($components as $component) {
                        $key=$definition instanceof DefinisiPakejBerkumpulan ? ($component['kategori1']??null) : ($component['kategori2']??null);
                        if ($key!==null) $covered[$key]=true;
                        if ($definition instanceof DefinisiUmumBerkumpulan && is_string($key) && str_starts_with($key,'Makan Minum (')) {
                            $mealCount=(string) \Brick\Math\BigInteger::of($program->jumlah('jemputan'))->plus($program->jumlah('peserta'));
                            if ((string)($component['bil_unit']??'')!==$mealCount) $issue='Semak bilangan Makan Minum.';
                        }
                    }
                }
                if ($issue!==null || $amount===null) { $invalid++; continue; }
                $osTotal=$osTotal->plus($amount);
            }
            $missing = $count===0 || (($personnel || $legacyTravel) && ($requiredCount===0 || $requiredCount!==count($found) || $count!==$requiredCount));
            if ($definition instanceof DefinisiPakejBerkumpulan) $missing=$missing || !$package || array_diff($package,array_keys($covered))!==[];
            if ($definition instanceof DefinisiUmumBerkumpulan) $missing=$missing || array_diff($services,array_keys($covered))!==[];
            $status=$missing || $invalid>0 ? 'Belum Lengkap' : 'Lengkap';
            $results[$id]=['status'=>$status,'total'=>(string)$osTotal,'count'=>$count,'incomplete'=>$invalid,
                'issue'=>$missing?'Butiran wajib atau pilihan komponen belum lengkap.':null];
            $total=$total->plus($osTotal);
            if ($status!=='Lengkap') $incomplete=true;
        }
        return ['status'=>!$selected?'Belum Mula':($incomplete?'Belum Lengkap':'Lengkap'),'total'=>(string)$total,'os'=>$results];
    }
}
