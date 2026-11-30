import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import RecordFields from '@/components/record-fields';
import type { CodedRecord } from '@/components/paired-farm-select';
import { show, update } from '@/routes/operational-sites';
export default function EditSite({
    organization,
    site,
}: {
    organization: { id: number; name: string };
    site: CodedRecord & { type: { name: string }; grower: CodedRecord };
}) {
    const farm = site.type.name === 'Farm';
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title="Edit Operational Site" />
            <Heading
                title="Edit Operational Site"
                description={site.grower.name + ' · ' + site.type.name}
            />
            <Form
                {...update.form([organization.id, site.id])}
                errorBag="editSite"
                className="grid gap-2"
            >
                {({ errors, processing }) => (
                    <>
                        <RecordFields
                            nameLabel="Operational Site name"
                            codeLabel={farm ? 'Site code' : undefined}
                            name={site.name}
                            code={site.code}
                            errors={errors}
                        />
                        <p className="text-sm text-muted-foreground">
                            {farm
                                ? 'A paired packing facility uses this site code.'
                                : 'Edit the site code on the paired farm.'}
                        </p>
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
