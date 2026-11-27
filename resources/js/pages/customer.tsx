import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store } from '@/routes/customers/contacts';
import { index } from '@/routes/customers';

type Props = {
    organization: { id: number; name: string };
    contacts: { id: number; name: string; email: string }[];
    customer: { id: number; name: string; created_at: string };
};

export default function Customer({ organization, customer, contacts }: Props) {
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
            <section className="space-y-4">
                <Heading variant="small" title="Contacts" />
                {contacts.length ? (
                    <ul className="divide-y">
                        {contacts.map((contact) => (
                            <li key={contact.id} className="py-2">
                                <strong>{contact.name}</strong>
                                <div className="break-all">{contact.email}</div>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p>No contacts yet.</p>
                )}
                <Form
                    {...store.form([organization.id, customer.id])}
                    resetOnSuccess
                    className="grid gap-2"
                >
                    {({ processing, errors }) => (
                        <>
                            <Label htmlFor="contact-name">Contact name</Label>
                            <Input
                                id="contact-name"
                                name="name"
                                required
                                maxLength={255}
                            />
                            <InputError message={errors.name} />
                            <Label htmlFor="contact-email">Email address</Label>
                            <Input
                                id="contact-email"
                                name="email"
                                type="email"
                                required
                                maxLength={255}
                            />
                            <InputError message={errors.email} />
                            <Button className="w-fit" disabled={processing}>
                                Add contact
                            </Button>
                        </>
                    )}
                </Form>
            </section>
            <Link className="underline" href={index(organization.id)}>
                Back to customers
            </Link>
        </main>
    );
}
