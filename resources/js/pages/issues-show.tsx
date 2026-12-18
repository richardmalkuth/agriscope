import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, FileText } from 'lucide-react';
import { useState } from 'react';
import { PageHeader, PageLayout } from '@/components/page-layout';
import CompletionPhotoForm from '@/components/completion-photo-form';
import { index as photoPublications } from '@/routes/issues/photos';
import PageHelp, { type HelpLink } from '@/components/page-help';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { show as feedback } from '@/routes/staff-feedback';
import { completionPhoto, index } from '@/routes/issues';
import { report } from '@/routes/inspection-upload';
import { index as publications } from '@/routes/issues/tasks/publications';
import { create, transition } from '@/routes/issues/tasks';
import type { CodedRecord } from '@/types';

type Task = {
    id: number;
    required_action: string;
    assignee: { name: string };
    due_date: string;
    status: string;
    revision: number;
    next_statuses: string[];
};
type Issue = {
    id: number;
    site: CodedRecord;
    severity: string;
    category: string;
    custom_category: string | null;
    source_reporting_week: string | null;
    description: string;
    reporter: { name: string };
    tasks: Task[];
};
type Event = {
    id: number;
    occurred_at: string;
    photo_event_id: number | null;
    actor: string | null;
    action: string;
    details: {
        customer_name?: string;
        task_id?: number;
        photo_event_id?: number;
        from?: string;
        to?: string;
        note?: string;
    };
};
function eventLabel(event: Event) {
    const { task_id, customer_name, photo_event_id, from, to } = event.details;
    switch (event.action) {
        case 'operational_issue.recorded':
            return 'Issue recorded';
        case 'corrective_task.assigned':
            return `Task #${task_id} assigned`;
        case 'corrective_task.published':
            return `Task #${task_id} published to ${customer_name}`;
        case 'corrective_task.withdrawn':
            return `Task #${task_id} withdrawn from ${customer_name}`;
        case 'completion_photo.published':
            return `Photo #${photo_event_id} published to ${customer_name}`;
        case 'completion_photo.withdrawn':
            return `Photo #${photo_event_id} withdrawn from ${customer_name}`;
        default:
            return `Task #${task_id} · ${from} → ${to}`;
    }
}
const actions: Record<string, string> = {
    'In Progress': 'Start work',
    'Pending Verification': 'Submit for verification',
    Closed: 'Verify and close',
    Reopened: 'Reopen task',
};
function TransitionForm({
    ids,
    task,
    canUploadCompletionPhoto,
}: {
    ids: [number, number, number];
    task: Task;
    canUploadCompletionPhoto: boolean;
}) {
    const [status, setStatus] = useState(task.next_statuses[0]);
    const needsNote =
        status === 'Pending Verification' || status === 'Reopened';
    return (
        <Form
            {...transition.form(ids)}
            errorBag={`task${task.id}`}
            className="grid max-w-xl gap-2"
        >
            {({ errors, processing }) => (
                <>
                    <input
                        type="hidden"
                        name="revision"
                        value={task.revision}
                    />
                    {task.next_statuses.length > 1 ? (
                        <>
                            <Label htmlFor={`status-${task.id}`}>
                                Reviewer decision
                            </Label>
                            <select
                                className="rounded-md border bg-background p-2"
                                id={`status-${task.id}`}
                                name="status"
                                value={status}
                                onChange={(e) => setStatus(e.target.value)}
                            >
                                {task.next_statuses.map((value) => (
                                    <option key={value} value={value}>
                                        {actions[value]}
                                    </option>
                                ))}
                            </select>
                        </>
                    ) : (
                        <input type="hidden" name="status" value={status} />
                    )}
                    {status !== 'In Progress' && (
                        <>
                            <Label htmlFor={`note-${task.id}`}>
                                {status === 'Pending Verification'
                                    ? 'Completion evidence'
                                    : status === 'Reopened'
                                      ? 'Reason for reopening'
                                      : 'Verification note (optional)'}
                            </Label>
                            <textarea
                                name="note"
                                id={`note-${task.id}`}
                                rows={3}
                                required={needsNote}
                                maxLength={4000}
                                className="rounded-md border p-2"
                            />
                        </>
                    )}
                    {status === 'Pending Verification' &&
                        canUploadCompletionPhoto && (
                            <>
                                <Label htmlFor={`photo-${task.id}`}>
                                    Completion photo (optional)
                                </Label>
                                <input
                                    type="file"
                                    name="photo"
                                    id={`photo-${task.id}`}
                                    accept="image/jpeg,image/png"
                                    aria-describedby={`photo-help-${task.id}`}
                                />
                                <p
                                    id={`photo-help-${task.id}`}
                                    className="text-sm text-muted-foreground"
                                >
                                    JPEG or PNG, up to 2 MB.
                                </p>
                                <InputError message={errors.photo} />
                            </>
                        )}
                    <InputError
                        message={
                            errors.note || errors.status || errors.revision
                        }
                    />
                    <Button className="w-fit" disabled={processing}>
                        {actions[status]}
                    </Button>
                </>
            )}
        </Form>
    );
}

