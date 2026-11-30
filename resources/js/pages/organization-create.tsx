import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, store } from '@/routes/platform/organizations';
export default function CreateOrganization() {
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title="Create organization" />
            <Heading title="Create organization" />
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
            <Link className="underline" href={index()}>
                Back to organizations
            </Link>
        </main>
    );
}
