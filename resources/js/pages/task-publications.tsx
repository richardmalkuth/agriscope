import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import DirectoryTable from '@/components/directory-table';
import { Button } from '@/components/ui/button';
import { show } from '@/routes/issues';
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
        <main className="max-w-3xl space-y-6 p-6">
            <Head title="Customer publication" />
            <Link href={show([organizationId, issueId])} className="underline">
                Back to issue
            </Link>
            <Heading
                title={`Publish task #${task.id}`}
                description="Choose which customers can see the following task details."
            />
            <div className="space-y-1 rounded-md border p-4">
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
        </main>
    );
}
