import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { store as storeFromFeedback } from '@/routes/issues/feedback';
import { show as feedback } from '@/routes/staff-feedback';
import { index, store } from '@/routes/issues';
import type { CodedRecord } from '@/types';
export default function IssuesCreate({
    organizationId,
    sites,
    categories,
    severities,
    source,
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
}) {
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title="Record operational issue" />
            <Heading
                title="Record operational issue"
                description={
                    source ? `From customer feedback #${source.id}` : undefined
                }
            />
            {sites.length ? (
                <Form
                    {...(source
                        ? storeFromFeedback.form([organizationId, source.id])
                        : store.form(organizationId))}
                    className="grid gap-3"
                >
                    {({ errors, processing }) => (
                        <>
                            <Label htmlFor="site">Operational Site</Label>
                            <select
                                id="site"
                                name="operational_site_id"
                                className="rounded-md border bg-background p-2"
                                required
                                defaultValue={source?.operational_site_id ?? ''}
                            >
                                <option disabled value="">
                                    Select a site
                                </option>
                                {sites.map((site) => (
                                    <option key={site.id} value={site.id}>
                                        {site.code} · {site.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.operational_site_id} />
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
                                <div key={name} className="grid gap-2">
                                    <Label htmlFor={name}>{label}</Label>
                                    <select
                                        id={name}
                                        name={name}
                                        required
                                        defaultValue=""
                                        className="rounded-md border bg-background p-2"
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
                                    <InputError message={errors[name]} />
                                </div>
                            ))}
                            <Label htmlFor="description">What happened?</Label>
                            <textarea
                                className="rounded-md border p-2"
                                name="description"
                                id="description"
                                defaultValue={source?.description}
                                rows={4}
                                maxLength={4000}
                                required
                            />
                            <InputError message={errors.description} />
                            <Button className="w-fit" disabled={processing}>
                                Record issue
                            </Button>
                        </>
                    )}
                </Form>
            ) : (
                <p>Add an Operational Site before recording an issue.</p>
            )}
            <Link
                className="underline"
                href={
                    source
                        ? feedback([organizationId, source.id])
                        : index(organizationId)
                }
            >
                {source ? 'Back to feedback' : 'Back to operational issues'}
            </Link>
        </main>
    );
}
