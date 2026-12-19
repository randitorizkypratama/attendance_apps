<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Show the dashboard with today's attendance and recent history.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $today = today();

        $todayAttendance = $user->attendances()
            ->whereDate('date', $today->toDateString())
            ->first();

        $recentAttendances = $user->attendances()
            ->whereDate('date', '<', $today->toDateString())
            ->latest('date')
            ->limit(5)
            ->get()
            ->map(fn (Attendance $attendance): array => [
                'id' => $attendance->id,
                'date' => $attendance->date->toDateString(),
                'clock_in' => $attendance->clock_in,
                'clock_out' => $attendance->clock_out,
                'status' => $attendance->status->value,
            ])
            ->all();

        return Inertia::render('dashboard', [
            'today' => $today->toDateString(),
            'attendance' => $todayAttendance ? [
                'id' => $todayAttendance->id,
                'clock_in' => $todayAttendance->clock_in,
                'clock_out' => $todayAttendance->clock_out,
                'status' => $todayAttendance->status->value,
            ] : null,
            'recentAttendances' => $recentAttendances,
        ]);
    }
}
