import { Form, Head } from '@inertiajs/react';
import { PageHeader, PageLayout } from '@/components/page-layout';
import GuideSections, { type GuideSection } from '@/components/guide-sections';
import { Button } from '@/components/ui/button';
import { decline, publish } from '@/routes/platform/help';
type Guide = {
    id: number;
    title: string;
    version: number;
    audience: string;
    declined_at: string | null;
    published_at: string | null;
    sections: GuideSection[];
};

export default function HelpPublications({ guides }: { guides: Guide[] }) {
    return (
        <PageLayout>
            <Head title="Help publications" />
            <PageHeader
                title="Help publications"
                description="Review each guide before publishing it to its audience across organizations."
            />
            {guides.map((guide) => (
                <details
                    key={guide.id}
                    className="space-y-4 rounded-md border bg-card p-4"
                >
                    <summary className="cursor-pointer">
                        <span className="font-semibold">{guide.title}</span>
                        <span className="block text-sm text-muted-foreground">
                            {guide.audience === 'staff'
                                ? 'Staff'
                                : 'Customer portal'}{' '}
                            · Version {guide.version} ·{' '}
                            {guide.published_at
                                ? 'Published'
                                : guide.declined_at
                                  ? 'Declined'
                                  : 'Awaiting review'}
                        </span>
                    </summary>
                    <GuideSections sections={guide.sections} />
                    {!guide.published_at && !guide.declined_at && (
                        <div className="flex gap-2">
                            <Form {...publish.form(guide.id)}>
                                {({ processing }) => (
                                    <Button disabled={processing}>
                                        Approve and publish
                                    </Button>
                                )}
                            </Form>
                            {guide.version > 1 && (
                                <Form {...decline.form(guide.id)}>
                                    {({ processing }) => (
                                        <Button
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            Decline revision
                                        </Button>
                                    )}
                                </Form>
                            )}
                        </div>
                    )}
                </details>
            ))}
        </PageLayout>
    );
}
