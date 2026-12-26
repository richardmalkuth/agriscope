import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, ClipboardCheck, Boxes, Users } from 'lucide-react';
import { dashboard, login, register } from '@/routes';

export default function Welcome() {
    const { auth } = usePage().props;
    return (
        <main className="min-h-screen bg-[#f7f8f0] text-[#163d32]">
            <Head title="AgriScope" />
            <div className="mx-auto max-w-7xl px-5 sm:px-10">
                <header className="flex items-center justify-between border-b border-[#163d32]/15 py-6">
                    <div className="flex items-center gap-3 text-xl font-semibold tracking-tight">
                        <img src="/favicon.svg" width="36" height="36" alt="" />
                        AgriScope
                    </div>
                    <Link
                        className="text-sm font-semibold hover:underline"
                        href={auth.user ? dashboard() : login()}
                    >
                        {auth.user ? 'Dashboard' : 'Log in'} ↗
                    </Link>
                </header>
                <section className="grid items-center gap-10 py-14 lg:grid-cols-[2fr_3fr] lg:py-24">
                    <div>
                        <p className="mb-5 text-xs font-bold tracking-[0.17em] text-[#507249] uppercase">
                            Banana operations demo
                        </p>
                        <h1 className="text-5xl leading-[1.04] font-semibold tracking-tight text-balance sm:text-6xl">
                            From packing house to weekly report
                        </h1>
                        <p className="mt-6 max-w-md text-lg leading-relaxed text-[#486359]">
                            Track boxes against farm targets, investigate fruit
                            defects and share inspection results with the
                            customers who received the fruit.
                        </p>
                        <Link
                            className="mt-7 inline-flex items-center gap-4 rounded-full bg-[#154c39] px-6 py-3 font-semibold text-white hover:bg-[#20684f]"
                            href={auth.user ? dashboard() : register()}
                        >
                            {auth.user
                                ? 'Open dashboard'
                                : 'Create demo account'}
                            <ArrowRight size={18} />
                        </Link>
                        <p className="mt-4 max-w-md text-sm text-[#486359]">
                            The shared demo uses fictional records. Use the
                            provided samples and keep real business data
                            private.
                        </p>
                    </div>
                    <figure className="min-w-0 rounded-2xl bg-[#dce8d3] p-3 sm:p-5">
                        <a
                            href="/demo-dashboard.jpg"
                            aria-label="Enlarge the sample farm dashboard"
                        >
                            <img
                                src="/demo-dashboard.jpg"
                                alt="AgriScope weekly production and inspection dashboard with fictional farm data"
                                className="w-full rounded-lg shadow-lg"
                                width="1440"
                                height="1024"
                            />
                        </a>
                    </figure>
                </section>
                <section className="border-t border-[#163d32]/15 py-12">
                    <h2 className="mb-7 text-3xl font-semibold tracking-tight">
                        Choose your role at registration
                    </h2>
                    <div className="grid gap-5 sm:grid-cols-3">
                        {[
                            {
                                icon: Boxes,
                                name: 'Encoder',
                                copy: 'Download a populated spreadsheet, preview the rows and confirm the quantities.',
                            },
                            {
                                icon: ClipboardCheck,
                                name: 'Manager',
                                copy: 'Compare farms, review recurring defects and assign a corrective task.',
                            },
                            {
                                icon: Users,
                                name: 'Customer',
                                copy: 'Review published inspection results for your assigned fictional customer.',
                            },
                        ].map(({ icon: Icon, name, copy }) => (
                            <article
                                key={name}
                                className="rounded-2xl border border-[#163d32]/15 bg-white/60 p-6"
                            >
                                <Icon
                                    aria-hidden
                                    className="mb-6 text-[#507249]"
                                />
                                <h3 className="text-lg font-semibold">
                                    {name}
                                </h3>
                                <p className="mt-2 text-[#486359]">{copy}</p>
                            </article>
                        ))}
                    </div>
                </section>
            </div>
        </main>
    );
}
