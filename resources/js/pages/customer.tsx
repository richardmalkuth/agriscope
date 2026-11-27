import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { index } from '@/routes/customers';

type Props = {
    organization: { id: number; name: string };
    customer: { id: number; name: string; created_at: string };
};

export default function Customer({ organization, customer }: Props) {
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title={customer.name} />
            <Heading title={customer.name} description={organization.name} />
            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2">
                <dt>Customer ID</dt>
                <dd>{customer.id}</dd>
                <dt>Created</dt>
                <dd>
                    <time dateTime={customer.created_at}>
                        {new Date(customer.created_at).toLocaleDateString()}
                    </time>
                </dd>
            </dl>
            <Link className="underline" href={index(organization.id)}>
                Back to customers
            </Link>
        </main>
    );
}
