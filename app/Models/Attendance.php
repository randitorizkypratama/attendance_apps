<?php

namespace App\Models;

use App\AttendanceStatus;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $users_id
 * @property Carbon $date
 * @property string|null $clock_in
 * @property string|null $clock_out
 * @property AttendanceStatus $status
 * @property Carbon|null $created_at
 * @property-read User $user
 */
#[Fillable(['users_id', 'date', 'clock_in', 'clock_out', 'status'])]
class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'attendance';

    /**
     * The name of the "updated at" column.
     *
     * @var string|null
     */
    public const UPDATED_AT = null;

    /**
     * The time after which a clock-in is considered late.
     */
    public const LATE_AFTER = '08:00:00';

    /**
     * Determine the attendance status for a given clock-in time.
     */
    public static function statusForClockIn(string $clockIn): AttendanceStatus
    {
        return $clockIn > self::LATE_AFTER
            ? AttendanceStatus::Late
            : AttendanceStatus::OnTime;
    }

    /**
     * Get the user that owns the attendance record.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'users_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'status' => AttendanceStatus::class,
        ];
    }
}
