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
import { create, edit, show } from '@/routes/operational-sites';
type Props = {
    organization: { id: number; name: string };
    sites: DirectoryPage<
        CodedRecord & {
            archived_at: string | null;
            type: { name: string };
            grower: CodedRecord | null;
            farms: CodedRecord[];
            facilities: CodedRecord[];
        }
    >;
};
export default function Directory({ organization, sites }: Props) {
    return (
        <main className="w-full min-w-0 space-y-6 p-4 sm:p-6">
            <Head title="Operational Sites" />
            <DirectoryHeader
                title="Operational Sites"
                organization={organization.name}
            >
                <Button asChild>
                    <Link href={create(organization.id)}>
                        Add operational site
                    </Link>
                </Button>
            </DirectoryHeader>
            <DirectoryTable
                label="Operational Sites"
                columns={[
                    'Site code',
                    'Operational Site',
                    'Type',
                    'Grower',
                    'Assigned sites',
                    'Status',
                    'Actions',
                ]}
                empty={
                    sites.data.length
                        ? undefined
                        : 'No operational sites on this page.'
                }
            >
                {sites.data.map((row) => (
                    <tr key={row.id}>
                        <td>{row.code}</td>
                        <td className="font-medium">{row.name}</td>
                        <td>{row.type.name}</td>
                        <td>{row.grower?.name ?? 'Independent'}</td>
                        <td>
                            {[...row.farms, ...row.facilities]
                                .map((site) => site.name)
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
                                    directory="operational-sites"
                                    id={row.id}
                                    name={row.name}
                                    archived={Boolean(row.archived_at)}
                                />
                            </div>
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
            <DirectoryPagination {...sites} />
        </main>
    );
}
