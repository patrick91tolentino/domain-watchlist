import type { InertiaFormProps } from '@inertiajs/react';
import type { KeyboardEvent, ReactNode, Ref } from 'react';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

export const ADD_DOMAINS_FORM_ID = 'add-domains-form';

const PASTE_BOX =
    'min-h-40 w-full rounded-lg border border-line-strong bg-surface px-3.5 py-2.5 font-mono text-base text-ink shadow-card outline-none placeholder:text-subtle focus-visible:border-brand focus-visible:ring-4 focus-visible:ring-brand/24 aria-invalid:border-danger-strong sm:text-sm';

type Props = {
    form: InertiaFormProps<{ paste: string }>;
    input: Ref<HTMLTextAreaElement>;
    message: ReactNode;
    perPaste: number;
    onSubmit: () => void;
};

type FieldProps = Pick<Props, 'form' | 'input' | 'perPaste'> & {
    onKeyDown: (event: KeyboardEvent<HTMLTextAreaElement>) => void;
};

function PasteField({ form, input, perPaste, onKeyDown }: FieldProps) {
    const error = form.errors.paste;

    return (
        <div className="flex flex-col gap-1.5">
            <Label htmlFor="paste" className="text-body">
                Domains to add
            </Label>
            <textarea
                ref={input}
                id="paste"
                name="paste"
                data-testid="paste-input"
                rows={6}
                placeholder="example.com, example.org"
                value={form.data.paste}
                onChange={(event) => form.setData('paste', event.target.value)}
                onKeyDown={onKeyDown}
                aria-describedby={cn('paste-help', error && 'paste-error')}
                aria-invalid={error ? true : undefined}
                className={PASTE_BOX}
            />
            <p
                id="paste-help"
                className="text-[13px] leading-[18px] text-ink-muted"
            >
                Separate with spaces, commas or new lines. Up to {perPaste} at a
                time.
            </p>
            {error && (
                <p
                    id="paste-error"
                    data-testid="paste-error"
                    className="text-sm text-danger"
                >
                    {error}
                </p>
            )}
        </div>
    );
}

// The sheet's body. Its state is held by AddDomainsSheet, so closing the sheet keeps the text.
export function AddDomainsForm({
    form,
    input,
    message,
    perPaste,
    onSubmit,
}: Props) {
    function onKeyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
        if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
            event.preventDefault();
            onSubmit();
        }
    }

    return (
        <form
            id={ADD_DOMAINS_FORM_ID}
            className="flex flex-1 flex-col gap-4 overflow-y-auto px-6 py-5"
            onSubmit={(event) => {
                event.preventDefault();
                onSubmit();
            }}
        >
            {message}
            <PasteField
                form={form}
                input={input}
                perPaste={perPaste}
                onKeyDown={onKeyDown}
            />
        </form>
    );
}
