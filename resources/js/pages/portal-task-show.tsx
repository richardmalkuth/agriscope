import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { index } from '@/routes/portal-tasks';
import type { PublishedTask } from '@/types/published-task';

export default function PortalTaskShow({
    organizationId,
    customerId,
    task,
}: {
    organizationId: number;
    customerId: number;
    task: PublishedTask;
}) {
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title={`Corrective task #${task.id}`} />
            <Link
                href={index([organizationId, customerId])}
                className="underline"
            >
                Corrective tasks
            </Link>
            <Heading title={`Corrective task #${task.id}`} />
            <p className="whitespace-pre-wrap">{task.required_action}</p>
            <p>
                Due {task.due_date} · {task.status}
            </p>
        </main>
    );
}
