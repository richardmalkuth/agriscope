import { Head, Link } from '@inertiajs/react';
import { customer as customerGuide, staff as guide } from '@/routes/help';
import Heading from '@/components/heading';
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
    helpSections?: { anchor: string; heading: string }[];
    records: DirectoryPage<FeedbackRow>;
}) {
    return (
        <main className="max-w-5xl space-y-6 p-6">
            <Head title="Delivery feedback" />
            <Heading
                title={
                    customer ? 'Delivery feedback' : 'Customer feedback inbox'
                }
                description={customer?.name}
            />
            {customer && canSubmit && (
                <Button asChild>
                    <Link href={create([organizationId, customer.id])}>
                        Submit delivery feedback
                    </Link>
                </Button>
            )}
            {customer && helpSections.length > 0 && (
                <nav aria-label="Help for this page">
                    <h2 className="font-semibold">Help for this page</h2>
                    <ul>
                        {helpSections.map((section) => (
                            <li key={section.anchor}>
                                <Link
                                    className="underline"
                                    href={customerGuide(
                                        [organizationId, customer.id],
                                        { query: { section: section.anchor } },
                                    )}
                                >
                                    {section.heading}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </nav>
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
        </main>
    );
}
