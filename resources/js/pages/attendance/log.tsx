import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronLeft,
    ChevronRight,
    Download,
    Upload,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import AttendanceStatusBadge, {
    type AttendanceStatus,
} from '@/components/attendance-status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { dashboard } from '@/routes';
import {
    exportMethod as attendanceExport,
    importMethod as attendanceImport,
    log as attendanceLog,
} from '@/routes/attendance';

type UserRole = 'employee' | 'hr';

type AttendanceUser = {
    id: number;
    name: string;
    role: UserRole;
};

type AttendanceRecord = {
    id: number;
    date: string;
    clock_in: string | null;
    clock_out: string | null;
    status: AttendanceStatus;
    user: AttendanceUser | null;
};

type PaginatedAttendances = {
    data: AttendanceRecord[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = {
    attendances: PaginatedAttendances;
    isHr: boolean;
    users: AttendanceUser[];
    filters: {
        user_id: number | null;
    };
};

function formatRole(role: UserRole): string {
    return role === 'hr' ? 'HR' : 'Employee';
}

function formatTime(time: string | null): string {
    return time ? time.slice(0, 5) : '—';
}

function formatDate(date: string): string {
    return new Date(`${date}T00:00:00`).toLocaleDateString('en-US', {
        weekday: 'short',
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    });
}

export default function AttendanceLog({
    attendances,
    isHr,
    users,
    filters,
}: Props) {
    const [importOpen, setImportOpen] = useState(false);
    const importForm = useForm({ file: null as File | null });

    const handleUserFilterChange = (value: string) => {
        router.get(
            attendanceLog.url(),
            value === 'all' ? {} : { user_id: value },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const handleImportDialogChange = (open: boolean) => {
        setImportOpen(open);

        if (!open) {
            importForm.reset();
            importForm.clearErrors();
        }
    };

    const handleImportSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        importForm.post(attendanceImport.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                importForm.reset();
                setImportOpen(false);
            },
        });
    };

    const exportUrl = (format: 'csv' | 'xls') =>
        attendanceExport.url(format, {
            query:
                filters.user_id !== null
                    ? { user_id: filters.user_id }
                    : undefined,
        });

    return (
        <>
            <Head title="Attendance Log" />

            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto p-4 md:p-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex flex-col gap-1">
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Attendance Log
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {isHr
                                ? 'Attendance history for all users.'
                                : 'Your attendance history.'}
                        </p>
                    </div>

                    <Button variant="outline" asChild>
                        <Link href={dashboard()} prefetch>
                            <ArrowLeft />
                            Back to dashboard
                        </Link>
                    </Button>
                </div>

                <Card>
                    <CardHeader>
                        <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                            <div className="flex flex-col gap-1.5">
                                <CardTitle className="text-base">
                                    Attendance records
                                </CardTitle>
                                <CardDescription>
                                    {attendances.total === 0
                                        ? 'No attendance records yet.'
                                        : `Showing ${attendances.from}–${attendances.to} of ${attendances.total} records.`}
                                </CardDescription>
                            </div>

                            <div className="flex flex-col gap-3 sm:flex-row sm:items-end">
                                {isHr && (
                                    <div className="flex flex-col gap-1.5">
                                        <Label
                                            htmlFor="user-filter"
                                            className="text-xs text-muted-foreground"
                                        >
                                            Filter by user
                                        </Label>
                                        <Select
                                            value={
                                                filters.user_id !== null
                                                    ? String(filters.user_id)
                                                    : 'all'
                                            }
                                            onValueChange={
                                                handleUserFilterChange
                                            }
                                        >
                                            <SelectTrigger
                                                id="user-filter"
                                                className="w-full sm:w-64"
                                            >
                                                <SelectValue placeholder="All users" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="all">
                                                    All users
                                                </SelectItem>
                                                {users.map((user) => (
                                                    <SelectItem
                                                        key={user.id}
                                                        value={String(user.id)}
                                                    >
                                                        {user.name} (
                                                        {formatRole(
                                                            user.role,
                                                        )}
                                                        )
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                )}

                                {isHr && (
                                    <div className="flex flex-col gap-1.5">
                                        <span className="text-xs text-muted-foreground">
                                            Import / Export
                                        </span>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                type="button"
                                                onClick={() =>
                                                    setImportOpen(true)
                                                }
                                            >
                                                <Upload />
                                                Import
                                            </Button>
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                asChild
                                            >
                                                <a
                                                    href={exportUrl('csv')}
                                                    download
                                                >
                                                    <Download />
                                                    Export CSV
                                                </a>
                                            </Button>
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                asChild
                                            >
                                                <a
                                                    href={exportUrl('xls')}
                                                    download
                                                >
                                                    <Download />
                                                    Export XLS
                                                </a>
                                            </Button>
                                        </div>
                                    </div>
                                )}
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4">
                        {attendances.data.length === 0 ? (
                            <p className="py-6 text-center text-sm text-muted-foreground">
                                {isHr
                                    ? filters.user_id !== null
                                        ? 'No attendance records found for this user.'
                                        : 'No attendance records yet.'
                                    : 'You have not recorded any attendance yet.'}
                            </p>
                        ) : (
                            <div className="overflow-x-auto rounded-lg border">
                                <table className="w-full text-sm">
                                    <thead className="bg-muted/50 text-left text-muted-foreground">
                                        <tr>
                                            <th className="px-4 py-2.5 font-medium">
                                                Date
                                            </th>
                                            {isHr && (
                                                <th className="px-4 py-2.5 font-medium">
                                                    User
                                                </th>
                                            )}
                                            <th className="px-4 py-2.5 font-medium">
                                                Clock in
                                            </th>
                                            <th className="px-4 py-2.5 font-medium">
                                                Clock out
                                            </th>
                                            <th className="px-4 py-2.5 font-medium">
                                                Status
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {attendances.data.map((record) => (
                                            <tr
                                                key={record.id}
                                                className="border-t"
                                            >
                                                <td className="px-4 py-3 whitespace-nowrap tabular-nums">
                                                    {formatDate(record.date)}
                                                </td>
                                                {isHr && (
                                                    <td className="px-4 py-3">
                                                        {record.user ? (
                                                            <div className="flex items-center gap-2">
                                                                <span className="font-medium">
                                                                    {
                                                                        record
                                                                            .user
                                                                            .name
                                                                    }
                                                                </span>
                                                                <Badge
                                                                    variant="outline"
                                                                    className="text-muted-foreground"
                                                                >
                                                                    {formatRole(
                                                                        record
                                                                            .user
                                                                            .role,
                                                                    )}
                                                                </Badge>
                                                            </div>
                                                        ) : (
                                                            '—'
                                                        )}
                                                    </td>
                                                )}
                                                <td className="px-4 py-3 tabular-nums">
                                                    {formatTime(
                                                        record.clock_in,
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 tabular-nums">
                                                    {formatTime(
                                                        record.clock_out,
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <AttendanceStatusBadge
                                                        status={record.status}
                                                    />
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        {attendances.last_page > 1 && (
                            <div className="flex flex-col gap-3 border-t pt-4 sm:flex-row sm:items-center sm:justify-between">
                                <p className="text-sm text-muted-foreground">
                                    Page {attendances.current_page} of{' '}
                                    {attendances.last_page}
                                </p>

                                <div className="flex items-center gap-2">
                                    {attendances.prev_page_url ? (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <Link
                                                href={
                                                    attendances.prev_page_url
                                                }
                                                preserveScroll
                                            >
                                                <ChevronLeft />
                                                Previous
                                            </Link>
                                        </Button>
                                    ) : (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            disabled
                                        >
                                            <ChevronLeft />
                                            Previous
                                        </Button>
                                    )}

                                    {attendances.next_page_url ? (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <Link
                                                href={
                                                    attendances.next_page_url
                                                }
                                                preserveScroll
                                            >
                                                Next
                                                <ChevronRight />
                                            </Link>
                                        </Button>
                                    ) : (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            disabled
                                        >
                                            Next
                                            <ChevronRight />
                                        </Button>
                                    )}
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>

            <Dialog
                open={importOpen}
                onOpenChange={handleImportDialogChange}
            >
                <DialogContent>
                    <form
                        onSubmit={handleImportSubmit}
                        className="grid gap-4"
                    >
                        <DialogHeader>
                            <DialogTitle>Import attendance</DialogTitle>
                            <DialogDescription>
                                Upload a CSV or XLS file to create or update
                                attendance records.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="grid gap-2">
                            <Label htmlFor="attendance-import-file">
                                Attendance file
                            </Label>
                            <Input
                                id="attendance-import-file"
                                type="file"
                                accept=".csv,.xls"
                                onChange={(event) =>
                                    importForm.setData(
                                        'file',
                                        event.target.files?.[0] ?? null,
                                    )
                                }
                            />
                            <p className="text-xs text-muted-foreground">
                                Required columns: Date, Clock in, and User (or
                                Email). Optional columns: Clock out, Status.
                            </p>
                        </div>

                        {importForm.errors.file && (
                            <p
                                role="alert"
                                className="rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-destructive"
                            >
                                {importForm.errors.file}
                            </p>
                        )}

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={importForm.processing}
                                onClick={() =>
                                    handleImportDialogChange(false)
                                }
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    importForm.processing ||
                                    !importForm.data.file
                                }
                            >
                                {importForm.processing ? (
                                    <Spinner />
                                ) : (
                                    <Upload />
                                )}
                                Import
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

AttendanceLog.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
        {
            title: 'Attendance Log',
            href: attendanceLog(),
        },
    ],
};
