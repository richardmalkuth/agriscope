import { Form, Head, Link } from '@inertiajs/react';
import { PageContent, PageLayout } from '@/components/page-layout';
import { SearchableSelect } from '@/components/ui/searchable-select';
import CustomerPortalAccess from '@/components/customer-portal-access';
import type { PortalAccessProps } from '@/components/customer-portal-access';
import Heading from '@/components/heading';
import { DirectoryHeader } from '@/components/directory-layout';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store } from '@/routes/customers/contacts';
import { edit } from '@/routes/customers';

import {
    store as assignGrower,
    destroy as removeGrower,
} from '@/routes/customers/growers';

type Props = PortalAccessProps & {
    growers: { id: number; name: string; code: string; assigned: boolean }[];
    organization: { id: number; name: string };
    contacts: { id: number; name: string; email: string }[];
    customer: { id: number; name: string; created_at: string };
};

export default function Customer({
    organization,
    customer,
    contacts,
    growers,
    ...portalAccess
}: Props) {
    const assigned = growers.filter((grower) => grower.assigned);
    const available = growers.filter((grower) => !grower.assigned);
    return (
        <PageLayout>
            <Head title={customer.name} />
            <DirectoryHeader title={customer.name}>
                <Button asChild variant="outline">
                    <Link href={edit([organization.id, customer.id])}>
                        Edit customer
                    </Link>
                </Button>
            </DirectoryHeader>
            <PageContent>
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
                    <Heading variant="small" title="Assigned growers" />
                    {assigned.length ? (
                        <ul className="divide-y">
                            {assigned.map((grower) => (
                                <li
                                    key={grower.id}
                                    className="flex items-center justify-between gap-3 py-2"
                                >
                                    <span>
                                        {grower.name} ({grower.code})
                                    </span>
                                    <Form
                                        {...removeGrower.form([
                                            organization.id,
                                            customer.id,
                                            grower.id,
                                        ])}
                                        options={{ preserveScroll: true }}
                                    >
                                        {({ processing }) => (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                disabled={processing}
                                                aria-label={`Remove ${grower.name} (${grower.code})`}
                                            >
                                                Remove
                                            </Button>
                                        )}
                                    </Form>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p>No growers assigned.</p>
                    )}
                    {available.length > 0 && (
                        <Form
                            {...assignGrower.form([
                                organization.id,
                                customer.id,
                            ])}
                            options={{ preserveScroll: true }}
                            resetOnSuccess
                            className="grid gap-2"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <Label htmlFor="grower-id">Grower</Label>
                                    <SearchableSelect
                                        id="grower-id"
                                        name="grower_id"
                                        required
                                        placeholder="Select a grower"
                                        options={available.map((record) => ({
                                            value: record.id,
                                            label: `${record.code} · ${record.name}`,
                                        }))}
                                    />
                                    <InputError message={errors.grower_id} />
                                    <Button
                                        className="w-fit"
                                        disabled={processing}
                                    >
                                        Assign grower
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                    {growers.length === 0 && (
                        <p>
                            Create a grower in this organization to make it
                            available here.
                        </p>
                    )}
                </section>
                <section className="space-y-4">
                    <Heading variant="small" title="Contacts" />
                    {contacts.length ? (
                        <ul className="divide-y">
                            {contacts.map((contact) => (
                                <li key={contact.id} className="py-2">
                                    <strong>{contact.name}</strong>
                                    <div className="break-all">
                                        {contact.email}
                                    </div>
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
                                <Label htmlFor="contact-name">
                                    Contact name
                                </Label>
                                <Input
                                    id="contact-name"
                                    name="name"
                                    required
                                    maxLength={255}
                                />
                                <InputError message={errors.name} />
                                <Label htmlFor="contact-email">
                                    Email address
                                </Label>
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
                <CustomerPortalAccess
                    target={[organization.id, customer.id]}
                    {...portalAccess}
                />
            </PageContent>
        </PageLayout>
    );
}
