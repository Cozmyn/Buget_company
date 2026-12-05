<?php
namespace Database\Seeders;
use App\Actions\Fortify\CreateNewUser;
use App\Models\{BudgetYear,BudgetLine,Department,CostCenter,ExpenseCategory,Supplier,Invoice,InvoiceLine,InvoiceLineAllocation};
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
            $user=app(CreateNewUser::class)->create(['name'=>'Administrator demo','company_name'=>'Atlas Servicii SRL (DEMO)','email'=>$email,'password'=>'Demo-Local-2026!','password_confirmation'=>'Demo-Local-2026!']);
            Auth::setUser($user);
            try {
                $year=now()->year;
                $budget=BudgetYear::create(['year'=>$year]);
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
                        $invoice=Invoice::create(['supplier_id'=>$supplier->id,'number'=>sprintf('DEMO-%d-%02d',$g,$month),'invoice_date'=>sprintf('%04d-%02d-05',$year,$month),'due_date'=>sprintf('%04d-%02d-20',$year,$month),'currency'=>'RON','subtotal_minor'=>$actual,'tax_minor'=>0,'total_minor'=>$actual,'status'=>$month===12?'finalized':'paid']);
                        $line=InvoiceLine::create([...$dims,'invoice_id'=>$invoice->id,'description'=>$categoryName,'quantity'=>'1.0000','unit_price_minor'=>$actual,'subtotal_minor'=>$actual,'tax_minor'=>0,'total_minor'=>$actual]);
                        InvoiceLineAllocation::create(['invoice_line_id'=>$line->id,'year'=>$year,'month'=>$month,'amount_minor'=>$actual]);
                    }
                }
            } finally { Auth::forgetGuards(); }
        });
    }
}
