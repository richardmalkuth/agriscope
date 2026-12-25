import { Head, Link, router, useForm } from '@inertiajs/react';
import { PageHeader, PageLayout } from '@/components/page-layout';
import DirectoryTable from '@/components/directory-table';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { SearchableSelect } from '@/components/ui/searchable-select';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { index, store } from '@/routes/inspection-publications';
import { report } from '@/routes/inspection-upload';

type Props = {
    organizationId: number;
    week: string;
    weeks: string[];
    demo: boolean;
    dates: { start: string; end: string };
    farms: {
        id: number;
        name: string;
        code: string;
        boxes: number;
        score: number | null;
        published: boolean;
    }[];
};

export default function WeeklyInspectionPublication(props: Props) {
    return (
        <PublicationForm
            key={`${props.organizationId}:${props.week}`}
            {...props}
        />
    );
}

function PublicationForm({
    demo,
    organizationId,
    week,
    weeks,
    dates,
    farms,
}: Props) {
    const form = useForm({ week, farm_ids: [] as number[] });
    const eligible = farms
        .filter((farm) => farm.boxes > 0 && !farm.published)
        .map((farm) => farm.id);
    const selected = form.data.farm_ids;
    const selectedAll =
        eligible.length > 0 && eligible.every((id) => selected.includes(id));

    function changeWeek(value: string) {
        router.visit(index(organizationId, { query: { week: value } }), {
            preserveScroll: true,
        });
    }

    return (
        <PageLayout>
            <Head title="Weekly Farm Publication" />
            <PageHeader title="Weekly Farm Publication" />
            {demo && (
                <p className="text-sm text-muted-foreground">
                    Demo summaries publish automatically on the Monday after the
                    late upload week ends. Only finalized weeks appear here.
                </p>
            )}
            <div className="flex flex-wrap items-end gap-3">
                <div className="grid gap-1">
                    <label
                        htmlFor="publication-week"
                        className="text-sm font-medium"
                    >
                        Week
                    </label>
                    {weeks.length > 12 ? (
                        <SearchableSelect
                            id="publication-week"
                            value={week}
                            disabled={form.processing}
                            options={weeks.map((value) => ({
                                value,
                                label: value,
                            }))}
                            onValueChange={changeWeek}
                        />
                    ) : (
                        <Select
                            value={week}
                            disabled={form.processing}
                            onValueChange={changeWeek}
                        >
                            <SelectTrigger id="publication-week">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {weeks.map((value) => (
                                    <SelectItem key={value} value={value}>
                                        {value}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                </div>
                <p className="text-sm text-muted-foreground">
                    {dates.start} to {dates.end} · Asia/Manila
                </p>
            </div>
            <form
                className="space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (
                        !selected.length ||
                        !window.confirm(
                            `Publish ${selected.length} selected farm(s) for ${week} to customers?`,
                        )
                    )
                        return;
                    form.post(store.url(organizationId), {
                        preserveScroll: true,
                        onSuccess: () => form.setData('farm_ids', []),
                    });
                }}
            >
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={eligible.length === 0 || form.processing}
                        onClick={() =>
                            form.setData(
                                'farm_ids',
                                selectedAll ? [] : eligible,
                            )
                        }
                    >
                        {selectedAll
                            ? 'Clear selection'
                            : 'Select all unpublished farms'}
                    </Button>
                    <Button
                        type="submit"
                        disabled={!selected.length || form.processing}
                    >
                        Publish to customers
                        {selected.length > 0 && ` (${selected.length})`}
                    </Button>
                </div>
                <InputError
                    message={
                        form.errors.farm_ids ||
                        form.errors.week ||
                        Object.values(form.errors)[0]
                    }
                />
                {form.recentlySuccessful && (
                    <p role="status" className="text-sm">
                        Selected farms published.
                    </p>
                )}
                <DirectoryTable
                    label="Weekly farm publication"
                    columns={[
                        'Select',
                        'Farm code',
                        'Farm',
                        'Sampled boxes',
                        'Overall score',
                        'Status',
                        'Report',
                    ]}
                    empty="No farms are available."
                >
                    {farms.map((farm) => {
                        const canSelect = farm.boxes > 0 && !farm.published;
                        return (
                            <tr key={farm.id}>
                                <td>
                                    {canSelect && (
                                        <input
                                            type="checkbox"
                                            aria-label={`Select ${farm.name}`}
                                            checked={selected.includes(farm.id)}
                                            disabled={form.processing}
                                            onChange={(event) => {
                                                form.setData(
                                                    'farm_ids',
                                                    event.target.checked
                                                        ? [...selected, farm.id]
                                                        : selected.filter(
                                                              (id) =>
                                                                  id !==
                                                                  farm.id,
                                                          ),
                                                );
                                            }}
                                        />
                                    )}
                                </td>
                                <td>{farm.code}</td>
                                <td className="font-medium">{farm.name}</td>
                                <td>{farm.boxes}</td>
                                <td>
                                    {farm.score === null
                                        ? '—'
                                        : `${farm.score}%`}
                                </td>
                                <td>
                                    <Badge
                                        variant={
                                            farm.published
                                                ? 'default'
                                                : 'secondary'
                                        }
                                    >
                                        {farm.published
                                            ? 'Published'
                                            : canSelect
                                              ? 'Unpublished'
                                              : 'No data'}
                                    </Badge>
                                </td>
                                <td>
                                    {farm.boxes > 0 && (
                                        <Link
                                            className="underline"
                                            href={report(organizationId, {
                                                query: {
                                                    week,
                                                    farm: farm.code,
                                                },
                                            })}
                                        >
                                            View report
                                        </Link>
                                    )}
                                </td>
                            </tr>
                        );
                    })}
                </DirectoryTable>
            </form>
        </PageLayout>
    );
}
