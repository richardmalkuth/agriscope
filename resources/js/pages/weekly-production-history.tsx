import { Form, Head, Link } from '@inertiajs/react';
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
import { create } from '@/routes/production/entry';
import { show as weeklyReport } from '@/routes/production/report';
import { history } from '@/routes/production';
import type { CodedRecord } from '@/types';

type Quantity = number | string | null;
type Row = {
    id: number;
    iso_week: number;
    farm: string;
    farm_code: string;
    brand: string;
    pack: string;
    grade: string;
    produced_boxes: Quantity;
    farm_week_boxes: Quantity;
};
type Props = {
    canEnter: boolean;
    organization: { id: number; name: string };
    farms: CodedRecord[];
    rows: DirectoryPage<Row>;
    totalBoxes: Quantity;
    filters: {
        year: number;
        week: number | null;
        period: number | null;
        quarter: number | null;
        farm_id: number | null;
    };
};
function boxes(value: Quantity) {
    return value === null ? '—' : BigInt(value).toLocaleString();
}
const calendarFilters = [
    { field: 'quarter', label: 'Quarter', limit: 4 },
    { field: 'period', label: 'Period', limit: 13 },
    { field: 'week', label: 'Week', limit: 53 },
] as const;
export default function WeeklyProductionHistory({
    canEnter,
    organization,
    farms,
    rows,
    totalBoxes,
    filters,
}: Props) {
    const selectClass = 'rounded-md border bg-background px-2 py-1.5';
    return (
        <main className="max-w-7xl space-y-6 p-6">
            <Head title="Weekly production history" />
            <Heading title="Weekly production history" />
            <div className="flex flex-wrap gap-3">
                <Button asChild variant="outline">
                    <Link
                        href={weeklyReport(organization.id, {
                            query:
                                filters.farm_id && filters.week
                                    ? {
                                          farm_id: filters.farm_id,
                                          year: filters.year,
                                          week: filters.week,
                                      }
                                    : {},
                        })}
                    >
                        Weekly farm report
                    </Link>
                </Button>
                {canEnter && (
                    <Button asChild>
                        <Link href={create(organization.id)}>
                            Enter weekly production
                        </Link>
                    </Button>
                )}
            </div>
            <Form
                key={JSON.stringify([organization.id, filters])}
                {...history.form(organization.id)}
                className="flex flex-wrap items-end gap-3"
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
                            href={history(organization.id)}
                            className="underline"
                        >
                            Reset
                        </Link>
                    </>
                )}
            </Form>
            <p>
                Produced boxes in selection:{' '}
                <strong>{boxes(totalBoxes)}</strong>
            </p>
            <DirectoryTable
                label="Weekly banana production"
                columns={[
                    'Week',
                    'Farm',
                    'Brand',
                    'Pack',
                    'Grade',
                    'Produced boxes',
                    'Farm weekly total',
                ]}
                empty={
                    rows.data.length
                        ? undefined
                        : 'No recorded production for these filters.'
                }
            >
                {rows.data.map((row) => (
                    <tr key={row.id}>
                        <td>{row.iso_week}</td>
                        <td>
                            {row.farm_code} · {row.farm}
                        </td>
                        <td>{row.brand}</td>
                        <td>{row.pack}</td>
                        <td>{row.grade}</td>
                        <td>{boxes(row.produced_boxes)}</td>
                        <td>{boxes(row.farm_week_boxes)}</td>
                    </tr>
                ))}
            </DirectoryTable>
            <DirectoryPagination {...rows} />
        </main>
    );
}
