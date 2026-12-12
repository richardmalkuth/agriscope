import { Link, router } from '@inertiajs/react';
import { dashboard } from '@/routes';
import { report as inspectionReport } from '@/routes/inspection-upload';

export type Metrics = {
    week: string;
    farm: string;
    weeks: string[];
    farms: string[];
    score: number | null;
    defects: { code: string; name: string; total: number }[];
};
export default function InspectionMetrics({
    data,
    organizationId,
    onDashboard = false,
}: {
    data: Metrics;
    organizationId: number;
    onDashboard?: boolean;
}) {
    function filter(week: string, farm: string) {
        const options = { query: { week, farm } };
        router.visit(
            onDashboard
                ? dashboard.url(options)
                : inspectionReport.url(organizationId, options),
            { preserveScroll: true },
        );
    }
    return (
        <section className="space-y-3">
            <h2 className="text-lg font-semibold">Inspection results</h2>
            <div className="flex flex-wrap gap-4">
                <label>
                    ISO week{' '}
                    <select
                        value={data.week}
                        onChange={(e) => filter(e.target.value, data.farm)}
                    >
                        <option value="all">All weeks</option>
                        {data.weeks.map((w) => (
                            <option key={w}>{w}</option>
                        ))}
                    </select>
                </label>
                <label>
                    Box farm code{' '}
                    <select
                        value={data.farm}
                        onChange={(e) => filter(data.week, e.target.value)}
                    >
                        <option value="all">All farms</option>
                        {data.farms.map((f) => (
                            <option key={f}>{f}</option>
                        ))}
                    </select>
                </label>
            </div>
            {data.score === null ? (
                <p>No confirmed inspections for this selection.</p>
            ) : (
                <>
                    <p>
                        Overall inspection score <strong>{data.score}%</strong>
                    </p>
                    <h3>Top 5 defects</h3>
                    {data.defects.length ? (
                        <ol>
                            {data.defects.map((d) => (
                                <li key={d.code}>
                                    {d.name} ({d.code}) · {d.total}
                                </li>
                            ))}
                        </ol>
                    ) : (
                        <p>No defects recorded.</p>
                    )}
                </>
            )}
            {onDashboard && (
                <Link
                    className="underline"
                    href={inspectionReport(organizationId, {
                        query: { week: data.week, farm: data.farm },
                    })}
                >
                    View inspection report
                </Link>
            )}
        </section>
    );
}
