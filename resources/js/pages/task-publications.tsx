import { Form, Head } from '@inertiajs/react';
import { PageHeader, PageLayout } from '@/components/page-layout';
import DirectoryTable from '@/components/directory-table';
import { Button } from '@/components/ui/button';
import { publish, withdraw } from '@/routes/issues/tasks/publications';
import type { PublishedTask } from '@/types/published-task';

export default function TaskPublications({
    organizationId,
    issueId,
    task,
    customers,
}: {
    organizationId: number;
    issueId: number;
    task: PublishedTask;
    customers: { id: number; name: string; publication: number | null }[];
}) {
    return (
        <PageLayout>
            <Head title="Customer publication" />
            <PageHeader
                title={`Publish task #${task.id}`}
                description="Choose which customers can see the following task details."
            />
            <div className="space-y-1 rounded-md border bg-card p-4">
                <p className="whitespace-pre-wrap">{task.required_action}</p>
                <p>
                    Due {task.due_date} · {task.status}
                </p>
            </div>
            <DirectoryTable
                label="Customer publication"
                columns={['Customer', 'Visibility', 'Actions']}
                empty={
                    customers.length
                        ? undefined
                        : 'Publish this Operational Site to a customer before sharing the task.'
                }
            >
                {customers.map((customer) => {
                    const ids: [number, number, number, number] = [
                        organizationId,
                        issueId,
                        task.id,
                        customer.id,
                    ];
                    return (
                        <tr key={customer.id}>
                            <td>{customer.name}</td>
                            <td>
                                {customer.publication ? 'Published' : 'Private'}
                            </td>
                            <td>
                                <Form
                                    {...(customer.publication
                                        ? withdraw.form(ids)
                                        : publish.form(ids))}
                                >
                                    {({ processing }) => (
                                        <Button
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            {customer.publication
                                                ? 'Withdraw'
                                                : 'Publish'}
                                        </Button>
                                    )}
                                </Form>
                            </td>
                        </tr>
                    );
                })}
            </DirectoryTable>
        </PageLayout>
    );
}
