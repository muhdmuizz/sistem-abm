<section id="butiran-anggaran" class="bid-readiness" aria-labelledby="review-detail-heading">
    <div class="review-workspace-heading abm-section-heading">
        <h2 id="review-detail-heading">OS{{ $detail['code'] }} — {{ $detail['title'] }}</h2>
        <a class="button return-action" href="{{ route('reviews.show', ['bid' => $bid->id, 'versi' => $version]) }}#review-amounts" title="Tutup butiran"><x-abm-action-label icon="x" :compact="true">Tutup butiran</x-abm-action-label></a>
    </div>
    @php
        $sources = $detail['sources'];
        $overtime = $detail['code'] === '14000';
        $payroll = $detail['payroll'];
        $pageParams = ['bid' => $bid->id, 'page' => $sources->currentPage()] + $detail['params'];
    @endphp

    <form method="get" action="{{ route('reviews.show', $bid->id) }}#butiran-anggaran" class="review-filter-toolbar" role="search" aria-label="Tapis Butiran Anggaran" data-live-filter="review-financial-results" data-review-search>
        <input type="hidden" name="anggaran" value="{{ $detail['id'] }}">
        <input type="hidden" name="versi" value="{{ $version }}">
        <div class="review-filter-field"><label for="review-search">Cari Butiran</label><x-abm-reference-search id="review-search" name="carian" :value="$detail['query']" :placeholder="$payroll ? 'Nama atau jawatan' : 'Nama, ruj., tujuan'" :maxlength="100" :clearable="true" /></div>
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
        <a class="button subtle filter-reset" href="{{ route('reviews.show', ['bid' => $bid->id, 'anggaran' => $detail['id'], 'versi' => $version]) }}#butiran-anggaran" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a>
    </form>

    <div id="review-financial-feedback" class="notice error" role="alert" hidden><p>Carian tidak dapat dikemas kini. Rekod terdahulu masih dipaparkan.</p><button type="button" class="button" data-review-retry><x-abm-action-label icon="refresh">Cuba Semula</x-abm-action-label></button></div>
    <div id="review-financial-results" class="abm-result-region" data-live-filter-results>
    <p class="review-result-count small" data-live-filter-count>{{ $sources->total() }} rekod</p>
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
                                        <x-abm-review-match :value="'Butiran #'.$row['id']" :query="$detail['query']" />
                                    </a>
                                    @include('abm.review.anchor-links', ['anchorEstimate' => $detail['id'], 'anchorSource' => $row['id']])
                                    @else
                                        JIK
                                    @endif
                                </th>
                            @endunless
                            <td><x-abm-review-match :value="$row['workplace']" :query="$detail['query']" /></td>
                            <td><x-abm-review-match :value="$row['name'] ?? '—'" :query="$detail['query']" /></td>
                            <td><x-abm-review-match :value="$row['position'] ?? '—'" :query="$detail['query']" /></td>
                            <td><x-abm-review-match :value="$row['grade'] ?? '—'" :query="$detail['query']" /></td>
                            @unless($payroll)
                                <td><x-abm-review-match :value="$row['description'] ?: '—'" :query="$detail['query']" /></td>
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
