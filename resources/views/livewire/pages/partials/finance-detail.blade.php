<div class="finance-detail-heading"><div><strong>{{ $type==='invoices'?$detail->number:$detail->description }}</strong><p>{{ $suppliers->firstWhere('id',$detail->supplier_id)?->name??'Fără furnizor' }} · {{ ($type==='invoices'?$detail->invoice_date:$detail->date)->format('d.m.Y') }}</p></div><x-finance-status :status="$detail->status" :type="$detail->document_type"/></div>
<x-closed-period-warning :periods="$closedPeriods"/>
@if($detail->status==='draft')
    <button class="secondary-button action-button" wire:click="editDraft"><x-icon name="pencil"/>Editează / finalizează draftul</button>
@endif
@if($type==='invoices')
    <section class="finance-summary">
        <h3>Situația facturii · {{ $detail->currency }}</h3>
        <dl>
            @foreach(['subtotal_minor'=>'Subtotal','tax_minor'=>'TVA','total_minor'=>'Total brut'] as $key=>$label)
                <div><dt>{{ $label }}</dt><dd>{{ str_replace(' lei',' '.$detail->currency,\App\Support\MinorMoney::format($detail->{$key})) }}</dd></div>
            @endforeach
            @foreach(['paid'=>'Plătit','credited'=>'Stornări asociate','remaining'=>'Rest de plată','credit_balance'=>'Sold creditor'] as $key=>$label)
                <div @class(['finance-impact-total'=>$key==='remaining'])><dt>{{ $label }}</dt><dd>{{ str_replace(' lei',' '.$detail->currency,\App\Support\MinorMoney::format($balance[$key])) }}</dd></div>
            @endforeach
        </dl>
        <p class="field-help">Scadență: {{ $detail->due_date?->format('d.m.Y')??'—' }} · CUI: {{ $detail->supplier_tax_id??'—' }}</p>
        @if($detail->original_invoice_id)<p class="field-help">Storno asociat facturii ID {{ $detail->original_invoice_id }}.</p>@endif
        @if($balance['credit_balance']>0)<p class="finance-note">Sold creditor statistic; aplicația nu execută rambursări sau compensări.</p>@endif
    </section>
    <section class="finance-detail-section"><h3>Linii și alocări lunare</h3>
        @foreach($detailLines as $line)
            <article class="budget-document">
                <div class="budget-document-top"><strong>{{ $line->description }}</strong><strong>{{ str_replace(' lei',' '.$detail->currency,\App\Support\MinorMoney::format($line->total_minor)) }}</strong></div>
                <p>{{ $categories->firstWhere('id',$line->expense_category_id)?->name }} · {{ $centers->firstWhere('id',$line->cost_center_id)?->name }} · {{ $line->quantity }} × {{ str_replace(' lei',' '.$detail->currency,\App\Support\MinorMoney::format($line->unit_price_minor)) }}</p>
                @foreach($allocations->get($line->id,collect()) as $a)<div class="finance-compact-row"><span>{{ sprintf('%02d.%04d',$a->month,$a->year) }}</span><strong>{{ \App\Support\MinorMoney::format($a->amount_minor) }} brut · {{ \App\Support\MinorMoney::format($a->net_amount_minor) }} net</strong></div>@endforeach
            </article>
        @endforeach
    </section>
    <section class="finance-detail-section"><h3>Documente atașate</h3>
        @forelse($attachments as $a)
            <a class="secondary-button action-button" href="{{ route('documents.download',['factura',$a->id]) }}"><x-icon name="download"/>{{ $a->original_name }}</a>
        @empty
            <p class="field-help">Niciun document atașat.</p>
        @endforelse
    </section>
    <section class="finance-detail-section"><h3>Plăți înregistrate</h3><p class="field-help">Înregistrări manuale în moneda facturii. Nu se execută tranzacții bancare și nu se consumă din nou bugetul.</p>
        @forelse($payments as $p)
            <article class="budget-document" wire:key="payment-{{ $p->id }}"><div class="budget-document-top"><strong>{{ $p->date->format('d.m.Y') }} · {{ ['transfer'=>'Transfer','cash'=>'Numerar','card'=>'Card','other'=>'Altă metodă'][$p->method]??$p->method }}</strong><strong>{{ str_replace(' lei',' '.$detail->currency,\App\Support\MinorMoney::format($p->amount_minor)) }}</strong></div><p>{{ $p->account }} · {{ $p->note }}</p>
                <div class="finance-buttons">
                    @if($p->attachment_path)<a class="secondary-button action-button" href="{{ route('documents.download',['plata',$p->id]) }}"><x-icon name="download"/>Document</a>@endif
                    <button class="secondary-button" type="button" wire:click="removePayment({{ $p->id }})" wire:confirm="Anulezi doar înregistrarea acestei plăți?">Anulează înregistrarea</button>
                </div>
            </article>
        @empty
            <p class="field-help">Nu există plăți înregistrate.</p>
        @endforelse
        @if($detail->document_type==='normal'&&in_array($detail->status,['finalized','partially_paid'])&&$balance['remaining']>0)
            <form class="admin-form finance-line" wire:submit="addPayment">
                <h3>Înregistrează plată</h3>
                <div class="form-grid">
                    <label>Data plății<input type="date" wire:model="payment.date" required></label>
                    <label>Sumă ({{ $detail->currency }})<input wire:model="payment.amount" inputmode="decimal" required></label>
                    <label>Metodă<select wire:model="payment.method" aria-label="Metodă plată"><option value="transfer">Transfer</option><option value="cash">Numerar</option><option value="card">Card</option><option value="other">Altă metodă</option></select></label>
                    <label>Cont bancar / casă<input wire:model="payment.account" maxlength="120" required></label>
                    <label class="full-field">Notă<textarea wire:model="payment.note" rows="2" maxlength="2000"></textarea></label>
                    <label class="full-field">Document plată (opțional)<input type="file" wire:model="paymentAttachment" accept=".pdf,.jpg,.jpeg,.png,.webp"></label>
                </div>
                <button type="submit" class="primary-button" wire:loading.attr="disabled" wire:target="paymentAttachment,addPayment">Înregistrează plata</button>
            </form>
        @endif
    </section>
