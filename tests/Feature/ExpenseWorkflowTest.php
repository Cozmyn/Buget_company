<?php
namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Domain\Budget\{BudgetComparison,ExpenseVarianceQuery};
use App\Domain\Documents\PrivateDocuments;
use App\Domain\Expenses\{BudgetImpact,ExpenseLedger,FinancialWriter,InvoiceMath};
use App\Livewire\Pages\InvoiceList;
use App\Models\{Department,CostCenter,ExpenseCategory,Supplier,Invoice,InvoiceLine,InvoiceLineAllocation,InvoicePayment,InvoiceAttachment,Expense,BudgetLine,BudgetYear,AuditLog,User};
use App\Support\{CompanyContext,Period};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

final class ExpenseWorkflowTest extends TestCase
{
    use RefreshDatabase;
    private function admin(string $email='admin@example.test'): User {
        $u=app(CreateNewUser::class)->create(['name'=>'Admin','company_name'=>$email,'email'=>$email,'password'=>'Test-Local-2026!','password_confirmation'=>'Test-Local-2026!']);
        $this->actingAs($u);return $u;
    }
    private function fixture(): array {
        $d=Department::create(['name'=>'Administrativ']);$c=CostCenter::create(['name'=>'Sediu','department_id'=>$d->id]);
        $cat=ExpenseCategory::where('name','Chirie birou')->firstOrFail();$supplier=Supplier::create(['name'=>'Imobiliare','tax_id'=>'RO123']);
        return ['supplier_id'=>$supplier->id,'department_id'=>$d->id,'cost_center_id'=>$c->id,'expense_category_id'=>$cat->id];
    }
    private function header(array $dims,array $changes=[]): array {
        return array_replace(['supplier_id'=>$dims['supplier_id'],'supplier_tax_id'=>'RO123','number'=>'F-001','invoice_date'=>'2026-03-01','due_date'=>'2026-03-20',
            'currency'=>'RON','rate'=>'1','document_type'=>'normal','original_invoice_id'=>null,'status'=>'finalized'],$changes);
    }
    private function line(array $dims,string $price='1000,00',string $vat='19',?array $alloc=null): array {
        return ['description'=>'Chirie',...$dims,'quantity'=>'1','unit_price'=>$price,'vat'=>$vat,'allocations'=>$alloc??[['period'=>'2026-03','amount'=>'1190,00']]];
    }
    private function manual(array $dims,array $changes=[]): array {
        return array_replace([...$dims,'date'=>'2026-03-04','period'=>'2026-03','description'=>'Cheltuială manuală','amount'=>'200,00','tax'=>'0','status'=>'finalized','document_type'=>'normal','original_expense_id'=>null],$changes);
    }
    private function fails(callable $fn): void {try{$fn();$this->fail('Operațiune nevalidă acceptată.');}catch(ValidationException $e){$this->assertNotEmpty($e->errors());}}
    private function pdf(): UploadedFile {return UploadedFile::fake()->createWithContent('test.pdf',"%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");}
    public function test_exact_line_vat_currency_and_cross_year_allocation(): void {
        $this->admin();$d=$this->fixture();$writer=app(FinancialWriter::class);
        $line=$this->line($d,'10,01','19',[['period'=>'2026-12','amount'=>'31,02'],['period'=>'2027-01','amount'=>'31,01']]);
        $line['quantity']='1.2500';
        // 10.01 * 1.25 = 12.51; VAT 2.38; total 14.89 EUR; rate 4.1660 = 62.03174 => 62.03 RON.
        $inv=$writer->saveInvoice(null,$this->header($d,['currency'=>'EUR','rate'=>'4,166']),[$line]);
        $this->assertSame(1251,$inv->subtotal_minor);$this->assertSame(238,$inv->tax_minor);$this->assertSame(1489,$inv->total_minor);
        $q=app(ExpenseVarianceQuery::class);
        $this->assertSame(3102,$q->forPeriod(new Period(2026,12))->actual);
        $this->assertSame(3101,$q->forPeriod(new Period(2027,1))->actual);
        $this->assertSame(6203,(int)InvoiceLineAllocation::sum('amount_minor'));
    }
    public function test_payments_change_status_not_budget_and_cannot_overpay(): void {
        $this->admin();$d=$this->fixture();$writer=app(FinancialWriter::class);
        $inv=$writer->saveInvoice(null,$this->header($d),[$this->line($d)]);
        $q=app(ExpenseVarianceQuery::class);$p=new Period(2026,3);$this->assertSame(119000,$q->forPeriod($p)->actual);
        $input=['date'=>'2026-03-05','amount'=>'400','method'=>'transfer','account'=>'Cont test','note'=>''];
        $first=$writer->payment($inv->id,$input);
        $this->assertSame('partially_paid',$inv->fresh()->status);$this->assertSame(79000,$writer->balance($inv->fresh())['remaining']);
        $this->fails(fn()=>$writer->payment($inv->id,[...$input,'amount'=>'791']));
        $writer->payment($inv->id,[...$input,'amount'=>'790']);
        $this->assertSame('paid',$inv->fresh()->status);$this->assertSame(0,$writer->balance($inv->fresh())['remaining']);
        $this->assertSame(119000,$q->forPeriod($p)->actual);
        $writer->removePayment($inv->id,$first->id);
        $this->assertSame('partially_paid',$inv->fresh()->status);$this->assertSame(40000,$writer->balance($inv->fresh())['remaining']);
        $this->assertSame(119000,$q->forPeriod($p)->actual);
        $this->assertDatabaseHas('audit_logs',['entity'=>'invoice_payments','entity_id'=>$first->id,'event'=>'deleted']);
    }
    public function test_manual_actual_and_invoice_storno_are_signed_and_credit_balance_is_explicit(): void {
        $this->admin();$d=$this->fixture();$w=app(FinancialWriter::class);
        $inv=$w->saveInvoice(null,$this->header($d),[$this->line($d)]);
        $expense=$w->saveExpense(null,$this->manual($d));
        $w->saveExpense(null,$this->manual($d,['status'=>'draft']));
        $q=app(ExpenseVarianceQuery::class);$p=new Period(2026,3);$this->assertSame(139000,$q->forPeriod($p)->actual);
        $w->payment($inv->id,['date'=>'2026-03-05','amount'=>'1190','method'=>'cash','account'=>'Casă']);
        $storno=$w->saveInvoice(null,$this->header($d,['number'=>'ST-1','document_type'=>'storno','original_invoice_id'=>$inv->id]),[$this->line($d,'100','0',[['period'=>'2026-03','amount'=>'100']])]);
        $this->assertSame(10000,$w->balance($inv->fresh())['credit_balance']);
        $this->assertSame(129000,$q->forPeriod($p)->actual);
        $w->saveExpense(null,$this->manual($d,['document_type'=>'storno','original_expense_id'=>$expense->id,'amount'=>'50']));
        $this->assertSame(124000,$q->forPeriod($p)->actual);
        $this->assertSame(124000,$q->monthly(2026)[2]->actual);
        $this->assertSame(124000,$q->byCategory($p)[$d['expense_category_id']]);
        $details=app(BudgetComparison::class)->details($p,'expense',$d['expense_category_id'],null,null);
        $this->assertSame(4,$details['items']->total());
        $this->assertSame(124000,array_sum(array_map(fn($r)=>(int)$r->amount,$details['items']->items())));
        $w->cancelInvoice($storno->id);
        $this->assertSame(134000,$q->forPeriod($p)->actual);
        $this->assertSame(0,$w->balance($inv->fresh())['credit_balance']);
    }
    public function test_credit_notes_cannot_over_reverse_ron_due_to_per_line_fx_rounding(): void {
        $this->admin();$d=$this->fixture();$w=app(FinancialWriter::class);
        // Original 0.02 EUR at 0.5 RON/EUR = 0.01 RON.
        // Two separate 0.01 EUR credits would each round to 0.01 RON.
        $h=$this->header($d,['currency'=>'EUR','rate'=>'0,5']);
        $original=$w->saveInvoice(null,$h,[$this->line($d,'0,02','0',[['period'=>'2026-03','amount'=>'0,01']])]);
        $credit=[...$h,'number'=>'ST-01','document_type'=>'storno','original_invoice_id'=>$original->id];
        $line=$this->line($d,'0,01','0',[['period'=>'2026-03','amount'=>'0,01']]);
        $w->saveInvoice(null,$credit,[$line]);
        $this->fails(fn()=>$w->saveInvoice(null,[...$credit,'number'=>'ST-02'],[$line]));
        $this->assertSame(2,Invoice::count());
        $this->assertSame(0,app(ExpenseVarianceQuery::class)->forPeriod(new Period(2026,3))->actual);
    }
    public function test_invalid_allocation_duplicate_number_and_foreign_dimensions_do_not_write(): void {
        $a=$this->admin();$d=$this->fixture();$w=app(FinancialWriter::class);
        $this->fails(fn()=>$w->saveInvoice(null,$this->header($d),[$this->line($d,'1000','19',[['period'=>'2026-03','amount'=>'100']])]));
        $this->fails(fn()=>$w->saveInvoice(null,$this->header($d),[$this->line($d,'1000','19',[['period'=>'2026-03','amount'=>'590'],['period'=>'2026-03','amount'=>'600']])]));
        $this->assertSame(0,Invoice::count());
        $w->saveInvoice(null,$this->header($d),[$this->line($d)]);
        $this->fails(fn()=>$w->saveInvoice(null,$this->header($d),[$this->line($d)]));
        $this->assertSame(1,Invoice::count());
        $this->admin('b@example.test');$b=$this->fixture();
        $this->fails(fn()=>$w->saveInvoice(null,$this->header($b),[$this->line($d)]));
        $this->assertSame(0,Invoice::count());
        $this->actingAs($a);
        $this->assertSame(1,InvoiceLine::count());
    }
    public function test_draft_edit_finalization_and_overrun_preview_are_exact(): void {
        $this->admin();$d=$this->fixture();$w=app(FinancialWriter::class);
        $year=BudgetYear::create(['year'=>2026]);BudgetLine::create(['budget_year_id'=>$year->id,'month'=>3,'amount_minor'=>100000,'department_id'=>$d['department_id'],'cost_center_id'=>$d['cost_center_id'],'expense_category_id'=>$d['expense_category_id']]);
        $header=$this->header($d,['status'=>'draft']);$line=$this->line($d);
        $inv=$w->saveInvoice(null,$header,[$line]);
        $q=app(ExpenseVarianceQuery::class);$p=new Period(2026,3);$this->assertSame(0,$q->forPeriod($p)->actual);
        $preview=app(BudgetImpact::class)->preview($w->prepare($header,[$line]));
        $this->assertSame(19000,$preview['rows'][0]['overrun']);
        $w->saveInvoice($inv->id,[...$header,'status'=>'finalized'],[$line]);
        $this->assertSame(1,InvoiceLine::count());$this->assertSame(119000,$q->forPeriod($p)->actual);
        $this->fails(fn()=>$w->saveInvoice($inv->id,$header,[$line]));
    }
    public function test_private_uploads_downloads_foreign_access_and_rollback(): void {
        Storage::fake(PrivateDocuments::DISK);
        $owner=$this->admin();$d=$this->fixture();$w=app(FinancialWriter::class);
        $inv=$w->saveInvoice(null,$this->header($d),[$this->line($d)],$this->pdf());
        $attachment=InvoiceAttachment::firstOrFail();
        $manual=$w->saveExpense(null,$this->manual($d),$this->pdf());
        $pay=$w->payment($inv->id,['date'=>'2026-03-05','amount'=>'100','method'=>'transfer','account'=>'Cont'],$this->pdf());
        $documents=['factura'=>[$attachment->id,$attachment->path],'cheltuiala'=>[$manual->id,$manual->attachment_path],'plata'=>[$pay->id,$pay->attachment_path]];
        foreach($documents as $type=>[$id,$path]){
            Storage::disk(PrivateDocuments::DISK)->assertExists($path);
            $this->get(route('documents.download',[$type,$id]))->assertOk()->assertDownload();
            $this->get('/storage/'.$path)->assertNotFound();
        }
        $this->fails(fn()=>$w->saveInvoice(null,$this->header($d,['number'=>'BAD','document_type'=>'storno','original_invoice_id'=>$inv->id]),[$this->line($d,'1200','0',[['period'=>'2026-03','amount'=>'1200']])],$this->pdf()));
        $this->assertCount(3,Storage::disk(PrivateDocuments::DISK)->allFiles());$this->assertSame(1,Invoice::count());
        $this->admin('b@example.test');
        foreach($documents as $type=>[$id,$path])$this->get(route('documents.download',[$type,$id]))->assertNotFound();
        $this->actingAs($owner);$w->removePayment($inv->id,$pay->id);$this->get(route('documents.download',['plata',$pay->id]))->assertNotFound();
        Storage::disk(PrivateDocuments::DISK)->delete($attachment->path);
        $this->get(route('documents.download',['factura',$attachment->id]))->assertNotFound();
        $this->assertDatabaseHas('invoice_attachments',['id'=>$attachment->id]);
    }
    public function test_ledger_period_filters_pagination_and_livewire_wizard(): void {
        $this->withoutVite();$this->admin();$d=$this->fixture();
        $grid=Livewire::test(InvoiceList::class)->call('newInvoice')->set('header',$this->header($d))->call('nextStep')->assertHasNoErrors()->assertSet('step',2)
            ->set('lines',[[...$this->line($d),'start'=>'2026-03','count'=>'1']])->call('nextStep')->assertHasNoErrors()->assertSet('step',3)
            ->call('saveInvoice')->assertHasNoErrors()->assertSet('panel','detail');
        $inv=Invoice::firstOrFail();$this->assertSame(119000,$inv->total_minor);
        $r=app(ExpenseLedger::class)->data(new Period(2026,3),'invoices',['search'=>'F-001','category'=>$d['expense_category_id']],'date','desc');
        $this->assertSame(1,$r['records']->total());$this->assertSame(119000,$r['totals']['billed']);
        $this->assertSame(0,app(ExpenseLedger::class)->data(new Period(2026,4),'invoices',[],'date','desc')['records']->total());
    }
}
