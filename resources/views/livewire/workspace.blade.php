<div class="workspace" x-data="{more:false}">
    <a class="skip-link" href="#main-content">Sari la conținut</a>
    <aside class="sidebar" aria-label="Navigare principală">
        <a class="brand" href="{{ route('workspace','panou-general') }}" wire:navigate><span class="brand-mark"><x-icon name="chart-no-axes-combined"/></span><span>Buget Company<small>Control bugetar</small></span></a>
        <nav class="nav-list">
            @foreach(\App\Livewire\Workspace::SECTIONS as $key=>$item)
                <a class="nav-item {{ $section===$key?'active':'' }}" href="{{ route('workspace',$key) }}" wire:navigate @if($section===$key) aria-current="page" @endif><x-icon :name="$item[1]"/><span>{{ $item[0] }}</span></a>
            @endforeach
        </nav>
        <div class="account"><div class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</div><div class="account-name">{{ auth()->user()->name }}</div><form method="POST" action="{{ route('logout') }}">@csrf<button class="icon-button" aria-label="Deconectare" title="Deconectare"><x-icon name="log-out"/></button></form></div>
    </aside>
    <div class="content">
        <header class="topbar">
            <h1>{{ \App\Livewire\Workspace::SECTIONS[$section][0] }}</h1>
            <div class="period">
                <label><span>An</span><select wire:model.live="year" aria-label="An">@for($y=min(now()->year-5,(int)$year);$y<=max(now()->year+2,(int)$year);$y++)<option value="{{ $y }}">{{ $y }}</option>@endfor</select></label>
                <label><span>Lună</span><select wire:model.live="month" aria-label="Lună"><option value="all">Tot anul</option>@foreach(['Ianuarie','Februarie','Martie','Aprilie','Mai','Iunie','Iulie','August','Septembrie','Octombrie','Noiembrie','Decembrie'] as $i=>$name)<option value="{{ $i+1 }}">{{ $name }}</option>@endforeach</select></label>
            </div>
        </header>
        <main id="main-content" class="main">
            @error('year')<p role="alert" class="error">{{ $message }}</p>@enderror
            @error('month')<p role="alert" class="error">{{ $message }}</p>@enderror
            <div wire:loading.delay class="loading-line" role="status" aria-label="Se încarcă"></div>
            @if($section==='panou-general')
                <div class="page-intro"><h2>Imagine de ansamblu</h2><p>Rezultatele financiare și execuția bugetului pentru {{ $year }}.</p></div>
                <div class="kpi-grid">
                    @foreach([['Venituri realizate','trending-up','income'],['Cheltuieli realizate','trending-down','expense'],['Profit','wallet','actual'],['Buget cheltuieli folosit','gauge','actual'],['Sold rămas','piggy-bank','actual']] as $kpi)
                    <article class="card kpi"><span class="kpi-icon {{ $kpi[2] }}"><x-icon :name="$kpi[1]"/></span><p>{{ $kpi[0] }}</p><strong class="{{ $kpi[2] }}">—</strong><small>Fără date de comparație</small></article>
                    @endforeach
                </div>
                <section class="card empty-chart"><h2>Buget vs Realizat</h2><div class="empty-state"><x-icon name="chart-no-axes-combined"/><h3>Nu ai buget setat.</h3><p>Planificarea și graficele vor fi conectate în etapele financiare.</p><a class="primary-button" href="{{ route('workspace','buget') }}" wire:navigate>Deschide bugetul</a></div></section>
            @else
                <section class="card empty-state"><x-icon :name="\App\Livewire\Workspace::SECTIONS[$section][1]"/><h2>{{ \App\Livewire\Workspace::SECTIONS[$section][0] }}</h2><p>Modul în pregătire. Datele reale vor fi disponibile după implementarea etapei dedicate.</p><a class="primary-button" href="{{ route('workspace','panou-general') }}" wire:navigate>Înapoi la panoul general</a></section>
            @endif
        </main>
    </div>
    <nav class="mobile-nav" aria-label="Navigare mobilă">
        @foreach(['panou-general'=>'Panou','buget'=>'Buget','cheltuieli'=>'Facturi'] as $key=>$name)
        <a href="{{ route('workspace',$key) }}" wire:navigate class="{{ $section===$key?'active':'' }}" @if($section===$key) aria-current="page" @endif><x-icon :name="\App\Livewire\Workspace::SECTIONS[$key][1]"/>{{ $name }}</a>
        @endforeach
        <button type="button" @click="more=!more" :aria-expanded="more.toString()"><x-icon name="menu"/>Meniu</button>
    </nav>
    <div class="mobile-more" x-show="more" x-cloak @click.outside="more=false" @keydown.escape.window="more=false">
        @foreach(['venituri','rapoarte','nomenclatoare','setari'] as $key)
        <a class="nav-item" href="{{ route('workspace',$key) }}" wire:navigate @click="more=false"><x-icon :name="\App\Livewire\Workspace::SECTIONS[$key][1]"/>{{ \App\Livewire\Workspace::SECTIONS[$key][0] }}</a>
        @endforeach
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="nav-item"><x-icon name="log-out"/>Deconectare</button></form>
    </div>
</div>
