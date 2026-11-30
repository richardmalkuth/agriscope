import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import DirectoryTable, {
    DirectoryActions,
    DirectoryPagination,
} from '@/components/directory-table';
import type { DirectoryPage } from '@/components/directory-table';
import type { CodedRecord } from '@/components/paired-farm-select';
import { create, edit, show } from '@/routes/growers';
type Props = {
    organization: { id: number; name: string };
    growers: DirectoryPage<CodedRecord>;
};
export default function Directory({ organization, growers }: Props) {
    return (
        <main className="max-w-6xl space-y-6 p-6">
            <Head title="Growers" />
            <Heading title="Growers" description={organization.name} />
            <Button asChild>
                <Link href={create(organization.id)}>Create grower</Link>
            </Button>
            <DirectoryTable
                label="Growers"
                columns={['Code', 'Grower', 'Actions']}
                empty={
                    growers.data.length ? undefined : 'No growers on this page.'
                }
            >
                {growers.data.map((row) => (
                    <tr key={row.id}>
                        <td>{row.code}</td>
                        <td className="font-medium">{row.name}</td>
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
            <DirectoryPagination {...growers} />
        </main>
    );
}
