<div class="admin-page">
    <nav class="catalog-tabs" aria-label="Nomenclatoare">
        @foreach($catalogs as $key=>$entry)
            <button type="button" wire:click="selectCatalog('{{ $key }}')" @class(['catalog-tab','selected'=>$catalog===$key]) aria-pressed="{{ $catalog===$key?'true':'false' }}"><x-icon :name="$entry[2]"/>{{ $entry[1] }}</button>
        @endforeach
    </nav>
    <section class="card catalog-card" aria-labelledby="catalog-title">
        <div class="section-heading">
            <div><h2 id="catalog-title">{{ $catalogs[$catalog][1] }}</h2><p>{{ $rows->total() }} înregistrări · {{ $canManage?'Administrare nomenclator':'Consultare nomenclator' }}</p></div>
            @if($canManage)<button class="primary-button action-button" type="button" wire:click="newRecord"><x-icon name="plus"/>Adaugă</button>@endif
        </div>
        <div class="filter-toolbar">
            <label class="search-control"><x-icon name="search"/><input type="search" wire:model.live.debounce.300ms="search" placeholder="Caută după denumire" aria-label="Caută după denumire" maxlength="100"></label>
            <label class="filter-select"><span>Stare</span><select wire:model.live="status" aria-label="Stare"><option value="all">Toate</option><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
        </div>
        @if($search!=='' || $status!=='all')
            <div class="active-filters">
                @if($search!=='')<span class="filter-chip">Căutare: {{ $search }}</span>@endif
                @if($status!=='all')<span class="filter-chip">{{ $status==='active'?'Active':'Inactive' }}</span>@endif
            </div>
        @endif
        <div wire:loading.delay wire:target="selectCatalog,search,status,nextPage,previousPage" class="list-skeleton" role="status" aria-label="Se încarcă">@foreach(range(1,4) as $i)<span></span>@endforeach</div>
        <div wire:loading.remove wire:target="selectCatalog,search,status,nextPage,previousPage">
            @if($rows->isEmpty())
                <div class="empty-state"><x-icon :name="$catalogs[$catalog][2]"/><h3>{{ $search!==''||$status!=='all'?'Nu există rezultate.':'Nu există înregistrări.' }}</h3><p>{{ $search!==''||$status!=='all'?'Schimbă filtrele pentru a vedea alte rezultate.':'Adaugă prima înregistrare în acest nomenclator.' }}</p>
                    @if($canManage && $search==='' && $status==='all')<button class="primary-button" wire:click="newRecord">Adaugă</button>@endif
                </div>
            @else
                <table class="admin-table"><thead><tr><th scope="col">Denumire</th>@if($categories)<th scope="col">Grup</th>@elseif($catalog==='centers')<th scope="col">Departament</th>@elseif($partners)<th scope="col">CUI / CIF</th>@endif<th scope="col">Stare</th>@if($canManage)<th scope="col" class="table-actions">Acțiuni</th>@endif</tr></thead>
                    <tbody>
                    @foreach($rows as $record)
                        <tr wire:key="catalog-{{ $catalog }}-{{ $record->id }}">
                            <td data-label="Denumire"><div class="name-cell"><span class="record-icon"><x-icon :name="$catalogs[$catalog][2]"/></span><strong>{{ $record->name }}</strong></div></td>
                            @if($categories)<td data-label="Grup">{{ $parents->firstWhere('id',$record->parent_id)?->name ?? 'Categorie principală' }}</td>
                            @elseif($catalog==='centers')<td data-label="Departament">{{ $departments->firstWhere('id',$record->department_id)?->name }}</td>
                            @elseif($partners)<td data-label="CUI / CIF">{{ $record->tax_id ?: '—' }}</td>@endif
                            <td data-label="Stare"><span @class(['status-pill','status-active'=>$record->active,'status-inactive'=>!$record->active])><x-icon :name="$record->active?'check-circle':'minus-circle'"/>{{ $record->active?'Activ':'Inactiv' }}</span></td>
                            @if($canManage)<td data-label="Acțiuni" class="table-actions"><button type="button" class="secondary-button action-button" wire:click="edit({{ $record->id }})" aria-label="Editează {{ $record->name }}"><x-icon name="pencil"/>Editează</button></td>@endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <x-catalog-pagination :paginator="$rows"/>
            @endif
        </div>
    </section>
    @if($editorOpen && $canManage)
        <div class="editor-backdrop" wire:click.self="closeEditor">
            <section class="editor-panel" role="dialog" aria-modal="true" aria-labelledby="catalog-editor-title" x-data x-trap.inert.noscroll="true" x-init="$nextTick(() => $refs.name.focus())" @keydown.escape.window="$wire.closeEditor()">
                <header class="editor-heading"><div><h2 id="catalog-editor-title">{{ $editingId?'Editează înregistrarea':'Adaugă înregistrare' }}</h2><p>{{ $catalogs[$catalog][1] }}</p></div><button type="button" class="icon-button" wire:click="closeEditor" aria-label="Închide"><x-icon name="x"/></button></header>
                <form wire:submit="save" class="admin-form">
                    <label>Denumire<input type="text" x-ref="name" wire:model="form.name" maxlength="255" required>@error('form.name')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
                    @if($categories)<label>Categorie principală<select wire:model="form.parent_id"><option value="">Categorie principală (fără părinte)</option>@foreach($parents as $parent)@if($parent->id!==$editingId)<option value="{{ $parent->id }}">{{ $parent->name }}{{ !$parent->active?' (inactivă)':'' }}</option>@endif @endforeach</select>@error('form.parent_id')<span class="error" role="alert">{{ $message }}</span>@enderror</label>@endif
                    @if($catalog==='centers')<label>Departament<select wire:model="form.department_id" required><option value="">Selectează departamentul</option>@foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}{{ !$department->active?' (inactiv)':'' }}</option>@endforeach</select>@error('form.department_id')<span class="error" role="alert">{{ $message }}</span>@enderror</label>@endif
                    @if($partners)<label>CUI / CIF (opțional)<input type="text" wire:model="form.tax_id" maxlength="30">@error('form.tax_id')<span class="error" role="alert">{{ $message }}</span>@enderror</label>@endif
                    <label class="toggle-label"><input type="checkbox" wire:model="form.active"><span>Înregistrare activă<small>Înregistrările inactive păstrează istoricul financiar.</small></span></label>
                    @error('form.active')<span class="error" role="alert">{{ $message }}</span>@enderror
                    <footer class="editor-actions"><button class="secondary-button" type="button" wire:click="closeEditor">Renunță</button><button type="submit" class="primary-button" wire:loading.attr="disabled" wire:target="save">Salvează</button></footer>
                </form>
            </section>
        </div>
    @endif
</div>
