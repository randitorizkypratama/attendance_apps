<?php

namespace Database\Factories;

use App\AttendanceStatus;
use App\Models\Attendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'users_id' => User::factory(),
            'date' => now()->toDateString(),
            'clock_in' => '08:00:00',
            'clock_out' => '17:00:00',
            'status' => AttendanceStatus::OnTime,
        ];
    }

    /**
     * Indicate that the attendance record was late.
     */
    public function late(): static
    {
        return $this->state(fn (array $attributes) => [
            'clock_in' => '09:15:00',
            'status' => AttendanceStatus::Late,
        ]);
    }
}
