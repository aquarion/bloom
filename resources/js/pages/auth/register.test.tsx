import { fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { usePasskey } from '@/hooks/use-passkey';
import { trackEvent } from '@/lib/matomo';
import Register from './register';

type FormRenderProps = {
    processing: boolean;
    errors: Record<string, string>;
};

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
        onSuccess,
        children,
    }: {
        onSuccess?: () => void;
        children: (props: FormRenderProps) => ReactNode;
    }) => (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                onSuccess?.();
            }}
        >
            {children({ processing: false, errors: {} })}
        </form>
    ),
}));

vi.mock('@/hooks/use-passkey', () => ({
    usePasskey: vi.fn(),
}));

vi.mock('@/lib/matomo', () => ({
    trackEvent: vi.fn(),
}));

vi.mock('@/routes', () => ({
    login: () => ({ url: '/login', method: 'get' }),
}));

vi.mock('@/routes/register', () => ({
    store: {
        form: () => ({ action: '/register', method: 'post' }),
    },
}));

const mockPasskeySupport = (isSupported: boolean) =>
    vi.mocked(usePasskey).mockReturnValue({
        isSupported,
    } as ReturnType<typeof usePasskey>);

describe('Register', () => {
    beforeEach(() => {
        mockPasskeySupport(true);
    });

    it('says before the button that a passkey comes next', () => {
        render(<Register />);

        const note = screen.getByText(/Next, you'll set up a passkey/);
        const button = screen.getByRole('button', { name: 'Create account' });

        expect(
            note.compareDocumentPosition(button) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(screen.queryByRole('alert')).not.toBeInTheDocument();
    });

    it('warns people whose browser does not support passkeys', () => {
        mockPasskeySupport(false);

        render(<Register />);

        expect(screen.getByRole('alert')).toHaveTextContent(
            "this browser doesn't support them",
        );
        expect(screen.queryByText(/Next, you'll/)).not.toBeInTheDocument();
    });

    it('tracks a form-submit event when registration succeeds', () => {
        const { container } = render(<Register />);

        const form = container.querySelector('form');
        expect(form).not.toBeNull();

        fireEvent.submit(form as HTMLFormElement);

        expect(trackEvent).toHaveBeenCalledWith('registration', 'form-submit');
    });
});
