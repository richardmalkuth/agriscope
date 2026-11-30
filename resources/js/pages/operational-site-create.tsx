import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import PairedFarmSelect from '@/components/paired-farm-select';
import type { CodedRecord } from '@/components/paired-farm-select';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import RecordFields from '@/components/record-fields';
import { index, store } from '@/routes/operational-sites';
import { create as createGrower } from '@/routes/growers';
type Props = {
    organization: { id: number; name: string };
    growers: CodedRecord[];
    availableFarms: (CodedRecord & { grower_id: number })[];
    types: { id: number; name: string }[];
};
export default function CreateSite({
    organization,
    growers,
    types,
    availableFarms,
}: Props) {
    const [growerId, setGrowerId] = useState('');
    const [typeId, setTypeId] = useState('');
    const facility =
        types.find((type) => String(type.id) === typeId)?.name ===
        'Packing Facility';
    const farms = availableFarms.filter(
        (farm) => String(farm.grower_id) === growerId,
    );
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
                    before adding its first Operational Site.
                </p>
            )}
            {growers.length > 0 && (
                <Form {...store.form(organization.id)} className="grid gap-2">
                    {({ processing, errors }) => (
                        <>
                            <Label htmlFor="grower_id">Grower</Label>
                            <select
                                id="grower_id"
                                name="grower_id"
                                required
                                value={growerId}
                                onChange={(e) => setGrowerId(e.target.value)}
                                className="h-9 rounded-md border bg-background px-3 text-sm"
                            >
                                <option value="" disabled>
                                    Select a grower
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
                                errors={errors}
                            />
                            <Label htmlFor="operational_site_type_id">
                                Operational Site type
                            </Label>
                            <select
                                id="operational_site_type_id"
                                name="operational_site_type_id"
                                required
                                value={typeId}
                                onChange={(e) => setTypeId(e.target.value)}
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
                            <InputError
                                message={errors.operational_site_type_id}
                            />
                            {facility ? (
                                <>
                                    <PairedFarmSelect
                                        key={growerId}
                                        farms={farms}
                                        error={errors.paired_farm_id}
                                    />
                                    <p className="text-sm text-muted-foreground">
                                        {farms.length
                                            ? 'The facility uses its paired farm’s site code.'
                                            : 'Select a grower with an unpaired farm, or create the farm first.'}
                                    </p>
                                </>
                            ) : (
                                <>
                                    <Label htmlFor="code">Site code</Label>
                                    <Input
                                        id="code"
                                        name="code"
                                        required
                                        maxLength={64}
                                    />
                                    <InputError message={errors.code} />
                                </>
                            )}
                            <Button
                                className="w-fit"
                                disabled={
                                    processing || (facility && !farms.length)
                                }
                            >
                                Create Operational Site
                            </Button>
                        </>
                    )}
                </Form>
            )}
            <Link className="underline" href={index(organization.id)}>
                Back to Operational Sites
            </Link>
        </main>
    );
}
