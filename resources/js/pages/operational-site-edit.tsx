import { Form, Head } from '@inertiajs/react';
import { PageContent, PageLayout } from '@/components/page-layout';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import InputError from '@/components/input-error';
import {
    DirectoryFormActions,
    DirectoryHeader,
} from '@/components/directory-layout';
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
        box_farm_code: string | null;
    };
}) {
    return (
        <PageLayout>
            <Head title="Edit Operational Site" />
            <DirectoryHeader title={'Edit ' + site.name} />
            <PageContent>
                <Form
                    {...update.form([organization.id, site.id])}
                    errorBag="editSite"
                    className="grid max-w-2xl gap-2"
                >
                    {({ errors, processing }) => (
                        <>
                            {site.type.name === 'Packing Facility' && (
                                <>
                                    <Label htmlFor="grower_id">
                                        Operating grower
                                    </Label>
                                    <SearchableSelect
                                        id="grower_id"
                                        name="grower_id"
                                        defaultValue={site.grower?.id ?? ''}
                                        placeholder="Independent facility"
                                        options={[
                                            {
                                                value: '',
                                                label: 'Independent facility',
                                            },
                                            ...growers.map((record) => ({
                                                value: record.id,
                                                label: `${record.code} · ${record.name}`,
                                            })),
                                        ]}
                                    />
                                    <InputError message={errors.grower_id} />
                                </>
                            )}
                            {site.type.name === 'Farm' && (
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
                                        defaultValue={
                                            site.box_farm_code ??
                                            (/^[0-9]{3}$/.test(site.code)
                                                ? site.code
                                                : '')
                                        }
                                    />
                                    <InputError
                                        message={errors.box_farm_code}
                                    />
                                </>
                            )}
                            <RecordFields
                                nameLabel="Operational Site name"
                                codeLabel="Site code"
                                name={site.name}
                                code={site.code}
                                errors={errors}
                            />
                            <DirectoryFormActions
                                label={'Save changes'}
                                cancelUrl={show.url([organization.id, site.id])}
                                processing={processing}
                            />
                        </>
                    )}
                </Form>
            </PageContent>
        </PageLayout>
    );
}
