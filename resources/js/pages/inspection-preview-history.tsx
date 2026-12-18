import { Head, Link } from '@inertiajs/react';
import { PageHeader, PageLayout } from '@/components/page-layout';
import DirectoryTable, {
    DirectoryPagination,
    type DirectoryPage,
} from '@/components/directory-table';
import { detail, show } from '@/routes/inspection-upload';
export type PreviewSummary = {
    id: number;
    filename: string;
    created_at: string;
    iso_year: number;
    iso_week: number;
    ready: boolean;
    samples: number;
};
export default function History({
    organization,
    rows,
}: {
    organization: { id: number; name: string };
    rows: DirectoryPage<PreviewSummary>;
}) {
    return (
        <PageLayout>
            <Head title="Inspection preview history" />
            <PageHeader
                title="Inspection preview history"
                actions={
                    <Link className="underline" href={show(organization.id)}>
                        Preview a workbook
                    </Link>
                }
            />
            <DirectoryTable
                label="Inspection previews"
                columns={[
                    'Workbook',
                    'Previewed',
                    'Week',
                    'Status',
                    'Samples reviewed',
                    'Actions',
                ]}
                empty={
                    rows.data.length
                        ? undefined
                        : 'No previews in the past 90 days.'
                }
            >
                {rows.data.map((row) => (
                    <tr key={row.id}>
                        <td>{row.filename}</td>
                        <td>{row.created_at}</td>
                        <td>
                            {row.iso_year} W{row.iso_week}
                        </td>
                        <td>{row.ready ? 'Passed validation' : 'Rejected'}</td>
                        <td>{row.samples}</td>
                        <td>
                            <Link
                                className="underline"
                                href={detail([organization.id, row.id])}
                            >
                                View
                            </Link>
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
            <DirectoryPagination {...rows} />
        </PageLayout>
    );
}
