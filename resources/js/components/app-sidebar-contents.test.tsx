import { render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AppSidebarContents } from '@/components/app-sidebar-contents';
import { SidebarProvider } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';

let mockAppVersion: { label: string; url: string | null } | null = null;

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
    usePage: () => ({
        props: {
            auth: { user: null },
            appVersion: mockAppVersion,
        },
        url: '/feed',
    }),
    router: { flushAll: vi.fn() },
}));

function renderSidebar() {
    return render(
        <TooltipProvider>
            <SidebarProvider>
                <AppSidebarContents />
            </SidebarProvider>
        </TooltipProvider>,
    );
}

describe('AppSidebarContents — credit and legal links', () => {
    beforeEach(() => {
        mockAppVersion = null;
        vi.useFakeTimers({ now: new Date('2031-06-15T12:00:00Z') });
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('credits Istic Networks with the current year and the version', () => {
        mockAppVersion = { label: 'v1.12.0', url: null };
        renderSidebar();

        const maker = screen.getByRole('link', { name: 'Istic Networks ltd.' });
        expect(maker).toHaveAttribute('href', 'https://istic.co/');
        expect(maker.closest('p')).toHaveTextContent(
            /^© Istic Networks ltd\. 2031 - v1\.12\.0$/,
        );
    });

    it('leaves out the dash when there is no version', () => {
        renderSidebar();

        expect(
            screen
                .getByRole('link', { name: 'Istic Networks ltd.' })
                .closest('p'),
        ).toHaveTextContent(/^© Istic Networks ltd\. 2031$/);
    });

    it('links to both policies in place of "Terms and Conditions"', () => {
        renderSidebar();

        expect(
            screen.getByRole('link', { name: 'Privacy Policy' }),
        ).toHaveAttribute('href', '/docs/privacy');
        expect(
            screen.getByRole('link', { name: 'Cookies Policy' }),
        ).toHaveAttribute('href', '/docs/cookies');
        expect(
            screen.queryByRole('link', { name: 'Terms and Conditions' }),
        ).not.toBeInTheDocument();
    });
});

describe('AppSidebarContents — version label link', () => {
    beforeEach(() => {
        mockAppVersion = null;
    });

    it('deep-links to appVersion.url when provided, in a new tab', () => {
        mockAppVersion = {
            label: 'v1.12.0',
            url: 'https://github.com/aquarion/bloom/commit/abc123',
        };
        renderSidebar();

        const link = screen.getByRole('link', { name: 'v1.12.0' });
        expect(link).toHaveAttribute(
            'href',
            'https://github.com/aquarion/bloom/commit/abc123',
        );
        expect(link).toHaveAttribute('target', '_blank');
        expect(link).toHaveAttribute('rel', 'noopener noreferrer');
    });

    it('falls back to the changelog page when appVersion.url is null', () => {
        mockAppVersion = { label: 'v1.12.0', url: null };
        renderSidebar();

        const link = screen.getByRole('link', { name: 'v1.12.0' });
        expect(link).toHaveAttribute('href', '/docs/changelog');
    });

    it('shows no version label when appVersion is null', () => {
        mockAppVersion = null;
        renderSidebar();

        expect(
            screen.queryByRole('link', { name: /^v\d/ }),
        ).not.toBeInTheDocument();
    });
});

describe('AppSidebarContents — feed modes', () => {
    it('lists both modes under Feed, each with its own address', () => {
        renderSidebar();

        expect(screen.getByText('Feed')).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: 'Loop recent' }),
        ).toHaveAttribute('href', '/feed/loop');
        expect(screen.getByRole('link', { name: 'Keep up' })).toHaveAttribute(
            'href',
            '/feed/keep-up',
        );
    });
});

describe('AppSidebarContents — menu sections', () => {
    function linksInSection(label: string) {
        const section = screen
            .getByText(label, { selector: '[data-sidebar="group-label"]' })
            .closest<HTMLElement>('[data-sidebar="group"]')!;

        return within(section)
            .getAllByRole('link')
            .map((link) => [link.textContent, link.getAttribute('href')]);
    }

    it('keeps only the feed modes under Feed', () => {
        renderSidebar();

        expect(linksInSection('Feed')).toEqual([
            ['Loop recent', '/feed/loop'],
            ['Keep up', '/feed/keep-up'],
        ]);
    });

    it('lists Accounts and Bloom Settings under Bloom', () => {
        renderSidebar();

        expect(linksInSection('Bloom')).toEqual([
            ['Accounts', '/settings/connections'],
            ['Profile', '/settings/profile'],
            ['Security', '/settings/security'],
            ['Bloom Settings', '/settings/feed'],
        ]);
        expect(screen.queryByText('Settings')).not.toBeInTheDocument();
        expect(screen.queryByText('Feed Settings')).not.toBeInTheDocument();
    });
});
