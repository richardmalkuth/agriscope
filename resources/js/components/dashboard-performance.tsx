import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import type { ReactNode } from 'react';
import WeeklyChart, { ChartKey } from '@/components/weekly-chart';
import type { TrendWeek } from '@/components/weekly-inspection-trend';
import { cn } from '@/lib/utils';
import { show as productionReport } from '@/routes/production/report';

export type ProductionTrendWeek = {
    week: string;
    estimatedBoxes: number | null;
    producedBoxes: number | null;
    incomplete: boolean;
};

export type ProductionFarmRank = {
    farmId: number;
    name: string;
    code: string;
    estimatedBoxes: number;
    producedBoxes: number;
    attainment: number;
};

export type InspectionFarmRank = {
    farmId: number;
    code: string;
    name: string;
    score: number;
    boxes: number;
};

export type DefectTrendSeries = {
    code: string;
    name: string;
    counts: number[];
};

export function DashboardPanel({
    title,
    description,
    children,
}: {
    title: string;
    description: string;
    children: ReactNode;
}) {
    return (
        <section className="min-w-0 rounded-xl border bg-card">
            <header className="border-b p-4 sm:p-5">
                <h2 className="text-lg font-semibold">{title}</h2>
                <p className="text-sm text-muted-foreground">{description}</p>
            </header>
            {children}
        </section>
    );
}

export function ProductionTrend({
    organizationId,
    weeks,
}: {
    organizationId: number;
    weeks: ProductionTrendWeek[];
}) {
    const max = Math.max(
        1,
        ...weeks.flatMap(({ estimatedBoxes, producedBoxes }) => [
            estimatedBoxes ?? 0,
            producedBoxes ?? 0,
        ]),
    );
    const step = 10 ** Math.max(0, Math.floor(Math.log10(max / 4)));
    const ceiling = Math.ceil(max / (4 * step)) * 4 * step;
    const hasData = weeks.some(
        ({ estimatedBoxes, producedBoxes }) =>
            estimatedBoxes !== null || producedBoxes !== null,
    );
    const estimateColor = 'bg-slate-400 dark:bg-slate-500';
    const actualColor = 'bg-emerald-600 dark:bg-emerald-400';

    return (
        <DashboardPanel
            title="Weekly estimated vs actual production"
            description={`${weeks[0]?.week} to ${weeks.at(-1)?.week} · Banana boxes`}
        >
            {!hasData ? (
                <p className="p-5 text-sm text-muted-foreground">
                    No production quantities recorded in these eight weeks.
                </p>
            ) : (
                <WeeklyChart
                    ticks={[4, 3, 2, 1, 0].map((tick) =>
                        ((ceiling * tick) / 4).toLocaleString(),
                    )}
                    labels={['Est.', 'Actual']}
                    legend={
                        <>
                            <ChartKey color={estimateColor}>Estimated</ChartKey>
                            <ChartKey color={actualColor}>Actual</ChartKey>
                            <span>— No recorded value</span>
                            {weeks.some(({ incomplete }) => incomplete) && (
                                <span className="text-amber-700 dark:text-amber-300">
                                    * Partial data
                                </span>
                            )}
                        </>
                    }
                    columns={weeks.map(
                        ({
                            week,
                            estimatedBoxes,
                            producedBoxes,
                            incomplete,
                        }) => ({
                            week,
                            href: productionReport.url(organizationId, {
                                query: {
                                    year: Number(week.slice(0, 4)),
                                    week: Number(week.slice(-2)),
                                },
                            }),
                            label: `${week} production report, estimated ${estimatedBoxes ?? 'unrecorded'}, actual ${producedBoxes ?? 'unrecorded'}${incomplete ? ', incomplete' : ''}`,
                            incomplete,
                            values: [
                                estimatedBoxes?.toLocaleString() ?? '—',
                                producedBoxes?.toLocaleString() ?? '—',
                            ],
                            plot: (
                                <div className="flex h-full items-end justify-center gap-1">
                                    <ProductionBar
                                        value={estimatedBoxes}
                                        ceiling={ceiling}
                                        color={estimateColor}
                                    />
                                    <ProductionBar
                                        value={producedBoxes}
                                        ceiling={ceiling}
                                        color={actualColor}
                                    />
                                </div>
                            ),
                        }),
                    )}
                />
            )}
        </DashboardPanel>
    );
}

function ProductionBar({
    value,
    ceiling,
    color,
}: {
    value: number | null;
    ceiling: number;
    color: string;
}) {
    return (
        <span
            className={cn(
                'w-1/3 max-w-6 rounded-t-sm',
                value !== null && color,
                value === 0 && 'h-0.5',
                value !== null && value > 0 && 'min-h-px',
            )}
            style={
                value ? { height: `${(value / ceiling) * 100}%` } : undefined
            }
        />
    );
}

