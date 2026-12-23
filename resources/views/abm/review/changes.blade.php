<section id="perubahan-bidaan" class="bid-readiness" aria-labelledby="review-changes-heading">
    <h2 id="review-changes-heading">Perubahan Sejak Penghantaran Terdahulu</h2>
    <dl class="bid-context-facts">
        @foreach($changes['counts'] as $label => $count)<div><dt>{{ $label }}</dt><dd class="review-numeric">{{ $count }}</dd></div>@endforeach
    </dl>
    @if($submissionNote['tiada_perubahan'] ?? false)
        <p><strong>Tiada Perubahan</strong></p>
        @if(filled($submissionNote['justifikasi'] ?? null))
            <x-abm-authored-note label="Justifikasi Penghantaran Semula" :message="$submissionNote['justifikasi']"
                :author="$submissionAuthors[$submission->penghantar_id] ?? null" role="Penyedia Bidaan"
                :timestamp="$submission->dihantar_pada" />
        @endif
    @endif
    @if($changeRows->isNotEmpty())
        <div class="review-financial-table">
            <table>
                <thead><tr><th scope="col">Butiran</th><th scope="col">Anggaran</th><th scope="col">Perubahan</th></tr></thead>
                <tbody>
                    @foreach($changeRows as $change)
                        <tr>
                            <th scope="row"><a href="{{ route('reviews.show', ['bid' => $bid->id, 'versi' => $version,
                                'perubahan' => $change['id'], 'halaman_perubahan' => $changeRows->currentPage()]) }}#perubahan-terpilih">Butiran #{{ $change['id'] }}</a></th>
                            <td>OS{{ $change['code'] }} — {{ $change['title'] }}</td>
                            <td>{{ $change['kind'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $changeRows->fragment('perubahan-bidaan')->links() }}
    @endif
    @if($changeRecord)
        <section id="perubahan-terpilih" class="abm-nested-section" aria-label="Nilai Penghantaran">
            <h3>Nilai Penghantaran · Butiran #{{ $changeRecord['id'] }}</h3>
            <div class="review-compare">
                @foreach([[$previousSubmission, $changeRecord['before']], [$submission, $changeRecord['after']]] as [$side, $record])
                    <div>
                        <h4>Versi {{ $side->versi }}</h4>
                        <p>{{ $submissionAuthors[$side->penghantar_id] ?? '—' }} · {{ \Carbon\CarbonImmutable::parse($side->dihantar_pada)->setTimezone('Asia/Kuala_Lumpur')->format('d/m/Y H:i') }}</p>
                        @if($record)
                            @include('abm.review.snapshot-fields', ['fields' => $record['data_sumber'], 'detail' => ['code' => $record['kod']]])
                            <ul class="review-numeric">@foreach($record['hasil'] as $result)<li><x-abm-money :amount="$result['amaun']" /></li>@endforeach</ul>
                        @else
                            <p>Tiada butiran dalam versi ini.</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</section>
