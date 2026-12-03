<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\PanelController;
use App\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/panel');

// Entrar / registrarse
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/registro', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/registro', [AuthController::class, 'register']);
});

// Todo lo demás pide haber iniciado sesión
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/panel', [PanelController::class, 'index'])->name('panel');

    // Grupos
    Route::post('/grupos', [GroupController::class, 'store'])
        ->middleware('role:profesor,admin')->name('groups.store');
    Route::post('/grupos/unirse', [GroupController::class, 'join'])
        ->middleware('role:alumno')->name('groups.join');
    Route::get('/grupos/{group}', [GroupController::class, 'show'])->name('groups.show');

    // Clases
    Route::post('/grupos/{group}/clases', [LessonController::class, 'store'])->name('lessons.store');
    Route::post('/clases/{lesson}/iniciar', [LessonController::class, 'start'])->name('lessons.start');
    Route::post('/clases/{lesson}/finalizar', [LessonController::class, 'finish'])->name('lessons.finish');
    Route::get('/aulas/{lesson}', [LessonController::class, 'room'])->name('lessons.room');
    Route::post('/clases/{lesson}/ticket', [TicketController::class, 'store'])->name('lessons.ticket');

    // Administración
    Route::middleware('role:admin')->group(function () {
        Route::get('/admin', [AdminController::class, 'index'])->name('admin');
        Route::patch('/admin/usuarios/{user}', [AdminController::class, 'updateRole'])->name('admin.role');
    });
});
