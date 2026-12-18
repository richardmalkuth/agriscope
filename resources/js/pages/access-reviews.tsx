import { PageHeader, PageLayout } from '@/components/page-layout';
import DirectoryTable from '@/components/directory-table';
import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { create, decide, revoke } from '@/routes/access-reviews';

type Props = {
    organization: {
        id: number;
        name: string;
    };
    members: {
        data: { id: number; name: string; email: string; roles: string[] }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    roles: string[];
    invitations: { id: number; email: string; role: string }[];
    pending: {
        id: number;
        name: string;
        email: string;
        description: string;
    }[];
};

export default function AccessReviews({
    organization,
    members,
    roles,
    pending,
    invitations,
}: Props) {
    return (
        <PageLayout>
            <Head title="Manage members" />
            <PageHeader
                title="Manage members"
                actions={
                    <Button asChild>
                        <Link href={create(organization.id)}>
                            Invite a member
                        </Link>
                    </Button>
                }
            />
            <section aria-label="Organization members">
                <Heading variant="small" title="Organization members" />
                {members.data.length ? (
                    <div className="overflow-x-auto rounded-md border bg-card">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-muted">
                                <tr className="border-b">
                                    <th className="p-3">Name</th>
                                    <th className="p-3">Email</th>
                                    <th className="p-3">Role</th>
                                </tr>
                            </thead>
                            <tbody>
                                {members.data.map((member) => (
                                    <tr key={member.id} className="border-b">
                                        <td className="p-3">{member.name}</td>
                                        <td className="p-3">{member.email}</td>
                                        <td className="p-3">
                                            {member.roles.join(', ') ||
                                                'No assigned role'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <p>No members on this page.</p>
                )}
                {(members.prev_page_url || members.next_page_url) && (
                    <nav
                        aria-label="Member list pages"
                        className="flex gap-4 py-2"
                    >
                        {members.prev_page_url && (
                            <Link
                                className="underline"
                                href={members.prev_page_url}
                            >
                                Previous
                            </Link>
                        )}
                        {members.next_page_url && (
                            <Link
                                className="underline"
                                href={members.next_page_url}
                            >
                                Next
                            </Link>
                        )}
                    </nav>
                )}
            </section>
            <section>
                <Heading variant="small" title="Member change requests" />
                <DirectoryTable
                    label="Member change requests"
                    columns={['Member', 'Request', 'Review']}
                    empty={
                        pending.length
                            ? undefined
                            : 'No requests are waiting for review.'
                    }
                >
                    {pending.map((row) => (
                        <tr key={row.id}>
                            <td>
                                {row.name} ({row.email})
                            </td>
                            <td>{row.description}</td>
                            <td>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Form
                                        {...decide.form([
                                            organization.id,
                                            row.id,
                                        ])}
                                        className="flex flex-wrap items-center gap-2"
                                    >
                                        {({ processing, errors }) => (
                                            <>
                                                <input
                                                    type="hidden"
                                                    name="decision"
                                                    value="approved"
                                                />
                                                <label>
                                                    Grant role{' '}
                                                    <select
                                                        className="rounded border p-2"
                                                        name="granted_role"
                                                        defaultValue="Viewer"
                                                    >
                                                        {roles.map((role) => (
                                                            <option key={role}>
                                                                {role}
                                                            </option>
                                                        ))}
                                                    </select>
                                                </label>
                                                <InputError
                                                    message={
                                                        errors.granted_role
                                                    }
                                                />
                                                <Button disabled={processing}>
                                                    Approve
                                                </Button>
                                            </>
                                        )}
                                    </Form>
                                    <Form
                                        {...decide.form([
                                            organization.id,
                                            row.id,
                                        ])}
                                    >
                                        {({ processing }) => (
                                            <>
                                                <input
                                                    type="hidden"
                                                    name="decision"
                                                    value="declined"
                                                />
                                                <Button
                                                    variant="outline"
                                                    disabled={processing}
                                                >
                                                    Decline
                                                </Button>
                                            </>
                                        )}
                                    </Form>
                                </div>
                            </td>
                        </tr>
                    ))}
                </DirectoryTable>
            </section>
            <section className="space-y-3">
                <Heading variant="small" title="Pending invitations" />
                <DirectoryTable
                    label="Pending invitations"
                    columns={['Email', 'Role', 'Actions']}
                    empty={
                        invitations.length
                            ? undefined
                            : 'No pending invitations.'
                    }
                >
                    {invitations.map((row) => (
                        <tr key={row.id}>
                            <td>{row.email}</td>
                            <td>{row.role}</td>
                            <td>
                                <Form
                                    {...revoke.form([organization.id, row.id])}
                                >
                                    <Button variant="outline">
                                        Revoke invitation
                                    </Button>
                                </Form>
                            </td>
                        </tr>
                    ))}
                </DirectoryTable>
            </section>
            <Link href={dashboard()} className="underline">
                Back to dashboard
            </Link>
        </PageLayout>
    );
}
