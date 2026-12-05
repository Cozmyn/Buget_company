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
        $u=app(CreateNewUser::class)->create(['name'=>'Admin','company_name'=>$email,'statistical_basis'=>'gross','email'=>$email,'password'=>'Test-Local-2026!','password_confirmation'=>'Test-Local-2026!']);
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
        $lineId=InvoiceLine::firstOrFail()->id;
        $w->saveInvoice($inv->id,[...$header,'status'=>'finalized'],[[...$line,'id'=>$lineId]]);
        $this->assertSame($lineId,InvoiceLine::firstOrFail()->id);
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
    public function test_unpaid_fully_credited_invoice_is_not_paid_and_remains_in_actual(): void {
        $this->admin();$d=$this->fixture();$w=app(FinancialWriter::class);
        $original=$w->saveInvoice(null,$this->header($d),[$this->line($d)]);
        $storno=$w->saveInvoice(null,$this->header($d,['number'=>'ST-FULL','document_type'=>'storno','original_invoice_id'=>$original->id]),[$this->line($d,'1000','19',[['period'=>'2026-04','amount'=>'1190']])]);
        $this->assertSame('fully_credited',$original->fresh()->status);
        $this->assertSame(['paid'=>0,'credited'=>119000,'remaining'=>0,'credit_balance'=>0],$w->balance($original->fresh()));
        $q=app(ExpenseVarianceQuery::class);
        $this->assertSame(119000,$q->forPeriod(new Period(2026,3))->actual);
        $this->assertSame(-119000,$q->forPeriod(new Period(2026,4))->actual);
        $this->assertSame(0,$q->forPeriod(new Period(2026))->actual);
        $r=app(ExpenseLedger::class)->data(new Period(2026),'invoices',[],'date','desc');
        $this->assertSame(0,$r['totals']['billed']);
        $this->assertSame(0,$r['totals']['paid']);
        $this->assertSame(1,app(ExpenseLedger::class)->data(new Period(2026),'invoices',['status'=>'fully_credited'],'date','desc')['records']->total());
        $w->cancelInvoice($storno->id);
        $this->assertSame('finalized',$original->fresh()->status);
        $this->assertSame(119000,$q->forPeriod(new Period(2026))->actual);
    }

    public function test_draft_reconciles_lines_and_allocations_and_physically_deletes_removed_children(): void {
        $this->admin();$d=$this->fixture();$w=app(FinancialWriter::class);$h=$this->header($d,['status'=>'draft']);
        $first=$this->line($d,'100','19',[['period'=>'2026-03','amount'=>'59,50'],['period'=>'2026-04','amount'=>'59,50']]);
        $second=[...$this->line($d,'10','0',[['period'=>'2026-05','amount'=>'10']]),'description'=>'Elimină'];
        $invoice=$w->saveInvoice(null,$h,[$first,$second]);
        $old=InvoiceLine::where('invoice_id',$invoice->id)->orderBy('id')->get();
        $kept=$old[0];$removed=$old[1];$jan=InvoiceLineAllocation::where('invoice_line_id',$kept->id)->where('month',3)->firstOrFail();
        $apr=InvoiceLineAllocation::where('invoice_line_id',$kept->id)->where('month',4)->firstOrFail();
        $removedAllocation=InvoiceLineAllocation::where('invoice_line_id',$removed->id)->firstOrFail();
        $edited=[...$first,'id'=>$kept->id,'description'=>'Modificat','allocations'=>[['period'=>'2026-03','amount'=>'119']]];
        $new=[...$second,'description'=>'Linie nouă'];
        $w->saveInvoice($invoice->id,$h,[$edited,$new]);
        $this->assertSame('Modificat',$kept->fresh()->description);
        $this->assertSame(11900,$jan->fresh()->amount_minor);
        $this->assertSame(10000,$jan->fresh()->net_amount_minor);
        $this->assertDatabaseMissing('invoice_line_allocations',['id'=>$apr->id]);
        $this->assertDatabaseMissing('invoice_line_allocations',['id'=>$removedAllocation->id]);
        $this->assertDatabaseMissing('invoice_lines',['id'=>$removed->id]);
        $this->assertSame(2,InvoiceLine::withTrashed()->count());
        $this->assertDatabaseHas('audit_logs',['entity'=>'invoices','entity_id'=>$invoice->id,'field'=>'draft_line_'.$removed->id,'event'=>'deleted']);
        $this->assertDatabaseHas('audit_logs',['entity'=>'invoice_lines','entity_id'=>$kept->id,'field'=>'description','old_value'=>'Chirie','new_value'=>'Modificat']);
        $history=app(ExpenseLedger::class)->history('invoices',$invoice->id);
        $this->assertGreaterThan(25,$history->total());
        $this->fails(fn()=>$w->saveInvoice($invoice->id,$h,[$edited,$edited]));
        $other=$w->saveInvoice(null,[...$h,'number'=>'OTHER'],[$first]);
        $foreign=InvoiceLine::where('invoice_id',$other->id)->firstOrFail();
        $this->fails(fn()=>$w->saveInvoice($invoice->id,$h,[[...$edited,'id'=>$foreign->id]]));
        $this->assertSame('Modificat',$kept->fresh()->description);
        $newId=InvoiceLine::where('invoice_id',$invoice->id)->where('description','Linie nouă')->value('id');
        $w->saveInvoice($invoice->id,[...$h,'status'=>'finalized'],[$edited,[...$new,'id'=>$newId]]);
        $this->assertSame(2,InvoiceLine::where('invoice_id',$invoice->id)->count());
        $this->expectException(\LogicException::class);
        $jan->fresh()->forceDelete();
    }

    public function test_draft_attachment_replace_remove_audit_and_orphan_sweep(): void {
        Storage::fake(PrivateDocuments::DISK);
        $this->admin();$d=$this->fixture();$w=app(FinancialWriter::class);$h=$this->header($d,['status'=>'draft']);$line=$this->line($d);
        $invoice=$w->saveInvoice(null,$h,[$line],$this->pdf());
        $line['id']=InvoiceLine::firstOrFail()->id;
        $a=InvoiceAttachment::firstOrFail();$old=$a->path;
        $w->saveInvoice($invoice->id,$h,[$line],$this->pdf(),[],$a->id);
        $new=$a->fresh()->path;
        $this->assertNotSame($old,$new);
        Storage::disk(PrivateDocuments::DISK)->assertExists($new);
        $this->assertDatabaseHas('audit_logs',['entity'=>'invoices','entity_id'=>$invoice->id,'field'=>'attachment_replaced_'.$a->id]);
        $this->fails(fn()=>$w->saveInvoice($invoice->id,$h,[$line],null,[$a->id],$a->id));
        $this->assertSame($new,$a->fresh()->path);
        $w->saveInvoice($invoice->id,$h,[$line],null,[$a->id]);
        $this->assertDatabaseMissing('invoice_attachments',['id'=>$a->id]);
        $this->assertDatabaseHas('audit_logs',['entity'=>'invoices','entity_id'=>$invoice->id,'field'=>'draft_attachment_'.$a->id,'event'=>'deleted']);
        $this->get(route('documents.download',['factura',$a->id]))->assertNotFound();
        $manual=$w->saveExpense(null,$this->manual($d,['status'=>'draft']),$this->pdf());
        $manualOld=$manual->attachment_path;
        $manual=$w->saveExpense($manual->id,$this->manual($d,['status'=>'draft']),$this->pdf());
        $manualNew=$manual->attachment_path;
        $this->assertNotSame($manualOld,$manualNew);
        $this->assertDatabaseHas('audit_logs',['entity'=>'expenses','entity_id'=>$manual->id,'field'=>'attachment','new_value'=>'Document înlocuit']);
        $manual=$w->saveExpense($manual->id,$this->manual($d,['status'=>'draft']),null,true);
        $this->assertNull($manual->attachment_path);
        $this->get(route('documents.download',['cheltuiala',$manual->id]))->assertNotFound();
        $retained=$w->saveExpense(null,$this->manual($d),$this->pdf());
        $disk=Storage::disk(PrivateDocuments::DISK);
        $company=app(CompanyContext::class)->requireId();
        $orphan='companies/'.$company.'/'.\Illuminate\Support\Str::uuid().'.pdf';
        $disk->put($orphan,'orphan');
        foreach([$old,$new,$manualOld,$manualNew,$orphan,$retained->attachment_path] as $path)
            if($disk->exists($path)) touch($disk->path($path),now()->subHours(48)->timestamp);
        $cleanup=app(\App\Domain\Documents\OrphanDocuments::class);
        $this->assertGreaterThanOrEqual(1,$cleanup->sweep(false));
        $disk->assertExists($orphan);
        $this->assertGreaterThanOrEqual(1,$cleanup->sweep(true));
        foreach([$old,$new,$manualOld,$manualNew,$orphan] as $path)$disk->assertMissing($path);
        $disk->assertExists($retained->attachment_path);
        $this->fails(fn()=>$w->saveExpense($retained->id,$this->manual($d,['status'=>'draft']),null,true));
    }

    public function test_net_and_gross_use_same_basis_for_all_statistics_and_keep_payments_gross(): void {
        $this->admin();$d=$this->fixture();$w=app(FinancialWriter::class);$q=app(ExpenseVarianceQuery::class);
        $line=$this->line($d,'1000','19',[['period'=>'2026-03','amount'=>'595'],['period'=>'2026-04','amount'=>'595']]);
        $invoice=$w->saveInvoice(null,$this->header($d),[$line]);
        $w->saveExpense(null,$this->manual($d,['amount'=>'238','tax'=>'38']));
        $w->payment($invoice->id,['date'=>'2026-03-05','amount'=>'100','method'=>'cash','account'=>'Casă']);
        $income=\App\Models\Income::factory()->create(['date'=>'2026-03-01','amount_minor'=>119000,'tax_minor'=>19000]);
        $period=new Period(2026,3);
        $this->assertSame(83300,$q->forPeriod($period)->actual);
        $this->assertSame(119000,app(BudgetComparison::class)->forPeriod($period,'income')['total']['actual']);
        $admin=app(\App\Domain\Company\CompanyAdministration::class);
        $this->fails(fn()=>$admin->saveCompany([...$admin->current()->only(['name','tax_id','address','income_recognition']),'statistical_basis'=>'net']));
        $this->assertSame('gross',$admin->current()->statistical_basis);
        // Test the same fixture under both calculation modes via a test-only model update.
        // Production settings must not perform this conversion with existing data.
        $admin->current()->update(['statistical_basis'=>'net']);
        $this->assertSame(70000,$q->forPeriod($period)->actual);
        $this->assertSame(120000,$q->forPeriod(new Period(2026))->actual);
        $this->assertSame(70000,$q->monthly(2026)[2]->actual);
        $this->assertSame(70000,$q->byCategory($period)[$d['expense_category_id']]);
        $this->assertSame(70000,array_sum(array_map(fn($r)=>(int)$r->amount,$q->invoiceDetails($period,$d['expense_category_id'])->items())));
        $this->assertSame(100000,app(BudgetComparison::class)->forPeriod($period,'income')['total']['actual']);
        $this->assertSame(109000,$w->balance($invoice->fresh())['remaining']);
        $this->assertSame(50000,app(BudgetImpact::class)->preview($w->prepare($this->header($d),[$line]))['rows'][0]['amount']);
        $this->assertSame(100000,(int)InvoiceLineAllocation::sum('net_amount_minor'));
    }

    public function test_closed_month_warning_is_visible_and_posting_still_allowed(): void {
        $this->withoutVite();$this->admin();$d=$this->fixture();$plan=app(\App\Domain\Budget\BudgetPlan::class);
        $plan->closeMonth(2026,3,true);
        $grid=Livewire::test(InvoiceList::class)->call('newInvoice')->set('header',$this->header($d))->call('nextStep')
            ->set('lines',[[...$this->line($d),'start'=>'2026-03','count'=>'1']])->call('nextStep')->assertHasNoErrors()
            ->assertSee('Lună bugetară închisă')->assertSee('2026-03')->call('saveInvoice')->assertHasNoErrors();
        $grid->call('newExpense')->set('manual',$this->manual($d))->assertSee('Lună bugetară închisă')->call('saveExpense')->assertHasNoErrors();
        $this->assertSame(139000,app(ExpenseVarianceQuery::class)->forPeriod(new Period(2026,3))->actual);
        $this->admin('other@example.test');
        $this->assertSame([],app(\App\Domain\Budget\ClosedBudgetMonths::class)->matching(['2026-03']));
    }

    public function test_entire_draft_is_physically_deleted_with_audit_and_no_budget_effect(): void {
        Storage::fake(PrivateDocuments::DISK);
        $this->admin();$d=$this->fixture();$w=app(FinancialWriter::class);
        $invoice=$w->saveInvoice(null,$this->header($d,['status'=>'draft']),[$this->line($d)],$this->pdf());
        $line=InvoiceLine::firstOrFail();$allocation=InvoiceLineAllocation::firstOrFail();$attachment=InvoiceAttachment::firstOrFail();
        $w->discardInvoice($invoice->id);
        $this->assertDatabaseMissing('invoices',['id'=>$invoice->id]);
        $this->assertDatabaseMissing('invoice_lines',['id'=>$line->id]);
        $this->assertDatabaseMissing('invoice_line_allocations',['id'=>$allocation->id]);
        $this->assertDatabaseMissing('invoice_attachments',['id'=>$attachment->id]);
        $this->assertDatabaseHas('audit_logs',['entity'=>'invoices','entity_id'=>$invoice->id,'field'=>'discarded_draft']);
        $expense=$w->saveExpense(null,$this->manual($d,['status'=>'draft']),$this->pdf());
        $w->discardExpense($expense->id);
        $this->assertDatabaseMissing('expenses',['id'=>$expense->id]);
        $this->assertDatabaseHas('audit_logs',['entity'=>'expenses','entity_id'=>$expense->id,'field'=>'discarded_draft']);
        $this->assertSame(0,app(ExpenseVarianceQuery::class)->forPeriod(new Period(2026))->actual);
        $final=$w->saveInvoice(null,$this->header($d),[$this->line($d)]);
        $this->fails(fn()=>$w->discardInvoice($final->id));
    }
}
