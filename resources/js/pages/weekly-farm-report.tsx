import { Form, Head, Link, usePage } from '@inertiajs/react';
import { SearchableSelect } from '@/components/ui/searchable-select';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import DirectoryTable, {
    DirectoryPagination,
} from '@/components/directory-table';
import type { DirectoryPage } from '@/components/directory-table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { productionReport } from '@/routes/help';
import { show, download } from '@/routes/production/report';
import type { CodedRecord } from '@/types';

type Report = {
    farm: CodedRecord;
    year: number;
    week: number;
    start: string;
    end: string;
    rows: {
        brand: string;
        id: number;
        pack: string;
        grade: string;
        boxes: string | null;
        estimate: string | null;
    }[];
};
type Quantity = number | string | null;
type SummaryRow = {
    farm_id: number;
    farm: string;
    farm_code: string;
    iso_week?: number;
    boxes: Quantity;
    estimate: Quantity;
    incomplete: number | string;
};
type Props = {
    organization: { id: number; name: string };
    farms: CodedRecord[];
    report: Report | null;
    summary: DirectoryPage<SummaryRow> | null;
    totalBoxes: Quantity;
    estimatedTotal: Quantity;
    incomplete: number;
    filters: {
        year: number;
        week: number | null;
        period: number | null;
        quarter: number | null;
        farm_id: number | null;
    };
    hasReportGuide: boolean;
    canExport: boolean;
    requiresCode: boolean;
    csrfToken: string;
};
function boxes(value: Quantity) {
    return value === null ? 'Unreported' : BigInt(value).toLocaleString();
}
function comparison(actual: Quantity, estimate: Quantity, incomplete = false) {
    if (incomplete || actual === null || estimate === null) {
        return { variance: '—', attainment: 'Incomplete' };
    }
    const target = BigInt(estimate);
    const produced = BigInt(actual);
    const difference = produced - target;
    const variance = (difference > 0n ? '+' : '') + difference.toLocaleString();

    if (target === 0n) {
        return { variance, attainment: 'No positive target' };
    }

    const percent = ((Number(produced) / Number(target)) * 100).toLocaleString(
        undefined,
        { maximumFractionDigits: 1 },
    );
    return {
        variance,
        attainment: `${percent}% · ${produced >= target ? 'Met' : 'Below target'}`,
    };
}

