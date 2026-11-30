import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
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
        <main className="max-w-2xl space-y-6 p-6">
            <Head title={title} />
            <Heading title={title} description={organization.name} />
            <Form
                {...(grower
                    ? update.form([organization.id, grower.id])
                    : store.form(organization.id))}
                errorBag={grower ? 'editGrower' : 'grower'}
                className="grid gap-2"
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
                        <Button disabled={processing} className="w-fit">
                            {grower ? 'Save grower' : title}
                        </Button>
                    </>
                )}
            </Form>
            <Link
                className="underline"
                href={
                    grower
                        ? show([organization.id, grower.id])
                        : index(organization.id)
                }
            >
                Cancel
            </Link>
        </main>
    );
}
