import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { domainCount } from '@/components/watchlist/copy';

type Props = {
    count: number;
    open: boolean;
    removing: boolean;
    onOpenChange: (open: boolean) => void;
    onConfirm: () => void;
    onClosed: () => void;
};

export function RemoveDialog({
    count,
    open,
    removing,
    onOpenChange,
    onConfirm,
    onClosed,
}: Props) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    onClosed();
                }}
            >
                <DialogTitle>Remove {domainCount(count)}?</DialogTitle>
                <DialogDescription>
                    They'll be removed from your watchlist. This can't be
                    undone.
                </DialogDescription>
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="outline" className="h-11 sm:h-10">
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button
                        data-testid="confirm-remove"
                        variant="destructive"
                        className="h-11 sm:h-10"
                        disabled={removing}
                        onClick={onConfirm}
                    >
                        Remove
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
