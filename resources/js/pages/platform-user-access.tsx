import { Head, Link } from '@inertiajs/react';
import { PageHeader, PageLayout } from '@/components/page-layout';
import Heading from '@/components/heading';
import { index } from '@/routes/platform/users';

type Account = {
    id: number;
    name: string;
    email: string;
    verified: boolean;
    twoFactor: boolean;
    systemAdministrator: boolean;
};
type Membership = {
    name: string;
    roles: { name: string; permissions: string[] }[];
    direct: string[];
};

function permissionLabel(permission: string) {
    if (permission === 'audit.view') return 'View audit history (audit.view)';
    if (permission === 'access-requests.review')
        return 'Manage invitations and review access changes (access-requests.review)';
    return permission;
}

export default function PlatformUserAccess({
    account,
    organizations,
}: {
    account: Account;
    organizations: Membership[];
}) {
    return (
        <PageLayout>
            <Head title={'User access · ' + account.name} />
            <PageHeader
                title={account.name}
                description={account.email}
                actions={
                    <Link className="underline" href={index()}>
                        Back to Manage users
                    </Link>
                }
            />
            <p>
                {account.verified
                    ? 'Email verified'
                    : 'Email verification required for organization access'}{' '}
                · {account.twoFactor ? '2FA confirmed' : '2FA unconfirmed'}
            </p>
            {account.systemAdministrator && (
                <section className="rounded-lg border bg-card p-4">
                    <Heading variant="small" title="System Administrator" />
                    {account.verified && account.twoFactor ? (
                        <p>
                            Can manage organizations, appoint their first
                            administrators, inspect user access, and select any
                            organization in this deployment to view its audit
                            history and manage access.
                        </p>
                    ) : (
                        <p>
                            System access requires verified email and confirmed
                            two-factor authentication.
                        </p>
                    )}
                </section>
            )}
            <section className="space-y-3">
                <Heading variant="small" title="Organization memberships" />
                {!organizations.length && <p>No explicit memberships.</p>}
                {organizations.map((org, i) => (
                    <article
                        key={i}
                        className="space-y-3 rounded-lg border bg-card p-4"
                    >
                        <h3 className="font-semibold">{org.name}</h3>
                        {!org.roles.length && <p>No assigned roles.</p>}
                        {org.roles.map((role) => (
                            <div key={role.name}>
                                <h4 className="font-medium">{role.name}</h4>
                                {role.permissions.length ? (
                                    <ul className="list-inside list-disc">
                                        {role.permissions.map((p) => (
                                            <li key={p}>
                                                {permissionLabel(p)}
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    <p>
                                        No additional permissions from this
                                        role.
                                    </p>
                                )}
                            </div>
                        ))}
                        <div>
                            <h4 className="font-medium">Direct permissions</h4>
                            {org.direct.length ? (
                                <ul className="list-inside list-disc">
                                    {org.direct.map((p) => (
                                        <li key={p}>{permissionLabel(p)}</li>
                                    ))}
                                </ul>
                            ) : (
                                <p>None</p>
                            )}
                        </div>
                    </article>
                ))}
            </section>
        </PageLayout>
    );
}