const quantityHeaders = [
    'Estimated boxes',
    'Actual boxes',
    'Variance',
    'Target attainment',
];
const calendarFilters = [
    { field: 'quarter', label: 'Quarter', limit: 4 },
    { field: 'period', label: 'Period', limit: 13 },
    { field: 'week', label: 'Week', limit: 53 },
] as const;
export default function WeeklyFarmReport({
    organization,
    farms,
    report,
    summary,
    totalBoxes,
    estimatedTotal,
    incomplete,
    filters,
    hasReportGuide,
    canExport,
    requiresCode,
    csrfToken,
}: Props) {
    const { errors } = usePage().props;
    const totals = comparison(totalBoxes, estimatedTotal, incomplete > 0);
    const selectClass = 'rounded-md border bg-background px-2 py-1.5';

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <Head title="Farm Production Report" />
            <div className="flex flex-wrap items-start justify-between gap-3">
                <Heading title="Farm Production Report" />
                {canExport &&
                    (report ? (
                        <form
                            {...download.form(organization.id)}
                            className="flex flex-wrap items-end justify-end gap-3"
                        >
                            <input
                                type="hidden"
                                name="_token"
                                value={csrfToken}
                            />
                            <input
                                type="hidden"
                                name="farm_id"
                                value={report.farm.id}
                            />
                            <input
                                type="hidden"
                                name="year"
                                value={report.year}
                            />
                            <input
                                type="hidden"
                                name="week"
                                value={report.week}
                            />
                            {requiresCode && (
                                <div className="grid gap-1">
                                    <Label htmlFor="authenticator_code">
                                        Authenticator code for download
                                    </Label>
                                    <Input
                                        type="text"
                                        name="authenticator_code"
                                        id="authenticator_code"
                                        autoComplete="one-time-code"
                                        inputMode="numeric"
                                        pattern="[0-9]{6}"
                                        maxLength={6}
                                        required
                                        className="w-36"
                                    />
                                    <InputError
                                        message={errors.authenticator_code}
                                    />
                                </div>
                            )}
                            <Button type="submit" variant="outline">
                                Download CSV
                            </Button>
                        </form>
                    ) : (
                        <div className="grid justify-items-start gap-1 sm:justify-items-end">
                            <Button
                                type="button"
                                variant="outline"
                                disabled
                                aria-describedby="csv-selection"
                            >
                                Download CSV
                            </Button>
                            <p
                                id="csv-selection"
                                className="text-xs text-muted-foreground"
                            >
                                Select one farm and one week to download.
                            </p>
                        </div>
                    ))}
            </div>
            {hasReportGuide && (
                <Link
                    className="text-sm underline"
                    href={productionReport(organization.id)}
                >
                    How to report production for one farm
                </Link>
            )}
            <Form
                key={JSON.stringify([organization.id, filters])}
                {...show.form(organization.id)}
                className="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-4"
            >
                {({ errors, processing }) => (
                    <>
                        <div className="grid gap-1">
                            <Label htmlFor="year">Year</Label>
                            <Input
                                id="year"
                                name="year"
                                type="number"
                                min="1"
                                max="9999"
                                defaultValue={filters.year}
                                required
                                className="w-24"
                            />
                            <InputError message={errors.year} />
                        </div>
                        {calendarFilters.map(({ field, label, limit }) => (
                            <div key={field} className="grid gap-1">
                                <Label htmlFor={field}>{label}</Label>
                                <select
                                    className={selectClass}
                                    id={field}
                                    name={field}
                                    defaultValue={filters[field] ?? ''}
                                >
                                    <option value="">All</option>
                                    {Array.from({ length: limit }, (_, i) => (
                                        <option key={i + 1} value={i + 1}>
                                            {i + 1}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors[field]} />
                            </div>
                        ))}
                        <div className="grid gap-1">
                            <Label htmlFor="farm_id">Farm</Label>
                            <SearchableSelect
                                key={filters.farm_id ?? ''}
                                id="farm_id"
                                name="farm_id"
                                defaultValue={filters.farm_id ?? ''}
                                placeholder="All farms"
                                options={[
                                    { value: '', label: 'All farms' },
                                    ...farms.map((record) => ({
                                        value: record.id,
                                        label: `${record.code} · ${record.name}`,
                                    })),
                                ]}
                            />
                            <InputError message={errors.farm_id} />
                        </div>
                        <Button disabled={processing}>Apply filters</Button>
                        <Link
                            href={show(organization.id)}
                            className="underline"
                        >
                            Reset
                        </Link>
                    </>
                )}
            </Form>
            <dl className="grid gap-4 rounded-xl border bg-card p-4 sm:grid-cols-4">
                {[
                    ['Estimated boxes', boxes(estimatedTotal)],
                    ['Actual boxes', boxes(totalBoxes)],
                    ['Variance', totals.variance],
                    ['Target attainment', totals.attainment],
                ].map(([label, value]) => (
                    <div key={label}>
                        <dt className="text-sm text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="font-semibold tabular-nums">{value}</dd>
                    </div>
                ))}
            </dl>
            {summary && (
                <section className="space-y-4">
                    <DirectoryTable
                        label="Production summary"
                        columns={
                            filters.farm_id
                                ? [
                                      'Week',
                                      'Farm',
                                      ...quantityHeaders,
                                      'Actions',
                                  ]
                                : ['Farm', ...quantityHeaders, 'Actions']
                        }
                        empty={
                            summary.data.length
                                ? undefined
                                : 'No recorded production for these filters.'
                        }
                    >
                        {summary.data.map((row) => {
                            const week = row.iso_week ?? filters.week;
                            const result = comparison(
                                row.boxes,
                                row.estimate,
                                Number(row.incomplete) > 0,
                            );

                            return (
                                <tr key={`${row.farm_id}:${week ?? 'all'}`}>
                                    {filters.farm_id && <td>{week}</td>}
                                    <td>
                                        {row.farm_code} · {row.farm}
                                    </td>
                                    <td className="tabular-nums">
                                        {boxes(row.estimate)}
                                    </td>
                                    <td className="tabular-nums">
                                        {boxes(row.boxes)}
                                    </td>
                                    <td className="tabular-nums">
                                        {result.variance}
                                    </td>
                                    <td className="tabular-nums">
                                        {result.attainment}
                                    </td>
                                    <td>
                                        <Link
                                            className="underline"
                                            href={show(organization.id, {
                                                query: {
                                                    ...filters,
                                                    farm_id: row.farm_id,
                                                    week,
                                                },
                                            })}
                                        >
                                            {week
                                                ? 'View details'
                                                : 'View weeks'}
                                        </Link>
                                    </td>
                                </tr>
                            );
                        })}
                    </DirectoryTable>
                    <DirectoryPagination {...summary} />
                </section>
            )}
            {report && (
                <section className="space-y-4">
                    <Heading
                        variant="small"
                        title={report.farm.code + ' · ' + report.farm.name}
                        description={`${report.year}-W${String(report.week).padStart(2, '0')} · ${report.start} through ${report.end}`}
                    />
                    <DirectoryTable
                        label="Weekly farm production"
                        columns={['Brand', 'Pack', 'Grade', ...quantityHeaders]}
                        empty={
                            report.rows.length
                                ? undefined
                                : 'No production recorded for this farm and week.'
                        }
                    >
                        {report.rows.map((row) => {
                            const result = comparison(row.boxes, row.estimate);
                            return (
                                <tr key={JSON.stringify([row.id, row.grade])}>
                                    <td>{row.brand}</td>
                                    <td>{row.pack}</td>
                                    <td>{row.grade}</td>
                                    <td className="tabular-nums">
                                        {boxes(row.estimate)}
                                    </td>
                                    <td className="tabular-nums">
                                        {boxes(row.boxes)}
                                    </td>
                                    <td className="tabular-nums">
                                        {result.variance}
                                    </td>
                                    <td className="tabular-nums">
                                        {result.attainment}
                                    </td>
                                </tr>
                            );
                        })}
                    </DirectoryTable>
                </section>
            )}
        </main>
    );
}
