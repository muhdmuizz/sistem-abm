@extends('abm.layout')
@section('title', 'Ekstrak Excel')
@section('page-variant', 'index')
@section('page-spacing', 'stack')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Ruang Kerja</p>
        <h1>Ekstrak Excel</h1>
        <p class="intro">Jana buku kerja mengikut Kitaran ABM, paparan amaun dan skop akses anda.</p>
    </x-slot:heading>
</x-abm-page-header>
@if($errors->any())
    <div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
@if(!$cycle)
    <p class="notice">Tiada Kitaran ABM tersedia.</p>
@else
<form method="get" action="{{ route('exports.index') }}" class="analysis-filters" data-export-context>
    <div class="analysis-controls" aria-label="Konteks ekstrak">
        <label for="export-cycle">Kitaran ABM<select id="export-cycle" name="kitaran_id">@foreach($cycles as $option)<option value="{{ $option->id }}" @selected($cycle->id===$option->id)>{{ $option->tahun }}</option>@endforeach</select></label>
        <label for="export-perspective">Paparan Amaun<select id="export-perspective" name="paparan"><option value="semasa" @selected($perspective==='semasa')>Anggaran Semasa</option><option value="muktamad" @selected($perspective==='muktamad')>Jumlah Muktamad</option></select></label>
        <button class="button" type="submit" data-export-context-submit><x-abm-action-label icon="filter">Papar</x-abm-action-label></button>
    </div>
</form>
@if(!$candidates)
    <p class="notice">Tiada Bidaan tersedia dalam paparan dan skop akses ini.</p>
@else
<section class="home-panel" aria-labelledby="export-heading">
    <div class="abm-section-heading"><h2 id="export-heading">Skop Ekstrak</h2></div>
    <p class="small">Buku kerja lengkap mengandungi Rumusan Gaji & Emolumen, Gaji & Emolumen Terperinci, Senarai Program & Aktiviti dan Senarai Butiran Anggaran. Pilihan OS mengandungi hanya OS yang dipilih. Anggaran Semasa termasuk draf sah dan unjuran penghantaran; Jumlah Muktamad merujuk versi terakhir yang benar-benar dimuktamadkan. Butiran tidak lengkap dan medan snapshot lama yang tidak tersedia tidak dianggap sifar.</p>
    <form method="post" action="{{ route('exports.download') }}" class="export-form" data-export-form>
        @csrf
        <input type="hidden" name="kitaran_id" value="{{ $cycle->id }}">
        <input type="hidden" name="paparan" value="{{ $perspective }}">
        <fieldset class="export-scope-options">
            <legend class="sr-only">Pilih skop ekstrak</legend>
            <label><input type="radio" name="skop" value="keseluruhan" @checked(old('skop','keseluruhan')==='keseluruhan')> Keseluruhan Data</label>
            <label><input type="radio" name="skop" value="bidaan" @checked(old('skop')==='bidaan')> Bidaan Lengkap</label>
            <label><input type="radio" name="skop" value="os" @checked(old('skop')==='os')> OS Terpilih</label>
        </fieldset>
        <fieldset class="export-selection" data-export-selection="bidaan">
            <legend>Bidaan Lengkap</legend>
            <p class="small">Pilih satu atau lebih Bidaan dalam Kitaran ini.</p>
            <div class="export-choice-list">
                @foreach($candidates as $entry)
                    <label><input type="checkbox" name="bidaan_ids[]" value="{{ $entry['bid']->id }}" @checked(in_array((string)$entry['bid']->id,array_map('strval',old('bidaan_ids',[])),true))>
                        <span>{{ $entry['bid']->ptj->nama }} · {{ $entry['bid']->aktivitiKewangan->nama }} <small>{{ \App\Services\RuangBidaPeruntukan::STATUS[$entry['bid']->status->value] }} · {{ $entry['draft']?'Draf':'Versi '.$entry['submission']->versi }} @if($entry['place']!==null) · Tempat Bertugas anda @endif</small></span>
                    </label>
                @endforeach
            </div>
        </fieldset>
        <fieldset class="export-selection" data-export-selection="os">
            <legend>OS Terpilih</legend>
            <p class="small">Pilih hanya OS yang diperlukan.</p>
            <div class="export-choice-list">
                @foreach($objects as $object)
                    <label><input type="checkbox" name="os_ids[]" value="{{ $object->id }}" @checked(in_array((string)$object->id,array_map('strval',old('os_ids',[])),true))><span>{{ $object->kod_objek }} · {{ $object->label() }}</span></label>
                @endforeach
            </div>
        </fieldset>
        @if(auth()->user()->penugasanPeranan()->where('peranan','superadmin')->exists() && $perspective==='semasa')
            <label for="export-reason">Alasan Akses Superadmin (wajib bagi draf Gaji & Emolumen)</label>
            <textarea name="alasan" id="export-reason" rows="2" maxlength="1000">{{ old('alasan') }}</textarea>
        @endif
        <p class="small">Fail mengandungi data kewangan dalam skop anda. Simpan dan edarkan hanya kepada pihak yang diberi kuasa.</p>
        <div class="form-actions"><button type="submit" class="button primary"><x-abm-action-label icon="download">Ekstrak Excel</x-abm-action-label></button></div>
    </form>
</section>
@endif
@endif
@endsection
