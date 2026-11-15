import { usePage } from '@inertiajs/react';

import AppLogoIcon from '@/components/app-logo-icon';

export default function AppLogo() {
    const { name } = usePage().props;

    return (
        <>
            <div className="flex aspect-square size-8 items-center justify-center rounded-[9px] bg-brand text-white">
                <AppLogoIcon aria-hidden="true" className="size-5" />
            </div>
            <div className="ml-1 grid flex-1 text-left">
                <span className="truncate text-[15px] leading-[22px] font-bold text-ink">
                    {name}
                </span>
            </div>
        </>
    );
}
