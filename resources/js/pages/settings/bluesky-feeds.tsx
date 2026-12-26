import { Form, Head } from '@inertiajs/react';
import axios from 'axios';
import { ChevronDown, ChevronUp, Loader2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import SettingsPageLayout from '@/layouts/settings-page-layout';
import { edit } from '@/routes/connections';
import blueskyFeed from '@/routes/connections/bluesky-feed';
import blueskyFeeds from '@/routes/connections/bluesky-feeds';
import type { FeedGeneratorSummary } from '@/types/feed-generator';

const STATUS_MESSAGES: Record<
    string,
    { tone: 'success' | 'warning'; text: string }
> = {
    'bluesky-feed-added': {
        tone: 'success',
        text: 'Bluesky algorithmic feed added.',
    },
    'bluesky-feed-already-added': {
        tone: 'warning',
        text: 'That Bluesky feed is already added.',
    },
};

function FeedGeneratorRow({ feed }: { feed: FeedGeneratorSummary }) {
    return (
        <li className="flex items-center gap-3 rounded-md border px-3 py-2">
            <Avatar className="size-9">
                <AvatarImage src={feed.avatar} alt="" />
                <AvatarFallback>
                    {feed.display_name.charAt(0) || '?'}
                </AvatarFallback>
            </Avatar>
            <div className="min-w-0 flex-1">
                <p className="truncate text-sm font-medium">
                    {feed.display_name}
                </p>
                <p className="text-muted-foreground truncate text-xs">
                    {feed.creator_handle && <>by @{feed.creator_handle}</>}
                    {feed.description && <> — {feed.description}</>}
                </p>
            </div>
            <Form {...blueskyFeed.store.form()}>
                {({ processing }) => (
                    <>
                        <input type="hidden" name="feed_url" value={feed.uri} />
                        <Button type="submit" size="sm" disabled={processing}>
                            Add
                        </Button>
                    </>
                )}
            </Form>
        </li>
    );
}

export default function BlueskyFeeds({
    popularFeeds,
    status,
}: {
    popularFeeds: FeedGeneratorSummary[];
    status?: string;
}) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<FeedGeneratorSummary[] | null>(null);
    const [searchError, setSearchError] = useState<string | null>(null);
    const [loading, setLoading] = useState(false);
    const [manualOpen, setManualOpen] = useState(false);
    const debounceRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    // Mirrors InstanceCombobox.tsx's debounced-search pattern; the AbortController + setTimeout
    // cleanup below already prevent the race/double-fire/leak this rule warns about generically,
    // and its suggested fix (a Server Component) doesn't apply to this client-rendered Inertia SPA.
    // react-doctor-disable-next-line react-doctor/no-fetch-in-effect
    useEffect(() => {
        if (query.trim().length < 2) {
            return;
        }

        if (debounceRef.current) {
            clearTimeout(debounceRef.current);
        }

        const controller = new AbortController();

        debounceRef.current = setTimeout(() => {
            setLoading(true);
            axios
                .get<{ feeds: FeedGeneratorSummary[] }>(
                    blueskyFeeds.search.url({ query: { q: query } }),
                    { signal: controller.signal },
                )
                .then((res) => {
                    setResults(res.data.feeds);
                    setSearchError(null);
                })
                .catch((err) => {
                    if (!axios.isCancel(err)) {
                        setResults([]);
                        setSearchError(
                            err.response?.data?.error ??
                                "The search didn't work. Try again in a few minutes.",
                        );
                    }
                })
                .finally(() => setLoading(false));
        }, 300);

        return () => {
            if (debounceRef.current) {
                clearTimeout(debounceRef.current);
            }

            controller.abort();
        };
    }, [query]);

    const listedFeeds = results ?? popularFeeds;
    const listHeading = results !== null ? 'Search results' : 'Popular feeds';
    const statusMessage = status ? STATUS_MESSAGES[status] : undefined;

    return (
        <SettingsPageLayout>
            <Head title="Add algorithmic feed" />

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Add algorithmic feed"
                    description="Browse or search for feeds, or paste a link to one from Bluesky, Blacksky or any other atproto site."
                />

                {statusMessage && (
                    <div
                        className={`text-sm font-medium ${statusMessage.tone === 'success' ? 'text-green-600' : 'text-amber-600'}`}
                    >
                        {statusMessage.text}
                    </div>
                )}

                <div className="space-y-1">
                    <Label htmlFor="feed_search">Search feeds</Label>
                    <div className="relative">
                        <Input
                            id="feed_search"
                            placeholder="News, art, cats..."
                            autoComplete="off"
                            value={query}
                            onChange={(e) => {
                                const value = e.target.value;

                                setQuery(value);

                                if (value.trim().length < 2) {
                                    setResults(null);
                                    setSearchError(null);
                                    setLoading(false);
                                }
                            }}
                        />
                        {loading && (
                            <Loader2 className="text-muted-foreground absolute top-2.5 right-2.5 size-4 animate-spin" />
                        )}
                    </div>
                </div>

                <div className="space-y-2">
                    <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">
                        {listHeading}
                    </p>
                    {searchError !== null ? (
                        <InputError message={searchError} />
                    ) : listedFeeds.length === 0 ? (
                        <p className="text-muted-foreground text-sm">
                            {results !== null
                                ? 'No feeds found.'
                                : "Your server didn't list any popular feeds. You can still search, or paste a feed URL below."}
                        </p>
                    ) : (
                        <ul className="space-y-2">
                            {listedFeeds.map((feed) => (
                                <FeedGeneratorRow key={feed.uri} feed={feed} />
                            ))}
                        </ul>
                    )}
                </div>

                <div className="bg-muted/50 rounded-md border p-4">
                    <button
                        type="button"
                        onClick={() => setManualOpen((o) => !o)}
                        className="text-muted-foreground hover:text-foreground flex items-center gap-1 text-xs font-semibold tracking-wide uppercase"
                    >
                        {manualOpen ? (
                            <ChevronUp className="h-3 w-3" />
                        ) : (
                            <ChevronDown className="h-3 w-3" />
                        )}
                        Paste a feed URL instead
                    </button>
                    {manualOpen && (
                        <Form
                            {...blueskyFeed.store.form()}
                            className="mt-3 space-y-3"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="space-y-1">
                                        <Label htmlFor="feed_url">
                                            Feed URL
                                        </Label>
                                        <Input
                                            id="feed_url"
                                            name="feed_url"
                                            placeholder="https://bsky.app/profile/.../feed/..."
                                        />
                                        <p className="text-muted-foreground text-xs">
                                            Feed links from other atproto sites,
                                            such as blacksky.community, work
                                            too.
                                        </p>
                                        <InputError message={errors.feed_url} />
                                    </div>
                                    <Button type="submit" disabled={processing}>
                                        Add feed
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </div>

                <TextLink href={edit()}>Back to connected accounts</TextLink>
            </div>
        </SettingsPageLayout>
    );
}

BlueskyFeeds.layout = {
    breadcrumbs: [
        {
            title: 'Add algorithmic feed',
            href: '/settings/connections/bluesky-feeds',
        },
    ],
};
