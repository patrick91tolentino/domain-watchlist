import type { Ref } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';

type Props = {
    total: number;
    selected: number;
    onToggleAll: () => void;
    onRemove: () => void;
    ref: Ref<HTMLDivElement>;
};

export function WatchlistToolbar({
    total,
    selected,
    onToggleAll,
    onRemove,
    ref,
}: Props) {
    const allSelected = total > 0 && selected === total;
    const checked = allSelected ? true : selected > 0 ? 'indeterminate' : false;

    return (
        <div
            ref={ref}
            tabIndex={-1}
            className="flex flex-wrap items-center gap-3 rounded-md outline-none"
        >
            <label className="inline-flex min-h-6 cursor-pointer items-center gap-2 text-sm">
                <span className="inline-flex size-6 items-center justify-center">
                    <Checkbox
                        data-testid="select-all"
                        checked={checked}
                        onCheckedChange={onToggleAll}
                    />
                </span>
                Select all
            </label>
            <span className="text-sm text-muted-foreground">
                {selected} selected
            </span>
            <Button
                data-testid="remove-selected"
                variant="destructive"
                className="ml-auto"
                disabled={selected === 0}
                onClick={onRemove}
            >
                Remove selected
            </Button>
        </div>
    );
}
