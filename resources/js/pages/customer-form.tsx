import { Form, Head, Link } from '@inertiajs/react';
import { PageContent, PageHeader, PageLayout } from '@/components/page-layout';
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
        <PageLayout>
            <Head title={title} />
            <PageHeader title={title} />
            <PageContent>
                <Form
                    {...(customer
                        ? update.form([organization.id, customer.id])
                        : store.form(organization.id))}
                    className="grid max-w-2xl gap-2"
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
            </PageContent>
        </PageLayout>
    );
}
