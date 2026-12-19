<?php

use App\AttendanceStatus;
use App\Models\Attendance;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

afterEach(function () {
    $this->travelBack();
});

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $this->travelTo('2026-12-19 10:00:00');
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('today', '2026-12-19')
            ->where('attendance', null)
            ->where('recentAttendances', []),
        );
});

test('the dashboard shows the users today attendance and recent records', function () {
    $this->travelTo('2026-12-19 10:00:00');
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $todayAttendance = Attendance::factory()->for($user, 'user')->create([
        'date' => '2026-12-19',
        'clock_in' => '08:05:00',
        'clock_out' => null,
        'status' => AttendanceStatus::Late,
    ]);
    $previousAttendance = Attendance::factory()->for($user, 'user')->create([
        'date' => '2026-12-18',
        'clock_in' => '07:55:00',
        'clock_out' => '17:00:00',
        'status' => AttendanceStatus::OnTime,
    ]);
    Attendance::factory()->for($otherUser, 'user')->create([
        'date' => '2026-12-18',
    ]);

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('today', '2026-12-19')
            ->where('attendance.id', $todayAttendance->id)
            ->where('attendance.clock_in', '08:05:00')
            ->where('attendance.clock_out', null)
            ->where('attendance.status', 'late')
            ->has('recentAttendances', 1)
            ->where('recentAttendances.0.id', $previousAttendance->id)
            ->where('recentAttendances.0.date', '2026-12-18')
            ->where('recentAttendances.0.clock_in', '07:55:00')
            ->where('recentAttendances.0.clock_out', '17:00:00')
            ->where('recentAttendances.0.status', 'on_time'),
        );
});
