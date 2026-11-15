import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import WelcomeBackdrop from '@/components/welcome-backdrop';
import { cn } from '@/lib/utils';
import { login, register } from '@/routes';
import { index as watchlist } from '@/routes/watchlist';

const ACTION =
    'group inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg px-5 text-sm font-semibold shadow-card outline-none transition-colors focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 sm:h-10 sm:w-auto';
const PRIMARY = cn(ACTION, 'bg-brand text-white hover:bg-brand-hover');
const SECONDARY = cn(
    ACTION,
    'border border-line-strong bg-surface text-body hover:bg-ground',
);

function BrandTile() {
    return (
        <div className="flex size-14 items-center justify-center rounded-[14px] bg-brand text-white shadow-[0_1px_2px_rgba(16,24,40,0.05),0_8px_20px_-6px_rgba(47,84,235,0.45)]">
            <AppLogoIcon aria-hidden="true" className="size-8" />
        </div>
    );
}

function Arrow() {
    return (
        <ArrowRight
            aria-hidden="true"
            className="size-4 transition-transform motion-safe:group-hover:translate-x-0.5"
        />
    );
}

function Actions({ signedIn }: { signedIn: boolean }) {
    if (signedIn) {
        return (
            <Link href={watchlist()} className={PRIMARY}>
                Open watchlist
                <Arrow />
            </Link>
        );
    }

    return (
        <>
            <Link href={login()} className={PRIMARY}>
                Log in
                <Arrow />
            </Link>
            <Link href={register()} className={SECONDARY}>
                Register
            </Link>
        </>
    );
}

// A2 "Landing page": always light, centred, nothing else on the page.
export default function Welcome() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Welcome" />
            <div className="flex min-h-dvh flex-col bg-surface text-ink">
                <main className="flex flex-1 items-center justify-center px-4 pt-24 pb-4 sm:px-6 lg:px-8">
                    <div className="flex w-full max-w-sm flex-col items-center text-center motion-safe:animate-in motion-safe:duration-700 motion-safe:fade-in sm:max-w-md lg:max-w-lg">
                        <BrandTile />
                        <h1 className="mt-8 text-[30px] leading-9 font-semibold tracking-[-0.02em] sm:text-4xl sm:leading-11 lg:text-[44px] lg:leading-[3.25rem]">
                            Domain Watchlist
                        </h1>
                        <p className="mt-4 text-base leading-7 text-balance text-ink-muted sm:text-lg sm:leading-8">
                            Paste the domains you look after and see, most
                            urgent first, which ones are about to expire. Each
                            one is checked with its registry in the background.
                        </p>
                        <div className="mt-10 flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
                            <Actions signedIn={auth.user !== null} />
                        </div>
                    </div>
                </main>
                <WelcomeBackdrop />
            </div>
        </>
    );
}
