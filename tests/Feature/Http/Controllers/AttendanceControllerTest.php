<?php

use App\AttendanceStatus;
use App\Models\Attendance;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

afterEach(function () {
    $this->travelBack();
});

describe('clock in', function () {
    test('guests are redirected to the login page', function () {
        $this->post(route('attendance.clock-in'))
            ->assertRedirect(route('login'));
    });

    test('creates an on time attendance record when clocking in at the cutoff', function () {
        $this->travelTo('2026-12-19 08:00:00');
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('attendance.clock-in'));

        $response->assertRedirect();
        $attendance = $user->attendances()->sole();

        expect($attendance->date->toDateString())->toBe('2026-12-19')
            ->and($attendance->clock_in)->toBe('08:00:00')
            ->and($attendance->clock_out)->toBeNull()
            ->and($attendance->status)->toBe(AttendanceStatus::OnTime);
    });

    test('creates a late attendance record when clocking in after the cutoff', function () {
        $this->travelTo('2026-12-19 09:15:00');
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('attendance.clock-in'));

        $response->assertRedirect();
        $attendance = $user->attendances()->sole();

        expect($attendance->clock_in)->toBe('09:15:00')
            ->and($attendance->status)->toBe(AttendanceStatus::Late);
    });

    test('rejects a second clock in on the same day', function () {
        $this->travelTo('2026-12-19 07:45:00');
        $user = User::factory()->create();
        $existingAttendance = Attendance::factory()->for($user, 'user')->create([
            'date' => '2026-12-19',
            'clock_in' => '07:30:00',
        ]);

        $response = $this
            ->actingAs($user)
            ->from(route('dashboard'))
            ->post(route('attendance.clock-in'));

        $response
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('attendance');
        expect($user->attendances()->count())->toBe(1)
            ->and($existingAttendance->fresh()->clock_in)->toBe('07:30:00');
    });
});

describe('clock out', function () {
    test('guests are redirected to the login page', function () {
        $this->post(route('attendance.clock-out'))
            ->assertRedirect(route('login'));
    });

    test('rejects clocking out without a clock in today', function () {
        $this->travelTo('2026-12-19 17:00:00');
        $user = User::factory()->create();
        Attendance::factory()->for($user, 'user')->create([
            'date' => '2026-12-18',
            'clock_in' => '08:00:00',
            'clock_out' => '17:00:00',
        ]);

        $response = $this
            ->actingAs($user)
            ->from(route('dashboard'))
            ->post(route('attendance.clock-out'));

        $response
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('attendance');
        expect($user->attendances()->count())->toBe(1);
    });

    test('records the clock out time on todays attendance', function () {
        $this->travelTo('2026-12-19 17:30:00');
        $user = User::factory()->create();
        $attendance = Attendance::factory()->for($user, 'user')->create([
            'date' => '2026-12-19',
            'clock_in' => '07:55:00',
            'clock_out' => null,
            'status' => AttendanceStatus::OnTime,
        ]);

        $response = $this->actingAs($user)->post(route('attendance.clock-out'));

        $response->assertRedirect();
        $attendance->refresh();

        expect($attendance->clock_in)->toBe('07:55:00')
            ->and($attendance->clock_out)->toBe('17:30:00')
            ->and($attendance->status)->toBe(AttendanceStatus::OnTime);
    });

    test('rejects clocking out twice on the same day', function () {
        $this->travelTo('2026-12-19 18:00:00');
        $user = User::factory()->create();
        $attendance = Attendance::factory()->for($user, 'user')->create([
            'date' => '2026-12-19',
            'clock_in' => '07:55:00',
            'clock_out' => '17:00:00',
        ]);

        $response = $this
            ->actingAs($user)
            ->from(route('dashboard'))
            ->post(route('attendance.clock-out'));

        $response
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('attendance');
        expect($attendance->fresh()->clock_out)->toBe('17:00:00');
    });

    test('does not clock out another users attendance', function () {
        $this->travelTo('2026-12-19 17:00:00');
        $otherUser = User::factory()->create();
        $otherAttendance = Attendance::factory()->for($otherUser, 'user')->create([
            'date' => '2026-12-19',
            'clock_in' => '08:00:00',
            'clock_out' => null,
        ]);
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('dashboard'))
            ->post(route('attendance.clock-out'));

        $response
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('attendance');
        expect($user->attendances()->count())->toBe(0)
            ->and($otherAttendance->fresh()->clock_out)->toBeNull();
    });
});

