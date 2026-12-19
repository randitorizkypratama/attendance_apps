import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { History, LogIn, LogOut } from 'lucide-react';
import type { FormEvent } from 'react';
import {
    clockIn as clockInAction,
    clockOut as clockOutAction,
} from '@/actions/App/Http/Controllers/AttendanceController';
import AttendanceStatusBadge from '@/components/attendance-status-badge';
import type { AttendanceStatus } from '@/components/attendance-status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { dashboard } from '@/routes';
import { log as attendanceLog } from '@/routes/attendance';

type AttendanceRecord = {
    id: number;
    clock_in: string | null;
    clock_out: string | null;
    status: AttendanceStatus;
};

type RecentAttendance = AttendanceRecord & {
    date: string;
};

type Props = {
    today: string;
    attendance: AttendanceRecord | null;
    recentAttendances: RecentAttendance[];
};

function formatDisplayDate(date: string): string {
    return new Date(`${date}T00:00:00`).toLocaleDateString('en-US', {
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });
}

function formatTime(time: string | null | undefined): string {
    return time ? time.slice(0, 5) : '—';
}

export default function Dashboard({
    today,
    attendance,
    recentAttendances,
}: Props) {
    const { errors } = usePage().props;
    const clockInForm = useForm({});
    const clockOutForm = useForm({});

    const hasClockedIn = Boolean(attendance?.clock_in);
    const hasClockedOut = Boolean(attendance?.clock_out);

    const handleClockIn = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        clockInForm.post(clockInAction.url(), { preserveScroll: true });
    };

    const handleClockOut = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        clockOutForm.post(clockOutAction.url(), { preserveScroll: true });
    };

    return (
        <>
            <Head title="Dashboard" />

            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto p-4 md:p-6">
                <div className="flex flex-col gap-1">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Dashboard
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {formatDisplayDate(today)}
                    </p>
                </div>

                <div className="grid gap-6 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <div className="flex items-start justify-between gap-4">
                                <div className="flex flex-col gap-1.5">
                                    <CardTitle className="text-base">
                                        Today's attendance
                                    </CardTitle>
                                    <CardDescription>
                                        Record your clock in and clock out for
                                        today.
                                    </CardDescription>
                                </div>
                                {attendance ? (
                                    <AttendanceStatusBadge
                                        status={attendance.status}
                                    />
                                ) : (
                                    <Badge
                                        variant="outline"
                                        className="text-muted-foreground"
                                    >
                                        Not clocked in
                                    </Badge>
                                )}
                            </div>
                        </CardHeader>

                        <CardContent className="flex flex-col gap-6">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="rounded-lg border bg-muted/40 p-4">
                                    <div className="flex items-center gap-2 text-sm text-muted-foreground">
                                        <LogIn className="size-4" />
                                        Clock in
                                    </div>
                                    <p className="mt-2 text-2xl font-semibold tabular-nums">
                                        {formatTime(attendance?.clock_in)}
                                    </p>
                                </div>

                                <div className="rounded-lg border bg-muted/40 p-4">
                                    <div className="flex items-center gap-2 text-sm text-muted-foreground">
                                        <LogOut className="size-4" />
                                        Clock out
                                    </div>
                                    <p className="mt-2 text-2xl font-semibold tabular-nums">
                                        {formatTime(attendance?.clock_out)}
                                    </p>
                                </div>
                            </div>

                            {errors.attendance && (
                                <p
                                    role="alert"
                                    className="rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-destructive"
                                >
                                    {errors.attendance}
                                </p>
                            )}

                            <div className="flex flex-col gap-3 sm:flex-row">
                                <form
                                    onSubmit={handleClockIn}
                                    className="flex-1"
                                >
                                    <Button
                                        type="submit"
                                        size="lg"
                                        className="w-full"
                                        disabled={
                                            clockInForm.processing ||
                                            hasClockedIn
                                        }
                                    >
                                        {clockInForm.processing ? (
                                            <Spinner />
                                        ) : (
                                            <LogIn />
                                        )}
                                        Clock in
                                    </Button>
                                </form>

                                <form
                                    onSubmit={handleClockOut}
                                    className="flex-1"
                                >
                                    <Button
                                        type="submit"
                                        size="lg"
                                        variant="outline"
                                        className="w-full"
                                        disabled={
                                            clockOutForm.processing ||
                                            !hasClockedIn ||
                                            hasClockedOut
                                        }
                                    >
                                        {clockOutForm.processing ? (
                                            <Spinner />
                                        ) : (
                                            <LogOut />
                                        )}
                                        Clock out
                                    </Button>
                                </form>
                            </div>

                            <p className="text-xs text-muted-foreground">
                                Clock-ins after 08:00 are recorded as late.
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <div className="flex items-start justify-between gap-4">
                            <div className="flex flex-col gap-1.5">
                                <CardTitle className="text-base">
                                    Recent attendance
                                </CardTitle>
                                <CardDescription>
                                    Your last 5 attendance records.
                                </CardDescription>
                            </div>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={attendanceLog()} prefetch>
                                    <History />
                                    View all
                                </Link>
                            </Button>
                        </div>
                    </CardHeader>
                    <CardContent>
                        {recentAttendances.length === 0 ? (
                            <p className="py-6 text-center text-sm text-muted-foreground">
                                No previous attendance records yet.
                            </p>
                        ) : (
                            <div className="overflow-x-auto rounded-lg border">
                                <table className="w-full text-sm">
                                    <thead className="bg-muted/50 text-left text-muted-foreground">
                                        <tr>
                                            <th className="px-4 py-2.5 font-medium">
                                                Date
                                            </th>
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
                                        {recentAttendances.map((record) => (
                                            <tr
                                                key={record.id}
                                                className="border-t"
                                            >
                                                <td className="px-4 py-3 tabular-nums">
                                                    {record.date}
                                                </td>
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
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
