import { roleDescriptions } from '@/components/demo-guide';
import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';

type Props = {
    passwordRules: string;
    demoAvailable: boolean;
};

export default function Register({ passwordRules, demoAvailable }: Props) {
    const [role, setRole] = useState('Encoder');
    return (
        <>
            <Head title="Register" />
            {demoAvailable && (
                <p>
                    Verify your email to join the AgriScope Demo organization.
                </p>
            )}
            <Form
                {...store.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                disableWhileProcessing
                className="flex flex-col gap-6"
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
                                    autoComplete="email"
                                    name="email"
                                    placeholder="email@example.com"
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">Password</Label>
                                <PasswordInput
                                    id="password"
                                    required
                                    autoComplete="new-password"
                                    name="password"
                                    placeholder="Password"
                                    passwordrules={passwordRules}
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    Confirm password
                                </Label>
                                <PasswordInput
                                    id="password_confirmation"
                                    required
                                    autoComplete="new-password"
                                    name="password_confirmation"
                                    placeholder="Confirm password"
                                    passwordrules={passwordRules}
                                />
                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>

                            {demoAvailable && (
                                <div className="grid gap-2">
                                    <Label htmlFor="demo_role">Demo role</Label>
                                    <select
                                        id="demo_role"
                                        name="demo_role"
                                        value={role}
                                        onChange={(event) =>
                                            setRole(event.target.value)
                                        }
                                    >
                                        {['Encoder', 'Manager', 'Customer'].map(
                                            (option) => (
                                                <option key={option}>
                                                    {option}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                    <p
                                        aria-live="polite"
                                        className="text-sm text-muted-foreground"
                                    >
                                        {roleDescriptions[role]}
                                    </p>
                                    <InputError message={errors.demo_role} />
                                    {role === 'Customer' && (
                                        <>
                                            <Label htmlFor="company_name">
                                                Company name
                                            </Label>
                                            <Input
                                                id="company_name"
                                                name="company_name"
                                                maxLength={255}
                                                required
                                            />
                                            <InputError
                                                message={errors.company_name}
                                            />
                                            <p>
                                                For this demo, you’ll be
                                                assigned a fictional customer
                                                account.
                                            </p>
                                        </>
                                    )}
                                </div>
                            )}
                            <Button
                                type="submit"
                                className="mt-2 w-full"
                                data-test="register-user-button"
                            >
                                {processing && <Spinner />}
                                Create account
                            </Button>
                        </div>

                        <div className="text-center text-sm text-muted-foreground">
                            Already have an account?{' '}
                            <TextLink href={login()}>Log in</TextLink>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}

Register.layout = {
    title: 'Create an account',
    description: 'Enter your details below to create your account',
};
