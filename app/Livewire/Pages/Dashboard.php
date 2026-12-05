<?php
namespace App\Livewire\Pages;

use App\Domain\Budget\ExpenseVarianceQuery;
use App\Livewire\Workspace;

final class Dashboard extends Workspace
{
    protected const SECTION='panou-general';
    protected const VIEW='livewire.pages.dashboard';

    protected function pageData(): array {
        $period=$this->period();
        $query=app(ExpenseVarianceQuery::class);
        $months=$query->monthly($period->year);
        return [
            'variance'=>$query->forPeriod($period),
            'chart'=>[
                'planned'=>array_map(fn($v)=>$v->planned,$months),
                'actual'=>array_map(fn($v)=>$v->actual,$months),
                'month'=>$period->month,
            ],
            'hasChartData'=>count(array_filter($months,fn($v)=>$v->planned>0||$v->actual!==0))>0,
        ];
    }
}
