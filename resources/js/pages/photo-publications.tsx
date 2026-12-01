import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import DirectoryTable from '@/components/directory-table';
import { Button } from '@/components/ui/button';
import { show } from '@/routes/issues';
import { update } from '@/routes/issues/photos';
import { index as taskPublications } from '@/routes/issues/tasks/publications';

export default function PhotoPublications({
    organizationId,
    issueId,
    eventId,
    taskId,
    customers,
}: {
    organizationId: number;
    issueId: number;
    eventId: number;
    taskId: number;
    customers: { id: number; name: string; publication: number | null }[];
}) {
    return (
        <main className="max-w-3xl space-y-6 p-6">
            <Head title="Publish completion photo" />
            <Link className="underline" href={show([organizationId, issueId])}>
                Back to issue history
            </Link>
            <Heading
                title={`Publish photo #${eventId}`}
                description={`Choose which customers with access to task #${taskId} can open this photo.`}
            />
            <DirectoryTable
                label="Photo publication"
                columns={['Customer', 'Visibility', 'Actions']}
                empty={
                    customers.length
                        ? undefined
                        : 'Publish the task to a customer before sharing its photo.'
                }
            >
                {customers.map((customer) => (
                    <tr key={customer.id}>
                        <td>{customer.name}</td>
                        <td>
                            {customer.publication ? 'Published' : 'Private'}
                        </td>
                        <td>
                            <Form
                                {...update.form([
                                    organizationId,
                                    issueId,
                                    eventId,
                                    customer.id,
                                ])}
                            >
                                {({ processing }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="published"
                                            value={
                                                customer.publication ? '0' : '1'
                                            }
                                        />
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            {customer.publication
                                                ? 'Withdraw photo'
                                                : 'Publish photo'}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
            <Link
                className="underline"
                href={taskPublications([organizationId, issueId, taskId])}
            >
                Manage task publication
            </Link>
        </main>
    );
}
