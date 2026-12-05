<div class="period">
    <label><span>An</span><select wire:model.live="year" aria-label="An">@for($y=min(now()->year-5,(int)$year);$y<=max(now()->year+2,(int)$year);$y++)<option value="{{ $y }}">{{ $y }}</option>@endfor</select>@error('year')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
    <label><span>Lună</span><select wire:model.live="month" aria-label="Lună"><option value="all">Tot anul</option>@foreach(['Ianuarie','Februarie','Martie','Aprilie','Mai','Iunie','Iulie','August','Septembrie','Octombrie','Noiembrie','Decembrie'] as $i=>$name)<option value="{{ $i+1 }}">{{ $name }}</option>@endforeach</select>@error('month')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
</div>
