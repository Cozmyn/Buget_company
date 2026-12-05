<?php
namespace App\Domain\Budget;

use App\Domain\Finance\{CompanyFinanceRules,StatisticalBasis};
use App\Models\{Company,BudgetYear,BudgetLine,BudgetMonthLock,Department,CostCenter,IncomeCategory,ExpenseCategory};
use App\Support\{CompanyContext,Period};
use Illuminate\Support\Facades\{DB,Gate};
use Illuminate\Validation\ValidationException;

/** Bounded, atomic transfers for both budget kinds and all company dimensions.
 * Preview is re-created under the same company lock as ordinary grid edits.
 */
final class CompanyBudgetTransfer
{
    public const HEADER=['tip','departament_id','centru_id','categorie_id','departament','centru','categorie','baza_tva','ian','feb','mar','apr','mai','iun','iul','aug','sep','oct','noi','dec'];
    private const MAX_CSV_ROWS=1000;
    private const MAX_YEAR_CELLS=12000;
    private const MAX_CHANGES=1200;
    private function fail(string $message): never {throw ValidationException::withMessages(['budget'=>$message]);}
    private function catalog(): array {
        return [
            'department'=>Department::orderBy('id')->get(['id','name','active'])->keyBy('id'),
            'center'=>CostCenter::orderBy('id')->get(['id','department_id','name','active'])->keyBy('id'),
            'income'=>IncomeCategory::orderBy('id')->get(['id','name','parent_id','active'])->keyBy('id'),
            'expense'=>ExpenseCategory::orderBy('id')->get(['id','name','parent_id','active'])->keyBy('id'),
        ];
    }
    private function active(array $catalog,string $kind,int $d,int $c,int $cat,bool $leaf=false): bool {
        $dept=$catalog['department']->get($d);$center=$catalog['center']->get($c);$category=$catalog[$kind]->get($cat);
        if(!$dept?->active||!$center?->active||(int)$center->department_id!==$d||!$category?->active)return false;
        if($category->parent_id&&!$catalog[$kind]->get($category->parent_id)?->active)return false;
        return !$leaf||!$catalog[$kind]->contains(fn($item)=>(int)$item->parent_id===$cat);
    }
    private function yearState(int $year): array {
        $record=BudgetYear::withTrashed()->where('year',$year)->first();
        if($record?->trashed())$this->fail('Anul '.$year.' este arhivat.');
        $rows=$record?BudgetLine::withTrashed()->where('budget_year_id',$record->id)->orderBy('id')->limit(self::MAX_YEAR_CELLS+1)->get():collect();
        if($rows->count()>self::MAX_YEAR_CELLS)$this->fail('Anul depășește capacitatea operațiunii consolidate. Folosește grilele pe centre de cost.');
        $groups=[];$current=[];
        foreach($rows as $r){
            $kind=$r->income_category_id!==null?'income':'expense';$cat=(int)$r->{$kind.'_category_id'};
            $key=implode(':',[$kind,$r->department_id,$r->cost_center_id,$cat]);
            if(!$r->trashed()){$groups[$key][(int)$r->month]=(int)$r->amount_minor;$current[$key.':'.$r->month]=(int)$r->amount_minor;}
        }
        $closed=$record?BudgetMonthLock::where('budget_year_id',$record->id)->where('closed',true)->orderBy('month')->pluck('month')->map(fn($m)=>(int)$m)->all():[];
        return ['id'=>$record?->id,'rows'=>$rows,'groups'=>$groups,'current'=>$current,'closed'=>$closed];
    }
    private function csvRows(string $content,array $catalog,string $basis): array {
        if(strlen($content)>1048576||!mb_check_encoding($content,'UTF-8'))$this->fail('CSV consolidat UTF-8, maximum 1 MB.');
        $f=fopen('php://temp','w+');fwrite($f,preg_replace('/^\xEF\xBB\xBF/','',$content));rewind($f);
        $result=[];$line=1;
        try{
            if(fgetcsv($f,0,';','"','')!==self::HEADER)$this->fail('Antet CSV consolidat invalid. Descarcă modelul companiei.');
            while(($v=fgetcsv($f,0,';','"',''))!==false){
                ++$line;if($v===[null])continue;
                if(count($result)>=self::MAX_CSV_ROWS||count($v)!==20||!in_array($v[0],['income','expense'],true)||!ctype_digit($v[1])||!ctype_digit($v[2])||!ctype_digit($v[3]))$this->fail('Linia '.$line.': structură invalidă sau limită depășită.');
                [$kind,$d,$c,$cat]=[$v[0],(int)$v[1],(int)$v[2],(int)$v[3]];
                if($v[7]!==$basis)$this->fail('Linia '.$line.': baza TVA diferă de baza companiei.');
                if(!$this->active($catalog,$kind,$d,$c,$cat,true))$this->fail('Linia '.$line.': dimensiuni inactive, categorie nefinală sau date din altă companie.');
                $key=implode(':',[$kind,$d,$c,$cat]);
                if(isset($result[$key]))$this->fail('Linia '.$line.': combinație duplicată.');
                $result[$key]=[];
                foreach(range(1,12) as $m){
                    // Blank is "leave unchanged"; explicit zero clears the cell.
                    if(trim((string)$v[7+$m])==='')continue;
                    $result[$key][$m]=BudgetAmounts::parse($v[7+$m]);
                }
            }
        }finally{fclose($f);}
        if(!$result)$this->fail('Fișierul nu conține rânduri.');
        return $result;
    }
    private function prepare(int $year,string $operation,?string $content): array {
        Gate::authorize('manage-budget');new Period($year);
        if(!in_array($operation,['copy','import'],true))$this->fail('Operațiune necunoscută.');
        $basis=app(StatisticalBasis::class)->mode();$catalog=$this->catalog();$target=$this->yearState($year);
        $source=null;$skippedInactive=0;$skippedClosed=0;
        if($operation==='copy'){
            if($year<=2000)$this->fail('Anul anterior nu este disponibil.');
            $source=$this->yearState($year-1);$input=$source['groups'];
            if(!$input)$this->fail('Anul anterior nu are linii bugetare.');
        }else $input=$this->csvRows($content??'',$catalog,$basis);
        $changes=[];$scopes=[];$totals=['income'=>0,'expense'=>0];
        foreach($input as $key=>$months){
            [$kind,$d,$c,$cat]=explode(':',$key);$d=(int)$d;$c=(int)$c;$cat=(int)$cat;
            if(!$this->active($catalog,$kind,$d,$c,$cat)){
                if($operation==='import')$this->fail('Dimensiuni nevalide în fișier.');
                $skippedInactive++;continue;
            }
            if($operation==='copy')$months=array_replace(array_fill(1,12,0),$months);
            foreach($months as $m=>$value){
                $old=$target['current'][$key.':'.$m]??0;
                if($old===$value)continue;
                if(in_array($m,$target['closed'],true)){
                    if($operation==='import')$this->fail('Importul modifică o lună închisă: '.$m.'. Nicio sumă nu a fost salvată.');
                    $skippedClosed++;continue;
                }
                if(count($changes)>=self::MAX_CHANGES)$this->fail('Peste '.self::MAX_CHANGES.' celule de modificat. Împarte importul sau folosește grilele pentru a proteja resursele.');
                $changes[]=['department_id'=>$d,'cost_center_id'=>$c,$kind.'_category_id'=>$cat,'month'=>$m,'amount_minor'=>$value];
                $scopes[$kind.':'.$d.':'.$c]=true;
                $totals[$kind]=\App\Support\MinorMoney::signedTotal($totals[$kind]+$value-$old);
            }
        }
        $token=hash('sha256',json_encode([app(CompanyContext::class)->requireId(),$year,$operation,$basis,$catalog,$target,$source,$content===null?null:hash('sha256',$content)],JSON_THROW_ON_ERROR));
        return ['token'=>$token,'changes'=>$changes,'cells'=>count($changes),'scopes'=>count($scopes),'skippedInactive'=>$skippedInactive,'skippedClosed'=>$skippedClosed,'delta'=>$totals];
    }
    public function preview(int $year,string $operation,?string $content=null): array {
        return DB::transaction(function()use($year,$operation,$content){$p=$this->prepare($year,$operation,$content);unset($p['changes']);return $p;});
    }
    public function apply(int $year,string $operation,?string $content,string $token): int {
        Gate::authorize('manage-budget');$company=app(CompanyContext::class)->requireId();
        return DB::transaction(function()use($year,$operation,$content,$token,$company){
            Company::whereKey($company)->lockForUpdate()->firstOrFail();
            Gate::authorize('manage-budget');app(CompanyFinanceRules::class)->forget($company);
            $p=$this->prepare($year,$operation,$content);
            if(!hash_equals($p['token'],$token))$this->fail('Planul, nomenclatoarele sau fișierul s-au modificat. Repetă previzualizarea.');
            if(!$p['changes'])return 0;
            $target=BudgetYear::firstOrCreate(['year'=>$year]);
            foreach($p['changes'] as $entry){
                $amount=$entry['amount_minor'];unset($entry['amount_minor']);
                $key=['budget_year_id'=>$target->id,...$entry];
                $line=BudgetLine::withTrashed()->where($key)->first();
                if($line){if($line->trashed())$line->restore();$line->update(['amount_minor'=>$amount]);}
                elseif($amount!==0)BudgetLine::create([...$key,'amount_minor'=>$amount]);
            }
            return $p['cells'];
        });
    }
    public function template(int $year): string {
        Gate::authorize('manage-budget');new Period($year);
        $catalog=$this->catalog();$target=$this->yearState($year);$basis=app(StatisticalBasis::class)->mode();
        $f=fopen('php://temp','w+');fwrite($f,"\xEF\xBB\xBF");fputcsv($f,self::HEADER,';','"','');$count=0;
        $safe=fn($s)=>preg_match('/\A[\p{Z}\x00-\x20]*[=+\-@]|\A[\t\r\n]/u',$s)?"'".$s:$s;
        try{
            foreach($catalog['center'] as $center)foreach(['expense','income'] as $kind)foreach($catalog[$kind] as $cat){
                $d=(int)$center->department_id;$c=(int)$center->id;$id=(int)$cat->id;
                if(!$this->active($catalog,$kind,$d,$c,$id,true))continue;
                if(++$count>self::MAX_CSV_ROWS)$this->fail('Modelul complet depășește 1.000 rânduri. Folosește antetul documentat și împarte fișierele pe centre.');
                $key=implode(':',[$kind,$d,$c,$id]);
                $row=[$kind,$d,$c,$id,$safe($catalog['department'][$d]->name),$safe($center->name),$safe($cat->name),$basis];
                foreach(range(1,12) as $m)$row[]=BudgetAmounts::input($target['current'][$key.':'.$m]??0);
                fputcsv($f,$row,';','"','');
            }
            rewind($f);return stream_get_contents($f);
        }finally{fclose($f);}
    }
}
