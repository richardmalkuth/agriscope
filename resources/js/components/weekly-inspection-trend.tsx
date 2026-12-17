import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { cn } from '@/lib/utils';
import { report } from '@/routes/inspection-upload';

export type TrendWeek = {
    week: string;
    score: number | null;
    boxes: number;
};

const scoreFormat = new Intl.NumberFormat(undefined, {
    maximumFractionDigits: 2,
    minimumFractionDigits: 0,
});

const rowLayout =
    'grid grid-cols-[4.4rem_minmax(0,1fr)_5rem] items-center gap-x-3 rounded-md px-2 sm:grid-cols-[5rem_minmax(0,1fr)_4rem_6.5rem_1rem] sm:gap-x-4 sm:px-3';

export default function WeeklyInspectionTrend({
    organizationId,
    farmCode,
    farmName,
    weeks,
}: {
    organizationId: number;
    farmCode: string;
    farmName: string;
    weeks: TrendWeek[];
}) {
    const hasScores = weeks.some(({ score }) => score !== null);

    return (
        <section
            aria-labelledby="weekly-inspection-trend"
            className="rounded-xl border bg-card"
        >
            <header className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b p-4 sm:p-5">
                <div>
                    <h2
                        id="weekly-inspection-trend"
                        className="text-lg font-semibold"
                    >
                        Weekly inspection trend
                    </h2>
                    <p className="text-sm text-muted-foreground">{farmName}</p>
                </div>
                <span className="text-xs text-muted-foreground tabular-nums">
                    {weeks[0]?.week} to {weeks.at(-1)?.week}
                </span>
            </header>
            {!hasScores ? (
                <p className="p-5 text-sm text-muted-foreground">
                    No confirmed inspections in these eight weeks.
                </p>
            ) : (
                <div className="p-2 sm:p-3">
                    <div
                        aria-hidden="true"
                        className={cn(
                            rowLayout,
                            'py-1.5 text-xs text-muted-foreground',
                        )}
                    >
                        <span>Week</span>
                        <div className="flex justify-between tabular-nums">
                            <span>0%</span>
                            <span className="hidden sm:inline">50%</span>
                            <span>100%</span>
                        </div>
                        <span className="text-right">Avg. score</span>
                        <span className="hidden text-right sm:block">
                            Sampled boxes
                        </span>
                    </div>
                    <ol className="grid gap-0.5">
                        {weeks.map(({ week, score, boxes }) => {
                            const scoreLabel =
                                score === null
                                    ? 'No score'
                                    : `${scoreFormat.format(score)}%`;
                            const boxLabel = `${boxes.toLocaleString()} ${boxes === 1 ? 'box' : 'boxes'}`;
                            const content = (
                                <>
                                    <span className="text-sm font-medium tabular-nums">
                                        {week}
                                    </span>
                                    <span
                                        aria-hidden="true"
                                        className={cn(
                                            'h-2.5 overflow-hidden rounded-full',
                                            score === null
                                                ? 'border border-dashed border-border'
                                                : 'bg-muted',
                                        )}
                                    >
                                        {score !== null && (
                                            <span
                                                className="block h-full rounded-full bg-emerald-600 dark:bg-emerald-400"
                                                style={{ width: `${score}%` }}
                                            />
                                        )}
                                    </span>
                                    <span
                                        className={cn(
                                            'text-right text-xs font-semibold tabular-nums sm:text-sm',
                                            score === null &&
                                                'font-normal text-muted-foreground',
                                        )}
                                    >
                                        {scoreLabel}
                                        {score !== null && (
                                            <span className="block text-xs font-normal text-muted-foreground sm:hidden">
                                                {boxLabel}
                                            </span>
                                        )}
                                    </span>
                                    <span className="hidden text-right text-xs text-muted-foreground tabular-nums sm:block">
                                        {score === null ? '—' : boxLabel}
                                    </span>
                                </>
                            );

                            return (
                                <li key={week}>
                                    {score === null ? (
                                        <div
                                            className={cn(
                                                rowLayout,
                                                'min-h-10 py-1.5 text-muted-foreground',
                                            )}
                                        >
                                            {content}
                                        </div>
                                    ) : (
                                        <Link
                                            href={report(organizationId, {
                                                query: { farm: farmCode, week },
                                            })}
                                            aria-label={`${week} inspection report, average score ${scoreLabel}, ${boxLabel}`}
                                            className={cn(
                                                rowLayout,
                                                'group min-h-10 py-1.5 hover:bg-muted/50 focus-visible:outline-2 focus-visible:outline-ring',
                                            )}
                                        >
                                            {content}
                                            <ArrowUpRight
                                                aria-hidden="true"
                                                className="hidden size-4 text-muted-foreground group-hover:text-foreground sm:block"
                                            />
                                        </Link>
                                    )}
                                </li>
                            );
                        })}
                    </ol>
                </div>
            )}
        </section>
    );
}
