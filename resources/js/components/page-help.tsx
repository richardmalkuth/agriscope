import { Link } from '@inertiajs/react';
import { customer, staff } from '@/routes/help';

export type HelpLink = { anchor: string; heading: string };

export default function PageHelp({
    sections,
    organizationId,
    customerId,
}: {
    sections: HelpLink[];
    organizationId: number;
    customerId?: number;
}) {
    if (!sections.length) return null;

    return (
        <nav aria-label="Help for this page">
            <h2 className="font-semibold">Help for this page</h2>
            <ul>
                {sections.map((section) => {
                    const options = { query: { section: section.anchor } };
                    const href =
                        customerId === undefined
                            ? staff(organizationId, options)
                            : customer([organizationId, customerId], options);
                    return (
                        <li key={section.anchor}>
                            <Link className="underline" href={href}>
                                {section.heading}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
