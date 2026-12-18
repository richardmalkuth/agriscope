import { Form, Head, Link } from '@inertiajs/react';
import { PageLayout } from '@/components/page-layout';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { useState } from 'react';
import { DirectoryHeader } from '@/components/directory-layout';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import FacilityCodeFields from '@/components/facility-code-fields';
import type { CodedRecord } from '@/types';
import DirectoryTable from '@/components/directory-table';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { show, edit } from '@/routes/operational-sites';
import { save, remove } from '@/routes/operational-sites/assignments';

type Assignment = CodedRecord & {
    grower?: CodedRecord;
    pivot: {
        packing_house_code: string | null;
        production_ph_code: string | null;
    };
};
type Props = {
    organization: { id: number; name: string };
    site: CodedRecord & {
        box_farm_code: string | null;
        type: { name: string };
        grower: CodedRecord | null;
    };
    subFarms: { id: number; code: string | null; name: string }[];
    assignments: Assignment[];
    availableFarms: CodedRecord[];
};
export default function OperationalSite({
    organization,
    site,
    subFarms,
    assignments,
    availableFarms,
}: Props) {
    const [farmId, setFarmId] = useState('');
    const facility = site.type.name === 'Packing Facility';
    const selected = assignments.find((f) => String(f.id) === farmId);
    return (
        <PageLayout>
            <Head title={site.name} />
            <DirectoryHeader title={site.code + ' · ' + site.name}>
                <Button asChild>
                    <Link href={edit([organization.id, site.id])}>
                        Edit operational site
                    </Link>
                </Button>
            </DirectoryHeader>
            <dl className="grid grid-cols-[auto_1fr] gap-2">
                <dt>{facility ? 'Operating grower' : 'Grower'}</dt>
                <dd>
                    {site.grower
                        ? site.grower.code + ' · ' + site.grower.name
                        : 'Independent'}
                </dd>
                {!facility && (
                    <>
                        <dt>Box farm code</dt>
                        <dd>
                            {site.box_farm_code ??
                                (/^[0-9]{3}$/.test(site.code)
                                    ? site.code
                                    : '—')}
                        </dd>
                    </>
                )}
                <dt>Operational Site type</dt>
                <dd>{site.type.name}</dd>
            </dl>
            {subFarms.length > 0 && (
                <section className="space-y-3">
                    <Heading variant="small" title="Sub-farms" />
                    <DirectoryTable
                        label="Sub-farms"
                        columns={['Name', 'Sub-farm code']}
                    >
                        {subFarms.map((subFarm) => (
                            <tr key={subFarm.id}>
                                <td>{subFarm.name}</td>
                                <td>{subFarm.code ?? '—'}</td>
                            </tr>
                        ))}
                    </DirectoryTable>
                </section>
            )}
            <Heading
                variant="small"
                title={facility ? 'Farms served' : 'Packing facilities'}
            />
            <DirectoryTable
                label="Site assignments"
                columns={[
                    facility ? 'Farm' : 'Packing facility',
                    ...(facility ? ['Grower'] : []),
                    'Packing House Code (O)',
                    'Production PH Code (Q)',
                    ...(facility ? ['Actions'] : []),
                ]}
                empty={assignments.length ? undefined : 'No assignments yet.'}
            >
                {assignments.map((row) => (
                    <tr key={row.id}>
                        <td>
                            <Link
                                className="underline"
                                href={show([organization.id, row.id])}
                            >
                                {row.code} · {row.name}
                            </Link>
                        </td>
                        {facility && <td>{row.grower?.name}</td>}
                        <td>{row.pivot.packing_house_code ?? '—'}</td>
                        <td>{row.pivot.production_ph_code ?? '—'}</td>
                        {facility && (
                            <td>
                                <Form
                                    {...remove.form([
                                        organization.id,
                                        site.id,
                                        row.id,
                                    ])}
                                >
                                    <Button variant="outline" size="sm">
                                        Remove assignment
                                    </Button>
                                </Form>
                            </td>
                        )}
                    </tr>
                ))}
            </DirectoryTable>
            {facility && availableFarms.length > 0 && (
                <Form
                    {...save.form([organization.id, site.id])}
                    className="grid max-w-md gap-2"
                >
                    {({ errors, processing }) => (
                        <>
                            <Label htmlFor="farm_id">
                                Add or edit farm assignment
                            </Label>
                            <SearchableSelect
                                id="farm_id"
                                name="farm_id"
                                value={farmId}
                                onValueChange={setFarmId}
                                required
                                placeholder="Select a farm"
                                options={availableFarms.map((record) => ({
                                    value: record.id,
                                    label: `${record.code} · ${record.name}`,
                                }))}
                            />
                            <InputError message={errors.farm_id} />
                            <FacilityCodeFields
                                key={farmId}
                                site={selected?.pivot}
                                errors={errors}
                            />
                            <Button className="w-fit" disabled={processing}>
                                Save assignment
                            </Button>
                        </>
                    )}
                </Form>
            )}
        </PageLayout>
    );
}
