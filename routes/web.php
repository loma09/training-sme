<?php

use App\Http\Controllers\MemberLoginController;
use App\Http\Controllers\MemberTrainingController;
use App\Http\Middleware\EnsureMember;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::view('/member/login', 'member.login')->name('login');
Route::post('/member/login', [MemberLoginController::class, 'store'])
    ->middleware('throttle:6,1')->name('member.login');

Route::prefix('member')->name('member.')->middleware(['auth', EnsureMember::class])->group(function (): void {
    Route::get('/', [MemberTrainingController::class, 'index'])->name('index');
    Route::post('/logout', [MemberLoginController::class, 'destroy'])->name('logout');
    Route::get('/training/{batch}', [MemberTrainingController::class, 'materials'])->name('materials');
    Route::get('/training/{batch}/materi/{material}/pdf', [MemberTrainingController::class, 'pdf'])->whereNumber('material')->name('pdf');
    Route::get('/training/{batch}/materi/{material}/powerpoint', [MemberTrainingController::class, 'original'])->whereNumber('material')->name('original');
    Route::get('/training/{batch}/tes', [MemberTrainingController::class, 'test'])->name('test');
    Route::post('/training/{batch}/tes', [MemberTrainingController::class, 'submit'])->name('submit');
});
