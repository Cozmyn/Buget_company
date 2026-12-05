<div class="grid gap-6">
    @php
        $money=\App\Support\MinorMoney::class;
        $usage=$variance->utilization();
        $state=$variance->status();
        $difference=$variance->difference();
        $comparison=$difference===0?'Conform planului':($difference>0?'+':'').$money::format($difference).' față de plan';
        $ratio=$usage===null?'—':number_format($usage,1,',','.').'%';
        $statusLabel=match($state){'overrun'=>'Depășire','warning'=>'Atenție','within'=>'În buget',default=>'Fără buget'};
    @endphp
    @if($state==='overrun')
        <div class="budget-alert" role="alert"><x-icon name="alert-triangle"/><span><strong>Depășire de buget</strong> · {{ $money::format($difference) }} peste plan în perioada selectată.</span></div>
    @endif
    <div wire:loading.delay class="loading-line" role="status" aria-label="Se încarcă"></div>
    <div class="kpi-grid" wire:loading.class="is-loading">
        <article class="card kpi"><span class="kpi-icon income"><x-icon name="trending-up"/></span><p>Venituri realizate</p><strong class="income">{{ $money::format($income['actual']) }}</strong><small class="metric-note"><x-icon :name="$income['difference']>=0?'trending-up':'trending-down'"/>{{ $income['difference']>0?'+':'' }}{{ $money::format($income['difference']) }} față de plan</small></article>
        <article class="card kpi"><span class="kpi-icon expense"><x-icon name="trending-down"/></span><p>Cheltuieli realizate</p><strong class="expense">{{ $money::format($variance->actual) }}</strong><small class="metric-note"><x-icon :name="$difference>0?'trending-up':($difference<0?'trending-down':'minus')"/>{{ $comparison }}</small></article>
        <article class="card kpi"><span class="kpi-icon actual"><x-icon name="wallet"/></span><p>Profit</p><strong class="actual">{{ $money::format($profit) }}</strong><small class="metric-note"><x-icon :name="$profit>=$plannedProfit?'trending-up':'trending-down'"/>Plan: {{ $money::format($plannedProfit) }}</small></article>
        <article class="card kpi"><span class="kpi-icon actual"><x-icon name="gauge"/></span><p>Buget cheltuieli folosit</p><strong class="actual">{{ $ratio }}</strong><small class="metric-note state-{{ $state }}"><x-icon :name="$state==='overrun'||$state==='warning'?'alert-triangle':'minus'"/>{{ $statusLabel }}</small></article>
        <article class="card kpi"><span class="kpi-icon actual"><x-icon name="piggy-bank"/></span><p>Sold rămas</p><strong class="{{ $variance->remaining()<0?'state-overrun':'actual' }}">{{ $money::format($variance->remaining()) }}</strong><small>Plan: {{ $money::format($variance->planned) }}</small></article>
    </div>
    <section class="card empty-chart" wire:loading.class="is-loading">
        <div class="chart-heading"><div><h2>Buget vs Realizat</h2><p>Cheltuieli · {{ $period->year }} · {{ app(\App\Domain\Finance\StatisticalBasis::class)->label() }}</p></div><div class="chart-legend"><span><i style="background:#CBD5E1"></i>Buget</span><span><i style="background:#1E3A8A"></i>Realizat</span></div></div>
        @if($hasChartData)
            <div wire:key="expense-chart-{{ $period->year }}-{{ $period->month ?? 'all' }}">
                <div wire:ignore x-data="budgetExpenseChart(@js($chart))" aria-label="Comparație buget și cheltuieli lunare" role="img">
                    <div x-ref="plot" class="expense-chart"></div>
                </div>
            </div>
        @else
            <div class="empty-state"><x-icon name="chart-no-axes-combined"/><h3>Nu ai buget setat.</h3><p>Planul și cheltuielile vor fi disponibile după configurarea bugetului.</p><a class="primary-button" href="{{ route('workspace.buget') }}" wire:navigate>Deschide bugetul</a></div>
        @endif
    </section>
</div>
