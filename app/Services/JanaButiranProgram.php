<?php

namespace App\Services;

use App\Models\Bidaan;
use App\Models\ProgramAktiviti;
use App\Models\ButiranAnggaran;
use Brick\Math\BigInteger;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Programme draft generation; existing financial adapters and audited draft service remain authoritative. */
class JanaButiranProgram
{
    public static function mealCount(ProgramAktiviti $program): string
    {
        return (string) BigInteger::of($program->jumlah('jemputan'))->plus($program->jumlah('peserta'));
    }

    public static function purpose(ProgramAktiviti $program, DefinisiAnggaran $definition): ?string
    {
        if ($definition instanceof DefinisiLebihMasa) {
            return trim($program->nama ?? '') === '' ? null : 'Program #'.$program->id.' — '.$program->nama;
        }
        return $program->nama;
    }

    public static function inherit(array $row, ProgramAktiviti $program, DefinisiAnggaran $definition, ?int $grade = null): array
    {
        $fields = array_column($definition->columns(), 'key');
        $row['tempat_bertugas_id'] = $program->tempat_bertugas_id;
        if (in_array('tujuan', $fields, true)) $row['tujuan'] = self::purpose($program, $definition);
        foreach (['tarikh_mula','tarikh_tamat'] as $field) {
            if (in_array($field,$fields,true)) {
                $row[$field] = $definition instanceof DefinisiSewaanUmum && ($row['kategori1'] ?? null) !== 'Berkontrak'
                    ? null : $program->{$field}?->toDateString();
            }
        }
        if ($definition instanceof DefinisiPerjalanan) {
            $row['kekerapan'] ??= '1';
            $row['bil_bulan'] ??= '1';
            $category = $row['kategori1'] ?? null;
            if (in_array($category, [DefinisiPerjalanan::MEALS, DefinisiPerjalanan::HOTEL], true)
                && ($row['bil_hari'] ?? '') === ''
                && $program->tarikh_mula && $program->tarikh_tamat) {
                $nights = (int) $program->tarikh_mula->diffInDays($program->tarikh_tamat);
                $row['bil_hari'] = (string) ($category === DefinisiPerjalanan::HOTEL ? $nights : $nights + 1);
            }
        }
        if ($grade !== null) {
            $jobs = app(RujukanJawatan::class)->grades();
            $allowed = array_filter($jobs, fn ($codes) => count(array_filter($codes,fn ($code) => self::matches($code,$grade))) > 0);
            if ((!empty($row['jawatan']) && (!is_string($row['jawatan']) || !isset($allowed[$row['jawatan']]))) ||
                (!empty($row['gred']) && (!is_string($row['gred']) || !self::matches($row['gred'],$grade)))) {
                throw ValidationException::withMessages(['rekod'=>'Jawatan dan Gred mesti sepadan dengan Gred Seksyen D.']);
            }
        }
        $pakej = $definition instanceof DefinisiPakejBerkumpulan;
        if ($pakej || $definition instanceof DefinisiUmumBerkumpulan) {
            $total = null;
            if ($pakej && ($row['kategori1'] ?? null) === 'Makan Minum') {
                $row['bil_unit'] = $total = self::mealCount($program);
            }
            $components = $row['komponen'] ?? [];
            foreach (is_array($components) ? $components : [] as $i => $component) {
                $category = $component[$pakej ? 'kategori1' : 'kategori2'] ?? null;
                if ($pakej ? $category === 'Makan Minum' : is_string($category) && str_starts_with($category, 'Makan Minum (')) {
                    $row['komponen'][$i]['bil_unit'] = $total ??= self::mealCount($program);
                }
            }
        }
        return $row;
    }

    public static function matches(string $code, int $grade): bool
    {
        return $code !== 'VU7' && preg_match('/^[A-Z]+([1-9]|1[0-5])$/D',$code,$m) && (int)$m[1] === $grade;
    }

