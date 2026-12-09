import { Form, Head } from '@inertiajs/react';
import {
    DirectoryFormActions,
    DirectoryHeader,
} from '@/components/directory-layout';
import RecordFields from '@/components/record-fields';
import { index, show } from '@/routes/growers';
import { store, update } from '@/routes/operational-sites/growers';
export default function RecordForm({
    organization,
    grower,
}: {
    organization: { id: number; name: string };
    grower: { id: number; name: string; code: string } | null;
}) {
    const title = grower ? 'Edit grower' : 'Create grower';
    return (
        <main className="w-full max-w-2xl space-y-6 p-4 sm:p-6">
            <Head title={title} />
            <DirectoryHeader
                title={grower ? 'Edit ' + grower.name : title}
                organization={organization.name}
            />
            <Form
                {...(grower
                    ? update.form([organization.id, grower.id])
                    : store.form(organization.id))}
                errorBag={grower ? 'editGrower' : 'grower'}
                className="grid gap-2 rounded-lg border bg-card p-4 sm:p-6"
            >
                {({ errors, processing }) => (
                    <>
                        <RecordFields
                            nameLabel="Grower name"
                            name={grower?.name}
                            codeLabel="Grower code"
                            code={grower?.code}
                            errors={errors}
                        />
                        <DirectoryFormActions
                            label={grower ? 'Save changes' : title}
                            cancelUrl={
                                grower
                                    ? show.url([organization.id, grower.id])
                                    : index.url(organization.id)
                            }
                            processing={processing}
                        />
                    </>
                )}
            </Form>
        </main>
    );
}
