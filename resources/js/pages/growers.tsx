import { Head, Link } from '@inertiajs/react';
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
import { create, edit, show } from '@/routes/growers';
type Props = {
    organization: { id: number; name: string };
    growers: DirectoryPage<CodedRecord & { archived_at: string | null }>;
};
export default function Directory({ organization, growers }: Props) {
    return (
        <main className="w-full min-w-0 space-y-6 p-4 sm:p-6">
            <Head title="Growers" />
            <DirectoryHeader title="Growers" organization={organization.name}>
                <Button asChild>
                    <Link href={create(organization.id)}>Add grower</Link>
                </Button>
            </DirectoryHeader>
            <DirectoryTable
                label="Growers"
                columns={['Code', 'Grower', 'Status', 'Actions']}
                empty={
                    growers.data.length ? undefined : 'No growers on this page.'
                }
            >
                {growers.data.map((row) => (
                    <tr key={row.id}>
                        <td>{row.code}</td>
                        <td className="font-medium">{row.name}</td>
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
                                    directory="growers"
                                    id={row.id}
                                    name={row.name}
                                    archived={Boolean(row.archived_at)}
                                />
                            </div>
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
            <DirectoryPagination {...growers} />
        </main>
    );
}
