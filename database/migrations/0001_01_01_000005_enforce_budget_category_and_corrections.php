<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        // With exactly one non-null category, the corresponding existing unique
        // index covers every valid budget line, including soft-deleted lines.
        $invalid=DB::table('budget_lines')->where(function($q){
            $q->whereNull('expense_category_id')->whereNull('income_category_id');
        })->orWhere(function($q){
            $q->whereNotNull('expense_category_id')->whereNotNull('income_category_id');
        })->exists();
        if($invalid) throw new \RuntimeException('Există linii bugetare fără categorie unică. Corectează-le înainte de migrare.');
        $driver=DB::connection()->getDriverName();
        if($driver==='mysql' || $driver==='mariadb') {
            // Fail closed on engines that accept CHECK syntax without enforcing it.
            $version=(string)DB::selectOne('SELECT VERSION() AS version')->version;
            $maria=stripos($version,'MariaDB')!==false || $driver==='mariadb';
            $pattern=$maria?'/([0-9]+\.[0-9]+\.[0-9]+)-MariaDB/i':'/^([0-9]+\.[0-9]+\.[0-9]+)/';
            if(!preg_match($pattern,$version,$match) || version_compare($match[1],$maria?'10.3.0':'8.0.16','<')) {
                throw new \RuntimeException('Este necesar MySQL 8.0.16+ cu verificarea constrângerilor CHECK activă.');
            }
            // MySQL must enforce CHECK (>=8.0.16); verify the rule in CI.
            DB::statement('ALTER TABLE budget_lines ADD CONSTRAINT bl_exactly_one_category_chk CHECK ((expense_category_id IS NOT NULL AND income_category_id IS NULL) OR (expense_category_id IS NULL AND income_category_id IS NOT NULL))');
        } elseif($driver==='sqlite') {
            // SQLite cannot ALTER TABLE ADD CHECK. Enforce the identical predicate on INSERT and UPDATE.
            foreach(['INSERT','UPDATE'] as $event) {
                $name='bl_exactly_one_category_'.strtolower($event);
                DB::unprepared("CREATE TRIGGER $name BEFORE $event ON budget_lines FOR EACH ROW WHEN ((NEW.expense_category_id IS NULL AND NEW.income_category_id IS NULL) OR (NEW.expense_category_id IS NOT NULL AND NEW.income_category_id IS NOT NULL)) BEGIN SELECT RAISE(ABORT, 'bl_exactly_one_category_chk'); END");
            }
        } else throw new \RuntimeException('Motorul bazei de date nu este acceptat.');
        foreach(['invoices','expenses','incomes'] as $table) {
            Schema::table($table,fn(Blueprint $t)=>$t->enum('document_type',['normal','storno'])->default('normal'));
        }
    }
    public function down(): void {
        // Do not reinterpret a credit note as a normal positive document.
        foreach(['invoices','expenses','incomes'] as $table) {
            if(DB::table($table)->where('document_type','storno')->exists()) throw new \RuntimeException('Există stornări; rollback-ul ar schimba semnul documentelor.');
        }
        foreach(['invoices','expenses','incomes'] as $table) Schema::table($table,fn(Blueprint $t)=>$t->dropColumn('document_type'));
        $driver=DB::connection()->getDriverName();
        if($driver==='mysql') {
            // MariaDB also uses the mysql driver on some configurations.
            $version=(string)DB::selectOne('SELECT VERSION() AS version')->version;
            DB::statement('ALTER TABLE budget_lines '.(stripos($version,'MariaDB')!==false?'DROP CONSTRAINT':'DROP CHECK').' bl_exactly_one_category_chk');
        } elseif($driver==='mariadb') DB::statement('ALTER TABLE budget_lines DROP CONSTRAINT bl_exactly_one_category_chk');
        else foreach(['insert','update'] as $event) DB::unprepared('DROP TRIGGER IF EXISTS bl_exactly_one_category_'.$event);
    }
};
