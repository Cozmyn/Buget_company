<?php
namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Domain\Budget\{BudgetComparison,BudgetPlan};
use App\Domain\Documents\{PrivateDocuments,OrphanDocuments};
use App\Domain\Income\{IncomeWriter,IncomeRecognition,IncomeStatistics,IncomeLedger};
use App\Livewire\Pages\{IncomeList,Dashboard};
use App\Models\{Company,Income,IncomeCategory,Department,CostCenter,Customer,BudgetYear,BudgetLine,User};
use App\Support\{CompanyContext,Period};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB,Event,Storage};
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

final class IncomeWorkflowTest extends TestCase
{
    use RefreshDatabase;
    private function admin(string $email='admin@example.test'): User {
        $u=app(CreateNewUser::class)->create(['name'=>'Administrator','company_name'=>$email,'email'=>$email,'password'=>'Test-Local-2026!','password_confirmation'=>'Test-Local-2026!']);
        $this->actingAs($u);return $u;
    }
    private function fixture(): array {
        $d=Department::create(['name'=>'Comercial']);$c=CostCenter::create(['name'=>'Contracte','department_id'=>$d->id]);
        $cat=IncomeCategory::where('name','Vânzări servicii')->firstOrFail();$customer=Customer::create(['name'=>'Client test','tax_id'=>'RO123']);
        return ['department_id'=>$d->id,'cost_center_id'=>$c->id,'income_category_id'=>$cat->id,'customer_id'=>$customer->id];
    }
    private function input(array $d,array $changes=[]): array {
        return array_replace([...$d,'source'=>'manual','invoice_number'=>null,'date'=>'2026-03-31','received_date'=>null,
            'description'=>'Contract lunar','amount'=>'1190,00','tax'=>'190,00','status'=>'finalized','document_type'=>'normal','original_income_id'=>null,'recurring_monthly'=>false],$changes);
    }
    private function settings(array $changes): void {Company::findOrFail(app(CompanyContext::class)->requireId())->update($changes);}
    private function failValidation(callable $fn): void {try{$fn();$this->fail('Operațiune nevalidă acceptată.');}catch(ValidationException $e){$this->assertNotEmpty($e->errors());}}
    private function pdf(): UploadedFile {return UploadedFile::fake()->createWithContent('venit.pdf',"%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");}

    public function test_recognition_and_statistical_basis_match_budget_chart_and_register(): void {
        $this->admin();$d=$this->fixture();$w=app(IncomeWriter::class);$q=app(IncomeStatistics::class);
        $year=BudgetYear::create(['year'=>2026]);BudgetLine::create(['budget_year_id'=>$year->id,'month'=>3,'amount_minor'=>100000,...collect($d)->except('customer_id')->all()]);
        $invoice=$w->save(null,$this->input($d,['source'=>'invoice','invoice_number'=>'V-001']));
        $w->save(null,$this->input($d,['status'=>'draft']));
        $manual=$w->save(null,$this->input($d,['amount'=>'238','tax'=>'38','received_date'=>'2026-03-20']));
        $p=new Period(2026,3);
        $this->assertSame(142800,$q->forPeriod($p)['actual']);
        $this->assertSame(100000,$q->forPeriod($p)['planned']);
        $this->assertSame(142800,$q->monthly(2026)[2]['actual']);
        $this->assertSame(142800,app(BudgetComparison::class)->forPeriod($p,'income')['total']['actual']);
        $this->settings(['statistical_basis'=>'net','income_recognition'=>'received_date']);
        $this->assertSame(20000,$q->forPeriod($p)['actual']);
        $register=app(IncomeLedger::class)->data($p,[],'date','desc');
        $this->assertSame(3,$register['records']->total());
        $this->assertSame(20000,$register['totals']['actual']);
        $this->assertSame(119000,$register['totals']['outstanding']);
        $w->receive($invoice->id,'2026-04-02');
        $this->assertSame('received',$invoice->fresh()->status);
        $this->assertSame(100000,$q->forPeriod(new Period(2026,4))['actual']);
        $this->assertSame(120000,$q->forPeriod(new Period(2026))['actual']);
        $this->assertSame(100000,$q->monthly(2026)[3]['actual']);
        $items=app(BudgetComparison::class)->details(new Period(2026,4),'income',$d['income_category_id'],null,null)['items'];
        $this->assertSame(100000,(int)$items->items()[0]->amount);
        $w->clearReceipt($invoice->id);
        $this->assertSame(0,$q->forPeriod(new Period(2026,4))['actual']);
        $this->assertSame(20000,$q->forPeriod(new Period(2026))['actual']);
        $this->settings(['income_recognition'=>'invoice_date']);
        $this->assertSame(120000,$q->forPeriod($p)['actual']);
        $this->assertDatabaseHas('audit_logs',['entity'=>'incomes','entity_id'=>$invoice->id,'field'=>'received_date','new_value'=>'2026-04-02']);
    }