    public function sync(Bidaan $bid, ProgramAktiviti $program, ?string $reason): void
    {
        foreach ($program->os_terpilih ?? [] as $id) {
            $os = app(KawalanPenyediaanKewangan::class)->catalogue($bid,$id);
            if ($os->kod_objek === '25000') continue; // Historical associations remain readable; never generate new ones.
            $definition = app(KatalogDefinisiAnggaran::class)->untuk($os,$bid);
            abort_unless($definition && PilihanOsProgram::supports($os),422);
            $estimate = $bid->anggaran()->where('rujukan_os_id',$id)->first();
            if (!$estimate?->diaktifkan) {
                $estimate = app(PengaktifanKewangan::class)->aktifkanOs($bid->id,$id,$bid->fresh()->semakan,$reason);
            }
            $existing = $estimate->butiran()->where('program_aktiviti_id',$program->id)->get();
            $slots = [];
            $names = [];
            $numbers = [];
            $bySlot = $existing->whereNotNull('program_slot')->keyBy('program_slot');
            foreach ($existing as $source) {
                if (preg_match('/^(Jemputan|Urus Setia|Peserta) #(\d+)$/u', $source->data_sumber->nama ?? '', $match)) {
                    $numbers[$match[1]] = max($numbers[$match[1]] ?? 0, (int) $match[2]);
                }
            }
            if ($definition instanceof DefinisiLebihMasa || $definition instanceof DefinisiPerjalanan) {
                foreach ($program->bilangan()->orderBy('id')->get() as $line) {
                    if ($definition instanceof DefinisiLebihMasa ? ($line->kumpulan !== 'jemputan' || $line->kategori !== 'Urus Setia — AKP') : !in_array($line->kategori,['Pegawai','Guru','AKP','Jemputan — Pegawai','Jemputan — AKP','Urus Setia — Pegawai','Urus Setia — AKP'],true)) continue;
                    // Bound a single synchronous operation; never silently truncate.
                    abort_if($line->bilangan > 10000 || count($slots)+$line->bilangan > 10000,422,'Bilangan melebihi had penjanaan satu OS.');
                    for ($i = 1; $i <= $line->bilangan; $i++) {
                        $slot = 'person:'.$line->id.':'.$i;
                        $slots[$slot] = (int) $line->klasifikasi;
                        if ($definition instanceof DefinisiPerjalanan && empty($bySlot->get($slot)?->data_sumber->nama)) {
                            $group = $line->kumpulan === 'peserta' ? 'Peserta' : explode(' — ', $line->kategori)[0];
                            $numbers[$group] = ($numbers[$group] ?? 0) + 1;
                            $names[$slot] = $group.' #'.$numbers[$group];
                        }
                    }
                }
            } else { $slots['initial']=null; }
            // Never discard manually entered information after a headcount reduction/change.
            foreach ($existing as $source) {
                $person = explode('~', $source->program_slot ?? '')[0];
                if ($definition instanceof DefinisiPerjalanan && isset($slots[$person]) && str_contains($source->program_slot, '~')) {
                    $slots[$source->program_slot] = $slots[$person];
                }
            }
            foreach ($existing as $source) {
                if ($source->program_slot !== null && !array_key_exists($source->program_slot,$slots)) {
                    $manual = array_diff_key(get_object_vars($source->data_sumber),array_flip(['definition','tujuan','tarikh_mula','tarikh_tamat']));
                    if ($definition instanceof DefinisiPerjalanan) {
                        foreach (['kekerapan','bil_bulan'] as $factor) {
                            if (($manual[$factor] ?? null) === '1') unset($manual[$factor]);
                        }
                        if (preg_match('/^(Jemputan|Urus Setia|Peserta) #\d+$/u', $manual['nama'] ?? '')) unset($manual['nama']);
                    }
                    if (array_filter($manual,fn($v)=>$v!==null && $v!=='' && $v!==[])) {
                        throw ValidationException::withMessages(['rekod'=>'Kosongkan input khusus pada Butiran #'.$source->id.' sebelum mengurangkan bilangan.']);
                    }
                    app(DrafButiranAnggaran::class)->padam($estimate->id,$source->id,[
                        'semakan_bidaan'=>$bid->fresh()->semakan,'semakan_anggaran'=>$estimate->fresh()->semakan,
                        'semakan_butiran'=>$source->semakan,'reason'=>$reason],true);
                }
            }
            $adopted = null;
            foreach ($slots as $slot=>$grade) {
                $source=$bySlot->get($slot);
                if (!$source && $slot === 'initial') { $source = $existing->whereNull('program_slot')->first(); $adopted = $source?->id; }
                if ($source) abort_unless(isset($source->data_sumber->definition),409,'Butiran asal memerlukan semakan.');
                $row=$source ? $definition->project($source->data_sumber) : [];
                if (isset($names[$slot])) $row['nama'] = $names[$slot];
                // Existing grouped component selections specify the initial group; preserve user-added inputs.
                if ($definition instanceof DefinisiPakejBerkumpulan || $definition instanceof DefinisiUmumBerkumpulan) {
                    $row['komponen'] ??= [];
                    if ($definition instanceof DefinisiPakejBerkumpulan) {
                        $choices=$program->komponen()->pluck('komponen')->all();
                        foreach ($choices as $choice) if (!in_array($choice,array_column($row['komponen'],'kategori1'),true)) $row['komponen'][]=['id'=>(string)Str::uuid(),'kategori1'=>$choice];
                    } else {
                        foreach (PilihanOsProgram::services() as $category=>$choices) foreach ($choices as $choice) {
                            if (in_array($choice,$program->perkhidmatan_terpilih ?? [],true) && !in_array($choice,array_column($row['komponen'],'kategori2'),true)) $row['komponen'][]=['id'=>(string)Str::uuid(),'kategori1'=>$category,'kategori2'=>$choice];
                        }
                    }
                }
                // Projection contains outputs; retain only actual source inputs.
                $fields=array_column(array_filter($definition->columns(),fn($c)=>$c['type']!=='output'),'key');
                $row=array_intersect_key($row,array_flip([...$fields,'komponen']));
                if (isset($row['komponen'])) $row=array_intersect_key($row,array_flip(['tujuan','tarikh_mula','tarikh_tamat','komponen']));
                $row=self::inherit($row,$program,$definition,$grade);
                $validated=$definition->validate([$row])[0];
                $payload=['tempat_bertugas_id'=>$program->tempat_bertugas_id,'program_aktiviti_id'=>$program->id,
                    'data_sumber'=>$definition->source($validated),'semakan_bidaan'=>$bid->fresh()->semakan,'semakan_anggaran'=>$estimate->fresh()->semakan,'reason'=>$reason];
                if ($source) $payload['semakan_butiran']=$source->semakan;
                app(DrafButiranAnggaran::class)->simpan($estimate->id,$source?->id,$payload,$slot,$grade);
            }
            // Synchronise shared metadata on additional rows too, preserving financial inputs.
            foreach ($existing->whereNull('program_slot') as $source) {
                if ($source->id === $adopted) continue;
                abort_unless(isset($source->data_sumber->definition),409,'Butiran asal memerlukan semakan.');
                $row=$definition->project($source->data_sumber);
                $fields=array_column(array_filter($definition->columns(),fn($c)=>$c['type']!=='output'),'key');
                $row=array_intersect_key($row,array_flip([...$fields,'komponen']));
                if(isset($row['komponen'])) $row=array_intersect_key($row,array_flip(['tujuan','tarikh_mula','tarikh_tamat','komponen']));
                $row=self::inherit($row,$program,$definition);
                $validated=$definition->validate([$row])[0];
                app(DrafButiranAnggaran::class)->simpan($estimate->id,$source->id,['tempat_bertugas_id'=>$program->tempat_bertugas_id,'program_aktiviti_id'=>$program->id,
                    'data_sumber'=>$definition->source($validated),'semakan_bidaan'=>$bid->fresh()->semakan,'semakan_anggaran'=>$estimate->fresh()->semakan,'semakan_butiran'=>$source->semakan,'reason'=>$reason]);
            }
        }
    }
}
