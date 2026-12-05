<?php
namespace App\Domain\Reports;

use App\Domain\Budget\BudgetComparison;
use App\Domain\Expenses\ExpenseLedger;
use App\Domain\Finance\StatisticalBasis;
use App\Domain\Income\{IncomeLedger,IncomeRecognition};
use App\Models\{Company,IncomeCategory,ExpenseCategory,Department,CostCenter,Customer,Supplier,BudgetLine};
use App\Support\{CompanyContext,MinorMoney,Period};
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ExportDataset
{
    // Reject oversized selections explicitly; never truncate an export silently.
    public const MAX_ROWS=3000;
    private int $rowLimit=self::MAX_ROWS;
    public const REGISTERS=['budget','income-register','expense-register','invoice-register'];
    private function columns(array $cols): array {return array_map(fn($label,$type)=>['label'=>$label,'type'=>$type],array_keys($cols),array_values($cols));}
    private function limited($query) {
        $rows=(clone $query)->limit($this->rowLimit+1)->get();
        if($rows->count()>$this->rowLimit)throw ValidationException::withMessages(['export'=>'Selecția depășește limita exportului. Restrânge perioada sau filtrele ori folosește CSV.']);
        return $rows;
    }
    private function id(?string $value,string $model): ?int {
        if($value===null||$value==='')return null;
        if(!ctype_digit($value)||!$model::whereKey((int)$value)->exists())throw ValidationException::withMessages(['filters'=>'Filtrul nu aparține companiei.']);
        return (int)$value;
    }
    private function validateRegister(string $type,array $filters): array {
        $filters=array_map(fn($v)=>$v===''?null:$v,$filters);
        $fields=Validator::make($filters,[
            'search'=>'nullable|string|max:100','source'=>'nullable|in:manual,invoice','customer'=>'nullable|integer|min:1','supplier'=>'nullable|integer|min:1',
            'category'=>'nullable|integer|min:1','department'=>'nullable|integer|min:1','center'=>'nullable|integer|min:1',
            'status'=>'nullable|string|max:24','recurring'=>'nullable|in:1','kind'=>'nullable|in:expense,income',
        ])->validate();
        $allowed=match($type){
            'budget'=>['kind','category','department','center'],
            'income-register'=>['search','source','customer','category','department','center','status','recurring'],
            default=>['search','supplier','category','department','center','status'],
        };
        $v=array_intersect_key($fields,array_flip($allowed));
        $model=$type==='income-register'||($type==='budget'&&($v['kind']??'expense')==='income')?IncomeCategory::class:ExpenseCategory::class;
        foreach(['category'=>$model,'department'=>Department::class,'center'=>CostCenter::class,'customer'=>Customer::class,'supplier'=>Supplier::class] as $key=>$m)
            if(isset($v[$key]))$v[$key]=$this->id((string)$v[$key],$m);
        app(BudgetComparison::class)->checkDimensions($v['department']??null,$v['center']??null);
        $statuses=$type==='income-register'?IncomeLedger::STATUSES:ExpenseLedger::STATUSES;
        if(isset($v['status'])&&!isset($statuses[$v['status']]))throw ValidationException::withMessages(['filters'=>'Stare de document invalidă.']);
        return $v;
    }
    private function registerContext(Period $p,string $type,array $filters): string {
        $context=[$p->month?sprintf('%02d.%04d',$p->month,$p->year):'Tot anul '.$p->year];
        $income=$type==='income-register'||($type==='budget'&&($filters['kind']??'expense')==='income');
        $models=['department'=>['Departament',Department::class],'center'=>['Centru',CostCenter::class],'category'=>['Categorie',$income?IncomeCategory::class:ExpenseCategory::class],'supplier'=>['Furnizor',Supplier::class],'customer'=>['Client',Customer::class]];
        foreach($models as $key=>[$label,$model])if(!empty($filters[$key]))$context[]=$label.': '.$model::findOrFail($filters[$key])->name;
        if(isset($filters['kind']))$context[]=$filters['kind']==='income'?'Venituri':'Cheltuieli';
        if(isset($filters['search']))$context[]='Căutare: '.$filters['search'];
        if(isset($filters['source']))$context[]='Tip: '.($filters['source']==='manual'?'Manual':'Factură');
        if(isset($filters['status']))$context[]='Stare: '.(($income?IncomeLedger::STATUSES:ExpenseLedger::STATUSES)[$filters['status']]??$filters['status']);
        if(!empty($filters['recurring']))$context[]='Recurente lunar';
        return implode(' · ',$context).' · '.app(StatisticalBasis::class)->label();
    }
    public function build(string $report,Period $period,array $filters,string $sort='date',string $direction='desc',?int $rowLimit=null): array {
        $this->rowLimit=min(self::MAX_ROWS,max(1,$rowLimit??self::MAX_ROWS));
        $company=Company::findOrFail(app(CompanyContext::class)->requireId());
        if(isset(ReportSelection::REPORTS[$report])){
            $s=ReportSelection::from($report,$period,$filters);$engine=app(ReportEngine::class);$data=$engine->build($s);
            if(count($data['rows'])>$this->rowLimit)throw ValidationException::withMessages(['export'=>'Restrânge filtrele: prea multe poziții pentru un export.']);
            $sections=[['title'=>'Sinteză','columns'=>$data['columns'],'rows'=>$data['rows'],'total'=>$data['total']]];
            if($data['documentTable']){
                $rows=$this->limited($engine->documentQuery($s))->map($engine->documentMapper())->all();
                $total=array_fill(0,count($data['documentTable']['columns']),null);$total[0]='TOTAL';$total[count($total)-1]=ReportEngine::sum(array_column($rows,count($total)-1));
                $sections[]=['title'=>'Documente și alocări','columns'=>$data['documentTable']['columns'],'rows'=>$rows,'total'=>$total];
            }
            return ['company'=>$company->name,'title'=>$data['title'],'context'=>$data['context'],'note'=>$data['note'],'sections'=>$sections];
        }
        abort_unless(in_array($report,self::REGISTERS,true),404);
        $v=$this->validateRegister($report,$filters);
        $data=match($report){
            'budget'=>$this->budget($period,$v),
            'income-register'=>$this->income($period,$v,$sort,$direction),
            default=>$this->expense($period,$v,$report==='invoice-register',$sort,$direction),
        };
        return [...$data,'company'=>$company->name,'context'=>$this->registerContext($period,$report,$v)];
    }
    private function budget(Period $period,array $filters): array {
        $kind=$filters['kind']??'expense';$column='budget_lines.'.$kind.'_category_id';
        $query=BudgetLine::query()->join('budget_years',fn($j)=>$j->on('budget_years.id','=','budget_lines.budget_year_id')->on('budget_years.company_id','=','budget_lines.company_id'))
            ->whereNull('budget_years.deleted_at')->where('budget_years.year',$period->year)->whereIn('budget_lines.month',$period->months())->whereNotNull($column)
            ->when(!empty($filters['category']),fn($q)=>$q->where($column,$filters['category']))
            ->when(!empty($filters['department']),fn($q)=>$q->where('budget_lines.department_id',$filters['department']))
            ->when(!empty($filters['center']),fn($q)=>$q->where('budget_lines.cost_center_id',$filters['center']))
            ->selectRaw("$column as category_id,budget_lines.department_id,budget_lines.cost_center_id,budget_lines.month,budget_lines.amount_minor")->orderBy('budget_lines.department_id')->orderBy('budget_lines.cost_center_id')->orderBy($column)->orderBy('budget_lines.month');
        $names=app(ReportEngine::class);$cats=$names->names('category',$kind);$deps=$names->names('department');$centers=$names->names('center');$group=[];
        foreach($this->limited($query) as $r){
            $key=$r->department_id.':'.$r->cost_center_id.':'.$r->category_id;
            $group[$key]??=['name'=>[$deps[$r->department_id]??'—',$centers[$r->cost_center_id]??'—',$cats[$r->category_id]??'—'],'months'=>array_fill_keys($period->months(),0)];
            $group[$key]['months'][(int)$r->month]=MinorMoney::total($r->amount_minor);
        }
        $columns=['Departament'=>'text','Centru de cost'=>'text','Categorie'=>'text'];
        foreach($period->months() as $m)$columns[ReportEngine::MONTHS[$m-1]]='money';
        $columns['Total']='money';
        $rows=[];foreach($group as $row)$rows[]=[...$row['name'],...array_values($row['months']),ReportEngine::sum(array_values($row['months']))];
        $total=['TOTAL',null,null];for($i=3;$i<count($columns);$i++)$total[]=ReportEngine::sum(array_column($rows,$i));
        return ['title'=>'Buget planificat — '.($kind==='income'?'Venituri':'Cheltuieli'),'note'=>'Planul salvat, fără modificări din draftul nesalvat. Valorile sunt în baza statistică a companiei.',
            'sections'=>[['title'=>'Plan','columns'=>$this->columns($columns),'rows'=>$rows,'total'=>$total]]];
    }
    private function income(Period $period,array $filters,string $sort,string $direction): array {
        $query=app(IncomeLedger::class)->query($period,$filters);
        $columns=['date'=>'date','partner'=>'partner','number'=>'invoice_number','description'=>'description','amount'=>'amount_minor','status'=>'status'];
        $query->orderBy($columns[$sort]??'date',$direction==='asc'?'asc':'desc')->orderByDesc('incomes.id');
        $names=app(ReportEngine::class);$cats=$names->names('category','income');$deps=$names->names('department');$centers=$names->names('center');
        $basis=app(StatisticalBasis::class);$recognition=app(IncomeRecognition::class)->dateColumn();$rows=[];
        foreach($this->limited($query) as $r){
            $sign=$r->document_type==='storno'?-1:1;
            $actual=in_array($r->status,IncomeRecognition::REALIZED_STATUSES,true)&&$r->{$recognition}?$sign*$basis->amount($r->amount_minor,$r->tax_minor):0;
            $rows[]=[$r->date->format('d.m.Y'),$r->received_date?->format('d.m.Y'),$r->source==='invoice'?'Factură':'Manual',$r->invoice_number,$r->partner,$r->description,
                $cats[$r->income_category_id]??'—',$deps[$r->department_id]??'—',$centers[$r->cost_center_id]??'—',($sign<0?'Storno · ':'').(IncomeLedger::STATUSES[$r->status]??$r->status),$r->recurring_monthly?'Da':'Nu',
                $sign*$r->amount_minor,$sign*$r->tax_minor,$sign*($r->amount_minor-$r->tax_minor),$actual];
        }
        $total=array_fill(0,15,null);$total[0]='TOTAL realizat';$total[14]=ReportEngine::sum(array_column($rows,14));
        return ['title'=>'Registru venituri','note'=>'Documentele din selecție, inclusiv draft/anulat dacă sunt filtrate. Realizatul respectă statusul, data de recunoaștere și TVA.',
            'sections'=>[['title'=>'Venituri','columns'=>$this->columns(['Dată document'=>'text','Dată încasare'=>'text','Tip'=>'text','Nr. factură'=>'text','Client'=>'text','Descriere'=>'text','Categorie'=>'text','Departament'=>'text','Centru'=>'text','Stare'=>'text','Recurent'=>'text','Brut RON'=>'money','TVA RON'=>'money','Net RON'=>'money','Realizat RON'=>'money']),'rows'=>$rows,'total'=>$total]]];
    }
    private function expense(Period $period,array $filters,bool $invoice,string $sort,string $direction): array {
        $query=app(ExpenseLedger::class)->query($period,$invoice?'invoices':'manual',$filters);
        $columns=['date'=>$invoice?'invoice_date':'date','partner'=>'partner','number'=>$invoice?'number':'description','total'=>$invoice?'allocated_minor':'amount_minor','paid'=>$invoice?'paid_minor':'tax_minor','status'=>'status'];
        $query->orderBy($columns[$sort]??$columns['date'],$direction==='asc'?'asc':'desc')->orderByDesc($invoice?'invoices.id':'expenses.id');
        $names=app(ReportEngine::class);$cats=$names->names('category');$deps=$names->names('department');$centers=$names->names('center');$basis=app(StatisticalBasis::class);$rows=[];
        foreach($this->limited($query) as $r){
            $sign=$r->document_type==='storno'?-1:1;$status=($sign<0?'Storno · ':'').(ExpenseLedger::STATUSES[$r->status]??$r->status);
            if($invoice){
                $paid=MinorMoney::total($r->paid_minor);$credit=MinorMoney::total($r->credited_minor);
                $remaining=$sign<0||in_array($r->status,['draft','cancelled'],true)?0:max(0,$r->total_minor-$credit-$paid);
                $rows[]=[$r->invoice_date->format('d.m.Y'),$r->due_date?->format('d.m.Y'),$r->partner,$r->number,$status,$r->currency,$sign*$r->subtotal_minor,$sign*$r->tax_minor,$sign*$r->total_minor,$paid,$credit,$remaining,$sign*MinorMoney::total($r->allocated_minor)];
            }else{
                $rows[]=[$r->date->format('d.m.Y'),sprintf('%02d.%04d',$r->month,$r->year),$r->partner,$r->description,$cats[$r->expense_category_id]??'—',$deps[$r->department_id]??'—',$centers[$r->cost_center_id]??'—',$status,
                    $sign*$r->amount_minor,$sign*$r->tax_minor,$sign*($r->amount_minor-$r->tax_minor),$r->status==='finalized'?$sign*$basis->amount($r->amount_minor,$r->tax_minor):0];
            }
        }
        $total=null;if(!$invoice){$total=array_fill(0,12,null);$total[0]='TOTAL realizat';$total[11]=ReportEngine::sum(array_column($rows,11));}
        $cols=$invoice?['Data'=>'text','Scadență'=>'text','Furnizor'=>'text','Nr. factură'=>'text','Stare'=>'text','Monedă'=>'text','Subtotal (monedă)'=>'minor','TVA (monedă)'=>'minor','Brut (monedă)'=>'minor','Plătit (monedă)'=>'minor','Stornat (monedă)'=>'minor','Rest (monedă)'=>'minor','Brut total RON'=>'money']:
            ['Data'=>'text','Lună alocare'=>'text','Furnizor'=>'text','Descriere'=>'text','Categorie'=>'text','Departament'=>'text','Centru'=>'text','Stare'=>'text','Brut RON'=>'money','TVA RON'=>'money','Net RON'=>'money','Realizat RON'=>'money'];
        return ['title'=>$invoice?'Registru facturi de cumpărare':'Registru cheltuieli manuale',
            'note'=>$invoice?'Valorile reprezintă documente integrale din selecție. Sumele în valute diferite nu se adună. Pentru realizat pe alocări, folosește raportul Cheltuieli pe furnizori.':'Realizatul include numai documentele finalizate și respectă baza TVA a companiei.',
            'sections'=>[['title'=>$invoice?'Facturi':'Cheltuieli','columns'=>$this->columns($cols),'rows'=>$rows,'total'=>$total]]];
    }
}
