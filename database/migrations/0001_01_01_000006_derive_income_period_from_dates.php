<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('incomes',fn(Blueprint $t)=>$t->dropIndex('income_period_idx'));
        Schema::table('incomes',fn(Blueprint $t)=>$t->dropColumn(['year','month']));
        Schema::table('incomes',function(Blueprint $t){
            $t->index(['company_id','date','status'],'income_invoice_date_idx');
            $t->index(['company_id','received_date','status'],'income_received_date_idx');
        });
    }
    public function down(): void {
        Schema::table('incomes',function(Blueprint $t){
            $t->dropIndex('income_invoice_date_idx');
            $t->dropIndex('income_received_date_idx');
            $t->unsignedSmallInteger('year')->nullable();
            $t->unsignedTinyInteger('month')->nullable();
        });
        Schema::table('incomes',fn(Blueprint $t)=>$t->index(['company_id','year','month','status'],'income_period_idx'));
    }
};
