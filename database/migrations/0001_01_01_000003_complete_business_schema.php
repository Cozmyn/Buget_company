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
    private function dimension(Blueprint $t,string $category,string $prefix): void {
        $t->unsignedBigInteger('department_id');
        $t->unsignedBigInteger('cost_center_id');
        $t->unsignedBigInteger($category.'_category_id');
        $t->foreign(['company_id','department_id','cost_center_id'],$prefix.'_center_fk')
            ->references(['company_id','department_id','id'])->on('cost_centers')->restrictOnDelete();
        $t->foreign(['company_id',$category.'_category_id'],$prefix.'_category_fk')
            ->references(['company_id','id'])->on($category.'_categories')->restrictOnDelete();
    }
    public function up(): void {
        Schema::table('companies',function(Blueprint $t){
            $t->string('tax_id',30)->nullable();
            $t->string('address',255)->nullable();
            $t->string('income_recognition',20)->default('invoice_date');
        });
        Schema::create('customers',function(Blueprint $t){
            $this->tenant($t); $t->string('name'); $t->string('tax_id',30)->nullable(); $t->boolean('active')->default(true);
        });
        Schema::create('incomes',function(Blueprint $t){
            $this->tenant($t); $this->dimension($t,'income','income');
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->foreign(['company_id','customer_id'],'income_customer_fk')->references(['company_id','id'])->on('customers')->restrictOnDelete();
            $t->string('source',20)->default('manual');
            $t->string('invoice_number',100)->nullable();
            $t->date('date'); $t->date('received_date')->nullable();
            $t->unsignedSmallInteger('year')->nullable(); $t->unsignedTinyInteger('month')->nullable();
            $t->string('description'); $t->unsignedBigInteger('amount_minor'); $t->unsignedBigInteger('tax_minor')->default(0);
            $t->string('status',24)->default('draft'); $t->boolean('recurring_monthly')->default(false);
            $t->string('attachment_path')->nullable(); $t->softDeletes();
            $t->index(['company_id','year','month','status'],'income_period_idx');
        });
        Schema::create('expenses',function(Blueprint $t){
            $this->tenant($t); $this->dimension($t,'expense','expense');
            $t->unsignedBigInteger('supplier_id')->nullable();
            $t->foreign(['company_id','supplier_id'],'expense_supplier_fk')->references(['company_id','id'])->on('suppliers')->restrictOnDelete();
            $t->date('date'); $t->unsignedSmallInteger('year'); $t->unsignedTinyInteger('month');
            $t->string('description'); $t->unsignedBigInteger('amount_minor'); $t->unsignedBigInteger('tax_minor')->default(0);
            $t->string('status',24)->default('draft'); $t->string('attachment_path')->nullable(); $t->softDeletes();
            $t->index(['company_id','year','month','status'],'expense_period_idx');
        });
        Schema::create('invoice_payments',function(Blueprint $t){
            $this->tenant($t); $t->unsignedBigInteger('invoice_id');
            $t->foreign(['company_id','invoice_id'],'payment_invoice_fk')->references(['company_id','id'])->on('invoices')->restrictOnDelete();
            $t->date('date'); $t->unsignedBigInteger('amount_minor'); $t->string('method',30);
            $t->string('account',120)->nullable(); $t->text('note')->nullable(); $t->string('attachment_path')->nullable(); $t->softDeletes();
            $t->index(['company_id','invoice_id','date'],'payment_invoice_date_idx');
        });
        Schema::create('invoice_attachments',function(Blueprint $t){
            $this->tenant($t); $t->unsignedBigInteger('invoice_id');
            $t->foreign(['company_id','invoice_id'],'attachment_invoice_fk')->references(['company_id','id'])->on('invoices')->restrictOnDelete();
            $t->string('path'); $t->string('original_name'); $t->string('mime_type',100); $t->unsignedBigInteger('size_bytes'); $t->softDeletes();
        });
        Schema::create('audit_logs',function(Blueprint $t){
            $this->tenant($t); $t->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('entity',80); $t->unsignedBigInteger('entity_id'); $t->string('event',20);
            $t->string('field',80); $t->text('old_value')->nullable(); $t->text('new_value')->nullable();
            $t->index(['company_id','entity','entity_id','created_at'],'audit_entity_idx');
        });
    }
    public function down(): void {
        foreach(['audit_logs','invoice_attachments','invoice_payments','expenses','incomes','customers'] as $table) Schema::dropIfExists($table);
        Schema::table('companies',fn(Blueprint $t)=>$t->dropColumn(['tax_id','address','income_recognition']));
    }
};
