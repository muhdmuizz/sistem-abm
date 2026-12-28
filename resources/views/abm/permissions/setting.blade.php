@php
    $oldValues = is_array($oldValues) ? $oldValues : [];
    $isParent = $field === 'activity';
    $prefix = $isParent ? 'activity' : "settings[$osId]";
    $category = $target['kind'] === 'kategori';
    $ceiling = $target['kind'] === 'tempat';
    $inheritLabel = $ceiling ? 'Ikut Tetapan PTJ' : 'Ikut Tetapan Kategori';
    $options = $category ? ($isParent ? [] : ['unset' => 'Belum ditetapkan']) : ['inherit' => $inheritLabel];
    $options += ['allow' => 'Benarkan', 'deny' => 'Sekat'];
    $configured = $useOld && array_key_exists('configured', $oldValues) ? in_array(data_get($oldValues, 'configured'), [1, '1', true], true) : $setting['configured'];
    $allowed = $useOld && array_key_exists('allowed', $oldValues) ? in_array(data_get($oldValues, 'allowed'), [1, '1', true], true) : $setting['allowed'] === true;
    $choice = $useOld && is_string(data_get($oldValues, 'choice')) ? $oldValues['choice'] : ($configured || ($category && $isParent) ? ($allowed ? 'allow' : 'deny') : ($category ? 'unset' : 'inherit'));
    if (!array_key_exists($choice, $options)) $choice = $category ? ($isParent ? 'deny' : 'unset') : 'inherit';
    $effective = ($choice === 'allow' || ($choice === 'inherit' && $setting['inherited'] === true)) && (!$ceiling || $setting['inherited'] === true);
    $parentEffective = $state['parent']['effective'] === true;
    $id = 'permission-choice-'.$activity->id.'-'.($isParent ? 'activity' : $osId);
    $label = $isParent ? 'Akses '.$activity->nama : 'Akses OS'.$row['os']->kod_objek.' '.$row['os']->butiran_perbelanjaan;
@endphp
<div class="permission-setting" data-permission-setting data-parent-setting="{{ $isParent ? 'yes' : 'no' }}" data-inheritance-ceiling="{{ $ceiling ? 'yes' : 'no' }}" data-inherited="{{ $setting['inherited'] === null ? 'unset' : ($setting['inherited'] ? 'yes' : 'no') }}">
    <label for="{{ $id }}" class="sr-only">{{ $label }}</label>
    <select id="{{ $id }}" name="{{ $prefix }}[choice]" class="permission-choice" aria-describedby="{{ $id }}-status">
        @foreach($options as $value => $text)<option value="{{ $value }}" @selected($choice === $value)>{{ $text }}{{ $value === 'allow' && $ceiling && $setting['inherited'] !== true ? ' (tiada akses semasa)' : '' }}</option>@endforeach
    </select>
    <div id="{{ $id }}-status" class="permission-state">
        @if(!$category)<span class="small permission-source">{{ $ceiling ? 'Tetapan PTJ' : 'Tetapan asas kategori' }}: {{ $setting['inherited'] === null ? 'Belum ditetapkan' : ($setting['inherited'] ? 'Benarkan' : 'Sekat') }}</span>@endif
        <span class="small permission-effective" data-permission-effective>{{ !$isParent && !$parentEffective ? 'Tidak tersedia: Aktiviti disekat' : ($ceiling && $setting['inherited'] !== true ? 'Tidak tersedia: Tetapan PTJ tidak membenarkan' : ($effective ? 'Akses dibenarkan' : 'Akses disekat')) }}</span>
        @if($isConflict ?? false)<span class="small">Akses semasa: {{ $setting['effective'] === true && ($isParent || $state['parent']['effective'] === true) ? 'Dibenarkan' : 'Disekat' }}</span>@endif
    </div>
</div>
