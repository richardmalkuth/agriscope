import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import RecordFields from '@/components/record-fields';
import { index, show } from '@/routes/customers';
import { store, update } from '@/routes/customers';
export default function RecordForm({
    organization,
    customer,
}: {
    organization: { id: number; name: string };
    customer: { id: number; name: string } | null;
}) {
    const title = customer ? 'Edit customer' : 'Create customer';
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title={title} />
            <Heading title={title} description={organization.name} />
            <Form
                {...(customer
                    ? update.form([organization.id, customer.id])
                    : store.form(organization.id))}
                className="grid gap-2"
            >
                {({ errors, processing }) => (
                    <>
                        <RecordFields
                            nameLabel="Customer name"
                            name={customer?.name}
                            errors={errors}
                        />
                        <Button disabled={processing} className="w-fit">
                            {customer ? 'Save customer' : title}
                        </Button>
                    </>
                )}
            </Form>
            <Link
                className="underline"
                href={
                    customer
                        ? show([organization.id, customer.id])
                        : index(organization.id)
                }
            >
                Cancel
            </Link>
        </main>
    );
}
