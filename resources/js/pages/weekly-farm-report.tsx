import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { PageHeader, PageLayout } from '@/components/page-layout';
import { SearchableSelect } from '@/components/ui/searchable-select';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import DirectoryTable, {
    DirectoryPagination,
} from '@/components/directory-table';
import type { DirectoryPage } from '@/components/directory-table';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { productionReport } from '@/routes/help';
import { show, download } from '@/routes/production/report';
import { update } from '@/routes/production/report/quantity';
import type { CodedRecord } from '@/types';

type Batch = {
    uploaded: string;
    uploader: string;
    history: {
        previous_boxes: number;
        new_boxes: number;
        editor: string;
        created_at: string;
    }[];
    id: number;
    product: number;
    date: string;
    receipt: string;
    facility: string;
    customer: string;
    market: string;
    quantity: number;
};
type Report = {
    batches: Batch[];
    previousBatchPage: string | null;
    nextBatchPage: string | null;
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
        editable: boolean;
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
    weekCount: number;
    hasReportGuide: boolean;
    canExport: boolean;
    canEditQuantities: boolean;
    requiresCode: boolean;
    csrfToken: string;
};
function boxes(value: Quantity) {
    return value === null ? 'Unreported' : BigInt(value).toLocaleString();
}
function QuantityEditor({
    batch,
    organizationId,
    report,
    row,
}: {
    organizationId: number;
    report: Report;
    row: Report['rows'][number];
    batch?: Batch;
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    aria-label={`Edit ${batch ? 'batch' : 'estimate'} for ${row.brand}, ${row.pack}, grade ${row.grade}`}
                >
                    {batch ? 'Edit batch' : 'Edit estimate'}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {batch ? 'Edit batch' : 'Edit estimate'}
                    </DialogTitle>
                    <DialogDescription>
                        {report.farm.name} · {row.brand} · {row.pack} · Grade{' '}
                        {row.grade}
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...update.form(organizationId)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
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
                            <input
                                type="hidden"
                                name="product_id"
                                value={row.id}
                            />
                            <input
                                type="hidden"
                                name="grade"
                                value={row.grade}
                            />
                            <input
                                type="hidden"
                                name="before_estimate"
                                value={row.estimate ?? ''}
                            />
                            <input
                                type="hidden"
                                name="before_actual"
                                value={batch?.quantity ?? ''}
                            />
                            {batch && (
                                <>
                                    <input
                                        type="hidden"
                                        name="batch_item_id"
                                        value={batch.id}
                                    />
                                    <p>
                                        {batch.receipt} · {batch.customer} ·{' '}
                                        {batch.date}
                                    </p>
                                </>
                            )}
                            <p className="text-sm text-muted-foreground">
                                Leave a field blank to keep its saved value.
                                Enter 0 to record zero boxes.
                            </p>
                            {(
                                [
                                    [
                                        'estimate',
                                        'Estimated boxes',
                                        row.estimate,
                                    ],
                                    [
                                        'actual',
                                        'Actual boxes',
                                        batch?.quantity?.toString(),
                                    ],
                                ] as const
                            )
                                .filter(
                                    ([field]) =>
                                        field ===
                                        (batch ? 'actual' : 'estimate'),
                                )
                                .map(([field, label, saved]) => (
                                    <div key={field} className="grid gap-1.5">
                                        <Label htmlFor={`edit-${field}`}>
                                            {label}
                                        </Label>
                                        <p
                                            id={`saved-${field}`}
                                            className="text-sm text-muted-foreground"
                                        >
                                            Saved value: {boxes(saved ?? null)}
                                        </p>
                                        <Input
                                            id={`edit-${field}`}
                                            name={field}
                                            defaultValue={saved ?? ''}
                                            inputMode="numeric"
                                            pattern="[0-9]{1,15}"
                                            maxLength={15}
                                            aria-describedby={`saved-${field}`}
                                            disabled={processing}
                                        />
                                    </div>
                                ))}
                            {Object.entries(errors).map(([field, message]) => (
                                <InputError key={field} message={message} />
                            ))}
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {processing ? 'Saving…' : 'Save quantities'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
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
    weekCount,
    hasReportGuide,
    canExport,
    canEditQuantities,
    requiresCode,
    csrfToken,
}: Props) {
    const { errors } = usePage().props;
    const totals = comparison(totalBoxes, estimatedTotal, incomplete > 0);
    const selectClass = 'rounded-md border bg-background px-2 py-1.5';

    function updateFilters(changes: Partial<Props['filters']>) {
        router.visit(
            show(organization.id, { query: { ...filters, ...changes } }),
            {
                preserveScroll: true,
            },
        );
    }

    function changeYear(year: number) {
        if (year !== filters.year) {
            updateFilters({ year, quarter: null, period: null, week: null });
        }
    }

    function changeCalendar(
        field: (typeof calendarFilters)[number]['field'],
        value: number | null,
    ) {
        if (field === 'quarter') {
            updateFilters({ quarter: value, period: null, week: null });
        } else if (field === 'period') {
            updateFilters({
                period: value,
                week: null,
                quarter: value === null ? filters.quarter : null,
            });
        } else {
            updateFilters(
                value === null
                    ? { week: null }
                    : { week: value, period: null, quarter: null },
            );
        }
    }

    return (
        <PageLayout>
            <Head title="Farm Production Report" />
            <PageHeader
                title="Farm Production Report"
                actions={
                    canExport &&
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
                    ))
                }
            />
            {hasReportGuide && (
                <Link
                    className="text-sm underline"
                    href={productionReport(organization.id)}
                >
                    How to report production for one farm
                </Link>
            )}
            <div
                className="flex flex-wrap items-end gap-3"
                role="group"
                aria-label="Production report filters"
            >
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
                        onBlur={({ currentTarget }) => {
                            if (currentTarget.validity.valid) {
                                changeYear(currentTarget.valueAsNumber);
                            }
                        }}
                        onKeyDown={(event) => {
                            if (event.key === 'Enter') {
                                event.preventDefault();
                                event.currentTarget.blur();
                            }
                        }}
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
                            value={filters[field] ?? ''}
                            onChange={(event) =>
                                changeCalendar(
                                    field,
                                    Number(event.target.value) || null,
                                )
                            }
                        >
                            <option value="">All</option>
                            {Array.from(
                                {
                                    length:
                                        field === 'week' ? weekCount : limit,
                                },
                                (_, i) => (
                                    <option key={i + 1} value={i + 1}>
                                        {i + 1}
                                    </option>
                                ),
                            )}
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
                        value={filters.farm_id ?? ''}
                        onValueChange={(value) =>
                            updateFilters({
                                farm_id: Number(value) || null,
                            })
                        }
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
                <Link href={show(organization.id)} className="underline">
                    Reset
                </Link>
            </div>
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
                                : 'No production for this selection. Choose another week or clear the farm filter.'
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
                        columns={[
                            'Brand',
                            'Pack',
                            'Grade',
                            ...quantityHeaders,
                            ...(canEditQuantities ? ['Actions'] : []),
                        ]}
                        empty={
                            report.rows.length
                                ? undefined
                                : 'No production for this farm and week. Try another week or return to all farms.'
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
                                    {canEditQuantities && (
                                        <td>
                                            {row.editable && (
                                                <QuantityEditor
                                                    organizationId={
                                                        organization.id
                                                    }
                                                    report={report}
                                                    row={row}
                                                />
                                            )}
                                        </td>
                                    )}
                                </tr>
                            );
                        })}
                    </DirectoryTable>
                    {report.batches.length > 0 && (
                        <details
                            open={Boolean(report.previousBatchPage)}
                            className="group rounded-lg border p-4"
                        >
                            <summary className="cursor-pointer text-sm font-medium text-primary">
                                Delivery receipt history
                            </summary>
                            <div className="mt-4">
                                <DirectoryTable
                                    label="Delivery receipt lines"
                                    columns={[
                                        'Date',
                                        'Batch DR No.',
                                        'Facility',
                                        'Product',
                                        'Customer',
                                        'Market',
                                        'Boxes',
                                        'History',
                                        ...(canEditQuantities
                                            ? ['Actions']
                                            : []),
                                    ]}
                                >
                                    {report.batches.map((batch) => {
                                        const row = report.rows.find(
                                            (r) =>
                                                r.id === batch.product &&
                                                r.grade === 'A',
                                        );
                                        return (
                                            <tr key={batch.id}>
                                                <td>{batch.date}</td>
                                                <td>{batch.receipt}</td>
                                                <td>{batch.facility}</td>
                                                <td>
                                                    {row?.brand} · {row?.pack}
                                                </td>
                                                <td>{batch.customer}</td>
                                                <td>{batch.market}</td>
                                                <td className="tabular-nums">
                                                    {boxes(batch.quantity)}
                                                </td>
                                                <td>
                                                    <details>
                                                        <summary className="cursor-pointer whitespace-nowrap">
                                                            {batch.history
                                                                .length
                                                                ? batch.history
                                                                      .length ===
                                                                  1
                                                                    ? '1 edit'
                                                                    : batch
                                                                          .history
                                                                          .length +
                                                                      ' edits'
                                                                : 'Original'}
                                                        </summary>
                                                        <div className="min-w-48 space-y-2 py-2 text-xs">
                                                            <p>
                                                                Uploaded by{' '}
                                                                {batch.uploader}{' '}
                                                                ·{' '}
                                                                {batch.uploaded}{' '}
                                                                UTC
                                                            </p>
                                                            {batch.history.map(
                                                                (e, index) => (
                                                                    <p
                                                                        key={
                                                                            index
                                                                        }
                                                                    >
                                                                        {
                                                                            e.previous_boxes
                                                                        }{' '}
                                                                        →{' '}
                                                                        {
                                                                            e.new_boxes
                                                                        }{' '}
                                                                        boxes ·{' '}
                                                                        {
                                                                            e.editor
                                                                        }{' '}
                                                                        ·{' '}
                                                                        {
                                                                            e.created_at
                                                                        }{' '}
                                                                        UTC
                                                                    </p>
                                                                ),
                                                            )}
                                                        </div>
                                                    </details>
                                                </td>
                                                {canEditQuantities && (
                                                    <td>
                                                        {row?.editable && (
                                                            <QuantityEditor
                                                                organizationId={
                                                                    organization.id
                                                                }
                                                                report={report}
                                                                row={row}
                                                                batch={batch}
                                                            />
                                                        )}
                                                    </td>
                                                )}
                                            </tr>
                                        );
                                    })}
                                </DirectoryTable>
                                <DirectoryPagination
                                    prev_page_url={report.previousBatchPage}
                                    next_page_url={report.nextBatchPage}
                                />
                            </div>
                        </details>
                    )}
                </section>
            )}
        </PageLayout>
    );
}
