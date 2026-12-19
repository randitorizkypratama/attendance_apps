<?php

use App\Models\User;
use App\Role;
use Illuminate\Support\Facades\DB;

test('new users default to the employee role', function () {
    $id = DB::table('users')->insertGetId([
        'name' => 'Employee User',
        'email' => 'employee@example.com',
        'password' => 'password',
    ]);

    $user = User::findOrFail($id);

    expect($user->role)->toBe(Role::Employee)
        ->and($user->getRawOriginal('role'))->toBe('employee');
});

test('hr users can be created with the hr factory state', function () {
    $user = User::factory()->hr()->create();

    expect($user->role)->toBe(Role::Hr)
        ->and($user->getRawOriginal('role'))->toBe('hr');
});
