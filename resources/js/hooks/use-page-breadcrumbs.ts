import { usePage } from '@inertiajs/react';
import { dashboard } from '@/routes';
import { index as requests } from '@/routes/access-requests';
import { index as members } from '@/routes/access-reviews';
import {
    index as customers,
    show as customerDetails,
} from '@/routes/customers';
import { show as customerPortal } from '@/routes/customers/portal';
import { index as growers, show as growerDetails } from '@/routes/growers';
import { index as help } from '@/routes/help';
import { index as revisions } from '@/routes/help/revisions';
import {
    history as previewHistory,
    report as inspectionReport,
    show as inspectionUpload,
} from '@/routes/inspection-upload';
import { index as issues, show as issueDetails } from '@/routes/issues';
import {
    index as sites,
    show as siteDetails,
} from '@/routes/operational-sites';
import { index as organizations } from '@/routes/platform/organizations';
import { index as users } from '@/routes/platform/users';
import { index as portalFeedback } from '@/routes/portal-feedback';
import { index as portalTasks } from '@/routes/portal-tasks';
import { create as productionEntry } from '@/routes/production/entry';
import { index as staffFeedback } from '@/routes/staff-feedback';
import type { BreadcrumbItem } from '@/types';

type RecordName = { id: number; name: string };
type PageContext = {
    organization?: RecordName;
    organizationId?: number;
    customer?: RecordName | string | null;
    customerId?: number;
    grower?: RecordName | null;
    site?: RecordName;
    issue?: { id: number };
    issueId?: number;
    account?: RecordName;
    guide?: { title: string };
    record?: { id: number };
    task?: { id: number };
    week?: string;
};