export default function IssuesShow({
    organizationId,
    issue,
    canAssign,
    helpSections,
    sourceFeedbackId,
    reportFarmCode,
    sourceDefectCodes,
    csrfToken,
    requiresPhotoCode,
    canUploadCompletionPhoto,
    history,
}: {
    organizationId: number;
    issue: Issue;
    canAssign: boolean;
    helpSections: HelpLink[];
    sourceFeedbackId: number | null;
    reportFarmCode: string | null;
    sourceDefectCodes: string[];
    csrfToken: string;
    requiresPhotoCode: boolean;
    canUploadCompletionPhoto: boolean;
    history: Event[];
}) {
    return (
        <PageLayout>
            <Head title={`Operational issue #${issue.id}`} />
            <PageHeader
                title={`Issue #${issue.id}`}
                description={`${issue.site.code} · ${issue.site.name}`}
                actions={
                    <Button asChild variant="ghost" size="sm">
                        <Link href={index(organizationId)}>
                            <ArrowLeft />
                            Operational issues
                        </Link>
                    </Button>
                }
            />
            <Card className="gap-4 py-4">
                <CardContent className="grid gap-4 px-4 sm:px-6">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge
                            variant="secondary"
                            className="whitespace-normal"
                        >
                            {issue.custom_category ?? issue.category}
                        </Badge>
                        <Badge
                            variant={
                                issue.severity === 'Critical'
                                    ? 'destructive'
                                    : 'outline'
                            }
                        >
                            {issue.severity} severity
                        </Badge>
                        <span className="text-sm text-muted-foreground">
                            Reported by {issue.reporter.name}
                        </span>
                    </div>
                    <p className="text-sm leading-relaxed whitespace-pre-wrap">
                        {issue.description}
                    </p>
                    {sourceFeedbackId && (
                        <Link
                            className="underline"
                            href={feedback([organizationId, sourceFeedbackId])}
                        >
                            View source feedback #{sourceFeedbackId}
                        </Link>
                    )}
                    {issue.source_reporting_week && (
                        <div className="grid gap-3 rounded-lg border bg-muted/40 p-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <FileText
                                    className="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <span className="text-sm font-medium">
                                    Farm inspection report
                                </span>
                                <Badge
                                    variant="outline"
                                    className="tabular-nums"
                                >
                                    {issue.source_reporting_week}
                                </Badge>
                                {reportFarmCode ? (
                                    <Button
                                        asChild
                                        size="sm"
                                        variant="ghost"
                                        className="sm:ml-auto"
                                    >
                                        <Link
                                            href={report(organizationId, {
                                                query: {
                                                    week: issue.source_reporting_week,
                                                    farm: reportFarmCode,
                                                },
                                            })}
                                        >
                                            View report
                                        </Link>
                                    </Button>
                                ) : null}
                            </div>
                            {sourceDefectCodes.length > 0 && (
                                <div className="flex flex-wrap items-center gap-1.5">
                                    <span className="mr-1 text-xs text-muted-foreground">
                                        Defects
                                    </span>
                                    {sourceDefectCodes.map((code) => (
                                        <Badge key={code} variant="secondary">
                                            {code}
                                        </Badge>
                                    ))}
                                </div>
                            )}
                        </div>
                    )}
                </CardContent>
            </Card>
            <section className="space-y-4">
                <Heading variant="small" title="Corrective tasks" />
                {canAssign && (
                    <Button asChild>
                        <Link href={create([organizationId, issue.id])}>
                            Assign corrective task
                        </Link>
                    </Button>
                )}
                {!issue.tasks.length && <p>No corrective tasks assigned.</p>}
                {issue.tasks.map((task) => (
                    <article
                        className="space-y-3 rounded-md border bg-card p-4"
                        key={task.id}
                    >
                        <h3 className="font-semibold">
                            Task #{task.id} · {task.status}
                        </h3>
                        <p className="whitespace-pre-wrap">
                            {task.required_action}
                        </p>
                        <p>
                            {task.assignee.name} · Due {task.due_date}
                        </p>
                        {canAssign && (
                            <Link
                                className="underline"
                                href={publications([
                                    organizationId,
                                    issue.id,
                                    task.id,
                                ])}
                            >
                                Manage customer publication
                            </Link>
                        )}
                        {task.next_statuses.length > 0 && (
                            <TransitionForm
                                key={task.revision}
                                ids={[organizationId, issue.id, task.id]}
                                task={task}
                                canUploadCompletionPhoto={
                                    canUploadCompletionPhoto
                                }
                            />
                        )}
                    </article>
                ))}
            </section>
            <section className="space-y-3">
                <Heading variant="small" title="Issue history" />
                <ol className="divide-y">
                    {history.map((event) => (
                        <li key={event.id} className="space-y-1 py-2">
                            <p>{eventLabel(event)}</p>
                            <p className="text-sm text-muted-foreground">
                                {event.actor ?? 'Former member'} ·{' '}
                                {new Date(event.occurred_at).toLocaleString()}
                            </p>
                            {event.details.note && (
                                <p className="whitespace-pre-wrap">
                                    {event.details.note}
                                </p>
                            )}
                            {event.photo_event_id && (
                                <div className="space-y-2">
                                    <CompletionPhotoForm
                                        action={completionPhoto.url([
                                            organizationId,
                                            issue.id,
                                            event.id,
                                        ])}
                                        eventId={event.id}
                                        csrfToken={csrfToken}
                                        requiresCode={requiresPhotoCode}
                                    />
                                    {canAssign && (
                                        <Link
                                            className="underline"
                                            href={photoPublications([
                                                organizationId,
                                                issue.id,
                                                event.id,
                                            ])}
                                        >
                                            Publish photo
                                        </Link>
                                    )}
                                </div>
                            )}
                        </li>
                    ))}
                </ol>
            </section>
            <PageHelp organizationId={organizationId} sections={helpSections} />
        </PageLayout>
    );
}
