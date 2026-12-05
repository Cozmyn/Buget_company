<?php
namespace App\Livewire\Pages;

use App\Domain\Company\CompanyAdministration;
use App\Livewire\Workspace;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

final class Settings extends Workspace
{
    use WithPagination;
    protected const SECTION='setari';
    protected const VIEW='livewire.pages.settings';
    public array $company=['name'=>'','tax_id'=>'','address'=>'','income_recognition'=>'invoice_date','statistical_basis'=>'gross'];
    public array $member=['name'=>'','email'=>'','role'=>'user','password'=>'','password_confirmation'=>''];
    #[Locked] public ?int $editingMember=null;
    public bool $memberOpen=false;
    public function mount(): void {
        parent::mount();
        $this->company=app(CompanyAdministration::class)->current()->only(array_keys($this->company));
    }
    public function saveCompany(): void {
        Gate::authorize('manage-company');
        $this->validate(['company.name'=>'required|string|max:255','company.tax_id'=>'nullable|string|max:30','company.address'=>'nullable|string|max:255',
            'company.income_recognition'=>'required|in:invoice_date,received_date','company.statistical_basis'=>'required|in:gross,net']);
        app(CompanyAdministration::class)->saveCompany($this->company);
        $this->dispatch('toast',message:'Setările companiei au fost salvate.');
    }
    public function addMember(): void {
        Gate::authorize('manage-company');
        $this->closeMember(); $this->memberOpen=true;
    }
    public function editMember(int $id): void {
        Gate::authorize('manage-company');
        $m=app(CompanyAdministration::class)->members()->where('users.id',$id)->first();
        abort_unless($m,404);
        $this->resetValidation(); $this->editingMember=$id; $this->memberOpen=true;
        $this->member=['name'=>$m->name,'email'=>$m->email,'role'=>$m->role,'password'=>'','password_confirmation'=>''];
    }
    public function closeMember(): void {
        $this->memberOpen=false; $this->editingMember=null; $this->reset('member'); $this->resetValidation();
    }
    public function saveMember(): void {
        Gate::authorize('manage-company');
        $this->member['email']=mb_strtolower(trim($this->member['email']));
        $unique=Rule::unique('users','email');
        if($this->editingMember!==null) $unique->ignore($this->editingMember);
        try {
        $this->validate(['member.name'=>'required|string|max:255','member.email'=>['required','email','max:255',$unique],
            'member.role'=>'required|in:admin,user','member.password'=>[$this->editingMember===null?'required':'nullable','string','min:12','confirmed']]);
        app(CompanyAdministration::class)->saveMember($this->editingMember,$this->member);
        } finally {
            $this->member['password']=''; $this->member['password_confirmation']='';
        }
        $this->closeMember(); $this->dispatch('toast',message:'Utilizatorul a fost salvat.');
    }
    protected function pageData(): array {
        $service=app(CompanyAdministration::class);
        $admin=Gate::allows('manage-company');
        return ['canManage'=>$admin,'members'=>$admin?$service->members()->paginate(25):null,'currentCompany'=>$service->current(),'statisticalBasisLocked'=>$service->statisticalBasisLocked()];
    }
}
