<?php
namespace Tests\Feature;
use App\Livewire\PeriodSelector;
use App\Livewire\Workspace;
use App\Models\User;
use App\Support\PeriodStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;
class WorkspaceTest extends TestCase {
    use RefreshDatabase;
    public function test_guest_is_redirected_to_login(): void {
        $this->get('/panou-general')->assertRedirect(route('login'));
    }
    public function test_registration_creates_private_company_and_pages_are_accessible(): void {
        $this->withoutVite();
        $this->post('/register',['name'=>'Test Utilizator','company_name'=>'Firma test','statistical_basis'=>'net','email'=>'test@example.com','password'=>'ParolaDeTest123!','password_confirmation'=>'ParolaDeTest123!'])->assertRedirect('/panou-general');
        $this->assertAuthenticated();
        $this->assertDatabaseHas('companies',['name'=>'Firma test','statistical_basis'=>'net']);
        $this->assertDatabaseHas('company_users',['user_id'=>auth()->id(),'role'=>'admin']);
        foreach(array_keys(Workspace::SECTIONS) as $section) $this->get('/'.$section)->assertOk();
    }
    public function test_registration_requires_explicit_vat_choice(): void {
        $this->post('/register',['name'=>'Test','company_name'=>'Fără bază','email'=>'missing@example.test','password'=>'ParolaDeTest123!','password_confirmation'=>'ParolaDeTest123!'])->assertSessionHasErrors('statistical_basis');
        $this->assertDatabaseMissing('companies',['name'=>'Fără bază']);
    }
    public function test_authenticated_user_without_membership_is_denied(): void {
        $user=User::create(['name'=>'Test','email'=>'orphan@example.com','password'=>'ParolaDeTest123!']);
        $this->actingAs($user)->get('/panou-general')->assertForbidden();
    }
    public function test_period_is_persisted(): void {
        Livewire::test(PeriodSelector::class)->set('year','2025')->set('month','3')->assertHasNoErrors();
        $this->assertSame(2025,app(PeriodStore::class)->current()->year);
        $this->assertSame(3,app(PeriodStore::class)->current()->month);
        Livewire::test(PeriodSelector::class)->assertSet('year','2025')->assertSet('month','3');
    }
}
