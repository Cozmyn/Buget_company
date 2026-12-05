<?php
namespace App\Livewire;
use App\Support\Period;
use App\Support\PeriodStore;
use Livewire\Component;
final class PeriodSelector extends Component
{
    // Strings are only the select controls' transport format, never the domain format.
    public string $year;
    public string $month;
    public function mount(): void {
        $period=app(PeriodStore::class)->current();
        $this->year=(string)$period->year;
        $this->month=$period->month===null?'all':(string)$period->month;
    }
    public function updated(string $property): void {
        $this->validate([
            'year'=>'required|integer|min:2000|max:2100',
            'month'=>'required|in:all,1,2,3,4,5,6,7,8,9,10,11,12',
        ]);
        app(PeriodStore::class)->save(new Period((int)$this->year,$this->month==='all'?null:(int)$this->month));
        $this->dispatch('period-changed');
    }
    public function render() { return view('livewire.period-selector'); }
}
