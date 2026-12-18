import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { PageHeader, PageLayout } from '@/components/page-layout';
import DirectoryTable, {
    DirectoryPagination,
    type DirectoryPage,
} from '@/components/directory-table';
import InspectionMetrics, {
    type Metrics,
} from '@/components/inspection-metrics';
import { Button } from '@/components/ui/button';
import { report as viewReport, submission } from '@/routes/inspection-upload';
import { create as issueFromInspection } from '@/routes/issues/inspection';
type Farm = {
    name: string;
    farm_code: string;
    farm_id: number;
    archived_at: string | null;
    boxes: number;
    affected: number;
    occurrences: number;
};
type Box = { box_code: string; submission_id: number; occurrences: number };
export default function Report({
    organizationId,
    report,
    canRaiseIssue,
}: {
    organizationId: number;
    canRaiseIssue: boolean;
    report: Metrics & { rows: Farm[]; boxes: DirectoryPage<Box> | null };
}) {
    return (
        <PageLayout>
            <Head title="Farm inspection report" />
            <PageHeader title="Farm inspection report" />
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
                    <tr key={`${r.farm_id}:${r.farm_code}`}>
                        <td className="font-medium">{r.name}</td>
                        <td className="tabular-nums">{r.farm_code}</td>
                        <td className="tabular-nums">{r.boxes}</td>
                        <td className="tabular-nums">{r.affected}</td>
                        <td className="tabular-nums">{r.occurrences}</td>
                        <td>
                            <div className="flex flex-wrap items-center gap-2">
                                <Button asChild size="sm" variant="ghost">
                                    <Link
                                        href={viewReport(organizationId, {
                                            query: {
                                                week: report.week,
                                                farm: r.farm_code,
                                            },
                                        })}
                                    >
                                        View boxes
                                    </Link>
                                </Button>
                                {canRaiseIssue && !r.archived_at && (
                                    <Button asChild size="sm" variant="outline">
                                        <Link
                                            href={issueFromInspection([
                                                organizationId,
                                                report.week,
                                                r.farm_id,
                                            ])}
                                        >
                                            <Plus />
                                            Raise operational issue
                                        </Link>
                                    </Button>
                                )}
                            </div>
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
        </PageLayout>
    );
}
