import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import DirectoryTable, {
    DirectoryActions,
    DirectoryPagination,
} from '@/components/directory-table';
import type { DirectoryPage } from '@/components/directory-table';
import type { CodedRecord } from '@/components/paired-farm-select';
import { create, edit, show } from '@/routes/operational-sites';
type Props = {
    organization: { id: number; name: string };
    sites: DirectoryPage<
        CodedRecord & {
            type: { name: string };
            grower: CodedRecord;
            paired_farm: { name: string } | null;
            packing_facility: { name: string } | null;
        }
    >;
};
export default function Directory({ organization, sites }: Props) {
    return (
        <main className="max-w-6xl space-y-6 p-6">
            <Head title="Operational Sites" />
            <Heading
                title="Operational Sites"
                description={organization.name}
            />
            <Button asChild>
                <Link href={create(organization.id)}>
                    Create Operational Site
                </Link>
            </Button>
            <DirectoryTable
                label="Operational Sites"
                columns={[
                    'Site code',
                    'Operational Site',
                    'Type',
                    'Grower',
                    'Paired site',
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
                        <td>{row.grower.name}</td>
                        <td>
                            {row.paired_farm?.name ??
                                row.packing_facility?.name ??
                                '—'}
                        </td>
                        <td>
                            <DirectoryActions
                                name={row.name}
                                viewUrl={show.url([organization.id, row.id])}
                                editUrl={edit.url([organization.id, row.id])}
                            />
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
            <DirectoryPagination {...sites} />
        </main>
    );
}
