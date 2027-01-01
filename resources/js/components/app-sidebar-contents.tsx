import { Link, router, usePage } from '@inertiajs/react';
import {
    CircleAlert,
    FolderGit2,
    ListOrdered,
    LogOut,
    Repeat,
    ShieldCheck,
    SlidersHorizontal,
    User,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import {
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { UserInfo } from '@/components/user-info';
import { cleanupMobileNavigation } from '@/hooks/use-mobile-navigation';
import { feed, logout } from '@/routes';
import { edit as connectionsEdit } from '@/routes/connections';
import { show as docsShow } from '@/routes/docs';
import { keepUp, loop } from '@/routes/feed';
import { edit as feedSettingsEdit } from '@/routes/feed/settings';
import { edit as profileEdit } from '@/routes/profile';
import { edit as securityEdit } from '@/routes/security';
import type { NavItem } from '@/types';

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/aquarion/bloom',
        icon: FolderGit2,
    },
    {
        title: 'Report an issue',
        href: 'https://github.com/aquarion/bloom/issues/new',
        icon: CircleAlert,
    },
];

const feedNavItems: NavItem[] = [
    {
        title: 'Loop recent',
        href: loop(),
        icon: Repeat,
    },
    {
        title: 'Keep up',
        href: keepUp(),
        icon: ListOrdered,
    },
    {
        title: 'Accounts',
        href: connectionsEdit(),
        icon: Users,
    },
];

const settingsNavItems: NavItem[] = [
    {
        title: 'Profile',
        href: profileEdit(),
        icon: User,
    },
    {
        title: 'Security',
        href: securityEdit(),
        icon: ShieldCheck,
    },
    {
        title: 'Feed Settings',
        href: feedSettingsEdit(),
        icon: SlidersHorizontal,
    },
];

const handleLogout = () => {
    cleanupMobileNavigation();
    router.flushAll();
};

export function AppSidebarContents() {
    const { auth, appVersion } = usePage().props;

    return (
        <>
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            {/* Not prefetched: where this leads changes with the mode. */}
                            <Link href={feed()}>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                {auth.user && (
                    <div className="flex items-center gap-2 px-2 py-1 group-data-[collapsible=icon]:hidden">
                        <UserInfo user={auth.user} showEmail />
                    </div>
                )}
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={feedNavItems} label="Feed" />
                <NavMain items={settingsNavItems} label="Settings" />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                {appVersion && (
                    <div className="px-3 pb-1 text-xs text-neutral-500 group-data-[collapsible=icon]:hidden dark:text-neutral-400">
                        {appVersion.url ? (
                            <a
                                href={appVersion.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="hover:underline"
                            >
                                {appVersion.label}
                            </a>
                        ) : (
                            <Link
                                href={docsShow('changelog')}
                                className="hover:underline"
                            >
                                {appVersion.label}
                            </Link>
                        )}
                    </div>
                )}
                <SidebarMenu className="group-data-[collapsible=icon]:hidden">
                    <SidebarMenuItem>
                        <SidebarMenuButton asChild size="sm">
                            <Link
                                href={docsShow('privacy')}
                                className="text-xs text-neutral-500 dark:text-neutral-400"
                            >
                                <span>Terms and Conditions</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton asChild>
                            <Link
                                href={logout()}
                                method="post"
                                as="button"
                                onClick={handleLogout}
                                data-test="logout-button"
                            >
                                <LogOut />
                                <span>Log out</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarFooter>
        </>
    );
}
