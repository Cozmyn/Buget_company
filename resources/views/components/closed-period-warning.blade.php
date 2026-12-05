@props(['periods'])
@if(count($periods))
    <div class="budget-alert budget-incomplete finance-closed-warning" role="alert">
        <x-icon name="lock"/><span><strong>Lună bugetară închisă:</strong> {{ implode(', ',$periods) }}. Planul rămâne blocat, dar documentul finalizat modifică realizatul. Verifică perioada înainte de salvare.</span>
    </div>
@endif
