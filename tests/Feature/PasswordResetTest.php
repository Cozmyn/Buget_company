<?php
namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Hash,Notification};
use Tests\TestCase;

final class PasswordResetTest extends TestCase
{
    use RefreshDatabase;
    public function test_password_reset_notification_token_and_one_time_reset(): void {
        $this->withoutVite();Notification::fake();
        $user=app(CreateNewUser::class)->create(['name'=>'Test','company_name'=>'Test reset','statistical_basis'=>'gross','email'=>'reset@example.test','password'=>'Old-password-2026!','password_confirmation'=>'Old-password-2026!']);
        $this->get(route('password.request'))->assertOk();
        $this->post(route('password.email'),['email'=>$user->email])->assertSessionHas('status');
        $token=null;Notification::assertSentTo($user,ResetPassword::class,function($n)use(&$token){$token=$n->token;return true;});
        $this->assertNotEmpty($token);
        $this->get(route('password.reset',['token'=>$token,'email'=>$user->email]))->assertOk();
        $payload=['email'=>$user->email,'token'=>$token,'password'=>'New-password-2026!','password_confirmation'=>'New-password-2026!'];
        $this->post(route('password.update'),$payload)->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('New-password-2026!',$user->fresh()->password));
        $this->assertFalse(Hash::check('Old-password-2026!',$user->fresh()->password));
        $this->post(route('password.update'),[...$payload,'password'=>'Other-password-2026!','password_confirmation'=>'Other-password-2026!'])->assertSessionHasErrors();
        $this->assertTrue(Hash::check('New-password-2026!',$user->fresh()->password));
    }
}
