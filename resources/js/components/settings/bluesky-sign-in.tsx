import { Form } from '@inertiajs/react';
import { AtSign } from 'lucide-react';
import { useState } from 'react';
import { SiBluesky } from 'react-icons/si';
import InputError from '@/components/input-error';
import type { BlueskyConnection } from '@/components/settings/provider-section';
import { DisconnectButton } from '@/components/settings/provider-section';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import bluesky from '@/routes/bluesky';
import blueskyOAuth from '@/routes/bluesky/oauth';
import { show as docsShow } from '@/routes/docs';

/**
 * Switches between signing in on the account's own server, and an app password. A copy of
 * Bloom that has no key for OAuth only offers app passwords.
 */
function MethodToggle({
    usingAppPassword,
    onToggle,
}: {
    usingAppPassword: boolean;
    onToggle: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onToggle}
            className="text-muted-foreground hover:text-foreground text-xs underline"
        >
            {usingAppPassword
                ? "Sign in on your account's server instead"
                : 'Use an app password instead'}
        </button>
    );
}

function AppPasswordNote() {
    return (
        <p className="text-muted-foreground text-xs">
            Your app password isn't saved by Bloom after we get permission.
        </p>
    );
}

function StoredDataNote() {
    return (
        <p className="text-muted-foreground text-xs">
            Bloom stores your handle, account ID and server address, and the
            encrypted credentials it needs to read your feed. They're deleted
            when you disconnect the account. See the{' '}
            <TextLink href={docsShow('privacy')}>Privacy Policy</TextLink>.
        </p>
    );
}

function HandleField({ error }: { error?: string }) {
    return (
        <div className="space-y-1">
            <Label htmlFor="bsky_handle">Handle</Label>
            <Input
                id="bsky_handle"
                name="handle"
                placeholder="alice.bsky.social"
            />
            <InputError message={error} />
        </div>
    );
}

function AddWithOAuthForm() {
    return (
        <Form {...blueskyOAuth.redirect.form()} className="space-y-3">
            {({ processing, errors }) => (
                <>
                    <HandleField error={errors.handle} />
                    <p className="text-muted-foreground text-xs">
                        Works with Bluesky, Blacksky or any other atproto
                        account. You'll approve Bloom on your account's own
                        server, then come back here.
                    </p>
                    <Button type="submit" disabled={processing}>
                        Connect account
                    </Button>
                </>
            )}
        </Form>
    );
}

function AddWithAppPasswordForm() {
    return (
        <Form {...bluesky.store.form()} className="space-y-3">
            {({ processing, errors }) => (
                <>
                    <HandleField error={errors.handle} />
                    <div className="space-y-1">
                        <Label htmlFor="app_password">App Password</Label>
                        <Input
                            id="app_password"
                            name="app_password"
                            type="password"
                            placeholder="xxxx-xxxx-xxxx-xxxx"
                        />
                        <InputError message={errors.app_password} />
                        <p className="text-muted-foreground text-xs">
                            Generate one at Settings &rarr; Privacy and Security
                            &rarr; App Passwords in Bluesky.
                        </p>
                        <AppPasswordNote />
                    </div>
                    <div className="space-y-1">
                        <Label htmlFor="pds_url">
                            PDS URL{' '}
                            <span className="text-muted-foreground text-xs font-normal">
                                (optional — leave blank for bsky.social)
                            </span>
                        </Label>
                        <Input
                            id="pds_url"
                            name="pds_url"
                            placeholder="https://bsky.social"
                        />
                        <InputError message={errors.pds_url} />
                    </div>
                    <Button type="submit" disabled={processing}>
                        Connect account
                    </Button>
                </>
            )}
        </Form>
    );
}

export function BlueskyAddForm({
    oauthAvailable,
}: {
    oauthAvailable: boolean;
}) {
    const [prefersAppPassword, setPrefersAppPassword] = useState(false);
    const usingAppPassword = !oauthAvailable || prefersAppPassword;

    return (
        <div className="bg-muted/50 space-y-3 rounded-md border p-4">
            <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">
                Add account
            </p>
            {usingAppPassword ? (
                <AddWithAppPasswordForm />
            ) : (
                <AddWithOAuthForm />
            )}
            <StoredDataNote />
            {oauthAvailable && (
                <MethodToggle
                    usingAppPassword={usingAppPassword}
                    onToggle={() =>
                        setPrefersAppPassword((prefers) => !prefers)
                    }
                />
            )}
        </div>
    );
}