export function FarmRanking({
    title,
    description,
    rows,
    empty,
}: {
    title: string;
    description: string;
    rows: {
        id: number;
        name: string;
        code: string;
        score: number;
        detail: string;
        href: string;
    }[];
    empty: string;
}) {
    return (
        <DashboardPanel title={title} description={description}>
            {rows.length === 0 ? (
                <p className="p-5 text-sm text-muted-foreground">{empty}</p>
            ) : (
                <ol className="divide-y px-4 sm:px-5">
                    {rows.map((row, index) => (
                        <li key={row.id}>
                            <Link
                                href={row.href}
                                className="group flex items-center gap-3 py-3 hover:bg-muted/40 focus-visible:outline-2 focus-visible:outline-ring"
                            >
                                <span className="flex size-7 shrink-0 items-center justify-center rounded-md bg-muted text-xs font-semibold tabular-nums">
                                    {index + 1}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <p
                                        className="truncate text-sm font-medium"
                                        title={`${row.code} · ${row.name}`}
                                    >
                                        {row.code} · {row.name}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {row.detail}
                                    </p>
                                </div>
                                <span className="shrink-0 text-sm font-semibold text-emerald-700 tabular-nums dark:text-emerald-300">
                                    {row.score.toLocaleString(undefined, {
                                        maximumFractionDigits: 2,
                                    })}
                                    %
                                </span>
                                <ArrowUpRight
                                    aria-hidden="true"
                                    className="size-4 shrink-0 text-muted-foreground group-hover:text-foreground"
                                />
                            </Link>
                        </li>
                    ))}
                </ol>
            )}
        </DashboardPanel>
    );
}

export function DefectTrend({
    weeks,
    defects,
    farmName,
}: {
    weeks: TrendWeek[];
    defects: DefectTrendSeries[];
    farmName: string;
}) {
    const max = Math.max(1, ...defects.flatMap(({ counts }) => counts));

    return (
        <DashboardPanel
            title="Weekly defect trends"
            description={`${farmName} · ${weeks[0]?.week} to ${weeks.at(-1)?.week} · Top five defects by recorded occurrences`}
        >
            {!defects.length ? (
                <p className="p-5 text-sm text-muted-foreground">
                    No defect occurrences recorded in these eight weeks.
                </p>
            ) : (
                <div className="p-4 sm:p-5">
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[44rem] text-left text-sm">
                            <thead>
                                <tr className="border-b text-xs text-muted-foreground">
                                    <th
                                        scope="col"
                                        className="sticky left-0 z-10 bg-card pr-3 pb-3 font-medium"
                                    >
                                        Defect
                                    </th>
                                    {weeks.map(({ week, boxes }) => (
                                        <th
                                            key={week}
                                            scope="col"
                                            className="px-1 pb-3 text-center font-medium tabular-nums"
                                        >
                                            {week}
                                            <span className="block font-normal">
                                                {boxes.toLocaleString()} boxes
                                            </span>
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {defects.map(({ code, name, counts }) => (
                                    <tr key={code}>
                                        <th
                                            scope="row"
                                            className="sticky left-0 z-10 max-w-36 bg-card py-3 pr-3 font-medium"
                                        >
                                            <span className="block">
                                                {name}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {code}
                                            </span>
                                        </th>
                                        {weeks.map(({ week, boxes }, index) => {
                                            const count = counts[index] ?? 0;
                                            return (
                                                <td
                                                    key={week}
                                                    className="px-1 py-2 text-center tabular-nums"
                                                >
                                                    <span
                                                        className={cn(
                                                            'block rounded-md px-1 py-2',
                                                            boxes === 0
                                                                ? 'text-muted-foreground'
                                                                : count > 0
                                                                  ? 'bg-amber-500/20 text-amber-950 dark:text-amber-100'
                                                                  : 'bg-muted/50',
                                                        )}
                                                        style={
                                                            count > 0 &&
                                                            boxes > 0
                                                                ? {
                                                                      backgroundColor: `rgb(245 158 11 / ${0.14 + (count / max) * 0.42})`,
                                                                  }
                                                                : undefined
                                                        }
                                                    >
                                                        {boxes === 0
                                                            ? '—'
                                                            : count.toLocaleString()}
                                                    </span>
                                                </td>
                                            );
                                        })}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <p className="mt-3 text-xs text-muted-foreground">
                        Each cell counts recorded occurrences. Darker cells
                        indicate higher counts. A dash means no boxes were
                        sampled.
                    </p>
                </div>
            )}
        </DashboardPanel>
    );
}
