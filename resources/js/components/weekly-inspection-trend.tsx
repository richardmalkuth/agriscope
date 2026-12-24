import { DashboardPanel } from '@/components/dashboard-performance';
import WeeklyChart, { ChartKey } from '@/components/weekly-chart';
import { report } from '@/routes/inspection-upload';

export type TrendWeek = {
    week: string;
    score: number | null;
    boxes: number;
};

const scoreFormat = new Intl.NumberFormat(undefined, {
    maximumFractionDigits: 2,
});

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
        <DashboardPanel
            title="Weekly inspection trend"
            description={`${weeks[0]?.week} to ${weeks.at(-1)?.week} · ${farmName}`}
        >
            {!hasScores ? (
                <p className="p-5 text-sm text-muted-foreground">
                    No confirmed inspections in these eight weeks.
                </p>
            ) : (
                <WeeklyChart
                    ticks={['100%', '75%', '50%', '25%', '0%']}
                    labels={['Score', 'Boxes']}
                    legend={
                        <>
                            <ChartKey color="rounded-full bg-emerald-600 dark:bg-emerald-400">
                                Average inspection score
                            </ChartKey>
                            <span>Boxes sampled per week</span>
                            <span>— No inspection</span>
                        </>
                    }
                    overlay={
                        <svg
                            className="size-full overflow-visible text-emerald-600 dark:text-emerald-400"
                            viewBox="0 0 100 100"
                            preserveAspectRatio="none"
                            fill="none"
                            stroke="currentColor"
                            strokeWidth="2.5"
                        >
                            {weeks.map(({ week, score }, index) => {
                                const previous = weeks[index - 1]?.score;
                                if (score === null || previous == null)
                                    return null;
                                return (
                                    <line
                                        key={week}
                                        vectorEffect="non-scaling-stroke"
                                        x1={
                                            ((index - 0.5) * 100) / weeks.length
                                        }
                                        y1={100 - previous}
                                        x2={
                                            ((index + 0.5) * 100) / weeks.length
                                        }
                                        y2={100 - score}
                                    />
                                );
                            })}
                        </svg>
                    }
                    columns={weeks.map(({ week, score, boxes }) => {
                        const scoreLabel =
                            score === null
                                ? '—'
                                : `${scoreFormat.format(score)}%`;
                        const boxLabel = boxes.toLocaleString();
                        return {
                            week,
                            href:
                                score === null
                                    ? undefined
                                    : report.url(organizationId, {
                                          query: { farm: farmCode, week },
                                      }),
                            label:
                                score === null
                                    ? `${week}: no inspection`
                                    : `${week} inspection report, average score ${scoreLabel}, ${boxLabel} sampled ${boxes === 1 ? 'box' : 'boxes'}`,
                            values: [
                                scoreLabel,
                                score === null ? '—' : boxLabel,
                            ],
                            plot: score !== null && (
                                <span
                                    className="absolute left-1/2 size-3 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-card bg-emerald-600 shadow-sm dark:bg-emerald-400"
                                    style={{ top: `${100 - score}%` }}
                                />
                            ),
                        };
                    })}
                />
            )}
        </DashboardPanel>
    );
}
