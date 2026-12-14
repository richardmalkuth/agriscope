import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    ClipboardCheck,
    Layers,
    MessageSquare,
    Sprout,
} from 'lucide-react';
import Heading from '@/components/heading';
import InspectionMetrics, {
    type Metrics,
} from '@/components/inspection-metrics';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index as requests } from '@/routes/access-requests';
import { show as showPortal } from '@/routes/customers/portal';
import { show as inspectionUpload } from '@/routes/inspection-upload';
import { index as operationalIssues } from '@/routes/issues';
import { index as taskRegister } from '@/routes/issues/tasks';
import { history as productionHistory } from '@/routes/production';
import { edit as security } from '@/routes/security';
import { index as feedbackInbox } from '@/routes/staff-feedback';

type Props = {
    inspectionMetrics: Metrics | null;
    canPreviewInspection: boolean;
    portalCustomers: { id: number; name: string }[];
    availableWorkflows: string[];
};

const workflows = {
    Production: {
        icon: Sprout,
        links: [
            { label: 'Weekly production history', route: productionHistory },
        ],
    },
    Inspection: {
        icon: ClipboardCheck,
        links: [
            { label: 'Operational issues', route: operationalIssues },
            { label: 'Corrective task register', route: taskRegister },
            {
                label: 'Upload inspections',
                route: inspectionUpload,
                requiresUploadPermission: true,
            },
        ],
    },
    'Customer Feedback': {
        icon: MessageSquare,
        links: [{ label: 'Customer feedback inbox', route: feedbackInbox }],
    },
};

export default function Dashboard({
    inspectionMetrics,
    canPreviewInspection,
    availableWorkflows,
    portalCustomers,
}: Props) {
    const { administration, organizationSwitcher } = usePage().props;
    const organization = organizationSwitcher.options.find(
        ({ id }) => id === organizationSwitcher.activeId,
    );

    return (
        <main className="mx-auto grid w-full max-w-6xl gap-7 p-4 sm:p-6 lg:p-8">
            <Head title="Dashboard" />
            <header className="border-b pb-5">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Dashboard
                    </h1>
                    {organization && (
                        <p className="text-sm text-muted-foreground">
                            {organization.name}
                        </p>
                    )}
                </div>
            </header>
            {administration.systemAccess === 'enroll' && (
                <Button asChild className="w-fit">
                    <Link href={security()}>
                        Set up two-factor authentication
                    </Link>
                </Button>
            )}
            {!organization && (
                <p className="rounded-xl border bg-muted/30 p-5 text-sm">
                    {organizationSwitcher.options.length
                        ? 'Select an organization in the sidebar to continue.'
                        : administration.systemAccess === 'ready'
                          ? 'No organizations have been created yet.'
                          : 'You have no organization memberships yet.'}
                </p>
            )}
            {organization && inspectionMetrics && (
                <InspectionMetrics
                    organizationId={organization.id}
                    data={inspectionMetrics}
                    onDashboard
                />
            )}
            {organization && portalCustomers.length > 0 && (
                <section className="grid gap-3">
                    <Heading variant="small" title="Customer portals" />
                    <ul className="grid gap-2 sm:grid-cols-2">
                        {portalCustomers.map((customer) => (
                            <li key={customer.id}>
                                <Link
                                    className="flex items-center justify-between gap-3 rounded-lg border p-4 text-sm font-medium hover:bg-accent"
                                    href={showPortal([
                                        organization.id,
                                        customer.id,
                                    ])}
                                >
                                    {customer.name}
                                    <ArrowRight className="size-4 shrink-0" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            {organization &&
                (availableWorkflows.length > 0 ||
                    portalCustomers.length === 0) && (
                    <section className="grid gap-3">
                        <Heading variant="small" title="Available workflows" />
                        {availableWorkflows.length ? (
                            <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                {availableWorkflows.map((name) => {
                                    const workflow =
                                        workflows[
                                            name as keyof typeof workflows
                                        ];
                                    const Icon = workflow?.icon ?? Layers;
                                    return (
                                        <li
                                            key={name}
                                            className="rounded-xl border bg-card p-4"
                                        >
                                            <h3 className="mb-3 flex items-center gap-2 text-sm font-semibold">
                                                <Icon className="size-5 text-emerald-700 dark:text-emerald-400" />
                                                {name}
                                            </h3>
                                            {workflow?.links
                                                .filter(
                                                    (link) =>
                                                        !(
                                                            'requiresUploadPermission' in
                                                            link
                                                        ) ||
                                                        canPreviewInspection,
                                                )
                                                .map((link) => (
                                                    <Link
                                                        key={link.label}
                                                        className="flex items-center justify-between gap-2 border-t py-2 text-sm hover:underline"
                                                        href={link.route(
                                                            organization.id,
                                                        )}
                                                    >
                                                        {link.label}
                                                        <ArrowRight className="size-4 text-muted-foreground" />
                                                    </Link>
                                                ))}
                                        </li>
                                    );
                                })}
                            </ul>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                No workflows are available for your account in{' '}
                                {organization.name}.
                            </p>
                        )}
                    </section>
                )}
            {administration.systemAccess !== 'ready' && (
                <footer className="border-t pt-4">
                    <Link
                        className="text-sm text-muted-foreground underline underline-offset-4 hover:text-foreground"
                        href={requests()}
                    >
                        Invitations and access changes
                    </Link>
                </footer>
            )}
        </main>
    );
}

Dashboard.layout = { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] };
