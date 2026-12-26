import { DemoGuide } from '@/components/demo-guide';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import Heading from '@/components/heading';
import {
    DefectTrend,
    FarmRanking,
    ProductionTrend,
    type DefectTrendSeries,
    type InspectionFarmRank,
} from '@/components/dashboard-performance';
import { PageHeader, PageLayout } from '@/components/page-layout';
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
import { report as inspectionReport } from '@/routes/inspection-upload';
import { show as productionReport } from '@/routes/production/report';
import { index as requests } from '@/routes/access-requests';
import { show as showPortal } from '@/routes/customers/portal';
import { edit as security } from '@/routes/security';

type Props = {
    inspectionMetrics:
        | (Metrics & {
              weeklyTrend: TrendWeek[];
              farmRankings: InspectionFarmRank[];
              defectTrend: DefectTrendSeries[];
          })
        | null;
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

    const farmName =
        inspectionMetrics?.farm === 'all'
            ? 'All farms'
            : (inspectionMetrics?.farms.find(
                  ({ code }) => code === inspectionMetrics.farm,
              )?.name ?? `Farm ${inspectionMetrics?.farm ?? ''}`);

    return (
        <PageLayout>
            <Head title="Dashboard" />
            <PageHeader title="Dashboard" description={organization?.name} />
            {organization && (
                <DemoGuide
                    key={organization.id}
                    organizationId={organization.id}
                />
            )}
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
            {organization && (productionSummary || inspectionSummary) && (
                <ProductionDashboardSummary
                    organizationId={organization.id}
                    production={productionSummary}
                    inspection={inspectionSummary}
                />
            )}
            {organization && inspectionMetrics && (
                <InspectionMetrics
                    organizationId={organization.id}
                    data={inspectionMetrics}
                    onDashboard
                />
            )}
            {organization && (productionSummary || inspectionMetrics) && (
                <div
                    className={`grid gap-5 ${productionSummary && inspectionMetrics ? 'xl:grid-cols-2' : ''}`}
                >
                    {productionSummary && (
                        <ProductionTrend
                            organizationId={organization.id}
                            weeks={productionSummary.weeklyTrend}
                        />
                    )}
                    {inspectionMetrics && (
                        <WeeklyInspectionTrend
                            organizationId={organization.id}
                            farmCode={inspectionMetrics.farm}
                            farmName={farmName}
                            weeks={inspectionMetrics.weeklyTrend}
                        />
                    )}
                </div>
            )}
            {organization && (productionSummary || inspectionMetrics) && (
                <div
                    className={`grid items-start gap-5 ${productionSummary && inspectionMetrics ? 'xl:grid-cols-2' : ''}`}
                >
                    {productionSummary && (
                        <FarmRanking
                            title="Production attainment rankings"
                            description={`${productionSummary.week} · Top 10 farms with complete quantities and a positive estimate`}
                            empty="No farms have complete totals for this week. Rankings need both estimates and actuals."
                            rows={productionSummary.farmRankings.map(
                                (farm) => ({
                                    id: farm.farmId,
                                    name: farm.name,
                                    code: farm.code,
                                    score: farm.attainment,
                                    detail: `${farm.producedBoxes.toLocaleString()} / ${farm.estimatedBoxes.toLocaleString()} boxes`,
                                    href: productionReport.url(
                                        organization.id,
                                        {
                                            query: {
                                                farm_id: farm.farmId,
                                                year: Number(
                                                    productionSummary.week.slice(
                                                        0,
                                                        4,
                                                    ),
                                                ),
                                                week: Number(
                                                    productionSummary.week.slice(
                                                        -2,
                                                    ),
                                                ),
                                            },
                                        },
                                    ),
                                }),
                            )}
                        />
                    )}
                    {inspectionMetrics && (
                        <FarmRanking
                            title="Inspection score rankings"
                            description={`${inspectionMetrics.week === 'all' ? 'All weeks' : inspectionMetrics.week} · Top 10 farms by average sampled-box score`}
                            empty="No confirmed inspections. Choose all farms or a previous week."
                            rows={inspectionMetrics.farmRankings.map(
                                (farm) => ({
                                    id: farm.farmId,
                                    name: farm.name,
                                    code: farm.code,
                                    score: farm.score,
                                    detail: `${farm.boxes.toLocaleString()} sampled boxes`,
                                    href: inspectionReport.url(
                                        organization.id,
                                        {
                                            query: {
                                                farm: farm.code,
                                                week: inspectionMetrics.week,
                                            },
                                        },
                                    ),
                                }),
                            )}
                        />
                    )}
                </div>
            )}
            {organization && inspectionMetrics && (
                <DefectTrend
                    weeks={inspectionMetrics.weeklyTrend}
                    defects={inspectionMetrics.defectTrend}
                    farmName={farmName}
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
        </PageLayout>
    );
}

Dashboard.layout = { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] };
