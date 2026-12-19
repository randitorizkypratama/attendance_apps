<?php

use App\AttendanceStatus;
use App\Models\Attendance;
use App\Models\User;
use Illuminate\Database\QueryException;

test('attendance belongs to a user and casts its attributes', function () {
    $attendance = Attendance::factory()->create([
        'date' => '2026-12-19',
        'clock_in' => '08:00:00',
        'clock_out' => '17:00:00',
    ]);

    expect($attendance->user)->toBeInstanceOf(User::class)
        ->and($attendance->date->toDateString())->toBe('2026-12-19')
        ->and($attendance->clock_in)->toBe('08:00:00')
        ->and($attendance->clock_out)->toBe('17:00:00')
        ->and($attendance->status)->toBe(AttendanceStatus::OnTime)
        ->and($attendance->getRawOriginal('status'))->toBe('on_time')
        ->and($attendance->created_at)->not->toBeNull()
        ->and($attendance->updated_at)->toBeNull();
});

test('late attendance can be created with the late factory state', function () {
    $attendance = Attendance::factory()->late()->create();

    expect($attendance->status)->toBe(AttendanceStatus::Late)
        ->and($attendance->getRawOriginal('status'))->toBe('late')
        ->and($attendance->clock_in)->toBe('09:15:00');
});

test('a user can only have one attendance record per date', function () {
    $attendance = Attendance::factory()->create([
        'date' => '2026-12-19',
    ]);

    Attendance::factory()->create([
        'users_id' => $attendance->users_id,
        'date' => '2026-12-19',
    ]);
})->throws(QueryException::class);

test('deleting a user deletes their attendance records', function () {
    $attendance = Attendance::factory()->create();

    $attendance->user->delete();

    expect(Attendance::find($attendance->id))->toBeNull();
});
