<div class="finance-page income-page">
    <div class="budget-heading">
        <div><h2>Registru venituri</h2><p>RON (lei) · {{ $recognitionLabel }} · {{ $basisLabel }} · {{ $period->month?sprintf('%02d.%04d',$period->month,$period->year):'Tot anul '.$period->year }}</p></div>
        <div class="finance-buttons">
            <a class="secondary-button action-button" href="{{ route('reports.export',['format'=>'xlsx','report'=>'income-register','year'=>$period->year,'month'=>$period->month??'all','filters'=>$filters,'sort'=>$sort,'direction'=>$direction]) }}"><x-icon name="file-spreadsheet"/>Export Excel</a>
            <a class="secondary-button action-button" href="{{ route('reports.export',['format'=>'csv','report'=>'income-register','year'=>$period->year,'month'=>$period->month??'all','filters'=>$filters,'sort'=>$sort,'direction'=>$direction]) }}"><x-icon name="file-down"/>Export CSV</a>
            <button type="button" class="secondary-button action-button" wire:click="newIncome('manual')"><x-icon name="plus"/>Venit manual</button>
            <button type="button" class="primary-button action-button income-primary" wire:click="newIncome('invoice')"><x-icon name="plus"/>Adaugă factură de vânzare</button>
        </div>
    </div>
    <div class="finance-totals">
        @foreach(['actual'=>['Venit realizat','trending-up',$basisLabel],'received'=>['Documente încasate','check-circle','Brut, în selecție'],'outstanding'=>['Documente neîncasate','clock','Brut, în selecție']] as $key=>$metric)
            <article class="card finance-metric"><span class="kpi-icon income"><x-icon :name="$metric[1]"/></span><span>{{ $metric[0] }}</span><strong class="income">{{ \App\Support\MinorMoney::format($totals[$key]) }}</strong><small>{{ $metric[2] }}</small></article>
        @endforeach
    </div>
    <section class="card income-chart-card">
        <div class="chart-heading">
            <div><h2>Plan vs Realizat — venituri</h2><p>{{ $period->year }} · {{ $basisLabel }} · filtre categorie, departament și centru</p></div>
            <div class="chart-legend"><span><i style="background:#CBD5E1"></i>Plan</span><span><i style="background:#16A34A"></i>Realizat</span></div>
        </div>
        <div class="income-chart-summary">
            <div><span>Plan perioadă</span><strong>{{ \App\Support\MinorMoney::format($metrics['planned']) }}</strong></div>
            <div><span>Realizat perioadă</span><strong class="income">{{ \App\Support\MinorMoney::format($metrics['actual']) }}</strong></div>
            <div><span>Abatere</span><strong @class(['income'=>$metrics['difference']>=0,'state-overrun'=>$metrics['difference']<0])>{{ $metrics['difference']>0?'+':'' }}{{ \App\Support\MinorMoney::format($metrics['difference']) }}</strong></div>
        </div>
        <div wire:key="income-chart-{{ hash('sha256',json_encode($chart)) }}">
            <div wire:ignore x-data="budgetExpenseChart(@js($chart), true)" role="img" aria-label="Plan și venituri realizate, lună cu lună"><div x-ref="plot" class="income-chart"></div></div>
        </div>
        <p class="field-help">Graficul anual compară planul și realizatul pentru dimensiunile selectate; căutarea, clientul, tipul documentului și starea filtrează numai registrul.</p>
    </section>
    <section class="card finance-list">
        <div class="section-heading"><div><h2>Documente de venit</h2><p>{{ $records->total() }} documente. @if($recognitionColumn==='received_date') Cele neîncasate apar după data documentului, dar nu intră în realizat. @endif</p></div></div>
        <div class="finance-filters income-filters">
            <label class="search-control"><x-icon name="search"/><input type="search" wire:model.live.debounce.300ms="filters.search" aria-label="Caută venituri" placeholder="Caută venituri" maxlength="100"></label>
            @foreach(['source'=>'Tip','customer'=>'Client','category'=>'Categorie','department'=>'Departament','center'=>'Centru','status'=>'Stare','recurring'=>'Recurență'] as $key=>$label)
                <label><span>{{ $label }}</span><select wire:model.live="filters.{{ $key }}" aria-label="Filtru {{ $label }}" @if($key==='center')wire:key="income-filter-center-{{ $filters['department'] }}"@endif><option value="">Toate</option>
                    @if($key==='source')
                        <option value="manual">Manual</option><option value="invoice">Factură</option>
                    @elseif($key==='status')
                        @foreach($statuses as $v=>$name)<option value="{{ $v }}">{{ $name }}</option>@endforeach
                    @elseif($key==='recurring')
                        <option value="1">Recurente lunar</option>
                    @else
                        @php $options=match($key){'customer'=>$customers,'category'=>$categories,'department'=>$departments,'center'=>$centers->filter(fn($c)=>empty($filters['department'])||(int)$c->department_id===(int)$filters['department'])}; @endphp
                        @foreach($options as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach
                    @endif
                </select></label>
            @endforeach
        </div>
        @if(array_filter($filters))
            <div class="active-filters">
                @foreach(array_filter($filters) as $key=>$value)
                    @php
                        $label=match($key){'search'=>'Căutare','source'=>'Tip','customer'=>'Client','category'=>'Categorie','department'=>'Departament','center'=>'Centru','status'=>'Stare',default=>'Recurență'};
                        $name=match($key){'source'=>$value==='invoice'?'Factură':'Manual','customer'=>$customers->firstWhere('id',(int)$value)?->name,'category'=>$categories->firstWhere('id',(int)$value)?->name,'department'=>$departments->firstWhere('id',(int)$value)?->name,'center'=>$centers->firstWhere('id',(int)$value)?->name,'status'=>$statuses[$value]??null,'recurring'=>'Lunar',default=>$value};
                    @endphp
                    <span class="filter-chip">{{ $label }}: {{ $name??'—' }}</span>
                @endforeach
                <button class="secondary-button" wire:click="clearFilters" type="button">Resetează</button>
            </div>
        @endif
        <div wire:loading.delay wire:target="filters,sortBy,refreshPeriod,nextPage,previousPage" class="list-skeleton" role="status" aria-label="Se încarcă">@foreach(range(1,4) as $i)<span></span>@endforeach</div>
        <div wire:loading.remove wire:target="filters,sortBy,refreshPeriod,nextPage,previousPage">
            @if($records->isEmpty())
                <div class="empty-state"><x-icon name="trending-up"/><h3>Nu există venituri în această selecție.</h3><p>Schimbă filtrele sau înregistrează primul venit.</p><button class="primary-button income-primary" wire:click="newIncome('manual')">Adaugă venit</button></div>
            @else
                <table class="admin-table finance-table income-table">
                    <thead><tr>@foreach(['date'=>'Data','partner'=>'Client','number'=>'Nr. factură','description'=>'Descriere','category'=>'Categorie','amount'=>'Total brut','status'=>'Stare'] as $key=>$label)
                        <th scope="col" aria-sort="{{ $sort===$key?($direction==='asc'?'ascending':'descending'):'none' }}">
                            @if($key==='category'){{ $label }}@else<button type="button" class="finance-sort" wire:click="sortBy('{{ $key }}')">{{ $label }}<x-icon :name="$sort===$key?($direction==='asc'?'arrow-up':'arrow-down'):'arrow-up-down'"/></button>@endif
                        </th>
                    @endforeach</tr></thead>
                    <tbody>@foreach($records as $record)
                        <tr wire:key="income-{{ $record->id }}">
                            <td data-label="Data">{{ $record->date->format('d.m.Y') }}<small>{{ $record->received_date?($record->document_type==='storno'?'Regularizat ':'Încasat ').$record->received_date->format('d.m.Y'):($record->document_type==='storno'?'Neregularizat':'Neîncasat') }}</small></td>
                            <td data-label="Client">{{ $record->partner??'—' }}</td>
                            <td data-label="Nr. factură">{{ $record->invoice_number??'—' }}</td>
                            <td data-label="Descriere"><button type="button" class="finance-detail-link" wire:click="showDetail({{ $record->id }})">{{ $record->description }}<x-icon name="chevron-right"/></button>@if($record->recurring_monthly)<small class="income"><x-icon name="repeat"/> Recurent lunar</small>@elseif($record->recurrence_source_id)<small>Generat din recurență</small>@endif</td>
                            <td data-label="Categorie"><span class="finance-category-text">{{ $categoryNames[$record->income_category_id]??'—' }}</span></td>
                            <td data-label="Total brut" class="money-cell"><strong>{{ $record->document_type==='storno'?'−':'' }}{{ \App\Support\MinorMoney::format($record->amount_minor) }}</strong></td>
                            <td data-label="Stare"><x-income-status :record="$record"/></td>
                        </tr>
                    @endforeach</tbody>
                </table>
                <x-catalog-pagination :paginator="$records"/>
            @endif
        </div>
    </section>
    @if($panel!=='')
        <div class="editor-backdrop" wire:click.self="closePanel">
            <section class="editor-panel finance-panel {{ $panel==='edit'?'finance-panel-wide':'' }}" role="dialog" aria-modal="true" aria-labelledby="income-panel-title" x-data x-trap.inert.noscroll="true" @keydown.escape.window="$wire.closePanel()">
                <header class="editor-heading"><div><h2 id="income-panel-title">{{ $panel==='edit'?($editingId?'Editează venitul':($form['source']==='invoice'?'Factură de vânzare':'Venit manual')):'Detaliu venit' }}</h2><p>{{ $recognitionLabel }} · {{ $basisLabel }}</p></div><button type="button" class="icon-button" wire:click="closePanel" aria-label="Închide"><x-icon name="x"/></button></header>
                @if($errors->any())<div class="budget-error" role="alert"><x-icon name="alert-triangle"/><div>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div></div>@endif
                <x-closed-period-warning :periods="$closedPeriods"/>
                @if($panel==='edit')
                    @include('livewire.pages.partials.income-editor')
                @elseif($detail)
                    @include('livewire.pages.partials.income-detail')
                @endif
            </section>
        </div>
    @endif
</div>