function serverName(url: string | null): string | null {
    return url && URL.canParse(url) ? new URL(url).host : url;
}

/** The butterfly is for accounts on Bluesky's servers. Others get an @, and their server's name. */
export function AtprotoAccountLabel({
    connection,
}: {
    connection: BlueskyConnection;
}) {
    const { handle, instance_url, hosted_by_bluesky } = connection;

    if (hosted_by_bluesky === false) {
        return (
            <span className="inline-flex flex-wrap items-center align-bottom gap-1.5">
                <AtSign className="size-3.5 shrink-0" aria-hidden />
                <strong>{handle?.replace(/^@/, '')}</strong>
                <span className="text-xs">({serverName(instance_url)})</span>
            </span>
        );
    }

    return (
        <span className="inline-flex items-center gap-1.5 align-bottom">
            <SiBluesky className="size-3.5 shrink-0" aria-hidden />
            <strong>{handle}</strong>
        </span>
    );
}

function OAuthButton({
    connection,
    label,
    variant,
}: {
    connection: BlueskyConnection;
    label: string;
    variant?: 'outline';
}) {
    return (
        <Form {...blueskyOAuth.reauth.form(connection)}>
            {({ processing, errors }) => (
                <div className="flex flex-col items-end gap-1">
                    <Button
                        type="submit"
                        size="sm"
                        variant={variant}
                        disabled={processing}
                    >
                        {label}
                    </Button>
                    <InputError message={errors.handle} />
                </div>
            )}
        </Form>
    );
}

export function BlueskyConvertButton({
    connection,
}: {
    connection: BlueskyConnection;
}) {
    return (
        <OAuthButton
            connection={connection}
            label="Convert to OAuth"
            variant="outline"
        />
    );
}

export function BlueskyReauthForm({
    connection,
    oauthAvailable,
}: {
    connection: BlueskyConnection;
    oauthAvailable: boolean;
}) {
    const usesOAuth = connection.uses_oauth ?? false;
    const [prefersAppPassword, setPrefersAppPassword] = useState(false);
    const usingAppPassword =
        !usesOAuth && (!oauthAvailable || prefersAppPassword);

    return (
        <div className="space-y-2">
            <div className="flex items-start justify-between gap-2">
                <p className="text-sm text-amber-600">
                    <AtprotoAccountLabel connection={connection} /> —
                    credentials expired
                </p>
                <div className="flex items-start gap-2">
                    {oauthAvailable && !usingAppPassword && (
                        <OAuthButton
                            connection={connection}
                            label="Reconnect"
                        />
                    )}
                    <DisconnectButton
                        connection={connection}
                        label="Disconnect"
                    />
                </div>
            </div>
            {usesOAuth && !oauthAvailable && (
                <p className="text-muted-foreground text-xs">
                    Signing in this way isn't set up on this copy of Bloom, so
                    this account can't be reconnected.
                </p>
            )}
            {usingAppPassword && (
                <Form {...bluesky.update.form(connection)}>
                    {({ processing, errors }) => (
                        <div className="flex items-start gap-2">
                            <div className="flex-1 space-y-1">
                                <Label
                                    htmlFor={`app_password_${connection.id}`}
                                >
                                    New app password
                                </Label>
                                <Input
                                    id={`app_password_${connection.id}`}
                                    name="app_password"
                                    type="password"
                                    placeholder="xxxx-xxxx-xxxx-xxxx"
                                />
                                <InputError message={errors.app_password} />
                                <AppPasswordNote />
                            </div>
                            <Button
                                type="submit"
                                disabled={processing}
                                className="mt-6"
                            >
                                Reconnect
                            </Button>
                        </div>
                    )}
                </Form>
            )}
            {oauthAvailable && !usesOAuth && (
                <MethodToggle
                    usingAppPassword={usingAppPassword}
                    onToggle={() =>
                        setPrefersAppPassword((prefers) => !prefers)
                    }
                />
            )}
        </div>
    );
}
