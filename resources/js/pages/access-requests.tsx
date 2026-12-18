import { Form, Head, Link } from '@inertiajs/react';
import { PageHeader, PageLayout } from '@/components/page-layout';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import DirectoryTable from '@/components/directory-table';
import { create } from '@/routes/access-requests';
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
        <PageLayout>
            <Head title="Invitations and access changes" />
            <PageHeader title="Your invitations" />
            <DirectoryTable
                label="Your invitations"
                columns={[
                    'Organization',
                    'Customer',
                    'Role',
                    'Expires',
                    'Actions',
                ]}
                empty={
                    invitations.length
                        ? undefined
                        : 'No pending invitations for your verified email.'
                }
            >
                {invitations.map((row) => (
                    <tr key={row.id}>
                        <td>{row.name}</td>
                        <td>{row.customer ?? '—'}</td>
                        <td>{row.role}</td>
                        <td>{row.expires_at.slice(0, 10)}</td>
                        <td>
                            <Form {...accept.form(row.id)}>
                                {({ processing, errors }) => (
                                    <>
                                        <Button disabled={processing}>
                                            Accept invitation
                                        </Button>
                                        <InputError
                                            message={errors.invitation}
                                        />
                                    </>
                                )}
                            </Form>
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
            {organization && (
                <section className="space-y-3">
                    <Heading
                        variant="small"
                        title="Access change history"
                        description={organization.name}
                    />
                    <Button asChild>
                        <Link href={create(organization.id)}>
                            Request an access change
                        </Link>
                    </Button>
                    <DirectoryTable
                        label="Access change history"
                        columns={['Request', 'Status', 'Granted role']}
                        empty={
                            history.length
                                ? undefined
                                : 'No change requests yet.'
                        }
                    >
                        {history.map((row) => (
                            <tr key={row.id}>
                                <td>{row.description}</td>
                                <td>{row.status}</td>
                                <td>{row.granted_role ?? '—'}</td>
                            </tr>
                        ))}
                    </DirectoryTable>
                </section>
            )}
            <Link href={dashboard()} className="underline">
                Back to dashboard
            </Link>
        </PageLayout>
    );
}