    public function test_recurrence_is_monthly_idempotent_clamps_day_and_never_invents_realized_revenue(): void {
        $this->admin();$d=$this->fixture();$w=app(IncomeWriter::class);$q=app(IncomeStatistics::class);
        $source=$w->save(null,$this->input($d,['source'=>'invoice','invoice_number'=>'V-001','date'=>'2026-01-31','received_date'=>'2026-01-31','recurring_monthly'=>true]),null);
        $occ=$w->generate($source->id,new Period(2026,2));
        $this->assertSame('2026-02-28',$occ->date->toDateString());
        $this->assertSame('draft',$occ->status);$this->assertNull($occ->received_date);$this->assertNull($occ->invoice_number);$this->assertNull($occ->attachment_path);
        $this->assertFalse($occ->recurring_monthly);$this->assertSame($source->id,(int)$occ->recurrence_source_id);
        $this->assertSame($occ->id,$w->generate($source->id,new Period(2026,2))->id);
        $this->assertSame(0,$q->forPeriod(new Period(2026,2))['actual']);
        $this->failValidation(fn()=>$w->generate($source->id,new Period(2026,1)));
        $this->failValidation(fn()=>$w->save($occ->id,$this->input($d,['source'=>'invoice','date'=>'2026-03-01','invoice_number'=>'V-002'])));
        $this->failValidation(fn()=>$w->save($occ->id,$this->input($d,['source'=>'invoice','date'=>'2026-02-28'])));
        $w->save($occ->id,$this->input($d,['source'=>'invoice','date'=>'2026-02-28','invoice_number'=>'V-002']));
        $this->assertSame(119000,$q->forPeriod(new Period(2026,2))['actual']);
        $w->stopRecurrence($source->id);
        $this->failValidation(fn()=>$w->generate($source->id,new Period(2026,3)));
        $this->assertSame(2,Income::count());
    }

    public function test_storno_limits_gross_net_tax_and_can_reverse_in_a_later_month(): void {
        $this->admin();$d=$this->fixture();$w=app(IncomeWriter::class);$q=app(IncomeStatistics::class);
        $original=$w->save(null,$this->input($d));
        $credit=$this->input($d,['document_type'=>'storno','original_income_id'=>$original->id,'date'=>'2026-04-01','amount'=>'595','tax'=>'95']);
        $first=$w->save(null,$credit);
        $this->assertSame(119000,$q->forPeriod(new Period(2026,3))['actual']);
        $this->assertSame(-59500,$q->forPeriod(new Period(2026,4))['actual']);
        $this->failValidation(fn()=>$w->save(null,[...$credit,'amount'=>'600','tax'=>'95']));
        $this->failValidation(fn()=>$w->save(null,[...$credit,'amount'=>'595','tax'=>'0']));
        $this->failValidation(fn()=>$w->cancel($original->id));
        $second=$w->save(null,$credit);
        $this->assertSame(0,$q->forPeriod(new Period(2026))['actual']);
        $this->settings(['statistical_basis'=>'net']);
        $this->assertSame(-100000,$q->forPeriod(new Period(2026,4))['actual']);
        $w->cancel($second->id);$w->cancel($first->id);$w->cancel($original->id);
        $this->assertSame(0,$q->forPeriod(new Period(2026))['actual']);
    }

    public function test_duplicate_numbers_and_foreign_dimensions_are_rejected(): void {
        $owner=$this->admin();$d=$this->fixture();$w=app(IncomeWriter::class);
        $invoice=$w->save(null,$this->input($d,['source'=>'invoice','invoice_number'=>'V-01']));
        $this->failValidation(fn()=>$w->save(null,$this->input($d,['source'=>'invoice','invoice_number'=>'V-01'])));
        $this->failValidation(fn()=>$w->save(null,$this->input($d,['tax'=>'1191'])));
        $this->failValidation(fn()=>$w->save(null,$this->input($d,['status'=>'received'])));
        $this->admin('second@example.test');$other=$this->fixture();
        $this->failValidation(fn()=>$w->save(null,$this->input($d)));
        $this->assertSame(0,app(IncomeStatistics::class)->forPeriod(new Period(2026))['actual']);
        $this->withoutVite();
        Livewire::test(IncomeList::class)->call('showDetail',$invoice->id)->assertStatus(404);
        $w->save(null,$this->input($other,['source'=>'invoice','invoice_number'=>'V-01']));
        $this->actingAs($owner);$this->assertSame(1,Income::count());
    }

