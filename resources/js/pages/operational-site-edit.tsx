import { Form, Head, Link } from '@inertiajs/react';
import { Label } from '@/components/ui/label';
import InputError from '@/components/input-error';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import RecordFields from '@/components/record-fields';
import type { CodedRecord } from '@/types';
import { show, update } from '@/routes/operational-sites';
export default function EditSite({
    organization,
    site,
    growers,
}: {
    organization: { id: number; name: string };
    growers: CodedRecord[];
    site: CodedRecord & {
        type: { name: string };
        grower: CodedRecord | null;
    };
}) {
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title="Edit Operational Site" />
            <Heading
                title="Edit Operational Site"
                description={
                    (site.grower?.name ?? 'Independent') +
                    ' · ' +
                    site.type.name
                }
            />
            <Form
                {...update.form([organization.id, site.id])}
                errorBag="editSite"
                className="grid gap-2"
            >
                {({ errors, processing }) => (
                    <>
                        {site.type.name === 'Packing Facility' && (
                            <>
                                <Label htmlFor="grower_id">
                                    Operating grower
                                </Label>
                                <select
                                    name="grower_id"
                                    id="grower_id"
                                    defaultValue={site.grower?.id ?? ''}
                                    className="h-9 rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">
                                        Independent facility
                                    </option>
                                    {growers.map((grower) => (
                                        <option
                                            key={grower.id}
                                            value={grower.id}
                                        >
                                            {grower.code} · {grower.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.grower_id} />
                            </>
                        )}
                        <RecordFields
                            nameLabel="Operational Site name"
                            codeLabel="Site code"
                            name={site.name}
                            code={site.code}
                            errors={errors}
                        />
                        <Button className="w-fit" disabled={processing}>
                            Save Operational Site
                        </Button>
                    </>
                )}
            </Form>
            <Link className="underline" href={show([organization.id, site.id])}>
                Back to site details
            </Link>
        </main>
    );
}
