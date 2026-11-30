import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { index, store } from '@/routes/access-requests';
export default function CreateRequest({
    organization,
}: {
    organization: { id: number; name: string };
}) {
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title="Request an access change" />
            <Heading
                title="Request an access change"
                description={organization.name}
            />
            <Form
                {...store.form(organization.id)}
                resetOnSuccess
                className="grid gap-2"
            >
                {({ processing, errors }) => (
                    <>
                        <label htmlFor="description">
                            What work do you need to do?
                        </label>
                        <textarea
                            className="rounded border p-2"
                            id="description"
                            name="description"
                            maxLength={255}
                            required
                        />
                        <InputError message={errors.description} />
                        <Button className="w-fit" disabled={processing}>
                            Submit change request
                        </Button>
                    </>
                )}
            </Form>
            <Link className="underline" href={index()}>
                Back to invitations and access changes
            </Link>
        </main>
    );
}
