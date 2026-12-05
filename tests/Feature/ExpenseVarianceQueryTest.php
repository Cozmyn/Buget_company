<?php
namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Domain\Budget\ExpenseVarianceQuery;
use App\Models\{BudgetYear,BudgetLine,Department,CostCenter,ExpenseCategory,Supplier,Invoice,InvoiceLine,InvoiceLineAllocation};
use App\Support\Period;
use App\Support\CompanyContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class ExpenseVarianceQueryTest extends TestCase
{
    use RefreshDatabase;
    private function tenant(string $email): array {
        $user=app(CreateNewUser::class)->create(['name'=>'Test','company_name'=>$email,'statistical_basis'=>'gross','email'=>$email,'password'=>'TestPassword123!','password_confirmation'=>'TestPassword123!']);
        $this->actingAs($user);
        $department=Department::create(['name'=>'Administrativ']);
        $center=CostCenter::create(['name'=>'Sediu','department_id'=>$department->id]);
        $category=ExpenseCategory::create(['name'=>'Chirie']);
        $supplier=Supplier::create(['name'=>'Furnizor']);
        $budget=BudgetYear::create(['year'=>2026]);
        $dims=['department_id'=>$department->id,'cost_center_id'=>$center->id,'expense_category_id'=>$category->id];
        $line=BudgetLine::create([...$dims,'budget_year_id'=>$budget->id,'month'=>1,'amount_minor'=>1000000]);
        return compact('user','department','center','category','supplier','budget','dims','line');
    }
    private function invoice(array $tenant,string $number,string $status,int $amount,int $month=1): Invoice {
        $invoice=Invoice::create(['supplier_id'=>$tenant['supplier']->id,'number'=>$number,'invoice_date'=>'2026-01-03','currency'=>'RON','subtotal_minor'=>$amount,'tax_minor'=>0,'total_minor'=>$amount,'status'=>$status]);
        $line=InvoiceLine::create([...$tenant['dims'],'invoice_id'=>$invoice->id,'description'=>'Servicii','quantity'=>'1.0000','unit_price_minor'=>$amount,'subtotal_minor'=>$amount,'tax_minor'=>0,'total_minor'=>$amount]);
        InvoiceLineAllocation::create(['invoice_line_id'=>$line->id,'year'=>2026,'month'=>$month,'amount_minor'=>$amount]);
        return $invoice;
    }
    public function test_variance_excludes_other_company_drafts_cancelled_and_deleted(): void {
        $a=$this->tenant('a@example.test');
        $this->invoice($a,'A-1','finalized',880000);
        $this->invoice($a,'A-2','partially_paid',150000);
        $this->invoice($a,'A-3','draft',700000);
        $this->invoice($a,'A-4','cancelled',500000);
        $this->invoice($a,'A-5','paid',10000)->delete();
        $this->invoice($a,'A-6','paid',70000,2);
        $b=$this->tenant('b@example.test');
        $this->invoice($b,'B-1','paid',9999999);
        $this->assertNull(BudgetLine::find($a['line']->id));
        $this->actingAs($a['user']);
        $v=app(ExpenseVarianceQuery::class)->forPeriod(new Period(2026,1));
        $this->assertSame(1000000,$v->planned);
        $this->assertSame(1030000,$v->actual);
        $this->assertSame(30000,$v->difference());
        $this->assertSame('overrun',$v->status());
        $this->assertSame(1100000,app(ExpenseVarianceQuery::class)->forPeriod(new Period(2026))->actual);
        $this->assertSame(70000,app(ExpenseVarianceQuery::class)->monthly(2026)[1]->actual);
        $this->assertSame(0,app(ExpenseVarianceQuery::class)->forPeriod(new Period(2026,1),category:$b['category']->id)->actual);
    }
    public function test_one_invoice_is_allocated_once_across_months_and_excludes_deleted_lines(): void {
        $a=$this->tenant('a@example.test');
        $invoice=$this->invoice($a,'A-1','finalized',100000);
        $line=InvoiceLine::where('invoice_id',$invoice->id)->firstOrFail();
        $jan=InvoiceLineAllocation::where('invoice_line_id',$line->id)->firstOrFail();
        $jan->update(['amount_minor'=>40000]);
        InvoiceLineAllocation::create(['invoice_line_id'=>$line->id,'year'=>2026,'month'=>2,'amount_minor'=>60000]);
        $query=app(ExpenseVarianceQuery::class);
        $this->assertSame(40000,$query->forPeriod(new Period(2026,1))->actual);
        $this->assertSame(60000,$query->forPeriod(new Period(2026,2))->actual);
        $this->assertSame(100000,$query->forPeriod(new Period(2026))->actual);
        $line->delete();
        $this->assertSame(0,$query->forPeriod(new Period(2026))->actual);
    }
    public function test_company_cannot_be_changed_on_existing_record(): void {
        $a=$this->tenant('a@example.test');
        $b=$this->tenant('b@example.test');
        $foreignId=app(CompanyContext::class)->requireId();
        $this->actingAs($a['user']);
        $this->expectException(AuthorizationException::class);
        $a['line']->forceFill(['company_id'=>$foreignId])->save();
    }
    public function test_cross_company_foreign_key_is_rejected(): void {
        $a=$this->tenant('a@example.test');
        $b=$this->tenant('b@example.test');
        $this->actingAs($a['user']);
        $this->expectException(QueryException::class);
        CostCenter::create(['name'=>'Invalid','department_id'=>$b['department']->id]);
    }
    public function test_no_tenant_context_does_not_expose_rows(): void {
        $this->tenant('a@example.test');
        Auth::logout();
        $this->assertSame(0,BudgetLine::count());
        $this->expectException(AuthorizationException::class);
        Department::create(['name'=>'Invalid']);
    }
}
