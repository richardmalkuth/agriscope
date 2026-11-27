import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import { index, show, store } from '@/routes/customers';

type Props = {
    organization: { id: number; name: string };
    customers: {
        data: { id: number; name: string }[];
        current_page: number;
        next_page_url: string | null;
    };
};

export default function Customers({ organization, customers }: Props) {
    const page = customers.current_page;

    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title="Customers" />
            <Heading title="Customers" description={organization.name} />
            <Form {...store.form(organization.id)} className="grid gap-2">
                {({ processing, errors }) => (
                    <>
                        <Label htmlFor="name">Customer name</Label>
                        <Input id="name" name="name" required maxLength={255} />
                        <InputError message={errors.name} />
                        <Button className="w-fit" disabled={processing}>
                            Create customer
                        </Button>
                    </>
                )}
            </Form>
            <section aria-label="Customer directory">
                {customers.data.length ? (
                    <ul className="divide-y">
                        {customers.data.map((customer) => (
                            <li key={customer.id} className="py-2">
                                <Link
                                    className="underline"
                                    href={show([organization.id, customer.id])}
                                >
                                    {customer.name}
                                </Link>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p>No customers on this page.</p>
                )}
                {(page > 1 || customers.next_page_url) && (
                    <nav
                        aria-label="Customer pages"
                        className="flex gap-4 py-2"
                    >
                        {page > 1 && (
                            <Link
                                className="underline"
                                href={index(organization.id, {
                                    query: { page: page - 1 },
                                })}
                            >
                                Previous
                            </Link>
                        )}
                        {customers.next_page_url && (
                            <Link
                                className="underline"
                                href={index(organization.id, {
                                    query: { page: page + 1 },
                                })}
                            >
                                Next
                            </Link>
                        )}
                    </nav>
                )}
            </section>
            <Link className="underline" href={dashboard()}>
                Back to dashboard
            </Link>
        </main>
    );
}
