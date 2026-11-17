import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import { type BreadcrumbItem, type Panel } from '@/types';

interface AppLayoutProps {
    children: React.ReactNode;
    breadcrumbs?: BreadcrumbItem[];
    panel?: Panel;
}

export default ({ children, breadcrumbs, panel, ...props }: AppLayoutProps) => (
    <AppLayoutTemplate breadcrumbs={breadcrumbs} panel={panel} {...props}>
        {children}
    </AppLayoutTemplate>
);
