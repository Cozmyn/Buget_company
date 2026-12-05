<div class="finance-page">
    <div class="budget-heading">
        <div><h2>Registru cheltuieli</h2><p>Documente atribuite perioadei selectate · {{ $period->month?sprintf('%02d.%04d',$period->month,$period->year):'Tot anul '.$period->year }}</p></div>
        <div class="finance-buttons">
            <a class="secondary-button action-button" href="{{ route('reports.export',['format'=>'xlsx','report'=>$type==='invoices'?'invoice-register':'expense-register','year'=>$period->year,'month'=>$period->month??'all','filters'=>$filters,'sort'=>$sort,'direction'=>$direction]) }}"><x-icon name="file-spreadsheet"/>Export Excel</a>
            <a class="secondary-button action-button" href="{{ route('reports.export',['format'=>'csv','report'=>$type==='invoices'?'invoice-register':'expense-register','year'=>$period->year,'month'=>$period->month??'all','filters'=>$filters,'sort'=>$sort,'direction'=>$direction]) }}"><x-icon name="file-down"/>Export CSV</a>
            <button type="button" class="secondary-button action-button" wire:click="newExpense"><x-icon name="plus"/>Cheltuială manuală</button>
            <button type="button" class="primary-button action-button" wire:click="newInvoice"><x-icon name="plus"/>Adaugă factură</button>
        </div>
    </div>
    <div class="budget-switch finance-type-switch" role="group" aria-label="Tip document">
        <button type="button" wire:click="setType('invoices')" @class(['selected'=>$type==='invoices']) aria-pressed="{{ $type==='invoices'?'true':'false' }}"><x-icon name="receipt-text"/>Facturi de cumpărare</button>
        <button type="button" wire:click="setType('manual')" @class(['selected'=>$type==='manual']) aria-pressed="{{ $type==='manual'?'true':'false' }}"><x-icon name="wallet"/>Cheltuieli manuale</button>
    </div>
    <div class="finance-totals">
        @foreach($type==='invoices'?['billed'=>['Total brut după stornări','receipt-text','expense'],'paid'=>['Total plătit','check-circle','actual'],'remaining'=>['Rest de plată','clock','actual']]:['billed'=>['Cheltuieli brute realizate','wallet','expense'],'paid'=>['TVA inclus','calculator','actual'],'remaining'=>['Valoare fără TVA','receipt-text','actual']] as $key=>$metric)
            <article class="card finance-metric"><span class="kpi-icon {{ $metric[2] }}"><x-icon :name="$metric[1]"/></span><span>{{ $metric[0] }}</span><strong class="{{ $metric[2] }}">{{ \App\Support\MinorMoney::format($totals[$key]) }}</strong><small>Documente finalizate din selecție</small></article>
        @endforeach
    </div>
    <section class="card finance-list">
        <div class="section-heading"><div><h2>{{ $type==='invoices'?'Facturi':'Cheltuieli manuale' }}</h2><p>{{ $records->total() }} documente · {{ $type==='invoices'?'Totalurile listei reprezintă documentele integrale selectate; realizatul bugetar folosește alocările lunare și baza TVA din Setări.':'Sume atribuite lunii de buget.' }}</p></div></div>
        <div class="finance-filters">
            <label class="search-control"><x-icon name="search"/><input type="search" wire:model.live.debounce.300ms="filters.search" aria-label="Caută documente" placeholder="Caută documente" maxlength="100"></label>
            <label><span>Furnizor</span><select wire:model.live="filters.supplier" aria-label="Filtru furnizor"><option value="">Toți</option>
                @foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
            </select></label>
            <label><span>Categorie</span><select wire:model.live="filters.category" aria-label="Filtru categorie"><option value="">Toate</option>
                @foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
            </select></label>
            <label><span>Departament</span><select wire:model.live="filters.department" aria-label="Filtru departament"><option value="">Toate</option>
                @foreach($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
            </select></label>
            <label><span>Centru de cost</span><select wire:model.live="filters.center" aria-label="Filtru centru de cost"><option value="">Toate</option>
                @foreach($centers->filter(fn($c)=>empty($filters['department'])||(int)$c->department_id===(int)$filters['department']) as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
            </select></label>
            <label><span>Stare</span><select wire:model.live="filters.status" aria-label="Filtru stare"><option value="">Toate</option>
                @foreach($statuses as $key=>$label)
                    @if($type==='invoices'||!in_array($key,['paid','partially_paid','fully_credited']))
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endif
                @endforeach
            </select></label>
        </div>
        @if(array_filter($filters))
            <div class="active-filters">
                @foreach(['search'=>'Căutare','supplier'=>'Furnizor','category'=>'Categorie','department'=>'Departament','center'=>'Centru','status'=>'Stare'] as $key=>$label)
                    @if(!empty($filters[$key]))
                        @php
                        $value=match($key){'supplier'=>$suppliers->firstWhere('id',(int)$filters[$key])?->name,'category'=>$categories->firstWhere('id',(int)$filters[$key])?->name,'department'=>$departments->firstWhere('id',(int)$filters[$key])?->name,'center'=>$centers->firstWhere('id',(int)$filters[$key])?->name,'status'=>$statuses[$filters[$key]]??null,default=>$filters[$key]};
                        @endphp
                        <span class="filter-chip">{{ $label }}: {{ $value??'—' }}</span>
                    @endif
                @endforeach
                <button class="secondary-button" wire:click="clearFilters" type="button">Resetează</button>
            </div>
        @endif
        <div wire:loading.delay wire:target="filters,sortBy,setType,refreshPeriod,nextPage,previousPage" class="list-skeleton" role="status" aria-label="Se încarcă">@foreach(range(1,4) as $i)<span></span>@endforeach</div>
        <div wire:loading.remove wire:target="filters,sortBy,setType,refreshPeriod,nextPage,previousPage">
            @if($records->isEmpty())
                <div class="empty-state"><x-icon name="receipt-text"/><h3>Nu există documente în această selecție.</h3><p>{{ array_filter($filters)?'Schimbă filtrele sau perioada.':'Înregistrează prima factură sau cheltuială manuală.' }}</p><button class="primary-button" wire:click="{{ $type==='invoices'?'newInvoice':'newExpense' }}">{{ $type==='invoices'?'Adaugă factură':'Adaugă cheltuială' }}</button></div>
            @else
                <table class="admin-table finance-table">
                    <thead><tr>
                        @foreach(['date'=>'Data','partner'=>'Furnizor','number'=>$type==='invoices'?'Nr. factură':'Descriere','category'=>'Categorie','total'=>'Total','paid'=>$type==='invoices'?'Plătit':'TVA','status'=>'Stare'] as $key=>$label)
                            <th scope="col" aria-sort="{{ $sort===$key?($direction==='asc'?'ascending':'descending'):'none' }}">
                                @if($key==='category')
                                    {{ $label }}
                                @else
                                    <button type="button" class="finance-sort" wire:click="sortBy('{{ $key }}')">{{ $label }}<x-icon :name="$sort===$key?($direction==='asc'?'arrow-up':'arrow-down'):'arrow-up-down'"/></button>
                                @endif
                            </th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach($records as $record)
                            <tr wire:key="finance-{{ $type }}-{{ $record->id }}">
                                <td data-label="Data">{{ ($type==='invoices'?$record->invoice_date:$record->date)->format('d.m.Y') }}</td>
                                <td data-label="Furnizor"><span>{{ $record->partner??'—' }}</span></td>
                                <td data-label="{{ $type==='invoices'?'Nr. factură':'Descriere' }}"><button type="button" class="finance-detail-link" wire:click="showDetail({{ $record->id }})">{{ $type==='invoices'?$record->number:$record->description }}<x-icon name="chevron-right"/></button></td>
                                <td data-label="Categorie"><span class="finance-category-text">{{ $categoryNames[$record->id]??'—' }}</span></td>
                                <td data-label="Total" class="money-cell"><strong>{{ $record->document_type==='storno'?'−':'' }}{{ $type==='invoices'?str_replace(' lei',' '.$record->currency,\App\Support\MinorMoney::format($record->total_minor)):\App\Support\MinorMoney::format($record->amount_minor) }}</strong>
                                    @if($type==='invoices'&&$record->currency!=='RON')<small>{{ \App\Support\MinorMoney::format((int)$record->allocated_minor) }}</small>@endif
                                </td>
                                <td data-label="{{ $type==='invoices'?'Plătit':'TVA' }}" class="money-cell">{{ $type==='invoices'?str_replace(' lei',' '.$record->currency,\App\Support\MinorMoney::format((int)$record->paid_minor)):\App\Support\MinorMoney::format($record->tax_minor) }}</td>
                                <td data-label="Stare"><x-finance-status :status="$record->status" :type="$record->document_type"/></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <x-catalog-pagination :paginator="$records"/>
            @endif
        </div>
    </section>
    @if($panel!=='')
        <div class="editor-backdrop" wire:click.self="closePanel">
            <section class="editor-panel finance-panel {{ $panel==='invoice'&&$step>=2||$panel==='manual'?'finance-panel-wide':'' }}" role="dialog" aria-modal="true" aria-labelledby="finance-panel-title" x-data x-trap.inert.noscroll="true" @keydown.escape.window="$wire.closePanel()">
                <header class="editor-heading"><div>
                    <h2 id="finance-panel-title">{{ $panel==='invoice'?($editingId?'Editează factura':'Adaugă factură'):($panel==='manual'?($editingId?'Editează cheltuiala':'Cheltuială manuală'):($type==='invoices'?'Detaliu factură':'Detaliu cheltuială')) }}</h2>
                    <p>{{ $panel==='detail'?'Document, plăți și istoricul modificărilor':'Introdu documentul pentru controlul bugetar intern.' }}</p>
                </div><button type="button" class="icon-button" wire:click="closePanel" aria-label="Închide"><x-icon name="x"/></button></header>
                @if($errors->any())
                    <div class="budget-error" role="alert"><x-icon name="alert-triangle"/><div>
                        @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                    </div></div>
                @endif
                @if($panel==='invoice')
                    @include('livewire.pages.partials.invoice-wizard')
                @elseif($panel==='manual')
                    @include('livewire.pages.partials.manual-expense')
                @elseif($detail)
                    @include('livewire.pages.partials.finance-detail')
                @endif
            </section>
        </div>
    @endif
</div>
