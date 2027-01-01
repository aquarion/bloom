import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { usePrefersReducedMotion } from '@/hooks/usePrefersReducedMotion';
import type { FeedPreferences } from '@/types/preferences';
import FeedSettings from './feed';

let mockErrors: Record<string, string> = {};
const setDataMock = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        setData: setDataMock,
        put: vi.fn(),
        processing: false,
        errors: mockErrors,
    }),
}));

vi.mock('@/hooks/usePrefersReducedMotion', () => ({
    usePrefersReducedMotion: vi.fn(),
}));

const preferences: FeedPreferences = {
    max_age_days: 7,
    mute_words: [],
    cw_behavior: 'blur',
    sensitive_media_behavior: 'blur',
    cw_label_whitelist: [],
    cw_author_whitelist: [],
    reduce_motion: false,
};

function motionButton(name: string) {
    return within(screen.getByRole('group', { name: 'Motion' })).getByRole(
        'button',
        { name },
    );
}

beforeEach(() => {
    vi.mocked(usePrefersReducedMotion).mockReturnValue(false);
});

describe('FeedSettings — cw_label_whitelist error rendering', () => {
    it('shows the message for an indexed cw_label_whitelist.N validation error', () => {
        mockErrors = {
            'cw_label_whitelist.0':
                'The selected cw label whitelist.0 is invalid.',
        };

        render(<FeedSettings preferences={preferences} />);

        expect(
            screen.getByText('The selected cw label whitelist.0 is invalid.'),
        ).toBeInTheDocument();
    });

    it('shows the message for a bare cw_label_whitelist validation error', () => {
        mockErrors = {
            cw_label_whitelist: 'The cw label whitelist field is invalid.',
        };

        render(<FeedSettings preferences={preferences} />);

        expect(
            screen.getByText('The cw label whitelist field is invalid.'),
        ).toBeInTheDocument();
    });

    it('renders no error message when cw_label_whitelist is valid', () => {
        mockErrors = {};

        render(<FeedSettings preferences={preferences} />);

        expect(
            screen.queryByText(/cw label whitelist/i),
        ).not.toBeInTheDocument();
    });
});

describe('FeedSettings — Motion', () => {
    it.each([
        { label: 'Low', saved: null, stored: true },
        { label: 'High', saved: null, stored: false },
        { label: 'System', saved: true, stored: null },
    ])(
        'stores reduce_motion=$stored when $label is picked',
        async ({ label, saved, stored }) => {
            setDataMock.mockClear();
            mockErrors = {};
            const user = userEvent.setup();
            render(
                <FeedSettings
                    preferences={{ ...preferences, reduce_motion: saved }}
                />,
            );

            await user.click(motionButton(label));

            expect(setDataMock).toHaveBeenCalledWith('reduce_motion', stored);
        },
    );

    it.each([
        { saved: true, label: 'Low' },
        { saved: false, label: 'High' },
        { saved: null, label: 'System' },
    ])('selects only $label when saved is $saved', ({ saved, label }) => {
        mockErrors = {};

        render(
            <FeedSettings
                preferences={{ ...preferences, reduce_motion: saved }}
            />,
        );

        for (const option of ['Low', 'High', 'System']) {
            expect(motionButton(option)).toHaveAttribute(
                'aria-pressed',
                String(option === label),
            );
        }
    });

    it.each([
        { device: true, current: 'Low' },
        { device: false, current: 'High' },
    ])(
        'says System is $current when the device setting is $device',
        ({ device, current }) => {
            mockErrors = {};
            vi.mocked(usePrefersReducedMotion).mockReturnValue(device);

            render(
                <FeedSettings
                    preferences={{ ...preferences, reduce_motion: null }}
                />,
            );

            expect(
                screen.getByText(
                    `Follows your device's setting, which is ${current} at the moment.`,
                ),
            ).toBeInTheDocument();
        },
    );
});
