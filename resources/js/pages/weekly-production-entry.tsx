import { Form, Head, Link } from '@inertiajs/react';
import DirectoryTable from '@/components/directory-table';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { productionEntry } from '@/routes/help';
import { history } from '@/routes/production';
import { preview } from '@/routes/production/entry';
import type { CodedRecord } from '@/types';

type Props = {
    organization: { id: number; name: string };
    farms: CodedRecord[];
    hasEntryGuide: boolean;
    items: {
        id: number;
        brand: string;
        pack_type: string;
        packs_per_box: number;
        nominal_box_weight_kg: string;
        grade: string;
    }[];
    initial: {
        farm_id: number | null;
        year: number;
        week: number;
        boxes: Record<string, string>;
    };
};
export default function WeeklyProductionEntry({
    organization,
    farms,
    hasEntryGuide,
    items,
    initial,
}: Props) {
    return (
        <main className="max-w-5xl space-y-6 p-6">
            <Head title="Enter weekly production" />
            <Heading
                title="Enter weekly production"
                description={organization.name + ' · Banana'}
            />
            {hasEntryGuide && (
                <a
                    className="underline"
                    href={productionEntry.url(organization.id)}
                    target="_blank"
                    rel="noopener"
                >
                    Guide to weekly production entry{' '}
                    <span className="sr-only">(opens in a new tab)</span>
                </a>
            )}
            <Form {...preview.form(organization.id)} className="space-y-4">
                {({ errors, processing }) => (
                    <>
                        <div className="flex flex-wrap items-start gap-3">
                            <div className="grid gap-1">
                                <Label htmlFor="farm_id">Farm</Label>
                                <select
                                    id="farm_id"
                                    name="farm_id"
                                    required
                                    defaultValue={initial.farm_id ?? ''}
                                    className="rounded-md border bg-background p-2"
                                >
                                    <option value="" disabled>
                                        Select a farm
                                    </option>
                                    {farms.map((f) => (
                                        <option value={f.id} key={f.id}>
                                            {f.code} · {f.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.farm_id} />
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="year">ISO year</Label>
                                <Input
                                    id="year"
                                    name="year"
                                    type="number"
                                    min={1}
                                    max={9999}
                                    defaultValue={initial.year}
                                    required
                                    className="w-28"
                                />
                                <InputError message={errors.year} />
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="week">ISO week</Label>
                                <Input
                                    id="week"
                                    name="week"
                                    type="number"
                                    min={1}
                                    max={53}
                                    defaultValue={initial.week}
                                    required
                                    className="w-24"
                                />
                                <InputError message={errors.week} />
                            </div>
                        </div>
                        <p>
                            Enter the total produced boxes for each item. Leave
                            a quantity blank to keep its recorded value, or
                            enter 0 to record zero boxes.
                        </p>
                        <InputError message={errors.unchanged_quantities} />
                        {errors.unchanged_quantities && hasEntryGuide && (
                            <a
                                className="underline"
                                href={productionEntry.url(organization.id, {
                                    query: { section: 'section-2' },
                                })}
                                target="_blank"
                                rel="noopener"
                            >
                                Why am I seeing this?{' '}
                                <span className="sr-only">
                                    (opens in a new tab)
                                </span>
                            </a>
                        )}
                        <InputError message={errors.entries ?? errors.boxes} />
                        <DirectoryTable
                            label="Enabled product specifications"
                            columns={[
                                'Brand',
                                'Pack',
                                'Grade',
                                'Produced boxes',
                            ]}
                            empty={
                                items.length
                                    ? undefined
                                    : 'No enabled product specifications.'
                            }
                        >
                            {items.map((item) => (
                                <tr key={item.id}>
                                    <td>{item.brand}</td>
                                    <td>
                                        {item.pack_type} {item.packs_per_box} ·{' '}
                                        {item.nominal_box_weight_kg} kg
                                    </td>
                                    <td>{item.grade}</td>
                                    <td>
                                        <Input
                                            name={`boxes[${item.id}]`}
                                            aria-label={`Produced boxes for ${item.brand}`}
                                            type="text"
                                            inputMode="numeric"
                                            pattern="[0-9]+"
                                            defaultValue={
                                                initial.boxes[item.id] ?? ''
                                            }
                                            className="w-32"
                                        />
                                        <InputError
                                            message={errors[`boxes.${item.id}`]}
                                        />
                                    </td>
                                </tr>
                            ))}
                        </DirectoryTable>
                        <Button
                            disabled={
                                processing || !items.length || !farms.length
                            }
                        >
                            Preview entries
                        </Button>
                    </>
                )}
            </Form>
            <Link href={history(organization.id)} className="underline">
                Back to production history
            </Link>
        </main>
    );
}
