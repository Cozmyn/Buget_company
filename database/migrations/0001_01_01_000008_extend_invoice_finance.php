<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('invoices',function(Blueprint $t){
            $t->unsignedBigInteger('exchange_rate_micros')->default(1000000);
            $t->unsignedBigInteger('original_invoice_id')->nullable();
            $t->foreign(['company_id','original_invoice_id'],'inv_original_fk')->references(['company_id','id'])->on('invoices')->restrictOnDelete();
        });
        Schema::table('invoice_lines',fn(Blueprint $t)=>$t->unsignedSmallInteger('vat_basis_points')->default(0));
        Schema::table('expenses',function(Blueprint $t){
            $t->unsignedBigInteger('original_expense_id')->nullable();
            $t->foreign(['company_id','original_expense_id'],'expense_original_fk')->references(['company_id','id'])->on('expenses')->restrictOnDelete();
        });
    }
    public function down(): void {
        // Never discard currency or correction references on an occupied database.
        if(\Illuminate\Support\Facades\DB::table('invoices')->where('exchange_rate_micros','<>',1000000)->orWhereNotNull('original_invoice_id')->exists()
            || \Illuminate\Support\Facades\DB::table('expenses')->whereNotNull('original_expense_id')->exists()
            || \Illuminate\Support\Facades\DB::table('invoice_lines')->where('vat_basis_points','<>',0)->exists()) throw new \RuntimeException('Date financiare existente: rollback distructiv interzis.');
        Schema::table('expenses',fn(Blueprint $t)=>$t->dropForeign('expense_original_fk'));
        Schema::table('expenses',fn(Blueprint $t)=>$t->dropColumn('original_expense_id'));
        Schema::table('invoice_lines',fn(Blueprint $t)=>$t->dropColumn('vat_basis_points'));
        Schema::table('invoices',fn(Blueprint $t)=>$t->dropForeign('inv_original_fk'));
        Schema::table('invoices',fn(Blueprint $t)=>$t->dropColumn(['exchange_rate_micros','original_invoice_id']));
    }
};
