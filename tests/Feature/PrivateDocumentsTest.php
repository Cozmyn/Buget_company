<?php
namespace Tests\Feature;
use App\Actions\Fortify\CreateNewUser;
use App\Domain\Documents\PrivateDocuments;
use App\Models\{Expense,Income,InvoiceAttachment,InvoicePayment};
use App\Support\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Storage,Auth};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class PrivateDocumentsTest extends TestCase
{
    use RefreshDatabase;
    private function admin(string $email) {
        $u=app(CreateNewUser::class)->create(['name'=>'Test','company_name'=>$email,'statistical_basis'=>'gross','email'=>$email,'password'=>'Test-Local-2026!','password_confirmation'=>'Test-Local-2026!']);
        $this->actingAs($u);
        return $u;
    }
    public function test_all_four_document_types_are_private_and_tenant_scoped(): void {
        $this->assertSame(storage_path('app/private/documents'),config('filesystems.disks.private_documents.root'));
        Storage::fake(PrivateDocuments::DISK);
        $owner=$this->admin('owner@example.test');
        $path='companies/'.app(CompanyContext::class)->requireId().'/'.Str::uuid().'.pdf';
        Storage::disk(PrivateDocuments::DISK)->put($path,'private test document');
        $income=Income::factory()->create(['attachment_path'=>$path]);
        $expense=Expense::factory()->create(['attachment_path'=>$path]);
        $payment=InvoicePayment::factory()->create(['attachment_path'=>$path]);
        $attachment=InvoiceAttachment::create(['invoice_id'=>$payment->invoice_id,'path'=>$path,'original_name'=>'test.pdf','mime_type'=>'application/pdf','size_bytes'=>21]);
        $documents=['venit'=>$income,'cheltuiala'=>$expense,'plata'=>$payment,'factura'=>$attachment];
        foreach($documents as $type=>$record) {
            $this->get(route('documents.download',[$type,$record->id]))->assertOk()->assertDownload();
            $this->get('/storage/'.$path)->assertNotFound();
        }
        $this->admin('foreign@example.test');
        foreach($documents as $type=>$record) $this->get(route('documents.download',[$type,$record->id]))->assertNotFound();
        try {
            Income::factory()->create(['attachment_path'=>$path]);
            $this->fail('Foreign private path accepted.');
        } catch(ValidationException $e) { $this->assertArrayHasKey('attachment',$e->errors()); }
        $this->actingAs($owner);
        $attachment->delete();
        $this->get(route('documents.download',['factura',$attachment->id]))->assertNotFound();
        Auth::logout();
        $this->get(route('documents.download',['venit',$income->id]))->assertRedirect(route('login'));
    }
    public function test_traversal_and_public_paths_are_rejected(): void {
        $this->admin('owner@example.test');
        $service=app(PrivateDocuments::class);
        foreach(['../private.pdf','public/file.pdf','companies/'.app(CompanyContext::class)->requireId().'/../secret.pdf','https://example.test/a.pdf'] as $path){
            $this->assertFalse($service->belongsToCompany($path));
        }
    }
}
