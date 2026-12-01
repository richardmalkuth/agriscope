import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { show } from '@/routes/issues';
import { store } from '@/routes/issues/tasks';

export default function CorrectiveTaskCreate({
    organizationId,
    issueId,
    assignees,
}: {
    organizationId: number;
    issueId: number;
    assignees: { id: number; name: string }[];
}) {
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title="Assign corrective task" />
            <Heading
                title="Assign corrective task"
                description={`Issue #${issueId}`}
            />
            {assignees.length ? (
                <Form
                    {...store.form([organizationId, issueId])}
                    className="grid gap-3"
                >
                    {({ errors, processing }) => (
                        <>
                            <Label htmlFor="required_action">
                                Required action
                            </Label>
                            <textarea
                                name="required_action"
                                id="required_action"
                                className="rounded-md border p-2"
                                rows={4}
                                maxLength={4000}
                                required
                            />
                            <InputError message={errors.required_action} />
                            <Label htmlFor="assignee_id">Assignee</Label>
                            <select
                                name="assignee_id"
                                id="assignee_id"
                                required
                                defaultValue=""
                                className="rounded-md border bg-background p-2"
                            >
                                <option disabled value="">
                                    Select a staff member
                                </option>
                                {assignees.map((user) => (
                                    <option key={user.id} value={user.id}>
                                        {user.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.assignee_id} />
                            <Label htmlFor="due_date">Due date</Label>
                            <Input
                                type="date"
                                id="due_date"
                                name="due_date"
                                required
                            />
                            <InputError message={errors.due_date} />
                            <Button className="w-fit" disabled={processing}>
                                Assign task
                            </Button>
                        </>
                    )}
                </Form>
            ) : (
                <p>
                    No verified staff with task access are available for
                    assignment.
                </p>
            )}
            <Link className="underline" href={show([organizationId, issueId])}>
                Back to issue
            </Link>
        </main>
    );
}
