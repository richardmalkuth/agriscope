import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { store } from '@/routes/access-requests';
import { accept } from '@/routes/invitations';

type Props = {
    organization: { id: number; name: string } | null;
    invitations: {
        id: number;
        name: string;
        role: string;
        expires_at: string;
        customer: string | null;
    }[];
    history: {
        id: number;
        description: string;
        status: string;
        granted_role: string | null;
    }[];
};

export default function AccessRequests({
    organization,
    invitations,
    history,
}: Props) {
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title="Invitations and access changes" />
            <Heading title="Your invitations" />
            {!invitations.length && (
                <p>No pending invitations for your verified email.</p>
            )}
            {invitations.map((row) => (
                <section key={row.id} className="space-y-2 border-b py-3">
                    <p>
                        {row.name} · {row.customer && row.customer + ' · '}
                        {row.role} · Expires {row.expires_at.slice(0, 10)}
                    </p>
                    <Form {...accept.form(row.id)}>
                        {({ processing, errors }) => (
                            <>
                                <Button disabled={processing}>
                                    Accept invitation
                                </Button>
                                <InputError message={errors.invitation} />
                            </>
                        )}
                    </Form>
                </section>
            ))}
            {organization && (
                <section className="space-y-3">
                    <Heading
                        variant="small"
                        title={'Request a change at ' + organization.name}
                    />
                    <Form
                        {...store.form(organization.id)}
                        resetOnSuccess
                        className="grid gap-2"
                    >
                        {({ processing, errors }) => (
                            <>
                                <label htmlFor="description">
                                    What work do you need to do?
                                </label>
                                <textarea
                                    className="rounded border p-2"
                                    id="description"
                                    name="description"
                                    maxLength={255}
                                    required
                                />
                                <InputError message={errors.description} />
                                <Button className="w-fit" disabled={processing}>
                                    Submit change request
                                </Button>
                            </>
                        )}
                    </Form>
                    {history.map((row) => (
                        <p key={row.id}>
                            {row.description} · {row.status}
                            {row.granted_role &&
                                ' · Granted ' + row.granted_role}
                        </p>
                    ))}
                </section>
            )}
            <Link href={dashboard()} className="underline">
                Back to dashboard
            </Link>
        </main>
    );
}
