<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Workbench\App\Models\User;

// Demo only: sign in as the seeded staff user.
Route::get('/demo-login', function () {
    Auth::login(User::query()->firstOrFail());

    return redirect('/admin/support-chat');
})->middleware('web');
