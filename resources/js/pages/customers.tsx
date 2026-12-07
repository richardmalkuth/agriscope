import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import DirectoryTable, {
    DirectoryActions,
    DirectoryArchiveAction,
    DirectoryPagination,
} from '@/components/directory-table';
import type { DirectoryPage } from '@/components/directory-table';
import type { CodedRecord } from '@/types';
import { create, edit, show } from '@/routes/customers';
type Props = {
    organization: { id: number; name: string };
    customers: DirectoryPage<{
        id: number;
        name: string;
        growers: CodedRecord[];
        archived_at: string | null;
    }>;
};
export default function Directory({ organization, customers }: Props) {
    return (
        <main className="max-w-6xl space-y-6 p-6">
            <Head title="Customers" />
            <Heading title="Customers" description={organization.name} />
            <Button asChild>
                <Link href={create(organization.id)}>Create customer</Link>
            </Button>
            <DirectoryTable
                label="Customers"
                columns={['Customer', 'Assigned growers', 'Status', 'Actions']}
                empty={
                    customers.data.length
                        ? undefined
                        : 'No customers on this page.'
                }
            >
                {customers.data.map((row) => (
                    <tr key={row.id}>
                        <td className="font-medium">{row.name}</td>
                        <td>
                            {row.growers
                                .map((grower) => grower.name)
                                .join(', ') || '—'}
                        </td>
                        <td>{row.archived_at ? 'Archived' : 'Active'}</td>
                        <td>
                            {!row.archived_at && (
                                <DirectoryActions
                                    name={row.name}
                                    viewUrl={show.url([
                                        organization.id,
                                        row.id,
                                    ])}
                                    editUrl={edit.url([
                                        organization.id,
                                        row.id,
                                    ])}
                                />
                            )}
                            <DirectoryArchiveAction
                                organizationId={organization.id}
                                directory="customers"
                                id={row.id}
                                name={row.name}
                                archived={Boolean(row.archived_at)}
                            />
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
            <DirectoryPagination {...customers} />
        </main>
    );
}
