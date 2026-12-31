import { Link, usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';
import { cn } from '@/lib/utils';

const TABS = [
    { href: '/staff', label: 'Today' },
    { href: '/staff/leave', label: 'Leave' },
    { href: '/staff/approvals', label: 'Approvals' },
];

export default function StaffLayout({ title, children }: { title: string; children: ReactNode }) {
    const page = usePage();
    const flash = (page.props as unknown as { flash?: { success?: string; error?: string } }).flash;
    const path = page.url.split('?')[0];

    return (
        <div className="bg-background text-foreground min-h-screen pb-8">
            <header className="border-border bg-card sticky top-0 z-10 border-b">
                <div className="mx-auto max-w-xl px-4 pt-3">
                    <h1 className="text-lg font-bold">{title}</h1>
                    <nav className="mt-2 flex gap-4 text-sm">
                        {TABS.map((tab) => (
                            <Link
                                key={tab.href}
                                href={tab.href}
                                className={cn(
                                    'border-b-2 pb-2',
                                    path === tab.href
                                        ? 'border-primary font-semibold'
                                        : 'text-muted-foreground border-transparent',
                                )}
                            >
                                {tab.label}
                            </Link>
                        ))}
                    </nav>
                </div>
            </header>
            <main className="mx-auto max-w-xl space-y-4 p-4">
                {flash?.success && (
                    <p role="status" className="rounded-md border border-emerald-600 p-3 text-sm text-emerald-700">
                        {flash.success}
                    </p>
                )}
                {flash?.error && (
                    <p role="alert" className="rounded-md border border-red-600 p-3 text-sm text-red-700">
                        {flash.error}
                    </p>
                )}
                {children}
            </main>
        </div>
    );
}
