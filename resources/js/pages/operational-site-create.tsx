import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import type { CodedRecord } from '@/types';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import RecordFields from '@/components/record-fields';
import { index, store } from '@/routes/operational-sites';
import { create as createGrower } from '@/routes/growers';
type Props = {
    organization: { id: number; name: string };
    growers: CodedRecord[];
    types: { id: number; name: string }[];
};
export default function CreateSite({ organization, growers, types }: Props) {
    const [typeId, setTypeId] = useState('');
    const facility =
        types.find((type) => String(type.id) === typeId)?.name ===
        'Packing Facility';
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title="Create Operational Site" />
            <Heading
                title="Create Operational Site"
                description={organization.name}
            />
            {!growers.length && (
                <p>
                    <Link
                        className="underline"
                        href={createGrower(organization.id)}
                    >
                        Create a grower
                    </Link>{' '}
                    before adding a farm.
                </p>
            )}
            <Form {...store.form(organization.id)} className="grid gap-2">
                {({ processing, errors }) => (
                    <>
                        <Label htmlFor="operational_site_type_id">
                            Operational Site type
                        </Label>
                        <select
                            id="operational_site_type_id"
                            name="operational_site_type_id"
                            required
                            value={typeId}
                            onChange={(event) => setTypeId(event.target.value)}
                            className="h-9 rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="" disabled>
                                Select a type
                            </option>
                            {types.map((type) => (
                                <option value={type.id} key={type.id}>
                                    {type.name}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.operational_site_type_id} />
                        <Label htmlFor="grower_id">Grower</Label>
                        <select
                            id="grower_id"
                            name="grower_id"
                            required={!facility}
                            defaultValue=""
                            className="h-9 rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="" disabled={!facility}>
                                {facility
                                    ? 'Independent facility'
                                    : 'Select a grower'}
                            </option>
                            {growers.map((g) => (
                                <option key={g.id} value={g.id}>
                                    {g.code} · {g.name}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.grower_id} />
                        <RecordFields
                            nameLabel="Operational Site name"
                            codeLabel="Site code"
                            errors={errors}
                        />
                        <Button className="w-fit" disabled={processing}>
                            Create Operational Site
                        </Button>
                    </>
                )}
            </Form>
            <Link className="underline" href={index(organization.id)}>
                Back to Operational Sites
            </Link>
        </main>
    );
}
