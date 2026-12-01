import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    Building2,
    ContactRound,
    FolderGit2,
    History,
    LayoutGrid,
    MapPin,
    Sprout,
    Users,
    UsersRound,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { OrganizationSwitcher } from '@/components/organization-switcher';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as customers } from '@/routes/customers';
import { index as members } from '@/routes/access-reviews';
import { index as growers } from '@/routes/growers';
import { index as sites } from '@/routes/operational-sites';
import { index as productCatalog } from '@/routes/product-catalog';
import { audit } from '@/routes/organizations';
import { index as helpCenter } from '@/routes/help';
import { index as helpRevisions } from '@/routes/help/revisions';
import { index as helpPublications } from '@/routes/platform/help';
import { index as organizations } from '@/routes/platform/organizations';
import { index as users } from '@/routes/platform/users';
import type { NavItem } from '@/types';

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/react-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    const {
        customerDirectoryOrganizationId,
        organizationSwitcher: { activeId },
        administration,
    } = usePage().props;
    const mainNavItems: NavItem[] = [
        { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
    ];
    if (customerDirectoryOrganizationId !== null) {
        mainNavItems.push({
            title: 'Customers',
            href: customers(customerDirectoryOrganizationId),
            icon: ContactRound,
        });
    }

    if (activeId !== null && administration.canManageOperationalSites) {
        mainNavItems.push({
            title: 'Growers',
            href: growers(activeId),
            icon: Sprout,
        });
        mainNavItems.push({
            title: 'Operational Sites',
            href: sites(activeId),
            icon: MapPin,
        });
    }

    if (activeId !== null) {
        mainNavItems.push({
            title: 'Help',
            href: helpCenter(activeId),
            icon: BookOpen,
        });
    }

    if (administration.canDraftHelp) {
        mainNavItems.push({
            title: 'Guide revisions',
            href: helpRevisions(),
            icon: BookOpen,
        });
    }
    const organizationNavItems: NavItem[] = [];
    if (activeId !== null) {
        if (administration.canManageProductCatalog) {
            organizationNavItems.push({
                title: 'Product catalog',
                href: productCatalog(activeId),
                icon: BookOpen,
            });
        }
        if (administration.canManageMembers) {
            organizationNavItems.push({
                title: 'Manage members',
                href: members(activeId),
                icon: UsersRound,
            });
        }
        if (administration.canViewAudit) {
            organizationNavItems.push({
                title: 'Audit history',
                href: audit(activeId),
                icon: History,
            });
        }
    }

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <OrganizationSwitcher />
            </SidebarHeader>

            <SidebarContent>
                <NavMain label="Platform" items={mainNavItems} />
                {organizationNavItems.length > 0 && (
                    <NavMain
                        label="Organization administration"
                        items={organizationNavItems}
                    />
                )}
                {administration.systemAccess === 'ready' && (
                    <NavMain
                        label="System administration"
                        items={[
                            {
                                title: 'Manage organizations',
                                href: organizations(),
                                icon: Building2,
                            },
                            {
                                title: 'Help publications',
                                href: helpPublications(),
                                icon: BookOpen,
                            },
                            {
                                title: 'Manage users',
                                href: users(),
                                icon: Users,
                            },
                        ]}
                    />
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
