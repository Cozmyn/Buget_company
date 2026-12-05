<div class="budget-page" x-data="budgetGrid()" @input="changed($event)" @budget-grid-refresh.window="$nextTick(()=>refresh())" data-server-dirty="{{ $isDirty?'1':'0' }}">
    <div class="budget-heading">
        <div><h2>Planificare bugetară</h2><p>{{ $mode==='edit'?'Plan anual pe 12 luni':'Execuție bugetară pentru perioada selectată' }} · {{ $mode==='edit'?$loadedYear:$period->year }}</p></div>
        <div class="finance-buttons">
            @if($admin&&$mode==='edit')<button class="secondary-button action-button" type="button" wire:click="openTransfer"><x-icon name="layers"/>Operațiuni companie</button>@endif
            <a class="secondary-button action-button" href="{{ route('reports.export',['format'=>'xlsx','report'=>'budget','year'=>$mode==='edit'?$loadedYear:$period->year,'month'=>$mode==='edit'?'all':($period->month??'all'),'filters'=>array_filter(['kind'=>$kind,'department'=>$departmentId,'center'=>$centerId])]) }}"><x-icon name="file-spreadsheet"/>Export Excel</a>
            <a class="secondary-button action-button" href="{{ route('reports.export',['format'=>'csv','report'=>'budget','year'=>$mode==='edit'?$loadedYear:$period->year,'month'=>$mode==='edit'?'all':($period->month??'all'),'filters'=>array_filter(['kind'=>$kind,'department'=>$departmentId,'center'=>$centerId])]) }}"><x-icon name="file-down"/>Export CSV</a>
        <div class="budget-switch" role="group" aria-label="Mod buget">
            @if($admin)<button type="button" wire:click="setMode('edit')" @class(['selected'=>$mode==='edit']) aria-pressed="{{ $mode==='edit'?'true':'false' }}">Editare plan</button>@endif
            <button type="button" wire:click="setMode('compare')" @class(['selected'=>$mode==='compare']) aria-pressed="{{ $mode==='compare'?'true':'false' }}">Plan vs Realizat</button>
        </div>
        </div>
    </div>

    <section class="card budget-filter-card" aria-label="Context buget">
        <div class="budget-filter-row">
            <div class="budget-switch type-switch" role="group" aria-label="Tip buget">
                <button type="button" wire:click="setKind('expense')" @class(['selected'=>$kind==='expense','expense-tab'=>true]) aria-pressed="{{ $kind==='expense'?'true':'false' }}"><x-icon name="trending-down"/>Cheltuieli</button>
                <button type="button" wire:click="setKind('income')" @class(['selected'=>$kind==='income','income-tab'=>true]) aria-pressed="{{ $kind==='income'?'true':'false' }}"><x-icon name="trending-up"/>Venituri</button>
            </div>
            <form class="budget-dimensions" wire:submit="applyFilters">
                <label>Departament<select wire:model.live="filterDepartment" aria-label="Departament">
                    <option value="0">{{ $mode==='edit'?'Selectează':'Toate departamentele' }}</option>
                    @foreach($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}{{ !$d->active?' (inactiv)':'' }}</option>@endforeach
                </select></label>
                <label>Centru de cost<select wire:model="filterCenter" aria-label="Centru de cost">
                    <option value="0">{{ $mode==='edit'?'Selectează':'Toate centrele' }}</option>
                    @foreach($centers as $c)<option value="{{ $c->id }}">{{ $c->name }}{{ !$c->active?' (inactiv)':'' }}</option>@endforeach
                </select></label>
                <button type="submit" class="secondary-button action-button"><x-icon name="filter"/>Aplică</button>
            </form>
        </div>
        <div class="budget-context-line">
            <span class="filter-chip"><x-icon name="building-2"/> {{ $departmentName??'Toate departamentele' }}</span>
            <span class="filter-chip"><x-icon name="layers"/> {{ $centerName??'Toate centrele' }}</span>
            <span class="budget-context-note">{{ $mode==='edit'?'Toate cele 12 luni sunt editabile în plan; luna globală evidențiază coloana.':($period->month?$months[$period->month-1].' '.$period->year:'Tot anul '.$period->year) }}</span>
        </div>
        @error('filterDepartment')<p role="alert" class="error">{{ $message }}</p>@enderror
        @error('filterCenter')<p role="alert" class="error">{{ $message }}</p>@enderror
    </section>
    @error('budget')<div role="alert" class="budget-error"><x-icon name="alert-triangle"/><span>{{ $message }}</span></div>@enderror

    @if($mode==='edit')
        @if($revision==='')
            <section class="card empty-state"><x-icon name="calendar-range"/><h3>Configurează contextul bugetar</h3><p>Adaugă un departament și un centru de cost activ în Nomenclatoare, apoi selectează-le pentru a crea bugetul anual.</p><a class="primary-button" href="{{ route('workspace.nomenclatoare') }}" wire:navigate>Deschide nomenclatoarele</a></section>
        @else
            <section class="card budget-editor-card">
                <div class="budget-editor-heading">
                    <div><h2>Buget {{ $loadedYear }}</h2><p>{{ $kind==='expense'?'Cheltuieli planificate':'Venituri planificate' }} · RON</p></div>
                    <div class="budget-draft-state" aria-live="polite">
                        <span class="budget-draft-indicator" x-show="!dirty"><x-icon name="check-circle"/> Salvat / fără modificări</span>
                        <span class="budget-draft-indicator draft-pending" x-cloak x-show="dirty"><x-icon name="circle-alert"/> Modificări nesalvate</span>
                    </div>
                </div>
                @if($archived)<p class="budget-error">Anul este arhivat. Planul nu poate fi modificat.</p>@endif
                @if($loadedYear!==$period->year)<p class="budget-error">Grila este pentru {{ $loadedYear }}. Anul global este {{ $period->year }}. Revino la anul grilei pentru salvare sau renunță la modificări.</p>@endif
                <div class="budget-actions" wire:loading.class="is-loading" wire:target="save,copyPrevious,applyFilters,discard,changeMonthLock">
                    <button class="secondary-button action-button" type="button" wire:click="copyPrevious" wire:confirm="Copiază valorile anului precedent în grila curentă? Sumele din lunile deschise ale categoriilor copiate vor fi înlocuite înainte de salvare." @disabled(!$editable)><x-icon name="copy"/>Copiază din anul trecut</button>
                    <button class="secondary-button action-button" type="button" wire:click="openImport" @disabled(!$editable)><x-icon name="file-up"/>Import CSV</button>
                    <button class="secondary-button action-button" type="button" wire:click="openDistribution" @disabled(!$editable)><x-icon name="split"/>Distribuie uniform</button>
                    @if($period->month && $loadedYear===$period->year && $editable)
                        @php $monthClosed=in_array($period->month,$closed,true); @endphp
                        <button class="secondary-button action-button" type="button" wire:click="changeMonthLock({{ $monthClosed?'false':'true' }})" wire:confirm="{{ $monthClosed?'Redeschizi luna pentru întreaga companie?':'Închizi luna pentru întreaga companie, inclusiv toate departamentele și centrele de cost?' }}"><x-icon :name="$monthClosed?'lock-open':'lock'"/>{{ $monthClosed?'Redeschide':'Închide' }} {{ $months[$period->month-1] }}</button>
                    @endif
                    <div class="budget-save-actions">
                        <button class="secondary-button" type="button" wire:click="discard" wire:confirm="Renunți la modificările nesalvate și reîncarci planul?">Reîncarcă</button>
                        <button class="primary-button action-button" type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" @disabled(!$editable)><x-icon name="save"/>Salvează</button>
                    </div>
                </div>
                <div class="budget-grid-note"><x-icon name="info"/> Bază statistică: {{ app(\App\Domain\Finance\StatisticalBasis::class)->label() }}. Introdu sumele în lei, de exemplu 1250,50. Tab trece la celula următoare; valorile goale reprezintă zero. Totalurile se actualizează imediat.</div>
                @if(!$groups)
                    <div class="empty-state"><x-icon name="tags"/><h3>Nu există categorii disponibile.</h3><p>Configurează categoriile active în nomenclatoare.</p><a class="primary-button" href="{{ route('workspace.nomenclatoare') }}" wire:navigate>Deschide nomenclatoarele</a></div>
                @else
                <div class="budget-grid-scroll" tabindex="0" role="region" aria-label="Grila bugetară cu 12 luni">
                    <table class="budget-edit-table">
                        <thead><tr><th scope="col" class="budget-sticky">Categorie</th>@foreach($months as $i=>$month)<th scope="col" @class(['month-selected'=>$period->month===$i+1,'month-closed'=>in_array($i+1,$closed,true)])>{{ $month }}@if(in_array($i+1,$closed,true))<x-icon name="lock" title="Lună închisă"/>@endif</th>@endforeach<th scope="col" class="budget-total-column">Total anual</th></tr></thead>
                        @php $anyPlan=collect($cells)->contains(fn($row)=>count(array_filter($row))>0); @endphp
                        @foreach($groups as $g)
                            @php
                                $expanded=collect($g['rows'])->contains(fn($row)=>count(array_filter($cells[$row['key']]??[]))>0);
                            @endphp
                            <tbody wire:key="grid-{{ $loadedYear }}-{{ $kind }}-{{ $departmentId }}-{{ $centerId }}-{{ $g['id'] }}" x-data="{open:{{ $expanded||(!$anyPlan&&$loop->first)?'true':'false' }}}">
                                <tr class="budget-group-row"><th scope="row" class="budget-sticky"><button type="button" class="budget-group-button" @click="open=!open" :aria-expanded="open.toString()"><span x-show="open"><x-icon name="chevron-down"/></span><span x-cloak x-show="!open"><x-icon name="chevron-right"/></span><span>{{ $g['name'] }}</span></button></th>
                                @foreach(range(1,12) as $month)<td data-month="{{ $months[$month-1] }}" wire:ignore data-group-total="{{ $g['id'] }}:{{ $month }}">—</td>@endforeach
                                <td class="budget-total-column" wire:ignore data-group-total="{{ $g['id'] }}:annual">—</td></tr>
                                @foreach($g['rows'] as $row)
                                    <tr x-show="open" class="budget-data-row" wire:key="grid-row-{{ $loadedYear }}-{{ $kind }}-{{ $departmentId }}-{{ $centerId }}-{{ $row['key'] }}">
                                        <th scope="row" class="budget-sticky"><span>{{ $row['name'] }}</span>@if(!$row['active'])<small>Inactivă</small>@endif</th>
                                        @foreach(range(1,12) as $month)
                                            @php $locked=!$editable||!$row['active']||in_array($month,$closed,true); @endphp
                                            <td data-month="{{ $months[$month-1] }}" @class(['month-selected'=>$period->month===$month,'month-closed'=>in_array($month,$closed,true)])>
                                                <input type="text" inputmode="decimal" maxlength="24" autocomplete="off" placeholder="0,00" wire:model="cells.{{ $row['key'] }}.{{ $month }}" data-budget-cell data-group="{{ $g['id'] }}" data-row="{{ $row['key'] }}" data-month-index="{{ $month }}" aria-label="{{ $row['name'] }} {{ $months[$month-1] }}" @disabled($locked)>
                                            </td>
                                        @endforeach
                                        <td class="budget-total-column" wire:ignore data-row-total="{{ $row['key'] }}" data-month="Total anual">—</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @endforeach
                        <tfoot><tr class="budget-grand-row"><th scope="row" class="budget-sticky">TOTAL {{ $kind==='expense'?'CHELTUIELI':'VENITURI' }}</th>@foreach(range(1,12) as $month)<td data-month="{{ $months[$month-1] }}" wire:ignore data-grand-total="{{ $month }}">—</td>@endforeach<td class="budget-total-column" wire:ignore data-grand-total="annual" data-month="Total anual">—</td></tr></tfoot>
                    </table>
                </div>
                @endif
            </section>
        @endif
    @else
        <section class="card budget-compare-card">
            <div class="budget-editor-heading"><div><h2>Plan vs Realizat</h2><p>{{ $kind==='expense'?'Cheltuieli':'Venituri' }} · {{ $period->month?$months[$period->month-1].' '.$period->year:'Tot anul '.$period->year }} · RON</p></div><span class="filter-chip">{{ $kind==='expense'?'Facturi și cheltuieli finalizate':'Venituri recunoscute' }}</span></div>
            <div class="budget-grid-note"><x-icon name="info"/> Bază statistică: {{ app(\App\Domain\Finance\StatisticalBasis::class)->label() }}. Diferența = realizat minus buget. Selectează o categorie pentru documentele care compun realizatul.</div>
            @if(!$comparison['groups'])
                <div class="empty-state"><x-icon name="chart-no-axes-combined"/><h3>Nu există date pentru perioada selectată.</h3><p>Schimbă filtrele sau adaugă valori în planul bugetar.</p>@if($admin)<button type="button" class="primary-button" wire:click="setMode('edit')">Editează planul</button>@endif</div>
            @else
                <div class="budget-compare-scroll">
                    <table class="budget-compare-table">
                        <thead><tr><th scope="col">Categorie</th><th scope="col">Buget</th><th scope="col">Realizat</th><th scope="col">Diferență lei</th><th scope="col">Diferență %</th><th scope="col">Stare</th></tr></thead>
                        @foreach($comparison['groups'] as $group)
                            <tbody x-data="{open:true}" wire:key="compare-{{ $kind }}-{{ $group['id'] }}">
                                <tr class="compare-group"><th scope="row"><button class="budget-group-button" type="button" @click="open=!open" :aria-expanded="open.toString()"><span x-show="open"><x-icon name="chevron-down"/></span><span x-cloak x-show="!open"><x-icon name="chevron-right"/></span>{{ $group['name'] }}</button></th><x-budget-metrics :metrics="$group"/></tr>
                                @foreach($group['rows'] as $row)
                                    <tr x-show="open" class="compare-detail-row" wire:key="compare-row-{{ $kind }}-{{ $row['id'] }}"><th scope="row"><button type="button" class="budget-detail-link" wire:click="showDetails({{ $row['id'] }})">{{ $row['name'] }}<x-icon name="chevron-right"/></button>@if(!$row['active'])<small>Inactivă</small>@endif</th><x-budget-metrics :metrics="$row"/></tr>
                                @endforeach
                            </tbody>
                        @endforeach
                        <tfoot><tr><th scope="row">TOTAL</th><x-budget-metrics :metrics="$comparison['total']"/></tr></tfoot>
                    </table>
                </div>
            @endif
        </section>
    @endif

    @if($importOpen)
        <div class="editor-backdrop" wire:click.self="closeImport"><section class="editor-panel" role="dialog" aria-modal="true" aria-labelledby="csv-title" x-data x-trap.inert.noscroll="true" @keydown.escape.window="$wire.closeImport()">
            <header class="editor-heading"><div><h2 id="csv-title">Import CSV</h2><p>{{ $loadedYear }} · {{ $centerName }} · {{ $kind==='expense'?'Cheltuieli':'Venituri' }}</p></div><button type="button" class="icon-button" wire:click="closeImport" aria-label="Închide"><x-icon name="x"/></button></header>
            <p class="field-help">Descarcă modelul cu ID-urile categoriilor companiei și valorile grilei curente. Păstrează antetul, separatorul ; și codarea UTF-8. Importul actualizează doar rândurile din fișier și nu salvează automat.</p>
            <button class="secondary-button action-button" type="button" wire:click="csvTemplate"><x-icon name="download"/>Descarcă model CSV</button>
            <form class="admin-form" wire:submit="importCsv"><label>Fișier CSV<input type="file" wire:model="csvFile" accept=".csv,text/csv,text/plain" required>@error('csvFile')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
                @error('budget')<p role="alert" class="error">{{ $message }}</p>@enderror
                <p wire:loading wire:target="csvFile" role="status">Se încarcă fișierul…</p>
                <footer class="editor-actions"><button type="button" class="secondary-button" wire:click="closeImport">Renunță</button><button type="submit" class="primary-button" wire:loading.attr="disabled" wire:target="csvFile,importCsv">Importă</button></footer>
            </form>
        </section></div>
    @endif
    @if($transferOpen)
        <div class="editor-backdrop" wire:click.self="closeTransfer"><section class="editor-panel" role="dialog" aria-modal="true" aria-labelledby="transfer-title" x-data x-trap.inert.noscroll="true" @keydown.escape.window="$wire.closeTransfer()">
            <header class="editor-heading"><div><h2 id="transfer-title">Operațiuni buget companie</h2><p>{{ $transferYear }} · toate departamentele, centrele și ambele tipuri</p></div><button type="button" class="icon-button" wire:click="closeTransfer" aria-label="Închide"><x-icon name="x"/></button></header>
            <form class="admin-form" wire:submit="previewTransfer">
                <label>Operațiune<select wire:model.live="transferOperation" aria-label="Operațiune consolidată"><option value="copy">Copiază bugetul integral din anul precedent</option><option value="import">Import CSV consolidat</option></select></label>
                @if($transferOperation==='copy')
                    <p class="field-help">Copiază ambele tipuri și toate dimensiunile active din {{ $transferYear-1 }}. Lunile închise și dimensiunile inactive rămân intacte. Rândurile care există numai în anul destinație sunt păstrate.</p>
                @else
                    <button class="secondary-button action-button" type="button" wire:click="companyCsvTemplate"><x-icon name="download"/>Descarcă model companie</button>
                    <label>CSV consolidat<input type="file" wire:model="companyCsv" accept=".csv,text/csv,text/plain" required>@error('companyCsv')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
                    <p class="field-help">UTF-8, separator ;, maximum 1 MB. Păstrează ID-urile și baza TVA. Celulă goală = păstrează; 0 = setează zero. O modificare într-o lună închisă respinge tot fișierul.</p>
                @endif
                @error('budget')<p class="error" role="alert">{{ $message }}</p>@enderror
                @error('transferOperation')<p class="error" role="alert">{{ $message }}</p>@enderror
                <button class="secondary-button" type="submit" wire:loading.attr="disabled" wire:target="companyCsv,previewTransfer">Previzualizează</button>
            </form>
            @if($transferPreview)
                <section class="finance-summary" aria-live="polite">
                    <h3>Previzualizare, fără salvare</h3>
                    <dl><div><dt>Celule de modificat</dt><dd>{{ $transferPreview['cells'] }}</dd></div><div><dt>Grile afectate</dt><dd>{{ $transferPreview['scopes'] }}</dd></div><div><dt>Celule închise păstrate</dt><dd>{{ $transferPreview['skippedClosed'] }}</dd></div><div><dt>Rânduri inactive omise</dt><dd>{{ $transferPreview['skippedInactive'] }}</dd></div><div><dt>Modificare total venituri</dt><dd>{{ \App\Support\MinorMoney::format($transferPreview['delta']['income']) }}</dd></div><div><dt>Modificare total cheltuieli</dt><dd>{{ \App\Support\MinorMoney::format($transferPreview['delta']['expense']) }}</dd></div></dl>
                </section>
                <footer class="editor-actions"><button type="button" class="secondary-button" wire:click="closeTransfer">Renunță</button><button type="button" class="primary-button" wire:click="applyTransfer" wire:confirm="Confirmi salvarea atomică a celulelor previzualizate pentru întreaga companie?" wire:loading.attr="disabled" @disabled(!$transferPreview['cells'])>Confirmă și salvează</button></footer>
            @endif
        </section></div>
    @endif
    @if($distributionOpen)
        <div class="editor-backdrop" wire:click.self="closeDistribution"><section class="editor-panel" role="dialog" aria-modal="true" aria-labelledby="distribution-title" x-data x-trap.inert.noscroll="true" @keydown.escape.window="$wire.closeDistribution()">
            <header class="editor-heading"><div><h2 id="distribution-title">Distribuie uniform</h2><p>Repartizare exactă pe lunile deschise.</p></div><button type="button" class="icon-button" wire:click="closeDistribution" aria-label="Închide"><x-icon name="x"/></button></header>
            <form class="admin-form" wire:submit="distribute">
                <label>Categorie<select wire:model="distributionCategory" aria-label="Categorie" required>
                    <option value="">Alege categoria</option>
                    @foreach($groups as $group)
                        <optgroup label="{{ $group['name'] }}">
                            @foreach($group['rows'] as $row)
                                @if($row['active'])
                                    <option value="{{ $row['key'] }}">{{ $row['name'] }}</option>
                                @endif
                            @endforeach
                        </optgroup>
                    @endforeach
                </select></label>
                <label>Total anual (lei)<input type="text" inputmode="decimal" maxlength="24" wire:model="annualAmount" required placeholder="12000,00"></label>
                <p class="field-help">Lunile închise își păstrează valorile. Restul totalului anual este împărțit în bani întregi, cu diferențele de un ban distribuite primelor luni deschise.</p>
                @error('budget')<p role="alert" class="error">{{ $message }}</p>@enderror
                <footer class="editor-actions"><button type="button" class="secondary-button" wire:click="closeDistribution">Renunță</button><button type="submit" class="primary-button">Distribuie</button></footer>
            </form>
        </section></div>
    @endif
    @if($details)
        <div class="editor-backdrop" wire:click.self="closeDetails"><section class="editor-panel budget-detail-panel" role="dialog" aria-modal="true" aria-labelledby="budget-detail-title" x-data x-trap.inert.noscroll="true" @keydown.escape.window="$wire.closeDetails()">
            <header class="editor-heading"><div><h2 id="budget-detail-title">{{ $details['category']->name }}</h2><p>{{ $kind==='expense'?'Facturi și cheltuieli incluse în realizat':'Documente de venit' }} · {{ $period->month?$months[$period->month-1].' '.$period->year:$period->year }}</p></div><button class="icon-button" type="button" wire:click="closeDetails" aria-label="Închide"><x-icon name="x"/></button></header>
            <p class="field-help">Sumele reprezintă numai partea atribuită categoriei și perioadei selectate, inclusiv stornările.</p>
            @forelse($details['items'] as $item)
                <article class="budget-document" wire:key="budget-doc-{{ $kind }}-{{ $item->source??'income' }}-{{ $item->id }}">
                    <div class="budget-document-top"><strong>{{ $item->number ?: ($item->description??'Înregistrare manuală') }}</strong><strong class="actual">{{ \App\Support\MinorMoney::format(\App\Support\MinorMoney::signedTotal($item->amount)) }}</strong></div>
                    <p>{{ $item->partner??'Fără partener' }} · {{ \Illuminate\Support\Carbon::parse($item->date)->format('d.m.Y') }}</p>
                    <span class="status-pill status-inactive"><x-icon :name="$item->document_type==='storno'?'undo-2':'receipt-text'"/>{{ $item->document_type==='storno'?'Storno · ':'' }}{{ ['finalized'=>'Finalizată','partially_paid'=>'Plătită parțial','paid'=>'Plătită integral','fully_credited'=>'Stornată integral','received'=>'Încasată'][$item->status]??$item->status }}</span>
                </article>
            @empty
                <div class="empty-state"><x-icon name="receipt-text"/><h3>Nu există documente.</h3><p>Nu sunt înregistrări realizate pentru această selecție.</p></div>
            @endforelse
            @if($details['items']->total()>0)<nav class="list-pagination" aria-label="Paginare documente"><span>{{ $details['items']->firstItem() }}–{{ $details['items']->lastItem() }} din {{ $details['items']->total() }}</span><div class="pagination-actions"><button class="secondary-button" wire:click="pageDetails({{ max(1,$drawerPage-1) }})" @disabled($details['items']->onFirstPage()) aria-label="Pagina anterioară"><x-icon name="chevron-left"/></button><button class="secondary-button" wire:click="pageDetails({{ $drawerPage+1 }})" @disabled(!$details['items']->hasMorePages()) aria-label="Pagina următoare"><x-icon name="chevron-right"/></button></div></nav>@endif
        </section></div>
    @endif
    <div wire:loading.delay wire:target="setMode,setKind,applyFilters,refreshPeriod" class="loading-line" role="status" aria-label="Se încarcă"></div>
</div>
