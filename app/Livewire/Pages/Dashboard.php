<?php
namespace App\Livewire\Pages;

use App\Domain\Reports\DashboardData;
use App\Livewire\Workspace;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

final class Dashboard extends Workspace
{
    protected const SECTION='panou-general';
    protected const VIEW='livewire.pages.dashboard';
    #[Locked] public string $mode='expense';
    public function setMode(string $mode): void {
        abort_unless(in_array($mode,['expense','income','both'],true),404);
        $this->mode=$mode;
    }
    protected function pageData(): array {
        return DB::transaction(fn()=>app(DashboardData::class)->build($this->period(),$this->mode));
    }
}
