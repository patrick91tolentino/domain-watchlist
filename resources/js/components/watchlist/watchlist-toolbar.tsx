import { Trash2 } from 'lucide-react';
import type { Ref } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';

type Props = {
    total: number;
    selected: number;
    onToggleAll: () => void;
    onRemove: () => void;
    ref: Ref<HTMLDivElement>;
    className?: string;
};

export function WatchlistToolbar({
    total,
    selected,
    onToggleAll,
    onRemove,
    ref,
    className,
}: Props) {
    const allSelected = total > 0 && selected === total;
    const checked = allSelected ? true : selected > 0 ? 'indeterminate' : false;

    return (
        <div
            ref={ref}
            tabIndex={-1}
            className={cn(
                'flex flex-wrap items-center gap-3 px-4 py-3 outline-none',
                className,
            )}
        >
            <label className="inline-flex min-h-6 cursor-pointer items-center gap-2 text-sm font-medium text-body has-disabled:cursor-not-allowed has-disabled:text-disabled">
                <span className="inline-flex size-6 items-center justify-center">
                    <Checkbox
                        data-testid="select-all"
                        checked={checked}
                        disabled={total === 0}
                        onCheckedChange={onToggleAll}
                    />
                </span>
                Select all
            </label>
            <span className="text-sm text-ink-muted tabular-nums">
                {selected} selected
            </span>
            <Button
                data-testid="remove-selected"
                variant="outline"
                className="ml-auto h-9 border-line-strong text-danger hover:bg-ground hover:text-danger disabled:border-line disabled:text-disabled disabled:opacity-100"
                disabled={selected === 0}
                onClick={onRemove}
            >
                <Trash2 aria-hidden="true" />
                Remove selected
            </Button>
        </div>
    );
}
