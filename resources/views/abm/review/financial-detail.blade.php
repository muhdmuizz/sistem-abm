<section id="butiran-anggaran" class="bid-readiness" aria-labelledby="review-detail-heading">
    <div class="review-workspace-heading">
        <h2 id="review-detail-heading">OS{{ $detail['code'] }} — {{ $detail['title'] }}</h2>
        <a href="{{ route('reviews.show', ['bid' => $bid->id, 'versi' => $version]) }}#review-amounts">Tutup butiran</a>
    </div>
    @php
        $sources = $detail['sources'];
        $overtime = $detail['code'] === '14000';
        $payroll = $detail['payroll'];
        $pageParams = ['bid' => $bid->id, 'page' => $sources->currentPage()] + $detail['params'];
    @endphp

    <form method="get" action="{{ route('reviews.show', $bid->id) }}#butiran-anggaran" class="review-filter-toolbar" role="search" aria-label="Tapis Butiran Anggaran" data-live-filter="review-financial-results">
        <input type="hidden" name="anggaran" value="{{ $detail['id'] }}">
        <input type="hidden" name="versi" value="{{ $version }}">
        <label>Cari Butiran <input type="search" name="carian" value="{{ $detail['query'] }}" maxlength="100"></label>
        @unless($payroll)
            <label>Susun mengikut
                <select name="susun">
                    <option value="rujukan" @selected($detail['sort'] === 'rujukan')>Rujukan</option>
                    <option value="amaun-tinggi" @selected($detail['sort'] === 'amaun-tinggi')>Amaun tertinggi</option>
                    <option value="amaun-rendah" @selected($detail['sort'] === 'amaun-rendah')>Amaun terendah</option>
                </select>
            </label>
        @endunless
        <button type="submit" class="button" data-live-filter-submit title="Tapis"><x-abm-action-label icon="filter" :compact="true">Tapis</x-abm-action-label></button>
        <a href="{{ route('reviews.show', ['bid' => $bid->id, 'anggaran' => $detail['id'], 'versi' => $version]) }}#butiran-anggaran">Set Semula</a>
    </form>

    <div id="review-financial-results" data-live-filter-results>
    @if($sources->isNotEmpty())
        <div class="review-financial-table" tabindex="0" role="region" aria-labelledby="review-detail-heading">
            <table>
                <thead><tr>
                    @unless($payroll)<th scope="col">Rujukan</th>@endunless
                    <th scope="col">Tempat Bertugas</th>
                    <th scope="col">Nama</th>
                    <th scope="col">Jawatan</th>
                    <th scope="col">Gred</th>
                    @unless($payroll)
                        <th scope="col">Program / Aktiviti / Tujuan</th>
                        @if($overtime)
                            <th scope="col" class="numeric">Jam Sehari</th>
                            <th scope="col" class="numeric">Bil. Hari Sebulan</th>
                            <th scope="col" class="numeric">Bilangan Bulan</th>
                        @endif
                        <th scope="col" class="numeric review-amount" @if($detail['sort'] !== 'rujukan') aria-sort="{{ $detail['sort'] === 'amaun-rendah' ? 'ascending' : 'descending' }}" @endif>Amaun Rasmi</th>
                    @endunless
                </tr></thead>
                <tbody>
                    @foreach($sources as $row)
                        <tr>
                            @unless($payroll)
                                <th scope="row">
                                    @if($row['id'] !== null)
                                    <a href="{{ route('reviews.show', $pageParams + ['butiran' => $row['id']]) }}#butiran-terpilih">
                                        Butiran #{{ $row['id'] }}
                                    </a>
                                    @include('abm.review.anchor-links', ['anchorEstimate' => $detail['id'], 'anchorSource' => $row['id']])
                                    @else
                                        JIK
                                    @endif
                                </th>
                            @endunless
                            <td>{{ $row['workplace'] }}</td>
                            <td>{{ $row['name'] ?? '—' }}</td>
                            <td>{{ $row['position'] ?? '—' }}</td>
                            <td>{{ $row['grade'] ?? '—' }}</td>
                            @unless($payroll)
                                <td>{{ $row['description'] ?: '—' }}</td>
                                @if($overtime)
                                    <td class="numeric">{{ $row['hours'] ?? '—' }}</td>
                                    <td class="numeric">{{ $row['days'] ?? '—' }}</td>
                                    <td class="numeric">{{ $row['months'] ?? '—' }}</td>
                                @endif
                                <td class="numeric review-amount"><x-abm-money :amount="$row['amount']" />
                                    @php($current = isset($detail['currentAmounts']) ? $detail['currentAmounts']->get($row['id']) : null)
                                    @if($current !== null && $row['amount'] !== null && !\Brick\Math\BigDecimal::of($current)->isEqualTo($row['amount']))
                                        <div class="small">Semasa: <x-abm-money :amount="$current" /></div>
                                    @endif
                                </td>
                            @endunless
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <nav class="pagination" aria-label="Halaman Butiran Anggaran">
            <span>{{ $sources->firstItem() }}–{{ $sources->lastItem() }} daripada {{ $sources->total() }} rekod</span>
            <div>
                @if(! $sources->onFirstPage())
                    <a href="{{ $sources->previousPageUrl() }}#butiran-anggaran">Sebelumnya</a>
                @endif
                @if($sources->hasMorePages())
                    <a href="{{ $sources->nextPageUrl() }}#butiran-anggaran">Seterusnya</a>
                @endif
            </div>
        </nav>
    @elseif($detail['count'])
        <p class="empty-state">Tiada rekod sepadan dengan carian.</p>
    @else
        <p class="empty-state">Tiada butiran dalam versi penghantaran ini.</p>
    @endif

    @if($detail['selected'])
        @include('abm.review.selected-source', ['row' => $detail['selected']])
    @endif
    </div>
</section>
