<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private function tenant(Blueprint $t): void {
        $t->id();
        $t->foreignId('company_id')->constrained()->restrictOnDelete();
        $t->unique(['company_id','id']);
        $t->timestamps();
    }
    public function up(): void {
        Schema::create('departments',function(Blueprint $t){
            $this->tenant($t); $t->string('name'); $t->boolean('active')->default(true);
            $t->unique(['company_id','name']);
        });
        Schema::create('cost_centers',function(Blueprint $t){
            $this->tenant($t); $t->unsignedBigInteger('department_id');
            $t->string('name'); $t->boolean('active')->default(true);
            $t->unique(['company_id','department_id','id'],'cc_tenant_department_id_uq');
            $t->foreign(['company_id','department_id'],'cc_tenant_department_fk')->references(['company_id','id'])->on('departments')->restrictOnDelete();
        });
        foreach(['income_categories','expense_categories'] as $table) {
            Schema::create($table,function(Blueprint $t) use ($table){
                $this->tenant($t); $t->string('name');
                $t->unsignedBigInteger('parent_id')->nullable(); $t->boolean('active')->default(true);
                $t->foreign(['company_id','parent_id'], $table.'_parent_fk')->references(['company_id','id'])->on($table)->restrictOnDelete();
            });
        }
        Schema::create('suppliers',function(Blueprint $t){
            $this->tenant($t); $t->string('name'); $t->string('tax_id',30)->nullable();
            $t->boolean('active')->default(true);
        });
        Schema::create('budget_years',function(Blueprint $t){
            $this->tenant($t); $t->unsignedSmallInteger('year'); $t->softDeletes();
            $t->unique(['company_id','year']);
        });
        Schema::create('budget_lines',function(Blueprint $t){
            $this->tenant($t); $t->unsignedBigInteger('budget_year_id');
            $t->unsignedTinyInteger('month'); $t->unsignedBigInteger('department_id');
            $t->unsignedBigInteger('cost_center_id');
            $t->unsignedBigInteger('expense_category_id')->nullable();
            $t->unsignedBigInteger('income_category_id')->nullable();
            $t->unsignedBigInteger('amount_minor'); $t->softDeletes();
            $t->foreign(['company_id','budget_year_id'],'bl_year_fk')->references(['company_id','id'])->on('budget_years')->restrictOnDelete();
            $t->foreign(['company_id','department_id','cost_center_id'],'bl_center_fk')->references(['company_id','department_id','id'])->on('cost_centers')->restrictOnDelete();
            $t->foreign(['company_id','expense_category_id'],'bl_expense_fk')->references(['company_id','id'])->on('expense_categories')->restrictOnDelete();
            $t->foreign(['company_id','income_category_id'],'bl_income_fk')->references(['company_id','id'])->on('income_categories')->restrictOnDelete();
            $t->unique(['company_id','budget_year_id','month','department_id','cost_center_id','expense_category_id'],'bl_expense_uq');
            $t->unique(['company_id','budget_year_id','month','department_id','cost_center_id','income_category_id'],'bl_income_uq');
            $t->index(['company_id','budget_year_id','month'],'bl_period_idx');
        });
        Schema::create('invoices',function(Blueprint $t){
            $this->tenant($t); $t->unsignedBigInteger('supplier_id');
            $t->string('supplier_tax_id',30)->nullable(); $t->string('number',100);
            $t->date('invoice_date'); $t->date('due_date')->nullable();
            $t->char('currency',3)->default('RON');
            $t->unsignedBigInteger('subtotal_minor'); $t->unsignedBigInteger('tax_minor'); $t->unsignedBigInteger('total_minor');
            $t->string('status',24)->default('draft'); $t->softDeletes();
            $t->foreign(['company_id','supplier_id'],'inv_supplier_fk')->references(['company_id','id'])->on('suppliers')->restrictOnDelete();
            $t->unique(['company_id','supplier_id','number'],'inv_number_uq');
            $t->index(['company_id','status','due_date'],'inv_due_idx');
        });
        Schema::create('invoice_lines',function(Blueprint $t){
            $this->tenant($t); $t->unsignedBigInteger('invoice_id');
            $t->string('description'); $t->unsignedBigInteger('expense_category_id');
            $t->unsignedBigInteger('department_id'); $t->unsignedBigInteger('cost_center_id');
            $t->decimal('quantity',14,4); $t->unsignedBigInteger('unit_price_minor');
            $t->unsignedBigInteger('subtotal_minor'); $t->unsignedBigInteger('tax_minor'); $t->unsignedBigInteger('total_minor');
            $t->softDeletes();
            $t->foreign(['company_id','invoice_id'],'il_invoice_fk')->references(['company_id','id'])->on('invoices')->restrictOnDelete();
            $t->foreign(['company_id','department_id','cost_center_id'],'il_center_fk')->references(['company_id','department_id','id'])->on('cost_centers')->restrictOnDelete();
            $t->foreign(['company_id','expense_category_id'],'il_category_fk')->references(['company_id','id'])->on('expense_categories')->restrictOnDelete();
        });
        Schema::create('invoice_line_allocations',function(Blueprint $t){
            $this->tenant($t); $t->unsignedBigInteger('invoice_line_id');
            $t->unsignedSmallInteger('year'); $t->unsignedTinyInteger('month');
            // RON bani attributed to this month, even when future source invoices use other currencies.
            $t->unsignedBigInteger('amount_minor'); $t->softDeletes();
            $t->foreign(['company_id','invoice_line_id'],'ila_line_fk')->references(['company_id','id'])->on('invoice_lines')->restrictOnDelete();
            $t->unique(['company_id','invoice_line_id','year','month'],'ila_month_uq');
            $t->index(['company_id','year','month'],'ila_period_idx');
        });
    }
    public function down(): void {
        foreach(['invoice_line_allocations','invoice_lines','invoices','budget_lines','budget_years','suppliers','expense_categories','income_categories','cost_centers','departments'] as $table) Schema::dropIfExists($table);
    }
};
