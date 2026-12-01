import { Form, Head, Link, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import DirectoryTable from '@/components/directory-table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { productionReport } from '@/routes/help';
import { history } from '@/routes/production';
import { show, download } from '@/routes/production/report';
import type { CodedRecord } from '@/types';

type Report = {
    farm: CodedRecord;
    year: number;
    week: number;
    start: string;
    end: string;
    total: string | null;
    rows: {
        code: string;
        description: string;
        grade: string;
        boxes: string | null;
    }[];
};
type Props = {
    organization: { id: number; name: string };
    farms: CodedRecord[];
    report: Report | null;
    hasReportGuide: boolean;
    currentYear: number;
    currentWeek: number;
    canExport: boolean;
    requiresCode: boolean;
    csrfToken: string;
};
function boxes(value: string | null) {
    return value === null ? 'Unreported' : BigInt(value).toLocaleString();
}

export default function WeeklyFarmReport({
    organization,
    farms,
    report,
    hasReportGuide,
    currentYear,
    currentWeek,
    canExport,
    requiresCode,
    csrfToken,
}: Props) {
    const { errors } = usePage().props;
    return (
        <main className="max-w-5xl space-y-6 p-6">
            <Head title="Weekly farm production report" />
            <Heading
                title="Weekly farm production report"
                description={organization.name + ' · Banana'}
            />
            {hasReportGuide && (
                <Link
                    className="underline"
                    href={productionReport(organization.id)}
                >
                    How to report production for one farm
                </Link>
            )}
            <Form
                {...show.form(organization.id)}
                key={JSON.stringify([
                    organization.id,
                    report?.farm.id,
                    report?.year,
                    report?.week,
                ])}
                className="flex flex-wrap items-end gap-3"
            >
                {({ processing, errors: filterErrors }) => (
                    <>
                        <div className="grid gap-1">
                            <Label htmlFor="farm_id">Farm</Label>
                            <select
                                id="farm_id"
                                name="farm_id"
                                defaultValue={report?.farm.id ?? ''}
                                required
                                className="rounded-md border bg-background p-2"
                            >
                                <option value="" disabled>
                                    Select a farm
                                </option>
                                {farms.map((f) => (
                                    <option key={f.id} value={f.id}>
                                        {f.code} · {f.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={filterErrors.farm_id} />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="year">ISO year</Label>
                            <Input
                                className="w-28"
                                type="number"
                                id="year"
                                name="year"
                                min={1}
                                max={9999}
                                defaultValue={report?.year ?? currentYear}
                                required
                            />
                            <InputError message={filterErrors.year} />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="week">ISO week</Label>
                            <Input
                                className="w-24"
                                type="number"
                                id="week"
                                name="week"
                                min={1}
                                max={53}
                                defaultValue={report?.week ?? currentWeek}
                                required
                            />
                            <InputError message={filterErrors.week} />
                        </div>
                        <Button disabled={processing || !farms.length}>
                            View report
                        </Button>
                    </>
                )}
            </Form>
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
                            'Item code',
                            'Product specification',
                            'Grade',
                            'Produced boxes',
                        ]}
                        empty={
                            report.rows.length
                                ? undefined
                                : 'No production recorded for this farm and week.'
                        }
                    >
                        {report.rows.map((row) => (
                            <tr key={JSON.stringify([row.code, row.grade])}>
                                <td>{row.code}</td>
                                <td>{row.description}</td>
                                <td>{row.grade}</td>
                                <td>{boxes(row.boxes)}</td>
                            </tr>
                        ))}
                    </DirectoryTable>
                    <p>
                        Farm total: <strong>{boxes(report.total)}</strong>
                    </p>
                    {canExport && (
                        <form
                            {...download.form(organization.id)}
                            className="flex flex-wrap items-end gap-3"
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
                    )}
                </section>
            )}
            <Link href={history(organization.id)} className="underline">
                Back to production history
            </Link>
        </main>
    );
}
