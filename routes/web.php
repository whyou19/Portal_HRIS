<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::view('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');

    Route::livewire('departments', 'departments.index')->name('departments.index');
    Route::livewire('employees', 'employees.index')->name('employees.index');
    Route::livewire('announcements', 'announcements.index')->name('announcements.index');
    Route::livewire('leaves', 'leaves.index')->name('leaves.index');
    Route::livewire('tickets', 'tickets.index')->name('tickets.index');
});

require __DIR__.'/auth.php';
