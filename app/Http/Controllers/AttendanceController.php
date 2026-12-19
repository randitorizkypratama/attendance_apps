<?php

namespace App\Http\Controllers;

use App\AttendanceStatus;
use App\Models\Attendance;
use App\Models\User;
use App\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use SimpleXMLElement;
use Symfony\Component\HttpFoundation\StreamedResponse;
use XMLWriter;

class AttendanceController extends Controller
{
    /**
     * Show the clock in and clock out page.
     */
    public function index(Request $request): Response
    {
        $today = today();
        $attendance = $request->user()->attendances()
            ->whereDate('date', $today->toDateString())
            ->first();

        return Inertia::render('attendance/clock', [
            'today' => $today->toDateString(),
            'attendance' => $attendance ? [
                'id' => $attendance->id,
                'clock_in' => $attendance->clock_in,
                'clock_out' => $attendance->clock_out,
                'status' => $attendance->status->value,
            ] : null,
        ]);
    }

    /**
     * Show the attendance log.
     *
     * HR users can view and filter attendance records for all users.
     */
    public function log(Request $request): Response
    {
        [$attendancesQuery, $isHr, $selectedUserId] = $this->scopedAttendanceQuery($request);

        $users = $isHr
            ? User::query()
                ->orderBy('name')
                ->get(['id', 'name', 'role'])
                ->map(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'role' => $user->role->value,
                ])
                ->all()
            : [];

