import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index as requests } from '@/routes/access-requests';
import { index as reviews } from '@/routes/access-reviews';
import { index as customers } from '@/routes/customers';
import { activate, audit } from '@/routes/organizations';

import { index as platformOrganizations } from '@/routes/platform/organizations';
import { index as platformUsers } from '@/routes/platform/users';
import { edit as security } from '@/routes/security';

type Props = {
    systemAccess: 'enroll' | 'ready' | null;
    organizations: { id: number; name: string }[];
    activeOrganizationId: number | null;
    canManageCustomers: boolean;
    canReviewAccess: boolean;
    canViewAudit: boolean;
    availableWorkflows: string[];
};

export default function Dashboard({
    systemAccess,
    organizations,
    activeOrganizationId,
    canManageCustomers,
    canReviewAccess,
    canViewAudit,
    availableWorkflows,
}: Props) {
    return (
        <main className="space-y-4 p-6">
            <Head title="Dashboard" />
            {systemAccess && (
                <section className="space-y-2">
                    <Heading title="System administration" />
                    {systemAccess === 'ready' ? (
                        <div className="flex flex-wrap gap-2">
                            <Button asChild>
                                <Link href={platformOrganizations()}>
                                    Manage organizations
                                </Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={platformUsers()}>Manage users</Link>
                            </Button>
                        </div>
                    ) : (
                        <Button asChild>
                            <Link href={security()}>
                                Set up two-factor authentication
                            </Link>
                        </Button>
                    )}
                </section>
            )}
            <Heading
                title={
                    systemAccess === 'ready'
                        ? 'Select an organization'
                        : 'Your organizations'
                }
            />
            {organizations.length === 0 && (
                <p>
                    {systemAccess === 'ready'
                        ? 'No organizations have been created yet.'
                        : 'You have no organization memberships yet.'}
                </p>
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
            <div className="flex flex-wrap gap-2">
                {systemAccess !== 'ready' && (
                    <Button asChild variant="outline">
                        <Link href={requests()}>
                            Invitations and access changes
                        </Link>
                    </Button>
                )}
                {canManageCustomers && activeOrganizationId && (
                    <Button asChild variant="outline">
                        <Link href={customers(activeOrganizationId)}>
                            Customers
                        </Link>
                    </Button>
                )}
                {canReviewAccess && activeOrganizationId && (
                    <Button asChild>
                        <Link href={reviews(activeOrganizationId)}>
                            {systemAccess === 'ready'
                                ? 'Manage organization users'
                                : 'Manage users'}
                        </Link>
                    </Button>
                )}
            </div>
            {activeOrganizationId && (
                <section>
                    <Heading variant="small" title="Available workflows" />
                    {availableWorkflows.length ? (
                        <ul>
                            {availableWorkflows.map((name) => (
                                <li key={name}>{name}</li>
                            ))}
                        </ul>
                    ) : (
                        <p>
                            No workflows are available for your account in this
                            organization.
                        </p>
                    )}
                </section>
            )}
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
