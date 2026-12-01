import { Head, Link } from '@inertiajs/react';
import GuideSections, { type GuideSection } from '@/components/guide-sections';
import Heading from '@/components/heading';

export default function HelpGuide({
    guide,
    sections,
    backLabel,
    backUrl,
}: {
    guide: { title: string; version: number };
    sections: GuideSection[];
    backLabel: string;
    backUrl: string;
}) {
    return (
        <main className="max-w-3xl space-y-6 p-6">
            <Head title={guide.title} />
            <Link href={backUrl} className="underline">
                {backLabel}
            </Link>
            <Heading
                title={guide.title}
                description={`AgriScope help · Version ${guide.version}`}
            />
            <GuideSections sections={sections} />
        </main>
    );
}
