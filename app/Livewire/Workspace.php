<?php
namespace App\Livewire;
use Livewire\Attributes\Locked;
use Livewire\Component;
class Workspace extends Component {
    public const SECTIONS = [
        'panou-general'=>['Panou general','layout-dashboard'],
        'buget'=>['Buget','calendar-range'],
        'venituri'=>['Venituri','trending-up'],
        'cheltuieli'=>['Cheltuieli și facturi','receipt-text'],
        'rapoarte'=>['Rapoarte','chart-no-axes-combined'],
        'nomenclatoare'=>['Nomenclatoare','layers'],
        'setari'=>['Setări','settings'],
    ];
    #[Locked] public string $section;
    public string $year;
    public string $month;
    public function mount(string $section): void {
        abort_unless(isset(self::SECTIONS[$section]),404);
        $this->section=$section;
        $this->year=(string)session('period.year',now()->year);
        $this->month=(string)session('period.month','all');
    }
    public function updatedYear(): void {
        $this->validateOnly('year',['year'=>'required|integer|min:2000|max:2100']);
        session(['period.year'=>$this->year]);
    }
    public function updatedMonth(): void {
        $this->validateOnly('month',['month'=>'required|in:all,1,2,3,4,5,6,7,8,9,10,11,12']);
        session(['period.month'=>$this->month]);
    }
    public function render() { return view('livewire.workspace')->layout('layouts.app'); }
}
