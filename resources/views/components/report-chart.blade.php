@props(['chart','label','className'=>'','height'=>330])
<div wire:key="report-plot-{{ hash('sha256',json_encode([$chart,$height,$label])) }}" class="report-plot {{ $className }}">
    <div wire:ignore x-data="financialChart(@js($chart),{{ $height }})" role="img" aria-label="{{ $label }}">
        <div x-ref="plot"></div>
    </div>
</div>
