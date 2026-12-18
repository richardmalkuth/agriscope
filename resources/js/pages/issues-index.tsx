import { Head, Link } from '@inertiajs/react';
import { PageHeader, PageLayout } from '@/components/page-layout';
import { staff as guide } from '@/routes/help';
import DirectoryTable, {
    DirectoryPagination,
    type DirectoryPage,
} from '@/components/directory-table';
import { Button } from '@/components/ui/button';
import { index as taskRegister } from '@/routes/issues/tasks';
import { create, show } from '@/routes/issues';
import type { CodedRecord } from '@/types';

type IssueRow = {
    id: number;
    site: CodedRecord;
    description: string;
    severity: string;
    tasks_count: number;
    outstanding_tasks_count: number;
};
export default function IssuesIndex({
    organizationId,
    canRecord,
    records,
    hasStaffGuide,
}: {
    organizationId: number;
    canRecord: boolean;
    hasStaffGuide?: boolean;
    records: DirectoryPage<IssueRow>;
}) {
    return (
        <PageLayout>
            <Head title="Operational issues" />
            <PageHeader
                title="Operational issues"
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={taskRegister(organizationId)}>
                                Corrective task register
                            </Link>
                        </Button>
                        {canRecord && (
                            <Button asChild>
                                <Link href={create(organizationId)}>
                                    Record issue
                                </Link>
                            </Button>
                        )}
                    </div>
                }
            />
            {hasStaffGuide && (
                <Link className="block underline" href={guide(organizationId)}>
                    Guide to feedback and corrective actions
                </Link>
            )}
            <DirectoryTable
                label="Operational issues"
                columns={[
                    'Issue',
                    'Operational Site',
                    'Severity',
                    'Follow-up',
                    'Actions',
                ]}
                empty={
                    records.data.length
                        ? undefined
                        : 'No operational issues recorded.'
                }
            >
                {records.data.map((row) => (
                    <tr key={row.id}>
                        <td>
                            <span className="line-clamp-2">
                                {row.description}
                            </span>
                        </td>
                        <td>
                            {row.site.code} · {row.site.name}
                        </td>
                        <td>{row.severity}</td>
                        <td>
                            {row.tasks_count === 0
                                ? 'Awaiting assignment'
                                : row.outstanding_tasks_count
                                  ? `${row.outstanding_tasks_count} outstanding`
                                  : 'All tasks closed'}
                        </td>
                        <td>
                            <Link
                                className="underline"
                                aria-label={`View issue ${row.id}`}
                                href={show([organizationId, row.id])}
                            >
                                View
                            </Link>
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
            <DirectoryPagination {...records} />
        </PageLayout>
    );
}
