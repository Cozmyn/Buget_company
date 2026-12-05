<?php
use App\Domain\Catalogs\ProvisionDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        DB::table('companies')->select('id')->chunkById(100,function($companies){
            foreach($companies as $company) DB::transaction(fn()=>app(ProvisionDefaults::class)->forNewCompany((int)$company->id));
        });
    }
    // Never delete categories that may already be referenced by transactions.
    public function down(): void {}
};
