import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import PairedFarmSelect from '@/components/paired-farm-select';
import type { CodedRecord } from '@/components/paired-farm-select';
import { Button } from '@/components/ui/button';
import { index, show, edit, updatePair } from '@/routes/operational-sites';

type Props = {
    organization: { id: number; name: string };
    site: CodedRecord & { type: { name: string }; grower: CodedRecord };
    pairedSite: CodedRecord | null;
    availableFarms: CodedRecord[];
};

export default function OperationalSite({
    organization,
    site,
    pairedSite,
    availableFarms,
}: Props) {
    const facility = site.type.name === 'Packing Facility';
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title={site.name} />
            <Heading title={site.name} description={organization.name} />
            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2">
                <dt>Grower</dt>
                <dd>
                    {site.grower.code} · {site.grower.name}
                </dd>
                <dt>Operational Site type</dt>
                <dd>{site.type.name}</dd>
                <dt>Site code</dt>
                <dd>{site.code}</dd>
                <dt>{facility ? 'Paired farm' : 'Paired packing facility'}</dt>
                <dd>
                    {pairedSite ? (
                        <Link
                            className="underline"
                            href={show([organization.id, pairedSite.id])}
                        >
                            {pairedSite.name}
                        </Link>
                    ) : (
                        'Awaiting packing facility'
                    )}
                </dd>
            </dl>
            <Button asChild variant="outline">
                <Link href={edit([organization.id, site.id])}>
                    Edit Operational Site
                </Link>
            </Button>
            {facility && availableFarms.length > 0 && (
                <Form
                    key={pairedSite?.id}
                    {...updatePair.form([organization.id, site.id])}
                    className="grid gap-2"
                >
                    {({ processing, errors }) => (
                        <>
                            <PairedFarmSelect
                                current={pairedSite ?? undefined}
                                farms={availableFarms}
                                error={errors.paired_farm_id}
                            />
                            <Button disabled={processing} className="w-fit">
                                Save paired farm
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
