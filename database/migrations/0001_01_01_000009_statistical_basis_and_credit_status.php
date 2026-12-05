<?php
use App\Domain\Expenses\{InvoiceMath,NetAllocation};
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void {
        // Preflight legacy live lines before changing the schema.
        DB::table('invoice_lines')->join('invoices',function($j){
            $j->on('invoices.id','=','invoice_lines.invoice_id')->on('invoices.company_id','=','invoice_lines.company_id');
        })->whereNull('invoice_lines.deleted_at')->whereNull('invoices.deleted_at')
        ->select('invoice_lines.id','invoice_lines.company_id','invoice_lines.subtotal_minor','invoice_lines.tax_minor','invoice_lines.total_minor','invoices.exchange_rate_micros')
        ->orderBy('invoice_lines.id')->chunkById(100,function($lines){
            foreach($lines as $l){
                $rows=DB::table('invoice_line_allocations')->where('company_id',$l->company_id)->where('invoice_line_id',$l->id)->whereNull('deleted_at')->get();
                // Existing finalized documents must reconcile before switching basis.
                if((int)$rows->sum('amount_minor')!==InvoiceMath::ron((int)$l->total_minor,(int)$l->exchange_rate_micros)) throw new \RuntimeException('Alocări nereconciliate pentru linia '.$l->id.'. Corectați înainte de migrare.');
            }
        },'invoice_lines.id','id');
        Schema::table('companies',fn(Blueprint $t)=>$t->enum('statistical_basis',['gross','net'])->default('gross'));
        Schema::table('invoice_line_allocations',fn(Blueprint $t)=>$t->unsignedBigInteger('net_amount_minor')->default(0));
        DB::table('invoice_lines')->join('invoices',function($j){
            $j->on('invoices.id','=','invoice_lines.invoice_id')->on('invoices.company_id','=','invoice_lines.company_id');
        })->whereNull('invoice_lines.deleted_at')->whereNull('invoices.deleted_at')
        ->select('invoice_lines.id','invoice_lines.company_id','invoice_lines.subtotal_minor','invoices.exchange_rate_micros')
        ->orderBy('invoice_lines.id')->chunkById(100,function($lines){
            foreach($lines as $l){
                $rows=DB::table('invoice_line_allocations')->where('company_id',$l->company_id)->where('invoice_line_id',$l->id)->whereNull('deleted_at')->get()->map(fn($r)=>['id'=>$r->id,'year'=>(int)$r->year,'month'=>(int)$r->month,'amount_minor'=>(int)$r->amount_minor])->all();
                foreach(NetAllocation::apply($rows,InvoiceMath::ron((int)$l->subtotal_minor,(int)$l->exchange_rate_micros)) as $r)
                    DB::table('invoice_line_allocations')->where('company_id',$l->company_id)->where('id',$r['id'])->update(['net_amount_minor'=>$r['net_amount_minor']]);
            }
        },'invoice_lines.id','id');
        DB::table('invoices')->where('document_type','normal')->where('status','paid')->whereNull('deleted_at')->chunkById(100,function($invoices){
            foreach($invoices as $i){
                $paid=DB::table('invoice_payments')->where('company_id',$i->company_id)->where('invoice_id',$i->id)->whereNull('deleted_at')->sum('amount_minor');
                $credit=DB::table('invoices')->where('company_id',$i->company_id)->where('original_invoice_id',$i->id)->where('document_type','storno')->whereIn('status',['finalized','partially_paid','paid'])->whereNull('deleted_at')->sum('total_minor');
                if((int)$paid===0&&(int)$credit===(int)$i->total_minor) DB::table('invoices')->where('company_id',$i->company_id)->where('id',$i->id)->update(['status'=>'fully_credited']);
            }
        });
    }
    public function down(): void {
        if(DB::table('companies')->where('statistical_basis','net')->exists()||DB::table('invoices')->where('status','fully_credited')->exists())
            throw new \RuntimeException('Rollback ar pierde semantica statistică sau starea stornărilor.');
        Schema::table('invoice_line_allocations',fn(Blueprint $t)=>$t->dropColumn('net_amount_minor'));
        Schema::table('companies',fn(Blueprint $t)=>$t->dropColumn('statistical_basis'));
    }
};
