<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('budget_month_locks',function(Blueprint $t){
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('budget_year_id');
            $t->unsignedTinyInteger('month');
            $t->boolean('closed')->default(false);
            $t->timestamps();
            $t->foreign(['company_id','budget_year_id'],'bml_year_fk')->references(['company_id','id'])->on('budget_years')->restrictOnDelete();
            $t->unique(['company_id','budget_year_id','month'],'bml_month_uq');
        });
    }
    public function down(): void { Schema::dropIfExists('budget_month_locks'); }
};
