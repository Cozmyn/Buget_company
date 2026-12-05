<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('companies',function(Blueprint $t){
            $t->id(); $t->string('name'); $t->timestamps();
        });
        Schema::create('company_users',function(Blueprint $t){
            $t->id(); $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $t->string('role',20); $t->timestamps(); $t->index(['company_id','role']);
        });
    }
    public function down(): void { Schema::dropIfExists('company_users'); Schema::dropIfExists('companies'); }
};
