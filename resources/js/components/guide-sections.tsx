export type GuideSection = { anchor?: string; heading: string; body: string };

export default function GuideSections({
    sections,
}: {
    sections: GuideSection[];
}) {
    return (
        <ol className="list-decimal space-y-5 pl-6">
            {sections.map((section) => (
                <li
                    id={section.anchor}
                    className="scroll-mt-4 pl-1"
                    key={section.anchor ?? section.heading}
                >
                    <h3 className="font-semibold">{section.heading}</h3>
                    <p className="mt-1 leading-relaxed">{section.body}</p>
                </li>
            ))}
        </ol>
    );
}
