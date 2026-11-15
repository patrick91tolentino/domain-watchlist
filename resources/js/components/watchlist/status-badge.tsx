import {
    CircleCheck,
    CircleHelp,
    CircleX,
    Clock,
    Loader2,
    Minus,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import type { Health, WatchlistRow } from '@/types/watchlist';

type BadgeStyle = { label: string; icon: LucideIcon; className: string };

// Text uses the 700 shade where the 600 one is under 4.5:1 on white (amber, green).
const STYLES: Record<Health, BadgeStyle> = {
    expired: {
        label: 'Expired',
        icon: CircleX,
        className:
            'border-red-600 bg-red-50 text-red-700 dark:border-red-400 dark:bg-red-950 dark:text-red-400',
    },
    expiring_soon: {
        label: 'Expiring soon',
        icon: Clock,
        className:
            'border-amber-600 bg-amber-50 text-amber-800 dark:border-amber-400 dark:bg-amber-950 dark:text-amber-400',
    },
    unknown: {
        label: 'Unknown',
        icon: CircleHelp,
        className:
            'border-gray-600 bg-gray-50 text-gray-700 dark:border-gray-400 dark:bg-gray-900 dark:text-gray-300',
    },
    pending: {
        label: 'Checking…',
        icon: Loader2,
        className:
            'border-blue-600 bg-blue-50 text-blue-700 dark:border-blue-400 dark:bg-blue-950 dark:text-blue-400',
    },
    ok: {
        label: 'OK',
        icon: CircleCheck,
        className:
            'border-green-600 bg-green-50 text-green-800 dark:border-green-400 dark:bg-green-950 dark:text-green-400',
    },
    not_registered: {
        label: 'Not registered',
        icon: Minus,
        className:
            'border-slate-600 bg-transparent text-slate-700 dark:border-slate-400 dark:text-slate-300',
    },
};

const NOT_REGISTERED_HINT =
    "The registry has no record. That doesn't guarantee you can buy it.";

function Pill({
    health,
    label,
    testId,
}: {
    health: Health;
    label: string;
    testId?: string;
}) {
    const style = STYLES[health];
    const Icon = style.icon;

    return (
        <span
            data-testid={testId}
            className={cn(
                'inline-flex w-fit items-center gap-1 rounded-md border px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                style.className,
            )}
        >
            <Icon
                aria-hidden="true"
                className={cn(
                    'size-3.5',
                    health === 'pending' && 'motion-safe:animate-spin',
                )}
            />
            {label}
        </span>
    );
}

export function CheckingBadge() {
    return <Pill health="pending" label={STYLES.pending.label} />;
}

export function StatusBadge({ row }: { row: WatchlistRow }) {
    const health = row.health;
    const label = row.inRedemption
        ? 'Expired (in redemption)'
        : STYLES[health].label;
    const pill = (
        <Pill health={health} label={label} testId={`status-${row.name}`} />
    );

    if (health !== 'not_registered') {
        return pill;
    }

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <span tabIndex={0} className="w-fit rounded-md">
                    {pill}
                </span>
            </TooltipTrigger>
            <TooltipContent>{NOT_REGISTERED_HINT}</TooltipContent>
        </Tooltip>
    );
}

export function statusNote(row: WatchlistRow): string | null {
    if (row.inRedemption) {
        return "The registry will delete it unless it's restored";
    }

    return row.health === 'unknown' ? row.reason : null;
}
