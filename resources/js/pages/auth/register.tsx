import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { usePasskey } from '@/hooks/use-passkey';
import { trackEvent } from '@/lib/matomo';
import { login } from '@/routes';
import { store } from '@/routes/register';

export default function Register() {
    const { isSupported } = usePasskey();

    return (
        <>
            <Head title="Register" />
            <Form
                {...store.form()}
                disableWhileProcessing
                className="flex flex-col gap-6"
                onSuccess={() => trackEvent('registration', 'form-submit')}
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="name">Name</Label>
                                <Input
                                    id="name"
                                    type="text"
                                    required
                                    autoFocus
                                    tabIndex={0}
                                    autoComplete="name"
                                    name="name"
                                    placeholder="Full name"
                                />
                                <InputError
                                    message={errors.name}
                                    className="mt-2"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    required
                                    tabIndex={0}
                                    autoComplete="email"
                                    name="email"
                                    placeholder="email@example.com"
                                />
                                <InputError message={errors.email} />
                            </div>

                            {isSupported ? (
                                <p className="text-muted-foreground text-sm">
                                    Next, you'll set up a passkey, so you can
                                    sign in with your fingerprint, face or
                                    device PIN. There's no password.
                                </p>
                            ) : (
                                <p
                                    role="alert"
                                    className="text-destructive text-sm"
                                >
                                    Bloom uses passkeys instead of passwords,
                                    and this browser doesn't support them.
                                    Please sign up in a modern browser.
                                </p>
                            )}

                            <Button
                                type="submit"
                                className="mt-2 w-full"
                                tabIndex={0}
                                data-test="register-user-button"
                            >
                                {processing && <Spinner />}
                                Create account
                            </Button>
                        </div>

                        <div className="text-muted-foreground text-center text-sm">
                            Already have an account?{' '}
                            <TextLink href={login()} tabIndex={0}>
                                Log in
                            </TextLink>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}

Register.layout = {
    title: 'Create an account',
    description: 'Enter your name and email to create your account',
};
