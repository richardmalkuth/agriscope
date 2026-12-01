import DirectoryTable from '@/components/directory-table';
import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { index as tasks } from '@/routes/portal-tasks';
import { index as feedback } from '@/routes/portal-feedback';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';

type Props = {
    taskContext: { organizationId: number; customerId: number } | null;
    feedbackContext: { organizationId: number; customerId: number } | null;
    customer: string;
    role: string;
    sites: { id: number; name: string; code: string }[];
};

export default function CustomerPortal({
    customer,
    role,
    sites,
    feedbackContext,
    taskContext,
}: Props) {
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title={customer} />
            <Heading title={customer} description={role} />
            {taskContext && (
                <Button asChild variant="outline">
                    <Link
                        href={tasks([
                            taskContext.organizationId,
                            taskContext.customerId,
                        ])}
                    >
                        Corrective tasks
                    </Link>
                </Button>
            )}
            {feedbackContext && (
                <Button asChild variant="outline">
                    <Link
                        href={feedback([
                            feedbackContext.organizationId,
                            feedbackContext.customerId,
                        ])}
                    >
                        Delivery feedback
                    </Link>
                </Button>
            )}
            <section className="space-y-2">
                <Heading variant="small" title="Published Operational Sites" />
                <DirectoryTable
                    label="Published Operational Sites"
                    columns={['Site code', 'Operational Site']}
                    empty={
                        sites.length
                            ? undefined
                            : 'No sites are published within your access scope.'
                    }
                >
                    {sites.map((site) => (
                        <tr key={site.id}>
                            <td>{site.code}</td>
                            <td>{site.name}</td>
                        </tr>
                    ))}
                </DirectoryTable>
            </section>
            <Link href={dashboard()} className="underline">
                Back to dashboard
            </Link>
        </main>
    );
}
