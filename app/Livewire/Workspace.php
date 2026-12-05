<?php
namespace App\Livewire;

use App\Support\Period;
use App\Support\PeriodStore;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** Base for independent pages. Navigation and filters are in the Blade shell. */
abstract class Workspace extends Component
{
    public const SECTIONS = [
        'panou-general'=>['Panou general','layout-dashboard'],
        'buget'=>['Buget','calendar-range'],
        'venituri'=>['Venituri','trending-up'],
        'cheltuieli'=>['Cheltuieli și facturi','receipt-text'],
        'rapoarte'=>['Rapoarte','chart-no-axes-combined'],
        'nomenclatoare'=>['Nomenclatoare','layers'],
        'setari'=>['Setări','settings'],
    ];
    protected const SECTION = '';
    protected const VIEW = '';
    #[Locked] public string $section;

    public function mount(): void { $this->section=static::SECTION; }
    #[On('period-changed')]
    public function refreshPeriod(): void {}
    protected function period(): Period { return app(PeriodStore::class)->current(); }
    protected function pageData(): array { return []; }
    public function render() {
        return view(static::VIEW, ['period'=>$this->period(), ...$this->pageData()])
            ->layout('layouts.app',['section'=>$this->section]);
    }
}
