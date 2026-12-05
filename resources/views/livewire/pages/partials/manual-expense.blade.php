<x-closed-period-warning :periods="$closedPeriods"/>
<div class="finance-wizard-layout">
    <form class="admin-form" wire:submit="saveExpense">
        <div class="form-grid">
            <label>Data documentului<input type="date" wire:model="manual.date" required></label>
            <label>Lună bugetară<input type="month" wire:model.live="manual.period" required></label>
            <label class="full-field">Descriere<input wire:model="manual.description" maxlength="255" required></label>
            <label class="full-field">Furnizor (opțional)<select wire:model="manual.supplier_id" aria-label="Furnizor manual"><option value="">Fără furnizor</option>
                @foreach($suppliers->where('active',true) as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
            </select></label>
            <x-finance-dimensions prefix="manual" :department-id="$manual['department_id']" :departments="$departments" :centers="$centers" :categories="$leafCategories"/>
            <label>Total brut RON<input inputmode="decimal" wire:model.live.debounce.400ms="manual.amount" required></label>
            <label>TVA inclus RON<input inputmode="decimal" wire:model.live.debounce.400ms="manual.tax"></label>
            <label>Stare<select wire:model.live="manual.status" aria-label="Stare cheltuială"><option value="finalized">Finalizată</option><option value="draft">Draft</option></select></label>
            <label>Tip document<select wire:model.live="manual.document_type" aria-label="Tip cheltuială"><option value="normal">Normal</option><option value="storno">Storno</option></select></label>
            @if($manual['document_type']==='storno')
                <label class="full-field">Cheltuiala originală<select wire:model="manual.original_expense_id" required><option value="">Selectează documentul</option>
                    @foreach($originalExpenses as $original)<option value="{{ $original->id }}">{{ $original->description }} · {{ $original->date->format('d.m.Y') }}</option>@endforeach
                </select></label>
            @endif
            @if($draftManualAttachment)
                <div class="full-field finance-summary"><a href="{{ route('documents.download',['cheltuiala',$editingId]) }}">Document existent</a><label><input type="checkbox" wire:model="removeManualAttachment"> Elimină documentul la salvare</label><small class="field-help">Un fișier nou înlocuiește documentul existent; nu selecta simultan eliminarea.</small></div>
            @endif
            <label class="full-field finance-upload">Atașament opțional<input type="file" wire:model="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp"><small class="field-help">PDF sau imagine, maximum 10 MB.</small></label>
        </div>
        <p wire:loading wire:target="attachment">Se încarcă documentul…</p>
        <footer class="editor-actions"><button type="button" class="secondary-button" wire:click="closePanel">Renunță</button><button type="submit" class="primary-button" wire:loading.attr="disabled" wire:target="attachment,saveExpense">Salvează cheltuiala</button></footer>
    </form>
    <x-finance-impact :impact="$impact" :categories="$categories" :departments="$departments" :centers="$centers" :draft="$manual['status']==='draft'"/>
</div>
