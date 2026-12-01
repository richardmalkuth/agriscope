import { Form, Head } from '@inertiajs/react';
import GuideSections, { type GuideSection } from '@/components/guide-sections';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { publish } from '@/routes/platform/help';
type Guide = {
    id: number;
    title: string;
    version: number;
    audience: string;
    published_at: string | null;
    sections: GuideSection[];
};

export default function HelpPublications({ guides }: { guides: Guide[] }) {
    return (
        <main className="max-w-3xl space-y-6 p-6">
            <Head title="Help publications" />
            <Heading
                title="Help publications"
                description="Review each guide before publishing it to its audience across organizations."
            />
            {guides.map((guide) => (
                <details
                    key={guide.id}
                    className="space-y-4 rounded-md border p-4"
                >
                    <summary className="cursor-pointer">
                        <span className="font-semibold">{guide.title}</span>
                        <span className="block text-sm text-muted-foreground">
                            {guide.audience === 'staff'
                                ? 'Staff'
                                : 'Customer portal'}{' '}
                            · Version {guide.version} ·{' '}
                            {guide.published_at ? 'Published' : 'Draft'}
                        </span>
                    </summary>
                    <GuideSections sections={guide.sections} />
                    {!guide.published_at && (
                        <Form {...publish.form(guide.id)}>
                            {({ processing }) => (
                                <Button disabled={processing}>
                                    Approve and publish
                                </Button>
                            )}
                        </Form>
                    )}
                </details>
            ))}
        </main>
    );
}
