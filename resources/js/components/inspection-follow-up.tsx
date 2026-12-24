import { Link } from '@inertiajs/react';
import { ArrowRight, ClipboardCheck, Clock3, ListTodo } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import { show } from '@/routes/issues';
import { index as tasks } from '@/routes/issues/tasks';

export type FollowUp = {
    open: number;
    overdue: number;
    pendingVerification: number;
    overdueTasks: {
        id: number;
        issueId: number;
        action: string;
        farm: string;
        dueDate: string;
        status: string;
    }[];
    recentIssues: {
        id: number;
        farm: string;
        reportingWeek: string;
        category: string;
        severity: string;
        description: string;
    }[];
};

export default function InspectionFollowUp({
    organizationId,
    data,
}: {
    organizationId: number;
    data: FollowUp;
}) {
    const indicators = [
        {
            label: 'Open tasks',
            count: data.open,
            icon: ListTodo,
            query: { scope: 'open' },
        },
        {
            label: 'Overdue tasks',
            count: data.overdue,
            icon: Clock3,
            query: { scope: 'open', overdue: 1 },
            attention: data.overdue > 0,
        },
        {
            label: 'Pending verification',
            count: data.pendingVerification,
            icon: ClipboardCheck,
            query: { scope: 'review' },
        },
    ];

    return (
        <section
            aria-labelledby="inspection-follow-up-heading"
            className="rounded-xl border bg-card"
        >
            <header className="border-b p-4 sm:p-5">
                <h2
                    id="inspection-follow-up-heading"
                    className="text-lg font-semibold"
                >
                    Inspection follow-up
                </h2>
                <p className="text-sm text-muted-foreground">
                    All farms and reporting weeks
                </p>
            </header>
            <div className="grid gap-3 p-4 sm:grid-cols-3 sm:p-5">
                {indicators.map(
                    ({ label, count, icon: Icon, query, attention }) => (
                        <Link
                            key={label}
                            href={tasks(organizationId, { query })}
                            className="group flex min-w-0 flex-col gap-3 rounded-lg border bg-background p-3.5 transition-colors hover:border-foreground/30 hover:bg-muted/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span
                                    className={cn(
                                        'rounded-md bg-muted p-2 text-muted-foreground',
                                        attention &&
                                            'bg-destructive/10 text-destructive',
                                    )}
                                >
                                    <Icon
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                </span>
                                <ArrowRight
                                    aria-hidden="true"
                                    className="size-4 text-muted-foreground group-hover:text-foreground"
                                />
                            </div>
                            <div>
                                <p className="text-sm font-medium text-muted-foreground">
                                    {label}
                                </p>
                                <p className="text-2xl font-semibold tracking-tight tabular-nums">
                                    {count.toLocaleString()}
                                </p>
                            </div>
                        </Link>
                    ),
                )}
            </div>
            <div className="border-t px-4 pb-3 sm:px-5">
                <div className="flex flex-wrap items-center justify-between gap-2 pt-4 pb-2">
                    <h3 className="text-sm font-semibold">
                        Overdue corrective tasks
                    </h3>
                    {data.overdue > 0 && (
                        <Link
                            className="text-sm font-medium hover:underline"
                            href={tasks(organizationId, {
                                query: { scope: 'open', overdue: 1 },
                            })}
                        >
                            View all overdue tasks
                        </Link>
                    )}
                </div>
                {data.overdueTasks.length === 0 ? (
                    <p className="pb-2 text-sm text-muted-foreground">
                        No overdue corrective tasks.
                    </p>
                ) : (
                    <ul className="divide-y">
                        {data.overdueTasks.map((task) => (
                            <li key={task.id}>
                                <Link
                                    href={show([organizationId, task.issueId])}
                                    className="group flex items-center justify-between gap-3 rounded-md py-3 hover:bg-muted/50 focus-visible:outline-2 focus-visible:outline-ring"
                                >
                                    <div className="min-w-0">
                                        <p className="text-sm font-medium">
                                            {task.action}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {task.farm} · {task.status} · Task #
                                            {task.id}
                                        </p>
                                    </div>
                                    <span className="shrink-0 text-xs font-medium text-destructive">
                                        Due {task.dueDate}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            <div className="border-t px-4 pb-3 sm:px-5">
                <h3 className="pt-4 pb-2 text-sm font-semibold">
                    Recent farm-report issues
                </h3>
                {data.recentIssues.length === 0 ? (
                    <p className="pb-2 text-sm text-muted-foreground">
                        No issues have been raised from a farm inspection
                        report.
                    </p>
                ) : (
                    <ul className="divide-y">
                        {data.recentIssues.map((issue) => (
                            <li key={issue.id}>
                                <Link
                                    href={show([organizationId, issue.id])}
                                    className="group -mx-2 flex items-start justify-between gap-3 rounded-md px-2 py-3 hover:bg-muted/50 focus-visible:outline-2 focus-visible:outline-ring sm:items-center"
                                >
                                    <div className="min-w-0">
                                        <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-medium">
                                            <span className="text-xs text-muted-foreground">
                                                #{issue.id}
                                            </span>
                                            <span className="wrap-break-word">
                                                {issue.category}
                                            </span>
                                            <Badge
                                                variant={
                                                    issue.severity ===
                                                    'Critical'
                                                        ? 'destructive'
                                                        : 'outline'
                                                }
                                            >
                                                {issue.severity}
                                            </Badge>
                                        </p>
                                        <p className="mt-1 flex flex-wrap gap-x-2 text-xs text-muted-foreground">
                                            <span>{issue.farm}</span>
                                            <span className="tabular-nums">
                                                {issue.reportingWeek}
                                            </span>
                                        </p>
                                        <p className="mt-1 line-clamp-2 text-sm text-muted-foreground">
                                            {issue.description}
                                        </p>
                                    </div>
                                    <ArrowRight
                                        aria-hidden="true"
                                        className="mt-1 size-4 shrink-0 text-muted-foreground group-hover:text-foreground sm:mt-0"
                                    />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </section>
    );
}
