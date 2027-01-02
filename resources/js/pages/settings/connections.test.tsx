import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import type {
    BlueskyConnection,
    MastodonConnection,
} from '@/components/settings/provider-section';
import Connections from './connections';

type FormRenderProps = {
    processing: boolean;
    errors: Record<string, string>;
};

const { routerDelete } = vi.hoisted(() => ({ routerDelete: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
    Form: ({
        action,
        method,
        children,
    }: {
        action?: string;
        method?: string;
        children: (props: FormRenderProps) => ReactNode;
    }) => (
        <form
            action={action}
            method={method}
            onSubmit={(e) => e.preventDefault()}
        >
            {children({ processing: false, errors: {} })}
        </form>
    ),
    useForm: (initial: Record<string, unknown>) => {
        const [data, setData] = useState(initial);

        return {
            data,
            setData: (key: string, value: unknown) =>
                setData((prev) => ({ ...prev, [key]: value })),
            put: vi.fn(),
            processing: false,
        };
    },
    // A far-future confirmation keeps disconnect's step-up from prompting a tap.
    usePage: () => ({ props: { passkeyConfirmedUntil: 4_102_444_800_000 } }),
    router: { delete: routerDelete },
}));

vi.mock('@/routes/bluesky', () => ({
    default: {
        store: { form: () => ({ action: '/auth/bluesky', method: 'post' }) },
        update: {
            form: ({ id }: { id: number }) => ({
                action: `/auth/connections/${id}/bluesky`,
                method: 'patch',
            }),
        },
    },
}));

vi.mock('@/routes/bluesky/oauth', () => ({
    default: {
        redirect: {
            form: () => ({ action: '/auth/bluesky/oauth', method: 'post' }),
        },
        reauth: {
            form: ({ id }: { id: number }) => ({
                action: `/auth/connections/${id}/bluesky/oauth`,
                method: 'post',
            }),
        },
    },
}));

vi.mock('@/routes/docs', () => ({
    show: (page: string) => ({ url: `/docs/${page}` }),
}));

vi.mock('@/routes/mastodon', () => ({
    default: {
        redirect: {
            form: () => ({ action: '/auth/mastodon', method: 'post' }),
        },
        reauth: {
            form: ({ id }: { id: number }) => ({
                action: `/auth/connections/${id}/mastodon`,
                method: 'post',
            }),
        },
    },
}));

vi.mock('@/routes/connections', () => ({
    edit: () => ({ url: '/settings/connections' }),
    destroy: {
        url: ({ account }: { account: number }) =>
            `/auth/connections/${account}`,
        form: ({ account }: { account: number }) => ({
            action: `/auth/connections/${account}`,
            method: 'delete',
        }),
    },
}));

vi.mock('@/routes/connections/bluesky-feeds', () => ({
    default: {
        browse: () => ({ url: '/settings/connections/bluesky-feeds' }),
    },
}));

vi.mock('@/routes/connections/public-mastodon', () => ({
    default: {
        store: {
            form: () => ({
                action: '/auth/connections/public-mastodon',
                method: 'post',
            }),
        },
    },
}));

vi.mock(
    '@/actions/App/Http/Controllers/Settings/FeedSettingsController',
    () => ({
        default: {
            updateAccount: {
                url: ({ account }: { account: number }) =>
                    `/settings/connections/${account}/feed`,
            },
        },
    }),
);

vi.mock('@/components/InstanceCombobox', () => ({
    default: ({
        id,
        name,
        placeholder,
    }: {
        id: string;
        name: string;
        placeholder?: string;
    }) => <input id={id} name={name} placeholder={placeholder} />,
}));

const makeConnection = (
    overrides: Partial<MastodonConnection> = {},
): MastodonConnection => ({
    id: 1,
    provider: 'mastodon',
    feed_type: 'home',
    handle: '@alice@fosstodon.org',
    instance_url: 'https://fosstodon.org',
    auth_failed_at: null,
    feed_name: null,
    feed_settings: null,
    ...overrides,
});

const makeBlueskyConnection = (
    overrides: Partial<BlueskyConnection> = {},
): BlueskyConnection => ({
    id: 10,
    provider: 'bluesky',
    feed_type: 'home',
    handle: 'alice.bsky.social',
    instance_url: null,
    auth_failed_at: null,
    feed_name: null,
    feed_settings: null,
    ...overrides,
});

