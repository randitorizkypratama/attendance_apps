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
     * Import attendance records from a CSV or Excel file.
     */
    public function import(Request $request): RedirectResponse
    {
        $this->ensureHr($request);

        $request->validate([
            'file' => ['required', 'file', 'extensions:csv,xls', 'max:5120'],
        ]);

        $file = $request->file('file');
        $extension = Str::lower($file->getClientOriginalExtension());

        if ($extension === 'csv') {
            $rows = $this->parseCsvRows($file->getRealPath());
        } else {
            $content = $file->get();

            if ($content === false) {
                throw ValidationException::withMessages([
                    'file' => __('The uploaded file could not be read.'),
                ]);
            }

            $rows = $this->parseXlsRows($content);
        }

        if ($rows === []) {
            throw ValidationException::withMessages([
                'file' => __('The uploaded file is empty.'),
            ]);
        }

        [$entries, $errors] = $this->prepareImportEntries($rows);

        if ($entries === []) {
            $details = implode(' ', array_slice($errors, 0, 5));

            throw ValidationException::withMessages([
                'file' => trim(__('No attendance records were imported.').' '.$details),
            ]);
        }

        DB::transaction(function () use ($entries): void {
            foreach ($entries as $entry) {
                $attendance = Attendance::query()
                    ->where('users_id', $entry['users_id'])
                    ->whereDate('date', $entry['date'])
                    ->first();

                if ($attendance === null) {
                    Attendance::query()->create($entry);

                    continue;
                }

                $attendance->update([
                    'clock_in' => $entry['clock_in'],
                    'clock_out' => $entry['clock_out'],
                    'status' => $entry['status'],
                ]);
            }
        });

        $message = __('Imported :count attendance record(s).', ['count' => count($entries)]);

        if ($errors !== []) {
            $message .= ' '.__('Skipped :count row(s): ', ['count' => count($errors)]).implode(' ', array_slice($errors, 0, 3));
        }

        Inertia::flash('toast', [
            'type' => $errors === [] ? 'success' : 'warning',
            'message' => $message,
        ]);

        return back();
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
     * Abort unless the authenticated user has the HR role.
     */
    private function ensureHr(Request $request): void
    {
        abort_unless($request->user()?->role === Role::Hr, 403);
    }

    /**
     * Map raw import rows to attendance entries and per-row errors.
     *
     * @param  array<int, array<int, string>>  $rows
     * @return array{0: array<int, array{users_id: int, date: string, clock_in: string, clock_out: string|null, status: AttendanceStatus}>, 1: array<int, string>}
     */
    private function prepareImportEntries(array $rows): array
    {
        $header = array_shift($rows);
        $fieldIndexes = $this->mapImportHeader($header);

        if (! isset($fieldIndexes['date'], $fieldIndexes['clock_in'])
            || (! isset($fieldIndexes['user']) && ! isset($fieldIndexes['email']))) {
            throw ValidationException::withMessages([
                'file' => __('The file must include Date, Clock in, and User (or Email) columns.'),
            ]);
        }

        $users = User::query()->get(['id', 'name', 'email']);
        $usersByEmail = $users->keyBy(fn (User $user): string => Str::lower($user->email));
        $usersByName = $users->groupBy(fn (User $user): string => Str::lower($user->name));

        $entries = [];
        $errors = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;
            $value = function (string $field) use ($row, $fieldIndexes): string {
                $column = $fieldIndexes[$field] ?? null;

                return $column === null
                    ? ''
                    : $this->cleanImportValue($row[$column] ?? '');
            };

            $date = $this->parseImportDate($value('date'));

            if ($date === null) {
                $errors[] = __('Row :row: invalid date.', ['row' => $rowNumber]);

                continue;
            }

            $clockIn = $this->parseImportTime($value('clock_in'));

            if ($clockIn === null) {
                $errors[] = __('Row :row: invalid clock in time.', ['row' => $rowNumber]);

                continue;
            }

            $clockOutValue = $value('clock_out');
            $clockOut = $clockOutValue === '' ? null : $this->parseImportTime($clockOutValue);

            if ($clockOutValue !== '' && $clockOut === null) {
                $errors[] = __('Row :row: invalid clock out time.', ['row' => $rowNumber]);

                continue;
            }

            $status = $this->parseImportStatus($value('status'), $clockIn);

            if ($status === null) {
                $errors[] = __('Row :row: invalid status.', ['row' => $rowNumber]);

                continue;
            }

            $email = $value('email');
            $name = $value('user');
            $user = $email !== ''
                ? $usersByEmail->get(Str::lower($email))
                : null;

            if ($user === null && $name !== '') {
                $matches = $usersByName->get(Str::lower($name), collect());

                if ($matches->count() > 1) {
                    $errors[] = __('Row :row: multiple users match ":name".', [
                        'row' => $rowNumber,
                        'name' => $name,
                    ]);

                    continue;
                }

                $user = $matches->first();
            }

            if ($user === null) {
                $errors[] = __('Row :row: user ":user" not found.', [
                    'row' => $rowNumber,
                    'user' => $email !== '' ? $email : $name,
                ]);

                continue;
            }

            $entries[] = [
                'users_id' => $user->id,
                'date' => $date,
                'clock_in' => $clockIn,
                'clock_out' => $clockOut,
                'status' => $status,
            ];
        }

        return [$entries, $errors];
    }

    /**
     * Map normalized header names to field keys.
     *
     * @param  array<int, string>  $header
     * @return array<string, int>
     */
    private function mapImportHeader(array $header): array
    {
        $aliases = [
            'date' => 'date',
            'user' => 'user',
            'name' => 'user',
            'user name' => 'user',
            'employee' => 'user',
            'employee name' => 'user',
            'email' => 'email',
            'user email' => 'email',
            'employee email' => 'email',
            'clock in' => 'clock_in',
            'clockin' => 'clock_in',
            'in' => 'clock_in',
            'clock out' => 'clock_out',
            'clockout' => 'clock_out',
            'out' => 'clock_out',
            'status' => 'status',
        ];

        $fieldIndexes = [];

        foreach ($header as $index => $heading) {
            $normalized = trim((string) preg_replace(
                '/[\s_\-]+/',
                ' ',
                Str::lower(trim($heading)),
            ));
            $field = $aliases[$normalized] ?? null;

            if ($field !== null && ! isset($fieldIndexes[$field])) {
                $fieldIndexes[$field] = $index;
            }
        }

        return $fieldIndexes;
    }

    /**
     * Normalize an imported cell value.
     */
    private function cleanImportValue(string $value): string
    {
        $value = trim($value);

        if (preg_match("/^'[=+\\-@]/", $value) === 1) {
            return substr($value, 1);
        }

        return $value;
    }

    /**
     * Parse an imported date into the database date format.
     */
    private function parseImportDate(string $value): ?string
    {
        foreach (['Y-m-d', 'd/m/Y', 'Y/m/d'] as $format) {
            $date = Carbon::createFromFormat('!'.$format, $value);

            if ($date instanceof Carbon && $date->format($format) === $value) {
                return $date->toDateString();
            }
        }

        return null;
    }

    /**
     * Parse an imported time into the database time format.
     */
    private function parseImportTime(string $value): ?string
    {
        $value = trim($value);

        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $value, $matches) === 1) {
            $hour = (int) $matches[1];
            $minute = (int) $matches[2];
            $second = isset($matches[3]) ? (int) $matches[3] : 0;

            if ($hour > 23 || $minute > 59 || $second > 59) {
                return null;
            }

            return sprintf('%02d:%02d:%02d', $hour, $minute, $second);
        }

        if (is_numeric($value) && (float) $value >= 0 && (float) $value < 1) {
            $seconds = (int) round((float) $value * 86400);

            return sprintf(
                '%02d:%02d:%02d',
                intdiv($seconds, 3600),
                intdiv($seconds % 3600, 60),
                $seconds % 60,
            );
        }

        return null;
    }

    /**
     * Parse an imported attendance status, deriving it when omitted.
     */
    private function parseImportStatus(string $value, string $clockIn): ?AttendanceStatus
    {
        $normalized = Str::lower(trim(str_replace(['_', '-'], ' ', $value)));
        $normalized = trim((string) preg_replace('/\s+/', ' ', $normalized));

        if ($normalized === '') {
            return Attendance::statusForClockIn($clockIn);
        }

        return match ($normalized) {
            'late' => AttendanceStatus::Late,
            'on time', 'ontime' => AttendanceStatus::OnTime,
            default => null,
        };
    }

    /**
     * Read rows from a CSV file.
     *
     * @return array<int, array<int, string>>
     */
    private function parseCsvRows(string $path): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw ValidationException::withMessages([
                'file' => __('The uploaded file could not be read.'),
            ]);
        }

        $delimiter = ',';
        $firstLine = fgets($handle);

        if ($firstLine !== false) {
            $comma = substr_count($firstLine, ',');
            $semicolon = substr_count($firstLine, ';');
            $tab = substr_count($firstLine, "\t");

            if ($semicolon > $comma && $semicolon >= $tab) {
                $delimiter = ';';
            } elseif ($tab > $comma && $tab > $semicolon) {
                $delimiter = "\t";
            }

            rewind($handle);
        }

        $rows = [];

        while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $row = array_map(fn (?string $value): string => trim((string) $value), $row);

            if (implode('', $row) === '') {
                continue;
            }

            if ($rows === []) {
                $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', $row[0]) ?? $row[0];
            }

            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    /**
     * Read rows from an Excel 2003 XML spreadsheet.
     *
     * @return array<int, array<int, string>>
     */
    private function parseXlsRows(string $content): array
    {
        if (stripos($content, '<!DOCTYPE') !== false || stripos($content, '<!ENTITY') !== false) {
            throw ValidationException::withMessages([
                'file' => __('The XLS file is not a valid Excel spreadsheet.'),
            ]);
        }

        $previousUseErrors = libxml_use_internal_errors(true);
        $spreadsheet = simplexml_load_string(
            $content,
            SimpleXMLElement::class,
            LIBXML_NONET | LIBXML_NOCDATA,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previousUseErrors);

        if (! $spreadsheet instanceof SimpleXMLElement) {
            throw ValidationException::withMessages([
                'file' => __('The XLS file is not a valid Excel spreadsheet.'),
            ]);
        }

        $namespace = 'urn:schemas-microsoft-com:office:spreadsheet';
        $spreadsheet->registerXPathNamespace('ss', $namespace);
        $worksheets = $spreadsheet->xpath('//ss:Worksheet');
        $worksheet = $worksheets[0] ?? null;

        if (! $worksheet instanceof SimpleXMLElement) {
            throw ValidationException::withMessages([
                'file' => __('The XLS file does not contain a worksheet.'),
            ]);
        }

        $table = $worksheet->children($namespace)->Table;

        if (! $table instanceof SimpleXMLElement) {
            throw ValidationException::withMessages([
                'file' => __('The XLS file does not contain any rows.'),
            ]);
        }

        $rows = [];

        foreach ($table->children($namespace)->Row as $rowNode) {
            $cells = [];
            $position = 0;

            foreach ($rowNode->children($namespace)->Cell as $cell) {
                $index = $cell->attributes($namespace)['Index'] ?? null;

                if ($index !== null && (int) $index > 0) {
                    $position = (int) $index - 1;
                }

                $cells[$position] = trim((string) $cell->children($namespace)->Data);
                $position++;
            }

            if ($cells === []) {
                continue;
            }

            ksort($cells);
            $rows[] = array_values($cells);
        }

        return $rows;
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