        $attendances = $attendancesQuery
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Attendance $attendance): array => [
                'id' => $attendance->id,
                'date' => $attendance->date->toDateString(),
                'clock_in' => $attendance->clock_in,
                'clock_out' => $attendance->clock_out,
                'status' => $attendance->status->value,
                'user' => $isHr ? [
                    'id' => $attendance->user->id,
                    'name' => $attendance->user->name,
                    'role' => $attendance->user->role->value,
                ] : null,
            ]);

        return Inertia::render('attendance/log', [
            'attendances' => $attendances,
            'isHr' => $isHr,
            'users' => $users,
            'filters' => [
                'user_id' => $selectedUserId,
            ],
        ]);
    }

    /**
     * Export the attendance log as a CSV or Excel file.
     */
    public function export(Request $request, string $format): StreamedResponse
    {
        $this->ensureHr($request);

        [$attendancesQuery, $isHr] = $this->scopedAttendanceQuery($request);

        $attendancesQuery
            ->orderByDesc('date')
            ->orderByDesc('id');

        $filename = sprintf('attendance-log-%s.%s', now()->toDateString(), $format);

        return $format === 'csv'
            ? $this->downloadCsv($attendancesQuery, $isHr, $filename)
            : $this->downloadXls($attendancesQuery, $isHr, $filename);
    }

    /**
     * Clock the authenticated user in for today.
     */
    public function clockIn(Request $request): RedirectResponse
    {
        $user = $request->user();
        $now = now();
        $today = $now->toDateString();

        if ($user->attendances()->whereDate('date', $today)->exists()) {
            throw ValidationException::withMessages([
                'attendance' => __('You have already clocked in today.'),
            ]);
        }

        $clockIn = $now->format('H:i:s');

        $user->attendances()->create([
            'date' => $today,
            'clock_in' => $clockIn,
            'status' => Attendance::statusForClockIn($clockIn),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Clocked in successfully.'),
        ]);

        return back();
    }

    /**
     * Clock the authenticated user out for today.
     */
    public function clockOut(Request $request): RedirectResponse
    {
        $user = $request->user();
        $now = now();

        $attendance = $user->attendances()
            ->whereDate('date', $now->toDateString())
            ->first();

        if (! $attendance) {
            throw ValidationException::withMessages([
                'attendance' => __('You need to clock in before you can clock out.'),
            ]);
        }

        if ($attendance->clock_out !== null) {
            throw ValidationException::withMessages([
                'attendance' => __('You have already clocked out today.'),
            ]);
        }

        $attendance->update([
            'clock_out' => $now->format('H:i:s'),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Clocked out successfully.'),
        ]);

        return back();
    }

    /**
     * Build the attendance query scoped to the authenticated user's permissions.
     *
     * @return array{0: Builder<Attendance>, 1: bool, 2: int|null}
     */
    private function scopedAttendanceQuery(Request $request): array
    {
        $user = $request->user();
        $isHr = $user->role === Role::Hr;
        $selectedUserId = null;

        if ($isHr) {
            $selectedUserId = $request->integer('user_id') ?: null;

            $query = Attendance::query()
                ->with('user')
                ->when(
                    $selectedUserId !== null,
                    fn (Builder $query) => $query->where('users_id', $selectedUserId),
                );
        } else {
            $query = Attendance::query()->where('users_id', $user->id);
        }

        return [$query, $isHr, $selectedUserId];
    }

    /**
     * Stream the attendance records as a CSV download.
     *
     * @param  Builder<Attendance>  $query
     */
    private function downloadCsv(Builder $query, bool $isHr, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($query, $isHr): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            $this->writeCsvRow($handle, $this->exportHeadings($isHr));

            foreach ($query->lazy() as $attendance) {
                $row = array_map(
                    $this->sanitizeSpreadsheetValue(...),
                    $this->exportRow($attendance, $isHr),
                );

                $this->writeCsvRow($handle, $row);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Stream the attendance records as an Excel 2003 XML spreadsheet download.
     *
     * @param  Builder<Attendance>  $query
     */
    private function downloadXls(Builder $query, bool $isHr, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($query, $isHr): void {
            $writer = new XMLWriter;
            $writer->openUri('php://output');

            $writer->startDocument('1.0', 'UTF-8');
            $writer->writePi('mso-application', 'progid="Excel.Sheet"');
            $writer->startElement('Workbook');
            $writer->writeAttribute('xmlns', 'urn:schemas-microsoft-com:office:spreadsheet');
            $writer->writeAttribute('xmlns:o', 'urn:schemas-microsoft-com:office:office');
            $writer->writeAttribute('xmlns:x', 'urn:schemas-microsoft-com:office:excel');
            $writer->writeAttribute('xmlns:ss', 'urn:schemas-microsoft-com:office:spreadsheet');
            $writer->writeAttribute('xmlns:html', 'http://www.w3.org/TR/REC-html40');

            $writer->startElement('Styles');
            $writer->startElement('Style');
            $writer->writeAttribute('ss:ID', 'header');
            $writer->startElement('Font');
            $writer->writeAttribute('ss:Bold', '1');
            $writer->endElement();
            $writer->endElement();
            $writer->endElement();

            $writer->startElement('Worksheet');
            $writer->writeAttribute('ss:Name', 'Attendance Log');
            $writer->startElement('Table');

            $writer->startElement('Row');
            foreach ($this->exportHeadings($isHr) as $heading) {
                $this->writeXlsCell($writer, $heading, 'header');
            }
            $writer->endElement();

            foreach ($query->lazy() as $attendance) {
                $writer->startElement('Row');
                foreach ($this->exportRow($attendance, $isHr) as $value) {
                    $this->writeXlsCell($writer, $value);
                }
                $writer->endElement();
            }

            $writer->endElement();
            $writer->endElement();
            $writer->endElement();
            $writer->endDocument();
            $writer->flush();
        }, $filename, ['Content-Type' => 'application/vnd.ms-excel']);
    }

    /**
     * Get the column headings for the export.
     *
     * @return array<int, string>
     */
    private function exportHeadings(bool $isHr): array
    {
        return $isHr
            ? ['Date', 'User', 'Role', 'Clock in', 'Clock out', 'Status']
            : ['Date', 'Clock in', 'Clock out', 'Status'];
    }

    /**
     * Get the export row values for an attendance record.
     *
     * @return array<int, string>
     */
    private function exportRow(Attendance $attendance, bool $isHr): array
    {
        $row = [$attendance->date->toDateString()];

        if ($isHr) {
            $row[] = $attendance->user->name;
            $row[] = $attendance->user->role === Role::Hr ? 'HR' : 'Employee';
        }

        $row[] = $attendance->clock_in ?? '';
        $row[] = $attendance->clock_out ?? '';
        $row[] = $attendance->status === AttendanceStatus::Late ? 'Late' : 'On time';

        return $row;
    }

    /**
     * Write a single string cell to the XML spreadsheet.
     */
    private function writeXlsCell(XMLWriter $writer, string $value, ?string $styleId = null): void
    {
        $writer->startElement('Cell');

        if ($styleId !== null) {
            $writer->writeAttribute('ss:StyleID', $styleId);
        }

        $writer->startElement('Data');
        $writer->writeAttribute('ss:Type', 'String');
        $writer->text($value);
        $writer->endElement();
        $writer->endElement();
    }

    /**
     * Write a CSV row, quoting values only when required.
     *
     * @param  resource  $handle
     * @param  array<int, string>  $row
     */
    private function writeCsvRow($handle, array $row): void
    {
        $cells = array_map(function (string $value): string {
            if (preg_match('/[",\r\n]/', $value) === 1) {
                return '"'.str_replace('"', '""', $value).'"';
            }

            return $value;
        }, $row);

        fwrite($handle, implode(',', $cells)."\n");
    }

    /**
     * Prevent spreadsheet formula injection in exported CSV values.
     */
    private function sanitizeSpreadsheetValue(string $value): string
    {
        if (preg_match('/^\s*[=+\-@]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}
