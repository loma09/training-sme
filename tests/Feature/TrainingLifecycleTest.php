<?php

namespace Tests\Feature;

use App\Enums\TrainingRole;
use App\Filament\Resources\TrainingBatchResource\Pages\ListTrainingBatches;
use App\Filament\Resources\TrainingBatchResource\Pages\TrainingResults;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\Widgets\ActionQueueWidget;
use App\Filament\Widgets\DepartmentComplianceChart;
use App\Http\Middleware\MemberInertia;
use App\Jobs\SendTrainingNotice;
use App\Models\Department;
use App\Models\SmeTrainingSession;
use App\Models\TrainingAuditEntry;
use App\Models\TrainingBatch;
use App\Models\TrainingCategory;
use App\Models\TrainingMaterial;
use App\Models\User;
use App\Services\TrainingFollowUp;
use App\Services\TrainingPush;
use App\Services\TwoFactorRecoveryCodes;
use Base64Url\Base64Url;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TrainingLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function headers(): array
    {
        return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(MemberInertia::class)->version(request())];
    }

    private function employee(TrainingRole $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    public function test_login_throttle_preserves_json_status_and_inertia_redirects_with_a_wait_time(): void
    {
        $this->freezeTime();
        foreach (range(1, 6) as $n) {
            $this->post('/member/login', [])->assertSessionHasErrors('email');
        }
        $this->postJson('/member/login', [])->assertStatus(429)->assertHeader('Retry-After', '60');
        $this->post('/member/login', [], $this->headers())->assertRedirect(route('login'))->assertSessionHasErrors(['throttle' => 'Terlalu banyak percobaan. Coba lagi dalam 60 detik.']);
        $this->travel(61)->seconds();
        $this->post('/member/login', [])->assertSessionHasErrors('email');
    }

    public function test_recovery_throttle_keeps_the_user_on_their_form(): void
    {
        foreach (['/member/lupa-kata-sandi', '/member/reset-kata-sandi'] as $path) {
            $form = $path === '/member/reset-kata-sandi' ? $path.'/test-token?email=test%40example.test' : $path;
            foreach (range(1, 5) as $n) {
                $this->from($form)->post($path, [], $this->headers())->assertSessionHasErrors();
            }
            $this->from($form)->post($path, [], $this->headers())->assertRedirect($form)->assertSessionHasErrors('throttle');
        }
    }

    public function test_account_only_updates_the_signed_in_employees_optional_contact(): void
    {
        $member = $this->employee(TrainingRole::Member);
        $other = $this->employee(TrainingRole::Member);
        $member->update(['manager_id' => $other->id, 'employee_number' => 'ID-040']);
        $this->actingAs($member);
        $this->get('/member/akun', $this->headers())
            ->assertOk()
            ->assertJsonPath('props.profile.manager', $other->name)
            ->assertJsonPath('props.profile.employee_number', 'ID-040')
            ->assertJsonPath('props.twoFactorEnabled', null)
            ->assertJsonMissingPath('props.profile.password');

        $this->from('/member/akun')->patch('/member/akun', [
            'whatsapp_number' => '+628123456789',
            'id' => $other->id,
            'role' => TrainingRole::SuperAdmin->value,
            'name' => 'Pengganti',
            'employee_number' => 'ID-999',
            'email' => 'test@example.org',
            'manager_id' => null,
        ])->assertRedirect('/member/akun');
        $this->assertSame('+628123456789', $member->fresh()->whatsapp_number);
        $this->assertSame($member->only(['role', 'name', 'email', 'manager_id', 'employee_number']),
            $member->fresh()->only(['role', 'name', 'email', 'manager_id', 'employee_number']));
        $this->assertSame($other->whatsapp_number, $other->fresh()->whatsapp_number);

        $this->patch('/member/akun', ['whatsapp_number' => '123x'])->assertSessionHasErrors('whatsapp_number');
        $this->assertSame('+628123456789', $member->fresh()->whatsapp_number);
        $this->patch('/member/akun', ['whatsapp_number' => ''])->assertSessionHasNoErrors();
        $this->assertNull($member->fresh()->whatsapp_number);
    }

    public function test_panel_workflow_pages_follow_the_logged_in_role(): void
    {
        foreach ([TrainingRole::SuperAdmin, TrainingRole::HrAdmin, TrainingRole::Sme] as $role) {
            $user = $this->employee($role);
            $prefix = $role === TrainingRole::SuperAdmin ? '/admin' : '/member/kelola';
            $this->actingAs($user);
            $this->get("$prefix/akun", $this->headers())->assertJsonPath('props.twoFactorEnabled', false)
                ->assertJsonPath('props.profile.name', $user->name);
            $this->from("$prefix/akun")->patch('/member/akun', ['whatsapp_number' => '081234567890'])->assertRedirect("$prefix/akun");
            $this->assertSame('081234567890', $user->fresh()->whatsapp_number);
            foreach (['kepatuhan', 'notifikasi', 'keamanan', 'akun'] as $slug) {
                $this->get("/member/$slug")->assertRedirect("$prefix/$slug");
                $this->get("$prefix/$slug")->assertOk()->assertSee('fi-sidebar')
                    ->assertSee('Kepatuhan &amp; evaluasi', false)->assertSee('Notifikasi')->assertSee('Akun Saya');
                $this->get("$prefix/$slug", $this->headers())->assertOk()->assertJsonPath('props.insidePanel', true);
            }
        }
        $this->actingAs($this->employee(TrainingRole::Member));
        $this->get('/member/kepatuhan', $this->headers())->assertOk()->assertJsonPath('props.insidePanel', false);
        $this->get('/member/notifikasi', $this->headers())->assertOk()->assertJsonPath('props.insidePanel', false);
        $this->get('/member/kelola/notifikasi')->assertForbidden();
        $this->get('/admin/kepatuhan')->assertForbidden();
    }

    public function test_admin_totp_requires_confirmed_secret_and_rejects_replay(): void
    {
        $admin = $this->employee(TrainingRole::SuperAdmin);
        $this->actingAs($this->employee(TrainingRole::Member))->get('/member/keamanan')->assertForbidden();
        $this->actingAs($admin)->get('/member/keamanan', $this->headers())->assertOk()->assertJsonStructure(['props' => ['qr']]);
        $key = decrypt(session('pending_otp.'.$admin->id));
        $otp = new Google2FA;
        $code = $otp->getCurrentOtp($key);
        $this->post('/member/keamanan', ['password' => 'wrong', 'code' => $code, 'enable' => true])->assertSessionHasErrors('password');
        $this->assertNull($admin->fresh()->two_factor_secret);
        $this->post('/member/keamanan', ['password' => 'password', 'code' => $code, 'enable' => true])->assertRedirect();
        $this->assertNull(session('pending_otp.'.$admin->id));
        $this->assertSame($key, $admin->fresh()->two_factor_secret);
        $this->assertNotSame($key, $admin->fresh()->getRawOriginal('two_factor_secret'));
        $this->post('/member/logout');
        $credentials = ['email' => $admin->email, 'password' => 'password'];
        $this->post('/member/login', $credentials)->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/member/login', $credentials + ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
        $next = $otp->oathTotp($key, $otp->getTimestamp() + 1);
        $this->post('/member/login', $credentials + ['code' => $next])->assertRedirect();
        $this->assertAuthenticatedAs($admin);
    }

    public function test_hr_can_extend_an_exhausted_test_then_grant_only_the_blocking_module(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        [$batch, $a] = $this->course();
        $batch->update(['post_test_due_on' => '2027-01-31', 'post_test_by_module' => true]);
        $first = $batch->modules()->create(['position' => 1, 'title' => 'Awal']);
        $second = $batch->modules()->create(['position' => 2, 'title' => 'Lanjutan']);
        foreach (range(1, 3) as $n) {
            $a->attempts()->create(['number' => $n, 'training_module_id' => $first->id, 'score' => 40, 'pass_score' => 85, 'answers' => []]);
        }
        $this->travel(1)->days();
        $this->actingAs($this->employee(TrainingRole::HrAdmin));
        $this->assertFalse($a->canGrantExtraAttempt($batch));
        Livewire::test(TrainingResults::class, ['record' => $batch->id])
            ->callAction(TestAction::make('extendDeadline')->table($a), ['post_test_extended_until' => '2027-02-07', 'post_test_extension_reason' => 'Perbaikan nilai'])
            ->assertHasNoActionErrors();
        Livewire::test(TrainingResults::class, ['record' => $batch->id])
            ->callAction(TestAction::make('grantExtraAttempt')->table($a->fresh()), ['extra_attempt_reason' => 'Pendampingan modul pertama'])
            ->assertHasNoActionErrors();
        $this->assertSame(4, $a->refresh()->attemptLimit($first->id));
        $this->assertSame(3, $a->attemptLimit($second->id));
        $this->assertNotNull($a->briefingRequirement($batch));
        $a->attempts()->create(['number' => 4, 'training_module_id' => $first->id, 'score' => 100, 'pass_score' => 85, 'answers' => []]);
        foreach (range(5, 7) as $n) {
            $a->attempts()->create(['number' => $n, 'training_module_id' => $second->id, 'score' => 40, 'pass_score' => 85, 'answers' => []]);
        }
        $this->assertTrue($a->refresh()->canGrantExtraAttempt($batch));
        $this->assertNull($a->briefingRequirement($batch));
    }

    public function test_exhausted_final_test_can_be_extended_after_expiry(): void
    {
        [$batch,$a] = $this->course();
        $batch->update(['post_test_due_on' => '2027-01-31']);
        foreach (range(1, 3) as $n) {
            $a->attempts()->create(['number' => $n, 'score' => 40, 'pass_score' => 85, 'answers' => []]);
        }
        $this->travel(1)->days();
        $this->assertTrue($a->canExtendPostTest($batch));
        $this->assertFalse($a->canGrantExtraAttempt($batch));
        $a->post_test_extended_until = '2027-02-07';
        $a->save();
        $a->grantExtraAttempt($batch, 'Pendampingan');
        $this->assertSame(4, $a->fresh()->attemptLimit());
    }

    public function test_archive_releases_pending_sessions_but_keeps_existing_reviews_active(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        [$batch,$a,$member,$sme,$manager] = $this->course();
        $id = DB::table('briefings')->insertGetId(['training_batch_id' => $batch->id, 'sme_id' => $sme->id,
            'starts_at' => '2027-02-02 10:00:00', 'ends_at' => '2027-02-02 11:00:00', 'location' => 'Ruang rapat']);
        $a->attempts()->create(['number' => 1, 'score' => 100, 'pass_score' => 85, 'answers' => []]);
        TrainingFollowUp::schedule($a, $batch);
        $this->actingAs($this->employee(TrainingRole::HrAdmin));
        Livewire::test(ListTrainingBatches::class)
            ->callAction(TestAction::make('archive')->table($batch))->assertHasNoActionErrors();
        $this->assertNotNull($batch->fresh()->archived_at);
        $this->assertNotNull(DB::table('briefings')->find($id)->cancelled_at);
        $this->actingAs($member)->get(route('member.materials', $batch))->assertNotFound();
        $this->travel(22)->days();
        $this->artisan('training:reminders')->assertSuccessful();
        $first = DB::table('behavior_reviews')->where('month', 1)->first();
        $this->assertNotNull($first->reminded_on);
        $this->actingAs($manager)->get('/member/kepatuhan', $this->headers())->assertJsonPath('props.rows.0.status', 'Perlu penilaian');
        $this->post(route('member.review', $first->id), ['rating' => 4, 'observation' => 'Prosedur diterapkan'])->assertRedirect();
        $this->assertNotNull(DB::table('behavior_reviews')->find($first->id)->completed_at);
    }

    public function test_dashboard_counts_current_scores_and_deadline_extensions_only_for_visible_assignments(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('workspace'));
        [$batch, $assignment, $member, $sme] = $this->course();
        $today = today(TrainingBatch::POST_TEST_TIMEZONE);
        $batch->update(['post_test_due_on' => $today->copy()->subDay()]);
        $assignment->attempts()->create(['number' => 1, 'score' => 80, 'pass_score' => 70, 'answers' => []]);
        $assignment->attempts()->create(['number' => 2, 'score' => 90, 'pass_score' => 85, 'answers' => []]);

        $modular = TrainingBatch::create([
            'title' => 'Tes modul', 'scheduled_on' => $today->copy()->subDays(2),
            'post_test_by_module' => true, 'post_test_due_on' => $today->copy()->subDay(),
        ]);
        $one = $modular->modules()->create(['title' => 'Dasar', 'position' => 1]);
        $two = $modular->modules()->create(['title' => 'Lanjutan', 'position' => 2]);
        foreach (range(1, 4) as $n) {
            $participant = $this->employee(TrainingRole::Member);
            $item = $modular->assignments()->create(['member_id' => $participant->id, 'sme_id' => $sme->id]);
            $item->attempts()->create(['training_module_id' => $one->id, 'number' => 1, 'score' => 100, 'answers' => []]);
            if ($n === 1) {
                $item->attempts()->create(['training_module_id' => $two->id, 'number' => 2, 'score' => 80, 'answers' => []]);
            } elseif ($n === 2) {
                $item->post_test_extended_until = $today;
                $item->save();
            } elseif ($n === 3) {
                $item->attempts()->create(['training_module_id' => $one->id, 'number' => 2, 'score' => 90, 'answers' => []]);
            } else {
                $participant->forceFill(['deactivated_at' => now()])->save();
            }
        }

        $this->actingAs($this->employee(TrainingRole::HrAdmin));
        Livewire::test(DepartmentComplianceChart::class)->assertViewHas('rows', function (array $rows): bool {
            $this->assertCount(1, $rows);
            $this->assertSame([
                'label' => 'Tanpa departemen', 'passed' => 2, 'progress' => 1,
                'scheduled' => 0, 'overdue' => 1, 'total' => 4,
            ], reset($rows));

            return true;
        });
        $this->actingAs($this->employee(TrainingRole::Sme));
        Livewire::test(DepartmentComplianceChart::class)->assertSee('Belum ada peserta');
    }

    public function test_dashboard_shows_the_three_nearest_visible_batches_only_when_the_queue_is_empty(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('workspace'));
        $this->travelTo(now(TrainingBatch::POST_TEST_TIMEZONE)->setDate(2027, 1, 31)->startOfDay());
        $sme = $this->employee(TrainingRole::Sme);
        $member = $this->employee(TrainingRole::Member);
        $today = today(TrainingBatch::POST_TEST_TIMEZONE);
        $current = TrainingBatch::create(['title' => 'Mulai hari ini', 'scheduled_on' => $today]);
        TrainingBatch::create(['title' => 'Batch arsip', 'scheduled_on' => $today->copy()->addDay()])
            ->forceFill(['archived_at' => now()])->save();
        TrainingBatch::create(['title' => 'Orientasi umum', 'scheduled_on' => $today->copy()->addDay()]);
        foreach ([5, 3, 2, 4] as $day) {
            $batch = TrainingBatch::create(['title' => 'Sesi '.$day, 'scheduled_on' => $today->copy()->addDays($day)]);
            $batch->assignments()->create(['member_id' => $member->id, 'sme_id' => $sme->id]);
        }

        $this->actingAs($sme);
        Livewire::test(ActionQueueWidget::class)
            ->assertSeeInOrder(['Jadwal terdekat', '2 Februari 2027', 'Sesi 2', 'Sesi 3', 'Sesi 4'])
            ->assertDontSee('Orientasi umum')->assertDontSee('Sesi 5');

        $this->actingAs($this->employee(TrainingRole::HrAdmin));
        Livewire::test(ActionQueueWidget::class)
            ->assertSeeInOrder(['Orientasi umum', 'Sesi 2', 'Sesi 3'])
            ->assertDontSee('Mulai hari ini')->assertDontSee('Batch arsip')->assertDontSee('Sesi 4');

        $current->materials()->create([
            'submitted_by_id' => $sme->id, 'title' => 'Panduan kerja', 'position' => 1,
            'pdf_path' => 'test.pdf', 'version' => 1, 'status' => TrainingMaterial::PENDING,
        ]);
        Livewire::test(ActionQueueWidget::class)
            ->assertSee('Panduan kerja')->assertDontSee('Jadwal terdekat')->assertDontSee('Orientasi umum');
    }

    public function test_dashboard_separates_similar_titles_and_shows_the_fifth_batch_waiting_for_sme(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('workspace'));
        [$batch,$a,$member,$sme] = $this->course();
        $prefix = 'Kepatuhan SOP Teknis dan Keselamatan ';
        $batch->update(['title' => $prefix.'1']);
        $a->attempts()->create(['number' => 1, 'score' => 100, 'pass_score' => 85, 'answers' => []]);
        foreach (range(2, 5) as $n) {
            $b = TrainingBatch::create(['title' => $prefix.$n, 'scheduled_on' => $n === 5 ? '2027-02-01' : '2027-01-31', 'requires_attendance' => true]);
            $assignment = $b->assignments()->create(['member_id' => $member->id, 'sme_id' => $sme->id]);
            $b->smeSessions()->create(['sme_id' => $sme->id, 'number' => 1, 'status' => SmeTrainingSession::ATTENDED, 'scheduled_on' => '2027-01-31']);
            $b->materials()->create(['submitted_by_id' => $sme->id, 'title' => 'Materi '.$n, 'position' => 1, 'pdf_path' => 'test.pdf', 'version' => 1, 'status' => TrainingMaterial::APPROVED]);
            if ($n < 5) {
                $assignment->attempts()->create(['number' => 1, 'score' => 100, 'pass_score' => 70, 'answers' => []]);
            }
        }
        $this->actingAs($sme);
        Livewire::test(ActionQueueWidget::class)->assertSee($prefix.'5')->assertSee('1 peserta menunggu');
        Livewire::test(DepartmentComplianceChart::class)
            ->assertSee($prefix.'5')
            ->assertViewHas('rows', function (array $rows): bool {
                $this->assertCount(5, array_unique(array_column($rows, 'label')));
                $this->assertSame(4, array_sum(array_column($rows, 'passed')));
                $this->assertSame(1, array_sum(array_column($rows, 'scheduled')));
                $this->assertSame(0, array_sum(array_column($rows, 'progress')));

                return true;
            });
    }

    public function test_team_and_category_filters_intersect_and_respect_the_viewers_roster(): void
    {
        [$batch, $assignment, $member, $sme, $manager] = $this->course();
        $category = TrainingCategory::create(['name' => 'K3']);
        $department = Department::create(['name' => 'Produksi']);
        $team = $department->teams()->create(['name' => 'Line A']);
        $member->update(['department_id' => $department->id, 'team_id' => $team->id]);
        $batch->update(['training_category_id' => $category->id]);
        $other = TrainingBatch::create(['title' => 'Orientasi', 'scheduled_on' => today()]);
        $other->assignments()->create(['member_id' => $member->id, 'sme_id' => $sme->id]);
        $another = $this->employee(TrainingRole::Member);
        $another->update(['manager_id' => $manager->id]);
        $batch->assignments()->create(['member_id' => $another->id, 'sme_id' => $sme->id]);

        $url = "/member/kepatuhan?team={$team->id}&category={$category->id}";
        $this->actingAs($manager)->get($url, $this->headers())->assertOk()->assertJsonPath('props.total', 1)
            ->assertJsonPath('props.rows.0.id', $assignment->id)->assertJsonPath('props.rows.0.team', 'Line A')
            ->assertJsonPath('props.rows.0.category', 'K3')->assertJsonPath('props.teams.0.label', 'Produksi · Line A');
        $this->get('/member/kepatuhan?team='.$team->id, $this->headers())->assertJsonPath('props.total', 2);
        $this->get('/member/kepatuhan?category='.$category->id, $this->headers())->assertJsonPath('props.total', 2);
        $this->actingAs($this->employee(TrainingRole::Manager))->get($url, $this->headers())
            ->assertJsonPath('props.total', 0)->assertJsonCount(0, 'props.teams')->assertJsonCount(0, 'props.categories');
    }

    public function test_compliance_paginates_after_search_status_and_role_filters(): void
    {
        [$batch,$a,$member,$sme,$manager] = $this->course();
        foreach (range(1, 22) as $n) {
            $b = TrainingBatch::create(['title' => 'Coba 100% '.$n, 'scheduled_on' => '2027-02-10']);
            $b->assignments()->create(['member_id' => $member->id, 'sme_id' => $sme->id]);
        }
        $this->actingAs($manager)->get('/member/kepatuhan?q=100%25&status=Terjadwal&page=2', $this->headers())
            ->assertOk()->assertJsonPath('props.total', 22)->assertJsonPath('props.counts.Terjadwal', 22)
            ->assertJsonCount(2, 'props.rows')->assertJsonPath('props.rows.0.batch', 'Coba 100% 21');
        $this->actingAs($this->employee(TrainingRole::Manager))->get('/member/kepatuhan?status=Terjadwal', $this->headers())
            ->assertJsonPath('props.total', 0);
    }

    public function test_notice_dispatches_independent_encrypted_jobs_and_retries_do_not_repeat_push(): void
    {
        $member = $this->employee(TrainingRole::Member);
        Queue::fake();
        TrainingFollowUp::notice($member, 'Pengingat', 'Buka training', '/member', 'test-event');
        Queue::assertPushedOn('training', SendTrainingNotice::class);
        Queue::assertPushed(SendTrainingNotice::class, 2);
        $push = $this->mock(TrainingPush::class);
        $push->shouldReceive('send')->once();
        $job = new SendTrainingNotice($member->id, 'push', 'Pengingat', 'Buka training', '/member', 'test-event');
        $job->handle($push);
        $job->handle($push);
    }

    private function subscribeForReminder(User $user): void
    {
        DB::table('training_push_subscriptions')->insert([
            'user_id' => $user->id, 'endpoint_hash' => hash('sha256', 'device-'.$user->id), 'subscription' => 'fake',
        ]);
    }

    public function test_batch_push_only_goes_to_new_assignees(): void
    {
        Queue::fake([SendTrainingNotice::class]);
        Notification::fake();
        [$batch, $assignment, $member, $sme] = $this->course();
        $other = $this->employee(TrainingRole::Member);
        $second = $this->employee(TrainingRole::Sme);
        $rows = [
            ['member_id' => $member->id, 'sme_id' => $sme->id],
            ['member_id' => $other->id, 'sme_id' => $second->id],
        ];
        $batch->syncAssignments($rows);
        $batch->syncAssignments($rows);

        Queue::assertPushed(SendTrainingNotice::class, 2);
        Queue::assertPushed(SendTrainingNotice::class, fn ($job) => $job->recipientId === $other->id
            && $job->channel === 'push' && $job->url === route('member.materials', $batch, absolute: false));
        Queue::assertPushed(SendTrainingNotice::class, fn ($job) => $job->recipientId === $second->id
            && $job->url === route('filament.workspace.resources.batch-training.attendance', $batch, absolute: false));
    }

    public function test_locked_material_only_triggers_a_push_after_passing_the_previous_module(): void
    {
        [$batch, $assignment, $member] = $this->course();
        $this->subscribeForReminder($member);
        $batch->update(['post_test_by_module' => true]);
        $first = $batch->modules()->create(['position' => 1, 'title' => 'Awal']);
        $second = $batch->modules()->create(['position' => 2, 'title' => 'Lanjutan']);
        $batch->materials()->sole()->update(['training_module_id' => $second->id, 'version' => 2]);
        Queue::fake([SendTrainingNotice::class]);

        $this->artisan('training:push-reminders')->assertSuccessful();
        Queue::assertNothingPushed();
        $assignment->attempts()->create(['number' => 1, 'training_module_id' => $first->id, 'score' => 100, 'pass_score' => 85, 'answers' => []]);
        $this->artisan('training:push-reminders')->assertSuccessful();

        Queue::assertPushed(SendTrainingNotice::class, 1);
        Queue::assertPushed(SendTrainingNotice::class, fn ($job) => $job->recipientId === $member->id
            && $job->url === route('member.materials', $batch, absolute: false));
    }

    public function test_only_open_unread_approved_material_versions_trigger_one_push(): void
    {
        [$batch, , $member] = $this->course();
        $this->subscribeForReminder($member);
        Queue::fake([SendTrainingNotice::class]);
        $batch->update(['scheduled_on' => '2027-02-01']);
        $material = $batch->materials()->sole();
        $material->update(['version' => 2, 'status' => TrainingMaterial::PENDING]);
        $this->artisan('training:push-reminders')->assertSuccessful();
        $this->travel(1)->day();
        $this->artisan('training:push-reminders')->assertSuccessful();
        $material->update(['version' => 1, 'status' => TrainingMaterial::APPROVED]);
        $this->artisan('training:push-reminders')->assertSuccessful();
        Queue::assertNothingPushed();

        $material->update(['version' => 2]);
        $this->artisan('training:push-reminders')->assertSuccessful();
        $this->artisan('training:push-reminders')->assertSuccessful();

        Queue::assertPushed(SendTrainingNotice::class, 1);
        Queue::assertPushed(SendTrainingNotice::class, fn ($job) => $job->recipientId === $member->id
            && $job->channel === 'push' && $job->subject === 'Materi siap dipelajari');
    }

    public function test_deadline_push_respects_individual_extension_jakarta_time_and_passing(): void
    {
        [$batch, $assignment, $member, $sme] = $this->course();
        $this->subscribeForReminder($member);
        $passed = $this->employee(TrainingRole::Member);
        $this->subscribeForReminder($passed);
        $other = $batch->assignments()->create(['member_id' => $passed->id, 'sme_id' => $sme->id]);
        $other->attempts()->create(['number' => 1, 'score' => 100, 'pass_score' => 85, 'answers' => []]);
        $batch->update(['post_test_due_on' => '2027-02-01']);
        $assignment->post_test_extended_until = '2027-02-02';
        $assignment->save();
        Queue::fake([SendTrainingNotice::class]);
        $this->artisan('training:push-reminders')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2027-02-01 07:59 Asia/Jakarta'));
        $this->artisan('training:push-reminders')->assertSuccessful();
        Queue::assertNothingPushed();

        $this->travel(1)->minute();
        $this->artisan('training:push-reminders')->assertSuccessful();
        $this->travel(5)->minutes();
        $this->artisan('training:push-reminders')->assertSuccessful();

        Queue::assertPushed(SendTrainingNotice::class, 1);
        Queue::assertPushed(SendTrainingNotice::class, fn ($job) => $job->recipientId === $member->id
            && $job->subject === 'Post-test berakhir besok' && str_contains($job->body, '02/02/2027'));
    }

    public function test_briefing_push_only_reminds_active_invitees_and_their_sme_once_in_the_last_half_hour(): void
    {
        [$batch, $assignment, $member, $sme] = $this->course();
        $this->subscribeForReminder($member);
        $this->subscribeForReminder($sme);
        $url = route('member.briefings', $batch);
        $data = ['start' => '2027-01-31T10:00', 'minutes' => 30, 'location' => 'Ruang 1', 'members' => [$assignment->id]];
        $this->actingAs($sme)->post($url, $data)->assertRedirect();
        $id = DB::table('briefings')->sole()->id;
        $this->post($url.'/'.$id, ['action' => 'cancel'])->assertRedirect();
        $this->post($url, $data)->assertRedirect();
        Queue::fake([SendTrainingNotice::class]);
        $this->artisan('training:push-reminders')->assertSuccessful();
        Queue::assertNothingPushed();

        $this->travel(30)->minutes();
        $this->artisan('training:push-reminders')->assertSuccessful();
        $this->travel(5)->minutes();
        $this->artisan('training:push-reminders')->assertSuccessful();

        Queue::assertPushed(SendTrainingNotice::class, 2);
        foreach ([$member, $sme] as $user) {
            Queue::assertPushed(SendTrainingNotice::class, fn ($job) => $job->recipientId === $user->id
                && $job->subject === 'Sosialisasi segera dimulai' && str_contains($job->body, '10:00 WIB'));
        }
    }

    private function course(bool $withApprovedMaterial = true): array
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-31 02:00 UTC'));
        config(['mail.default' => 'array']);
        $manager = $this->employee(TrainingRole::Manager);
        $member = $this->employee(TrainingRole::Member);
        $member->update(['manager_id' => $manager->id]);
        $sme = $this->employee(TrainingRole::Sme);
        $batch = TrainingBatch::create(['title' => 'Prosedur pengemasan', 'scheduled_on' => '2027-01-31', 'pass_score' => 85, 'requires_attendance' => true]);
        $assignment = $batch->assignments()->create(['member_id' => $member->id, 'sme_id' => $sme->id]);
        $batch->smeSessions()->create(['sme_id' => $sme->id, 'number' => 1, 'status' => SmeTrainingSession::ATTENDED, 'scheduled_on' => '2027-01-31']);
        if ($withApprovedMaterial) {
            $material = $batch->materials()->create([
                'title' => 'Materi Pengemasan',
                'position' => 1,
                'pdf_path' => 'test.pdf',
                'version' => 1,
                'status' => TrainingMaterial::APPROVED,
            ]);
            DB::table('training_material_reads')->insert([
                'training_assignment_id' => $assignment->id,
                'training_material_id' => $material->id,
                'version' => 1,
                'completed_at' => now(),
            ]);
        }
        foreach (range(1, 5) as $n) {
            $batch->questions()->create(['position' => $n, 'prompt' => 'Pertanyaan '.$n, 'choices' => ['A', 'B'], 'correct_index' => 0]);
        }

        return [$batch, $assignment, $member, $sme, $manager];
    }

    public function test_socialization_requires_an_approved_material_before_scheduling(): void
    {
        [$batch, $assignment, , $sme] = $this->course(withApprovedMaterial: false);
        $url = route('member.briefings', $batch);
        $data = ['start' => '2027-01-31T09:00', 'minutes' => 30, 'location' => 'Ruang 1', 'members' => [$assignment->id]];

        $this->actingAs($sme)->post($url, $data)->assertSessionHasErrors('start');
        $this->assertDatabaseCount('briefings', 0);

        $batch->materials()->create([
            'title' => 'Materi Disetujui',
            'position' => 1,
            'pdf_path' => 'test.pdf',
            'version' => 1,
            'status' => TrainingMaterial::APPROVED,
        ]);

        $this->post($url, $data)->assertRedirect();
        $this->assertDatabaseCount('briefings', 1);
    }

    public function test_only_invited_members_can_check_in_during_the_session_and_retries_require_new_attendance(): void
    {
        [$batch,$assignment,$member,$sme] = $this->course();
        $url = route('member.briefings', $batch);
        $test = route('member.test', $batch);
        $this->actingAs($member)->get($test)->assertForbidden();
        $this->post($test, ['answers' => [0], 'attempt_token' => str_repeat('a', 64)])->assertForbidden();
        $data = ['start' => '2027-01-31T09:00', 'minutes' => 30, 'location' => 'Ruang 1', 'members' => [$assignment->id]];
        $this->actingAs($this->employee(TrainingRole::Sme))->post($url, $data)->assertForbidden();
        $this->actingAs($sme)->post($url, $data)->assertRedirect();
        $this->post($url, $data)->assertSessionHasErrors('start');
        $this->get($url, $this->headers())->assertOk()->assertJsonPath('props.sessions.0.members.0.name', $member->name);
        $id = DB::table('briefings')->sole()->id;
        $check = URL::temporarySignedRoute('member.check-in', now()->addMinutes(30), ['session' => $id]);
        $this->actingAs($this->employee(TrainingRole::Member))->post($check)->assertForbidden();
        $this->actingAs($member)->get($check, $this->headers())->assertOk();
        $this->post($check.'x', [], $this->headers())->assertJsonPath('props.expired', true);
        $this->assertNull(DB::table('briefing_members')->sole()->attendance);
        $this->post($check)->assertRedirect();
        $this->post($check)->assertRedirect();
        $answers = $batch->questions()->pluck('correct_index', 'id')->all();
        $token = $this->get($test, $this->headers())->assertOk()->json('props.attemptToken');
        $wrong = $answers;
        $wrong[array_key_first($wrong)] = 1;
        $this->post($test, ['answers' => $wrong, 'attempt_token' => $token])->assertRedirect();
        $this->get($test, $this->headers())->assertJsonPath('props.latest.score', 80)->assertJsonPath('props.questions', [])->assertJsonPath('props.passed', false);
        $this->assertSame(0, $batch->assignments()->withPassedPostTest()->count());
        $this->post($test, ['answers' => $answers, 'attempt_token' => str_repeat('b', 64)])->assertForbidden();
        $this->assertDatabaseCount('behavior_reviews', 0);
        $this->travel(40)->minutes();
        $this->post($check, [], $this->headers())->assertJsonPath('props.expired', true);
        $this->actingAs($sme)->post($url.'/'.$id, ['action' => 'absent', 'member' => DB::table('briefing_members')->sole()->id])->assertSessionHasErrors('member');
        $data['start'] = '2027-01-31T09:40';
        $this->post($url, $data)->assertRedirect();
        $entry = DB::table('briefing_members')->orderByDesc('id')->first();
        $this->post($url.'/'.$entry->briefing_id, ['action' => 'absent', 'member' => $entry->id])->assertRedirect();
        $this->post($url.'/'.$entry->briefing_id, ['action' => 'present', 'member' => $entry->id])->assertRedirect();
        $this->actingAs($member);
        $token = $this->get($test, $this->headers())->assertOk()->json('props.attemptToken');
        $this->post($test, ['answers' => $answers, 'attempt_token' => $token])->assertRedirect();
        $this->post($test, ['answers' => $answers, 'attempt_token' => $token])->assertRedirect();
        $this->assertSame(1, $batch->assignments()->withPassedPostTest()->count());
        $this->assertDatabaseCount('behavior_reviews', 3);
        $this->assertSame(['2027-02-28', '2027-03-31', '2027-04-30'], DB::table('behavior_reviews')->orderBy('month')->pluck('due_on')->all());
    }

    public function test_team_orders_only_actionable_reviews_and_returns_progress_for_direct_reports(): void
    {
        [$batch, $first, $member, $sme, $manager] = $this->course();
        $first->attempts()->create(['score' => 90, 'number' => 1, 'answers' => [], 'pass_score' => 85]);
        TrainingFollowUp::schedule($first, $batch);
        $this->travel(15)->days();
        $second = $this->employee(TrainingRole::Member);
        $second->update(['manager_id' => $manager->id]);
        $later = $batch->assignments()->create(['member_id' => $second->id, 'sme_id' => $sme->id]);
        $later->attempts()->create(['score' => 95, 'number' => 1, 'answers' => [], 'pass_score' => 85]);
        TrainingFollowUp::schedule($later, $batch);
        $this->travel(30)->days();

        $modules = TrainingBatch::create(['title' => 'Praktik', 'scheduled_on' => today(), 'post_test_by_module' => true, 'pass_score' => 85]);
        $practice = $modules->assignments()->create(['member_id' => $member->id, 'sme_id' => $sme->id]);
        foreach ([1 => 90, 2 => 45] as $number => $score) {
            $module = $modules->modules()->create(['position' => $number, 'title' => 'Praktik '.$number]);
            $practice->attempts()->create(['score' => $score, 'training_module_id' => $module->id, 'number' => $number, 'answers' => [], 'pass_score' => 85]);
        }
        $this->actingAs($member)->get('/member/tim', $this->headers())->assertForbidden();
        $this->actingAs($this->employee(TrainingRole::Manager))->get('/member/tim', $this->headers())
            ->assertJsonCount(0, 'props.assignments')->assertJsonCount(0, 'props.queue');
        $page = $this->actingAs($manager)->get('/member/tim', $this->headers())->assertOk()
            ->assertJsonCount(2, 'props.queue')
            ->assertJsonPath('props.queue.0.assignmentId', $first->id)
            ->assertJsonPath('props.queue.1.assignmentId', $later->id);
        $progress = collect($page->json('props.assignments'))->firstWhere('id', $practice->id);
        $this->assertSame($member->id, $progress['memberId']);
        $this->assertSame(45, $progress['latestScore']);
        $this->assertSame('passed', $progress['modules'][0]['status']);
        $this->assertSame(45, $progress['modules'][1]['score']);
        $id = DB::table('behavior_reviews')->where('training_assignment_id', $first->id)->where('month', 1)->value('id');
        $this->post(route('member.review', $id), ['rating' => 3, 'observation' => 'Periksa label ulang.'])->assertRedirect();
        $this->travel(15)->days();
        $page = $this->get('/member/tim', $this->headers())->assertJsonPath('props.queue.1.month', 2);
        $history = collect($page->json('props.assignments'))->firstWhere('id', $first->id)['tasks'];
        $this->assertSame('Periksa label ulang.', $history[0]['observation']);
        $this->assertSame(3, $history[0]['rating']);
        $this->assertNotNull($history[1]['href']);
        $this->assertNull($history[2]['href']);
    }

    public function test_manager_reviews_and_exports_are_scoped_and_time_bound(): void
    {
        [$batch, $a, $member, $sme, $manager] = $this->course();
        $hr = $this->employee(TrainingRole::HrAdmin);
        $a->attempts()->create(['score' => 100, 'number' => 1, 'answers' => [], 'pass_score' => 85]);
        TrainingFollowUp::schedule($a, $batch);
        TrainingFollowUp::schedule($a, $batch);
        $this->assertDatabaseCount('behavior_reviews', 3);
        $reviews = DB::table('behavior_reviews')->orderBy('month')->get();
        $this->assertSame(['2027-02-21', '2027-03-24', '2027-04-23'], $reviews->pluck('opens_on')->all());
        $first = $reviews[0];
        $second = $reviews[1];
        $third = $reviews[2];
        $url = route('member.review', $first->id);
        $form = ['rating' => 4, 'observation' => 'Menjalankan SOP secara mandiri.'];
        $this->actingAs($member)->post($url, $form)->assertForbidden();
        $this->actingAs($this->employee(TrainingRole::Manager))->post($url, $form)->assertNotFound();
        $this->get('/member/kepatuhan', $this->headers())->assertJsonPath('props.total', 0);
        // Day +1 after passing should NOT open Month 1 evaluation yet
        $this->travel(1)->days();
        $this->actingAs($manager)->post($url, $form)->assertSessionHasErrors('rating');
        // Travel to 2027-03-02 (Month 1 overdue by 2 days, Month 2 still scheduled)
        $this->travel(29)->days();
        $this->artisan('training:reminders')->assertSuccessful();
        $this->artisan('training:reminders')->assertSuccessful();
        $this->assertSame(1, count(Mail::mailer()->getSymfonyTransport()->messages()));
        $this->get('/member/kepatuhan', $this->headers())->assertJsonPath('props.rows.0.status', 'Terlambat');
        // Travel to 2027-03-25 (Month 2 opens_on reached, Month 1 overdue > 7 days)
        $this->travel(23)->days();
        // Month 2 must stay locked until Month 1 is completed
        $this->post(route('member.review', $second->id), $form)->assertSessionHasErrors('rating');
        // Running reminders now escalates overdue Month 1 to HR once and notifies Manager once
        $this->artisan('training:reminders')->assertSuccessful();
        $this->artisan('training:reminders')->assertSuccessful();
        $this->assertNotNull(DB::table('behavior_reviews')->where('id', $first->id)->value('escalated_on'));
        $this->assertSame(3, count(Mail::mailer()->getSymfonyTransport()->messages()));
        $this->assertTrue(TrainingAuditEntry::where('subject_type', 'BehaviorReview')->where('operation', 'escalated')->exists());
        // Complete Month 1, then Month 2 becomes submittable
        $this->post($url, ['rating' => 7, 'observation' => ''])->assertSessionHasErrors(['rating', 'observation']);
        $this->post($url, $form)->assertRedirect();
        $this->post($url, $form)->assertSessionHasErrors('rating');
        $this->get('/member/kepatuhan/pdf')->assertOk()->assertDownload('kepatuhan.pdf')->assertHeader('Content-Type', 'application/pdf');
        $this->get('/member/kepatuhan/xlsx')->assertDownload('kepatuhan.xlsx');
        $this->actingAs($sme)->get('/member/kepatuhan', $this->headers())->assertJsonPath('props.rows.0.tasks.0.observation', null);
        $this->actingAs($manager);
        $this->post(route('member.review', $second->id), $form)->assertRedirect();
        $this->travel(31)->days();
        $this->post(route('member.review', $third->id), $form)->assertRedirect();
        $this->get('/member/kepatuhan', $this->headers())
            ->assertJsonPath('props.rows.0.status', 'Selesai')
            ->assertJsonPath('props.rows.0.averageRating', 4);
    }

    public function test_hr_can_grant_extra_attempt_after_limit_and_low_final_rating_marks_needs_coaching(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        [$batch, $assignment, $member, , $manager] = $this->course();
        $batch->update(['requires_attendance' => false]);
        $hr = $this->employee(TrainingRole::HrAdmin);

        foreach (range(1, 3) as $number) {
            $assignment->attempts()->create(['number' => $number, 'score' => 40, 'answers' => [], 'pass_score' => 85]);
        }

        $this->actingAs($member)->post(route('member.test', $batch), [
            'answers' => $batch->questions()->pluck('correct_index', 'id')->all(),
            'attempt_token' => str_repeat('a', 64),
        ])->assertStatus(409);

        $this->actingAs($hr, 'web');
        Livewire::test(TrainingResults::class, ['record' => $batch->id])
            ->callAction(TestAction::make('grantExtraAttempt')->table($assignment), [
                'extra_attempt_reason' => 'Peserta sudah mendapat pendampingan ulang dari SME.',
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(1, $assignment->fresh()->extra_attempts);
        $this->actingAs($member);
        $token = $this->get(route('member.test', $batch), $this->headers())
            ->assertOk()
            ->assertJsonPath('props.attemptLimit', 4)
            ->assertJsonPath('props.remaining', 1)
            ->json('props.attemptToken');
        $this->post(route('member.test', $batch), [
            'answers' => $batch->questions()->pluck('correct_index', 'id')->all(),
            'attempt_token' => $token,
        ])->assertRedirect();

        $this->assertDatabaseCount('behavior_reviews', 3);
        $reviews = DB::table('behavior_reviews')->orderBy('month')->get();
        $this->actingAs($manager);
        $this->travel(85)->days();
        $this->post(route('member.review', $reviews[0]->id), ['rating' => 3, 'observation' => 'Masih perlu arahan.'])->assertRedirect();
        $this->post(route('member.review', $reviews[1]->id), ['rating' => 3, 'observation' => 'Belum konsisten.'])->assertRedirect();
        $this->post(route('member.review', $reviews[2]->id), ['rating' => 2, 'observation' => 'Penerapan di lini masih jarang dilakukan.'])->assertRedirect();

        $this->get('/member/kepatuhan', $this->headers())
            ->assertJsonPath('props.rows.0.status', 'Perlu pembinaan')
            ->assertJsonPath('props.rows.0.coaching.href', route('member.coaching', $reviews[2]->id));
        $url = route('member.coaching', $reviews[2]->id);
        $plan = ['phase' => 'plan', 'plan' => 'Latihan ulang pemeriksaan label.', 'due' => today()->addWeek()->toDateString()];
        $result = ['phase' => 'result', 'result' => 'Mandiri selama tiga giliran kerja.'];
        $this->post(route('member.coaching', $reviews[0]->id), $plan)->assertSessionHasErrors('phase');
        $this->post($url, $result)->assertSessionHasErrors('phase');
        $this->post($url, ['due' => '2020-01-01'] + $plan)->assertSessionHasErrors('due');
        $this->actingAs($this->employee(TrainingRole::Manager))->post($url, $plan)->assertNotFound();
        $hr = $this->employee(TrainingRole::HrAdmin);
        $this->actingAs($hr)->post($url, $plan)->assertForbidden();
        $this->actingAs($manager)->post($url, $plan)->assertRedirect();
        $this->post($url, $plan)->assertSessionHasErrors('phase');
        $this->travel(9)->days();
        $this->actingAs($hr)->get('/member/kepatuhan?status=Perlu%20pembinaan', $this->headers())
            ->assertJsonPath('props.rows.0.coaching.plan', $plan['plan'])
            ->assertJsonPath('props.rows.0.coaching.late', true)
            ->assertJsonPath('props.rows.0.coaching.href', null);
        $this->actingAs($member)->get('/member/kepatuhan', $this->headers())->assertJsonPath('props.rows.0.coaching', null);
        $this->actingAs($manager)->post($url, $result)->assertRedirect();
        $this->post($url, $result)->assertSessionHasErrors('phase');
        $this->actingAs($hr)->get('/member/kepatuhan', $this->headers())
            ->assertJsonPath('props.rows.0.coaching.result', $result['result'])
            ->assertJsonPath('props.rows.0.status', 'Selesai');
    }

    public function test_super_admin_and_console_can_reset_two_factor_with_audit(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $superAdmin = $this->employee(TrainingRole::SuperAdmin);
        $hr = $this->employee(TrainingRole::HrAdmin);
        $secret = (new Google2FA)->generateSecretKey();
        $hr->two_factor_secret = $secret;
        $hr->two_factor_recovery_codes = TwoFactorRecoveryCodes::hashAll(TwoFactorRecoveryCodes::generate());
        $hr->save();
        $superAdmin->two_factor_secret = $secret;
        $superAdmin->two_factor_recovery_codes = TwoFactorRecoveryCodes::hashAll(TwoFactorRecoveryCodes::generate());
        $superAdmin->save();

        $this->actingAs($superAdmin, 'web');
        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('resetTwoFactor')->table($hr), [
                'reason' => 'HP HR hilang.',
            ])
            ->assertHasNoActionErrors();

        $this->assertNull($hr->fresh()->two_factor_secret);
        $this->assertNull($hr->fresh()->two_factor_recovery_codes);
        $this->assertTrue(TrainingAuditEntry::where('subject_type', 'User')->where('subject_id', $hr->id)->where('operation', '2fa_reset')->exists());

        $this->artisan('training:reset-2fa', ['email' => $superAdmin->email, '--reason' => 'Pemulihan perangkat admin'])
            ->assertSuccessful();
        $this->assertNull($superAdmin->fresh()->two_factor_secret);
        $this->assertNull($superAdmin->fresh()->two_factor_recovery_codes);
    }

    /** @return array{0: string, 1: list<string>} */
    private function enableTwoFactor(User $admin): array
    {
        $otp = new Google2FA;
        $this->actingAs($admin)->get('/member/keamanan', $this->headers())->assertOk();
        $key = decrypt(session('pending_otp.'.$admin->id));
        $this->post('/member/keamanan', ['password' => 'password', 'code' => $otp->getCurrentOtp($key), 'enable' => true])->assertRedirect();
        $codes = session('recovery_codes');
        $this->actingAs($admin->fresh());

        return [$key, $codes];
    }

    public function test_recovery_codes_are_shown_once_stored_hashed_and_each_works_a_single_time(): void
    {
        $admin = $this->employee(TrainingRole::SuperAdmin);
        [, $codes] = $this->enableTwoFactor($admin);

        $this->assertCount(8, $codes);
        $stored = $admin->fresh()->two_factor_recovery_codes;
        $this->assertCount(8, $stored);
        $this->assertSame([], array_intersect($codes, $stored));
        $this->assertStringNotContainsString($codes[0], $admin->fresh()->getRawOriginal('two_factor_recovery_codes'));

        $this->get('/member/keamanan', $this->headers())
            ->assertJsonPath('props.recoveryCodes', $codes)
            ->assertJsonPath('props.recoveryRemaining', 8);
        $this->get('/member/keamanan', $this->headers())->assertJsonPath('props.recoveryCodes', null);

        $this->post('/member/logout');
        $credentials = ['email' => $admin->email, 'password' => 'password'];

        $this->post('/member/login', $credentials + ['code' => 'aaaaa-bbbbb'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post('/member/login', $credentials + ['code' => strtoupper(str_replace('-', '', $codes[0]))])
            ->assertRedirect()
            ->assertSessionHas('training_notice', 'Kode pemulihan dipakai. Sisa 7 kode; buat kode baru di Keamanan akun.');
        $this->assertAuthenticatedAs($admin);
        $this->assertCount(7, $admin->fresh()->two_factor_recovery_codes);
        $this->get('/admin/akun', $this->headers())->assertJsonPath('props.twoFactorRecoveryRemaining', 7);
        $this->assertTrue(TrainingAuditEntry::where('subject_id', $admin->id)->where('operation', '2fa_recovery_used')->exists());

        $this->post('/member/logout');
        $this->post('/member/login', $credentials + ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post('/member/login', ['password' => 'wrong', 'code' => $codes[1]] + $credentials)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertCount(7, $admin->fresh()->two_factor_recovery_codes);
    }

    public function test_regenerating_or_disabling_two_factor_invalidates_old_recovery_codes(): void
    {
        $admin = $this->employee(TrainingRole::SuperAdmin);
        [$key, $codes] = $this->enableTwoFactor($admin);
        $otp = new Google2FA;
        $resetCounter = fn () => DB::table('users')->where('id', $admin->id)->update(['two_factor_counter' => 1]);

        $resetCounter();
        $this->post('/member/keamanan/kode-pemulihan', ['password' => 'wrong', 'code' => $otp->getCurrentOtp($key)])->assertSessionHasErrors('password');
        $this->post('/member/keamanan/kode-pemulihan', ['password' => 'password', 'code' => '000000'])->assertSessionHasErrors('code');
        $this->assertCount(8, $admin->fresh()->two_factor_recovery_codes);

        $this->post('/member/keamanan/kode-pemulihan', ['password' => 'password', 'code' => $otp->getCurrentOtp($key)])->assertRedirect();
        $fresh = session('recovery_codes');
        $this->assertCount(8, $fresh);
        $this->assertSame([], array_intersect($fresh, $codes));
        $this->assertTrue(TrainingAuditEntry::where('subject_id', $admin->id)->where('operation', '2fa_recovery_regenerated')->exists());

        $this->post('/member/logout');
        $credentials = ['email' => $admin->email, 'password' => 'password'];
        $this->post('/member/login', $credentials + ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/member/login', $credentials + ['code' => $fresh[0]])->assertRedirect();
        $this->assertAuthenticatedAs($admin);

        $resetCounter();
        $this->post('/member/keamanan', ['password' => 'password', 'code' => $otp->getCurrentOtp($key), 'enable' => false])->assertRedirect();
        $this->assertNull($admin->fresh()->two_factor_secret);
        $this->assertNull($admin->fresh()->two_factor_recovery_codes);
        $this->actingAs($admin->fresh());
        $this->get('/member/keamanan', $this->headers())->assertJsonPath('props.recoveryRemaining', null);
        $this->post('/member/keamanan/kode-pemulihan', ['password' => 'password', 'code' => '123456'])->assertSessionHasErrors('code');
    }

    public function test_module_pass_unlocks_next_module_but_only_final_pass_schedules_reviews(): void
    {
        [$batch, $a, $member, $sme] = $this->course(withApprovedMaterial: false);
        $batch->update(['post_test_by_module' => true]);
        foreach ([1, 2] as $n) {
            $module = $batch->modules()->create(['title' => 'Modul '.$n, 'position' => $n]);
            $batch->questions()->where('position', $n)->update(['training_module_id' => $module->id]);
            $material = $batch->materials()->create(['training_module_id' => $module->id, 'title' => 'Materi '.$n, 'position' => $n, 'pdf_path' => 'test.pdf', 'version' => 1, 'status' => TrainingMaterial::APPROVED]);
            $urls[$n] = route('member.module.test', [$batch, $module]);
            $files[$n] = $material->id;
        }
        $briefings = route('member.briefings', $batch);
        $data = ['start' => '2027-01-31T09:00', 'minutes' => 30, 'location' => 'Ruang 1', 'members' => [$a->id]];
        $this->actingAs($sme)->post($briefings, $data)->assertRedirect();
        $id = DB::table('briefings')->sole()->id;
        $this->post($briefings.'/'.$id, ['action' => 'cancel'])->assertRedirect();
        $this->post($briefings, $data)->assertRedirect();
        $entry = DB::table('briefing_members')->latest('id')->first();
        $this->post($briefings.'/'.$entry->briefing_id, ['action' => 'present', 'member' => $entry->id])->assertRedirect();
        $this->actingAs($member);
        $this->get($urls[2])->assertForbidden();
        foreach ([1, 2] as $n) {
            $this->get($urls[$n])->assertForbidden();
            DB::table('training_material_reads')->insert(['training_assignment_id' => $a->id, 'training_material_id' => $files[$n], 'version' => 1, 'completed_at' => now()]);
            $response = $this->get($urls[$n], $this->headers())->assertOk();
            $this->post($urls[$n], ['answers' => [$response->json('props.questions.0.id') => 0], 'attempt_token' => $response->json('props.attemptToken')])->assertRedirect();
            $this->assertDatabaseCount('behavior_reviews', $n === 1 ? 0 : 3);
        }
        $this->assertSame(1, $batch->assignments()->withPassedPostTest()->count());
    }

    public function test_encrypted_push_removes_expired_subscriptions_without_contacting_external_services(): void
    {
        $member = $this->employee(TrainingRole::Member);
        $handler = new MockHandler([new Response(410)]);
        $push = new TrainingPush(new Client(['handler' => $handler]));
        $client = TrainingPush::createVapidKeys();
        $data = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/example', 'enabled' => true, 'keys' => ['p256dh' => $client['publicKey'], 'auth' => Base64Url::encode(random_bytes(16))]];
        $this->actingAs($member)->post('/member/notifikasi', $data)->assertRedirect();
        $push->send($member, 'Pengingat', '/member/training/1', 'Jadwal sosialisasi baru');
        $this->assertDatabaseCount('training_push_subscriptions', 0);
        $this->assertSame('aes128gcm', $handler->getLastRequest()->getHeaderLine('Content-Encoding'));
    }

    public function test_push_keys_persist_and_a_subscription_is_private_and_revocable(): void
    {
        $member = $this->employee(TrainingRole::Member);
        $this->actingAs($member);
        $data = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/demo', 'enabled' => true, 'keys' => ['p256dh' => str_repeat('A', 87), 'auth' => str_repeat('A', 22)]];
        $this->post('/member/notifikasi', ['endpoint' => 'https://localhost/test'] + $data)->assertSessionHasErrors('endpoint');
        $this->post('/member/notifikasi', $data)->assertRedirect();
        $this->assertDatabaseCount('training_push_subscriptions', 1);
        $this->get('/member/notifikasi', $this->headers())->assertOk()->assertJsonPath('props.publicKey', app(TrainingPush::class)->keys()['publicKey'])->assertDontSee('privateKey');
        $this->post('/member/notifikasi', ['enabled' => false] + $data)->assertRedirect();
        $this->assertDatabaseCount('training_push_subscriptions', 0);
    }
}
