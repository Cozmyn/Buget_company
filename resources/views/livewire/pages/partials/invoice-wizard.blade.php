<ol class="finance-steps" aria-label="Pașii facturii">
    @foreach(['Date factură','Linii','Distribuție pe luni și atașament'] as $i=>$label)
        <li @class(['current'=>$step===$i+1,'done'=>$step>$i+1]) aria-current="{{ $step===$i+1?'step':'false' }}"><span>{{ $i+1 }}</span>{{ $label }}</li>
    @endforeach
</ol>
@if($step===1)
    <form class="admin-form" wire:submit="nextStep">
        <div class="form-grid">
            <label class="full-field">Furnizor<select wire:model.live="header.supplier_id" aria-label="Furnizor factură" required><option value="">Alege furnizor</option>
                @foreach($suppliers->where('active',true) as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
            </select></label>
            <label>CUI furnizor<input wire:model="header.supplier_tax_id" maxlength="30"></label>
            <label>Număr factură<input wire:model="header.number" required maxlength="100"></label>
            <label>Data facturii<input type="date" wire:model="header.invoice_date" required></label>
            <label>Scadență (opțional)<input type="date" wire:model="header.due_date"></label>
            <label>Monedă<select wire:model.live="header.currency" aria-label="Monedă">
                @foreach(\App\Domain\Expenses\InvoiceMath::CURRENCIES as $currency)<option value="{{ $currency }}">{{ $currency }}</option>@endforeach
            </select></label>
            <label>Curs RON / 1 unitate<input wire:model="header.rate" inputmode="decimal" @readonly($header['currency']==='RON') required><small class="field-help">Curs introdus manual, maximum 6 zecimale.</small></label>
            <label>Tip document<select wire:model.live="header.document_type" aria-label="Tip factură"><option value="normal">Factură normală</option><option value="storno">Storno / notă de credit</option></select></label>
            <label>Stare la salvare<select wire:model="header.status" aria-label="Stare factură"><option value="finalized">Finalizată</option><option value="draft">Draft</option></select></label>
            @if($header['document_type']==='storno')
                <label class="full-field">Factura originală<select wire:model="header.original_invoice_id" aria-label="Factura originală" required><option value="">Selectează factura originală</option>
                    @foreach($originalInvoices as $original)<option value="{{ $original->id }}">{{ $original->number }} · {{ $original->invoice_date->format('d.m.Y') }} · {{ $original->currency }}</option>@endforeach
                </select><small class="field-help">Același furnizor, monedă și curs. Sumele se introduc pozitiv; documentul scade din realizat.</small></label>
            @endif
        </div>
        @if($suppliers->where('active',true)->isEmpty())<p class="finance-note">Adaugă mai întâi un furnizor activ în <a href="{{ route('workspace.nomenclatoare') }}" wire:navigate>Nomenclatoare</a>.</p>@endif
        <footer class="editor-actions"><button type="button" class="secondary-button" wire:click="closePanel">Renunță</button><button type="submit" class="primary-button">Continuă la linii</button></footer>
    </form>
@else
    @if($step===3)<x-closed-period-warning :periods="$closedPeriods"/>@endif
    <div class="finance-wizard-layout">
        <form class="admin-form finance-wizard-main" wire:key="invoice-form-step-{{ $step }}" wire:submit="{{ $step===2?'nextStep':'saveInvoice' }}">
            @foreach($lines as $i=>$line)
                <section class="finance-line" wire:key="invoice-step-{{ $step }}-line-{{ $line['id']??$line['client_key']??$i }}">
                    <div class="finance-line-heading"><strong>Linia {{ $i+1 }}</strong>
                        @if($step===2&&count($lines)>1)<button type="button" class="icon-button" wire:click="removeLine({{ $i }})" aria-label="Elimină linia {{ $i+1 }}"><x-icon name="trash-2"/></button>@endif
                    </div>
                    @if($step===2)
                        <label>Descriere<input wire:model="lines.{{ $i }}.description" required maxlength="255"></label>
                        <div class="finance-form-grid">
                            <x-finance-dimensions :prefix="'lines.'.$i" :department-id="$line['department_id']" :departments="$departments" :centers="$centers" :categories="$leafCategories"/>
                            <label>Cantitate<input inputmode="decimal" wire:model.live.debounce.400ms="lines.{{ $i }}.quantity" required></label>
                            <label>Preț unitar ({{ $header['currency'] }})<input inputmode="decimal" wire:model.live.debounce.400ms="lines.{{ $i }}.unit_price" required></label>
                            <label>TVA (%)<input inputmode="decimal" wire:model.live.debounce.400ms="lines.{{ $i }}.vat" required></label>
                        </div>
                    @else
                        <p class="finance-line-description">{{ $line['description'] }} · {{ $categories->firstWhere('id',(int)$line['expense_category_id'])?->name }}</p>
                        <div class="finance-allocation-tools">
                            <label>Începând cu luna<input type="month" wire:model="lines.{{ $i }}.start" aria-label="Prima lună linia {{ $i+1 }}"></label>
                            <label>Număr luni<input type="number" min="1" max="60" wire:model="lines.{{ $i }}.count" aria-label="Număr luni linia {{ $i+1 }}"></label>
                            <button type="button" class="secondary-button" wire:click="spreadLine({{ $i }})">Distribuie uniform</button>
                        </div>
                        @foreach($line['allocations'] as $j=>$allocation)
                            <div class="finance-allocation-row" wire:key="allocation-{{ $i }}-{{ $j }}">
                                <label>Lună<input type="month" wire:model.live="lines.{{ $i }}.allocations.{{ $j }}.period" aria-label="Lună alocare {{ $i+1 }}-{{ $j+1 }}" required></label>
                                <label>Sumă brută RON<input inputmode="decimal" wire:model.live.debounce.400ms="lines.{{ $i }}.allocations.{{ $j }}.amount" aria-label="Sumă alocare {{ $i+1 }}-{{ $j+1 }}" required></label>
                                <button type="button" class="icon-button" wire:click="removeAllocation({{ $i }},{{ $j }})" aria-label="Elimină alocare" @disabled(count($line['allocations'])<=1)><x-icon name="trash-2"/></button>
                            </div>
                        @endforeach
                        <button class="secondary-button action-button" type="button" wire:click="addAllocation({{ $i }})"><x-icon name="plus"/>Adaugă lună</button>
                    @endif
                    @if(isset($prepared['lines'][$i]))
                        <div class="finance-line-total"><span>Total linie</span><strong>{{ str_replace(' lei',' '.$header['currency'],\App\Support\MinorMoney::format($prepared['lines'][$i]['data']['total_minor'])) }}@if($header['currency']!=='RON') · {{ \App\Support\MinorMoney::format($prepared['lines'][$i]['ron']) }}@endif</strong></div>
                    @endif
                </section>
            @endforeach
            @if($step===2)<button type="button" class="secondary-button action-button" wire:click="addLine"><x-icon name="plus"/>Adaugă linie</button>@endif
            @if($step===3)
                @if($draftAttachments->isNotEmpty())
                    <section class="finance-summary">
                        <h3>Atașamente existente</h3>
                        @foreach($draftAttachments as $a)
                            <div wire:key="draft-attachment-{{ $a->id }}">
                                <a href="{{ route('documents.download',['factura',$a->id]) }}">{{ $a->original_name }}</a>
                                <label><input type="checkbox" wire:model="removeAttachments" value="{{ $a->id }}"> Elimină la salvare</label>
                            </div>
                        @endforeach
                        <label>Înlocuiește un atașament (opțional)<select wire:model="replaceAttachment"><option value="">Adaugă un fișier nou</option>@foreach($draftAttachments as $a)<option value="{{ $a->id }}">{{ $a->original_name }}</option>@endforeach</select></label>
                        <small class="field-help">Eliminarea sau înlocuirea este efectuată numai la salvarea draftului.</small>
                    </section>
                @endif
                <label class="finance-upload">Atașament PDF sau imagine (opțional, max. 10 MB)<input type="file" wire:model="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp"><small class="field-help">Documentul este păstrat privat, în afara public/.</small></label>
                <p wire:loading wire:target="attachment" role="status">Se încarcă documentul…</p>
            @endif
            <footer class="editor-actions"><button type="button" class="secondary-button" wire:click="previousStep">Înapoi</button><button type="submit" class="primary-button" wire:loading.attr="disabled" wire:target="attachment,saveInvoice,nextStep">{{ $step===2?'Continuă la distribuție':'Salvează factura' }}</button></footer>
        </form>
        <div class="finance-summary-column">
            <section class="finance-summary"><h3>Total factură</h3>
                @if($prepared)
                    <dl>
                        @foreach(['subtotal_minor'=>'Subtotal','tax_minor'=>'TVA','total_minor'=>'Total brut'] as $key=>$label)
                            <div><dt>{{ $label }}</dt><dd>{{ str_replace(' lei',' '.$header['currency'],\App\Support\MinorMoney::format($prepared['header'][$key])) }}</dd></div>
                        @endforeach
                        <div><dt>Alocări brute RON</dt><dd>{{ \App\Support\MinorMoney::format($prepared['ron']) }}</dd></div>
                        <div class="finance-impact-total"><dt>Valoare statistică ({{ app(\App\Domain\Finance\StatisticalBasis::class)->mode()==='net'?'net':'brut' }})</dt><dd>{{ \App\Support\MinorMoney::format(app(\App\Domain\Finance\StatisticalBasis::class)->mode()==='net'?array_sum(array_column($prepared['lines'],'net_ron')):$prepared['ron']) }}</dd></div>
                    </dl>
                @else
                    <p>{{ $previewError??'Completează liniile pentru calculul totalului.' }}</p>
                @endif
            </section>
            @if($step===3)
                <x-finance-impact :impact="$impact" :categories="$categories" :departments="$departments" :centers="$centers" :draft="$header['status']==='draft'"/>
            @else
                <p class="finance-note">În pasul următor, repartizezi suma brută în RON și vezi impactul înainte de salvare.</p>
            @endif
        </div>
    </div>
@endif
