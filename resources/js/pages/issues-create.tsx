import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, ClipboardList } from 'lucide-react';
import { useState } from 'react';
import { PageHeader, PageLayout } from '@/components/page-layout';
import { SearchableMultiSelect } from '@/components/ui/searchable-multi-select';
import { SearchableSelect } from '@/components/ui/searchable-select';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardFooter } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store as storeFromFeedback } from '@/routes/issues/feedback';
import { store as storeFromInspection } from '@/routes/issues/inspection';
import { report } from '@/routes/inspection-upload';
import { show as feedback } from '@/routes/staff-feedback';
import { index, store } from '@/routes/issues';
import type { CodedRecord } from '@/types';
export default function IssuesCreate({
    organizationId,
    sites,
    categories,
    severities,
    source,
    farmWeek,
}: {
    organizationId: number;
    sites: CodedRecord[];
    categories: string[];
    severities: string[];
    source: {
        id: number;
        description: string;
        operational_site_id: number;
    } | null;
    farmWeek: {
        farmId: number;
        farmCode: string;
        week: string;
        defects: {
            code: string;
            name: string;
            handOccurrences: number;
            fingerCount: number;
        }[];
    } | null;
}) {
    const [category, setCategory] = useState('');
    const form = farmWeek
        ? storeFromInspection.form([
              organizationId,
              farmWeek.week,
              farmWeek.farmId,
          ])
        : source
          ? storeFromFeedback.form([organizationId, source.id])
          : store.form(organizationId);
    const backUrl = farmWeek
        ? report(organizationId, {
              query: { week: farmWeek.week, farm: farmWeek.farmCode },
          })
        : source
          ? feedback([organizationId, source.id])
          : index(organizationId);
    const backLabel = farmWeek
        ? 'Farm inspection report'
        : source
          ? 'Customer feedback'
          : 'Operational issues';

    const defectOptions =
        farmWeek?.defects.map(
            ({ code, name, handOccurrences, fingerCount }) => ({
                value: code,
                label: `${code} · ${name}`,
                details: [
                    { label: 'Hands affected', value: handOccurrences },
                    { label: 'Fingers affected', value: fingerCount },
                ],
            }),
        ) ?? [];

    return (
        <PageLayout>
            <Head title="Record operational issue" />
            <PageHeader
                title="Record operational issue"
                description={
                    source ? `From customer feedback #${source.id}` : undefined
                }
                actions={
                    <Button asChild variant="ghost" size="sm">
                        <Link href={backUrl}>
                            <ArrowLeft />
                            {backLabel}
                        </Link>
                    </Button>
                }
            />
            {farmWeek && sites.length > 0 && (
                <div className="flex items-start gap-3 rounded-xl border bg-muted/40 p-4">
                    <ClipboardList
                        className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <div className="min-w-0 space-y-1.5">
                        <p className="text-xs font-medium text-muted-foreground">
                            Farm inspection report
                        </p>
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="font-medium">{sites[0].name}</span>
                            <Badge variant="outline" className="tabular-nums">
                                {farmWeek.farmCode}
                            </Badge>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Reporting week {farmWeek.week}
                        </p>
                    </div>
                </div>
            )}
            {sites.length ? (
                <Card className="gap-0 pb-0">
                    <Form {...form}>
                        {({ errors, processing }) => (
                            <>
                                <CardContent className="grid max-w-3xl gap-5 px-4 pb-5 sm:px-6">
                                    {farmWeek ? (
                                        <input
                                            type="hidden"
                                            name="operational_site_id"
                                            value={farmWeek.farmId}
                                        />
                                    ) : (
                                        <div className="grid gap-2">
                                            <Label htmlFor="site">
                                                Operational Site
                                            </Label>
                                            <SearchableSelect
                                                id="site"
                                                name="operational_site_id"
                                                defaultValue={
                                                    source?.operational_site_id ??
                                                    ''
                                                }
                                                required
                                                placeholder="Select a site"
                                                options={sites.map(
                                                    (record) => ({
                                                        value: record.id,
                                                        label: `${record.code} · ${record.name}`,
                                                    }),
                                                )}
                                            />
                                            <InputError
                                                message={
                                                    errors.operational_site_id
                                                }
                                            />
                                        </div>
                                    )}
                                    {farmWeek && (
                                        <InputError
                                            message={errors.operational_site_id}
                                        />
                                    )}
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        {[
                                            {
                                                name: 'category',
                                                label: 'Category',
                                                options: categories,
                                            },
                                            {
                                                name: 'severity',
                                                label: 'Severity',
                                                options: severities,
                                            },
                                        ].map(({ name, label, options }) => (
                                            <div
                                                key={name}
                                                className="grid gap-2"
                                            >
                                                <Label htmlFor={name}>
                                                    {label}
                                                </Label>
                                                <select
                                                    id={name}
                                                    name={name}
                                                    required
                                                    defaultValue=""
                                                    onChange={
                                                        name === 'category'
                                                            ? (event) =>
                                                                  setCategory(
                                                                      event
                                                                          .target
                                                                          .value,
                                                                  )
                                                            : undefined
                                                    }
                                                    className="h-10 min-w-0 rounded-md border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring/50"
                                                >
                                                    <option disabled value="">
                                                        Select {name}
                                                    </option>
                                                    {options.map((option) => (
                                                        <option key={option}>
                                                            {option}
                                                        </option>
                                                    ))}
                                                </select>
                                                <InputError
                                                    message={errors[name]}
                                                />
                                            </div>
                                        ))}
                                    </div>
                                    {category === 'Other' && (
                                        <div className="grid gap-2">
                                            <Label htmlFor="custom-category">
                                                Category title
                                            </Label>
                                            <Input
                                                id="custom-category"
                                                name="custom_category"
                                                required
                                                maxLength={100}
                                            />
                                            <InputError
                                                message={errors.custom_category}
                                            />
                                        </div>
                                    )}
                                    <div className="grid gap-2">
                                        <Label htmlFor="description">
                                            What happened?
                                        </Label>
                                        <textarea
                                            className="min-h-28 rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring/50"
                                            name="description"
                                            id="description"
                                            defaultValue={source?.description}
                                            rows={4}
                                            maxLength={4000}
                                            required
                                        />
                                        <InputError
                                            message={errors.description}
                                        />
                                    </div>
                                    {farmWeek && defectOptions.length > 0 && (
                                        <div className="grid gap-2">
                                            <SearchableMultiSelect
                                                key={`${farmWeek.week}:${farmWeek.farmId}`}
                                                name="source_defect_codes"
                                                label="Defects (optional)"
                                                searchLabel="Search defects"
                                                options={defectOptions}
                                            />
                                            <InputError
                                                message={
                                                    errors.source_defect_codes ??
                                                    Object.entries(errors).find(
                                                        ([key]) =>
                                                            key.startsWith(
                                                                'source_defect_codes.',
                                                            ),
                                                    )?.[1]
                                                }
                                            />
                                        </div>
                                    )}
                                </CardContent>
                                <CardFooter className="justify-end border-t px-4 py-4 sm:px-6">
                                    <Button type="submit" disabled={processing}>
                                        {processing
                                            ? 'Recording issue…'
                                            : 'Record issue'}
                                    </Button>
                                </CardFooter>
                            </>
                        )}
                    </Form>
                </Card>
            ) : (
                <p>Add an Operational Site before recording an issue.</p>
            )}
        </PageLayout>
    );
}
