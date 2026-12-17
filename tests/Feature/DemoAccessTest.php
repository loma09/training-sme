<?php

namespace Tests\Feature;

use App\Enums\TrainingRole;
use App\Models\User;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DemoAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_creates_five_distinct_login_accounts(): void
    {
        $this->assertTrue(class_exists(DemoUserSeeder::class), 'The demo accounts seeder is available.');

        config(['demo.password' => 'training-demo-test-passphrase']);

        $this->artisan('db:seed', ['--class' => DemoUserSeeder::class])->assertSuccessful();
        $this->artisan('db:seed', ['--class' => DemoUserSeeder::class])->assertSuccessful();

        $accounts = [
            'super-admin@training-sme.test' => 'super_admin',
            'hr@training-sme.test' => 'hr_admin',
            'sme@training-sme.test' => 'sme',
            'member@training-sme.test' => 'member',
            'manager@training-sme.test' => 'manager',
        ];

        $this->assertDatabaseCount('users', 5);

        foreach ($accounts as $email => $role) {
            $this->assertDatabaseHas('users', ['email' => $email, 'role' => $role]);
            $this->assertTrue(Hash::check('training-demo-test-passphrase', User::whereEmail($email)->firstOrFail()->password));
        }
    }

    public function test_the_admin_panel_requires_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_member_session_cannot_open_the_it_panel(): void
    {
        $member = User::factory()->make();
        $member->role = TrainingRole::Member;
        $member->save();

        $this->actingAs($member, 'web')
            ->get('/admin/login')
            ->assertRedirect('/member/login');

        $this->get('/admin')->assertForbidden();
    }

    #[DataProvider('panelAccessByRole')]
    public function test_admin_panel_access_depends_on_role(string $role, int $status): void
    {
        $user = User::factory()->make();
        $user->role = TrainingRole::from($role);
        $user->save();

        $this->actingAs($user, 'web')->get('/admin')->assertStatus($status);
    }

    public function test_common_login_routes_it_and_opens_staff_workspace_without_another_login(): void
    {
        $this->withoutVite();
        $hr = User::factory()->make();
        $hr->role = TrainingRole::HrAdmin;
        $hr->save();

        $this->post('/member/login', ['email' => $hr->email, 'password' => 'password'])->assertRedirect('/member');
        $this->get('/member')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Library', false)
            ->where('trainingWorkspace', route('filament.workspace.resources.batch-training.index')));
        $this->get('/member/kelola/batch-training')->assertOk();
        $this->get('/admin')->assertForbidden();
        $this->post('/member/logout')->assertRedirect('/member/login');

        $it = User::factory()->make();
        $it->role = TrainingRole::SuperAdmin;
        $it->save();
        $this->post('/member/login', ['email' => $it->email, 'password' => 'password'], ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('filament.admin.pages.dashboard'));
        $this->get('/admin')->assertOk();
        $this->get('/member/kelola/batch-training')->assertForbidden();
    }

    public function test_manager_can_set_an_initial_password_and_view_only_direct_reports(): void
    {
        $this->withoutVite();
        $manager = User::factory()->make();
        $manager->role = TrainingRole::Manager;
        $manager->setEmployeePassword('Atasan!Awal239');
        $manager->save();
        User::factory()->create(['name' => 'Bawahan Langsung', 'manager_id' => $manager->id]);
        User::factory()->create(['name' => 'Bukan Bawahan']);

        $this->post('/member/login', ['email' => $manager->email, 'password' => 'Atasan!Awal239'])
            ->assertRedirect('/member/kata-sandi-baru');
        $this->get('/member/tim')->assertRedirect('/member/kata-sandi-baru');
        $this->post('/member/kata-sandi-baru', [
            'password' => 'Atasan!Baru638',
            'password_confirmation' => 'Atasan!Baru638',
        ])->assertRedirect('/member');
        $this->get('/member')->assertRedirect('/member/tim');
        $this->get('/member/tim')->assertOk()->assertSee('Bawahan Langsung')->assertDontSee('Bukan Bawahan');
        $this->get('/admin')->assertForbidden();
        $this->post('/member/logout')->assertRedirect('/member/login');
    }

    public static function panelAccessByRole(): array
    {
        return [
            'super admin' => ['super_admin', 200],
            'HR admin' => ['hr_admin', 403],
            'SME' => ['sme', 403],
            'member' => ['member', 403],
            'manager' => ['manager', 403],
        ];
    }
}
