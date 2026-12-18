import { PageHeader, PageLayout } from '@/components/page-layout';
import DirectoryTable from '@/components/directory-table';
import { Head, Link } from '@inertiajs/react';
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

export default function OrganizationAudit({ events }: Props) {
    return (
        <PageLayout>
            <Head title="Audit history" />
            <PageHeader title="Audit history" />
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
        </PageLayout>
    );
}
