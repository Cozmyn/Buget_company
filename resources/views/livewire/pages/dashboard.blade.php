<div class="grid gap-6">
    <div wire:loading.delay class="loading-line" role="status" aria-label="Se încarcă"></div>
    <div class="kpi-grid">
        @foreach([['Venituri realizate','trending-up','income'],['Cheltuieli realizate','trending-down','expense'],['Profit','wallet','actual'],['Buget cheltuieli folosit','gauge','actual'],['Sold rămas','piggy-bank','actual']] as $kpi)
            <article class="card kpi"><span class="kpi-icon {{ $kpi[2] }}"><x-icon :name="$kpi[1]"/></span><p>{{ $kpi[0] }}</p><strong class="{{ $kpi[2] }}">—</strong><small>Fără date de comparație</small></article>
        @endforeach
    </div>
    <section class="card empty-chart"><h2>Buget vs Realizat</h2><div class="empty-state"><x-icon name="chart-no-axes-combined"/><h3>Nu ai buget setat.</h3><p>Planificarea și graficele vor fi conectate după validarea datelor financiare.</p><a class="primary-button" href="{{ route('workspace.buget') }}" wire:navigate>Deschide bugetul</a></div></section>
</div>