describe('clock page', function () {
    test('guests are redirected to the login page', function () {
        $this->get(route('attendance.index'))
            ->assertRedirect(route('login'));
    });

    test('shows today attendance for the authenticated user', function () {
        $this->travelTo('2026-12-19 10:00:00');
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $todayAttendance = Attendance::factory()->for($user, 'user')->create([
            'date' => '2026-12-19',
            'clock_in' => '08:05:00',
            'clock_out' => null,
            'status' => AttendanceStatus::Late,
        ]);
        Attendance::factory()->for($otherUser, 'user')->create([
            'date' => '2026-12-19',
            'clock_in' => '07:55:00',
        ]);

        $response = $this->actingAs($user)->get(route('attendance.index'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('attendance/clock')
                ->where('today', '2026-12-19')
                ->where('attendance.id', $todayAttendance->id)
                ->where('attendance.clock_in', '08:05:00')
                ->where('attendance.clock_out', null)
                ->where('attendance.status', 'late'),
            );
    });

    test('shows no attendance when the user has not clocked in today', function () {
        $this->travelTo('2026-12-19 10:00:00');
        $user = User::factory()->create();
        Attendance::factory()->for($user, 'user')->create([
            'date' => '2026-12-18',
        ]);

        $response = $this->actingAs($user)->get(route('attendance.index'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('attendance/clock')
                ->where('today', '2026-12-19')
                ->where('attendance', null),
            );
    });
});

describe('attendance log', function () {
    test('guests are redirected to the login page', function () {
        $this->get(route('attendance.log'))
            ->assertRedirect(route('login'));
    });

    test('lists only the authenticated user attendance newest first', function () {
        $this->travelTo('2026-12-19 10:00:00');
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $older = Attendance::factory()->for($user, 'user')->create([
            'date' => '2026-12-17',
            'clock_in' => '08:00:00',
            'clock_out' => '17:00:00',
        ]);
        $newer = Attendance::factory()->for($user, 'user')->create([
            'date' => '2026-12-18',
            'clock_in' => '08:10:00',
            'clock_out' => null,
            'status' => AttendanceStatus::Late,
        ]);
        Attendance::factory()->for($otherUser, 'user')->create([
            'date' => '2026-12-18',
        ]);

        $response = $this->actingAs($user)->get(route('attendance.log'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('attendance/log')
                ->where('attendances.total', 2)
                ->where('attendances.data.0.id', $newer->id)
                ->where('attendances.data.0.date', '2026-12-18')
                ->where('attendances.data.0.clock_in', '08:10:00')
                ->where('attendances.data.0.clock_out', null)
                ->where('attendances.data.0.status', 'late')
                ->where('attendances.data.1.id', $older->id)
                ->where('attendances.data.1.status', 'on_time'),
            );
    });

    test('paginates the attendance log', function () {
        $this->travelTo('2026-12-19 10:00:00');
        $user = User::factory()->create();

        foreach (range(1, 12) as $day) {
            Attendance::factory()->for($user, 'user')->create([
                'date' => sprintf('2026-11-%02d', $day),
            ]);
        }

        $firstPage = $this->actingAs($user)->get(route('attendance.log'));

        $firstPage->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('attendances.total', 12)
                ->where('attendances.current_page', 1)
                ->where('attendances.last_page', 2)
                ->where('attendances.data.0.date', '2026-11-12')
                ->has('attendances.data', 10),
            );

        $secondPage = $this->actingAs($user)->get(
            route('attendance.log', ['page' => 2]),
        );

        $secondPage->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('attendances.current_page', 2)
                ->where('attendances.data.0.date', '2026-11-02')
                ->has('attendances.data', 2),
            );
    });

    test('hr sees attendance records for all users including employees and hr', function () {
        $this->travelTo('2026-12-19 10:00:00');
        $hr = User::factory()->hr()->create(['name' => 'HR User']);
        $employee = User::factory()->create(['name' => 'Employee One']);

        $hrAttendance = Attendance::factory()->for($hr, 'user')->create([
            'date' => '2026-12-17',
            'clock_in' => '08:00:00',
            'clock_out' => '17:00:00',
        ]);
        $employeeAttendance = Attendance::factory()->for($employee, 'user')->create([
            'date' => '2026-12-18',
            'clock_in' => '08:10:00',
            'status' => AttendanceStatus::Late,
        ]);

        $response = $this->actingAs($hr)->get(route('attendance.log'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('attendance/log')
                ->where('isHr', true)
                ->where('filters.user_id', null)
                ->has('users', 2)
                ->where('users.0.name', 'Employee One')
                ->where('users.0.role', 'employee')
                ->where('users.1.name', 'HR User')
                ->where('users.1.role', 'hr')
                ->where('attendances.total', 2)
                ->where('attendances.data.0.id', $employeeAttendance->id)
                ->where('attendances.data.0.user.name', 'Employee One')
                ->where('attendances.data.0.user.role', 'employee')
                ->where('attendances.data.1.id', $hrAttendance->id)
                ->where('attendances.data.1.user.name', 'HR User')
                ->where('attendances.data.1.user.role', 'hr'),
            );
    });

    test('hr can filter attendance records by user', function () {
        $this->travelTo('2026-12-19 10:00:00');
        $hr = User::factory()->hr()->create();
        $employee = User::factory()->create();

        Attendance::factory()->for($hr, 'user')->create([
            'date' => '2026-12-17',
        ]);
        $employeeAttendance = Attendance::factory()->for($employee, 'user')->create([
            'date' => '2026-12-18',
        ]);

        $response = $this->actingAs($hr)->get(
            route('attendance.log', ['user_id' => $employee->id]),
        );

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('isHr', true)
                ->where('filters.user_id', $employee->id)
                ->where('attendances.total', 1)
                ->where('attendances.data.0.id', $employeeAttendance->id)
                ->where('attendances.data.0.user.id', $employee->id),
            );

        $hrResponse = $this->actingAs($hr)->get(
            route('attendance.log', ['user_id' => $hr->id]),
        );

        $hrResponse->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.user_id', $hr->id)
                ->where('attendances.total', 1)
                ->where('attendances.data.0.user.role', 'hr'),
            );
    });

    test('employees cannot view other users attendance through the filter', function () {
        $this->travelTo('2026-12-19 10:00:00');
        $employee = User::factory()->create();
        $otherUser = User::factory()->create();

        $ownAttendance = Attendance::factory()->for($employee, 'user')->create([
            'date' => '2026-12-17',
        ]);
        Attendance::factory()->for($otherUser, 'user')->create([
            'date' => '2026-12-18',
        ]);

        $response = $this->actingAs($employee)->get(
            route('attendance.log', ['user_id' => $otherUser->id]),
        );

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('isHr', false)
                ->where('filters.user_id', null)
                ->where('users', [])
                ->where('attendances.total', 1)
                ->where('attendances.data.0.id', $ownAttendance->id)
                ->where('attendances.data.0.user', null),
            );
    });
});

