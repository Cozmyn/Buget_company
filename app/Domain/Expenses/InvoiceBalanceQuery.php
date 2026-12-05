<?php
namespace App\Domain\Expenses;

use App\Models\{InvoicePayment,Supplier};
use Illuminate\Support\Facades\DB;

/** Correlated, tenant-safe aggregates, shared by registries and due-date summaries. */
final class InvoiceBalanceQuery
{
    public function columns(): array {
        return [
            'paid_minor'=>InvoicePayment::query()->selectRaw('COALESCE(SUM(amount_minor),0)')
                ->whereColumn('invoice_payments.invoice_id','invoices.id')
                ->whereColumn('invoice_payments.company_id','invoices.company_id'),
            'credited_minor'=>DB::table('invoices as credits')->selectRaw('COALESCE(SUM(credits.total_minor),0)')
                ->whereColumn('credits.original_invoice_id','invoices.id')
                ->whereColumn('credits.company_id','invoices.company_id')
                ->whereNull('credits.deleted_at')->where('credits.document_type','storno')
                ->whereIn('credits.status',['finalized','paid','partially_paid']),
        ];
    }
    public function supplier() {
        return Supplier::query()->select('name')->whereColumn('suppliers.id','invoices.supplier_id')
            ->whereColumn('suppliers.company_id','invoices.company_id')->limit(1);
    }
}
