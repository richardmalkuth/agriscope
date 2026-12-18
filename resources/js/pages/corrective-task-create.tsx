import { Form, Head } from '@inertiajs/react';
import { PageContent, PageHeader, PageLayout } from '@/components/page-layout';
import { SearchableSelect } from '@/components/ui/searchable-select';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
        <PageLayout>
            <Head title="Assign corrective task" />
            <PageHeader
                title="Assign corrective task"
                description={`Issue #${issueId}`}
            />
            <PageContent>
                {assignees.length ? (
                    <Form
                        {...store.form([organizationId, issueId])}
                        className="grid max-w-2xl gap-3"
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
                                <SearchableSelect
                                    id="assignee_id"
                                    name="assignee_id"
                                    required
                                    placeholder="Select a staff member"
                                    options={assignees.map((record) => ({
                                        value: record.id,
                                        label: record.name,
                                    }))}
                                />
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
            </PageContent>
        </PageLayout>
    );
}
