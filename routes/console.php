<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

Artisan::command('user:token {email}', function (string $email) {
    $user = User::firstOrCreate(['email' => $email], [
        'name' => Str::before($email, '@'),
        'password' => Str::password(),
    ]);

    $this->line($user->createToken('api')->plainTextToken);
})->purpose('Create a user if missing and issue a Sanctum API token');
