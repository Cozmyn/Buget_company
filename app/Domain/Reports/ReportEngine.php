<?php
namespace App\Domain\Reports;

use App\Domain\Budget\{BudgetComparison,ExpenseVarianceQuery};
use App\Domain\Income\IncomeStatistics;
use App\Domain\Finance\StatisticalBasis;
use App\Models\{Department,CostCenter,ExpenseCategory,IncomeCategory,Supplier};
use App\Support\{MinorMoney,Period,CompanyContext};
use Illuminate\Support\Facades\DB;

final class ReportEngine
{
    public const MONTHS=['Ian','Feb','Mar','Apr','Mai','Iun','Iul','Aug','Sep','Oct','Noi','Dec'];
    private const PLAN='#CBD5E1';
    private const ACTUAL='#1E3A8A';
    private const INCOME='#16A34A';
    private const EXPENSE='#EA580C';
    private const OVER='#DC2626';

    public static function sum(array $values): int {
        $total=0;foreach($values as $v)$total=MinorMoney::signedTotal($total+$v);return $total;
    }
    private function comparison(ReportSelection $s,string $dimension): array {
        return $s->kind==='income'
            ?app(IncomeStatistics::class)->grouped($s->period,$dimension,$s->department,$s->center,$s->category)
            :app(ExpenseVarianceQuery::class)->grouped($s->period,$dimension,$s->department,$s->center,$s->category,$s->supplier,$s->status);
    }
    private function categoryNames(string $kind): array {
        $model=$kind==='income'?IncomeCategory::class:ExpenseCategory::class;
        $all=$model::get(['id','name','parent_id'])->keyBy('id');$names=[];
        foreach($all as $id=>$item)$names[$id]=($item->parent_id&&$all->has($item->parent_id)?$all[$item->parent_id]->name.' / ':'').$item->name;
        return $names;
    }
    public function names(string $dimension,string $kind='expense'): array {
        return match($dimension){
            'category'=>$this->categoryNames($kind),
            'supplier'=>[0=>'Fără furnizor',...[]]+Supplier::pluck('name','id')->all(),
            'department'=>Department::pluck('name','id')->all(),
            'center'=>CostCenter::query()->join('departments',fn($j)=>$j->on('departments.id','=','cost_centers.department_id')->on('departments.company_id','=','cost_centers.company_id'))
                ->select('cost_centers.id','cost_centers.name','departments.name as department')->toBase()->get()->mapWithKeys(fn($c)=>[$c->id=>$c->department.' / '.$c->name])->all(),
            default=>throw new \InvalidArgumentException('Dimensiune invalidă.'),
        };
    }
    public function monthly(Period $period,string $kind,?int $department=null,?int $center=null,?int $category=null): array {
        if($kind==='income')$rows=app(IncomeStatistics::class)->monthly($period->year,$department,$center,$category);
        else{
            $v=app(ExpenseVarianceQuery::class)->grouped(new Period($period->year),'month',$department,$center,$category);
            $rows=array_map(fn($m)=>BudgetComparison::metrics('expense',$v['planned'][$m]??0,$v['actual'][$m]??0),range(1,12));
        }
        return $rows;
    }
    public static function topSix(array $rows,string $key='actual',bool $absolute=false): array {
        usort($rows,fn($a,$b)=>($absolute?abs($b[$key]):$b[$key])<=>($absolute?abs($a[$key]):$a[$key])?:strcmp($a['name'],$b['name']));
        $top=array_slice($rows,0,6);$rest=array_slice($rows,6);
        if($rest)$top[]=['name'=>'Altele',$key=>self::sum(array_column($rest,$key))];
        return $top;
    }
    private function metricsRows(array $values,array $names,string $kind): array {
        $rows=[];
        foreach(array_unique([...array_keys($values['planned']),...array_keys($values['actual'])]) as $id){
            $p=$values['planned'][$id]??0;$a=$values['actual'][$id]??0;
            if($p===0&&$a===0&&!array_key_exists($id,$values['actual']))continue;
            $rows[]=['id'=>$id,'name'=>$names[$id]??('ID '.$id),...BudgetComparison::metrics($kind,$p,$a)];
        }
        usort($rows,fn($a,$b)=>$b['actual']<=>$a['actual']?:strcmp($a['name'],$b['name']));
        return $rows;
    }
    public function expenseCategories(Period $p): array {
        return $this->metricsRows(app(ExpenseVarianceQuery::class)->grouped($p,'category'),$this->categoryNames('expense'),'expense');
    }
    private function comparisonChart(array $categories,array $rows,string $kind,bool $horizontal=false): array {
        return ['type'=>'bar','categories'=>$categories,'series'=>[
            ['name'=>'Buget','data'=>array_column($rows,'planned')],
            ['name'=>'Realizat','data'=>array_column($rows,'actual')],
        ],'colors'=>[self::PLAN,$kind==='income'?self::INCOME:self::ACTUAL],'horizontal'=>$horizontal];
    }
    private function columns(array $columns): array {
        return array_map(fn($label,$type)=>['label'=>$label,'type'=>$type],array_keys($columns),array_values($columns));
    }
    private function moneyRows(array $rows,bool $compare): array {
        return array_map(fn($r)=>$compare?[$r['name'],$r['planned'],$r['actual'],$r['difference'],$r['percent']]:[$r['name'],$r['actual']],$rows);
    }
    private function comparableTable(array $rows,string $first,string $kind,bool $compare): array {
        $cols=$compare?[$first=>'text','Buget (lei)'=>'money','Realizat (lei)'=>'money','Diferență (lei)'=>'money','Diferență (%)'=>'percent']:[$first=>'text','Realizat (lei)'=>'money'];
        $p=self::sum(array_column($rows,'planned'));$a=self::sum(array_column($rows,'actual'));
        $total=['name'=>'TOTAL',...BudgetComparison::metrics($kind,$p,$a)];
        return ['columns'=>$this->columns($cols),'rows'=>$this->moneyRows($rows,$compare),'total'=>$this->moneyRows([$total],$compare)[0]];
    }
    private function documentTable(ReportSelection $s): array {
        return ['columns'=>$this->columns(['Lună alocare'=>'text','Document'=>'text','Furnizor'=>'text','Data documentului'=>'text','Categorie'=>'text','Departament'=>'text','Centru de cost'=>'text','Stare'=>'text','Realizat (lei)'=>'money'])];
    }
    public function documentQuery(ReportSelection $s){
        return app(ExpenseVarianceQuery::class)->documentRows($s->period,$s->department,$s->center,$s->category,$s->supplier,$s->status);
    }
    public function documentMapper(): \Closure {
        $cats=$this->categoryNames('expense');$departments=$this->names('department');$centers=$this->names('center');
        return fn($row)=>[self::MONTHS[$row->month-1],($row->source==='manual'?'Manual: ':'Factură: ').$row->number,$row->partner??'Fără furnizor',
            \Illuminate\Support\Carbon::parse($row->date)->format('d.m.Y'),$cats[$row->category_id]??'—',$departments[$row->department_id]??'—',$centers[$row->center_id]??'—',
            ($row->document_type==='storno'?'Storno · ':'').(ReportSelection::STATUSES[$row->status]??$row->status),MinorMoney::signedTotal($row->amount)];
    }
    /** Both the view and export consume exactly this data contract. */
    public function build(ReportSelection $s): array {
        app(CompanyContext::class)->requireId();
        $result=match($s->report){
            'monthly'=>$this->monthlyReport($s),
            'profit'=>$this->profitReport($s),
            'categories','suppliers','departments'=>$this->dimensionReport($s),
            'variance'=>$this->varianceReport($s),
        };
        return [...$result,'title'=>ReportSelection::REPORTS[$s->report][0],'context'=>$s->description().' · '.app(StatisticalBasis::class)->label(),
            'documentTable'=>in_array($s->report,['suppliers','categories'],true)?$this->documentTable($s):null];
    }
    private function monthlyReport(ReportSelection $s): array {
        $months=$this->monthly($s->period,$s->kind,$s->department,$s->center,$s->category);$rows=[];
        foreach($s->period->months() as $m)$rows[]=['name'=>self::MONTHS[$m-1],...$months[$m-1]];
        return [...$this->comparableTable($rows,'Lună',$s->kind,true),'chart'=>$this->comparisonChart(array_column($rows,'name'),$rows,$s->kind),'note'=>'Diferența = realizat minus buget. Procentul nu este definit când planul este zero.'];
    }
    private function profitReport(ReportSelection $s): array {
        $income=$this->monthly($s->period,'income',$s->department,$s->center);$expense=$this->monthly($s->period,'expense',$s->department,$s->center);
        $rows=[];$names=[];$revenue=[];$cost=[];$profit=[];
        foreach($s->period->months() as $m){
            $i=$income[$m-1];$e=$expense[$m-1];$names[]=self::MONTHS[$m-1];$revenue[]=$i['actual'];$cost[]=$e['actual'];
            $p=MinorMoney::subtract($i['actual'],$e['actual']);$profit[]=$p;
            $rows[]=[self::MONTHS[$m-1],$i['planned'],$i['actual'],$e['planned'],$e['actual'],MinorMoney::subtract($i['planned'],$e['planned']),$p];
        }
        $total=['TOTAL'];for($j=1;$j<=6;$j++)$total[]=self::sum(array_column($rows,$j));
        return ['columns'=>$this->columns(['Lună'=>'text','Plan venituri'=>'money','Venituri realizate'=>'money','Plan cheltuieli'=>'money','Cheltuieli realizate'=>'money','Profit plan'=>'money','Profit realizat'=>'money']),
            'rows'=>$rows,'total'=>$total,'chart'=>['type'=>'line','categories'=>$names,'series'=>[
                ['name'=>'Venituri','type'=>'column','data'=>$revenue],['name'=>'Cheltuieli','type'=>'column','data'=>$cost],['name'=>'Profit','type'=>'line','data'=>$profit]
            ],'colors'=>[self::INCOME,self::EXPENSE,self::ACTUAL]],'note'=>'Profit statistic simplu = venituri realizate minus cheltuieli realizate, nu profit fiscal.'];
    }
    private function dimensionReport(ReportSelection $s): array {
        $dimension=match($s->report){'categories'=>'category','suppliers'=>'supplier',default=>$s->dimension};
        $values=$this->comparison($s,$dimension);$rows=$this->metricsRows($values,$this->names($dimension,$s->kind),$s->kind);
        $first=match($dimension){'category'=>'Categorie / subcategorie','supplier'=>'Furnizor','department'=>'Departament',default=>'Centru de cost'};
        $compare=$values['planComparable'];
        // Group the rest separately for every displayed series, preserving exact totals.
        $top=array_slice($rows,0,6);$rest=array_slice($rows,6);
        if($rest)$top[]=['name'=>'Altele','planned'=>self::sum(array_column($rest,'planned')),'actual'=>self::sum(array_column($rest,'actual'))];
        $chart=$compare?$this->comparisonChart(array_column($top,'name'),$top,$s->kind,true):[
            'type'=>'bar','categories'=>array_column($top,'name'),'series'=>[['name'=>'Realizat','data'=>array_column($top,'actual')]],'colors'=>[self::ACTUAL],'horizontal'=>true];
        return [...$this->comparableTable($rows,$first,$s->kind,$compare),'chart'=>$chart,
            'note'=>$compare?'Graficul afișează maximum 6 poziții și Altele; tabelul include toate pozițiile.':'Planul nu este definit pe furnizor sau stare document; raportul prezintă doar realizatul, fără abatere artificială.'];
    }
    private function varianceReport(ReportSelection $s): array {
        $values=$this->comparison($s,'category');
        $rows=$this->metricsRows($values,$this->categoryNames($s->kind),$s->kind);
        usort($rows,fn($a,$b)=>abs($b['difference'])<=>abs($a['difference'])?:strcmp($a['name'],$b['name']));
        $plan=self::sum(array_column($rows,'planned'));$actual=self::sum(array_column($rows,'actual'));
        $top=self::topSix($rows,'difference',true);$current=$plan;
        $steps=[['name'=>'Buget','from'=>0,'to'=>$plan,'delta'=>$plan,'color'=>self::PLAN]];
        foreach($top as $r){
            $next=MinorMoney::signedTotal($current+$r['difference']);
            $favorable=$s->kind==='income'?$r['difference']>=0:$r['difference']<=0;
            $steps[]=['name'=>$r['name'],'from'=>$current,'to'=>$next,'delta'=>$r['difference'],'color'=>$favorable?self::INCOME:self::OVER];
            $current=$next;
        }
        $steps[]=['name'=>'Realizat','from'=>0,'to'=>$actual,'delta'=>$actual,'color'=>self::ACTUAL];
        return [...$this->comparableTable($rows,'Contribuție categorie',$s->kind,true),'chart'=>['type'=>'waterfall','steps'=>$steps,'categories'=>array_column($steps,'name'),'series'=>[]],
            'note'=>'Fiecare treaptă este abaterea semnată a categoriei. Buget + toate contribuțiile = realizat. Verde favorabil, roșu nefavorabil.'];
    }
}
