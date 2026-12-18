import { Form, Head, Link } from '@inertiajs/react';
import { PageContent, PageHeader, PageLayout } from '@/components/page-layout';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { index, store } from '@/routes/access-requests';
export default function CreateRequest({
    organization,
}: {
    organization: { id: number; name: string };
}) {
    return (
        <PageLayout>
            <Head title="Request an access change" />
            <PageHeader title="Request an access change" />
            <PageContent>
                <Form
                    {...store.form(organization.id)}
                    resetOnSuccess
                    className="grid max-w-2xl gap-2"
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
            </PageContent>
        </PageLayout>
    );
}
