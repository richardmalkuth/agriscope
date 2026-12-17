import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import DirectoryTable from '@/components/directory-table';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { confirm, download, preview, show } from '@/routes/production/workbook';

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
    canDownloadSample,
    draft,
}: {
    organizationId: number;
    kind: 'actual' | 'estimate';
    weeks: string[];
    canDownloadSample: boolean;
    draft: Draft | null;
}) {
    const estimate = kind === 'estimate';
    const title = estimate
        ? 'Weekly Estimate Production Import'
        : 'Weekly Actual Production Import';
    const options = { query: { kind } };
    const [week, setWeek] = useState(draft?.week ?? weeks[0]);

    return (
        <main className="max-w-5xl space-y-6 p-4 sm:p-6">
            <Head title={title} />
            <Heading title={title} />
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
                        {...confirm.form(
                            [organizationId, draft.token],
                            options,
                        )}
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
                                        <Link
                                            href={show(organizationId, options)}
                                        >
                                            Upload another workbook
                                        </Link>
                                    </Button>
                                </div>
                            </div>
                        )}
                    </Form>
                </section>
            ) : (
                <Form
                    {...preview.form(organizationId, options)}
                    className="grid max-w-2xl gap-5 rounded-xl border bg-card p-4 sm:p-6"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="production-week">
                                    Reporting week (Asia/Manila)
                                </Label>
                                {estimate ? (
                                    <Input
                                        id="production-week"
                                        name="week"
                                        className="w-36"
                                        placeholder="YYYY-W##"
                                        pattern="[0-9]{4}-W[0-9]{2}"
                                        required
                                        value={week}
                                        onChange={(event) =>
                                            setWeek(event.target.value)
                                        }
                                    />
                                ) : (
                                    <select
                                        id="production-week"
                                        name="week"
                                        value={week}
                                        onChange={(event) =>
                                            setWeek(event.target.value)
                                        }
                                        className="w-fit rounded-md border border-input bg-background px-3 py-2 text-sm"
                                    >
                                        {weeks.map((option) => (
                                            <option key={option}>
                                                {option}
                                            </option>
                                        ))}
                                    </select>
                                )}
                                <InputError message={errors.week} />
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button asChild variant="outline">
                                    <a
                                        href={download.url(organizationId, {
                                            query: canDownloadSample
                                                ? { week, kind, sample: 1 }
                                                : { week, kind },
                                        })}
                                    >
                                        {canDownloadSample
                                            ? 'Download sample workbook'
                                            : 'Download blank workbook'}
                                    </a>
                                </Button>
                            </div>
                            <p className="text-sm text-muted-foreground">
                                {canDownloadSample
                                    ? 'The locked sample workbook is filled with fictional quantities and ready to upload.'
                                    : `Enter ${estimate ? 'estimated' : 'produced'} boxes in the quantity cells. Blank cells preserve saved totals. Enter 0 to record zero boxes.`}
                            </p>
                            {estimate && (
                                <p className="text-sm text-muted-foreground">
                                    An estimate is locked once its matching
                                    actual is confirmed.
                                </p>
                            )}
                            <div className="grid gap-2 border-t pt-4">
                                <Label htmlFor="workbook">
                                    Production workbook (.xlsx)
                                </Label>
                                <Input
                                    id="workbook"
                                    name="workbook"
                                    type="file"
                                    accept=".xlsx"
                                    required
                                />
                                {Object.entries(errors)
                                    .filter(([key]) => key !== 'week')
                                    .map(([key, message]) => (
                                        <InputError
                                            key={key}
                                            message={message}
                                        />
                                    ))}
                            </div>
                            <Button
                                className="w-fit"
                                type="submit"
                                disabled={processing}
                            >
                                {processing
                                    ? 'Checking workbook…'
                                    : 'Preview quantities'}
                            </Button>
                        </>
                    )}
                </Form>
            )}
        </main>
    );
}
