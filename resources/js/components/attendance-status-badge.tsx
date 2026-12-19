import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

export type AttendanceStatus = 'on_time' | 'late';

export default function AttendanceStatusBadge({
    status,
}: {
    status: AttendanceStatus;
}) {
    const isLate = status === 'late';

    return (
        <Badge
            variant="outline"
            className={cn(
                'border-transparent',
                isLate
                    ? 'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-400'
                    : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-400',
            )}
        >
            {isLate ? 'Late' : 'On time'}
        </Badge>
    );
}
