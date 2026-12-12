import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import DirectoryTable, {
    DirectoryPagination,
} from '@/components/directory-table';
import type { DirectoryPage } from '@/components/directory-table';

type Item = {
    id: number;
    brand: string;
    nominal_box_weight_kg: string;
    grade: string;
    pack_type: 'HP' | 'CP' | null;
    packs_per_box: number | null;
    enabled: boolean;
};

export default function ProductCatalog({
    organization,
    items,
}: {
    organization: { id: number; name: string };
    items: DirectoryPage<Item>;
}) {
    return (
        <main className="max-w-6xl space-y-6 p-6">
            <Head title="Product catalog" />
            <Heading title="Product catalog" description={organization.name} />
            <DirectoryTable
                label="Product catalog"
                columns={[
                    'Brand',
                    'Nominal weight (kg)',
                    'Grade',
                    'Pack type',
                    'Packs per box',
                    'Status',
                ]}
                empty={items.data.length ? undefined : 'No items on this page.'}
            >
                {items.data.map((item) => (
                    <tr key={item.id}>
                        <td>{item.brand}</td>
                        <td>{item.nominal_box_weight_kg}</td>
                        <td>{item.grade}</td>
                        <td>{item.pack_type ?? '—'}</td>
                        <td>{item.packs_per_box ?? '—'}</td>
                        <td>{item.enabled ? 'Enabled' : 'Disabled'}</td>
                    </tr>
                ))}
            </DirectoryTable>
            <DirectoryPagination {...items} />
        </main>
    );
}
