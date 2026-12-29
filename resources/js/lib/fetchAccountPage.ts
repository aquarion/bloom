import { router } from '@inertiajs/react';
import axios from 'axios';
import type { FeedResponse, Post } from '@/types/post';

export type AccountPage = {
    accountId: number;
    posts: Post[];
    // On failure, the cursor that was attempted.
    nextCursor: string | null;
    failed: boolean;
    // The account has been disconnected, so asking again can't help.
    gone: boolean;
};

export async function fetchAccountPage(
    accountId: number,
    cursor: string | null,
    options: { timeout?: number } = {},
): Promise<AccountPage> {
    try {
        const { data } = await axios.get<FeedResponse>(
            `/feed/accounts/${accountId}`,
            {
                params: cursor ? { cursor } : undefined,
                headers: { Accept: 'application/json' },
                ...options,
            },
        );

        return {
            accountId,
            posts: data.posts,
            nextCursor: data.next_cursor,
            failed: false,
            gone: false,
        };
    } catch (error) {
        const status = axios.isAxiosError(error)
            ? error.response?.status
            : undefined;

        if (status === 401 || status === 419) {
            router.visit('/login');
        } else {
            console.error('[feed] Failed to fetch account', accountId, error);
        }

        // Echo back the cursor that was attempted — the caller decides
        // whether to retry it or give up, since only it knows this
        // account's recent failure history.
        return {
            accountId,
            posts: [],
            nextCursor: cursor,
            failed: true,
            gone: status === 403 || status === 404,
        };
    }
}
