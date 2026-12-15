<?php

use App\Http\Controllers\EmployeeImportTemplateController;
use App\Http\Controllers\MemberLoginController;
use App\Http\Controllers\MemberTrainingController;
use App\Http\Controllers\SmeAttendanceExportController;
use App\Http\Controllers\TrainingMaterialPreviewController;
use App\Http\Controllers\TrainingTransitionTemplateController;
use App\Http\Middleware\EnsureMember;
use App\Http\Middleware\MemberInertia;
use Filament\Http\Middleware\Authenticate as AuthenticatePanel;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/admin/karyawan/template-impor', EmployeeImportTemplateController::class)
    ->middleware(AuthenticatePanel::class)->name('admin.users.template');

Route::get('/admin/batch-training/{batch}/kehadiran-sme/ekspor', SmeAttendanceExportController::class)
    ->middleware(AuthenticatePanel::class)->name('admin.attendance.export');

Route::get('/admin/batch-training/{batch}/data-transisi/template', TrainingTransitionTemplateController::class)
    ->middleware(AuthenticatePanel::class)->name('admin.transition.template');

Route::get('/admin/batch-training/{batch}/materi/{material}/preview', TrainingMaterialPreviewController::class)
    ->middleware(AuthenticatePanel::class)->whereNumber('material')->name('admin.materials.preview');

Route::get('/member/login', fn () => Inertia::render('Login'))
    ->middleware(MemberInertia::class)->name('login');
Route::post('/member/login', [MemberLoginController::class, 'store'])
    ->middleware([MemberInertia::class, 'throttle:6,1'])->name('member.login');

Route::prefix('member')->name('member.')->middleware([MemberInertia::class, 'auth:web', EnsureMember::class])->group(function (): void {
    Route::get('/', [MemberTrainingController::class, 'index'])->name('index');
    Route::post('/logout', [MemberLoginController::class, 'destroy'])->name('logout');
    Route::get('/training/{batch}', [MemberTrainingController::class, 'materials'])->name('materials');
    Route::get('/training/{batch}/materi/{material}/pdf', [MemberTrainingController::class, 'pdf'])->whereNumber('material')->name('pdf');
    Route::get('/training/{batch}/materi/{material}/powerpoint', [MemberTrainingController::class, 'original'])->whereNumber('material')->name('original');
    Route::get('/training/{batch}/tes', [MemberTrainingController::class, 'test'])->name('test');
    Route::post('/training/{batch}/tes', [MemberTrainingController::class, 'submit'])->name('submit');
});
