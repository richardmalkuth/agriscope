import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index, show } from '@/routes/platform/users';

type Account = {
    id: number;
    name: string;
    email: string;
    systemAdministrator: boolean;
    systemActive: boolean;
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
    return (
        <main className="space-y-6 p-6">
            <Head title="Manage users" />
            <Heading title="Manage users" />
            <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-b">
                            <th className="p-3">User</th>
                            <th className="p-3">Organization and role</th>
                            <th className="p-3">
                                <span className="sr-only">Access details</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {users.map((user) => (
                            <tr key={user.id} className="border-b align-top">
                                <td className="p-3">
                                    <strong>{user.name}</strong>
                                    <div>{user.email}</div>
                                </td>
                                <td className="p-3">
                                    {user.systemAdministrator && (
                                        <p>
                                            System Administrator ·{' '}
                                            {user.systemActive
                                                ? 'All organizations'
                                                : 'Activation pending'}
                                        </p>
                                    )}
                                    <ul>
                                        {user.organizations.map((org, i) => (
                                            <li key={i}>
                                                {org.name} ·{' '}
                                                {org.roles.join(', ') ||
                                                    'No assigned role'}
                                            </li>
                                        ))}
                                    </ul>
                                    {!user.organizations.length &&
                                        !user.systemAdministrator &&
                                        'No memberships'}
                                </td>
                                <td className="p-3">
                                    <Button asChild variant="outline" size="sm">
                                        <Link
                                            href={show(user.id)}
                                            aria-label={
                                                'View access for ' + user.name
                                            }
                                        >
                                            View
                                        </Link>
                                    </Button>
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
        </main>
    );
}
