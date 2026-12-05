<?php
namespace App\Domain\Company;

use App\Domain\Audit\AuditTrail;
use App\Models\{Company,User};
use App\Support\CompanyContext;
use Illuminate\Support\Facades\{DB,Gate,Validator,Hash};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CompanyAdministration
{
    public function current(): Company {
        return Company::findOrFail(app(CompanyContext::class)->requireId());
    }
    /** Existing plans/documents, including cancelled and soft-deleted history, fix the basis. */
    public function statisticalBasisLocked(): bool {
        app(CompanyContext::class)->requireId();
        foreach([\App\Models\BudgetLine::class,\App\Models\Income::class,\App\Models\Expense::class,\App\Models\Invoice::class] as $model)
            if($model::withTrashed()->exists())return true;
        return false;
    }
    public function members() {
        Gate::authorize('manage-company');
        return DB::table('company_users')->join('users','users.id','=','company_users.user_id')
            ->where('company_users.company_id',app(CompanyContext::class)->requireId())
            ->select('users.id','users.name','users.email','company_users.role')->orderBy('users.name')->orderBy('users.id');
    }
    public function saveCompany(array $input): void {
        Gate::authorize('manage-company');
        $data=Validator::make($input,['name'=>'required|string|max:255','tax_id'=>'nullable|string|max:30','address'=>'nullable|string|max:255',
            'income_recognition'=>'required|in:invoice_date,received_date','statistical_basis'=>'sometimes|required|in:gross,net'])->validate();
        DB::transaction(function() use($data){
            $company=Company::whereKey(app(CompanyContext::class)->requireId())->lockForUpdate()->firstOrFail();
            Gate::authorize('manage-company');
            if(isset($data['statistical_basis'])&&$data['statistical_basis']!==$company->statistical_basis&&$this->statisticalBasisLocked())
                throw ValidationException::withMessages(['company.statistical_basis'=>'Baza TVA este blocată: compania are un plan salvat sau documente financiare. Schimbarea ar face planul și istoricul necomparabile.']);
            $before=$company->only(array_keys($data));
            $company->fill($data)->save();
            app(AuditTrail::class)->record('companies',$company->id,'updated',$before,$company->only(array_keys($data)));
        });
    }
    public function saveMember(?int $id,array $input): void {
        Gate::authorize('manage-company');
        $companyId=app(CompanyContext::class)->requireId();
        $input['email']=Str::lower(trim((string)($input['email']??'')));
        $unique=Rule::unique('users','email');
        if($id!==null) $unique->ignore($id);
        $data=Validator::make($input,[
            'name'=>'required|string|max:255','email'=>['required','email','max:255',$unique],
            'role'=>'required|in:admin,user',
            'password'=>[$id===null?'required':'nullable','string','min:12','confirmed'],
        ])->validate();
        DB::transaction(function() use($id,$data,$companyId){
            Company::whereKey($companyId)->lockForUpdate()->firstOrFail();
            Gate::authorize('manage-company');
            $member=$id===null?null:DB::table('company_users')->where('company_id',$companyId)->where('user_id',$id)->lockForUpdate()->first();
            abort_if($id!==null && !$member,404);
            if($id!==null && $id===(int)auth()->id() && $data['role']!=='admin') {
                throw ValidationException::withMessages(['member.role'=>'Nu îți poți retrage propriul rol de administrator.']);
            }
            $user=$member?User::findOrFail($id):new User;
            $before=$member?['name'=>$user->name,'email'=>$user->email,'role'=>$member->role]:[];
            $user->fill(['name'=>$data['name'],'email'=>$data['email']]);
            if(!empty($data['password'])) $user->password=$data['password'];
            $user->save();
            if($member) DB::table('company_users')->where('company_id',$companyId)->where('user_id',$user->id)->update(['role'=>$data['role'],'updated_at'=>now()]);
            else DB::table('company_users')->insert(['company_id'=>$companyId,'user_id'=>$user->id,'role'=>$data['role'],'created_at'=>now(),'updated_at'=>now()]);
            app(AuditTrail::class)->record('company_users',$user->id,$member?'updated':'created',$before,['name'=>$user->name,'email'=>$user->email,'role'=>$data['role']]);
            if(!empty($data['password'])) app(AuditTrail::class)->record('company_users',$user->id,'updated',[],['password_changed'=>true]);
        });
    }
}
