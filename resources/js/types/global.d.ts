import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            administration: {
                systemAccess: 'ready' | 'enroll' | null;
                canDraftHelp: boolean;
                canManageOwnAccess: boolean;
                canViewHelp: boolean;
                canViewIntegrationMonitor: boolean;
                canManageProductCatalog: boolean;
                canManageOperationalSites: boolean;
                canViewAudit: boolean;
                canManageMembers: boolean;
            };
            organizationSwitcher: {
                options: { id: number; name: string }[];
                activeId: number | null;
            };
            workflowNavigation: {
                production: boolean;
                productionEntry: boolean;
                inspection: boolean;
                inspectionPublication: boolean;
                inspectionUpload: boolean;
                feedback: boolean;
            };
            customerDirectoryOrganizationId: number | null;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