describe('attendance export', function () {
    test('guests are redirected to the login page', function () {
        $this->get(route('attendance.export', ['format' => 'csv']))
            ->assertRedirect(route('login'));
    });

    test('rejects unsupported export formats', function () {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/attendance/export/pdf')
            ->assertNotFound();
    });

    test('employees cannot export attendance as csv', function () {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('attendance.export', ['format' => 'csv']))
            ->assertForbidden();
    });

    test('hr can export all users attendance as csv with user details', function () {
        $this->travelTo('2026-12-19 10:00:00');
        $hr = User::factory()->hr()->create(['name' => 'HR User']);
        $employee = User::factory()->create(['name' => 'Employee One']);

        Attendance::factory()->for($hr, 'user')->create([
            'date' => '2026-12-17',
            'clock_in' => '08:00:00',
            'clock_out' => '17:00:00',
            'status' => AttendanceStatus::OnTime,
        ]);
        Attendance::factory()->for($employee, 'user')->create([
            'date' => '2026-12-18',
            'clock_in' => '08:10:00',
            'clock_out' => null,
            'status' => AttendanceStatus::Late,
        ]);

        $response = $this->actingAs($hr)->get(
            route('attendance.export', ['format' => 'csv']),
        );

        $response->assertOk()
            ->assertDownload('attendance-log-2026-12-19.csv');

        $expectedCsv = "\xEF\xBB\xBF"
            ."Date,User,Role,Clock in,Clock out,Status\n"
            ."2026-12-18,Employee One,Employee,08:10:00,,Late\n"
            ."2026-12-17,HR User,HR,08:00:00,17:00:00,On time\n";

        expect($response->streamedContent())->toBe($expectedCsv);
    });

    test('employees cannot export other users attendance through the filter', function () {
        $employee = User::factory()->create();
        $otherUser = User::factory()->create();

        Attendance::factory()->for($employee, 'user')->create([
            'date' => '2026-12-17',
        ]);
        Attendance::factory()->for($otherUser, 'user')->create([
            'date' => '2026-12-18',
        ]);

        $this->actingAs($employee)->get(
            route('attendance.export', [
                'format' => 'csv',
                'user_id' => $otherUser->id,
            ]),
        )->assertForbidden();
    });

    test('hr can export filtered attendance as an xls spreadsheet', function () {
        $this->travelTo('2026-12-19 10:00:00');
        $hr = User::factory()->hr()->create(['name' => 'HR User']);
        $employee = User::factory()->create(['name' => 'Employee & Co']);

        Attendance::factory()->for($hr, 'user')->create([
            'date' => '2026-12-17',
        ]);
        Attendance::factory()->for($employee, 'user')->create([
            'date' => '2026-12-18',
            'clock_in' => '08:10:00',
            'clock_out' => null,
            'status' => AttendanceStatus::Late,
        ]);

        $response = $this->actingAs($hr)->get(
            route('attendance.export', [
                'format' => 'xls',
                'user_id' => $employee->id,
            ]),
        );

        $response->assertOk()
            ->assertDownload('attendance-log-2026-12-19.xls')
            ->assertHeader('content-type', 'application/vnd.ms-excel');

        $content = $response->streamedContent();
        expect($content)->toContain('Employee &amp; Co');

        $spreadsheet = simplexml_load_string($content);
        expect($spreadsheet)->not->toBeFalse();

        $spreadsheet->registerXPathNamespace(
            'ss',
            'urn:schemas-microsoft-com:office:spreadsheet',
        );

        $rows = [];
        foreach ($spreadsheet->xpath('//ss:Worksheet/ss:Table/ss:Row') as $row) {
            $cells = [];
            foreach ($row->xpath('./ss:Cell/ss:Data') as $cell) {
                $cells[] = (string) $cell;
            }
            $rows[] = $cells;
        }

        expect($rows)->toBe([
            ['Date', 'User', 'Role', 'Clock in', 'Clock out', 'Status'],
            ['2026-12-18', 'Employee & Co', 'Employee', '08:10:00', '', 'Late'],
        ]);
    });

    test('csv exports neutralize spreadsheet formulas', function () {
        $this->travelTo('2026-12-19 10:00:00');
        $hr = User::factory()->hr()->create();
        $employee = User::factory()->create(['name' => '=1+1']);

        Attendance::factory()->for($employee, 'user')->create([
            'date' => '2026-12-18',
            'clock_in' => '08:00:00',
            'clock_out' => '17:00:00',
            'status' => AttendanceStatus::OnTime,
        ]);

        $response = $this->actingAs($hr)->get(
            route('attendance.export', ['format' => 'csv']),
        );

        $response->assertOk()
            ->assertDownload('attendance-log-2026-12-19.csv');

        $expectedCsv = "\xEF\xBB\xBF"
            ."Date,User,Role,Clock in,Clock out,Status\n"
            ."2026-12-18,'=1+1,Employee,08:00:00,17:00:00,On time\n";

        expect($response->streamedContent())->toBe($expectedCsv);
    });
});

