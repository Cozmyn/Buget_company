<?php
namespace Tests\Feature;
use App\Models\User;
use App\Livewire\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
class WorkspaceTest extends TestCase {
    use RefreshDatabase;
    public function test_guest_is_redirected_to_login(): void {
        $this->get('/panou-general')->assertRedirect(route('login'));
    }
    public function test_registration_and_navigation(): void {
        $this->post('/register',['name'=>'Test Utilizator','email'=>'test@example.com','password'=>'ParolaDeTest123!','password_confirmation'=>'ParolaDeTest123!'])->assertRedirect('/panou-general');
        $this->assertAuthenticated();
        foreach(array_keys(Workspace::SECTIONS) as $section) {
            $this->get('/'.$section)->assertOk();
        }
    }
    public function test_period_is_persisted(): void {
        $user=User::create(['name'=>'Test','email'=>'period@example.com','password'=>'ParolaDeTest123!']);
        $this->actingAs($user);
        Livewire::test(Workspace::class,['section'=>'buget'])->set('year','2025')->set('month','3')->assertHasNoErrors();
        Livewire::test(Workspace::class,['section'=>'venituri'])->assertSet('year','2025')->assertSet('month','3');
    }
}
