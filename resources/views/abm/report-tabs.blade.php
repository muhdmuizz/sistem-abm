<nav class="report-tabs export-width" aria-label="Jenis eksport">
    <a class="button {{ $activeReport==='pdf'?'primary':'subtle' }}" href="{{ route('reports.index') }}" @if($activeReport==='pdf') aria-current="page" @endif><x-abm-action-label icon="pdf-file">Jana PDF</x-abm-action-label></a>
    <a class="button report-tab-excel {{ $activeReport==='excel'?'primary':'subtle' }}" href="{{ route('exports.index') }}" @if($activeReport==='excel') aria-current="page" @endif><x-abm-action-label icon="excel-file">Ekstrak Excel</x-abm-action-label></a>
</nav>