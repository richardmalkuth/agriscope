import { Form, Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { show as feedback } from '@/routes/staff-feedback';
import { completionPhoto, index } from '@/routes/issues';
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
        from?: string;
        to?: string;
        note?: string;
    };
};
const actions: Record<string, string> = {
    'In Progress': 'Start work',
    'Pending Verification': 'Submit for verification',
    Closed: 'Verify and close',
    Reopened: 'Reopen task',
};
function TransitionForm({
    ids,
    task,
}: {
    ids: [number, number, number];
    task: Task;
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
                    {status === 'Pending Verification' && (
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
    sourceFeedbackId,
    csrfToken,
    requiresPhotoCode,
    history,
}: {
    organizationId: number;
    issue: Issue;
    canAssign: boolean;
    sourceFeedbackId: number | null;
    csrfToken: string;
    requiresPhotoCode: boolean;
    history: Event[];
}) {
    const { errors } = usePage().props;
    return (
        <main className="max-w-3xl space-y-6 p-6">
            <Head title={`Operational issue #${issue.id}`} />
            <Link className="underline" href={index(organizationId)}>
                Operational issues
            </Link>
            <Heading
                title={`Issue #${issue.id}`}
                description={`${issue.site.code} · ${issue.site.name}`}
            />
            <p>
                {issue.category} · {issue.severity} severity · Reported by{' '}
                {issue.reporter.name}
            </p>
            {sourceFeedbackId && (
                <Link
                    className="underline"
                    href={feedback([organizationId, sourceFeedbackId])}
                >
                    View source feedback #{sourceFeedbackId}
                </Link>
            )}
            <p className="whitespace-pre-wrap">{issue.description}</p>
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
                        className="space-y-3 rounded-md border p-4"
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
                            <p>
                                {event.action === 'operational_issue.recorded'
                                    ? 'Issue recorded'
                                    : event.action ===
                                        'corrective_task.published'
                                      ? `Task #${event.details.task_id} published to ${event.details.customer_name}`
                                      : event.action ===
                                          'corrective_task.withdrawn'
                                        ? `Task #${event.details.task_id} withdrawn from ${event.details.customer_name}`
                                        : event.action ===
                                            'corrective_task.assigned'
                                          ? `Task #${event.details.task_id} assigned`
                                          : `Task #${event.details.task_id} · ${event.details.from} → ${event.details.to}`}
                            </p>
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
                                <form
                                    {...completionPhoto.form([
                                        organizationId,
                                        issue.id,
                                        event.photo_event_id,
                                    ])}
                                    className="grid max-w-sm gap-2"
                                >
                                    <input
                                        type="hidden"
                                        name="_token"
                                        value={csrfToken}
                                    />
                                    {requiresPhotoCode && (
                                        <>
                                            <Label htmlFor={`code-${event.id}`}>
                                                Authenticator code
                                            </Label>
                                            <input
                                                className="rounded-md border p-2"
                                                id={`code-${event.id}`}
                                                name="authenticator_code"
                                                type="text"
                                                inputMode="numeric"
                                                autoComplete="one-time-code"
                                                pattern="[0-9]{6}"
                                                maxLength={6}
                                                required
                                            />
                                            <InputError
                                                message={
                                                    errors[
                                                        `photo_code_${event.id}`
                                                    ]
                                                }
                                            />
                                        </>
                                    )}
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        className="w-fit"
                                    >
                                        Open completion photo
                                    </Button>
                                </form>
                            )}
                        </li>
                    ))}
                </ol>
            </section>
        </main>
    );
}
