import { Head, Link } from '@inertiajs/react';
import { PageLayout } from '@/components/page-layout';
import {
    DirectoryHeader,
    DirectoryStatus,
} from '@/components/directory-layout';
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
        <PageLayout>
            <Head title="Customers" />
            <DirectoryHeader title="Customers">
                <Button asChild>
                    <Link href={create(organization.id)}>Add customer</Link>
                </Button>
            </DirectoryHeader>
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
                        <td>
                            <DirectoryStatus
                                archived={Boolean(row.archived_at)}
                            />
                        </td>
                        <td>
                            <div className="flex flex-wrap items-center gap-3">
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
                            </div>
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
            <DirectoryPagination {...customers} />
        </PageLayout>
    );
}
