import { Head, Link } from '@inertiajs/react';
import { PageHeader, PageLayout } from '@/components/page-layout';
import { staff as guide } from '@/routes/help';
import PageHelp, { type HelpLink } from '@/components/page-help';
import { Button } from '@/components/ui/button';
import DirectoryTable, {
    DirectoryPagination,
} from '@/components/directory-table';
import type { DirectoryPage } from '@/components/directory-table';
import { create, show as portalShow } from '@/routes/portal-feedback';
import { show as staffShow } from '@/routes/staff-feedback';
import type { FeedbackCustomer, FeedbackRow } from '@/types/feedback';
export default function FeedbackIndex({
    organizationId,
    customer,
    canSubmit,
    records,
    hasStaffGuide,
    helpSections = [],
}: {
    organizationId: number;
    customer: FeedbackCustomer | null;
    canSubmit: boolean;
    hasStaffGuide?: boolean;
    helpSections?: HelpLink[];
    records: DirectoryPage<FeedbackRow>;
}) {
    return (
        <PageLayout>
            <Head title="Delivery feedback" />
            <PageHeader
                title={
                    customer ? 'Delivery feedback' : 'Customer feedback inbox'
                }
                description={customer?.name}
                actions={
                    customer &&
                    canSubmit && (
                        <Button asChild>
                            <Link href={create([organizationId, customer.id])}>
                                Submit delivery feedback
                            </Link>
                        </Button>
                    )
                }
            />
            {customer && (
                <PageHelp
                    sections={helpSections}
                    organizationId={organizationId}
                    customerId={customer.id}
                />
            )}
            {hasStaffGuide && (
                <Link className="block underline" href={guide(organizationId)}>
                    Guide to feedback and corrective actions
                </Link>
            )}
            <DirectoryTable
                label="Delivery feedback"
                columns={[
                    'Feedback',
                    'Submitted',
                    ...(!customer ? ['Customer'] : []),
                    'Operational Site',
                    'Status',
                    'Actions',
                ]}
                empty={
                    records.data.length
                        ? undefined
                        : 'No delivery feedback yet.'
                }
            >
                {records.data.map((row) => (
                    <tr key={row.id}>
                        <td>#{row.id}</td>
                        <td>{new Date(row.created_at).toLocaleDateString()}</td>
                        {!customer && <td>{row.customer.name}</td>}
                        <td>
                            {row.site.code} · {row.site.name}
                        </td>
                        <td>
                            {row.responded_at
                                ? 'Responded'
                                : 'Awaiting response'}
                        </td>
                        <td>
                            <Link
                                aria-label={`View feedback ${row.id}`}
                                className="underline"
                                href={
                                    customer
                                        ? portalShow([
                                              organizationId,
                                              customer.id,
                                              row.id,
                                          ])
                                        : staffShow([organizationId, row.id])
                                }
                            >
                                View
                            </Link>
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
            <DirectoryPagination {...records} />
        </PageLayout>
    );
}
