import { SearchableSelect } from '@/components/ui/searchable-select';
import { Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    ClipboardList,
    ListTodo,
    type LucideIcon,
} from 'lucide-react';
import type {
    ProductionFarmRank,
    ProductionTrendWeek,
} from '@/components/dashboard-performance';
import { dashboard } from '@/routes';
import { index as issues } from '@/routes/issues';
import { index as tasks } from '@/routes/issues/tasks';
import { show as productionReport } from '@/routes/production/report';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export type ProductionSummary = {
    week: string;
    weeks: string[];
    estimatedBoxes: number | null;
    producedBoxes: number | null;
    variance: number | null;
    attainment: string | null;
    incomplete: boolean;
    weeklyTrend: ProductionTrendWeek[];
    farmRankings: ProductionFarmRank[];
};

export type InspectionSummary = {
    openIssues: number;
    openTasks: number;
};

export default function ProductionDashboardSummary({
    organizationId,
    production,
    inspection,
}: {
    organizationId: number;
    production: ProductionSummary | null;
    inspection: InspectionSummary | null;
}) {
    const attainmentNumber = production?.attainment?.endsWith('%')
        ? Number.parseFloat(production.attainment)
        : null;
    const attainmentWidth = Math.min(Math.max(attainmentNumber ?? 0, 0), 100);

    function selectWeek(week: string) {
        router.visit(dashboard.url({ mergeQuery: { production_week: week } }), {
            preserveScroll: true,
        });
    }

    return (
        <section
            className={`grid gap-4 ${production && inspection ? 'lg:grid-cols-3' : ''}`}
        >
            {production && (
                <article
                    className={`rounded-xl border bg-card ${
                        inspection ? 'lg:col-span-2' : ''
                    }`}
                >
                    <header className="flex flex-wrap items-end justify-between gap-4 border-b p-4 sm:p-5">
                        <div>
                            <h2 className="text-lg font-semibold">
                                Weekly production performance
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Banana boxes · Reporting week
                            </p>
                        </div>
                        <div className="grid gap-1">
                            <span className="text-xs font-medium text-muted-foreground">
                                Week
                            </span>
                            {production.weeks.length > 12 ? (
                                <SearchableSelect
                                    label="Production reporting week"
                                    value={production.week}
                                    onValueChange={selectWeek}
                                    options={production.weeks.map((value) => ({
                                        value,
                                        label: value,
                                    }))}
                                />
                            ) : (
                                <Select
                                    value={production.week}
                                    onValueChange={selectWeek}
                                >
                                    <SelectTrigger
                                        aria-label="Production reporting week"
                                        className="min-w-32"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {production.weeks.map((week) => (
                                            <SelectItem key={week} value={week}>
                                                {week}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}
                        </div>
                    </header>
                    <div className="grid gap-3 p-4 sm:grid-cols-3 sm:p-5">
                        <Metric
                            label="Estimated boxes"
                            value={production.estimatedBoxes}
                        />
                        <Metric
                            label="Produced boxes"
                            value={production.producedBoxes}
                        />
                        <Metric
                            label="Variance"
                            value={production.variance}
                            signed
                            tone={
                                production.variance === null
                                    ? 'muted'
                                    : production.variance >= 0
                                      ? 'positive'
                                      : 'negative'
                            }
                        />
                    </div>
                    <div className="px-4 pb-4 sm:px-5 sm:pb-5">
                        <div className="mb-2 flex items-center justify-between gap-3 text-sm">
                            <span className="font-medium">
                                Target attainment
                            </span>
                            <span className="font-semibold tabular-nums">
                                {production.attainment ??
                                    'No entries yet. Try a previous week.'}
                            </span>
                        </div>
                        <div
                            aria-label="Production target attainment"
                            aria-valuemax={100}
                            aria-valuemin={0}
                            aria-valuenow={attainmentWidth}
                            className="h-2.5 overflow-hidden rounded-full bg-muted"
                            role="progressbar"
                        >
                            <div
                                className="h-full rounded-full bg-emerald-600 transition-[width] dark:bg-emerald-400"
                                style={{ width: `${attainmentWidth}%` }}
                            />
                        </div>
                        {production.incomplete && (
                            <p className="mt-2 text-xs text-amber-700 dark:text-amber-300">
                                Some farm or product values are missing. Add
                                estimates and actuals before comparing the
                                totals.
                            </p>
                        )}
                        <div className="mt-4 border-t pt-3">
                            <Link
                                className="inline-flex items-center gap-2 text-sm font-medium hover:underline"
                                href={productionReport(organizationId, {
                                    query: {
                                        year: Number(
                                            production.week.slice(0, 4),
                                        ),
                                        week: Number(production.week.slice(-2)),
                                    },
                                })}
                            >
                                View Farm Production Report
                                <ArrowRight className="size-4" />
                            </Link>
                        </div>
                    </div>
                </article>
            )}
            {inspection && (
                <article className="rounded-xl border bg-card">
                    <header className="border-b p-4 sm:p-5">
                        <h2 className="text-lg font-semibold">Open work</h2>
                        <p className="text-sm text-muted-foreground">
                            All farms and reporting weeks
                        </p>
                    </header>
                    <div className="grid gap-3 p-4 sm:p-5">
                        <WorkLink
                            href={issues.url(organizationId)}
                            label="Open issues"
                            count={inspection.openIssues}
                            icon={ClipboardList}
                        />
                        <WorkLink
                            href={tasks.url(organizationId, {
                                query: { scope: 'open' },
                            })}
                            label="Open corrective tasks"
                            count={inspection.openTasks}
                            icon={ListTodo}
                        />
                    </div>
                </article>
            )}
        </section>
    );
}

function Metric({
    label,
    value,
    signed = false,
    tone = 'muted',
}: {
    label: string;
    value: number | null;
    signed?: boolean;
    tone?: 'muted' | 'positive' | 'negative';
}) {
    const displayValue =
        value === null
            ? '—'
            : `${signed && value > 0 ? '+' : ''}${value.toLocaleString()}`;

    return (
        <div className="rounded-lg border bg-background p-3.5">
            <p className="text-xs font-medium text-muted-foreground">{label}</p>
            <p
                className={`mt-1 text-2xl font-semibold tabular-nums ${
                    tone === 'positive'
                        ? 'text-emerald-700 dark:text-emerald-300'
                        : tone === 'negative'
                          ? 'text-destructive'
                          : ''
                }`}
            >
                {displayValue}
            </p>
        </div>
    );
}

function WorkLink({
    href,
    label,
    count,
    icon: Icon,
}: {
    href: string;
    label: string;
    count: number;
    icon: LucideIcon;
}) {
    return (
        <Link
            className="group flex items-center justify-between gap-3 rounded-lg border bg-background p-3.5 transition-colors hover:border-foreground/30 hover:bg-muted/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            href={href}
        >
            <span className="flex min-w-0 items-center gap-3">
                <span className="rounded-md bg-muted p-2 text-muted-foreground">
                    <Icon aria-hidden="true" className="size-4" />
                </span>
                <span className="text-sm font-medium">{label}</span>
            </span>
            <span className="flex items-center gap-2">
                <strong className="text-xl tabular-nums">
                    {count.toLocaleString()}
                </strong>
                <ArrowRight className="size-4 text-muted-foreground group-hover:text-foreground" />
            </span>
        </Link>
    );
}
