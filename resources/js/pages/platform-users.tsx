import { Form, Head, Link, usePage } from '@inertiajs/react';
import { PageContent, PageHeader, PageLayout } from '@/components/page-layout';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { disable, enable, index, show } from '@/routes/platform/users';

type Account = {
    id: number;
    name: string;
    email: string;
    systemAdministrator: boolean;
    systemActive: boolean;
    disabled: boolean;
    organizations: { name: string; roles: string[] }[];
};

export default function PlatformUsers({
    users,
    page,
    hasMore,
}: {
    users: Account[];
    page: number;
    hasMore: boolean;
}) {
    const currentUserId = usePage().props.auth.user.id;

    return (
        <PageLayout>
            <Head title="Manage users" />
            <PageHeader title="Manage users" />
            <PageContent>
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="border-b">
                                <th className="p-3">User</th>
                                <th className="p-3">Organization and role</th>
                                <th className="p-3">
                                    <span className="sr-only">
                                        Access details
                                    </span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {users.map((user) => (
                                <tr
                                    key={user.id}
                                    className="border-b align-top"
                                >
                                    <td className="p-3">
                                        <strong>{user.name}</strong>
                                        <div>{user.email}</div>
                                        {user.disabled && (
                                            <p className="text-muted-foreground">
                                                Disabled
                                            </p>
                                        )}
                                    </td>
                                    <td className="p-3">
                                        {user.systemAdministrator && (
                                            <p>
                                                System Administrator ·{' '}
                                                {user.systemActive
                                                    ? 'All organizations'
                                                    : user.disabled
                                                      ? 'Disabled'
                                                      : 'Activation pending'}
                                            </p>
                                        )}
                                        <ul>
                                            {user.organizations.map(
                                                (org, i) => (
                                                    <li key={i}>
                                                        {org.name} ·{' '}
                                                        {org.roles.join(', ') ||
                                                            'No assigned role'}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                        {!user.organizations.length &&
                                            !user.systemAdministrator &&
                                            'No memberships'}
                                    </td>
                                    <td className="p-3">
                                        <div className="flex items-center gap-2">
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="sm"
                                            >
                                                <Link
                                                    href={show(user.id)}
                                                    aria-label={
                                                        'View access for ' +
                                                        user.name
                                                    }
                                                >
                                                    View
                                                </Link>
                                            </Button>
                                            {user.id !== currentUserId && (
                                                <Form
                                                    {...(user.disabled
                                                        ? enable
                                                        : disable
                                                    ).form(user.id)}
                                                    onBefore={() =>
                                                        window.confirm(
                                                            user.disabled
                                                                ? `Enable ${user.name} (${user.email})? They will regain access to AgriScope.`
                                                                : `Disable ${user.name} (${user.email})? They will lose access to AgriScope.`,
                                                        )
                                                    }
                                                    options={{
                                                        preserveScroll: true,
                                                    }}
                                                >
                                                    {({ processing }) => (
                                                        <Button
                                                            type="submit"
                                                            variant={
                                                                user.disabled
                                                                    ? 'default'
                                                                    : 'destructive'
                                                            }
                                                            className={
                                                                user.disabled
                                                                    ? 'bg-emerald-700 text-white hover:bg-emerald-800'
                                                                    : undefined
                                                            }
                                                            size="sm"
                                                            disabled={
                                                                processing
                                                            }
                                                            aria-label={`${user.disabled ? 'Enable' : 'Disable'} ${user.name}`}
                                                        >
                                                            {user.disabled
                                                                ? 'Enable'
                                                                : 'Disable'}
                                                        </Button>
                                                    )}
                                                </Form>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {!users.length && <p>No users on this page.</p>}
                <nav
                    aria-label="User directory pages"
                    className="flex items-center gap-4"
                >
                    {page > 1 && (
                        <Link
                            className="underline"
                            href={index({ query: { page: page - 1 } })}
                        >
                            Previous
                        </Link>
                    )}
                    <span>Page {page}</span>
                    {hasMore && (
                        <Link
                            className="underline"
                            href={index({ query: { page: page + 1 } })}
                        >
                            Next
                        </Link>
                    )}
                </nav>
                <Link className="underline" href={dashboard()}>
                    Back to dashboard
                </Link>
            </PageContent>
        </PageLayout>
    );
}
