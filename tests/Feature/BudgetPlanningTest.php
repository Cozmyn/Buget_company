<?php
namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Domain\Budget\{BudgetAmounts,BudgetComparison,BudgetCsv,BudgetPlan,BudgetScope};
use App\Domain\Company\CompanyAdministration;
use App\Livewire\Pages\BudgetGrid;
use App\Models\{AuditLog,BudgetLine,BudgetYear,BudgetMonthLock,Department,CostCenter,ExpenseCategory,IncomeCategory,Income,Invoice,InvoiceLine,InvoiceLineAllocation,Company,User};
use App\Support\{CompanyContext,Period};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

final class BudgetPlanningTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void {parent::setUp();$this->travelTo(\Illuminate\Support\Carbon::parse('2026-06-15 12:00:00'));}
    private function admin(string $email='admin@example.test'): User {
        $u=app(CreateNewUser::class)->create(['name'=>'Admin','company_name'=>$email,'statistical_basis'=>'gross','email'=>$email,'password'=>'Test-Local-2026!','password_confirmation'=>'Test-Local-2026!']);
        $this->actingAs($u);
        return $u;
    }
    private function scope(int $year=2026,string $kind='expense'): BudgetScope {
        $department=Department::create(['name'=>'Administrativ']);
        $center=CostCenter::create(['name'=>'Sediu','department_id'=>$department->id]);
        return new BudgetScope($year,$kind,$department->id,$center->id);
    }
    private function key(string $name='Chirie birou',string $kind='expense'): string {
        $model=$kind==='expense'?ExpenseCategory::class:IncomeCategory::class;
        return 'c'.$model::where('name',$name)->firstOrFail()->id;
    }
    private function fails(callable $fn): void {
        try {$fn();$this->fail('Operațiunea invalidă a fost acceptată.');}
        catch(ValidationException $e){$this->assertNotEmpty($e->errors());}
    }
    public function test_save_creates_exact_rows_updates_without_duplicates_and_audits(): void {
        $this->admin(); $scope=$this->scope(); $plan=app(BudgetPlan::class); $key=$this->key();
        $s=$plan->snapshot($scope);
        $this->assertSame(2,$plan->save($scope,$s['revision'],[$key=>[1=>'1250,50',2=>'0.005']]));
        $this->assertSame(125050,BudgetLine::where('month',1)->value('amount_minor'));
        $this->assertSame(1,BudgetLine::where('month',2)->value('amount_minor'));
        $s=$plan->snapshot($scope);
        $this->assertSame(1,$plan->save($scope,$s['revision'],[$key=>[1=>'1500,00']]));
        $this->assertSame(2,BudgetLine::count());
        $this->assertDatabaseHas('audit_logs',['entity'=>'budget_lines','field'=>'amount_minor','old_value'=>'125050','new_value'=>'150000']);
        $line=BudgetLine::where('month',1)->firstOrFail(); $id=$line->id; $line->delete();
        $s=$plan->snapshot($scope);
        $plan->save($scope,$s['revision'],[$key=>[1=>'100,00']]);
        $this->assertSame($id,BudgetLine::where('month',1)->value('id'));
        $this->assertSame(2,BudgetLine::withTrashed()->count());
    }
    public function test_stale_snapshot_and_invalid_cells_cannot_overwrite_saved_plan(): void {
        $this->admin(); $scope=$this->scope(); $plan=app(BudgetPlan::class); $key=$this->key();
        $old=$plan->snapshot($scope);
        $plan->save($scope,$old['revision'],[$key=>[1=>'100,00']]);
        $this->fails(fn()=>$plan->save($scope,$old['revision'],[$key=>[1=>'200,00']]));
        $new=$plan->snapshot($scope);
        $this->fails(fn()=>$plan->save($scope,$new['revision'],[$key=>[1=>'200,00',2=>'-1']]));
        $this->fails(fn()=>$plan->save($scope,$new['revision'],['c999999'=>[1=>'100']]));
        $this->fails(fn()=>$plan->save($scope,$new['revision'],[$key=>[13=>'100']]));
        $this->assertSame(10000,BudgetLine::where('month',1)->value('amount_minor'));
        $this->assertSame(1,BudgetLine::count());
    }
    public function test_closure_applies_to_all_centers_and_kinds_and_preserves_fixed_amounts(): void {
        $this->admin();$scope=$this->scope();$plan=app(BudgetPlan::class);$key=$this->key();
        $s=$plan->snapshot($scope);$plan->save($scope,$s['revision'],[$key=>[1=>'100,00']]);
        $plan->closeMonth(2026,1,true);
        $s=$plan->snapshot($scope);$this->assertSame([1],$s['closed']);
        $this->fails(fn()=>$plan->save($scope,$s['revision'],[$key=>[1=>'101,00']]));
        $other=CostCenter::create(['name'=>'Alt centru','department_id'=>$scope->departmentId]);
        $incomeScope=new BudgetScope(2026,'income',$scope->departmentId,$other->id);
        $i=$plan->snapshot($incomeScope);
        $this->fails(fn()=>$plan->save($incomeScope,$i['revision'],[$this->key('Vânzări servicii','income')=>[1=>'100']]));
        $spread=BudgetAmounts::spread(100003,[1=>10000]);
        $this->assertSame(100003,array_sum($spread));$this->assertSame(10000,$spread[1]);
        $this->assertLessThanOrEqual(1,max(array_slice($spread,1))-min(array_slice($spread,1)));
        $plan->closeMonth(2026,1,false);
        $s=$plan->snapshot($scope);$plan->save($scope,$s['revision'],[$key=>[1=>'101,00']]);
        $this->assertSame(10100,BudgetLine::where('month',1)->value('amount_minor'));
        $this->assertDatabaseHas('audit_logs',['entity'=>'budget_month_locks','field'=>'closed','new_value'=>'0']);
    }
    public function test_all_months_closed_reject_distribution_even_for_same_total(): void {
        $this->admin();$scope=$this->scope();$plan=app(BudgetPlan::class);$key=$this->key();
        $s=$plan->snapshot($scope);
        $plan->save($scope,$s['revision'],[$key=>[1=>'100,00']]);
        foreach(range(1,12) as $month) $plan->closeMonth(2026,$month,true);
        $s=$plan->snapshot($scope);
        $this->assertSame(range(1,12),$s['closed']);
        $fixed=array_fill(1,12,0);$fixed[1]=10000;
        $this->fails(fn()=>BudgetAmounts::spread(10000,$fixed));
        $this->fails(fn()=>BudgetAmounts::spread(10001,$fixed));
        $this->assertSame(10000,(int)BudgetLine::sum('amount_minor'));
    }
    public function test_copy_previous_and_csv_change_only_draft_then_save(): void {
        $this->admin();$scope=$this->scope();$plan=app(BudgetPlan::class);$key=$this->key();
        $prev=new BudgetScope(2025,'expense',$scope->departmentId,$scope->centerId);
        $s=$plan->snapshot($prev);$plan->save($prev,$s['revision'],[$key=>[1=>'500,00',2=>'600,00']]);
        $plan->closeMonth(2026,2,true);
        $s=$plan->snapshot($scope);
        $draft=$plan->previous($scope,$s['revision'],$s['cells']);
        $this->assertSame('500,00',$draft[$key][1]);$this->assertSame('',$draft[$key][2]);
        $this->assertSame(2,BudgetLine::count());
        $csv=app(BudgetCsv::class);
        $content=implode(';',BudgetCsv::HEADER)."\n".substr($key,1).";Chirie;700,25;;;;;;;;;;;\n";
        $draft=$csv->import($content,$s,$draft);
        $this->assertSame('700,25',$draft[$key][1]);
        $this->assertSame(2,BudgetLine::count());
        $this->fails(fn()=>$csv->import($content.substr($key,1).";Chirie;700,25;;;;;;;;;;;\n",$s,$draft));
        $this->fails(fn()=>$csv->import(implode(';',BudgetCsv::HEADER)."\n999999;Străin;100;;;;;;;;;;;\n",$s,$draft));
        $this->fails(fn()=>$csv->import(implode(';',BudgetCsv::HEADER)."\n".substr($key,1).";Chirie;100;200;;;;;;;;;;\n",$s,$draft));
        $plan->save($scope,$s['revision'],$draft);
        $this->assertSame(3,BudgetLine::count());
        $this->assertSame(70025,BudgetLine::where('budget_year_id',BudgetYear::where('year',2026)->value('id'))->value('amount_minor'));
    }
    public function test_regular_user_and_foreign_scope_cannot_modify_budget(): void {
        $a=$this->admin();$scope=$this->scope();$plan=app(BudgetPlan::class);$key=$this->key();
        $s=$plan->snapshot($scope);
        $this->admin('b@example.test');
        $this->fails(fn()=>$plan->save($scope,$s['revision'],[$key=>[1=>'100']]));
        $this->assertSame(0,BudgetLine::count());
        $this->actingAs($a);
        app(CompanyAdministration::class)->saveMember(null,['name'=>'User','email'=>'member@example.test','role'=>'user','password'=>'Test-Local-2026!','password_confirmation'=>'Test-Local-2026!']);
        $member=User::where('email','member@example.test')->firstOrFail();$this->actingAs($member);
        $this->withoutVite();
        Livewire::test(BudgetGrid::class)->assertSet('mode','compare')->call('setMode','edit')->assertForbidden();
        $this->expectException(AuthorizationException::class);
        $plan->save($scope,$s['revision'],[$key=>[1=>'100']]);
    }
    public function test_comparison_and_invoice_details_match_filtered_allocation_and_storno(): void {
        $this->admin();$scope=$this->scope();$plan=app(BudgetPlan::class);$key=$this->key();
        $s=$plan->snapshot($scope);$plan->save($scope,$s['revision'],[$key=>[1=>'1000,00']]);
        $dims=['department_id'=>$scope->departmentId,'cost_center_id'=>$scope->centerId,'expense_category_id'=>(int)substr($key,1)];
        foreach([['normal',120000],['storno',30000]] as [$type,$amount]){
            $invoice=Invoice::factory()->create(['document_type'=>$type,'subtotal_minor'=>$amount,'total_minor'=>$amount]);
            $line=InvoiceLine::factory()->create([...$dims,'invoice_id'=>$invoice->id,'unit_price_minor'=>$amount,'subtotal_minor'=>$amount,'total_minor'=>$amount]);
            InvoiceLineAllocation::factory()->create(['invoice_line_id'=>$line->id,'year'=>2026,'month'=>1,'amount_minor'=>$amount]);
        }
        $query=app(BudgetComparison::class);
        $result=$query->forPeriod(new Period(2026,1),'expense',$scope->departmentId,$scope->centerId);
        $this->assertSame(100000,$result['total']['planned']);$this->assertSame(90000,$result['total']['actual']);
        $this->assertSame(-10000,$result['total']['difference']);$this->assertSame('warning',$result['total']['status']);
        $details=$query->details(new Period(2026,1),'expense',(int)substr($key,1),$scope->departmentId,$scope->centerId);
        $this->assertSame(2,$details['items']->total());
        $this->assertSame(90000,array_sum(array_map(fn($i)=>(int)$i->amount,$details['items']->items())));
    }
    public function test_income_comparison_uses_recognition_and_signed_values(): void {
        $this->admin();$scope=$this->scope(2026,'income');$plan=app(BudgetPlan::class);$key=$this->key('Vânzări servicii','income');
        $s=$plan->snapshot($scope);$plan->save($scope,$s['revision'],[$key=>[1=>'1000,00']]);
        $dims=['department_id'=>$scope->departmentId,'cost_center_id'=>$scope->centerId,'income_category_id'=>(int)substr($key,1)];
        Income::factory()->create([...$dims,'date'=>'2025-12-30','received_date'=>'2026-01-03','amount_minor'=>120000]);
        Income::factory()->create([...$dims,'document_type'=>'storno','date'=>'2025-12-31','received_date'=>'2026-01-04','amount_minor'=>10000]);
        Income::factory()->create([...$dims,'date'=>'2026-01-01','received_date'=>null,'amount_minor'=>99999,'status'=>'draft']);
        $q=app(BudgetComparison::class);
        $this->assertSame(0,$q->forPeriod(new Period(2026,1),'income')['total']['actual']);
        Company::findOrFail(app(CompanyContext::class)->requireId())->update(['income_recognition'=>'received_date']);
        $r=$q->forPeriod(new Period(2026,1),'income');
        $this->assertSame(110000,$r['total']['actual']);$this->assertSame('achieved',$r['total']['status']);
    }
    public function test_livewire_grid_edits_distribution_and_csv_are_explicitly_saved(): void {
        $this->withoutVite();$this->admin();$scope=$this->scope(now()->year);$key=$this->key();
        $grid=Livewire::test(BudgetGrid::class)->assertSet('mode','edit')->assertSet('centerId',$scope->centerId);
        $grid->set('cells.'.$key.'.1','100,01')->call('save')->assertHasNoErrors();
        $this->assertSame(10001,BudgetLine::where('month',1)->value('amount_minor'));
        $grid->call('openDistribution')->set('distributionCategory',$key)->set('annualAmount','1200,01')->call('distribute')->assertHasNoErrors();
        $this->assertSame(1,BudgetLine::count());
        $grid->call('save')->assertHasNoErrors();
        $this->assertSame(120001,(int)BudgetLine::sum('amount_minor'));
        $grid->call('openImport')->set('csvFile',UploadedFile::fake()->createWithContent('budget.csv',implode(';',BudgetCsv::HEADER)."\n".substr($key,1).";Chirie;100;;;;;;;;;;;\n"))
            ->call('importCsv')->assertHasNoErrors();
        $this->assertSame(120001,(int)BudgetLine::sum('amount_minor'));
        $grid->call('save')->assertHasNoErrors()->call('setMode','compare')->assertSet('mode','compare')->assertSee('Plan vs Realizat');
        $this->assertSame(10000,(int)BudgetLine::sum('amount_minor'));
    }
    public function test_change_of_statistical_basis_invalidates_old_budget_draft(): void {
        $this->admin();$scope=$this->scope();$plan=app(BudgetPlan::class);$key=$this->key();
        $old=$plan->snapshot($scope);
        Company::findOrFail(app(CompanyContext::class)->requireId())->update(['statistical_basis'=>'net']);
        $this->fails(fn()=>$plan->save($scope,$old['revision'],[$key=>[1=>'100']]));
        $this->assertSame(0,BudgetLine::count());
    }
}
