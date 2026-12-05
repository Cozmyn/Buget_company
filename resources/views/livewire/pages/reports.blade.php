<div class="reports-page">
    @if($report==='')
        <div class="budget-heading"><div><h2>Rapoarte financiare</h2><p>Analizează bugetul și realizatul companiei pentru perioada globală selectată.</p></div></div>
        <div class="report-card-grid">
            @foreach($cards as $key=>$card)
                <button class="card report-card" type="button" wire:click="openReport('{{ $key }}')" wire:loading.attr="disabled" wire:target="openReport">
                    <span class="report-card-icon"><x-icon :name="$card[1]"/></span>
                    <div><h3>{{ $card[0] }}</h3><p>{{ $card[2] }}</p></div>
                    <span class="report-card-link">Deschide raportul <x-icon name="arrow-right"/></span>
                </button>
            @endforeach
        </div>
    @else
        <button type="button" class="secondary-button report-back action-button" wire:click="closeReport"><x-icon name="arrow-left"/>Toate rapoartele</button>
        <div class="budget-heading">
            <div><h2>{{ $cards[$report][0] }}</h2><p>{{ $result['context']??'Selectează filtrele raportului.' }}</p></div>
            @if($result)<div class="finance-buttons">
                <a class="secondary-button action-button" href="{{ route('reports.export',['format'=>'xlsx',...$exportQuery]) }}"><x-icon name="file-spreadsheet"/>Export Excel</a>
            <a class="secondary-button action-button" href="{{ route('reports.export',['format'=>'csv',...$exportQuery]) }}"><x-icon name="file-down"/>Export CSV</a>
                <a class="primary-button action-button" href="{{ route('reports.export',['format'=>'pdf',...$exportQuery]) }}"><x-icon name="file-down"/>Export PDF</a>
            </div>@endif
        </div>
        <section class="card report-filters-card" aria-label="Filtre raport">
            <div class="report-filter-heading"><div><h3>Filtre</h3><p>Perioada este preluată din selectorul An / Lună din bara superioară. Pentru selecții mari folosește CSV sau filtre mai restrânse.</p></div><button type="button" class="secondary-button" wire:click="clearFilters">Resetează</button></div>
            <div class="report-filters">
                @if(in_array($report,['monthly','departments','variance']))
                    <label>Tip buget<select wire:model.live="filters.kind" aria-label="Tip buget"><option value="expense">Cheltuieli</option><option value="income">Venituri</option></select></label>
                @endif
                <label>Departament<select wire:model.live="filters.department" aria-label="Departament raport"><option value="">Toate</option>@foreach($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></label>
                <label>Centru de cost<select wire:key="report-center-{{ $filters['department'] }}" wire:model.live="filters.center" aria-label="Centru de cost raport"><option value="">Toate</option>@foreach($centers->filter(fn($c)=>!$filters['department']||(int)$c->department_id===(int)$filters['department']) as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
                @if($report!=='profit')
                    <label>Categorie<select wire:key="report-category-{{ $filters['kind'] }}" wire:model.live="filters.category" aria-label="Categorie raport"><option value="">Toate</option>@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}{{ $categories->contains(fn($item)=>$item->parent_id===$c->id)?' (doar direct)':'' }}</option>@endforeach</select><small class="field-help">Categoria aleasă include doar înregistrările directe, nu și subcategoriile. Selectează o subcategorie sau Toate pentru analiza completă.</small></label>
                @endif
                @if(in_array($report,['categories','suppliers']))
                    <label>Furnizor<select wire:model.live="filters.supplier" aria-label="Furnizor raport"><option value="">Toți</option>@foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
                    <label>Stare document<select wire:model.live="filters.status" aria-label="Stare raport"><option value="">Toate realizate</option>@foreach($statuses as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select></label>
                @endif
                @if($report==='departments')
                    <label>Grupare<select wire:model.live="filters.dimension" aria-label="Grupare raport"><option value="department">Departamente</option><option value="center">Centre de cost</option></select></label>
                @endif
            </div>
            @if($filterError)<p class="error" role="alert">{{ $filterError }}</p>@endif
        </section>
        <div wire:loading.delay class="loading-line" role="status" aria-label="Se încarcă raportul"></div>
        @if($result)
            <section class="card report-chart-card" wire:loading.class="is-loading">
                <div class="chart-heading"><div><h2>{{ $result['title'] }}</h2><p>{{ $result['context'] }}</p></div>
                    @if($result['chart']['type']!=='waterfall')<div class="chart-legend">@foreach($result['chart']['series'] as $index=>$series)<span><i style="background:{{ $result['chart']['colors'][$index] }}"></i>{{ $series['name'] }}</span>@endforeach</div>@else<div class="chart-legend"><span><i style="background:#16A34A"></i>Favorabil</span><span><i style="background:#DC2626"></i>Nefavorabil</span></div>@endif
                </div>
                @if(count($result['rows']))<x-report-chart :chart="$result['chart']" :label="$result['title']" :height="($result['chart']['horizontal']??false)?350:365"/>@else
                    <div class="empty-state"><x-icon name="chart-no-axes-combined"/><h3>Nu există date pentru această selecție.</h3><p>Ajustează perioada sau filtrele.</p><button class="secondary-button" wire:click="clearFilters">Resetează filtrele</button></div>
                @endif
                <p class="field-help">{{ $result['note'] }}</p>
            </section>
            <section class="card report-table-card">
                <div class="section-heading"><div><h2>Detaliu raport</h2><p>{{ count($result['rows']) }} poziții · toate valorile, inclusiv cele din Altele.</p></div></div>
                <x-report-table :columns="$result['columns']" :rows="$result['rows']" :total="$result['total']" :caption="$result['title']"/>
            </section>
            @if($documents!==null)
                <section class="card report-table-card">
                    <div class="section-heading"><div><h2>Documente și alocări</h2><p>{{ $documents->total() }} poziții · suma atribuită perioadei și dimensiunilor, nu totalul repetat al facturii.</p></div></div>
                    <x-report-table :columns="$result['documentTable']['columns']" :rows="$documentRows" caption="Detaliu documente"/>
                    <x-catalog-pagination :paginator="$documents"/>
                </section>
            @endif
        @endif
    @endif
</div>
