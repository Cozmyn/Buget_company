<div class="finance-wizard-layout">
    <form class="admin-form" wire:submit="save">
        <div class="form-grid">
            <p class="full-field field-help">Veniturile se înregistrează exclusiv în RON (lei). Nu se aplică un curs valutar automat.</p>
            <label>Tip venit<select wire:model.live="form.source" aria-label="Tip venit"><option value="manual">Manual</option><option value="invoice">Factură de vânzare</option></select></label>
            <label>Tip document<select wire:model.live="form.document_type"><option value="normal">Normal</option><option value="storno">Storno</option></select></label>
            @if($form['source']==='invoice')<label class="full-field">Număr factură<input wire:model="form.invoice_number" aria-label="Număr factură" maxlength="100"><small class="field-help">Obligatoriu la finalizare.</small></label>@endif
            @if($form['document_type']==='storno')
                <label class="full-field">Venitul original<select wire:model="form.original_income_id" required><option value="">Alege documentul</option>@foreach($originals as $o)<option value="{{ $o->id }}">{{ $o->invoice_number??$o->description }} · {{ $o->date->format('d.m.Y') }} · {{ \App\Support\MinorMoney::format($o->amount_minor) }}</option>@endforeach</select></label>
            @endif
            <label>Data documentului<input type="date" wire:model.live="form.date" aria-label="Data documentului" required></label>
            <label>{{ $form['document_type']==='storno'?'Data regularizării (opțional)':'Data încasării (opțional)' }}<input type="date" wire:model.live="form.received_date" aria-label="{{ $form['document_type']==='storno'?'Data regularizării (opțional)':'Data încasării (opțional)' }}" min="{{ $form['date'] }}" max="{{ now()->toDateString() }}"><small class="field-help">Între data documentului și azi.</small></label>
            <label class="full-field">Client (opțional)<select wire:model="form.customer_id" aria-label="Client (opțional)"><option value="">Fără client</option>@foreach($customers->where('active',true) as $customer)<option value="{{ $customer->id }}">{{ $customer->name }}</option>@endforeach</select></label>
            <label class="full-field">Descriere<input wire:model="form.description" aria-label="Descriere" maxlength="255" required></label>
            <x-finance-dimensions prefix="form" category-field="income_category_id" :department-id="$form['department_id']" :departments="$departments" :centers="$centers" :categories="$leafCategories"/>
            <label>Total brut RON<input inputmode="decimal" wire:model.live.debounce.400ms="form.amount" aria-label="Total brut RON" required></label>
            <label>TVA inclus RON<input inputmode="decimal" wire:model.live.debounce.400ms="form.tax" aria-label="TVA inclus RON"></label>
            <label>Stare la salvare<select wire:model.live="form.status" aria-label="Stare la salvare"><option value="finalized">Finalizat</option><option value="draft">Draft</option><option value="received">{{ $form['document_type']==='storno'?'Regularizat':'Încasat' }}</option></select></label>
            @if($form['document_type']==='normal')
                <label class="full-field income-recurrence-check"><input type="checkbox" wire:model="form.recurring_monthly"> Recurent lunar<small class="field-help">Generează ulterior un draft pentru luna curentă sau următoarele două luni, fără a înregistra automat o încasare.</small></label>
            @endif
            @if($draftAttachment)
                <div class="full-field finance-summary"><a href="{{ route('documents.download',['venit',$editingId]) }}">Document existent</a><label><input type="checkbox" wire:model="removeAttachment"> Elimină documentul la salvare</label><small class="field-help">Un fișier nou înlocuiește documentul existent.</small></div>
            @endif
            <label class="full-field finance-upload">Document atașat (opțional)<input type="file" wire:model="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp"><small class="field-help">PDF sau imagine, maximum 10 MB, acces privat.</small></label>
        </div>
        <p wire:loading wire:target="attachment">Se încarcă documentul…</p>
        <footer class="editor-actions"><button type="button" class="secondary-button" wire:click="closePanel">Renunță</button><button type="submit" class="primary-button income-primary" wire:loading.attr="disabled" wire:target="attachment,save">Salvează venitul</button></footer>
    </form>
    <aside class="finance-summary-column">
        <section class="finance-summary">
            <h3>Valori și impact bugetar</h3>
            <p class="field-help">{{ $basisLabel }} · {{ $recognitionLabel }}</p>
            @if($preview)
                <dl>
                    @foreach(['gross'=>'Total brut','tax'=>'TVA inclus','net'=>'Total net'] as $key=>$label)<div><dt>{{ $label }}</dt><dd>{{ \App\Support\MinorMoney::format($preview[$key]) }}</dd></div>@endforeach
                    <div class="finance-impact-total"><dt>Valoare statistică</dt><dd class="income">{{ \App\Support\MinorMoney::format($preview['amount']) }}</dd></div>
                </dl>
                @if($form['status']==='draft')<p class="finance-note">Draftul nu intră în realizat. Simularea este pentru documentul finalizat.</p>@endif
                @if(!$preview['recognized'])
                    <p class="finance-note">{{ $form['document_type']==='storno'?'Storno va reduce realizatul numai după restituirea sau compensarea efectivă.':'Venitul va intra în realizat după completarea datei de încasare efective.' }}</p>
                @elseif($preview['impact'])
                    <div class="finance-impact-item income-impact-item"><strong>Perioada {{ $closedPeriods[0]??substr($form[$recognitionColumn],0,7) }}</strong>
                        <dl>
                            @foreach(['planned'=>'Plan categorie','actual'=>'Realizat acum','after'=>'Realizat după'] as $key=>$label)<div><dt>{{ $label }}</dt><dd>{{ \App\Support\MinorMoney::format($preview['impact'][$key]) }}</dd></div>@endforeach
                        </dl>
                        <p @class(['finance-within'=>$preview['impact']['after']>=$preview['impact']['planned'],'finance-overrun'=>$preview['impact']['after']<$preview['impact']['planned']])><x-icon :name="$preview['impact']['after']>=$preview['impact']['planned']?'check-circle':'info'"/>{{ $preview['impact']['after']>=$preview['impact']['planned']?'Obiectiv atins':'Sub obiectivul planificat' }}</p>
                    </div>
                @endif
            @else
                <p class="field-help">Completează suma și TVA pentru a vedea valorile și impactul.</p>
            @endif
        </section>
    </aside>
</div>
