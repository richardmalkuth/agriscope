import WorkbookDownload from '@/components/workbook-download';
import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { PageContent, PageHeader, PageLayout } from '@/components/page-layout';
import DirectoryTable from '@/components/directory-table';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { SearchableSelect } from '@/components/ui/searchable-select';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { confirm, download, preview, show } from '@/routes/production/upload';

type Change = {
    id: number;
    customerId?: number;
    productId?: number;
    specification: string;
    grade: string;
    before: string | null;
    after: string;
};

type Draft = {
    token: string;
    week: string;
    groups: {
        farmId: number;
        farm: string;
        receipt?: string;
        date?: string;
        facility?: string;
        changes: Change[];
    }[];
};

export default function WeeklyProductionImport({
    organizationId,
    kind,
    weeks,
    selectedWeek,
    canDownloadSample,
    hasDailyDemoUploadLimit,
    downloadError,
    draft,
}: {
    organizationId: number;
    kind: 'actual' | 'estimate';
    weeks: string[];
    selectedWeek: string | null;
    canDownloadSample: boolean;
    hasDailyDemoUploadLimit: boolean;
    downloadError: string | null;
    draft: Draft | null;
}) {
    const lines = draft?.groups.flatMap((group) => group.changes) ?? [];
    const estimate = kind === 'estimate';
    const title = estimate
        ? 'Weekly Estimate Production Import'
        : 'Weekly Actual Production Import';
    const routeParameters = { organizationId, kind };
    const [chosenWeek, setWeek] = useState(selectedWeek ?? weeks[0]);
    const week = weeks.includes(chosenWeek) ? chosenWeek : weeks[0];

    return (
        <PageLayout>
            <Head title={title} />
            <PageHeader title={title} />
            {draft ? (
                <section className="grid gap-4">
                    <Heading variant="small" title={`Review ${draft.week}`} />
                    <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                        {Object.entries({
                            Farms: new Set(draft.groups.map((g) => g.farmId))
                                .size,
                            ...(!estimate
                                ? {
                                      Receipts: draft.groups.length,
                                      Customers: new Set(
                                          lines.map((l) => l.customerId),
                                      ).size,
                                  }
                                : {}),
                            Specifications: new Set(
                                lines.map((l) => l.productId ?? l.id),
                            ).size,
                            [estimate ? 'Proposed boxes' : 'Added boxes']: lines
                                .reduce(
                                    (sum, line) => sum + BigInt(line.after),
                                    BigInt(0),
                                )
                                .toLocaleString(),
                        }).map(([label, value]) => (
                            <div key={label} className="rounded-lg border p-3">
                                <dt className="text-xs text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="text-xl font-semibold tabular-nums">
                                    {value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <DirectoryTable
                        label="Proposed production changes"
                        columns={[
                            'Farm',
                            'Product',
                            ...(estimate
                                ? ['Grade', 'Current boxes', 'Proposed boxes']
                                : [
                                      'Date',
                                      'Receipt',
                                      'Facility',
                                      'Boxes to add',
                                  ]),
                        ]}
                    >
                        {draft.groups.flatMap(
                            ({
                                farmId,
                                farm,
                                changes,
                                receipt,
                                date,
                                facility,
                            }) =>
                                changes.map((change) => (
                                    <tr
                                        key={`${farmId}:${receipt}:${change.id}`}
                                    >
                                        <td>{farm}</td>
                                        <td>{change.specification}</td>
                                        {estimate ? (
                                            <>
                                                <td>{change.grade}</td>
                                                <td className="tabular-nums">
                                                    {change.before ?? '—'}
                                                </td>
                                            </>
                                        ) : (
                                            <>
                                                <td className="whitespace-nowrap">
                                                    {date}
                                                </td>
                                                <td className="whitespace-nowrap">
                                                    {receipt}
                                                </td>
                                                <td>{facility}</td>
                                            </>
                                        )}
                                        <td className="font-medium tabular-nums">
                                            {change.after}
                                        </td>
                                    </tr>
                                )),
                        )}
                    </DirectoryTable>
                    <Form
                        {...confirm.form({
                            ...routeParameters,
                            token: draft.token,
                        })}
                    >
                        {({ errors, processing }) => (
                            <div className="grid gap-3">
                                {Object.entries(errors).map(
                                    ([key, message]) => (
                                        <InputError
                                            key={key}
                                            message={message}
                                        />
                                    ),
                                )}
                                <div className="flex flex-wrap gap-2">
                                    <Button type="submit" disabled={processing}>
                                        {processing
                                            ? 'Confirming…'
                                            : 'Confirm quantities'}
                                    </Button>
                                    <Button asChild variant="outline">
                                        <Link href={show(routeParameters)}>
                                            Upload another workbook
                                        </Link>
                                    </Button>
                                </div>
                            </div>
                        )}
                    </Form>
                </section>
            ) : (
                <PageContent>
                    <Form
                        {...preview.form(routeParameters)}
                        className="space-y-5"
                    >
                        {({ errors, processing }) => (
                            <>
                                {hasDailyDemoUploadLimit && (
                                    <p className="text-sm text-muted-foreground">
                                        Rejected files can be retried. You get
                                        one successful preview every 24 hours,
                                        shared across production and inspection.
                                        Upload an unchanged sample downloaded
                                        from this account.
                                    </p>
                                )}
                                <p className="text-sm text-muted-foreground">
                                    {canDownloadSample
                                        ? 'The locked sample workbook is filled with fictional quantities and ready to upload.'
                                        : estimate
                                          ? 'Enter estimated boxes. Leave cells blank to preserve saved totals or enter 0 for zero boxes.'
                                          : 'Use one row per product and customer. Enter the production date and full receipt number (for example, 26-00001 for 2026). Select the farm and product. Choose a facility if more than one is assigned.'}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {estimate
                                        ? 'Staff can submit estimates for this week or the next week (Asia/Manila).'
                                        : 'Staff can submit actual production for this week or the previous week (Asia/Manila).'}
                                </p>
                                {!estimate && (
                                    <p>
                                        New receipts add to weekly totals. Use
                                        one date and facility per farm and
                                        receipt. Combine repeated product lines.
                                        Correct confirmed quantities in the farm
                                        report.
                                    </p>
                                )}
                                {estimate && (
                                    <p className="text-sm text-muted-foreground">
                                        You can revise this week’s estimates
                                        after actuals are confirmed. Once the
                                        week ends, estimates with confirmed
                                        actuals are locked.
                                    </p>
                                )}
                                <div className="grid w-fit gap-1">
                                    <label htmlFor="production-week">
                                        Reporting week (Asia/Manila)
                                    </label>
                                    <input
                                        type="hidden"
                                        name="week"
                                        value={week}
                                    />
                                    {weeks.length > 12 ? (
                                        <SearchableSelect
                                            id="production-week"
                                            value={week}
                                            disabled={processing}
                                            onValueChange={setWeek}
                                            options={weeks.map((option) => ({
                                                value: option,
                                                label: option,
                                            }))}
                                        />
                                    ) : (
                                        <Select
                                            value={week}
                                            onValueChange={setWeek}
                                            disabled={
                                                weeks.length === 1 || processing
                                            }
                                        >
                                            <SelectTrigger id="production-week">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {weeks.map((option) => (
                                                    <SelectItem
                                                        key={option}
                                                        value={option}
                                                    >
                                                        {option}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    )}
                                    <InputError message={errors.week} />
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <WorkbookDownload
                                        href={download.url(routeParameters, {
                                            query: canDownloadSample
                                                ? { week, sample: 1 }
                                                : { week },
                                        })}
                                    >
                                        {canDownloadSample
                                            ? 'Download sample workbook'
                                            : 'Download blank template'}
                                    </WorkbookDownload>
                                </div>
                                {downloadError && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {downloadError}
                                    </p>
                                )}
                                <fieldset
                                    disabled={processing}
                                    className="max-w-4xl space-y-3"
                                >
                                    <label className="block">
                                        Production workbook (.xlsx)
                                        <Input
                                            id="workbook"
                                            name="workbook"
                                            type="file"
                                            accept=".xlsx"
                                            required
                                        />
                                    </label>
                                    {Object.entries(errors)
                                        .filter(([key]) => key !== 'week')
                                        .map(([key, message]) => (
                                            <InputError
                                                key={key}
                                                message={message}
                                            />
                                        ))}
                                    <Button type="submit" disabled={processing}>
                                        {processing
                                            ? 'Checking workbook…'
                                            : 'Preview workbook'}
                                    </Button>
                                </fieldset>
                            </>
                        )}
                    </Form>
                </PageContent>
            )}
        </PageLayout>
    );
}
