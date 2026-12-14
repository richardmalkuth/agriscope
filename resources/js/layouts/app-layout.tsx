import { usePageBreadcrumbs } from '@/hooks/use-page-breadcrumbs';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import type { BreadcrumbItem } from '@/types';

export default function AppLayout({
    breadcrumbs,
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    const pageBreadcrumbs = usePageBreadcrumbs();

    return (
        <AppLayoutTemplate
            breadcrumbs={breadcrumbs?.length ? breadcrumbs : pageBreadcrumbs}
        >
            {children}
        </AppLayoutTemplate>
    );
}