describe('Connections', () => {
    it('renders both provider section headings', () => {
        render(<Connections connections={[]} />);

        expect(screen.getByText('Mastodon')).toBeInTheDocument();
        expect(screen.getByText('Bluesky and atproto')).toBeInTheDocument();
    });

    it('renders a connected account with a disconnect button', () => {
        const connection = makeConnection();
        render(<Connections connections={[connection]} />);

        const row = screen.getByTestId('account-1');
        expect(row).toBeInTheDocument();
        expect(screen.getByText('@alice@fosstodon.org')).toBeInTheDocument();
        expect(screen.getByText('Disconnect')).toBeInTheDocument();
    });

    it('renders the reauth form instead when auth has failed', () => {
        const connection = makeConnection({ auth_failed_at: '2024-01-01' });
        render(<Connections connections={[connection]} />);

        expect(screen.getByText('Reconnect')).toBeInTheDocument();
        expect(screen.getByText(/credentials expired/)).toBeInTheDocument();
    });

    it.each([null, '2024-01-01'])(
        'shows an @ and the server for accounts that are not on Bluesky (auth_failed_at: %s)',
        (auth_failed_at) => {
            render(
                <Connections
                    connections={[
                        makeBlueskyConnection({
                            id: 1,
                            handle: '@alice.example',
                            instance_url: 'https://bsky.social',
                            hosted_by_bluesky: true,
                            auth_failed_at,
                        }),
                        makeBlueskyConnection({
                            id: 2,
                            handle: '@bob.example',
                            instance_url: 'https://blacksky.app',
                            hosted_by_bluesky: false,
                            auth_failed_at,
                        }),
                    ]}
                />,
            );

            const hosted = within(screen.getByTestId('account-1'));
            expect(hosted.getByText('@alice.example')).toBeInTheDocument();
            expect(hosted.queryByText('(bsky.social)')).not.toBeInTheDocument();

            const other = within(screen.getByTestId('account-2'));
            expect(other.getByText('bob.example')).toBeInTheDocument();
            expect(other.getByText('(blacksky.app)')).toBeInTheDocument();
        },
    );

    it('renders a secondary-list row with a remove button', () => {
        const connection = makeConnection({
            id: 2,
            feed_type: 'public_mastodon',
            handle: null,
        });
        render(<Connections connections={[connection]} />);

        expect(screen.getByTestId('account-2')).toBeInTheDocument();
        expect(screen.getByText('Remove')).toBeInTheDocument();
    });

    it('renders a known status message', () => {
        render(<Connections connections={[]} status="mastodon-connected" />);

        expect(
            screen.getByText('Mastodon account connected.'),
        ).toBeInTheDocument();
    });

    it('says when the feed settings of an account were saved', () => {
        render(
            <Connections
                connections={[]}
                status="account-feed-settings-updated"
            />,
        );

        expect(
            screen.getByText('Feed settings saved for that account.'),
        ).toBeInTheDocument();
    });

    it('renders a bluesky-specific status message', () => {
        render(<Connections connections={[]} status="bluesky-connected" />);

        expect(screen.getByText('Account connected.')).toBeInTheDocument();
    });

    it('renders the bluesky reauth form with an app-password field instead of the mastodon reconnect button', () => {
        const connection = makeBlueskyConnection({
            auth_failed_at: '2024-01-01',
        });
        render(<Connections connections={[connection]} />);

        expect(screen.getByLabelText('New app password')).toBeInTheDocument();
        expect(screen.getByText(/credentials expired/)).toBeInTheDocument();
    });

    it('toggles feed settings and disables the age cutoff input when Inherit is checked', async () => {
        const user = userEvent.setup();
        const connection = makeConnection({
            feed_settings: { max_posts: 20, max_age_days: 7 },
        });
        render(<Connections connections={[connection]} />);

        expect(screen.queryByLabelText('Max posts')).not.toBeInTheDocument();

        await user.click(screen.getByText('Feed settings'));

        const maxPosts = screen.getByLabelText('Max posts');
        const ageCutoff = screen.getByLabelText('Age cutoff (days)');
        expect(maxPosts).toHaveValue(20);
        expect(ageCutoff).not.toBeDisabled();

        await user.click(screen.getByLabelText('Inherit'));

        expect(ageCutoff).toBeDisabled();
    });

    it('renders the mastodon add-account and add-timeline forms', () => {
        render(<Connections connections={[]} />);

        expect(
            screen.getByLabelText('Instance URL', {
                selector: '#instance_url',
            }),
        ).toBeInTheDocument();
        expect(screen.getByText('Connect Mastodon')).toBeInTheDocument();
        expect(screen.getByText('Add public timeline')).toBeInTheDocument();
        expect(
            screen.getByLabelText('Instance URL', {
                selector: '#public_instance_url',
            }),
        ).toBeInTheDocument();
        expect(screen.getByText('Add timeline')).toBeInTheDocument();
    });

    it('renders the bluesky add-account form and hides the add-feed form without a home account', () => {
        render(<Connections connections={[]} />);

        expect(screen.getByLabelText('Handle')).toBeInTheDocument();
        expect(screen.getByLabelText('App Password')).toBeInTheDocument();
        expect(screen.getByText('Connect account')).toBeInTheDocument();
        expect(
            screen.queryByText('Add algorithmic feed'),
        ).not.toBeInTheDocument();
    });

    it('shows the add-feed link once a bluesky home account exists', () => {
        const connection = makeBlueskyConnection();
        render(<Connections connections={[connection]} />);

        expect(screen.getByText('Add algorithmic feed')).toBeInTheDocument();
        expect(
            screen.getByText(
                /from Bluesky, Blacksky or any other atproto site/,
            ),
        ).toBeInTheDocument();
        const link = screen.getByText('Browse feeds');
        expect(link.closest('a')).toHaveAttribute(
            'href',
            '/settings/connections/bluesky-feeds',
        );
    });

    it('renders a bluesky algorithmic feed row with its resolved name and live-resolved owner, without the raw uri or placeholder text', () => {
        const connection = makeBlueskyConnection({
            id: 11,
            feed_type: 'bluesky_feed',
            handle: null,
            feed_name: "What's Hot",
            feed_avatar: 'https://cdn.bsky.app/avatar.jpg',
            feed_creator_handle: 'bsky.app',
            feed_settings: { feed_uri: 'at://did:plc:abc/feed/whats-hot' },
        });
        render(<Connections connections={[connection]} />);

        const row = screen.getByTestId('account-11');
        expect(within(row).getByText("What's Hot")).toBeInTheDocument();
        expect(within(row).getByText(/by @bsky\.app/)).toBeInTheDocument();
        expect(
            within(row).queryByText('at://did:plc:abc/feed/whats-hot'),
        ).not.toBeInTheDocument();
        expect(
            within(row).queryByText(/algorithmic feed/i),
        ).not.toBeInTheDocument();
    });

    it('renders just the bluesky icon when no name resolved, with no raw uri or placeholder text', () => {
        const connection = makeBlueskyConnection({
            id: 12,
            feed_type: 'bluesky_feed',
            handle: null,
            feed_name: null,
            feed_settings: { feed_uri: 'at://did:plc:abc/feed/whats-hot' },
        });
        render(<Connections connections={[connection]} />);

        const row = screen.getByTestId('account-12');
        expect(
            within(row).queryByText('at://did:plc:abc/feed/whats-hot'),
        ).not.toBeInTheDocument();
        expect(within(row).queryByText('Unnamed feed')).not.toBeInTheDocument();
        expect(
            within(row).queryByText(/algorithmic feed/i),
        ).not.toBeInTheDocument();
    });

    it('disconnects the correct primary account after step-up', async () => {
        const user = userEvent.setup();
        routerDelete.mockClear();
        const connection = makeConnection({ id: 7 });
        render(<Connections connections={[connection]} />);

        await user.click(screen.getByText('Disconnect'));

        expect(routerDelete).toHaveBeenCalledWith(
            '/auth/connections/7',
            expect.anything(),
        );
    });

    it('removes the correct secondary account after step-up', async () => {
        const user = userEvent.setup();
        routerDelete.mockClear();
        const connection = makeConnection({
            id: 2,
            feed_type: 'public_mastodon',
            handle: null,
        });
        render(<Connections connections={[connection]} />);

        await user.click(screen.getByText('Remove'));

        expect(routerDelete).toHaveBeenCalledWith(
            '/auth/connections/2',
            expect.anything(),
        );
    });

    it('submits the mastodon reauth form for the correct account', async () => {
        const user = userEvent.setup();
        const connection = makeConnection({
            id: 5,
            auth_failed_at: '2024-01-01',
        });
        render(<Connections connections={[connection]} />);

        const reconnect = screen.getByText('Reconnect');
        const form = reconnect.closest('form');
        expect(form).toHaveAttribute('action', '/auth/connections/5/mastodon');
        expect(form).toHaveAttribute('method', 'post');

        await user.click(reconnect);
    });

    it('submits the bluesky reauth form with the app password for the correct account', async () => {
        const user = userEvent.setup();
        const connection = makeBlueskyConnection({
            id: 12,
            auth_failed_at: '2024-01-01',
        });
        render(<Connections connections={[connection]} />);

        await user.type(
            screen.getByLabelText('New app password'),
            'xxxx-xxxx-xxxx-xxxx',
        );

        const reconnect = screen.getByText('Reconnect');
        const form = reconnect.closest('form');
        expect(form).toHaveAttribute('action', '/auth/connections/12/bluesky');
        expect(form).toHaveAttribute('method', 'patch');

        await user.click(reconnect);
    });

    describe('when Bluesky OAuth is available', () => {
        const renderBluesky = (overrides?: Partial<BlueskyConnection>) =>
            render(
                <Connections
                    connections={
                        overrides ? [makeBlueskyConnection(overrides)] : []
                    }
                    blueskyOAuthAvailable
                />,
            );
        const formFor = (button: string) =>
            screen.getByRole('button', { name: button }).closest('form');

        it('asks for only a handle, and offers an app password as a fallback', async () => {
            const user = userEvent.setup();
            renderBluesky();

            expect(screen.getByLabelText('Handle')).toBeInTheDocument();
            expect(
                screen.queryByLabelText('App Password'),
            ).not.toBeInTheDocument();
            expect(formFor('Connect account')).toHaveAttribute(
                'action',
                '/auth/bluesky/oauth',
            );

            await user.click(screen.getByText('Use an app password instead'));

            expect(screen.getByLabelText('App Password')).toBeInTheDocument();
            expect(
                screen.getByText(/app password isn't saved by Bloom/),
            ).toBeInTheDocument();
            expect(formFor('Connect account')).toHaveAttribute(
                'action',
                '/auth/bluesky',
            );

            await user.click(
                screen.getByText("Sign in on your account's server instead"),
            );

            expect(
                screen.queryByLabelText('App Password'),
            ).not.toBeInTheDocument();
        });

        it('offers to convert a working app password account', () => {
            renderBluesky({ id: 12, uses_oauth: false });

            expect(formFor('Convert to OAuth')).toHaveAttribute(
                'action',
                '/auth/connections/12/bluesky/oauth',
            );
        });

        it('does not offer to convert an account that uses OAuth', () => {
            renderBluesky({ uses_oauth: true });

            expect(
                screen.queryByText('Convert to OAuth'),
            ).not.toBeInTheDocument();
        });

        it('reconnects an app password account with OAuth, or a new app password', async () => {
            const user = userEvent.setup();
            renderBluesky({
                id: 12,
                uses_oauth: false,
                auth_failed_at: '2024-01-01',
            });
            const row = within(screen.getByTestId('account-12'));

            expect(formFor('Reconnect')).toHaveAttribute(
                'action',
                '/auth/connections/12/bluesky/oauth',
            );

            await user.click(row.getByText('Use an app password instead'));

            expect(row.getByLabelText('New app password')).toBeInTheDocument();
            expect(
                row.getByText(/app password isn't saved by Bloom/),
            ).toBeInTheDocument();
            expect(formFor('Reconnect')).toHaveAttribute(
                'action',
                '/auth/connections/12/bluesky',
            );
        });

        it('does not offer an app password to reconnect an account that uses OAuth', () => {
            renderBluesky({
                id: 12,
                uses_oauth: true,
                auth_failed_at: '2024-01-01',
            });

            expect(
                within(screen.getByTestId('account-12')).queryByText(
                    'Use an app password instead',
                ),
            ).not.toBeInTheDocument();
        });
    });

    it('offers only app passwords when Bluesky OAuth is not set up', () => {
        render(<Connections connections={[makeBlueskyConnection()]} />);

        expect(screen.getByLabelText('App Password')).toBeInTheDocument();
        expect(screen.queryByText('Convert to OAuth')).not.toBeInTheDocument();
        expect(
            screen.queryByText("Sign in on your account's server instead"),
        ).not.toBeInTheDocument();
    });

    it('explains when an OAuth account cannot be reconnected because OAuth is not set up', () => {
        render(
            <Connections
                connections={[
                    makeBlueskyConnection({
                        uses_oauth: true,
                        auth_failed_at: '2024-01-01',
                    }),
                ]}
            />,
        );

        expect(
            screen.getByText(/Signing in this way isn't set up/),
        ).toBeInTheDocument();
        expect(screen.queryByText('Reconnect')).not.toBeInTheDocument();
    });

    it.each([true, false])(
        'says what Bloom stores for a bluesky account, with OAuth available: %s',
        (available) => {
            render(
                <Connections
                    connections={[]}
                    blueskyOAuthAvailable={available}
                />,
            );

            expect(
                screen.getByText(/Bloom stores your handle, account ID/),
            ).toBeInTheDocument();
            expect(
                screen.getByRole('link', { name: 'Privacy Policy' }),
            ).toHaveAttribute('href', '/docs/privacy');
        },
    );
});
