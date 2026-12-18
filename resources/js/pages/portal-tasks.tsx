import { Head, Link } from '@inertiajs/react';
import { PageHeader, PageLayout } from '@/components/page-layout';
import DirectoryTable, {
    DirectoryPagination,
    type DirectoryPage,
} from '@/components/directory-table';
import { show } from '@/routes/portal-tasks';
import { show as portal } from '@/routes/customers/portal';
import type { PublishedTask } from '@/types/published-task';

export default function PortalTasks({
    organizationId,
    customerId,
    records,
}: {
    organizationId: number;
    customerId: number;
    records: DirectoryPage<PublishedTask>;
}) {
    return (
        <PageLayout>
            <Head title="Corrective tasks" />
            <PageHeader
                title="Corrective tasks"
                actions={
                    <Link
                        className="underline"
                        href={portal([organizationId, customerId])}
                    >
                        Customer portal
                    </Link>
                }
            />
            <DirectoryTable
                label="Published corrective tasks"
                columns={['Required action', 'Due date', 'Status', 'Actions']}
                empty={
                    records.data.length
                        ? undefined
                        : 'No corrective tasks are published within your access scope.'
                }
            >
                {records.data.map((task) => (
                    <tr key={task.id}>
                        <td>{task.required_action}</td>
                        <td>{task.due_date}</td>
                        <td>{task.status}</td>
                        <td>
                            <Link
                                className="underline"
                                aria-label={`View task ${task.id}`}
                                href={show([
                                    organizationId,
                                    customerId,
                                    task.id,
                                ])}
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
