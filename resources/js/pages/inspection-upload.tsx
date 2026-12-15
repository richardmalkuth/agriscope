import { Head, Link, useHttp } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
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
    errors: {
        row: number;
        field: string;
        reason: string;
        submissionId?: number;
    }[];
    canManageCatalog: boolean;
};
type Selection = {
    year: string;
    week: string;
    workbook: File | null;
};
type Props = {
    demo: boolean;
    canDownloadSample: boolean;
    organization: { id: number; name: string };
    weeks: string[];
};

export default function InspectionUpload({
    organization,
    demo,
    canDownloadSample,
    weeks,
}: Props) {
    const [currentYear, currentWeek] = weeks[0].split('-W');
    const form = useHttp<Selection, Result>({
        year: String(currentYear),
        week: String(currentWeek),
        workbook: null,
    });
    const [result, setResult] = useState<Result | null>(null);
    const [failure, setFailure] = useState('');
    const selectedWeek = form.data.year + '-W' + form.data.week;

    function changeWeek(selected: string) {
        setResult(null);
        setFailure('');
        form.clearErrors();
        const [year, week] = selected.split('-W');
        form.setData({ ...form.data, year, week });
    }

    return (
        <main className="max-w-4xl space-y-5 p-6">
            <Head title="Pre-departure inspection upload" />
            <Heading title="Pre-departure inspection upload" />
            <p className="text-sm text-muted-foreground">
                One workbook can cover multiple farms. Choose the product,
                consignee, and market together in column A for each sampled box.
                Keep the leading zero in column B. The inspection date and farm
                name fill in from the box code. Correct any unknown farm codes
                before previewing.
            </p>
            <div className="grid w-fit gap-1">
                <label htmlFor="inspection-week">Week (Asia/Manila)</label>
                {weeks.length > 12 ? (
                    <SearchableSelect
                        id="inspection-week"
                        value={selectedWeek}
                        disabled={form.processing}
                        onValueChange={changeWeek}
                        options={weeks.map((week) => ({
                            value: week,
                            label: week,
                        }))}
                    />
                ) : (
                    <Select
                        value={selectedWeek}
                        onValueChange={changeWeek}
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
            {!demo && (
                <Button asChild variant="outline">
                    <a
                        href={template.url(organization.id, {
                            query: {
                                year: form.data.year,
                                week: form.data.week,
                            },
                        })}
                    >
                        Download blank template
                    </a>
                </Button>
            )}
            {canDownloadSample && (
                <>
                    <p>
                        {demo && 'Use rows 5–14 for sample boxes. '}
                        The sample includes ten fictional boxes for the selected
                        week ({selectedWeek}).
                    </p>
                    <Button asChild variant="outline">
                        <a
                            href={sample.url(organization.id, {
                                query: {
                                    year: form.data.year,
                                    week: form.data.week,
                                },
                            })}
                        >
                            Download sample workbook
                        </a>
                    </Button>
                </>
            )}
            <Button asChild variant="outline">
                <Link href={history(organization.id)}>My preview history</Link>
            </Button>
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
                        setResult(await form.submit(preview(organization.id)));
                    } catch {
                        setFailure(
                            'The workbook could not be previewed. Check the selection and file, then try again.',
                        );
                    }
                }}
            >
                <fieldset disabled={form.processing} className="space-y-3">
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
                    <Button disabled={form.processing}>
                        {form.processing
                            ? 'Checking workbook…'
                            : 'Preview workbook'}
                    </Button>
                </fieldset>
            </form>
            {failure && (
                <div role="alert">
                    {failure}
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
                        {result.samples} sampled boxes reviewed. Preview only.
                        Zero samples saved.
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
        </main>
    );
}
