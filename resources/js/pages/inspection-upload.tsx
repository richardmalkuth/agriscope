import WorkbookDownload from '@/components/workbook-download';
import { Head, Link, useHttp } from '@inertiajs/react';
import { useState } from 'react';
import { PageContent, PageHeader, PageLayout } from '@/components/page-layout';
import { Button } from '@/components/ui/button';
import { SearchableSelect } from '@/components/ui/searchable-select';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Input } from '@/components/ui/input';
import { create as addGrower } from '@/routes/growers';
import { create as addSite } from '@/routes/operational-sites';
import {
    preview,
    template,
    history,
    detail,
    sample,
    submission,
} from '@/routes/inspection-upload';

type Result = {
    previewId: number;
    ready: boolean;
    samples: number;
    farms: number;
    customers: number;
    products: number;
    errors: {
        row: number;
        field: string;
        reason: string;
        submissionId?: number;
    }[];
    canManageCatalog: boolean;
    reportingWeek: string;
};
type WorkbookUpload = {
    workbook: File | null;
};
type Props = {
    demo: boolean;
    hasDailyDemoUploadLimit: boolean;
    canDownloadSample: boolean;
    organization: { id: number; name: string };
    weeks: string[];
};

export default function InspectionUpload({
    organization,
    demo,
    hasDailyDemoUploadLimit,
    canDownloadSample,
    weeks,
}: Props) {
    const form = useHttp<WorkbookUpload, Result>({ workbook: null });
    const [selectedWeek, setSelectedWeek] = useState(weeks[0]);
    const [year, week] = selectedWeek.split('-W');
    const [result, setResult] = useState<Result | null>(null);
    const [failure, setFailure] = useState('');

    return (
        <PageLayout>
            <Head title="Pre-departure inspection upload" />
            <PageHeader title="Pre-departure inspection upload" />
            <PageContent>
                {hasDailyDemoUploadLimit && (
                    <p className="text-sm text-muted-foreground">
                        Rejected files can be retried. You get one successful
                        preview every 24 hours, shared across inspection and
                        production. Upload an unchanged sample downloaded from
                        this account.
                    </p>
                )}
                <p className="text-sm text-muted-foreground">
                    One workbook can cover multiple farms. Choose the product,
                    consignee, and market together in column A for each sampled
                    box. Keep the leading zero in column B. The inspection date
                    and farm name fill in from the box code. Correct any unknown
                    farm codes before previewing. The preview uses the
                    inspection dates in the workbook to determine its reporting
                    week.
                </p>
                <p className="text-sm text-muted-foreground">
                    Staff can submit inspections for this week or the previous
                    week (Asia/Manila).
                </p>
                <div className="grid w-fit gap-1">
                    <label htmlFor="inspection-week">
                        Download week (Asia/Manila)
                    </label>
                    {weeks.length > 12 ? (
                        <SearchableSelect
                            id="inspection-week"
                            value={selectedWeek}
                            disabled={form.processing}
                            onValueChange={setSelectedWeek}
                            options={weeks.map((week) => ({
                                value: week,
                                label: week,
                            }))}
                        />
                    ) : (
                        <Select
                            value={selectedWeek}
                            onValueChange={setSelectedWeek}
                            disabled={weeks.length === 1 || form.processing}
                        >
                            <SelectTrigger id="inspection-week">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {weeks.map((week) => (
                                    <SelectItem key={week} value={week}>
                                        {week}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                </div>
                {canDownloadSample && (
                    <p>
                        {demo && 'Use rows 5–14 for sample boxes. '}
                        The sample includes ten fictional boxes for the selected
                        week ({selectedWeek}).
                    </p>
                )}
                <div className="flex flex-wrap gap-2">
                    {!demo && (
                        <WorkbookDownload
                            href={template.url(organization.id, {
                                query: { year, week },
                            })}
                        >
                            Download blank template
                        </WorkbookDownload>
                    )}
                    {canDownloadSample && (
                        <WorkbookDownload
                            href={sample.url(organization.id, {
                                query: { year, week },
                            })}
                        >
                            Download sample workbook
                        </WorkbookDownload>
                    )}
                    <Button asChild variant="outline">
                        <Link href={history(organization.id)}>
                            My preview history
                        </Link>
                    </Button>
                </div>
                <form
                    onChange={() => {
                        setResult(null);
                        setFailure('');
                        form.clearErrors();
                    }}
                    onSubmit={async (event) => {
                        event.preventDefault();
                        setResult(null);
                        setFailure('');
                        try {
                            await form.post(preview.url(organization.id), {
                                onSuccess: (data) => setResult(data),
                            });
                        } catch {
                            setFailure(
                                'The workbook could not be previewed. Check the file and try again.',
                            );
                        }
                    }}
                >
                    <fieldset
                        disabled={form.processing}
                        className="max-w-4xl space-y-3"
                    >
                        <label className="block">
                            Inspection workbook (.xlsx)
                            <Input
                                required
                                type="file"
                                accept=".xlsx"
                                onChange={(e) =>
                                    form.setData(
                                        'workbook',
                                        e.target.files?.[0] ?? null,
                                    )
                                }
                            />
                        </label>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing
                                ? 'Checking workbook…'
                                : 'Preview workbook'}
                        </Button>
                    </fieldset>
                </form>
                {(failure || Object.keys(form.errors).length > 0) && (
                    <div
                        role="alert"
                        className="space-y-1 text-sm text-destructive"
                    >
                        {failure && <p>{failure}</p>}
                        {Object.entries(form.errors).map(([key, error]) => (
                            <p key={key}>{error}</p>
                        ))}
                    </div>
                )}
                {result && (
                    <section aria-live="polite" className="space-y-2">
                        <h2>
                            {result.ready
                                ? 'Workbook passed validation'
                                : 'Whole workbook rejected'}
                        </h2>
                        <p>
                            {result.reportingWeek} · {result.samples} sampled
                            boxes reviewed. Preview only. Zero samples saved.
                            {result.ready && (
                                <strong className="mt-2 block">
                                    {result.farms} farms · {result.customers}{' '}
                                    customers · {result.products} product
                                    selections
                                </strong>
                            )}
                        </p>
                        <Link
                            className="underline"
                            href={detail([organization.id, result.previewId])}
                        >
                            {result.ready
                                ? 'Review boxes and confirm'
                                : 'View saved preview'}
                        </Link>
                        {result.errors.length > 0 && (
                            <table>
                                <thead>
                                    <tr>
                                        <th>Row</th>
                                        <th>Field</th>
                                        <th>Reason</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {result.errors.map((e, i) => (
                                        <tr key={i}>
                                            <td>{e.row || 'File'}</td>
                                            <td>{e.field}</td>
                                            <td>
                                                {e.reason}{' '}
                                                {e.submissionId && (
                                                    <Link
                                                        className="underline"
                                                        href={submission([
                                                            organization.id,
                                                            e.submissionId,
                                                        ])}
                                                    >
                                                        View inspection
                                                    </Link>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                        {result.canManageCatalog && (
                            <div className="flex gap-4">
                                <Link
                                    className="underline"
                                    href={addGrower(organization.id)}
                                >
                                    Add grower
                                </Link>
                                <Link
                                    className="underline"
                                    href={addSite(organization.id)}
                                >
                                    Add operational site
                                </Link>
                            </div>
                        )}
                    </section>
                )}
            </PageContent>
        </PageLayout>
    );
}
