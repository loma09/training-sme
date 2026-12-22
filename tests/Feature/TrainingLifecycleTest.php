<?php

namespace Tests\Feature;

use App\Enums\TrainingRole;
use App\Http\Middleware\MemberInertia;
use App\Models\SmeTrainingSession;
use App\Models\TrainingBatch;
use App\Models\User;
use App\Services\TrainingFollowUp;
use App\Services\TrainingPush;
use Base64Url\Base64Url;
use Carbon\CarbonImmutable;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Minishlink\WebPush\VAPID;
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

    public function test_admin_totp_requires_confirmed_secret_and_rejects_replay(): void
    {
        $admin = $this->employee(TrainingRole::SuperAdmin);
        $this->actingAs($this->employee(TrainingRole::Sme))->get('/member/keamanan')->assertForbidden();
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

    private function course(): array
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
        foreach (range(1, 5) as $n) {
            $batch->questions()->create(['position' => $n, 'prompt' => 'Pertanyaan '.$n, 'choices' => ['A', 'B'], 'correct_index' => 0]);
        }

        return [$batch, $assignment, $member, $sme, $manager];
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

    public function test_manager_reviews_and_exports_are_scoped_and_time_bound(): void
    {
        [$batch,$a,$member,$sme,$manager] = $this->course();
        $a->attempts()->create(['score' => 100, 'number' => 1, 'answers' => [], 'pass_score' => 85]);
        TrainingFollowUp::schedule($a, $batch);
        TrainingFollowUp::schedule($a, $batch);
        $this->assertDatabaseCount('behavior_reviews', 3);
        $first = DB::table('behavior_reviews')->orderBy('month')->first();
        $url = route('member.review', $first->id);
        $form = ['rating' => 4, 'observation' => 'Menjalankan SOP secara mandiri.'];
        $this->actingAs($member)->post($url, $form)->assertForbidden();
        $this->actingAs($this->employee(TrainingRole::Manager))->post($url, $form)->assertNotFound();
        $this->get('/member/kepatuhan', $this->headers())->assertJsonPath('props.total', 0);
        $this->actingAs($manager)->post($url, $form)->assertSessionHasErrors('rating');
        $this->travel(30)->days();
        $this->artisan('training:reminders')->assertSuccessful();
        $this->artisan('training:reminders')->assertSuccessful();
        $this->assertSame(2, count(Mail::mailer()->getSymfonyTransport()->messages()));
        $this->get('/member/kepatuhan', $this->headers())->assertJsonPath('props.rows.0.status', 'Terlambat');
        $this->post($url, ['rating' => 7, 'observation' => ''])->assertSessionHasErrors(['rating', 'observation']);
        $this->post($url, $form)->assertRedirect();
        $this->post($url, $form)->assertSessionHasErrors('rating');
        $this->get('/member/kepatuhan/pdf')->assertOk()->assertDownload('kepatuhan.pdf')->assertHeader('Content-Type', 'application/pdf');
        $this->get('/member/kepatuhan/xlsx')->assertDownload('kepatuhan.xlsx');
        $this->actingAs($sme)->get('/member/kepatuhan', $this->headers())->assertJsonPath('props.rows.0.tasks.0.observation', null);
        $this->travel(70)->days();
        $this->actingAs($manager);
        foreach (DB::table('behavior_reviews')->whereNull('completed_at')->pluck('id') as $id) {
            $this->post(route('member.review', $id), $form)->assertRedirect();
        }
        $this->get('/member/kepatuhan', $this->headers())->assertJsonPath('props.rows.0.status', 'Selesai');
    }

    public function test_module_pass_unlocks_next_module_but_only_final_pass_schedules_reviews(): void
    {
        [$batch,$a,$member,$sme] = $this->course();
        $batch->update(['post_test_by_module' => true]);
        $briefings = route('member.briefings', $batch);
        $data = ['start' => '2027-01-31T09:00', 'minutes' => 30, 'location' => 'Ruang 1', 'members' => [$a->id]];
        $this->actingAs($sme)->post($briefings, $data)->assertRedirect();
        $id = DB::table('briefings')->sole()->id;
        $this->post($briefings.'/'.$id, ['action' => 'cancel'])->assertRedirect();
        $this->post($briefings, $data)->assertRedirect();
        $entry = DB::table('briefing_members')->latest('id')->first();
        $this->post($briefings.'/'.$entry->briefing_id, ['action' => 'present', 'member' => $entry->id])->assertRedirect();
        foreach ([1, 2] as $n) {
            $module = $batch->modules()->create(['title' => 'Modul '.$n, 'position' => $n]);
            $batch->questions()->where('position', $n)->update(['training_module_id' => $module->id]);
            $material = $batch->materials()->create(['training_module_id' => $module->id, 'title' => 'Materi '.$n, 'position' => $n, 'pdf_path' => 'test.pdf', 'version' => 1]);
            $urls[$n] = route('member.module.test', [$batch, $module]);
            $files[$n] = $material->id;
        }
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
        $client = VAPID::createVapidKeys();
        $data = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/example', 'enabled' => true, 'keys' => ['p256dh' => $client['publicKey'], 'auth' => Base64Url::encode(random_bytes(16))]];
        $this->actingAs($member)->post('/member/notifikasi', $data)->assertRedirect();
        $push->send($member, 'Pengingat');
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
