import { Link, router } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { dashboard } from '@/routes';
import { report as inspectionReport } from '@/routes/inspection-upload';

export type Metrics = {
    week: string;
    farm: string;
    weeks: string[];
    farms: { code: string; name: string }[];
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
                ? dashboard.url({ mergeQuery: { week, farm } })
                : inspectionReport.url(organizationId, options),
            { preserveScroll: true },
        );
    }
    const filters = [
        {
            label: 'Week',
            value: data.week,
            all: 'All weeks',
            searchable: data.weeks.length > 12,
            options: data.weeks.map((week) => ({ value: week, label: week })),
            onChange: (week: string) => filter(week, data.farm),
        },
        {
            label: 'Box farm code',
            value: data.farm,
            all: 'All farms',
            searchable: true,
            options: data.farms.map((farm) => ({
                value: farm.code,
                label: `${farm.code} · ${farm.name}`,
            })),
            onChange: (farm: string) => filter(data.week, farm),
        },
    ];
    return (
        <section className="rounded-xl border bg-card">
            <header className="flex flex-wrap items-end justify-between gap-4 border-b p-4 sm:p-5">
                <h2 className="text-lg font-semibold">Inspection results</h2>
                <div className="flex flex-wrap gap-3">
                    {filters.map((control) => (
                        <div key={control.label} className="grid gap-1">
                            <span className="text-xs font-medium text-muted-foreground">
                                {control.label}
                            </span>
                            {control.searchable ? (
                                <SearchableSelect
                                    label={control.label}
                                    value={control.value}
                                    onValueChange={control.onChange}
                                    options={[
                                        { value: 'all', label: control.all },
                                        ...control.options,
                                    ]}
                                />
                            ) : (
                                <Select
                                    value={control.value}
                                    onValueChange={control.onChange}
                                >
                                    <SelectTrigger
                                        aria-label={control.label}
                                        className="min-w-32"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            {control.all}
                                        </SelectItem>
                                        {control.options.map(
                                            ({ value, label }) => (
                                                <SelectItem
                                                    key={value}
                                                    value={value}
                                                >
                                                    {label}
                                                </SelectItem>
                                            ),
                                        )}
                                    </SelectContent>
                                </Select>
                            )}
                        </div>
                    ))}
                </div>
            </header>
            {data.score === null ? (
                <p className="p-5 text-sm text-muted-foreground">
                    No confirmed inspections for this selection. Try all farms
                    or choose a previous week.
                </p>
            ) : (
                <div className="grid sm:grid-cols-[minmax(12rem,1fr)_2fr]">
                    <div className="flex flex-col justify-center gap-2 bg-emerald-50 p-5 dark:bg-emerald-950/40">
                        <h3 className="text-sm font-medium">Overall score</h3>
                        <p className="text-4xl font-semibold tracking-tight text-emerald-800 tabular-nums dark:text-emerald-300">
                            {data.score}
                            <span className="text-2xl">%</span>
                        </p>
                    </div>
                    <div className="p-5">
                        <h3 className="mb-2 text-sm font-semibold">
                            Top 5 defects
                        </h3>
                        {data.defects.length ? (
                            <ol className="divide-y">
                                {data.defects.map((d) => (
                                    <li
                                        key={d.code}
                                        className="flex justify-between gap-4 py-1.5 text-sm"
                                    >
                                        <span>
                                            {d.name}{' '}
                                            <span className="text-muted-foreground">
                                                ({d.code})
                                            </span>
                                        </span>
                                        <strong className="tabular-nums">
                                            {d.total}{' '}
                                            <span className="sr-only">
                                                occurrences
                                            </span>
                                        </strong>
                                    </li>
                                ))}
                            </ol>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                No defects recorded.
                            </p>
                        )}
                    </div>
                </div>
            )}
            {onDashboard && (
                <div className="border-t px-5 py-3">
                    <Link
                        className="inline-flex items-center gap-2 text-sm font-medium hover:underline"
                        href={inspectionReport(organizationId, {
                            query: { week: data.week, farm: data.farm },
                        })}
                    >
                        View inspection report
                        <ArrowRight className="size-4" />
                    </Link>
                </div>
            )}
        </section>
    );
}
