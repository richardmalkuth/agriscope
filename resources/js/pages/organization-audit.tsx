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
            {events.length === 0 && <p>No activity recorded yet.</p>}
            <ul>
                {events.map((event) => (
                    <li key={event.id}>
                        {event.occurred_at} ·{' '}
                        {event.action === 'organization.selected'
                            ? 'Organization selected'
                            : event.action === 'access_request.approved'
                              ? 'Access request approved'
                              : event.action === 'access_request.declined'
                                ? 'Access request declined'
                                : event.action}
                        {event.actor && <> · {event.actor}</>}
                        {event.granted_role && (
                            <> · Granted {event.granted_role}</>
                        )}
                    </li>
                ))}
            </ul>
            <Link href={dashboard()} className="underline">
                Back to organizations
            </Link>
        </main>
    );
}
