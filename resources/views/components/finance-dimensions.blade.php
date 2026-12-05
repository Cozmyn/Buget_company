@props(['prefix','departmentId','departments','centers','categories','categoryField'=>'expense_category_id'])
<label>Departament
    <select wire:model.live="{{ $prefix }}.department_id" aria-label="Departament linie" required>
        <option value="">Selectează departament</option>
        @foreach($departments->where('active',true) as $d)
            <option value="{{ $d->id }}">{{ $d->name }}</option>
        @endforeach
    </select>
</label>
<label>Centru de cost
    <select wire:key="finance-center-{{ $prefix }}-{{ $departmentId }}" wire:model.live="{{ $prefix }}.cost_center_id" aria-label="Centru de cost linie" required>
        <option value="">Selectează centru</option>
        @foreach($centers->where('active',true)->where('department_id',(int)$departmentId) as $c)
            <option value="{{ $c->id }}">{{ $c->name }}</option>
        @endforeach
    </select>
</label>
<label>Categorie
    <select wire:model.live="{{ $prefix }}.{{ $categoryField }}" aria-label="Categorie linie" required>
        <option value="">Selectează categorie</option>
        @foreach($categories as $c)
            <option value="{{ $c->id }}">{{ $c->name }}</option>
        @endforeach
    </select>
</label>