@else
    <section class="finance-summary"><h3>Cheltuială</h3><dl><div><dt>Total brut</dt><dd>{{ \App\Support\MinorMoney::format($detail->amount_minor) }}</dd></div><div><dt>TVA inclus</dt><dd>{{ \App\Support\MinorMoney::format($detail->tax_minor) }}</dd></div><div><dt>Lună bugetară</dt><dd>{{ sprintf('%02d.%04d',$detail->month,$detail->year) }}</dd></div><div><dt>Categorie</dt><dd>{{ $categories->firstWhere('id',$detail->expense_category_id)?->name }}</dd></div></dl>
        @if($detail->attachment_path)<a class="secondary-button action-button" href="{{ route('documents.download',['cheltuiala',$detail->id]) }}"><x-icon name="download"/>Descarcă document</a>@endif
    </section>
@endif
@if($detail->status==='draft')
    <button type="button" class="secondary-button finance-cancel" wire:click="discardDraft" wire:confirm="Ștergi definitiv acest draft și documentele sale? Operațiunea nu se poate anula; auditul rămâne."><x-icon name="trash-2"/>Șterge draftul</button>
@elseif($detail->status!=='cancelled')
    <button type="button" class="secondary-button finance-cancel" wire:click="cancelRecord" wire:confirm="Anulezi documentul? Va fi exclus din realizat; istoricul rămâne disponibil."><x-icon name="x-circle"/>Anulează documentul</button>
@endif
<section class="finance-detail-section"><h3>Istoric modificări</h3>
    @forelse($history??[] as $event)
        <article class="finance-audit-row"><div class="finance-compact-row"><strong>{{ $event->actor??'Sistem' }}</strong><small>{{ $event->created_at->format('d.m.Y H:i') }}</small></div><p>{{ $event->entity }} · {{ $event->field }}</p><div class="finance-audit-values"><span>{{ $event->old_value??'—' }}</span><x-icon name="arrow-right"/><span>{{ $event->new_value??'—' }}</span></div></article>
    @empty
        <p class="field-help">Nu există modificări înregistrate.</p>
    @endforelse
    @if($history&&$history->total()>25)<div class="pagination-actions"><button class="secondary-button" wire:click="previousPage('historyPage')" @disabled($history->onFirstPage())>Înapoi</button><span>{{ $history->currentPage() }} / {{ $history->lastPage() }}</span><button class="secondary-button" wire:click="nextPage('historyPage')" @disabled(!$history->hasMorePages())>Următoarea</button></div>@endif
</section>
