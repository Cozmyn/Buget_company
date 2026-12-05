<?php
namespace Database\Seeders;
use App\Actions\Fortify\CreateNewUser;
use App\Models\{BudgetYear,BudgetLine,Department,CostCenter,ExpenseCategory,Supplier,Invoice,InvoiceLine,InvoiceLineAllocation,Income,IncomeCategory,Customer,InvoicePayment,Expense};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
final class DemoSeeder extends Seeder
{
    public function run(): void {
        if (!app()->environment('local','testing')) throw new \LogicException('Datele demo sunt permise numai local sau în testing.');
        $email='demo@example.test';
        if (DB::table('users')->where('email',$email)->exists()) {
            $this->command?->warn('Contul demonstrativ există deja. Nu duplicăm datele.');
            return;
        }
        DB::transaction(function() use ($email){
            $user=app(CreateNewUser::class)->create(['name'=>'Administrator demo','company_name'=>'Atlas Servicii SRL (DEMO)','statistical_basis'=>'gross','email'=>$email,'password'=>'Demo-Local-2026!','password_confirmation'=>'Demo-Local-2026!']);
            Auth::setUser($user);
            try {
                $year=now()->year;
                $budget=BudgetYear::create(['year'=>$year]);
                $previous=BudgetYear::create(['year'=>$year-1]);
                $groups=[
                    ['Operațiuni','Producție','Materii prime','Materiale Nord (DEMO)',2200000],
                    ['Resurse umane','Personal','Salarii','Servicii Personal (DEMO)',4500000],
                    ['Comercial','Marketing','Publicitate online','Promovare Digitală (DEMO)',900000],
                    ['Tehnologie','IT','Abonamente SaaS','Soluții Software (DEMO)',620000],
                    ['Administrativ','Sediu','Chirie birou','Imobiliare (DEMO)',780000],
                    ['Logistică','Transport','Combustibil','Transporturi (DEMO)',420000],
                    ['Administrativ','Utilități','Internet și telefonie','Telecom (DEMO)',150000],
                ];
                foreach($groups as $g=>[$d,$c,$categoryName,$supplierName,$base]){
                    $department=Department::firstOrCreate(['name'=>$d]);
                    $center=CostCenter::create(['name'=>$c,'department_id'=>$department->id]);
                    $category=ExpenseCategory::where('name',$categoryName)->firstOrFail();
                    $supplier=Supplier::create(['name'=>$supplierName]);
                    $dims=['department_id'=>$department->id,'cost_center_id'=>$center->id,'expense_category_id'=>$category->id];
                    foreach(range(1,12) as $month){
                        $planned=$base+intdiv($base*($month-1),60);
                        $factor=[91,104,97,88,113,99,95,108,94,101,92,106][($month+$g-1)%12];
                        $actual=intdiv($planned*$factor,100);
                        BudgetLine::create([...$dims,'budget_year_id'=>$budget->id,'month'=>$month,'amount_minor'=>$planned]);
                        BudgetLine::create([...$dims,'budget_year_id'=>$previous->id,'month'=>$month,'amount_minor'=>intdiv($planned*94,100)]);
                        $invoice=Invoice::create(['supplier_id'=>$supplier->id,'number'=>sprintf('DEMO-%d-%02d',$g,$month),'invoice_date'=>sprintf('%04d-%02d-05',$year,$month),'due_date'=>sprintf('%04d-%02d-20',$year,$month),'currency'=>'RON','subtotal_minor'=>$actual,'tax_minor'=>0,'total_minor'=>$actual,'status'=>$month===12?'finalized':'paid']);
                        if($invoice->status==='paid') InvoicePayment::create(['invoice_id'=>$invoice->id,'date'=>sprintf('%04d-%02d-15',$year,$month),'amount_minor'=>$actual,'method'=>'transfer','account'=>'Cont demo']);
                        $line=InvoiceLine::create([...$dims,'invoice_id'=>$invoice->id,'description'=>$categoryName,'quantity'=>'1.0000','unit_price_minor'=>$actual,'subtotal_minor'=>$actual,'tax_minor'=>0,'total_minor'=>$actual]);
                        InvoiceLineAllocation::create(['invoice_line_id'=>$line->id,'year'=>$year,'month'=>$month,'amount_minor'=>$actual]);
                    }
                }
                // Rich local-only planning fixture in the default department and center.
                $department=Department::where('name','Administrativ')->firstOrFail();
                $center=CostCenter::where('name','Sediu')->where('department_id',$department->id)->firstOrFail();
                $supplier=Supplier::create(['name'=>'Servicii Sediu (DEMO)']);
                foreach(['Utilități birou'=>340000,'Consumabile birou'=>125000,'Curățenie'=>210000,'Licențe software'=>265000,'Mentenanță IT'=>180000] as $categoryName=>$base){
                    $category=ExpenseCategory::where('name',$categoryName)->firstOrFail();
                    $dims=['department_id'=>$department->id,'cost_center_id'=>$center->id,'expense_category_id'=>$category->id];
                    foreach(range(1,12) as $month){
                        $planned=$base+intdiv($base*($month-1),72);
                        $actual=intdiv($planned*[87,101,108,94,105,82,92,115,96,98,91,107][($month+$category->id)%12],100);
                        BudgetLine::create([...$dims,'budget_year_id'=>$budget->id,'month'=>$month,'amount_minor'=>$planned]);
                        BudgetLine::create([...$dims,'budget_year_id'=>$previous->id,'month'=>$month,'amount_minor'=>intdiv($planned*94,100)]);
                        $invoice=Invoice::create(['supplier_id'=>$supplier->id,'number'=>'DEMO-S-'.$category->id.'-'.$month,'invoice_date'=>sprintf('%04d-%02d-05',$year,$month),'due_date'=>sprintf('%04d-%02d-20',$year,$month),'currency'=>'RON','subtotal_minor'=>$actual,'tax_minor'=>0,'total_minor'=>$actual,'status'=>'finalized']);
                        $line=InvoiceLine::create([...$dims,'invoice_id'=>$invoice->id,'description'=>$categoryName,'quantity'=>'1.0000','unit_price_minor'=>$actual,'subtotal_minor'=>$actual,'tax_minor'=>0,'total_minor'=>$actual]);
                        InvoiceLineAllocation::create(['invoice_line_id'=>$line->id,'year'=>$year,'month'=>$month,'amount_minor'=>$actual]);
                    }
                }
                foreach(range(1,12) as $month){
                    $cat=ExpenseCategory::where('name','Consumabile birou')->firstOrFail();
                    Expense::create(['department_id'=>$department->id,'cost_center_id'=>$center->id,'expense_category_id'=>$cat->id,'date'=>sprintf('%04d-%02d-18',$year,$month),'year'=>$year,'month'=>$month,'description'=>'Consumabile locale (DEMO)','amount_minor'=>12500+$month*100,'tax_minor'=>0,'status'=>'finalized']);
                }
                // Local-only due dates relative to today: the dashboard's fixed 14-day window.
                $dueSupplier=Supplier::where('name','Servicii Sediu (DEMO)')->firstOrFail();
                $dueCategory=ExpenseCategory::where('name','Utilități birou')->firstOrFail();
                foreach([2,4,7,10,13,16] as $idx=>$days){
                    $value=85000+$idx*11250;
                    $currency=['RON','EUR','USD','GBP','CHF','RON'][$idx];$rate=['RON'=>1000000,'EUR'=>5000000,'USD'=>4500000,'GBP'=>5800000,'CHF'=>5300000][$currency];
                    $ron=intdiv($value*$rate+500000,1000000);
                    $invoice=Invoice::create(['supplier_id'=>$dueSupplier->id,'number'=>'DEMO-SCADENT-'.$idx,'invoice_date'=>now()->toDateString(),'due_date'=>now()->addDays($days)->toDateString(),'currency'=>$currency,'exchange_rate_micros'=>$rate,'subtotal_minor'=>$value,'tax_minor'=>0,'total_minor'=>$value,'status'=>'finalized']);
                    $line=InvoiceLine::create(['invoice_id'=>$invoice->id,'department_id'=>$department->id,'cost_center_id'=>$center->id,'expense_category_id'=>$dueCategory->id,'description'=>'Servicii scadente (DEMO)','quantity'=>'1.0000','unit_price_minor'=>$value,'subtotal_minor'=>$value,'tax_minor'=>0,'total_minor'=>$value]);
                    InvoiceLineAllocation::create(['invoice_line_id'=>$line->id,'year'=>$year,'month'=>now()->month,'amount_minor'=>$ron,'net_amount_minor'=>$ron]);
                }
                $customer=Customer::create(['name'=>'Partener Comercial (DEMO)']);
                foreach(['Vânzări servicii'=>17000000,'Contracte lunare / abonamente'=>6500000] as $categoryName=>$base){
                    $category=IncomeCategory::where('name',$categoryName)->firstOrFail();
                    $dims=['department_id'=>$department->id,'cost_center_id'=>$center->id,'income_category_id'=>$category->id];
                    foreach(range(1,12) as $month){
                        $planned=$base+intdiv($base*($month-1),60);
                        $actual=intdiv($planned*[96,108,94,102,105,98,111,93,104,101,97,109][$month-1],100);
                        BudgetLine::create([...$dims,'budget_year_id'=>$budget->id,'month'=>$month,'amount_minor'=>$planned]);
                        BudgetLine::create([...$dims,'budget_year_id'=>$previous->id,'month'=>$month,'amount_minor'=>intdiv($planned*94,100)]);
                        Income::create([...$dims,'customer_id'=>$customer->id,'source'=>'invoice','invoice_number'=>'DEMO-V-'.$category->id.'-'.$month,'date'=>sprintf('%04d-%02d-10',$year,$month),'received_date'=>$month<12&&sprintf('%04d-%02d-25',$year,$month)<=now()->toDateString()?sprintf('%04d-%02d-25',$year,$month):null,'description'=>$categoryName,'amount_minor'=>$actual,'tax_minor'=>0,'status'=>'finalized']);
                    }
                }
            } finally { Auth::forgetGuards(); }
        });
    }
}