export function usePageBreadcrumbs(): BreadcrumbItem[] {
    const { component, props } = usePage<PageContext>();
    const org =
        props.organizationId ??
        props.organization?.id ??
        props.organizationSwitcher.activeId;
    const home = { title: 'Dashboard', href: dashboard() };
    const { customer, grower, site } = props;
    const portalCustomer = typeof customer === 'object' ? customer : null;
    const portalId = portalCustomer?.id ?? props.customerId;
    const issueId = props.issueId ?? props.issue?.id;

    const parents = {
        customers: org
            ? { title: 'Customers', href: customers(org) }
            : { title: 'Customers' },
        growers: org
            ? { title: 'Growers', href: growers(org) }
            : { title: 'Growers' },
        sites: org
            ? { title: 'Operational Sites', href: sites(org) }
            : { title: 'Operational Sites' },
        upload: {
            title: 'Pre-departure Inspection Upload',
            href: org ? inspectionUpload(org) : undefined,
        },
        previews: {
            title: 'Preview history',
            href: org ? previewHistory(org) : undefined,
        },
        issues: {
            title: 'Operational Issues',
            href: org ? issues(org) : undefined,
        },
        issue: {
            title: `Issue #${issueId}`,
            href: org && issueId ? issueDetails([org, issueId]) : undefined,
        },
        organizations: { title: 'Manage organizations', href: organizations() },
        users: { title: 'Manage users', href: users() },
        members: {
            title: 'Manage members',
            href: org ? members(org) : undefined,
        },
        portal: {
            title: portalCustomer?.name ?? 'Customer portal',
            href: org && portalId ? customerPortal([org, portalId]) : undefined,
        },
        tasks: {
            title: 'Corrective tasks',
            href: org && portalId ? portalTasks([org, portalId]) : undefined,
        },
        feedback:
            portalCustomer && org
                ? {
                      title: 'Delivery feedback',
                      href: portalFeedback([org, portalCustomer.id]),
                  }
                : {
                      title: 'Customer Feedback',
                      href: org ? staffFeedback(org) : undefined,
                  },
    };

    const trails: Record<string, (BreadcrumbItem | string)[]> = {
        dashboard: [],
        'weekly-production-entry': ['Production', 'Weekly Production Entry'],
        'weekly-production-history': ['Production', 'Production History'],
        'weekly-farm-report': ['Production', 'Weekly Farm Production Report'],
        'weekly-production-review': [
            'Production',
            {
                title: 'Weekly Production Entry',
                href: org ? productionEntry(org) : undefined,
            },
            'Review',
        ],
        'inspection-upload': ['Inspection', parents.upload],
        'inspection-preview-history': [
            'Inspection',
            parents.upload,
            parents.previews,
        ],
        'inspection-preview-detail': [
            'Inspection',
            parents.upload,
            parents.previews,
            'Preview',
        ],
        'inspection-submission': [
            'Inspection',
            {
                title: 'Farm Inspection Report',
                href: org
                    ? inspectionReport(org, { query: { week: props.week } })
                    : undefined,
            },
            'Saved inspection',
        ],
        'weekly-inspection-publication': [
            'Inspection',
            'Weekly Farm Publication',
        ],
        'customer-inspection-summaries': [
            parents.portal,
            'Inspection summaries',
        ],
        'inspection-report': ['Inspection', 'Farm Inspection Report'],
        'issues-index': ['Inspection', parents.issues],
        'issues-create': ['Inspection', parents.issues, 'Record issue'],
        'issues-show': ['Inspection', parents.issues, parents.issue],
        'corrective-task-register': ['Inspection', 'Corrective Task Register'],
        'corrective-task-create': [
            'Inspection',
            parents.issues,
            parents.issue,
            'Assign task',
        ],
        'task-publications': [
            'Inspection',
            parents.issues,
            parents.issue,
            'Publish task',
        ],
        'photo-publications': [
            'Inspection',
            parents.issues,
            parents.issue,
            'Publish photo',
        ],
        customers: ['Directories', parents.customers],
        customer: [
            'Directories',
            parents.customers,
            portalCustomer?.name ?? 'Customer',
        ],
        'customer-form': [
            'Directories',
            parents.customers,
            ...(org && portalCustomer
                ? [
                      {
                          title: portalCustomer.name,
                          href: customerDetails([org, portalCustomer.id]),
                      },
                  ]
                : []),
            portalCustomer ? 'Edit' : 'Create',
        ],
        growers: ['Directories', parents.growers],
        grower: ['Directories', parents.growers, grower?.name ?? 'Grower'],
        'grower-form': [
            'Directories',
            parents.growers,
            ...(org && grower
                ? [
                      {
                          title: grower.name,
                          href: growerDetails([org, grower.id]),
                      },
                  ]
                : []),
            grower ? 'Edit' : 'Create',
        ],
        'operational-sites': ['Directories', parents.sites],
        'operational-site': [
            'Directories',
            parents.sites,
            site?.name ?? 'Operational Site',
        ],
        'operational-site-create': ['Directories', parents.sites, 'Create'],
        'operational-site-edit': [
            'Directories',
            parents.sites,
            ...(org && site
                ? [{ title: site.name, href: siteDetails([org, site.id]) }]
                : []),
            'Edit',
        ],
        'customer-portal': [
            typeof customer === 'string' ? customer : 'Customer portal',
        ],
        'portal-tasks': [parents.portal, parents.tasks],
        'portal-task-show': [
            parents.portal,
            parents.tasks,
            props.task ? `Task #${props.task.id}` : 'Task details',
        ],
        'feedback-index': [
            ...(portalCustomer ? [parents.portal] : []),
            parents.feedback,
        ],
        'feedback-create': [
            parents.portal,
            parents.feedback,
            'Submit feedback',
        ],
        'feedback-show': [
            ...(portalCustomer ? [parents.portal] : []),
            parents.feedback,
            props.record ? `Feedback #${props.record.id}` : 'Feedback details',
        ],
        'platform-organizations': [
            'System administration',
            parents.organizations,
        ],
        'organization-create': [
            'System administration',
            parents.organizations,
            'Create',
        ],
        'organization-edit': [
            'System administration',
            parents.organizations,
            'Edit workflows',
        ],
        'platform-users': ['System administration', parents.users],
        'platform-user-access': [
            'System administration',
            parents.users,
            props.account?.name ?? 'User access',
        ],
        'help-publications': ['System administration', 'Help publications'],
        'product-catalog': ['Organization administration', 'Product catalog'],
        'organization-audit': ['Organization administration', 'Audit history'],
        'access-reviews': ['Organization administration', parents.members],
        'member-invitation': [
            'Organization administration',
            parents.members,
            'Invite member',
        ],
        'access-requests': ['Invitations and access changes'],
        'access-request-create': [
            { title: 'Invitations and access changes', href: requests() },
            'Request access change',
        ],
        'help-center': ['Help'],
        'help-guide': [
            { title: 'Help', href: org ? help(org) : undefined },
            props.guide?.title ?? 'Guide',
        ],
        'help-revisions': ['Guide revisions'],
        'help-revision-create': [
            { title: 'Guide revisions', href: revisions() },
            'Draft revision',
        ],
    };

    return [
        home,
        ...(trails[component] ?? []).map((item) =>
            typeof item === 'string' ? { title: item } : item,
        ),
    ];
}
