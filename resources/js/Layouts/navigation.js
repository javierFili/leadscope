import {
    LayoutDashboard, Activity, Building2, Sparkles, Clock, CircleCheck, Star, Radar, ScanSearch, FileChartColumn,
    Scale, FilePenLine, Hourglass, BadgeCheck, History, Plug, Settings, Users, ShieldCheck, Bug, Mails, Target, BookOpen, MailCheck, SquareKanban, Factory,
} from 'lucide-vue-next';

// Sidebar definition. `permission` only hides entries; the backend enforces access.
export const NAVIGATION = [
    { title: 'General', items: [
        { label: 'Dashboard', icon: LayoutDashboard, href: '/dashboard' },
        { label: 'Recent Activity', icon: Activity, href: '/activity', permission: 'activity.view' },
    ] },
    { title: 'Leads', items: [
        { label: 'Discovery Runs', icon: Radar, href: '/discovery', permission: 'discovery.view' },
        { label: 'All Leads', icon: Building2, href: '/leads', exact: true, permission: 'leads.view', badge: 'all' },
        { label: 'New Discoveries', icon: Sparkles, href: '/leads/new', permission: 'leads.view', badge: 'new' },
        { label: 'Pending Analysis', icon: Clock, href: '/leads/pending', permission: 'leads.view', badge: 'pending' },
        { label: 'Analyzed', icon: CircleCheck, href: '/leads/analyzed', permission: 'leads.view' },
        { label: 'Email Sent', icon: MailCheck, href: '/leads/emailed', permission: 'leads.view', badge: 'emailed' },
        { label: 'Favorites', icon: Star, href: '/leads/favorites', permission: 'leads.view', badge: 'favorites' },
    ] },
    { title: 'Sales', items: [
        { label: 'Pipeline', icon: SquareKanban, href: '/crm', permission: 'crm.view' },
    ] },
    { title: 'Analysis', items: [
        { label: 'Website Analysis', icon: ScanSearch, href: '/website-analyses', permission: 'analysis.view' },
        { label: 'Commercial Opportunities', icon: Target, href: '/opportunities', exact: true, permission: 'analysis.view' },
        { label: 'Services & Signals', icon: BookOpen, href: '/opportunities/catalog', permission: 'analysis.view' },
        { label: 'Reports', icon: FileChartColumn, href: '/reports', permission: 'reports.view' },
        { label: 'Sectors', icon: Factory, href: '/sectors', permission: 'discovery.view' },
        { label: 'Provider Benchmark', icon: Scale, href: '/benchmark', permission: 'discovery.view' },
    ] },
    { title: 'Outreach', items: [
        { label: 'Email Drafts', icon: FilePenLine, href: '/emails/drafts', permission: 'emails.view' },
        { label: 'Pending Review', icon: Hourglass, href: '/emails/review', permission: 'emails.view', badge: 'review' },
        { label: 'Approved', icon: BadgeCheck, href: '/emails/approved', permission: 'emails.view' },
        { label: 'Communication History', icon: History, href: '/emails/history', permission: 'emails.view' },
        { label: 'Email Templates', icon: Mails, href: '/email-templates', permission: 'templates.view' },
        { label: 'Compliance', icon: ShieldCheck, href: '/compliance', permission: 'compliance.view' },
    ] },
    { title: 'System', items: [
        { label: 'Integrations', icon: Plug, href: '/integrations', permission: 'integrations.manage' },
        { label: 'Settings', icon: Settings, href: '/settings', permission: 'settings.manage' },
        { label: 'Users', icon: Users, href: '/users', permission: 'users.manage' },
        { label: 'Errors & Failed Jobs', icon: Bug, href: '/system/errors', permission: 'system.errors' },
    ] },
];

export function isActive(item, url) {
    const path = url.split('?')[0];
    if (item.exact) return path === item.href;
    return path === item.href || path.startsWith(`${item.href}/`);
}
