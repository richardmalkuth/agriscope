import { Head, Link } from '@inertiajs/react';
import { DirectoryHeader } from '@/components/directory-layout';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import DirectoryTable, {
    DirectoryActions,
    DirectoryPagination,
} from '@/components/directory-table';
import type { DirectoryPage } from '@/components/directory-table';
import type { CodedRecord } from '@/types';
import { edit, index } from '@/routes/growers';
import { edit as editSite, show } from '@/routes/operational-sites';
export default function Grower({
    organization,
    grower,
    sites,
}: {
    organization: { id: number; name: string };
    grower: CodedRecord;
    sites: DirectoryPage<
        CodedRecord & {
            type: { name: string };
            farms: CodedRecord[];
            facilities: CodedRecord[];
        }
    >;
}) {
    return (
        <main className="w-full min-w-0 space-y-6 p-4 sm:p-6">
            <Head title={grower.name} />
            <nav
                aria-label="Record actions"
                className="flex flex-wrap items-center justify-between gap-2"
            >
                <Button asChild variant="outline">
                    <Link href={index(organization.id)}>Back to growers</Link>
                </Button>
                <Button asChild>
                    <Link href={edit([organization.id, grower.id])}>
                        Edit grower
                    </Link>
                </Button>
            </nav>
            <DirectoryHeader
                title={grower.code + ' · ' + grower.name}
                organization={organization.name}
            />
            <Heading variant="small" title="Operational Sites" />
            <DirectoryTable
                label="Operational Sites"
                columns={[
                    'Site code',
                    'Operational Site',
                    'Type',
                    'Assigned sites',
                    'Actions',
                ]}
                empty={
                    sites.data.length
                        ? undefined
                        : 'No Operational Sites on this page.'
                }
            >
                {sites.data.map((site) => (
                    <tr key={site.id}>
                        <td>{site.code}</td>
                        <td className="font-medium">{site.name}</td>
                        <td>{site.type.name}</td>
                        <td>
                            {[...site.farms, ...site.facilities]
                                .map((s) => s.name)
                                .join(', ') || '—'}
                        </td>
                        <td>
                            <DirectoryActions
                                name={site.name}
                                viewUrl={show.url([organization.id, site.id])}
                                editUrl={editSite.url([
                                    organization.id,
                                    site.id,
                                ])}
                            />
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
            <DirectoryPagination {...sites} />
        </main>
    );
}
