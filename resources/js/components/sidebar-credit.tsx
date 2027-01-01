import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { show as docsShow } from '@/routes/docs';

export function SidebarCredit() {
    const { appVersion } = usePage().props;
    const [year] = useState(() => new Date().getFullYear());

    return (
        <div className="px-2 pb-1 text-xs text-neutral-500 group-data-[collapsible=icon]:hidden dark:text-neutral-400">
            <p>
                ©{' '}
                <a
                    href="https://istic.co/"
                    target="_blank"
                    rel="noopener noreferrer"
                    className="underline"
                >
                    Istic Networks ltd.
                </a>{' '}
                {year}
                {appVersion && (
                    <>
                        {' - '}
                        {appVersion.url ? (
                            <a
                                href={appVersion.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="underline"
                            >
                                {appVersion.label}
                            </a>
                        ) : (
                            <Link
                                href={docsShow('changelog')}
                                className="underline"
                            >
                                {appVersion.label}
                            </Link>
                        )}
                    </>
                )}
            </p>
            <p>
                <Link href={docsShow('privacy')} className="underline">
                    Privacy Policy
                </Link>
                {' - '}
                <Link href={docsShow('cookies')} className="underline">
                    Cookies Policy
                </Link>
            </p>
        </div>
    );
}
