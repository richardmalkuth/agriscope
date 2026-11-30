import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import PairedFarmSelect from '@/components/paired-farm-select';
import type { CodedRecord } from '@/components/paired-farm-select';
import {
    store as storeGrower,
    update as updateGrower,
} from '@/routes/operational-sites/growers';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import { index, show, store } from '@/routes/operational-sites';

type Props = {
    organization: { id: number; name: string };
    growers: CodedRecord[];
    availableFarms: (CodedRecord & { grower_id: number })[];
    types: { id: number; name: string }[];
    sites: {
        data: (CodedRecord & { grower: CodedRecord; type: { name: string } })[];
        current_page: number;
        next_page_url: string | null;
    };
};

export default function OperationalSites({
    organization,
    sites,
    types,
    growers,
    availableFarms,
}: Props) {
    const [growerId, setGrowerId] = useState('');
    const [editingGrowerId, setEditingGrowerId] = useState('');
    const editingGrower = growers.find(
        (grower) => String(grower.id) === editingGrowerId,
    );
    const [typeId, setTypeId] = useState('');
    const facility =
        types.find((type) => String(type.id) === typeId)?.name ===
        'Packing Facility';
    const farms = availableFarms.filter(
        (farm) => String(farm.grower_id) === growerId,
    );
    const page = sites.current_page;

    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title="Operational Sites" />
            <Heading
                title="Operational Sites"
                description={organization.name}
            />
            <details open={growers.length === 0 || undefined}>
                <summary className="cursor-pointer font-medium">
                    Add grower
                </summary>
                <Form
                    {...storeGrower.form(organization.id)}
                    errorBag="grower"
                    resetOnSuccess
                    className="mt-3 grid gap-2"
                >
                    {({ processing, errors }) => (
                        <>
                            <Label htmlFor="grower-name">Grower name</Label>
                            <Input
                                id="grower-name"
                                name="name"
                                required
                                maxLength={255}
                            />
                            <InputError message={errors.name} />
                            <Label htmlFor="grower-code">Grower code</Label>
                            <Input
                                id="grower-code"
                                name="code"
                                required
                                maxLength={64}
                            />
                            <InputError message={errors.code} />
                            <Button className="w-fit" disabled={processing}>
                                Create grower
                            </Button>
                        </>
                    )}
                </Form>
            </details>
            {growers.length > 0 && (
                <details>
                    <summary className="cursor-pointer font-medium">
                        Edit grower
                    </summary>
                    <div className="mt-3 grid gap-2">
                        <Label htmlFor="edit-grower">Grower to edit</Label>
                        <select
                            id="edit-grower"
                            value={editingGrowerId}
                            onChange={(event) =>
                                setEditingGrowerId(event.target.value)
                            }
                            className="h-9 rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="">Select a grower</option>
                            {growers.map((grower) => (
                                <option key={grower.id} value={grower.id}>
                                    {grower.code} · {grower.name}
                                </option>
                            ))}
                        </select>
                        {editingGrower && (
                            <Form
                                key={editingGrower.id}
                                {...updateGrower.form([
                                    organization.id,
                                    editingGrower.id,
                                ])}
                                errorBag="editGrower"
                                options={{ preserveScroll: true }}
                                className="grid gap-2"
                            >
                                {({
                                    processing,
                                    errors,
                                    recentlySuccessful,
                                }) => (
                                    <>
                                        <Label htmlFor="edit-grower-name">
                                            Grower name
                                        </Label>
                                        <Input
                                            id="edit-grower-name"
                                            name="name"
                                            defaultValue={editingGrower.name}
                                            required
                                            maxLength={255}
                                        />
                                        <InputError message={errors.name} />
                                        <Label htmlFor="edit-grower-code">
                                            Grower code
                                        </Label>
                                        <Input
                                            id="edit-grower-code"
                                            name="code"
                                            defaultValue={editingGrower.code}
                                            required
                                            maxLength={64}
                                        />
                                        <InputError message={errors.code} />
                                        <Button
                                            className="w-fit"
                                            disabled={processing}
                                        >
                                            Save grower
                                        </Button>
                                        {recentlySuccessful && (
                                            <p role="status">Grower saved.</p>
                                        )}
                                    </>
                                )}
                            </Form>
                        )}
                    </div>
                </details>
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
                            <Label htmlFor="name">Operational Site name</Label>
                            <Input
                                id="name"
                                name="name"
                                required
                                maxLength={255}
                            />
                            <InputError message={errors.name} />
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
            <section aria-label="Operational Site directory">
                {sites.data.length ? (
                    <ul className="divide-y">
                        {sites.data.map((site) => (
                            <li key={site.id} className="py-2">
                                <Link
                                    className="underline"
                                    href={show([organization.id, site.id])}
                                >
                                    {site.name}
                                </Link>
                                <span className="ml-3 text-sm text-muted-foreground">
                                    {site.type.name} · {site.code} ·{' '}
                                    {site.grower.name}
                                </span>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p>No Operational Sites on this page.</p>
                )}
                {(page > 1 || sites.next_page_url) && (
                    <nav
                        aria-label="Operational Site pages"
                        className="flex gap-4 py-2"
                    >
                        {page > 1 && (
                            <Link
                                className="underline"
                                href={index(organization.id, {
                                    query: { page: page - 1 },
                                })}
                            >
                                Previous
                            </Link>
                        )}
                        {sites.next_page_url && (
                            <Link
                                className="underline"
                                href={index(organization.id, {
                                    query: { page: page + 1 },
                                })}
                            >
                                Next
                            </Link>
                        )}
                    </nav>
                )}
            </section>
            <Link className="underline" href={dashboard()}>
                Back to dashboard
            </Link>
        </main>
    );
}
