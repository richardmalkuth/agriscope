import { Head, Link } from '@inertiajs/react';
import { PageHeader, PageLayout } from '@/components/page-layout';
import { Button } from '@/components/ui/button';
import DirectoryTable from '@/components/directory-table';
import { create, edit } from '@/routes/platform/organizations';
type Props = {
    organizations: { id: number; name: string; enabled_workflows: string[] }[];
    workflows: Record<string, string>;
    created: string | null;
};

export default function PlatformOrganizations({
    organizations,
    workflows,
    created,
}: Props) {
    return (
        <PageLayout>
            <Head title="Manage organizations" />
            <PageHeader
                title="Manage organizations"
                actions={
                    <Button asChild>
                        <Link href={create()}>Create organization</Link>
                    </Button>
                }
            />
            {created && (
                <p role="status">
                    {created} was created and its administrator was appointed.
                </p>
            )}
            <DirectoryTable
                label="Organizations"
                columns={['Organization', 'Enabled workflows', 'Actions']}
                empty={
                    organizations.length ? undefined : 'No organizations yet.'
                }
            >
                {organizations.map((org) => (
                    <tr key={org.id}>
                        <td>{org.name}</td>
                        <td>
                            {org.enabled_workflows
                                .map((key) => workflows[key])
                                .join(', ') || 'None'}
                        </td>
                        <td>
                            <Link className="underline" href={edit(org.id)}>
                                Edit workflows
                            </Link>
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
        </PageLayout>
    );
}
