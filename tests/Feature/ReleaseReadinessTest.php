<?php
namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Domain\Documents\PrivateDocuments;
use App\Domain\Operations\IntegrityAudit;
use App\Models\Income;
use App\Support\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Storage,Notification};
use Illuminate\Support\Str;
use Tests\TestCase;

final class ReleaseReadinessTest extends TestCase
{
    use RefreshDatabase;
    private function user() {
        $u=app(CreateNewUser::class)->create(['name'=>'Release test','company_name'=>'Release test','statistical_basis'=>'gross','email'=>'release@example.test','password'=>'Test-Local-2026!','password_confirmation'=>'Test-Local-2026!']);
        $this->actingAs($u);return $u;
    }
    public function test_private_responses_are_not_cached_or_framed(): void {
        $this->withoutVite();$this->user();
        $r=$this->get('/panou-general')->assertOk()->assertHeader('X-Frame-Options','DENY')->assertHeader('X-Content-Type-Options','nosniff')->assertHeader('Referrer-Policy','no-referrer');
        $this->assertStringContainsString('no-store',$r->headers->get('Cache-Control'));
    }
    public function test_public_reset_requests_are_rate_limited_by_ip(): void {
        $this->withoutVite();Notification::fake();
        for($i=0;$i<5;$i++)$this->post(route('password.email'),['email'=>'missing-'.$i.'@example.test'])->assertRedirect();
        $this->post(route('password.email'),['email'=>'other@example.test'])->assertStatus(429);
    }
    public function test_integrity_audit_detects_missing_private_file_and_historical_invalid_date_without_repair(): void {
        $this->user();$disk=Storage::fake(PrivateDocuments::DISK);
        $path='companies/'.app(CompanyContext::class)->requireId().'/'.Str::uuid().'.pdf';
        $disk->put($path,'synthetic');$r=Income::factory()->create(['attachment_path'=>$path]);
        $a=app(IntegrityAudit::class);
        $r->update(['received_date'=>now()->toDateString(),'status'=>'received']);
        $this->assertSame(0,$a->documents()['issues']);$this->assertSame(0,$a->finance()['issues']);
        $disk->delete($path);
        DB::table('incomes')->where('id',$r->id)->update(['received_date'=>now()->addDay()->toDateString()]);
        $this->assertSame('missing_file',$a->documents()['examples'][0]['code']);
        $this->assertSame('receipt_date',$a->finance()['examples'][0]['code']);
        $this->assertDatabaseHas('incomes',['id'=>$r->id,'attachment_path'=>$path,'received_date'=>now()->addDay()->toDateString()]);
        $this->artisan('documents:audit')->assertExitCode(1);
        $this->artisan('finance:audit')->assertExitCode(1);
    }
}
