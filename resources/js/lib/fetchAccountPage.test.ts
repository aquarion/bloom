import axios from 'axios';
import { beforeEach, expect, it, vi } from 'vitest';
import { fetchAccountPage } from './fetchAccountPage';

vi.mock('axios');
vi.mock('@inertiajs/react', () => ({
    router: {
        visit: vi.fn(),
    },
}));

beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.isAxiosError).mockReset();
    vi.spyOn(console, 'error').mockImplementation(() => {});
});

it.each([403, 404])('reports a %i as gone', async (status) => {
    vi.mocked(axios.isAxiosError).mockReturnValue(true);
    vi.mocked(axios.get).mockRejectedValue({ response: { status } });

    expect(await fetchAccountPage(1, null)).toMatchObject({
        accountId: 1,
        posts: [],
        failed: true,
        gone: true,
    });
});

it('does not report a server error as gone', async () => {
    vi.mocked(axios.isAxiosError).mockReturnValue(true);
    vi.mocked(axios.get).mockRejectedValue({ response: { status: 503 } });

    expect(await fetchAccountPage(1, 'c')).toMatchObject({
        failed: true,
        gone: false,
        nextCursor: 'c',
    });
});

it('passes a timeout only when asked', async () => {
    vi.mocked(axios.get).mockResolvedValue({
        data: { posts: [], next_cursor: null },
    });

    await fetchAccountPage(1, null, { timeout: 45_000 });

    expect(axios.get).toHaveBeenCalledWith('/feed/accounts/1', {
        params: undefined,
        headers: { Accept: 'application/json' },
        timeout: 45_000,
    });
});
