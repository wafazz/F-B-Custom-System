import { Link, useForm, usePage } from '@inertiajs/react';
import { CalendarDays, ChevronLeft, ClipboardCheck, LogOut, UserCheck } from 'lucide-react';
import { type ReactNode } from 'react';
import { cn } from '@/lib/utils';

const TABS = [
    {
        href: '/staff',
        label: 'Today',
        icon: ClipboardCheck,
        also: ['/staff/checklists/', '/staff/tasks/'],
    },
    { href: '/staff/leave', label: 'Leave', icon: CalendarDays, also: [] },
    { href: '/staff/approvals', label: 'Approvals', icon: UserCheck, also: [] },
];

interface StaffProps {
    auth: { user: { name: string } | null };
    flash?: { success?: string; error?: string };
    staff?: { role: string; branches: string[]; needs_branch: boolean };
}

interface Props {
    title: string;
    /** Shows a back link above the title, for pages opened from a list. */
    back?: { href: string; label: string };
    children: ReactNode;
}

export default function StaffLayout({ title, back, children }: Props) {
    const page = usePage();
    const { auth, flash, staff } = page.props as unknown as StaffProps;
    const path = page.url.split('?')[0];
    const logout = useForm({ switch_account: true });
    const isActive = (tab: (typeof TABS)[number]) =>
        path === tab.href || tab.also.some((prefix) => path.startsWith(prefix));

    return (
        <div className="bg-background text-foreground min-h-screen">
            <header className="bg-primary text-primary-foreground sticky top-0 z-20 pt-[env(safe-area-inset-top)]">
                <div className="mx-auto flex max-w-3xl items-center gap-3 px-4 py-3">
                    <img
                        src="/images/logo.jpg"
                        alt="Star Coffee"
                        className="size-10 shrink-0 rounded-full object-cover"
                    />
                    <div className="min-w-0 flex-1">
                        <p className="truncate font-semibold">{auth.user?.name}</p>
                        {staff && (
                            <p className="truncate text-xs opacity-80">
                                {[staff.role, ...staff.branches].filter(Boolean).join(' · ')}
                            </p>
                        )}
                    </div>
                    <button
                        type="button"
                        disabled={logout.processing}
                        onClick={() => logout.post('/logout')}
                        className="border-primary-foreground/40 focus-visible:ring-primary-foreground flex min-h-11 shrink-0 items-center gap-2 rounded-md border px-3 text-sm font-medium outline-none focus-visible:ring-2 disabled:opacity-50"
                    >
                        <LogOut className="size-4" aria-hidden />
                        Log out
                    </button>
                </div>
            </header>

            {/* Bottom bar on phones, a row under the header on wider screens. */}
            <nav
                aria-label="Staff"
                className="border-border bg-card fixed inset-x-0 bottom-0 z-20 border-t pb-[env(safe-area-inset-bottom)] md:static md:border-t-0 md:border-b md:pb-0"
            >
                <div className="mx-auto flex max-w-3xl md:gap-6 md:px-4">
                    {TABS.map((tab) => (
                        <Link
                            key={tab.href}
                            href={tab.href}
                            aria-current={isActive(tab) ? 'page' : undefined}
                            className={cn(
                                'focus-visible:ring-ring flex min-h-14 flex-1 flex-col items-center justify-center gap-1 border-t-2 text-xs outline-none focus-visible:ring-2 focus-visible:ring-inset md:min-h-12 md:flex-none md:flex-row md:gap-2 md:border-t-0 md:border-b-2 md:text-sm',
                                isActive(tab)
                                    ? 'border-primary text-primary font-semibold'
                                    : 'text-muted-foreground border-transparent',
                            )}
                        >
                            <tab.icon className="size-5 md:size-4" aria-hidden />
                            {tab.label}
                        </Link>
                    ))}
                </div>
            </nav>

            <main className="mx-auto max-w-3xl space-y-4 px-4 pt-4 pb-[calc(6rem+env(safe-area-inset-bottom))] md:pb-10">
                <div>
                    {back && (
                        <Link
                            href={back.href}
                            className="text-muted-foreground -ml-1 inline-flex min-h-11 items-center gap-1 text-sm"
                        >
                            <ChevronLeft className="size-4" aria-hidden />
                            {back.label}
                        </Link>
                    )}
                    <h1 className="text-xl font-bold break-words">{title}</h1>
                </div>
                {staff?.needs_branch && (
                    <p
                        role="status"
                        className="bg-card rounded-md border border-amber-600 p-3 text-sm text-amber-800"
                    >
                        You are not assigned to a branch yet, so no checklists or tasks will show.
                        Ask HQ to add you to your branch.
                    </p>
                )}
                {flash?.success && (
                    <p
                        role="status"
                        className="bg-card rounded-md border border-emerald-600 p-3 text-sm text-emerald-700"
                    >
                        {flash.success}
                    </p>
                )}
                {flash?.error && (
                    <p
                        role="alert"
                        className="bg-card rounded-md border border-red-600 p-3 text-sm text-red-700"
                    >
                        {flash.error}
                    </p>
                )}
                {children}
            </main>
        </div>
    );
}
