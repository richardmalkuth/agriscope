import { Form, Head, Link } from '@inertiajs/react';
import { PageContent, PageHeader, PageLayout } from '@/components/page-layout';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { GuideSection } from '@/components/guide-sections';
import { index, store } from '@/routes/help/revisions';

export default function HelpRevisionCreate({
    guide,
}: {
    guide: {
        id: number;
        title: string;
        version: number;
        audience: string;
        sections: GuideSection[];
    };
}) {
    return (
        <PageLayout>
            <Head title="Draft guide revision" />
            <PageHeader
                title="Draft guide revision"
                description={`Editing the ${guide.audience === 'staff' ? 'staff' : 'customer'} guide from version ${guide.version}. Use examples suitable for every organization.`}
                actions={
                    <Link className="underline" href={index()}>
                        Guide revisions
                    </Link>
                }
            />
            <PageContent>
                <Form
                    {...store.form(guide.id)}
                    className="grid max-w-2xl gap-5"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="title">Guide title</Label>
                                <Input
                                    id="title"
                                    name="title"
                                    defaultValue={guide.title}
                                    required
                                    maxLength={255}
                                />
                                <InputError message={errors.title} />
                            </div>
                            {guide.sections.map((section, i) => (
                                <fieldset
                                    key={i}
                                    className="grid gap-2 rounded-md border p-4"
                                >
                                    <legend className="px-1">
                                        Section {i + 1}
                                    </legend>
                                    <Label htmlFor={`heading-${i}`}>
                                        Heading
                                    </Label>
                                    <Input
                                        id={`heading-${i}`}
                                        name={`sections[${i}][heading]`}
                                        defaultValue={section.heading}
                                        required
                                        maxLength={255}
                                    />
                                    <InputError
                                        message={
                                            errors[`sections.${i}.heading`]
                                        }
                                    />
                                    <Label htmlFor={`body-${i}`}>
                                        Instructions
                                    </Label>
                                    <textarea
                                        id={`body-${i}`}
                                        name={`sections[${i}][body]`}
                                        defaultValue={section.body}
                                        required
                                        rows={4}
                                        maxLength={4000}
                                        className="rounded-md border p-2"
                                    />
                                    <InputError
                                        message={errors[`sections.${i}.body`]}
                                    />
                                </fieldset>
                            ))}
                            <InputError
                                message={errors.revision || errors.sections}
                            />
                            <Button className="w-fit" disabled={processing}>
                                Submit for review
                            </Button>
                        </>
                    )}
                </Form>
            </PageContent>
        </PageLayout>
    );
}
