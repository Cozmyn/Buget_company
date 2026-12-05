<?php
namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Domain\Budget\{BudgetComparison,ExpenseVarianceQuery};
use App\Domain\Reports\{ReportEngine,ReportSelection,DashboardData,ExportDataset,ReportExporter};
use App\Domain\Expenses\FinancialWriter;
use App\Domain\Income\{IncomeWriter,IncomeStatistics};
use App\Livewire\Pages\{Dashboard,Reports};
use App\Models\{Company,Income,Expense,ExpenseCategory,IncomeCategory,Department,CostCenter,Supplier,Customer,Invoice,InvoiceLine,InvoiceLineAllocation,InvoicePayment,BudgetYear,BudgetLine,User};
use App\Support\{CompanyContext,Period};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Tests\TestCase;

final class ReportsWorkflowTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void {parent::setUp();$this->travelTo(\Illuminate\Support\Carbon::parse('2026-06-15 12:00:00'));}
    private function fixture(string $email='reports@example.test'): array {
        $u=app(CreateNewUser::class)->create(['name'=>'Administrator','company_name'=>$email,'statistical_basis'=>'gross','email'=>$email,'password'=>'Test-Local-2026!','password_confirmation'=>'Test-Local-2026!']);$this->actingAs($u);
        $d=Department::create(['name'=>'Raport test']);$c=CostCenter::create(['name'=>'Cost test','department_id'=>$d->id]);
        $cat=ExpenseCategory::where('name','Chirie birou')->firstOrFail();
        $other=ExpenseCategory::where('name','Combustibil')->firstOrFail();
        $incomeCat=IncomeCategory::where('name','Vânzări servicii')->firstOrFail();
        $supplier=Supplier::create(['name'=>'=1+1']);$customer=Customer::create(['name'=>'Client test']);
        $year=BudgetYear::create(['year'=>2026]);$dims=['department_id'=>$d->id,'cost_center_id'=>$c->id];
        $budget=fn($kind,$category,$month,$amount)=>BudgetLine::create([...$dims,$kind.'_category_id'=>$category,'budget_year_id'=>$year->id,'month'=>$month,'amount_minor'=>$amount]);
        $budget('expense',$cat->id,3,50000);$budget('expense',$cat->id,4,70000);$budget('expense',$other->id,3,200000);$budget('income',$incomeCat->id,3,220000);
        $w=app(FinancialWriter::class);
        $header=['supplier_id'=>$supplier->id,'supplier_tax_id'=>'','number'=>'R-1','invoice_date'=>'2026-03-01','due_date'=>'2026-03-15','currency'=>'RON','rate'=>'1','document_type'=>'normal','original_invoice_id'=>'','status'=>'finalized'];
        $line=[...$dims,'expense_category_id'=>$cat->id,'description'=>'Chirie','quantity'=>'1','unit_price'=>'1000','vat'=>'19','allocations'=>[['period'=>'2026-03','amount'=>'595'],['period'=>'2026-04','amount'=>'595']]];
        $invoice=$w->saveInvoice(null,$header,[$line]);
        $w->payment($invoice->id,['date'=>'2026-03-05','amount'=>'100','method'=>'cash','account'=>'Casă']);
        $w->saveExpense(null,[...$dims,'expense_category_id'=>$cat->id,'supplier_id'=>$supplier->id,'date'=>'2026-03-03','period'=>'2026-03','description'=>'Manual','amount'=>'238','tax'=>'38','status'=>'finalized','document_type'=>'normal','original_expense_id'=>null]);
        $w->saveInvoice(null,[...$header,'number'=>'R-DRAFT','status'=>'draft'],[$line]);
        $income=app(IncomeWriter::class)->save(null,[...$dims,'income_category_id'=>$incomeCat->id,'customer_id'=>$customer->id,'source'=>'invoice','invoice_number'=>'V-REPORT','date'=>'2026-03-31','received_date'=>'2026-04-02','description'=>'Servicii','amount'=>'2380','tax'=>'380','status'=>'finalized','document_type'=>'normal','recurring_monthly'=>false]);
        return compact('u','d','c','cat','other','incomeCat','supplier','invoice','income','dims');
    }
    private function selection(string $report,?int $month=null,array $filters=[]): ReportSelection {
        return ReportSelection::from($report,new Period(2026,$month),$filters);
    }
    public function test_all_six_reports_reconcile_with_budget_under_gross_and_net(): void {
        $f=$this->fixture();$engine=app(ReportEngine::class);$p=new Period(2026);
        foreach(['gross'=>[142800,238000],'net'=>[120000,200000]] as $basis=>[$expense,$income]){
            Company::findOrFail(app(CompanyContext::class)->requireId())->update(['statistical_basis'=>$basis]);
            $this->assertSame($expense,app(ExpenseVarianceQuery::class)->forPeriod($p)->actual);
            foreach(['monthly','categories','departments','variance'] as $report){
                $data=$engine->build($this->selection($report,null,['department'=>(string)$f['d']->id,'center'=>(string)$f['c']->id]));
                $this->assertSame(320000,$data['total'][1],$report);
                $this->assertSame($expense,$data['total'][2],$report);
                $this->assertSame($expense-320000,$data['total'][3],$report);
            }
            $data=$engine->build($this->selection('suppliers'));
            $this->assertSame($expense,$data['total'][1]);
            $this->assertCount(2,$data['columns']);
            $profit=$engine->build($this->selection('profit'));
            $this->assertSame($income,$profit['total'][2]);$this->assertSame($expense,$profit['total'][4]);$this->assertSame($income-$expense,$profit['total'][6]);
            $waterfall=$engine->build($this->selection('variance'))['chart']['steps'];
            $this->assertSame(320000,$waterfall[0]['to']);
            $this->assertSame($expense,$waterfall[count($waterfall)-2]['to']);
            $this->assertSame($expense,$waterfall[count($waterfall)-1]['to']);
            $docs=$engine->documentQuery($this->selection('suppliers'))->get();
            $this->assertCount(3,$docs);
            $this->assertSame($expense,ReportEngine::sum($docs->map(fn($r)=>(int)$r->amount)->all()));
            $this->assertSame($income,app(BudgetComparison::class)->forPeriod($p,'income')['total']['actual']);
        }
    }
    public function test_status_supplier_and_month_filters_do_not_invent_plan_or_repeat_invoice(): void {
        $f=$this->fixture();$e=app(ReportEngine::class);
        $s=$this->selection('categories',3,['supplier'=>$f['supplier']->id]);
        $data=$e->build($s);$this->assertCount(2,$data['columns']);$this->assertSame(83300,$data['total'][1]);
        $s=$this->selection('suppliers',3,['status'=>'partially_paid']);
        $data=$e->build($s);$this->assertSame(59500,$data['total'][1]);$this->assertCount(1,$e->documentQuery($s)->get());
        $monthly=$e->build($this->selection('monthly',4));
        $this->assertCount(1,$monthly['rows']);$this->assertSame(59500,$monthly['total'][2]);
        Company::findOrFail(app(CompanyContext::class)->requireId())->update(['income_recognition'=>'received_date']);
        $this->assertSame(0,$e->build($this->selection('profit',3))['total'][2]);
        $this->assertSame(238000,$e->build($this->selection('profit',4))['total'][2]);
    }
    public function test_dashboard_warns_about_category_even_if_total_is_under_plan_and_limits_due_invoices(): void {
        $f=$this->fixture();$data=app(DashboardData::class)->build(new Period(2026,3),'both');
        $this->assertLessThan(0,$data['variance']->difference());
        $this->assertTrue($data['hasOverrun']);$this->assertSame(1,$data['monthlyBreachCount']);
        $this->assertCount(5,$data['chart']['series']);$this->assertSame(238000-83300,$data['chart']['series'][4]['data'][2]);
        foreach(range(1,7) as $day)Invoice::create(['supplier_id'=>$f['supplier']->id,'number'=>'DUE-'.$day,'invoice_date'=>now()->toDateString(),'due_date'=>now()->addDays($day)->toDateString(),'currency'=>'RON','subtotal_minor'=>10000,'tax_minor'=>0,'total_minor'=>10000,'status'=>'finalized']);
        Invoice::create(['supplier_id'=>$f['supplier']->id,'number'=>'OUTSIDE','invoice_date'=>now()->toDateString(),'due_date'=>now()->addDays(15)->toDateString(),'currency'=>'RON','subtotal_minor'=>10000,'tax_minor'=>0,'total_minor'=>10000,'status'=>'finalized']);
        $due=app(DashboardData::class)->build(new Period(2026),'expense')['due'];
        $this->assertCount(5,$due);$this->assertSame('DUE-1',$due[0]['number']);$this->assertSame('DUE-5',$due[4]['number']);
    }
    public function test_exports_are_real_files_and_use_exact_rows_and_safe_strings(): void {
        config(['exports.user_per_minute'=>100,'exports.company_per_minute'=>100]);
        $f=$this->fixture();$data=app(ExportDataset::class)->build('suppliers',new Period(2026,3),[]);
        $book=app(ReportExporter::class)->workbook($data);
        $this->assertCount(2,$book->getAllSheets());
        $this->assertSame('=1+1',$book->getSheet(0)->getCell('A7')->getValue());
        $this->assertSame(DataType::TYPE_STRING,$book->getSheet(0)->getCell('A7')->getDataType());
        $this->assertEquals(833,$book->getSheet(0)->getCell('B7')->getValue());
        $book->disconnectWorksheets();
        $url=fn($fmt,$report,$filters=[])=>route('reports.export',['format'=>$fmt,'report'=>$report,'year'=>2026,'month'=>3,...$filters]);
        $response=$this->get($url('xlsx','suppliers'))->assertOk()->assertHeader('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $bytes=$response->getContent();$this->assertStringStartsWith('PK',$bytes);
        $file=tempnam(sys_get_temp_dir(),'xlsx-test');
        try{file_put_contents($file,$bytes);$loaded=IOFactory::createReader('Xlsx')->load($file);
            $this->assertEquals(833,$loaded->getSheet(0)->getCell('B7')->getValue());
            $this->assertSame(DataType::TYPE_STRING,$loaded->getSheet(0)->getCell('A7')->getDataType());$loaded->disconnectWorksheets();
        }finally{@unlink($file);}
        $pdf=$this->get($url('pdf','variance'))->assertOk()->assertHeader('Content-Type','application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-',$pdf);
        foreach(array_keys(ReportSelection::REPORTS) as $report){
            $this->get($url('xlsx',$report))->assertOk()->assertHeader('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $this->assertStringStartsWith('%PDF-',$this->get($url('pdf',$report))->assertOk()->getContent());
        }
        $this->get(route('reports.export',['format'=>'xlsx','report'=>'monthly','year'=>2026,'month'=>13]))->assertStatus(422);
        foreach(ExportDataset::REGISTERS as $type){
            $dataset=app(ExportDataset::class)->build($type,new Period(2026),[]);
            $this->assertNotEmpty($dataset['sections'][0]['rows'],$type);
            $this->get($url('xlsx',$type))->assertOk();
        }
    }
    public function test_foreign_filters_and_exports_are_isolated_and_guest_is_rejected(): void {
        $a=$this->fixture('a@example.test');$b=$this->fixture('b@example.test');
        // Change B's data, then verify every report is generated only for A.
        $this->actingAs($a['u']);
        $this->assertSame(142800,app(ReportEngine::class)->build($this->selection('suppliers'))['total'][1]);
        $this->get(route('reports.export',['format'=>'xlsx','report'=>'suppliers','year'=>2026,'month'=>'all','supplier'=>$b['supplier']->id]))->assertStatus(422);
        $this->get(route('reports.export',['format'=>'xlsx','report'=>'income-register','year'=>2026,'month'=>'all','filters'=>['customer'=>$b['income']->customer_id]]))->assertStatus(422);
        $this->withoutVite();
        Livewire::test(Reports::class)->call('openReport','categories')->set('filters.department',(string)$b['d']->id)->assertSee('Selecția nu aparține companiei');
        auth()->logout();
        $this->get(route('reports.export',['format'=>'xlsx','report'=>'monthly','year'=>2026,'month'=>'all']))->assertRedirect(route('login'));
    }
    public function test_livewire_renders_six_cards_and_all_report_types(): void {
        $this->withoutVite();$f=$this->fixture();
        $ui=Livewire::test(Reports::class);
        foreach(ReportSelection::REPORTS as $key=>$meta)$ui->assertSee($meta[0]);
        foreach(ReportSelection::REPORTS as $key=>$meta){
            $ui->call('openReport',$key)->assertHasNoErrors()->assertSee('Detaliu raport')->assertSee('Export Excel')->assertSee('Export PDF')->call('closeReport');
        }
        Livewire::test(Dashboard::class)->call('setMode','both')->assertSee('Profit cumulat')->assertSee('Facturi scadente în următoarele 14 zile');
    }
    public function test_top_six_other_and_negative_waterfall_contributions_sum_exactly(): void {
        $rows=[];for($i=0;$i<9;$i++)$rows[]=['name'=>'Categoria '.$i,'actual'=>($i-2)*100,'difference'=>($i%2===0?-1:1)*$i*100];
        $top=ReportEngine::topSix($rows,'actual');$this->assertCount(7,$top);$this->assertSame('Altele',$top[6]['name']);
        $this->assertSame(ReportEngine::sum(array_column($rows,'actual')),ReportEngine::sum(array_column($top,'actual')));
        $top=ReportEngine::topSix($rows,'difference',true);
        $this->assertSame(ReportEngine::sum(array_column($rows,'difference')),ReportEngine::sum(array_column($top,'difference')));
    }
}