    public function test_private_documents_upload_replace_discard_and_rollback(): void {
        Storage::fake(PrivateDocuments::DISK);$owner=$this->admin();$d=$this->fixture();$w=app(IncomeWriter::class);
        $input=$this->input($d,['status'=>'draft']);$draft=$w->save(null,$input,$this->pdf());$old=$draft->attachment_path;
        Storage::disk(PrivateDocuments::DISK)->assertExists($old);
        $this->get(route('documents.download',['venit',$draft->id]))->assertOk()->assertDownload();
        $this->get('/storage/'.$old)->assertNotFound();
        $draft=$w->save($draft->id,$input,$this->pdf());$new=$draft->attachment_path;$this->assertNotSame($old,$new);
        $this->assertDatabaseHas('audit_logs',['entity'=>'incomes','entity_id'=>$draft->id,'field'=>'attachment','new_value'=>'Document înlocuit']);
        $this->admin('foreign@example.test');$this->get(route('documents.download',['venit',$draft->id]))->assertNotFound();
        $this->actingAs($owner);$draft=$w->save($draft->id,$input,null,true);$this->assertNull($draft->attachment_path);
        $this->get(route('documents.download',['venit',$draft->id]))->assertNotFound();
        $w->discard($draft->id);$this->assertDatabaseMissing('incomes',['id'=>$draft->id]);
        $this->assertDatabaseHas('audit_logs',['entity'=>'incomes','entity_id'=>$draft->id,'field'=>'discarded_draft']);
        $keep=$w->save(null,$this->input($d),$this->pdf());$disk=Storage::disk(PrivateDocuments::DISK);
        $filesBefore=$disk->allFiles();
        Event::listen('eloquent.created: '.Income::class,function(){throw new \RuntimeException('rollback test');});
        try{$w->save(null,$input,$this->pdf());$this->fail('Expected rollback');}catch(\RuntimeException $e){$this->assertSame('rollback test',$e->getMessage());}
        $this->assertSame($filesBefore,$disk->allFiles());$this->assertSame(1,Income::count());
        foreach([$old,$new] as $path)if($disk->exists($path))touch($disk->path($path),now()->subHours(48)->timestamp);
        app(OrphanDocuments::class)->sweep(true);
        $disk->assertMissing($old);$disk->assertMissing($new);$disk->assertExists($keep->attachment_path);
        $disk->delete($keep->attachment_path);$this->get(route('documents.download',['venit',$keep->id]))->assertNotFound();
    }

    public function test_livewire_form_closed_period_and_dashboard_use_same_actuals(): void {
        $this->withoutVite();$this->admin();$d=$this->fixture();
        app(BudgetPlan::class)->closeMonth(2026,3,true);
        $ui=Livewire::test(IncomeList::class)->call('newIncome','manual')->set('form',$this->input($d))
            ->assertSee('Lună bugetară închisă')->call('save')->assertHasNoErrors()->assertSet('panel','detail');
        $this->assertSame(119000,app(IncomeStatistics::class)->forPeriod(new Period(2026,3))['actual']);
        $ui->set('receiptDate','2026-04-01')->call('markReceived')->assertHasNoErrors();
        $this->assertSame('received',Income::firstOrFail()->status);
        Livewire::test(\App\Livewire\PeriodSelector::class)->set('year','2026')->set('month','3');
        Livewire::test(Dashboard::class)->assertSee('1.190,00 lei');
        $ui->call('closePanel')->call('newIncome','invoice')->set('form',$this->input($d,['source'=>'invoice','invoice_number'=>'V-002','status'=>'draft','recurring_monthly'=>true]))
            ->call('save')->assertHasNoErrors()->call('editDraft')->set('form.status','finalized')->call('save')->assertHasNoErrors()
            ->set('recurrenceMonth','2026-04')->call('generateRecurring')->assertHasNoErrors()->assertSee('Generat pentru 04.2026');
    }

    public function test_pagination_and_filter_totals(): void {
        $this->admin();$d=$this->fixture();
        $w=app(IncomeWriter::class);
        for($i=0;$i<26;$i++)$w->save(null,$this->input($d,['amount'=>'1','tax'=>'0','description'=>'Test '.$i]));
        $data=app(IncomeLedger::class)->data(new Period(2026,3),[],'amount','asc');
        $this->assertSame(26,$data['records']->total());$this->assertCount(25,$data['records']->items());
        $this->assertSame(2600,$data['totals']['actual']);
        $this->assertSame(1,app(IncomeLedger::class)->data(new Period(2026,3),['search'=>'Test 25'],'date','desc')['records']->total());
    }
}
