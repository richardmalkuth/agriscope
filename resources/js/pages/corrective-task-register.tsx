import { Head, Link } from '@inertiajs/react';
import { PageHeader, PageLayout } from '@/components/page-layout';
import DirectoryTable, {
    DirectoryPagination,
    type DirectoryPage,
} from '@/components/directory-table';
import { Button } from '@/components/ui/button';
import { index as issues, show } from '@/routes/issues';
import { index } from '@/routes/issues/tasks';

type Scope = 'all' | 'open' | 'mine' | 'review';
type Task = {
    id: number;
    operational_issue_id: number;
    required_action: string;
    status: string;
    due_date: string;
    site_code: string;
    site_name: string;
    assignee_name: string;
};
const scopes: Record<Scope, string> = {
    all: 'All tasks',
    open: 'Open tasks',
    mine: 'My tasks',
    review: 'Pending verification',
};

export default function CorrectiveTaskRegister({
    organizationId,
    scope,
    overdue,
    canReview,
    records,
}: {
    organizationId: number;
    scope: Scope;
    overdue: boolean;
    canReview: boolean;
    records: DirectoryPage<Task>;
}) {
    return (
        <PageLayout>
            <Head title="Corrective task register" />
            <PageHeader
                title="Corrective task register"
                actions={
                    <Link href={issues(organizationId)} className="underline">
                        Operational issues
                    </Link>
                }
            />
            <nav aria-label="Task views" className="flex flex-wrap gap-2">
                {(Object.keys(scopes) as Scope[])
                    .filter((key) => key !== 'review' || canReview)
                    .map((key) => (
                        <Button
                            key={key}
                            asChild
                            variant={scope === key ? 'default' : 'outline'}
                        >
                            <Link
                                aria-current={
                                    scope === key ? 'page' : undefined
                                }
                                href={index(organizationId, {
                                    query: {
                                        scope: key,
                                        overdue:
                                            key === 'review'
                                                ? 0
                                                : Number(overdue),
                                    },
                                })}
                            >
                                {scopes[key]}
                            </Link>
                        </Button>
                    ))}
            </nav>
            {scope !== 'review' && (
                <Link
                    className="text-sm underline"
                    href={index(organizationId, {
                        query: { scope, overdue: Number(!overdue) },
                    })}
                >
                    {overdue ? 'Clear overdue filter' : 'Show overdue only'}
                </Link>
            )}
            <DirectoryTable
                label="Corrective tasks"
                columns={[
                    'Required action',
                    'Operational Site',
                    'Assignee',
                    'Due date',
                    'Status',
                    'Actions',
                ]}
                empty={
                    records.data.length
                        ? undefined
                        : 'No corrective tasks match this view.'
                }
            >
                {records.data.map((task) => (
                    <tr key={task.id}>
                        <td>{task.required_action}</td>
                        <td>
                            {task.site_code} · {task.site_name}
                        </td>
                        <td>{task.assignee_name}</td>
                        <td>{task.due_date}</td>
                        <td>{task.status}</td>
                        <td>
                            <Link
                                className="underline"
                                href={show([
                                    organizationId,
                                    task.operational_issue_id,
                                ])}
                            >
                                View issue
                            </Link>
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
            <DirectoryPagination {...records} />
        </PageLayout>
    );
}
