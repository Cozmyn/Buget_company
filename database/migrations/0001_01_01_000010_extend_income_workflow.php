<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('incomes',function(Blueprint $t){
            $t->unsignedBigInteger('original_income_id')->nullable();
            $t->unsignedBigInteger('recurrence_source_id')->nullable();
            // The occurrence month is an idempotency key, not the recognition period.
            $t->date('recurrence_month')->nullable();
            $t->foreign(['company_id','original_income_id'],'income_original_fk')->references(['company_id','id'])->on('incomes')->restrictOnDelete();
            $t->foreign(['company_id','recurrence_source_id'],'income_recurrence_fk')->references(['company_id','id'])->on('incomes')->restrictOnDelete();
            $t->unique(['company_id','recurrence_source_id','recurrence_month'],'income_occurrence_uq');
            $t->index(['company_id','source','invoice_number'],'income_number_idx');
        });
    }
    public function down(): void {
        if(\Illuminate\Support\Facades\DB::table('incomes')->whereNotNull('original_income_id')->orWhereNotNull('recurrence_source_id')->exists()) throw new \RuntimeException('Date de storno/recurență existente; rollback distructiv interzis.');
        Schema::table('incomes',function(Blueprint $t){
            $t->dropForeign('income_original_fk');$t->dropForeign('income_recurrence_fk');
            $t->dropUnique('income_occurrence_uq');$t->dropIndex('income_number_idx');
        });
        Schema::table('incomes',fn(Blueprint $t)=>$t->dropColumn(['original_income_id','recurrence_source_id','recurrence_month']));
    }
};
