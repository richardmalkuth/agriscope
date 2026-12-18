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
    specification: string;
    grade: string;
    before: string | null;
    after: string;
};

type Draft = {
    token: string;
    week: string;
    groups: { farmId: number; farm: string; changes: Change[] }[];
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
                    <DirectoryTable
                        label="Proposed production changes"
                        columns={[
                            'Farm',
                            'Product',
                            'Grade',
                            'Current boxes',
                            'Proposed boxes',
                        ]}
                    >
                        {draft.groups.flatMap(({ farmId, farm, changes }) =>
                            changes.map((change) => (
                                <tr key={`${farmId}:${change.id}`}>
                                    <td>{farm}</td>
                                    <td>{change.specification}</td>
                                    <td>{change.grade}</td>
                                    <td className="tabular-nums">
                                        {change.before ?? '—'}
                                    </td>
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
                                        Your demo account can submit one
                                        workbook for preview every 24 hours,
                                        shared across production and inspection.
                                        Upload an unchanged sample downloaded
                                        from this account.
                                    </p>
                                )}
                                <p className="text-sm text-muted-foreground">
                                    {canDownloadSample
                                        ? 'The locked sample workbook is filled with fictional quantities and ready to upload.'
                                        : `Enter ${estimate ? 'estimated' : 'produced'} boxes in the quantity cells. Blank cells preserve saved totals. Enter 0 to record zero boxes.`}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {estimate
                                        ? 'Staff can submit estimates for this week or the next week (Asia/Manila).'
                                        : 'Staff can submit actual production for this week or the previous week (Asia/Manila).'}
                                </p>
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
                                    <Button asChild variant="outline">
                                        <a
                                            href={download.url(
                                                routeParameters,
                                                {
                                                    query: canDownloadSample
                                                        ? { week, sample: 1 }
                                                        : { week },
                                                },
                                            )}
                                        >
                                            {canDownloadSample
                                                ? 'Download sample workbook'
                                                : 'Download blank template'}
                                        </a>
                                    </Button>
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
