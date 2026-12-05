<?php
namespace App\Actions\Fortify;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\CreatesNewUsers;
final class CreateNewUser implements CreatesNewUsers
{
    public function create(array $input): User {
        Validator::make($input,[
            'name'=>['required','string','max:255'],
            'company_name'=>['required','string','max:255'],
            'statistical_basis'=>['required','in:gross,net'],
            'email'=>['required','email','max:255','unique:users,email'],
            'password'=>['required','string','min:12','confirmed'],
        ])->validate();
        return DB::transaction(function() use ($input){
            $user=User::create(['name'=>$input['name'],'email'=>Str::lower($input['email']),'password'=>$input['password']]);
            $company=DB::table('companies')->insertGetId(['name'=>$input['company_name'],'statistical_basis'=>$input['statistical_basis'],'created_at'=>now(),'updated_at'=>now()]);
            DB::table('company_users')->insert(['company_id'=>$company,'user_id'=>$user->id,'role'=>'admin','created_at'=>now(),'updated_at'=>now()]);
            app(\App\Domain\Catalogs\ProvisionDefaults::class)->forNewCompany($company);
            return $user;
        });
    }
}
