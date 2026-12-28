@extends('abm.layout')
@section('title', 'OS21000 — '.$os->butiran_perbelanjaan)
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('page-variant', 'workspace')
@section('content')
@php
    $origin = app(\App\Services\KonteksNavigasiProgram::class)->asal(request(), $bid);
    $context = [$bid->id, $estimate->id] + ($program ? ['program' => $program->id] + $origin : []);
    $source = $record?->data_sumber;
    $values = $source ? (array) $source : [];
    if ($record && !$editing) $values = array_intersect_key($values, ['group' => true]);
    $allGroups = \App\Services\KategoriPerjalananProgram::ALL_GROUPS;
    $groupChoices = $editableChoices;
    if (!$record && array_filter($available)) {
        $groupChoices[$allGroups] = array_values(array_unique(array_merge(...array_values($available))));
    }
    $oldGroupRates = old('claim.group_rates', []);
    $selectedGroup = old('claim.group', $values['group'] ?? null);
    if (!is_string($selectedGroup) || empty($groupChoices[$selectedGroup])) $selectedGroup = null;
    $selectedClaim = old('claim.claim', $values['claim'] ?? null);
@endphp
<link rel="stylesheet" href="{{ asset('programs.css').'?v=194' }}">
<script src="{{ asset('abm-money.js') }}" defer></script>
<script src="{{ asset('tuntutan-perjalanan.js').'?v=158' }}" defer></script>
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Anggaran</p>
        <h1>OS21000 — {{ $os->label() }}</h1>
        <p class="intro">{{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }} · {{ $bid->kitaran->tahun }}</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ $program ? route('programs.edit', [$bid->id, $program->id] + $origin) : route('estimates.show', [$bid->id, $estimate->id]) }}"><x-abm-action-label icon="arrow-left" :compact="true">{{ $program ? 'Kembali ke Program/ Aktiviti' : 'Kembali ke Anggaran' }}</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@include('abm.estimates.programme-link')
@if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
@if($errors->any())
    <ul class="notice error" role="alert">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    @if($errors->has('conflict') && is_array(old('claim')))
        <details class="notice" open><summary>Perubahan anda (belum disimpan)</summary>
            <dl>@foreach(array_intersect_key(old('claim'), array_flip(['group','claim','lokasi','eligible','quantity','jarak','kadar'])) as $key => $value)
                @if(is_scalar($value))<div><dt>{{ ['group'=>'Kumpulan','claim'=>'Tuntutan','lokasi'=>'Lokasi','eligible'=>'Bil. Layak','quantity'=>'Kuantiti','jarak'=>'Jarak','kadar'=>'Kadar'][$key] }}</dt><dd>{{ $value }}</dd></div>@endif
            @endforeach</dl>
            <p>Semak tuntutan terkini di bawah sebelum meneruskan.</p>
        </details>
    @endif
@endif
<section class="program-section">
    @if($program)
        <h2>{{ $program->nama ?? 'Program/ Aktiviti' }}</h2>
        <p>{{ $program->tarikh_mula?->format('d/m/Y') ?? '—' }} hingga {{ $program->tarikh_tamat?->format('d/m/Y') ?? '—' }}</p>
    @else
        <h2>Program/ Aktiviti</h2>
        <p>Buka program untuk menyediakan tuntutan mengikut kumpulan.</p>
        <ul>
            @foreach($programmeChoices as $choice)
                <li><a href="{{ route('estimates.editor', $context + ['program' => $choice->id]) }}">{{ $choice->nama ?? 'Program tanpa nama' }}</a></li>
            @endforeach
        </ul>
        @if($programmeChoices->isEmpty())
            <a class="button" href="{{ route('programs.create', [$bid->id, 'asal_anggaran' => $estimate->id, 'jenis' => str($os->butiran_perbelanjaan)->between('(', ')')->toString()]) }}"><x-abm-action-label icon="plus">Tambah Program/ Aktiviti</x-abm-action-label></a>
        @endif
    @endif
    @if($legacy)
        <p class="notice">Butiran individu lama dipaparkan untuk semakan. Tuntutan berkumpulan belum boleh ditambah bagi program ini.</p>
    @elseif($program && !$canEdit)
        <p class="notice">Paparan sahaja. Semak peranan, kebenaran OS, status Bidaan dan Fasa.</p>
    @elseif($program && $groups->isEmpty())
        <p class="notice">Tiada kumpulan dengan bilangan dalam Seksyen D. Lengkapkan bilangan dalam Program/ Aktiviti.</p>
    @endif
