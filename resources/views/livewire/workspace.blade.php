<div class="workspace" x-data="{more:false,toast:'',toastTimer:null}" @toast.window="toast=$event.detail.message; clearTimeout(toastTimer); toastTimer=setTimeout(()=>toast='',4000)">
    <a class="skip-link" href="#main-content">Sari la conținut</a>
    <aside class="sidebar" aria-label="Navigare principală">
        <a class="brand" href="{{ route('workspace.panou-general') }}" wire:navigate><span class="brand-mark"><x-icon name="chart-no-axes-combined"/></span><span>Buget Company<small>Control bugetar</small></span></a>
        <nav class="nav-list">
            @foreach(\App\Livewire\Workspace::SECTIONS as $key=>$item)
                <a class="nav-item {{ $section===$key?'active':'' }}" href="{{ route('workspace.'.$key) }}" wire:navigate @if($section===$key) aria-current="page" @endif><x-icon :name="$item[1]"/><span>{{ $item[0] }}</span></a>
            @endforeach
        </nav>
        <div class="account"><div class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</div><div class="account-name">{{ auth()->user()->name }}</div><form method="POST" action="{{ route('logout') }}">@csrf<button class="icon-button" aria-label="Deconectare" title="Deconectare"><x-icon name="log-out"/></button></form></div>
    </aside>
    <div class="content">
        <header class="topbar">
            <h1>{{ \App\Livewire\Workspace::SECTIONS[$section][0] }}</h1>
            <livewire:period-selector />
        </header>
        <main id="main-content" class="main">
            {{ $slot }}
        </main>
    </div>
    <nav class="mobile-nav" aria-label="Navigare mobilă">
        @foreach(['panou-general'=>'Panou','buget'=>'Buget','cheltuieli'=>'Facturi'] as $key=>$name)
        <a href="{{ route('workspace.'.$key) }}" wire:navigate class="{{ $section===$key?'active':'' }}" @if($section===$key) aria-current="page" @endif><x-icon :name="\App\Livewire\Workspace::SECTIONS[$key][1]"/>{{ $name }}</a>
        @endforeach
        <button type="button" @click="more=!more" :aria-expanded="more.toString()"><x-icon name="menu"/>Meniu</button>
    </nav>
    <div class="mobile-more" x-show="more" x-cloak @click.outside="more=false" @keydown.escape.window="more=false">
        @foreach(['venituri','rapoarte','nomenclatoare','setari'] as $key)
        <a class="nav-item" href="{{ route('workspace.'.$key) }}" wire:navigate @click="more=false"><x-icon :name="\App\Livewire\Workspace::SECTIONS[$key][1]"/>{{ \App\Livewire\Workspace::SECTIONS[$key][0] }}</a>
        @endforeach
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="nav-item"><x-icon name="log-out"/>Deconectare</button></form>
    </div>
    <div x-cloak x-show="toast" class="toast-message" role="status" aria-live="polite"><x-icon name="check-circle"/><span x-text="toast"></span><button type="button" class="icon-button" @click="toast=''" aria-label="Închide notificarea"><x-icon name="x"/></button></div>
</div>
