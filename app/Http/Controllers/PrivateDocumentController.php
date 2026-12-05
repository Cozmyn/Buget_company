<?php
namespace App\Http\Controllers;

use App\Domain\Documents\PrivateDocuments;
use App\Models\{Income,Expense,InvoicePayment,InvoiceAttachment};
use Illuminate\Support\Facades\{Gate,Storage};

final class PrivateDocumentController
{
    private const MODELS=[
        'venit'=>[Income::class,'attachment_path'],
        'cheltuiala'=>[Expense::class,'attachment_path'],
        'plata'=>[InvoicePayment::class,'attachment_path'],
        'factura'=>[InvoiceAttachment::class,'path'],
    ];

    public function __invoke(string $type,int $id,PrivateDocuments $documents) {
        abort_unless(isset(self::MODELS[$type]),404);
        [$model,$field]=self::MODELS[$type];
        $record=$model::query()->find($id);
        abort_unless($record,404);
        Gate::authorize('view',$record);
        // Attachments or payments of a deleted invoice must not be downloadable.
        if(in_array($type,['plata','factura'],true)) {
            abort_unless(\App\Models\Invoice::query()->whereKey($record->invoice_id)->exists(),404);
        }
        $path=$record->{$field};
        abort_unless($documents->belongsToCompany($path),404);
        $disk=Storage::disk(PrivateDocuments::DISK);
        abort_unless($disk->exists($path),404);
        return $disk->download($path,'document-'.$record->id.'.'.pathinfo($path,PATHINFO_EXTENSION),[
            'Content-Type'=>'application/octet-stream',
            'Cache-Control'=>'private, no-store',
            'X-Content-Type-Options'=>'nosniff',
        ]);
    }
}
