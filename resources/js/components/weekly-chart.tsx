import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Column = {
    week: string;
    href?: string;
    label: string;
    plot: ReactNode;
    values: [string, string];
    incomplete?: boolean;
};

export default function WeeklyChart({
    ticks,
    columns,
    labels,
    overlay,
    legend,
}: {
    ticks: string[];
    columns: Column[];
    labels: [string, string];
    overlay?: ReactNode;
    legend: ReactNode;
}) {
    return (
        <div className="@container min-w-0 p-3 sm:p-5">
            <div className="mb-6 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-muted-foreground">
                {legend}
            </div>
            <div
                tabIndex={0}
                role="region"
                aria-label="Weekly chart"
                className="max-w-full overflow-x-auto"
            >
                <div className="relative min-w-max pt-2 pb-1 pl-12 text-[10px] leading-4 tracking-tight tabular-nums @lg:pl-14 @lg:text-xs">
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-x-0 top-2 h-40"
                    >
                        {ticks.map((tick, index) => (
                            <div
                                key={tick}
                                className="absolute right-0 left-12 border-t border-dashed last:border-solid @lg:left-14"
                                style={{
                                    top: `${(index / (ticks.length - 1)) * 100}%`,
                                }}
                            >
                                <span className="absolute right-full -translate-y-1/2 pr-2 whitespace-nowrap text-muted-foreground">
                                    {tick}
                                </span>
                            </div>
                        ))}
                        <div className="absolute inset-y-0 right-0 left-12 @lg:left-14">
                            {overlay}
                        </div>
                    </div>
                    <div
                        aria-hidden="true"
                        className="absolute top-42 left-0 grid w-12 gap-1 pt-3 text-muted-foreground @lg:w-14"
                    >
                        <span>Week</span>
                        <span>{labels[0]}</span>
                        <span>{labels[1]}</span>
                    </div>
                    <ol className="grid min-w-[16.5rem] auto-cols-fr grid-flow-col">
                        {columns.map(
                            ({
                                week,
                                href,
                                label,
                                plot,
                                values,
                                incomplete,
                            }) => {
                                const content = (
                                    <>
                                        <div
                                            aria-hidden="true"
                                            className="relative h-40"
                                        >
                                            {plot}
                                        </div>
                                        <div className="grid gap-1 px-0.5 pt-3 text-center">
                                            <span className="font-medium">
                                                <span className="sr-only">
                                                    {week.slice(0, 5)}
                                                </span>
                                                {week.slice(5)}
                                                {incomplete && (
                                                    <span className="text-amber-700 dark:text-amber-300">
                                                        *
                                                    </span>
                                                )}
                                            </span>
                                            <span className="text-muted-foreground">
                                                {values[0]}
                                            </span>
                                            <span className="font-semibold">
                                                {values[1]}
                                            </span>
                                        </div>
                                    </>
                                );
                                return (
                                    <li key={week}>
                                        {href ? (
                                            <Link
                                                href={href}
                                                aria-label={label}
                                                title={label}
                                                className="block rounded-md hover:bg-muted/40 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring"
                                            >
                                                {content}
                                            </Link>
                                        ) : (
                                            <div
                                                className="text-muted-foreground"
                                                aria-label={label}
                                                role="group"
                                            >
                                                {content}
                                            </div>
                                        )}
                                    </li>
                                );
                            },
                        )}
                    </ol>
                </div>
            </div>
            <p className="mt-3 text-xs text-muted-foreground">
                Select a reporting week to open its report.
            </p>
        </div>
    );
}

export function ChartKey({
    color,
    children,
}: {
    color: string;
    children: ReactNode;
}) {
    return (
        <span className="inline-flex items-center gap-1.5">
            <span
                aria-hidden="true"
                className={cn('size-2.5 rounded-sm', color)}
            />
            {children}
        </span>
    );
}
