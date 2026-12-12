import InspectionMetrics, {
    type Metrics,
} from '@/components/inspection-metrics';
import { show as inspectionUpload } from '@/routes/inspection-upload';
import { Head, Link, usePage } from '@inertiajs/react';
import { ClipboardCheck, Layers, MessageSquare, Sprout } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Card, CardDescription } from '@/components/ui/card';
import { index as taskRegister } from '@/routes/issues/tasks';
import { index as operationalIssues } from '@/routes/issues';
import { index as feedbackInbox } from '@/routes/staff-feedback';
import { history as productionHistory } from '@/routes/production';
import { dashboard } from '@/routes';
import { index as requests } from '@/routes/access-requests';
import { edit as security } from '@/routes/security';

const workflowDetails: Record<
    string,
    { icon: LucideIcon; description: string }
> = {
    Production: {
        icon: Sprout,
        description:
            'Review weekly produced boxes by farm and product specification.',
    },
    Inspection: {
        icon: ClipboardCheck,
        description:
            'Record site issues, assign corrective tasks, and verify completed work.',
    },
    'Customer Feedback': {
        icon: MessageSquare,
        description: 'Review delivery feedback and reported issues.',
    },
};

import { show as showPortal } from '@/routes/customers/portal';

type Props = {
    inspectionMetrics: Metrics | null;
    canPreviewInspection: boolean;
    portalCustomers: { id: number; name: string }[];
    availableWorkflows: string[];
};

export default function Dashboard({
    inspectionMetrics,
    canPreviewInspection,
    availableWorkflows,
    portalCustomers,
}: Props) {
    const { systemAccess } = usePage().props.administration;
    const { options: organizations, activeId: activeOrganizationId } =
        usePage().props.organizationSwitcher;
    const activeOrganization = organizations.find(
        ({ id }) => id === activeOrganizationId,
    );

    return (
        <main className="space-y-4 p-6">
            <Head title="Dashboard" />
            {systemAccess === 'enroll' && (
                <Button asChild>
                    <Link href={security()}>
                        Set up two-factor authentication
                    </Link>
                </Button>
            )}
            {activeOrganization && inspectionMetrics && (
                <InspectionMetrics
                    organizationId={activeOrganization.id}
                    data={inspectionMetrics}
                    onDashboard
                />
            )}
            {organizations.length === 0 && (
                <p>
                    {systemAccess === 'ready'
                        ? 'No organizations have been created yet.'
                        : 'You have no organization memberships yet.'}
                </p>
            )}
            {organizations.length > 0 && !activeOrganizationId && (
                <p>Select an organization in the sidebar to continue.</p>
            )}
            <div className="flex flex-wrap gap-2">
                {systemAccess !== 'ready' && (
                    <Button asChild variant="outline">
                        <Link href={requests()}>
                            Invitations and access changes
                        </Link>
                    </Button>
                )}
            </div>
            {activeOrganization && portalCustomers.length > 0 && (
                <section className="space-y-2">
                    <Heading variant="small" title="Customer portals" />
                    <ul>
                        {portalCustomers.map((customer) => (
                            <li key={customer.id}>
                                <Link
                                    className="underline"
                                    href={showPortal([
                                        activeOrganization.id,
                                        customer.id,
                                    ])}
                                >
                                    {customer.name}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            {activeOrganization && (
                <section className="max-w-5xl space-y-3">
                    <Heading
                        variant="small"
                        title="Available workflows"
                        description={
                            availableWorkflows.length
                                ? activeOrganization.name
                                : undefined
                        }
                    />
                    {availableWorkflows.length ? (
                        <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {availableWorkflows.map((name) => {
                                const details = workflowDetails[name];
                                const Icon = details?.icon ?? Layers;
                                return (
                                    <li key={name}>
                                        <Card className="h-full gap-2 p-4">
                                            <h3 className="flex items-center gap-2 font-medium">
                                                <Icon
                                                    aria-hidden="true"
                                                    className="size-5 shrink-0 text-primary"
                                                />
                                                {name === 'Production' ? (
                                                    <Link
                                                        className="underline"
                                                        href={productionHistory(
                                                            activeOrganization.id,
                                                        )}
                                                    >
                                                        Weekly production
                                                        history
                                                    </Link>
                                                ) : name === 'Inspection' ? (
                                                    <Link
                                                        className="underline"
                                                        href={operationalIssues(
                                                            activeOrganization.id,
                                                        )}
                                                    >
                                                        Operational issues
                                                    </Link>
                                                ) : name ===
                                                  'Customer Feedback' ? (
                                                    <Link
                                                        href={feedbackInbox(
                                                            activeOrganization.id,
                                                        )}
                                                        className="underline"
                                                    >
                                                        Customer feedback inbox
                                                    </Link>
                                                ) : (
                                                    name
                                                )}
                                            </h3>
                                            {name === 'Inspection' && (
                                                <Link
                                                    className="text-sm underline"
                                                    href={taskRegister(
                                                        activeOrganization.id,
                                                    )}
                                                >
                                                    Corrective task register
                                                </Link>
                                            )}
                                            {name === 'Inspection' &&
                                                canPreviewInspection && (
                                                    <Link
                                                        className="text-sm underline"
                                                        href={inspectionUpload(
                                                            activeOrganization.id,
                                                        )}
                                                    >
                                                        Pre-departure inspection
                                                        upload
                                                    </Link>
                                                )}
                                            {details && (
                                                <CardDescription>
                                                    {details.description}
                                                </CardDescription>
                                            )}
                                        </Card>
                                    </li>
                                );
                            })}
                        </ul>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            No workflows are available for your account in{' '}
                            {activeOrganization.name}.
                        </p>
                    )}
                </section>
            )}
        </main>
    );
}

Dashboard.layout = { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] };
