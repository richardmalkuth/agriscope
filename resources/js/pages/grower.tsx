import { Head, Link } from '@inertiajs/react';
import { PageLayout } from '@/components/page-layout';
import { DirectoryHeader } from '@/components/directory-layout';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import DirectoryTable, {
    DirectoryActions,
    DirectoryPagination,
} from '@/components/directory-table';
import type { DirectoryPage } from '@/components/directory-table';
import type { CodedRecord } from '@/types';
import { edit } from '@/routes/growers';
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
        <PageLayout>
            <Head title={grower.name} />
            <DirectoryHeader title={grower.code + ' · ' + grower.name}>
                <Button asChild>
                    <Link href={edit([organization.id, grower.id])}>
                        Edit grower
                    </Link>
                </Button>
            </DirectoryHeader>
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
        </PageLayout>
    );
}
