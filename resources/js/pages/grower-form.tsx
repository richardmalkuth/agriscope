import { Form, Head } from '@inertiajs/react';
import { PageContent, PageLayout } from '@/components/page-layout';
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
        <PageLayout>
            <Head title={title} />
            <DirectoryHeader title={grower ? 'Edit ' + grower.name : title} />
            <PageContent>
                <Form
                    {...(grower
                        ? update.form([organization.id, grower.id])
                        : store.form(organization.id))}
                    errorBag={grower ? 'editGrower' : 'grower'}
                    className="grid max-w-2xl gap-2"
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
            </PageContent>
        </PageLayout>
    );
}
