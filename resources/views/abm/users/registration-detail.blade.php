@extends('abm.layout')
@section('title', 'Maklumat Permohonan')
@section('page-variant', 'workspace')
@section('content')
<x-abm-page-header>
    <x-slot:heading><p class="eyebrow">Permohonan Pendaftaran</p><h1>Maklumat Permohonan</h1></x-slot:heading>
    <x-slot:navigation><a class="button subtle return-action" href="{{ route($admin?'users.registrations.index':'registration.index') }}" title="Kembali"><x-abm-action-label icon="arrow-left" :compact="true">Kembali</x-abm-action-label></a></x-slot:navigation>
</x-abm-page-header>
@if(session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="form-section"><h2>Identiti & Skop Penugasan</h2><dl class="form-grid registration-facts">
<div><dt>Nama</dt><dd>{{ $entry->nama }}</dd></div>
<div><dt>E-mel MyGovUC</dt><dd>{{ $entry->email }}</dd></div>
<div><dt>PTJ</dt><dd>{{ $entry->ptj->nama }}</dd></div>
<div><dt>Aktiviti Kewangan</dt><dd>{{ $entry->aktivitiKewangan->nama }}</dd></div>
<div><dt>Tempat Bertugas</dt><dd>{{ $entry->tempatBertugas->nama }}</dd></div>
<div><dt>Peranan</dt><dd>Penyedia Anggaran</dd></div>
<div><dt>Pemohon</dt><dd>{{ $entry->pemohon->name }} · {{ str($entry->peranan_pemohon)->headline() }}</dd></div>
<div><dt>Status</dt><dd><span class="status-pill {{ $entry->status==='diluluskan'?'positive':'' }}">{{ \App\Models\PermohonanPendaftaran::LABELS[$entry->status] }}</span></dd></div>
</dl></section>
@if($entry->status==='menunggu')
<section class="form-section"><h2>{{ $admin?'Keputusan Superadmin':'Tarik Balik Permohonan' }}</h2>
<form method="post" action="{{ route($admin?'users.registrations.decide':'registration.withdraw',$entry->id) }}" data-confirm="{{ $admin?'Sahkan keputusan permohonan ini?':'Tarik balik permohonan ini?' }}">
@csrf
<label for="registration-reason">Alasan tindakan <span class="required">*</span></label>
<textarea id="registration-reason" name="alasan" required maxlength="1000" rows="3">{{ old('alasan') }}</textarea>
<div class="form-actions">
@if($admin)
<button type="submit" name="tindakan" value="diluluskan" class="button positive-action"><x-abm-action-label icon="check">Luluskan</x-abm-action-label></button>
<button type="submit" name="tindakan" value="ditolak" class="button caution"><x-abm-action-label icon="x">Tolak</x-abm-action-label></button>
@else
<button type="submit" class="button caution"><x-abm-action-label icon="archive">Tarik Balik</x-abm-action-label></button>
@endif
</div></form></section>
@else
<section class="form-section"><h2>Keputusan</h2>
<p>{{ $entry->alasan_keputusan }}</p><p class="small">{{ $entry->pelakuKeputusan?->name }} · {{ $entry->diputuskan_pada?->timezone('Asia/Kuala_Lumpur')->format('d/m/Y H:i') }}</p>
@if($admin && $entry->pengguna_diluluskan_id)<a class="button info-action" href="{{ route('users.edit',$entry->pengguna_diluluskan_id) }}"><x-abm-action-label icon="users">Lihat Pengguna</x-abm-action-label></a>@endif
</section>
@endif
@endsection
