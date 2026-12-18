import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import Heading from '@/components/heading';
import InspectionFollowUp, {
    type FollowUp,
} from '@/components/inspection-follow-up';
import InspectionMetrics, {
    type Metrics,
} from '@/components/inspection-metrics';
import ProductionDashboardSummary, {
    type InspectionSummary,
    type ProductionSummary,
} from '@/components/production-dashboard-summary';
import { Button } from '@/components/ui/button';
import WeeklyInspectionTrend, {
    type TrendWeek,
} from '@/components/weekly-inspection-trend';
import { dashboard } from '@/routes';
import { index as requests } from '@/routes/access-requests';
import { show as showPortal } from '@/routes/customers/portal';
import { edit as security } from '@/routes/security';

type Props = {
    inspectionMetrics: (Metrics & { weeklyTrend: TrendWeek[] }) | null;
    inspectionFollowUp: FollowUp | null;
    productionSummary: ProductionSummary | null;
    inspectionSummary: InspectionSummary | null;
    portalCustomers: { id: number; name: string }[];
};

export default function Dashboard({
    inspectionMetrics,
    inspectionFollowUp,
    productionSummary,
    inspectionSummary,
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
                <>
                    <InspectionMetrics
                        organizationId={organization.id}
                        data={inspectionMetrics}
                        onDashboard
                    />
                    <WeeklyInspectionTrend
                        organizationId={organization.id}
                        farmCode={inspectionMetrics.farm}
                        farmName={
                            inspectionMetrics.farms.find(
                                ({ code }) => code === inspectionMetrics.farm,
                            )?.name ??
                            (inspectionMetrics.farm === 'all'
                                ? 'All farms'
                                : `Farm ${inspectionMetrics.farm}`)
                        }
                        weeks={inspectionMetrics.weeklyTrend}
                    />
                </>
            )}
            {organization && (productionSummary || inspectionSummary) && (
                <ProductionDashboardSummary
                    organizationId={organization.id}
                    production={productionSummary}
                    inspection={inspectionSummary}
                />
            )}
            {organization && inspectionFollowUp && (
                <InspectionFollowUp
                    organizationId={organization.id}
                    data={inspectionFollowUp}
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
            {administration.systemAccess !== 'ready' &&
                administration.canManageOwnAccess && (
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
