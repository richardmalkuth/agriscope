import { PageHeader, PageLayout } from '@/components/page-layout';
import DirectoryTable from '@/components/directory-table';
import { Head, Link } from '@inertiajs/react';
import { customer as guide } from '@/routes/help';
import Heading from '@/components/heading';
import { index as inspectionSummaries } from '@/routes/customer-inspection-summaries';
import { index as tasks } from '@/routes/portal-tasks';
import { index as feedback } from '@/routes/portal-feedback';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';

type Props = {
    helpContext: { organizationId: number; customerId: number } | null;
    inspectionContext: { organizationId: number; customerId: number } | null;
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
    inspectionContext,
    taskContext,
    helpContext,
}: Props) {
    return (
        <PageLayout>
            <Head title={customer} />
            <PageHeader title={customer} description={role} />
            {helpContext && (
                <Link
                    className="block underline"
                    href={guide([
                        helpContext.organizationId,
                        helpContext.customerId,
                    ])}
                >
                    Guide to delivery feedback and corrective tasks
                </Link>
            )}
            {(inspectionContext || taskContext || feedbackContext) && (
                <div className="flex flex-wrap gap-2">
                    {inspectionContext && (
                        <Button asChild variant="outline">
                            <Link
                                href={inspectionSummaries([
                                    inspectionContext.organizationId,
                                    inspectionContext.customerId,
                                ])}
                            >
                                Inspection summaries
                            </Link>
                        </Button>
                    )}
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
                </div>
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
        </PageLayout>
    );
}
