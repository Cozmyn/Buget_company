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
    @if($hasOverrun)
        <div class="budget-alert" role="alert"><x-icon name="alert-triangle"/><span><strong>Depășire de buget cheltuieli</strong> · {{ $overrunCount }} categorii peste planul perioadei, {{ $monthlyBreachCount }} depășiri categorie/lună, {{ count($overMonths) }} luni peste planul total. @if($state==='overrun') Total: {{ $money::format($difference) }} peste plan. @endif</span></div>
    @endif
    <div wire:loading.delay class="loading-line" role="status" aria-label="Se încarcă"></div>
    <div class="kpi-grid" wire:loading.class="is-loading">
        <article class="card kpi"><span class="kpi-icon income"><x-icon name="trending-up"/></span><p>Venituri realizate</p><strong class="income">{{ $money::format($income['actual']) }}</strong><small class="metric-note"><x-icon :name="$income['difference']>=0?'trending-up':'trending-down'"/>{{ $income['difference']>0?'+':'' }}{{ $money::format($income['difference']) }} față de plan</small></article>
        <article class="card kpi"><span class="kpi-icon expense"><x-icon name="trending-down"/></span><p>Cheltuieli realizate</p><strong class="expense">{{ $money::format($variance->actual) }}</strong><small class="metric-note"><x-icon :name="$difference>0?'trending-up':($difference<0?'trending-down':'minus')"/>{{ $comparison }}</small></article>
        <article class="card kpi"><span class="kpi-icon actual"><x-icon name="wallet"/></span><p>Profit</p><strong class="actual">{{ $money::format($profit) }}</strong><small class="metric-note"><x-icon :name="$profit>=$plannedProfit?'trending-up':'trending-down'"/>Plan: {{ $money::format($plannedProfit) }}</small></article>
        <article class="card kpi"><span class="kpi-icon actual"><x-icon name="gauge"/></span><p>% buget cheltuieli folosit</p><strong class="actual">{{ $ratio }}</strong><small class="metric-note state-{{ $state }}"><x-icon :name="$state==='overrun'||$state==='warning'?'alert-triangle':'minus'"/>{{ $statusLabel }} · prag 100%</small></article>
        <article class="card kpi"><span class="kpi-icon actual"><x-icon name="piggy-bank"/></span><p>Sold rămas</p><strong class="{{ $variance->remaining()<0?'state-overrun':'actual' }}">{{ $money::format($variance->remaining()) }}</strong><small class="metric-note"><x-icon :name="$variance->remaining()>=0?'trending-up':'trending-down'"/>Plan: {{ $money::format($variance->planned) }}</small></article>
    </div>
    <section class="card empty-chart dashboard-main-chart" wire:loading.class="is-loading">
        <div class="chart-heading"><div><h2>Buget vs Realizat</h2><p>{{ $period->year }} · {{ app(\App\Domain\Finance\StatisticalBasis::class)->label() }} · bare lunare (axa stângă), profit cumulat (axa dreaptă)</p></div>
            <div class="budget-switch" role="group" aria-label="Tip grafic">
                @foreach(['expense'=>'Cheltuieli','income'=>'Venituri','both'=>'Ambele'] as $key=>$label)<button type="button" wire:click="setMode('{{ $key }}')" @class(['selected'=>$mode===$key]) aria-pressed="{{ $mode===$key?'true':'false' }}">{{ $label }}</button>@endforeach
            </div>
        </div>
        @if($hasChartData)
            <div class="chart-legend">@foreach($chart['series'] as $index=>$series)<span><i style="background:{{ $chart['colors'][$index] }}"></i>{{ $series['name'] }}</span>@endforeach</div>
            <p class="dashboard-scroll-hint">Glisează graficul pentru toate cele 12 luni.</p>
            <x-report-chart :chart="$chart" label="Buget, realizat și profit cumulat lunar" class-name="expense-chart dashboard-scroll-plot" :height="355"/>
        @else
            <div class="empty-state"><x-icon name="chart-no-axes-combined"/><h3>Nu ai buget setat.</h3><p>Planul și realizatul vor fi disponibile după configurarea bugetului.</p><a class="primary-button" href="{{ route('workspace.buget') }}" wire:navigate>Deschide bugetul</a></div>
        @endif
    </section>
    <div class="dashboard-secondary">
        <section class="card dashboard-chart-card">
            <div class="chart-heading"><div><h2>Cheltuieli pe categorii</h2><p>Top 6 + Altele · perioada selectată</p></div><span class="report-dot expense-dot"></span></div>
            @if(count($categoryChart['categories']))<x-report-chart :chart="$categoryChart" label="Cheltuieli pe categorii" :height="300"/>@else<div class="empty-state compact-empty"><x-icon name="layers"/><h3>Nu există cheltuieli.</h3><a href="{{ route('workspace.cheltuieli') }}" wire:navigate>Deschide cheltuielile</a></div>@endif
        </section>
        <section class="card dashboard-chart-card">
            <div class="chart-heading"><div><h2>Top 5 depășiri</h2><p>Cheltuieli peste planul perioadei</p></div><span class="report-dot overrun-dot"></span></div>
            @if(count($overrunChart['categories']))<x-report-chart :chart="$overrunChart" label="Top cinci depășiri" :height="300"/>@else<div class="empty-state compact-empty"><x-icon name="check-circle"/><h3>Nicio depășire pe categorii.</h3><p>Planul perioadei nu este depășit pe categorii.</p></div>@endif
        </section>
    </div>
    <section class="card dashboard-due">
        <div class="section-heading"><div><h2>Facturi scadente în următoarele 14 zile</h2><p>De astăzi, independent de perioada bugetară · maximum 5 facturi cu rest de plată, fiecare în moneda documentului</p></div><a class="secondary-button action-button" href="{{ route('workspace.cheltuieli') }}" wire:navigate>Vezi facturile <x-icon name="arrow-right"/></a></div>
        @if(count($due))
            <table class="admin-table due-table"><thead><tr><th>Scadență</th><th>Furnizor</th><th>Nr. factură</th><th class="report-number">Rest de plată</th><th>Monedă</th></tr></thead><tbody>
            @foreach($due as $row)<tr><td>{{ $row['due'] }}</td><td>{{ $row['supplier'] }}</td><td>{{ $row['number'] }}</td><td class="report-number">{{ str_replace(' lei','',$money::format($row['remaining'])) }}</td><td>{{ $row['currency'] }}</td></tr>@endforeach
            </tbody></table>
        @else<div class="empty-state compact-empty"><x-icon name="calendar-check"/><h3>Nu există facturi scadente în acest interval.</h3></div>@endif
    </section>
</div>
