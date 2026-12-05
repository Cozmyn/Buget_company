<div class="admin-page">
    <section class="card settings-card">
        <div class="section-heading"><div><h2>Datele companiei</h2><p>Identitate și regulă de recunoaștere a veniturilor.</p></div>@if(!$canManage)<span class="status-pill status-inactive"><x-icon name="lock"/>Doar consultare</span>@endif</div>
        @if($canManage)
            <form wire:submit="saveCompany" class="admin-form">
                <div class="form-grid">
                    <label>Denumire companie<input type="text" wire:model="company.name" required maxlength="255">@error('company.name')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
                    <label>CUI / CIF (opțional)<input type="text" wire:model="company.tax_id" maxlength="30">@error('company.tax_id')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
                    <label class="full-field">Adresă (opțional)<input type="text" wire:model="company.address" maxlength="255">@error('company.address')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
                    <label class="full-field">Recunoașterea veniturilor<select wire:model="company.income_recognition" aria-label="Recunoașterea veniturilor"><option value="invoice_date">La data facturii</option><option value="received_date">La data încasării</option></select><small class="field-help">Regula va fi aplicată în modulul Venituri. Schimbarea ei recalculează perioadele istorice.</small>@error('company.income_recognition')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
                    <label class="full-field">Baza statistică TVA<select wire:model="company.statistical_basis" aria-label="Baza statistică TVA" @disabled($statisticalBasisLocked)><option value="gross">Brut — inclusiv TVA</option><option value="net">Net — fără TVA</option></select><small class="field-help">Se aplică tuturor perioadelor și rapoartelor. Alege baza înainte de primul plan salvat sau document financiar. Facturile și plățile rămân brute.</small>@if($statisticalBasisLocked)<span class="basis-lock-notice" role="status"><x-icon name="lock"/> Baza TVA este blocată: există plan sau documente financiare. Pentru a păstra comparabilitatea, schimbarea necesită o migrare controlată a istoricului, nu o simplă setare.</span>@endif @error('company.statistical_basis')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
                </div>
                <div class="form-actions"><button class="primary-button" type="submit" wire:loading.attr="disabled" wire:target="saveCompany">Salvează</button></div>
            </form>
        @else
            <dl class="company-details"><div><dt>Denumire</dt><dd>{{ $currentCompany->name }}</dd></div><div><dt>CUI / CIF</dt><dd>{{ $currentCompany->tax_id ?: '—' }}</dd></div><div><dt>Adresă</dt><dd>{{ $currentCompany->address ?: '—' }}</dd></div><div><dt>Recunoașterea veniturilor</dt><dd>{{ $currentCompany->income_recognition==='invoice_date'?'La data facturii':'La data încasării' }}</dd></div><div><dt>Baza statistică TVA</dt><dd>{{ $currentCompany->statistical_basis==='net'?'Net — fără TVA':'Brut — inclusiv TVA' }}</dd></div></dl>
        @endif
    </section>
    @if($canManage)
        <section class="card catalog-card">
            <div class="section-heading"><div><h2>Utilizatori</h2><p>{{ $members->total() }} utilizatori în companie</p></div><button type="button" class="primary-button action-button" wire:click="addMember"><x-icon name="plus"/>Adaugă utilizator</button></div>
            <table class="admin-table"><thead><tr><th scope="col">Nume</th><th scope="col">E-mail</th><th scope="col">Rol</th><th scope="col" class="table-actions">Acțiuni</th></tr></thead><tbody>
            @foreach($members as $m)
                <tr wire:key="member-{{ $m->id }}"><td data-label="Nume"><div class="name-cell"><span class="avatar">{{ mb_strtoupper(mb_substr($m->name,0,1)) }}</span><strong>{{ $m->name }}</strong></div></td><td data-label="E-mail">{{ $m->email }}</td><td data-label="Rol"><span class="status-pill status-inactive"><x-icon :name="$m->role==='admin'?'shield-check':'user-round'"/>{{ $m->role==='admin'?'Admin':'Utilizator' }}</span></td><td data-label="Acțiuni" class="table-actions"><button type="button" class="secondary-button action-button" wire:click="editMember({{ $m->id }})" aria-label="Editează {{ $m->name }}"><x-icon name="pencil"/>Editează</button></td></tr>
            @endforeach
            </tbody></table>
            <x-catalog-pagination :paginator="$members"/>
        </section>
        @if($memberOpen)
            <div class="editor-backdrop" wire:click.self="closeMember">
                <section class="editor-panel" role="dialog" aria-modal="true" aria-labelledby="member-editor-title" x-data x-trap.inert.noscroll="true" x-init="$nextTick(() => $refs.name.focus())" @keydown.escape.window="$wire.closeMember()">
                    <header class="editor-heading"><div><h2 id="member-editor-title">{{ $editingMember?'Editează utilizatorul':'Adaugă utilizator' }}</h2><p>Acces exclusiv la compania curentă.</p></div><button class="icon-button" type="button" wire:click="closeMember" aria-label="Închide"><x-icon name="x"/></button></header>
                    <form wire:submit="saveMember" class="admin-form">
                        <label>Nume complet<input x-ref="name" wire:model="member.name" type="text" required maxlength="255">@error('member.name')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
                        <label>Adresă de e-mail<input wire:model="member.email" type="email" required maxlength="255" autocomplete="off">@error('member.email')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
                        <label>Rol<select wire:model="member.role"><option value="user">Utilizator</option><option value="admin">Admin</option></select>@error('member.role')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
                        <p class="field-help">Adminul gestionează setări, utilizatori, nomenclatoare și buget. Utilizatorul poate consulta datele și înregistra venituri și cheltuieli.</p>
                        <label>{{ $editingMember?'Parolă nouă (opțional)':'Parolă (minimum 12 caractere)' }}<input type="password" wire:model="member.password" autocomplete="new-password" minlength="12" @required(!$editingMember)>@error('member.password')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
                        <label>Confirmă parola<input type="password" wire:model="member.password_confirmation" autocomplete="new-password" @required(!$editingMember)></label>
                        <footer class="editor-actions"><button type="button" class="secondary-button" wire:click="closeMember">Renunță</button><button type="submit" class="primary-button" wire:loading.attr="disabled" wire:target="saveMember">Salvează</button></footer>
                    </form>
                </section>
            </div>
        @endif
    @endif
</div>
