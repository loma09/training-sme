<?php

use App\Enums\TrainingRole;
use App\Filament\Pages\TrainingBackups;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\ComplianceController;
use App\Http\Controllers\EmployeeImportTemplateController;
use App\Http\Controllers\MemberLoginController;
use App\Http\Controllers\MemberPasswordResetController;
use App\Http\Controllers\MemberPasswordSetupController;
use App\Http\Controllers\MemberTrainingController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\SmeAttendanceExportController;
use App\Http\Controllers\SocializationController;
use App\Http\Controllers\TrainingMaterialPreviewController;
use App\Http\Controllers\TrainingTransitionTemplateController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Middleware\EnsureActiveTrainingAccount;
use App\Http\Middleware\EnsureMember;
use App\Http\Middleware\MemberInertia;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/admin/backup/unduh', [TrainingBackups::class, 'download'])
    ->middleware(['auth:web', 'auth.session', EnsureActiveTrainingAccount::class])->name('admin.backups.download');

Route::get('/admin/karyawan/template-impor', EmployeeImportTemplateController::class)
    ->middleware(['auth:web', 'auth.session', EnsureActiveTrainingAccount::class])->name('admin.users.template');

Route::get('/admin/batch-training/{batch}/kehadiran-sme/ekspor', SmeAttendanceExportController::class)
    ->middleware(['auth:web', 'auth.session', EnsureActiveTrainingAccount::class])->name('admin.attendance.export');

Route::get('/admin/batch-training/{batch}/data-transisi/template', TrainingTransitionTemplateController::class)
    ->middleware(['auth:web', 'auth.session', EnsureActiveTrainingAccount::class])->name('admin.transition.template');

Route::get('/admin/batch-training/{batch}/materi/{material}/preview', TrainingMaterialPreviewController::class)
    ->middleware(['auth:web', 'auth.session', EnsureActiveTrainingAccount::class])->whereNumber('material')->name('admin.materials.preview');

Route::get('/member/login', fn () => Inertia::render('Login'))
    ->middleware(MemberInertia::class)->name('login');
Route::post('/member/login', [MemberLoginController::class, 'store'])
    ->middleware([MemberInertia::class, 'throttle:6,1'])->name('member.login');

Route::prefix('member')->name('member.recovery.')->middleware(MemberInertia::class)->group(function (): void {
    Route::get('/lupa-kata-sandi', [MemberPasswordResetController::class, 'requestForm'])->name('request');
    Route::post('/lupa-kata-sandi', [MemberPasswordResetController::class, 'send'])->middleware('throttle:5,1,member-recovery-send:')->name('send');
    Route::get('/reset-kata-sandi/{token}', [MemberPasswordResetController::class, 'resetForm'])->name('reset');
    Route::post('/reset-kata-sandi', [MemberPasswordResetController::class, 'reset'])->middleware('throttle:5,1,member-recovery-update:')->name('update');
});

Route::prefix('member')->name('member.')->middleware([MemberInertia::class, 'auth:web', 'auth.session', EnsureActiveTrainingAccount::class])->group(function (): void {
    Route::get('/akun', [AccountController::class, 'show'])->name('account');
    Route::patch('/akun', [AccountController::class, 'update'])->middleware('throttle:12,1,account:')->name('account.update');
    Route::get('/keamanan', [TwoFactorController::class, 'show'])->name('two-factor');
    Route::post('/keamanan', [TwoFactorController::class, 'save'])->middleware('throttle:6,1,otp:')->name('two-factor.save');
    Route::post('/keamanan/kode-pemulihan', [TwoFactorController::class, 'regenerateRecoveryCodes'])->middleware('throttle:6,1,otp:')->name('two-factor.recovery');
    Route::get('/kepatuhan', [ComplianceController::class, 'index'])->name('compliance');
    Route::get('/kepatuhan/{format}', [ComplianceController::class, 'export'])->whereIn('format', ['xlsx', 'pdf'])->name('compliance.export');
    Route::post('/evaluasi/{review}', [ComplianceController::class, 'complete'])->whereNumber('review')->name('review');
    Route::get('/sosialisasi/{batch}', [SocializationController::class, 'index'])->name('briefings');
    Route::post('/sosialisasi/{batch}', [SocializationController::class, 'schedule'])->name('schedule');
    Route::post('/sosialisasi/{batch}/{session}', [SocializationController::class, 'update'])->whereNumber('session')->name('attendance');
    Route::match(['get', 'post'], '/hadir/{session}', [SocializationController::class, 'checkIn'])->whereNumber('session')->name('check-in');
    Route::get('/notifikasi', [PushController::class, 'show'])->name('push');
    Route::post('/notifikasi', [PushController::class, 'save'])->middleware('throttle:12,1,push:')->name('push.save');

    Route::get('/tim', function (Request $request) {
        abort_unless($request->user()->role === TrainingRole::Manager, 403);

        return Inertia::render('Team', ['employees' => User::query()
            ->where('manager_id', $request->user()->id)
            ->whereNull('deactivated_at')->with(['department:id,name', 'position:id,name'])
            ->orderBy('name')->get(['id', 'name', 'department_id', 'position_id'])
            ->map(fn (User $employee): array => [
                'id' => $employee->id,
                'name' => $employee->name,
                'department' => $employee->department?->name,
                'position' => $employee->position?->name,
            ]),
        ]);
    })->name('team');

    Route::get('/kata-sandi-baru', [MemberPasswordSetupController::class, 'show'])->name('password.setup');
    Route::post('/kata-sandi-baru', [MemberPasswordSetupController::class, 'store'])
        ->middleware('throttle:6,1')->name('password.store');
    Route::post('/logout', [MemberLoginController::class, 'destroy'])->name('logout');
});

Route::prefix('member')->name('member.')->middleware([MemberInertia::class, 'auth:web', 'auth.session', EnsureMember::class, EnsureActiveTrainingAccount::class])->group(function (): void {
    Route::get('/', [MemberTrainingController::class, 'index'])->name('index');
    Route::get('/training/{batch}', [MemberTrainingController::class, 'materials'])->name('materials');
    Route::post('/training/{batch}/materi/{material}/selesai', [MemberTrainingController::class, 'completeMaterial'])->whereNumber('material')->name('material.complete');
    Route::get('/training/{batch}/materi/{material}/pdf', [MemberTrainingController::class, 'pdf'])->whereNumber('material')->name('pdf');
    Route::get('/training/{batch}/materi/{material}/powerpoint', [MemberTrainingController::class, 'original'])->whereNumber('material')->name('original');
    Route::get('/training/{batch}/modul/{module}/tes', [MemberTrainingController::class, 'test'])->name('module.test');
    Route::post('/training/{batch}/modul/{module}/tes', [MemberTrainingController::class, 'submit'])->name('module.submit');
    Route::get('/training/{batch}/tes', [MemberTrainingController::class, 'test'])->name('test');
    Route::post('/training/{batch}/tes', [MemberTrainingController::class, 'submit'])->name('submit');
});
