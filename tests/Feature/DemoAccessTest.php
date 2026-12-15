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

    public function test_member_session_does_not_skip_the_admin_login(): void
    {
        $member = User::factory()->make();
        $member->role = TrainingRole::Member;
        $member->save();

        $this->actingAs($member, 'web')
            ->get('/admin/login')
            ->assertOk();

        $this->get('/admin')->assertRedirect('/admin/login');
    }

    #[DataProvider('panelAccessByRole')]
    public function test_admin_panel_access_depends_on_role(string $role, int $status): void
    {
        $user = User::factory()->make();
        $user->role = TrainingRole::from($role);
        $user->save();

        $this->actingAs($user, 'admin')->get('/admin')->assertStatus($status);
    }

    public static function panelAccessByRole(): array
    {
        return [
            'super admin' => ['super_admin', 200],
            'HR admin' => ['hr_admin', 200],
            'SME' => ['sme', 200],
            'member' => ['member', 403],
            'manager' => ['manager', 403],
        ];
    }
}
