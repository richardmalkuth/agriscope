import DirectoryTable from '@/components/directory-table';
import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { dashboard } from '@/routes';

type Props = {
    organizationName: string;
    events: {
        id: number;
        action: string;
        actor: string | null;
        granted_role: string | null;
        occurred_at: string;
    }[];
};

export default function OrganizationAudit({ organizationName, events }: Props) {
    return (
        <main className="space-y-4 p-6">
            <Head title="Audit history" />
            <Heading title="Audit history" description={organizationName} />
            <DirectoryTable
                label="Audit history"
                columns={['Time', 'Action', 'Actor', 'Granted role']}
                empty={events.length ? undefined : 'No activity recorded yet.'}
            >
                {events.map((event) => (
                    <tr key={event.id}>
                        <td>{event.occurred_at}</td>
                        <td>
                            {event.action === 'organization.selected'
                                ? 'Organization selected'
                                : event.action === 'access_request.approved'
                                  ? 'Access request approved'
                                  : event.action === 'access_request.declined'
                                    ? 'Access request declined'
                                    : event.action}
                        </td>
                        <td>{event.actor ?? '—'}</td>
                        <td>{event.granted_role ?? '—'}</td>
                    </tr>
                ))}
            </DirectoryTable>
            <Link href={dashboard()} className="underline">
                Back to organizations
            </Link>
        </main>
    );
}
