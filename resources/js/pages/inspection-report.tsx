import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import DirectoryTable, {
    DirectoryPagination,
    type DirectoryPage,
} from '@/components/directory-table';
import InspectionMetrics, {
    type Metrics,
} from '@/components/inspection-metrics';
import { report as viewReport, submission } from '@/routes/inspection-upload';
type Farm = {
    name: string;
    farm_code: string;
    boxes: number;
    affected: number;
    occurrences: number;
};
type Box = { box_code: string; submission_id: number; occurrences: number };
export default function Report({
    organizationId,
    report,
}: {
    organizationId: number;
    report: Metrics & { rows: Farm[]; boxes: DirectoryPage<Box> | null };
}) {
    return (
        <main className="space-y-5 p-6">
            <Head title="Farm inspection report" />
            <Heading title="Farm inspection report" />
            <InspectionMetrics data={report} organizationId={organizationId} />
            <DirectoryTable
                label="Inspections by farm"
                columns={[
                    'Farm',
                    'Box farm code',
                    'Sampled boxes',
                    'Boxes with defects',
                    'Defect occurrences',
                    'Actions',
                ]}
            >
                {report.rows.map((r) => (
                    <tr key={r.farm_code}>
                        <td>{r.name}</td>
                        <td>{r.farm_code}</td>
                        <td>{r.boxes}</td>
                        <td>{r.affected}</td>
                        <td>{r.occurrences}</td>
                        <td>
                            <Link
                                className="underline"
                                href={viewReport(organizationId, {
                                    query: {
                                        week: report.week,
                                        farm: r.farm_code,
                                    },
                                })}
                            >
                                View boxes
                            </Link>
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
            {report.boxes && (
                <>
                    <DirectoryTable
                        label="Sampled boxes"
                        columns={['Box code', 'Defect occurrences', 'Actions']}
                    >
                        {report.boxes.data.map((b) => (
                            <tr key={b.box_code}>
                                <td>{b.box_code}</td>
                                <td>{b.occurrences}</td>
                                <td>
                                    <Link
                                        className="underline"
                                        href={submission([
                                            organizationId,
                                            b.submission_id,
                                        ])}
                                    >
                                        View submission
                                    </Link>
                                </td>
                            </tr>
                        ))}
                    </DirectoryTable>
                    <DirectoryPagination {...report.boxes} />
                </>
            )}
        </main>
    );
}
