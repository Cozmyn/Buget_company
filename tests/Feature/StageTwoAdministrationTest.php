<?php
namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Domain\Catalogs\{CatalogService,DefaultTaxonomy};
use App\Domain\Company\CompanyAdministration;
use App\Livewire\Pages\{Catalogs,Settings};
use App\Models\{AuditLog,Company,Customer,Department,CostCenter,ExpenseCategory,IncomeCategory,Invoice,InvoiceLineAllocation,Supplier,User};
use App\Support\CompanyContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Gate,Hash};
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

final class StageTwoAdministrationTest extends TestCase
{
    use RefreshDatabase;
    private function admin(string $email): User {
        $user=app(CreateNewUser::class)->create(['name'=>'Administrator','company_name'=>$email,'statistical_basis'=>'gross','email'=>$email,'password'=>'Test-Local-2026!','password_confirmation'=>'Test-Local-2026!']);
        $this->actingAs($user);
        return $user;
    }
    private function addMember(string $email): User {
        app(CompanyAdministration::class)->saveMember(null,['name'=>'Utilizator test','email'=>$email,'role'=>'user','password'=>'Test-Local-2026!','password_confirmation'=>'Test-Local-2026!']);
        return User::where('email',$email)->firstOrFail();
    }
    public function test_default_taxonomy_is_exact_and_isolated(): void {
        $a=$this->admin('a@example.test');
        $this->assertSame(82,ExpenseCategory::count());
        $this->assertSame(15,IncomeCategory::count());
        foreach([[ExpenseCategory::class,DefaultTaxonomy::EXPENSE],[IncomeCategory::class,DefaultTaxonomy::INCOME]] as [$model,$groups]){
            foreach($groups as $group=>$children){
                $root=$model::whereNull('parent_id')->where('name',$group)->firstOrFail();
                $this->assertSame(collect($children)->sort()->values()->all(),$model::where('parent_id',$root->id)->pluck('name')->sort()->values()->all());
            }
        }
        $old=ExpenseCategory::where('name','Materii prime')->firstOrFail();
        $this->admin('b@example.test');
        $this->assertSame(82,ExpenseCategory::count());
        $this->assertNull(ExpenseCategory::find($old->id));
        $this->actingAs($a);
        $this->assertNotNull(ExpenseCategory::find($old->id));
    }
    public function test_catalog_admin_can_create_rename_deactivate_and_audit(): void {
        $this->withoutVite();
        $this->admin('a@example.test');
        $component=Livewire::test(Catalogs::class)->call('selectCatalog','suppliers')->call('newRecord')
            ->set('form.name','Furnizor test')->set('form.tax_id','RO123456')->call('save')->assertHasNoErrors()->assertDispatched('toast');
        $supplier=Supplier::where('name','Furnizor test')->firstOrFail();
        $component->call('edit',$supplier->id)->set('form.name','Furnizor actualizat')->set('form.active',false)->call('save')->assertHasNoErrors();
        $this->assertSame('Furnizor actualizat',$supplier->fresh()->name);
        $this->assertFalse((bool)$supplier->fresh()->active);
        $this->assertDatabaseHas('audit_logs',['company_id'=>app(CompanyContext::class)->requireId(),'user_id'=>auth()->id(),'entity'=>'suppliers','entity_id'=>$supplier->id,'field'=>'name','old_value'=>'Furnizor test','new_value'=>'Furnizor actualizat']);
        $component->set('search','actualizat')->assertSee('Furnizor actualizat')->set('status','active')->assertSee('Nu există rezultate');
    }
    public function test_invalid_cross_company_parent_and_department_are_rejected(): void {
        $a=$this->admin('a@example.test');
        $foreignParent=ExpenseCategory::whereNull('parent_id')->firstOrFail();
        $foreignDepartment=Department::create(['name'=>'Departament străin']);
        $this->admin('b@example.test');
        $service=app(CatalogService::class);
        foreach([['expenses',['parent_id'=>$foreignParent->id]],['centers',['department_id'=>$foreignDepartment->id]]] as [$type,$extra]){
            try {
                $service->save($type,null,['name'=>'Invalid','active'=>true,...$extra]);
                $this->fail('Cross-company catalog reference should fail.');
            } catch(ValidationException $e) { $this->assertNotEmpty($e->errors()); }
        }
        $this->assertSame(0,CostCenter::count());
    }
    public function test_category_cannot_be_its_own_parent_or_disable_active_children(): void {
        $this->admin('a@example.test');
        $root=ExpenseCategory::whereNull('parent_id')->firstOrFail();
        $service=app(CatalogService::class);
        foreach([['active'=>true,'parent_id'=>$root->id],['active'=>false,'parent_id'=>null]] as $input){
            try {
                $service->save('expenses',$root->id,['name'=>$root->name,...$input]);
                $this->fail('Invalid hierarchy change.');
            } catch(ValidationException $e) { $this->assertNotEmpty($e->errors()); }
        }
    }
    public function test_member_can_consult_but_cannot_manage_catalogs_or_company(): void {
        $this->withoutVite();
        $this->admin('a@example.test');
        $member=$this->addMember('member@example.test');
        $this->actingAs($member);
        $this->get('/nomenclatoare')->assertOk()->assertSee('Consultare nomenclator');
        $this->get('/setari')->assertOk()->assertSee('Doar consultare');
        Livewire::test(Catalogs::class)->call('newRecord')->assertForbidden();
        Livewire::test(Catalogs::class)->call('save')->assertForbidden();
        Livewire::test(Settings::class)->call('addMember')->assertForbidden();
        Livewire::test(Settings::class)->call('saveCompany')->assertForbidden();
        $this->assertFalse(Gate::allows('manage-budget'));
        $this->assertTrue(Gate::allows('record-finance'));
    }
    public function test_company_admin_updates_settings_creates_user_and_audits_without_password(): void {
        $this->withoutVite();
        $admin=$this->admin('a@example.test');
        $id=app(CompanyContext::class)->requireId();
        $settings=Livewire::test(Settings::class)->set('company.name','Companie actualizată')->set('company.income_recognition','received_date')
            ->call('saveCompany')->assertHasNoErrors()->assertDispatched('toast');
        $this->assertDatabaseHas('companies',['id'=>$id,'name'=>'Companie actualizată','income_recognition'=>'received_date']);
        $settings->call('addMember')->set('member.name','Utilizator nou')->set('member.email','member@example.test')
            ->set('member.role','user')->set('member.password','Test-Local-2026!')->set('member.password_confirmation','Test-Local-2026!')
            ->call('saveMember')->assertHasNoErrors()->assertDispatched('toast');
        $user=User::where('email','member@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('Test-Local-2026!',$user->password));
        $this->assertDatabaseHas('company_users',['company_id'=>$id,'user_id'=>$user->id,'role'=>'user']);
        $this->assertDatabaseMissing('audit_logs',['field'=>'password']);
        $this->assertDatabaseMissing('audit_logs',['new_value'=>'Test-Local-2026!']);
        $settings->call('editMember',$admin->id)->set('member.role','user')->call('saveMember')->assertHasErrors(['member.role']);
    }
    public function test_cross_company_records_and_user_management_are_not_accessible(): void {
        $this->withoutVite();
        $a=$this->admin('a@example.test');
        $supplier=Supplier::create(['name'=>'Furnizor privat']);
        $foreign=$this->admin('b@example.test');
        Livewire::test(Catalogs::class)->call('selectCatalog','suppliers')->call('edit',$supplier->id)->assertStatus(404);
        Livewire::test(Settings::class)->call('editMember',$a->id)->assertStatus(404);
        $this->assertFalse(Gate::allows('view',$supplier));
        $this->assertSame(0,Supplier::count());
        $this->assertSame(0,AuditLog::where('entity','suppliers')->count());
    }
    public function test_financial_factories_preserve_tenant_relations_and_audit(): void {
        $this->admin('a@example.test');
        $allocation=InvoiceLineAllocation::factory()->create();
        $invoice=Invoice::firstOrFail();
        $invoice->update(['status'=>'paid']);
        $this->assertSame(app(CompanyContext::class)->requireId(),$allocation->company_id);
        $this->assertDatabaseHas('audit_logs',['entity'=>'invoices','entity_id'=>$invoice->id,'field'=>'status','old_value'=>'finalized','new_value'=>'paid']);
        $this->assertSame(125000,$allocation->amount_minor);
    }
}
