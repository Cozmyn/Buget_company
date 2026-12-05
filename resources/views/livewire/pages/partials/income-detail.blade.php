<div class="finance-detail-heading"><div><strong>{{ $detail->description }}</strong><p>{{ $detail->invoice_number??'Venit manual' }} · {{ $detail->date->format('d.m.Y') }}</p></div><x-income-status :record="$detail"/></div>
<section class="finance-summary"><h3>Situația venitului</h3><dl>
    <div><dt>Client</dt><dd>{{ $customers->firstWhere('id',$detail->customer_id)?->name??'—' }}</dd></div>
    <div><dt>Categorie</dt><dd>{{ $categories->firstWhere('id',$detail->income_category_id)?->name }}</dd></div>
    <div><dt>Departament / centru</dt><dd>{{ $departments->firstWhere('id',$detail->department_id)?->name }} / {{ $centers->firstWhere('id',$detail->cost_center_id)?->name }}</dd></div>
    <div><dt>Total brut</dt><dd>{{ \App\Support\MinorMoney::format($detail->amount_minor) }}</dd></div>
    <div><dt>TVA</dt><dd>{{ \App\Support\MinorMoney::format($detail->tax_minor) }}</dd></div>
    <div><dt>Total net</dt><dd>{{ \App\Support\MinorMoney::format($detail->amount_minor-$detail->tax_minor) }}</dd></div>
    <div><dt>{{ $detail->document_type==='storno'?'Data regularizării':'Data încasării' }}</dt><dd>{{ $detail->received_date?->format('d.m.Y')??($detail->document_type==='storno'?'Neregularizat':'Neîncasat') }}</dd></div>
    <div><dt>Perioadă de recunoaștere</dt><dd>{{ in_array($detail->status,\App\Domain\Income\IncomeRecognition::REALIZED_STATUSES,true)?($detail->{$recognitionColumn}?->format('m.Y')??'Nerecunoscut încă'):'Nerecunoscut' }}</dd></div>
    <div class="finance-impact-total"><dt>Valoare statistică</dt><dd class="income">{{ in_array($detail->status,\App\Domain\Income\IncomeRecognition::REALIZED_STATUSES)&&$detail->{$recognitionColumn}?\App\Support\MinorMoney::format(($detail->document_type==='storno'?-1:1)*app(\App\Domain\Finance\StatisticalBasis::class)->amount($detail->amount_minor,$detail->tax_minor)):'—' }}</dd></div>
</dl>
<p class="finance-note" role="status">{{ app(\App\Domain\Income\IncomeRecognition::class)->explanation($detail) }}</p>
<p class="field-help">Monedă document: RON.</p>
@if($detail->original_income_id)<p class="field-help">Storno asociat venitului ID {{ $detail->original_income_id }}.</p>@endif
@if($detail->recurrence_source_id)<p class="field-help">Generat pentru {{ $detail->recurrence_month?->format('m.Y') }} din venitul ID {{ $detail->recurrence_source_id }}.</p>@endif
@if($detail->attachment_path)<a class="secondary-button action-button" href="{{ route('documents.download',['venit',$detail->id]) }}"><x-icon name="download"/>Descarcă document</a>@endif
</section>
@if($detail->status==='draft')
    <div class="finance-buttons"><button class="primary-button income-primary" wire:click="editDraft">Editează / finalizează draftul</button><button class="secondary-button" wire:click="discardDraft" wire:confirm="Ștergi definitiv draftul? Auditul rămâne.">Șterge draftul</button></div>
@elseif(in_array($detail->status,\App\Domain\Income\IncomeRecognition::REALIZED_STATUSES))
    <section class="finance-detail-section"><h3>{{ $detail->document_type==='storno'?'Data regularizării (restituire / compensare)':'Data încasării' }}</h3>
        <form class="admin-form finance-line" wire:submit="markReceived">
            <label>{{ $detail->document_type==='storno'?'Data regularizării':'Data încasării' }}<input type="date" wire:model.live="receiptDate" aria-label="{{ $detail->document_type==='storno'?'Data regularizării':'Data încasării' }}" min="{{ $detail->date->toDateString() }}" max="{{ now()->toDateString() }}" required></label>
            <p class="field-help">{{ $detail->document_type==='storno'?'Înregistrează data restituirii sau compensării efective, nu data facturii originale.':'Înregistrează doar data efectivă a încasării integrale.' }} Data nu poate preceda documentul sau depăși ziua curentă. Nu execută plăți.</p>
            <button type="submit" class="primary-button income-primary">{{ $detail->document_type==='storno'?'Salvează data regularizării':'Salvează data încasării' }}</button>
            @if($detail->received_date)<button type="button" class="secondary-button" wire:click="clearReceipt" wire:confirm="Elimini data încasării/regularizării?">{{ $detail->document_type==='storno'?'Elimină data regularizării':'Elimină data încasării' }}</button>@endif
        </form>
    </section>
    @if($detail->recurring_monthly)
        <section class="finance-detail-section"><h3><x-icon name="repeat"/> Recurență lunară</h3>
            @php $window=app(\App\Domain\Income\RecurrenceWindow::class);$first=$window->firstFor($detail);$last=$window->max(); @endphp
            <form class="admin-form finance-line" wire:submit="generateRecurring">
                <label>Luna apariției<input type="month" wire:model="recurrenceMonth" aria-label="Luna apariției" min="{{ $first }}" max="{{ $last }}" @disabled($first>$last) required></label>
                <p class="field-help">Generează un draft unic, fără încasare sau document copiat. Fereastra permisă: luna curentă și următoarele două luni ({{ $window->min() }} – {{ $last }}), strict după luna sursei. @if($first>$last) Nu există încă o lună eligibilă pentru această sursă. @endif</p>
                <button type="submit" class="primary-button income-primary" @disabled($first>$last)>Generează draft lunar</button>
                <button type="button" class="secondary-button" wire:click="stopRecurrence" wire:confirm="Oprești generarea viitoare? Documentele existente rămân.">Oprește recurența</button>
            </form>
        </section>
    @endif
    <div class="finance-buttons">
        @if($detail->document_type==='normal')<button class="secondary-button action-button" wire:click="createCredit"><x-icon name="undo-2"/>Creează storno</button>@endif
        <button class="secondary-button finance-cancel" wire:click="cancelRecord" wire:confirm="Anulezi documentul? Va fi exclus din realizat."><x-icon name="x-circle"/>Anulează documentul</button>
    </div>
@endif
<section class="finance-detail-section"><h3>Istoric modificări</h3>
    @forelse($history??[] as $event)
        <article class="finance-audit-row"><div class="finance-compact-row"><strong>{{ $event->actor??'Sistem' }}</strong><small>{{ $event->created_at->format('d.m.Y H:i') }}</small></div><p>{{ $event->field }}</p><div class="finance-audit-values"><span>{{ $event->old_value??'—' }}</span><x-icon name="arrow-right"/><span>{{ $event->new_value??'—' }}</span></div></article>
    @empty<p class="field-help">Nu există modificări.</p>@endforelse
    @if($history&&$history->total()>25)<div class="pagination-actions"><button class="secondary-button" wire:click="previousPage('historyPage')" @disabled($history->onFirstPage())>Înapoi</button><span>{{ $history->currentPage() }} / {{ $history->lastPage() }}</span><button class="secondary-button" wire:click="nextPage('historyPage')" @disabled(!$history->hasMorePages())>Următoarea</button></div>@endif
</section>
