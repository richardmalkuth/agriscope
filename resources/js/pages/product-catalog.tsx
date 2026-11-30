import { Head, Form } from '@inertiajs/react';
import Heading from '@/components/heading';
import DirectoryTable, {
    DirectoryPagination,
} from '@/components/directory-table';
import type { DirectoryPage } from '@/components/directory-table';
import { Button } from '@/components/ui/button';
import { update } from '@/routes/product-catalog';

type Item = {
    id: number;
    code: string;
    description: string;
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
                    'Item number',
                    'Description',
                    'Grade',
                    'Pack type',
                    'Packs per box',
                    'Status',
                    'Action',
                ]}
                empty={items.data.length ? undefined : 'No items on this page.'}
            >
                {items.data.map((item) => (
                    <tr key={item.id}>
                        <td>{item.code}</td>
                        <td>{item.description}</td>
                        <td>{item.grade}</td>
                        <td>{item.pack_type ?? '—'}</td>
                        <td>{item.packs_per_box ?? '—'}</td>
                        <td>{item.enabled ? 'Enabled' : 'Disabled'}</td>
                        <td>
                            <Form
                                action={update([organization.id, item.id])}
                                options={{ preserveScroll: true }}
                            >
                                {({ processing }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="enabled"
                                            value={item.enabled ? '0' : '1'}
                                        />
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={processing}
                                            aria-label={`${item.enabled ? 'Disable' : 'Enable'} ${item.code}`}
                                        >
                                            {item.enabled
                                                ? 'Disable'
                                                : 'Enable'}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
            <DirectoryPagination {...items} />
        </main>
    );
}