</section>
@if($canEdit && $groups->isNotEmpty())
<section class="program-section">
    <h2>{{ $editing ? 'Pinda Tuntutan' : ($record ? 'Salin untuk Tuntutan Lain' : 'Tambah Tuntutan') }}</h2>
    @if(!array_filter($editableChoices))
        <p role="status">Semua tuntutan bagi setiap kumpulan telah ditambah. Pilih Pinda untuk mengemas kini tuntutan.</p>
    @else
    @if($record && !$editing && $selectedGroup)<p>Pilih kategori atau komponen yang lain untuk kumpulan ini.</p>@endif
    <form method="post" action="{{ route('estimates.program-category', $context) }}" data-track-unsaved
        data-travel-claim data-available="{{ json_encode($groupChoices) }}" data-choices="{{ json_encode($choices) }}" data-groups="{{ json_encode($groups) }}" data-rates="{{ json_encode($rates) }}"
        data-all-groups="{{ $allGroups }}" data-group-rates="{{ json_encode(is_array($oldGroupRates) ? $oldGroupRates : []) }}"
        data-days="{{ $program->tarikh_mula && $program->tarikh_tamat ? (int) $program->tarikh_mula->diffInDays($program->tarikh_tamat) + 1 : '' }}">
        @csrf
        <input type="hidden" name="tindakan" value="simpan">
        <input type="hidden" name="draft_context" value="{{ old('draft_context', $draftTicket) }}">
        <input type="hidden" name="operation_id" value="{{ old('operation_id', (string) \Illuminate\Support\Str::uuid()) }}">
        <input type="hidden" name="semakan_bidaan" value="{{ old('semakan_bidaan', $bid->semakan) }}">
        <input type="hidden" name="semakan_anggaran" value="{{ old('semakan_anggaran', $estimate->semakan) }}">
        @if($editing)
            <input type="hidden" name="butiran_id" value="{{ $record->id }}">
            <input type="hidden" name="semakan_butiran" value="{{ old('semakan_butiran', $record->semakan) }}">
        @endif
        <div class="program-grid">
            <label>Kumpulan Peserta
                <select name="claim[group]" required>
                    <option value="">Pilih kumpulan</option>
                    @if(isset($groupChoices[$allGroups]))
                        <option value="{{ $allGroups }}" @selected($selectedGroup === $allGroups)>Semua Kumpulan</option>
                    @endif
                    @foreach($groups as $key => $group)
                        <option value="{{ $key }}" @disabled(empty($editableChoices[$key])) @selected($selectedGroup === $key)>{{ $group['label'] }} · Gred {{ $group['grade'] }} · {{ $group['count'] }} orang{{ empty($editableChoices[$key]) ? ' · Semua tuntutan telah ditambah' : '' }}</option>
                    @endforeach
                </select>
            </label>
            <label>Kategori / Komponen Tuntutan
                <select name="claim[claim]" required @disabled(!$selectedGroup)>
                    <option value="">{{ $selectedGroup ? 'Pilih tuntutan' : 'Pilih kumpulan dahulu' }}</option>
                    @foreach(collect($groupChoices[$selectedGroup] ?? [])->groupBy(fn($key) => $choices[$key]['category']) as $category => $keys)
                        <optgroup label="{{ $category }}">
                            @foreach($keys as $key)
                                <option value="{{ $key }}" @selected($selectedClaim === $key)>{{ $choices[$key]['label'] }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </label>
            <label>Lokasi Urusan Rasmi
                <select name="claim[lokasi]">
                    <option value="">Pilih lokasi</option>
                    @foreach(collect($choices)->pluck('locations')->flatten()->unique() as $location)
                        <option value="{{ $location }}" @selected(old('claim.lokasi', $values['lokasi'] ?? null) === $location)>{{ $location }}</option>
                    @endforeach
                </select>
            </label>
            <label data-travel-field="eligible">Bilangan Peserta Layak
                <input name="claim[eligible]" type="number" min="0" step="1" aria-describedby="travel-eligible-help travel-eligible-error" value="{{ old('claim.eligible', $values['eligible'] ?? '') }}">
                <small id="travel-eligible-help" data-eligible-help>Bilangan mengikut kumpulan dalam Seksyen D.</small>
                <small id="travel-eligible-error" class="field-error" data-eligible-error aria-live="polite" hidden></small>
            </label>
            <label data-travel-field="quantity"><span data-quantity-label>Bilangan Hari/ Malam</span>
                <input name="claim[quantity]" inputmode="decimal" value="{{ old('claim.quantity', $values['quantity'] ?? '') }}">
                <small data-quantity-help></small>
            </label>
            <label data-travel-field="jarak">Jarak Pergi Balik (km)
                <input name="claim[jarak]" inputmode="decimal" value="{{ old('claim.jarak', $values['jarak'] ?? '') }}">
            </label>
            <label data-travel-field="kadar">Kadar (RM)
                <input name="claim[kadar]" inputmode="decimal" value="{{ old('claim.kadar', $values['kadar'] ?? '') }}">
            </label>
        </div>
        <p aria-live="polite" data-travel-rate></p>
        <p data-travel-single-preview>Anggaran (RM) <output data-travel-preview aria-live="polite">—</output></p>
        <section data-travel-bulk-preview hidden aria-labelledby="travel-bulk-heading">
            <h3 id="travel-bulk-heading">Semak Draf Semua Kumpulan</h3>
            <p class="small" data-travel-bulk-status role="status"></p>
            <div class="data-table program-list">
                <table>
                    <thead><tr><th scope="col">Kumpulan</th><th scope="col">Bilangan Peserta Layak</th><th scope="col">Kadar (RM)</th><th scope="col">Anggaran (RM)</th></tr></thead>
                    <tbody data-travel-bulk-rows></tbody>
                </table>
            </div>
        </section>
        @if($needsReason)<x-abm-override-reason id="perjalanan-reason" :restore="old('tindakan') !== 'padam'" />@endif
        <div class="program-save">
            @if($record)<a class="button return-action cancel-action" href="{{ route('estimates.editor', $context) }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a>@endif
            <button class="button primary" type="submit" title="Simpan Draf"><x-abm-action-label icon="save" :compact="true">Simpan Draf</x-abm-action-label></button>
        </div>
    </form>
    @endif
</section>
@endif
<section class="program-section" aria-labelledby="travel-claims-title">
    <div class="bid-card-heading travel-claim-summary">
        <div>
            <h2 id="travel-claims-title">Butiran Tuntutan</h2>
            <span @class(['status-pill', 'positive' => $summary['status'] === 'Lengkap'])>{{ $summary['status'] }}</span>
        </div>
        <p class="travel-claim-amount"><span class="small">Jumlah lengkap</span> <strong><x-abm-money :amount="$summary['total']" /></strong></p>
    </div>
    @forelse($sources as $row)
        @php
            $data = $row->data_sumber;
            $grouped = ($data->definition ?? null) === $claims::VERSION;
            $choice = $choices[$data->claim ?? ''] ?? null;
            $valid = $definition->readable($data);
            $claimLabel = $choice['label'] ?? \App\Services\LabelTuntutanOs21000::display(
                is_string($data->kategori1 ?? null) ? $data->kategori1 : 'Tuntutan',
                is_string($data->kategori2 ?? null) ? $data->kategori2 : '',
            );
        @endphp
        <article class="travel-claim" data-travel-row aria-labelledby="travel-claim-{{ $row->id }}">
            <header class="bid-card-heading">
                <div>
                    <h3 id="travel-claim-{{ $row->id }}">{{ $claimLabel }}</h3>
                    @if($grouped)
                        @unless($program)<p class="small">{{ $data->tujuan ?? 'Program/ Aktiviti' }}</p>@endunless
                        <p class="small">{{ $data->group_label }} · Gred {{ $data->grade }} · {{ $data->headcount }} orang</p>
                    @else
                        <p class="small">Butiran individu lama · {{ $data->nama ?? '—' }} · {{ $data->tujuan ?? '—' }}</p>
                    @endif
                </div>
                <p class="travel-claim-amount"><span class="small">Anggaran</span> <strong><x-abm-money :amount="$valid ? $definition->preview($data) : null" /></strong></p>
            </header>
            <dl class="proposal-facts travel-claim-facts">
                <div><dt>Lokasi Urusan Rasmi</dt><dd>{{ $data->lokasi ?? '—' }}</dd></div>
            @if($grouped)
                @if(($choice['kind'] ?? null) === 'vehicle')
                    <div><dt>Bilangan Peserta Layak</dt><dd>{{ $data->headcount }} (Seksyen D)</dd></div>
                @elseif(isset($data->eligible))
                    <div><dt>Bilangan Peserta Layak</dt><dd>{{ $data->eligible }}</dd></div>
                @endif
                @if($valid && $choice && in_array($choice['kind'], ['meal', 'hotel'], true))
                    <div><dt>{{ $choice['kind'] === 'hotel' ? 'Bilangan Malam' : 'Bilangan Hari' }}</dt><dd>{{ $claims->quantity($data, $choice['kind']) ?? '—' }}</dd></div>
                @endif
                @if(isset($data->jarak))<div><dt>Jarak Pergi Balik</dt><dd>{{ $data->jarak }} km</dd></div>@endif
            @endif
            </dl>
            @if($canEdit && $grouped && $valid)
                <form method="post" action="{{ route('estimates.program-category', $context) }}" data-confirm="Padam tuntutan ini?">
                        @csrf
                        <input type="hidden" name="tindakan" value="padam">
                        <input type="hidden" name="butiran_id" value="{{ $row->id }}">
                        <input type="hidden" name="semakan_butiran" value="{{ $row->semakan }}">
                        <input type="hidden" name="draft_context" value="{{ $draftTicket }}">
                        <input type="hidden" name="operation_id" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                        <input type="hidden" name="semakan_bidaan" value="{{ $bid->semakan }}">
                        <input type="hidden" name="semakan_anggaran" value="{{ $estimate->semakan }}">
                    <div class="program-save travel-claim-actions">
                        <a class="button info-action" href="{{ route('estimates.editor', $context + ['pinda' => $row->id]) }}" title="Pinda"><x-abm-action-label icon="pencil" :compact="true">Pinda</x-abm-action-label></a>
                        @if(!empty($available[$data->group]))
                            <a class="button info-action" href="{{ route('estimates.editor', $context + ['salin' => $row->id]) }}" title="Salin Tuntutan"><x-abm-action-label icon="copy" :compact="true">Salin Tuntutan</x-abm-action-label></a>
                        @endif
                        @if($needsReason)
                            <button class="button subtle danger" type="button" data-travel-delete hidden
                                aria-expanded="false" aria-controls="travel-delete-reason-{{ $row->id }}" title="Padam"><x-abm-action-label icon="trash" :compact="true">Padam</x-abm-action-label></button>
                        @else
                            <button class="button danger" type="submit" title="Padam"><x-abm-action-label icon="trash" :compact="true">Padam</x-abm-action-label></button>
                        @endif
                    </div>
                    @if($needsReason)
                        <div id="travel-delete-reason-{{ $row->id }}">
                            <x-abm-override-reason id="delete-reason-{{ $row->id }}" label="Padam tuntutan · Alasan wajib" :restore="old('tindakan') === 'padam' && is_scalar(old('butiran_id')) && (string) old('butiran_id') === (string) $row->id">
                                <x-slot:actions>
                                    <div class="program-save"><button class="button danger" type="submit"><x-abm-action-label icon="trash">Padam Tuntutan</x-abm-action-label></button></div>
                                </x-slot:actions>
                            </x-abm-override-reason>
                        </div>
                    @endif
                </form>
            @endif
        </article>
    @empty
        <p class="empty-state">Tiada butiran tuntutan.</p>
    @endforelse
    {{ $sources->links() }}
</section>
@endsection
