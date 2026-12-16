<?php

use App\Filament\Pages\TrainingBackups;
use App\Http\Controllers\EmployeeImportTemplateController;
use App\Http\Controllers\MemberLoginController;
use App\Http\Controllers\MemberPasswordResetController;
use App\Http\Controllers\MemberPasswordSetupController;
use App\Http\Controllers\MemberTrainingController;
use App\Http\Controllers\SmeAttendanceExportController;
use App\Http\Controllers\TrainingMaterialPreviewController;
use App\Http\Controllers\TrainingTransitionTemplateController;
use App\Http\Middleware\EnsureActiveTrainingAccount;
use App\Http\Middleware\EnsureMember;
use App\Http\Middleware\MemberInertia;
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

Route::prefix('member')->name('member.')->middleware([MemberInertia::class, 'auth:web', 'auth.session', EnsureMember::class, EnsureActiveTrainingAccount::class])->group(function (): void {
    Route::get('/kata-sandi-baru', [MemberPasswordSetupController::class, 'show'])->name('password.setup');
    Route::post('/kata-sandi-baru', [MemberPasswordSetupController::class, 'store'])
        ->middleware('throttle:6,1')->name('password.store');
    Route::get('/', [MemberTrainingController::class, 'index'])->name('index');
    Route::post('/logout', [MemberLoginController::class, 'destroy'])->name('logout');
    Route::get('/training/{batch}', [MemberTrainingController::class, 'materials'])->name('materials');
    Route::get('/training/{batch}/materi/{material}/pdf', [MemberTrainingController::class, 'pdf'])->whereNumber('material')->name('pdf');
    Route::get('/training/{batch}/materi/{material}/powerpoint', [MemberTrainingController::class, 'original'])->whereNumber('material')->name('original');
    Route::get('/training/{batch}/tes', [MemberTrainingController::class, 'test'])->name('test');
    Route::post('/training/{batch}/tes', [MemberTrainingController::class, 'submit'])->name('submit');
});
