@extends('abm.layout')
@section('title', $title)
@section('content')
<p class="eyebrow">Pentadbiran/ Rujukan</p>
@if($section === 'os')
    <div class="page-heading proposal-heading">
        <h1>{{ $title }}</h1>
        <a class="button" href="{{ route('os-rates.index') }}">Kadar Rujukan OS21000</a>
    </div>
@else
    <h1>{{ $title }}</h1>
@endif
@if($section === 'os')<p class="notice">Status rujukan tidak memberikan kebenaran akses OS. POL dan AMal dikecualikan daripada pelaksanaan.</p>@endif
<form class="search-form" method="get" data-live-filter="reference-results"><label for="reference-search">Cari {{ $title }}</label><div class="inline-controls"><input id="reference-search" type="search" name="q" value="{{ $search }}" maxlength="255"><button class="button" type="submit" data-live-filter-submit>Cari</button><a class="button subtle" href="{{ route('references', $section) }}">Set Semula</a></div></form>
<div id="reference-results" data-live-filter-results>
<p class="small" data-live-filter-count>{{ number_format($records->total()) }} rekod rujukan</p>
<div class="data-table"><table><caption class="sr-only">Senarai {{ $title }}</caption><thead><tr>@foreach($headers as $header)<th scope="col">{{ $header }}</th>@endforeach</tr></thead><tbody>
@forelse($rows as $row)<tr>@foreach($row as $cell)<td data-label="{{ $headers[$loop->index] }}">{{ $cell }}</td>@endforeach</tr>
@empty<tr><td class="table-empty" colspan="{{ count($headers) }}">{{ $search !== '' ? 'Tiada rekod sepadan. Cuba carian lain atau set semula.' : 'Tiada rekod rujukan tersedia.' }}</td></tr>@endforelse
</tbody></table></div>
@if($records->hasPages())<nav class="pagination" aria-label="Navigasi halaman">
@if($records->onFirstPage())<span>Sebelumnya</span>@else<a href="{{ $records->previousPageUrl() }}">Sebelumnya</a>@endif
<span>Halaman {{ $records->currentPage() }} daripada {{ $records->lastPage() }}</span>
@if($records->hasMorePages())<a href="{{ $records->nextPageUrl() }}">Seterusnya</a>@else<span>Seterusnya</span>@endif
</nav>@endif
</div>
@endsection
