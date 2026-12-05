<?php
namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Domain\Budget\ExpenseVarianceQuery;
use App\Domain\Income\IncomeRecognition;
use App\Models\{BudgetLine,Company,Income,IncomeCategory,Invoice,InvoiceLine,InvoiceLineAllocation,ExpenseCategory,User};
use App\Support\{CompanyContext,Period};
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class FinancialIntegrityTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void {parent::setUp();$this->travelTo(\Illuminate\Support\Carbon::parse('2026-06-15 12:00:00'));}
    private function admin(string $email='admin@example.test'): User {
        $user=app(CreateNewUser::class)->create(['name'=>'Administrator test','company_name'=>$email,'statistical_basis'=>'gross','email'=>$email,'password'=>'Test-Local-2026!','password_confirmation'=>'Test-Local-2026!']);
        $this->actingAs($user);
        return $user;
    }

    public function test_duplicate_budget_lines_are_rejected_for_both_category_types(): void {
        $this->admin();
        $line=BudgetLine::factory()->create();
        $row=Arr::except($line->getAttributes(),['id']);
        $income=[...$row,'expense_category_id'=>null,'income_category_id'=>IncomeCategory::query()->firstOrFail()->id];
        DB::table('budget_lines')->insert($income);
        foreach([$row,$income] as $duplicate) {
            try {
                DB::table('budget_lines')->insert($duplicate);
                $this->fail('A duplicate line bypassed the unique constraint.');
            } catch(QueryException $e) { $this->assertTrue(str_contains($e->getMessage(),'Duplicate entry') || str_contains($e->getMessage(),'UNIQUE constraint failed'),$e->getMessage()); }
        }
        $this->assertSame(2,BudgetLine::count());
    }

    public function test_database_rejects_both_or_neither_category_even_without_eloquent(): void {
        $this->admin();
        $line=BudgetLine::factory()->create();
        $row=Arr::except($line->getAttributes(),['id']);
        $incomeId=IncomeCategory::query()->firstOrFail()->id;
        foreach([
            [...$row,'month'=>2,'expense_category_id'=>null,'income_category_id'=>null],
            [...$row,'month'=>3,'income_category_id'=>$incomeId],
        ] as $invalid) {
            try {
                DB::table('budget_lines')->insert($invalid);
                $this->fail('Database accepted an invalid category combination.');
            } catch(QueryException $e) { $this->assertStringContainsString('bl_exactly_one_category_chk',$e->getMessage()); }
        }
        try {
            DB::table('budget_lines')->where('id',$line->id)->update(['expense_category_id'=>null]);
            $this->fail('Database accepted an invalid category on update.');
        } catch(QueryException $e) { $this->assertStringContainsString('bl_exactly_one_category_chk',$e->getMessage()); }
        $this->assertSame(1,BudgetLine::count());
    }

    public function test_storno_reduces_actual_and_can_produce_negative_month(): void {
        $this->admin();
        $plan=BudgetLine::factory()->create(['amount_minor'=>1000000,'month'=>1]);
        $dims=$plan->only(['department_id','cost_center_id','expense_category_id']);
        $year=now()->year;
        $invoice=Invoice::factory()->create(['subtotal_minor'=>1030000,'total_minor'=>1030000]);
        $line=InvoiceLine::factory()->create([...$dims,'invoice_id'=>$invoice->id,'subtotal_minor'=>1030000,'total_minor'=>1030000,'unit_price_minor'=>1030000]);
        InvoiceLineAllocation::factory()->create(['invoice_line_id'=>$line->id,'year'=>$year,'month'=>1,'amount_minor'=>1030000]);
        $credit=Invoice::factory()->create(['supplier_id'=>$invoice->supplier_id,'document_type'=>'storno','subtotal_minor'=>50000,'total_minor'=>50000]);
        $creditLine=InvoiceLine::factory()->create([...$dims,'invoice_id'=>$credit->id,'subtotal_minor'=>50000,'total_minor'=>50000,'unit_price_minor'=>50000]);
        InvoiceLineAllocation::factory()->create(['invoice_line_id'=>$creditLine->id,'year'=>$year,'month'=>1,'amount_minor'=>30000]);
        InvoiceLineAllocation::factory()->create(['invoice_line_id'=>$creditLine->id,'year'=>$year,'month'=>2,'amount_minor'=>20000]);
        $query=app(ExpenseVarianceQuery::class);
        $jan=$query->forPeriod(new Period($year,1));
        $this->assertSame(1000000,$jan->actual);
        $this->assertSame(0,$jan->difference());
        $this->assertSame(-20000,$query->forPeriod(new Period($year,2))->actual);
        $this->assertSame(980000,$query->forPeriod(new Period($year))->actual);
        $this->assertSame(-20000,$query->monthly($year)[1]->actual);
        $credit->update(['status'=>'cancelled']);
        $this->assertSame(1030000,$query->forPeriod(new Period($year,1))->actual);
    }

    public function test_income_recognition_uses_only_company_rule_and_actual_dates(): void {
        $admin=$this->admin();
        $income=Income::factory()->create(['date'=>'2025-12-30','received_date'=>'2026-01-03']);
        $unpaid=Income::factory()->create(['date'=>'2025-12-31','received_date'=>null]);
        $recognition=app(IncomeRecognition::class);
        $this->assertSame(2025,$recognition->periodFor($income)->year);
        $this->assertSame(12,$recognition->periodFor($income)->month);
        $this->assertSame(2,$recognition->query(new Period(2025,12))->count());
        $this->assertSame(0,$recognition->query(new Period(2026,1))->count());
        Company::findOrFail(app(CompanyContext::class)->requireId())->update(['income_recognition'=>'received_date']);
        $this->assertSame(2026,$recognition->periodFor($income)->year);
        $this->assertSame(1,$recognition->periodFor($income)->month);
        $this->assertNull($recognition->periodFor($unpaid));
        $this->assertSame(0,$recognition->query(new Period(2025,12))->count());
        $this->assertSame([$income->id],$recognition->query(new Period(2026,1))->pluck('id')->all());
        $income->update(['received_date'=>'2026-02-01']);
        $this->assertSame(2,$recognition->periodFor($income->fresh())->month);
        $this->assertSame(0,$recognition->query(new Period(2026,1))->count());
        $this->assertSame(1,$recognition->query(new Period(2026,2))->count());
        $this->admin('second@example.test');
        Income::factory()->create(['date'=>'2026-02-01']);
        $this->actingAs($admin);
        $this->assertSame(1,$recognition->query(new Period(2026))->count());
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('incomes','year'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('incomes','month'));
    }
}
