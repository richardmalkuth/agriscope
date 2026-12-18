import { Head, Link } from '@inertiajs/react';
import { PageContent, PageHeader, PageLayout } from '@/components/page-layout';
import Heading from '@/components/heading';
import CompletionPhotoForm from '@/components/completion-photo-form';
import { photo, index } from '@/routes/portal-tasks';
import type { PublishedTask } from '@/types/published-task';

export default function PortalTaskShow({
    organizationId,
    customerId,
    task,
    photoIds,
    csrfToken,
    requiresPhotoCode,
}: {
    organizationId: number;
    customerId: number;
    task: PublishedTask;
    photoIds: number[];
    csrfToken: string;
    requiresPhotoCode: boolean;
}) {
    return (
        <PageLayout>
            <Head title={`Corrective task #${task.id}`} />
            <PageHeader
                title={`Corrective task #${task.id}`}
                actions={
                    <Link
                        href={index([organizationId, customerId])}
                        className="underline"
                    >
                        Corrective tasks
                    </Link>
                }
            />
            <PageContent>
                <p className="whitespace-pre-wrap">{task.required_action}</p>
                <p>
                    Due {task.due_date} · {task.status}
                </p>
                {photoIds.length > 0 && (
                    <section className="space-y-3">
                        <Heading variant="small" title="Completion photos" />
                        {photoIds.map((id) => (
                            <CompletionPhotoForm
                                key={id}
                                eventId={id}
                                label={`Open photo #${id}`}
                                action={photo.url([
                                    organizationId,
                                    customerId,
                                    task.id,
                                    id,
                                ])}
                                csrfToken={csrfToken}
                                requiresCode={requiresPhotoCode}
                            />
                        ))}
                    </section>
                )}
            </PageContent>
        </PageLayout>
    );
}
