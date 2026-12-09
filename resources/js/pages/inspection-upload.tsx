import { Head, Link, useHttp } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { create as addGrower } from '@/routes/growers';
import { create as addSite } from '@/routes/operational-sites';
import { preview, template } from '@/routes/inspection-upload';

type Result = {
    ready: boolean;
    samples: number;
    errors: { row: number; field: string; reason: string }[];
    canManageCatalog: boolean;
};
type Selection = {
    year: string;
    week: string;
    workbook: File | null;
};
type Props = {
    organization: { id: number; name: string };
    currentYear: number;
    currentWeek: number;
};

export default function InspectionUpload({
    organization,
    currentYear,
    currentWeek,
}: Props) {
    const form = useHttp<Selection, Result>({
        year: String(currentYear),
        week: String(currentWeek),
        workbook: null,
    });
    const [result, setResult] = useState<Result | null>(null);
    const [failure, setFailure] = useState('');
    return (
        <main className="max-w-4xl space-y-5 p-6">
            <Head title="Pre-departure inspection upload" />
            <Heading
                title="Pre-departure inspection upload"
                description={`${organization.name} · Each box code identifies its source farm. One workbook can cover multiple farms.`}
            />
            <Button asChild variant="outline">
                <a href={template.url(organization.id)}>
                    Download empty template
                </a>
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
                        ISO reporting year
                        <Input
                            required
                            type="number"
                            min={1}
                            max={9999}
                            value={form.data.year}
                            onChange={(e) =>
                                form.setData('year', e.target.value)
                            }
                        />
                    </label>
                    <label className="block">
                        ISO reporting week
                        <Input
                            required
                            type="number"
                            min={1}
                            max={53}
                            value={form.data.week}
                            onChange={(e) =>
                                form.setData('week', e.target.value)
                            }
                        />
                    </label>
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
                                        <td>{e.reason}</td>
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
