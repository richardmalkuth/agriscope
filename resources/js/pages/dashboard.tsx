import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { activate, audit } from '@/routes/organizations';

type Props = {
    organizations: { id: number; name: string }[];
    activeOrganizationId: number | null;
    canViewAudit: boolean;
};

export default function Dashboard({
    organizations,
    activeOrganizationId,
    canViewAudit,
}: Props) {
    return (
        <main className="space-y-4 p-6">
            <Head title="Dashboard" />
            <Heading title="Your organizations" />
            {organizations.length === 0 && (
                <p>You have no organization memberships yet.</p>
            )}
            <ul className="space-y-2">
                {organizations.map(({ id, name }) => (
                    <li key={id}>
                        {id === activeOrganizationId ? (
                            <span>{name} (active)</span>
                        ) : (
                            <Button asChild variant="outline">
                                <Link href={activate(id)} as="button">
                                    {name}
                                </Link>
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
            {canViewAudit && activeOrganizationId && (
                <Button asChild>
                    <Link href={audit(activeOrganizationId)}>
                        View audit history
                    </Link>
                </Button>
            )}
        </main>
    );
}

Dashboard.layout = { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] };
