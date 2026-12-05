<?php
namespace App\Domain\Operations;

use App\Domain\Documents\PrivateDocuments;
use App\Domain\Expenses\InvoiceMath;
use App\Support\MinorMoney;
use Illuminate\Support\Facades\{DB,Storage};

/** Read-only, trusted CLI audit across all tenants. No repairs, content, or PII in output. */
final class IntegrityAudit
{
    private function add(array &$result,string $code,string $table,int $id,int $company): void {
        $result['issues']++;
        if(count($result['examples'])<20)$result['examples'][]=['code'=>$code,'table'=>$table,'id'=>$id,'company_id'=>$company];
    }
    public function documents(): array {
        $result=['checked'=>0,'issues'=>0,'examples'=>[]];$disk=Storage::disk(PrivateDocuments::DISK);
        foreach(['incomes'=>'attachment_path','expenses'=>'attachment_path','invoice_payments'=>'attachment_path','invoice_attachments'=>'path'] as $table=>$field){
            // Deliberately include soft-deleted history: it must survive backup/restore.
            DB::table($table)->select(['id','company_id',$field.' as file_path'])->whereNotNull($field)
                ->chunkById(200,function($rows)use(&$result,$disk,$table){
                    foreach($rows as $r){
                        $result['checked']++;$company=(int)$r->company_id;
                        $valid=preg_match('~\Acompanies/'.$company.'/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.(pdf|jpg|jpeg|png|webp)\z~D',$r->file_path)===1;
                        if(!$valid)$this->add($result,'invalid_path',$table,(int)$r->id,$company);
                        elseif(!$disk->exists($r->file_path))$this->add($result,'missing_file',$table,(int)$r->id,$company);
                    }
                });
        }
        return $result;
    }
    public function finance(): array {
        $result=['checked'=>0,'issues'=>0,'examples'=>[]];
        foreach(['incomes','expenses'] as $table){
            $q=DB::table($table)->select('id','company_id','amount_minor','tax_minor',...($table==='incomes'?['date','received_date']:[]));
            $q->chunkById(200,function($rows)use(&$result,$table){
                foreach($rows as $r){
                    $result['checked']++;
                    if(MinorMoney::total($r->tax_minor)>MinorMoney::total($r->amount_minor))$this->add($result,'tax_exceeds_gross',$table,(int)$r->id,(int)$r->company_id);
                    if($table==='incomes'&&$r->received_date){
                        // SQLite may return a midnight timestamp for a date column.
                        $receipt=substr((string)$r->received_date,0,10);$document=substr((string)$r->date,0,10);
                        $valid=preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/',$receipt,$date)&&checkdate((int)$date[2],(int)$date[3],(int)$date[1])&&(int)$date[1]>=2000&&(int)$date[1]<=2100;
                        if(!$valid||$receipt<$document||$receipt>now()->toDateString())
                            $this->add($result,'receipt_date',$table,(int)$r->id,(int)$r->company_id);
                    }
                }
            });
        }
        $active=['finalized','partially_paid','paid','fully_credited'];
        $sums=DB::table('invoice_lines')->whereNull('deleted_at')->groupBy('company_id','invoice_id')
            ->selectRaw('company_id,invoice_id,COUNT(*) AS line_count,SUM(subtotal_minor) AS subtotal,SUM(tax_minor) AS tax,SUM(total_minor) AS gross');
        DB::table('invoices')->leftJoinSub($sums,'line_totals',fn($j)=>$j->on('line_totals.company_id','=','invoices.company_id')->on('line_totals.invoice_id','=','invoices.id'))
            ->whereNull('invoices.deleted_at')->whereIn('invoices.status',$active)
            ->select('invoices.id','invoices.company_id','invoices.subtotal_minor','invoices.tax_minor','invoices.total_minor','line_totals.line_count','line_totals.subtotal','line_totals.tax','line_totals.gross')
            ->chunkById(200,function($rows)use(&$result){
                foreach($rows as $r){
                    $result['checked']++;
                    if(!$r->line_count||MinorMoney::total($r->subtotal??0)!==MinorMoney::total($r->subtotal_minor)
                        ||MinorMoney::total($r->tax??0)!==MinorMoney::total($r->tax_minor)
                        ||MinorMoney::total($r->gross??0)!==MinorMoney::total($r->total_minor))
                        $this->add($result,'invoice_totals','invoices',(int)$r->id,(int)$r->company_id);
                }
            },'invoices.id','id');
        $alloc=DB::table('invoice_line_allocations')->whereNull('deleted_at')->groupBy('company_id','invoice_line_id')
            ->selectRaw('company_id,invoice_line_id,COUNT(*) AS allocation_count,SUM(amount_minor) AS gross,SUM(net_amount_minor) AS net');
        DB::table('invoice_lines')->join('invoices',fn($j)=>$j->on('invoices.company_id','=','invoice_lines.company_id')->on('invoices.id','=','invoice_lines.invoice_id'))
            ->leftJoinSub($alloc,'allocation_totals',fn($j)=>$j->on('allocation_totals.company_id','=','invoice_lines.company_id')->on('allocation_totals.invoice_line_id','=','invoice_lines.id'))
            ->whereNull('invoice_lines.deleted_at')->whereNull('invoices.deleted_at')->whereIn('invoices.status',$active)
            ->select('invoice_lines.id','invoice_lines.company_id','invoice_lines.total_minor','invoice_lines.subtotal_minor','invoices.exchange_rate_micros','allocation_totals.gross','allocation_totals.net','allocation_totals.allocation_count')
            ->chunkById(200,function($rows)use(&$result){
                foreach($rows as $r){
                    $result['checked']++;
                    if(!$r->allocation_count||MinorMoney::total($r->gross??0)!==InvoiceMath::ron(MinorMoney::total($r->total_minor),(int)$r->exchange_rate_micros)
                        ||MinorMoney::total($r->net??0)!==InvoiceMath::ron(MinorMoney::total($r->subtotal_minor),(int)$r->exchange_rate_micros))
                        $this->add($result,'allocation_totals','invoice_lines',(int)$r->id,(int)$r->company_id);
                }
            },'invoice_lines.id','id');
        return $result;
    }
}
