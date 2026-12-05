<?php
namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Domain\Budget\{CompanyBudgetTransfer,BudgetPlan};
use App\Models\{Department,CostCenter,IncomeCategory,ExpenseCategory,BudgetLine,BudgetYear,User};
use App\Support\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class CompanyBudgetTransferTest extends TestCase
{
    use RefreshDatabase;
    private function admin(string $email='transfer@example.test'): User {
        $u=app(CreateNewUser::class)->create(['name'=>'Test','company_name'=>$email,'statistical_basis'=>'gross','email'=>$email,'password'=>'Test-Local-2026!','password_confirmation'=>'Test-Local-2026!']);$this->actingAs($u);return $u;
    }
    private function dims(string $label,string $kind): array {
        $d=Department::create(['name'=>$label]);$c=CostCenter::create(['name'=>'Centru '.$label,'department_id'=>$d->id]);
        $model=$kind==='expense'?ExpenseCategory::class:IncomeCategory::class;
        $cat=$model::where('name',$kind==='expense'?'Chirie birou':'Vânzări servicii')->firstOrFail();
        return ['department_id'=>$d->id,'cost_center_id'=>$c->id,$kind.'_category_id'=>$cat->id];
    }
    private function line(array $dims,int $year,int $month,int $amount): BudgetLine {
        return BudgetLine::create([...$dims,'budget_year_id'=>BudgetYear::firstOrCreate(['year'=>$year])->id,'month'=>$month,'amount_minor'=>$amount]);
    }
    private function invalid(callable $fn): void {try{$fn();$this->fail('Operațiune nevalidă acceptată.');}catch(ValidationException $e){$this->assertNotEmpty($e->errors());}}
    private function csv(array ...$rows): string {
        $f=fopen('php://temp','w+');fputcsv($f,CompanyBudgetTransfer::HEADER,';','"','');
        foreach($rows as $row)fputcsv($f,$row,';','"','');
        rewind($f);$out=stream_get_contents($f);fclose($f);return $out;
    }
    private function row(string $kind,array $dims,array $months,string $basis='gross'): array {
        return [$kind,$dims['department_id'],$dims['cost_center_id'],$dims[$kind.'_category_id'],'D','C','Categorie',$basis,...array_values(array_replace(array_fill(1,12,''),$months))];
    }
    public function test_copy_entire_company_preserves_closed_and_target_only_and_rejects_stale_preview(): void {
        $this->admin();$a=$this->dims('A','expense');$b=$this->dims('B','income');$inactive=$this->dims('Inactive','expense');$extra=$this->dims('Extra','expense');
        $this->line($a,2025,1,10000);$this->line($a,2025,2,20000);$this->line($b,2025,2,30000);$this->line($inactive,2025,2,40000);
        Department::findOrFail($inactive['department_id'])->update(['active'=>false]);
        $keep=$this->line($a,2026,1,12345);$targetOnly=$this->line($extra,2026,2,777);
        app(BudgetPlan::class)->closeMonth(2026,1,true);
        $service=app(CompanyBudgetTransfer::class);
        $p=$service->preview(2026,'copy');
        $this->assertSame(2,$p['cells']);$this->assertSame(1,$p['skippedClosed']);$this->assertSame(1,$p['skippedInactive']);
        $this->assertSame(2,BudgetLine::where('budget_year_id',BudgetYear::where('year',2026)->value('id'))->count());
        $changed=$this->line($b,2026,3,111);
        $this->invalid(fn()=>$service->apply(2026,'copy',null,$p['token']));
        $p=$service->preview(2026,'copy');$this->assertSame(3,$p['cells']);
        $this->assertSame(3,$service->apply(2026,'copy',null,$p['token']));
        $this->assertSame(12345,$keep->fresh()->amount_minor);$this->assertSame(777,$targetOnly->fresh()->amount_minor);
        $this->assertSame(0,$changed->fresh()->amount_minor);
        $this->assertSame(0,$service->preview(2026,'copy')['cells']);
        $this->assertDatabaseHas('audit_logs',['entity'=>'budget_lines','field'=>'amount_minor','new_value'=>'30000']);
    }
    public function test_csv_atomic_validation_duplicate_foreign_basis_closed_and_blank_vs_zero(): void {
        $owner=$this->admin();$a=$this->dims('A','expense');$b=$this->dims('B','income');
        $existing=$this->line($a,2026,1,12345);$clear=$this->line($a,2026,2,20000);
        app(BudgetPlan::class)->closeMonth(2026,1,true);
        $service=app(CompanyBudgetTransfer::class);
        $r=$this->row('expense',$a,[2=>'0',3=>'12,34']);$i=$this->row('income',$b,[2=>'99,99']);
        $this->admin('foreign-transfer@example.test');$foreign=$this->dims('Foreign','expense');$this->actingAs($owner);
        foreach([
            $this->csv($r,$r),
            $this->csv($r,$this->row('expense',$foreign,[3=>'1'])),
            $this->csv($r,$this->row('income',$b,[3=>'1'],'net')),
            $this->csv($r,$this->row('income',$b,[1=>'1'])),
            $this->csv($r,$this->row('income',$b,[3=>'-1'])),
        ] as $csv)$this->invalid(fn()=>$service->preview(2026,'import',$csv));
        $this->assertSame(20000,$clear->fresh()->amount_minor);
        $csv=$this->csv($r,$i);$p=$service->preview(2026,'import',$csv);
        $this->assertSame(3,$p['cells']);$this->assertSame(3,$service->apply(2026,'import',$csv,$p['token']));
        $this->assertSame(12345,$existing->fresh()->amount_minor);$this->assertSame(0,$clear->fresh()->amount_minor);
        $this->assertSame(0,$service->preview(2026,'import',$csv)['cells']);
        $template=$service->template(2026);
        $this->assertStringStartsWith("\xEF\xBB\xBF".implode(';',CompanyBudgetTransfer::HEADER),$template);
        $this->assertStringContainsString('12,34',$template);
    }
    public function test_livewire_company_preview_requires_confirmation_then_applies_both_kinds(): void {
        $this->withoutVite();$this->admin();$a=$this->dims('A','expense');$b=$this->dims('B','income');
        $year=now()->year;
        $this->line($a,$year-1,2,10000);$this->line($b,$year-1,2,20000);
        $ui=\Livewire\Livewire::test(\App\Livewire\Pages\BudgetGrid::class)->call('openTransfer')->call('applyTransfer')->assertHasErrors(['budget']);
        $ui->call('previewTransfer')->assertHasNoErrors()->assertSee('Previzualizare, fără salvare')->assertSet('transferPreview.cells',2);
        $this->assertFalse(BudgetYear::where('year',$year)->exists());
        $ui->call('applyTransfer')->assertHasNoErrors()->assertSet('transferOpen',false);
        $this->assertSame(30000,(int)BudgetLine::where('budget_year_id',BudgetYear::where('year',$year)->value('id'))->sum('amount_minor'));
    }
}
