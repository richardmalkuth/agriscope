import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import { store } from '@/routes/platform/organizations';

type Props = {
    organizations: { id: number; name: string }[];
    created: string | null;
};

export default function PlatformOrganizations({
    organizations,
    created,
}: Props) {
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title="Manage organizations" />
            <Heading
                title="Manage organizations"
                description="Create an organization and appoint its first administrator."
            />
            <Form {...store.form()} resetOnSuccess className="grid gap-3">
                {({ errors, processing }) => (
                    <>
                        <Label htmlFor="name">Organization name</Label>
                        <Input id="name" name="name" required maxLength={255} />
                        <InputError message={errors.name} />
                        <Label htmlFor="administrator_email">
                            First administrator’s verified email
                        </Label>
                        <Input
                            id="administrator_email"
                            name="administrator_email"
                            type="email"
                            required
                            maxLength={255}
                        />
                        <InputError message={errors.administrator_email} />
                        <Button className="w-fit" disabled={processing}>
                            Create organization
                        </Button>
                    </>
                )}
            </Form>
            {created && (
                <p role="status">
                    {created} was created and its administrator was appointed.
                </p>
            )}
            <section>
                <Heading variant="small" title="Organizations" />
                <ul>
                    {organizations.map((organization) => (
                        <li className="border-b py-2" key={organization.id}>
                            {organization.name}
                        </li>
                    ))}
                </ul>
            </section>
            <Link href={dashboard()} className="underline">
                Back to dashboard
            </Link>
        </main>
    );
}
