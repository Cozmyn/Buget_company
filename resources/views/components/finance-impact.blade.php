@props(['impact','categories','departments','centers','draft'=>false])
<aside class="finance-impact" aria-label="Impact bugetar">
    <h3><x-icon name="gauge"/> Impact bugetar</h3>
    <p>Simulare pe categoria, centrul de cost și luna alocării. Valorile sunt în RON · {{ app(\App\Domain\Finance\StatisticalBasis::class)->label() }}.</p>
    @if($draft)
        <p class="finance-note">Draftul nu consumă bugetul. Simularea arată impactul după finalizare.</p>
    @endif
    @if(!$impact || !$impact['rows'])
        <div class="finance-impact-empty"><x-icon name="calculator"/><p>Completează sumele și alocările pentru a vedea impactul.</p></div>
    @else
        @foreach($impact['rows'] as $entry)
            <article class="finance-impact-item">
                <strong>{{ $categories->firstWhere('id',$entry['category_id'])?->name }} · {{ sprintf('%02d.%04d',$entry['month'],$entry['year']) }}</strong>
                <small>{{ $departments->firstWhere('id',$entry['department_id'])?->name }} / {{ $centers->firstWhere('id',$entry['cost_center_id'])?->name }}</small>
                <dl>
                    <div><dt>Buget planificat</dt><dd>{{ \App\Support\MinorMoney::format($entry['planned']) }}</dd></div>
                    <div><dt>Realizat acum</dt><dd>{{ \App\Support\MinorMoney::format($entry['actual']) }}</dd></div>
                    <div><dt>Document nou</dt><dd>{{ $entry['amount']>0?'+':'' }}{{ \App\Support\MinorMoney::format($entry['amount']) }}</dd></div>
                    <div class="finance-impact-total"><dt>Realizat după</dt><dd>{{ \App\Support\MinorMoney::format($entry['after']) }}</dd></div>
                </dl>
                @if($entry['overrun']>0)
                    <p class="finance-overrun"><x-icon name="alert-triangle"/> Depășire: {{ \App\Support\MinorMoney::format($entry['overrun']) }}@if($entry['incremental_overrun']>0) (+{{ \App\Support\MinorMoney::format($entry['incremental_overrun']) }} față de acum)@endif</p>
                @else
                    <p class="finance-within"><x-icon name="check-circle"/> În limita bugetului</p>
                @endif
            </article>
        @endforeach
        @if($impact['omitted']>0)<p>Încă {{ $impact['omitted'] }} combinații neafișate; toate alocările sunt validate la salvare.</p>@endif
    @endif
</aside>
