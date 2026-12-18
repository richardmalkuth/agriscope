import { Form, Head, Link } from '@inertiajs/react';
import { PageContent, PageLayout } from '@/components/page-layout';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { useState } from 'react';
import type { CodedRecord } from '@/types';
import {
    DirectoryFormActions,
    DirectoryHeader,
} from '@/components/directory-layout';
import { Input } from '@/components/ui/input';
import InputError from '@/components/input-error';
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
        <PageLayout>
            <Head title="Create Operational Site" />
            <DirectoryHeader title={'Create Operational Site'} />
            <PageContent>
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
                <Form
                    {...store.form(organization.id)}
                    className="grid max-w-2xl gap-2"
                >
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
                                onChange={(event) =>
                                    setTypeId(event.target.value)
                                }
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
                            <Label htmlFor="grower_id">Grower</Label>
                            <SearchableSelect
                                id="grower_id"
                                name="grower_id"
                                required={!facility}
                                placeholder="Select a grower"
                                options={[
                                    ...(facility
                                        ? [
                                              {
                                                  value: '',
                                                  label: 'Independent facility',
                                              },
                                          ]
                                        : []),
                                    ...growers.map((record) => ({
                                        value: record.id,
                                        label: `${record.code} · ${record.name}`,
                                    })),
                                ]}
                            />
                            <InputError message={errors.grower_id} />
                            {typeId && !facility && (
                                <>
                                    <Label htmlFor="box_farm_code">
                                        Box farm code (3 digits)
                                    </Label>
                                    <Input
                                        id="box_farm_code"
                                        name="box_farm_code"
                                        inputMode="numeric"
                                        pattern="[0-9]{3}"
                                        maxLength={3}
                                    />
                                    <InputError
                                        message={errors.box_farm_code}
                                    />
                                </>
                            )}
                            <RecordFields
                                nameLabel="Operational Site name"
                                codeLabel="Site code"
                                errors={errors}
                            />
                            <DirectoryFormActions
                                label={'Create Operational Site'}
                                cancelUrl={index.url(organization.id)}
                                processing={processing}
                            />
                        </>
                    )}
                </Form>
            </PageContent>
        </PageLayout>
    );
}
