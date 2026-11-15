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

// A2 "Status badges": the fill's lightness follows urgency (solid red, amber, pale green).
const STYLES: Record<Health, BadgeStyle> = {
    expired: {
        label: 'Expired',
        icon: CircleX,
        className: 'border-danger bg-danger text-white',
    },
    expiring_soon: {
        label: 'Expiring soon',
        icon: Clock,
        className: 'border-warning bg-warning text-warning-ink',
    },
    unknown: {
        label: 'Unknown',
        icon: CircleHelp,
        className: 'border-line bg-surface-muted text-body',
    },
    pending: {
        label: 'Checking…',
        icon: Loader2,
        className: 'border-brand-ring bg-brand-soft text-brand-hover',
    },
    ok: {
        label: 'OK',
        icon: CircleCheck,
        className: 'border-success-line bg-success-soft text-success',
    },
    not_registered: {
        label: 'Not registered',
        icon: Minus,
        className: 'border-line-strong bg-surface text-ink-muted',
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
                'inline-flex h-[22px] w-fit items-center gap-1 rounded-full border px-2 text-xs font-semibold whitespace-nowrap',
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
                <span
                    tabIndex={0}
                    className="w-fit rounded-full outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                >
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