describe('attendance import', function () {
    test('guests are redirected to the login page', function () {
        $this->post(route('attendance.import'))
            ->assertRedirect(route('login'));
    });

    test('employees cannot import attendance', function () {
        $employee = User::factory()->create();
        $file = UploadedFile::fake()->createWithContent(
            'attendance.csv',
            "Date,User,Clock in\n2026-12-18,Employee,08:00:00\n",
        );

        $this->actingAs($employee)
            ->post(route('attendance.import'), ['file' => $file])
            ->assertForbidden();
    });

    test('hr must upload a valid csv or xls file', function () {
        $hr = User::factory()->hr()->create();

        $this->actingAs($hr)
            ->post(route('attendance.import'), [])
            ->assertSessionHasErrors('file');

        $this->actingAs($hr)
            ->post(route('attendance.import'), [
                'file' => UploadedFile::fake()->createWithContent(
                    'attendance.pdf',
                    'not a spreadsheet',
                ),
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($hr)
            ->post(route('attendance.import'), [
                'file' => UploadedFile::fake()->createWithContent(
                    'attendance.xls',
                    'not a spreadsheet',
                ),
            ])
            ->assertSessionHasErrors('file');
    });

    test('hr can import attendance records from csv', function () {
        $this->travelTo('2026-12-19 10:00:00');
        $hr = User::factory()->hr()->create(['name' => 'HR User']);
        $employee = User::factory()->create(['name' => 'Alice Employee']);
        $bob = User::factory()->create(['name' => 'Bob Employee']);

        $existing = Attendance::factory()->for($employee, 'user')->create([
            'date' => '2026-12-17',
            'clock_in' => '09:30:00',
            'clock_out' => null,
            'status' => AttendanceStatus::Late,
        ]);

        $csv = "\xEF\xBB\xBF"
            ."Date,User,Role,Clock in,Clock out,Status\n"
            ."2026-12-17,Alice Employee,Employee,08:00,17:00,On time\n"
            ."2026-12-18,Bob Employee,Employee,08:05:00,,\n";

        $response = $this->actingAs($hr)->post(route('attendance.import'), [
            'file' => UploadedFile::fake()->createWithContent('attendance.csv', $csv),
        ]);

        $response->assertRedirect()->assertSessionHasNoErrors();

        $existing->refresh();
        expect($existing->clock_in)->toBe('08:00:00')
            ->and($existing->clock_out)->toBe('17:00:00')
            ->and($existing->status)->toBe(AttendanceStatus::OnTime)
            ->and($employee->attendances()->count())->toBe(1);

        $imported = $bob->attendances()->sole();
        expect($imported->date->toDateString())->toBe('2026-12-18')
            ->and($imported->clock_in)->toBe('08:05:00')
            ->and($imported->clock_out)->toBeNull()
            ->and($imported->status)->toBe(AttendanceStatus::Late);
    });

    test('hr import matches users by email and skips invalid rows', function () {
        $hr = User::factory()->hr()->create();
        $employee = User::factory()->create([
            'name' => 'Alice Employee',
            'email' => 'alice@example.com',
        ]);

        $csv = "Date,Email,Clock in,Clock out,Status\n"
            ."2026-12-18,ALICE@example.com,08:00,17:00,\n"
            ."2026-12-18,unknown@example.com,08:00,17:00,\n";

        $response = $this->actingAs($hr)->post(route('attendance.import'), [
            'file' => UploadedFile::fake()->createWithContent('attendance.csv', $csv),
        ]);

        $response->assertRedirect()->assertSessionHasNoErrors();
        expect($employee->attendances()->count())->toBe(1)
            ->and($employee->attendances()->sole()->status)->toBe(AttendanceStatus::OnTime);
    });

    test('hr import fails when no rows are valid', function () {
        $hr = User::factory()->hr()->create();

        $csv = "Date,User,Clock in\n2026-12-18,Missing User,08:00:00\n";

        $this->actingAs($hr)
            ->post(route('attendance.import'), [
                'file' => UploadedFile::fake()->createWithContent('attendance.csv', $csv),
            ])
            ->assertSessionHasErrors('file');

        expect(Attendance::query()->count())->toBe(0);
    });

    test('hr can import attendance records from an xls spreadsheet', function () {
        $this->travelTo('2026-12-19 10:00:00');
        $hr = User::factory()->hr()->create(['name' => 'HR User']);
        $employee = User::factory()->create(['name' => 'Employee & Co']);

        $xls = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<?mso-application progid="Excel.Sheet"?>
<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">
<Worksheet ss:Name="Attendance Log">
<Table>
<Row>
<Cell><Data ss:Type="String">Date</Data></Cell>
<Cell><Data ss:Type="String">User</Data></Cell>
<Cell><Data ss:Type="String">Role</Data></Cell>
<Cell><Data ss:Type="String">Clock in</Data></Cell>
<Cell><Data ss:Type="String">Clock out</Data></Cell>
<Cell><Data ss:Type="String">Status</Data></Cell>
</Row>
<Row>
<Cell><Data ss:Type="String">2026-12-18</Data></Cell>
<Cell><Data ss:Type="String">Employee &amp; Co</Data></Cell>
<Cell><Data ss:Type="String">Employee</Data></Cell>
<Cell><Data ss:Type="String">08:10:00</Data></Cell>
<Cell><Data ss:Type="String"></Data></Cell>
<Cell><Data ss:Type="String">Late</Data></Cell>
</Row>
</Table>
</Worksheet>
</Workbook>
XML;

        $response = $this->actingAs($hr)->post(route('attendance.import'), [
            'file' => UploadedFile::fake()->createWithContent('attendance.xls', $xls),
        ]);

        $response->assertRedirect()->assertSessionHasNoErrors();

        $attendance = $employee->attendances()->sole();
        expect($attendance->date->toDateString())->toBe('2026-12-18')
            ->and($attendance->clock_in)->toBe('08:10:00')
            ->and($attendance->clock_out)->toBeNull()
            ->and($attendance->status)->toBe(AttendanceStatus::Late);
    });
});
