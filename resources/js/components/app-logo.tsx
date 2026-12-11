import { usePage } from '@inertiajs/react';

import AppLogoIcon from '@/components/app-logo-icon';

export default function AppLogo() {
    const { name } = usePage().props;

    return (
        <>
            {/* Tanda E logo resmi (UX-11); saat menu diciutkan hanya tanda ini yang tampil. */}
            <div className="flex aspect-square size-8 items-center justify-center">
                <AppLogoIcon className="h-7 w-auto text-foreground" />
            </div>
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    {name}
                </span>
            </div>
        </>
    );
}
