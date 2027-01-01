import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { type ReactNode } from 'react';
import StaffLayout from '@/layouts/staff-layout';
import { cn } from '@/lib/utils';

interface Checklist {
    id: number;
    name: string;
    branch: string;
    deadline: string;
    submitted: boolean;
    late: boolean;
    cover: string | null;
}

interface Task {
    id: number;
    name: string;
    branch: string;
    due: string;
    status: 'due' | 'pending_approval' | 'done' | 'overdue';
    late: boolean;
    who: string;
    cover: string | null;
    rejected: string | null;
}

const STATUS = {
    due: 'To do',
    pending_approval: 'Waiting approval',
    done: 'Done',
    overdue: 'Overdue',
};

const isHandedIn = (t: Task) => t.status === 'done' || t.status === 'pending_approval';

export default function StaffToday({
    checklists,
    tasks,
}: {
    checklists: Checklist[];
    tasks: Task[];
}) {
    // Unfinished work first; each group keeps the deadline order from the server.
    const runs = [...checklists].sort((a, b) => Number(a.submitted) - Number(b.submitted));
    const work = [...tasks].sort((a, b) => Number(isHandedIn(a)) - Number(isHandedIn(b)));

    return (
        <StaffLayout title="Today">
            <Head title="Today" />

            <Section
                title="Checklists"
                done={checklists.filter((c) => c.submitted).length}
                total={checklists.length}
                empty="No checklist for today."
            >
                {runs.map((c) => (
                    <Row
                        key={c.id}
                        href={`/staff/checklists/${c.id}`}
                        name={c.name}
                        detail={`${c.branch} · by ${c.deadline}`}
                        cover={c.cover}
                        status={c.submitted ? 'Submitted' : 'To do'}
                        tone={c.submitted ? 'done' : c.late ? 'late' : 'open'}
                        late={c.late}
                    />
                ))}
            </Section>

            <Section
                title="Tasks"
                done={tasks.filter(isHandedIn).length}
                total={tasks.length}
                empty="No task for today."
            >
                {work.map((t) => (
                    <Row
                        key={t.id}
                        href={`/staff/tasks/${t.id}`}
                        name={t.name}
                        detail={[t.branch, t.who.replaceAll('_', ' '), `by ${t.due}`]
                            .filter(Boolean)
                            .join(' · ')}
                        cover={t.cover}
                        rejected={t.rejected}
                        status={STATUS[t.status]}
                        tone={
                            t.status === 'overdue'
                                ? 'late'
                                : t.status === 'due'
                                  ? 'open'
                                  : t.status === 'done'
                                    ? 'done'
                                    : 'waiting'
                        }
                        late={t.late && t.status !== 'overdue'}
                    />
                ))}
            </Section>
        </StaffLayout>
    );
}

function Section({
    title,
    done,
    total,
    empty,
    children,
}: {
    title: string;
    done: number;
    total: number;
    empty: string;
    children: ReactNode;
}) {
    return (
        <section>
            <div className="mb-2 flex items-baseline justify-between gap-3">
                <h2 className="font-semibold">{title}</h2>
                {total > 0 && (
                    <p className="text-muted-foreground text-sm tabular-nums">
                        {done} of {total} submitted
                    </p>
                )}
            </div>
            {total === 0 ? (
                <p className="text-muted-foreground border-border rounded-md border border-dashed p-4 text-sm">
                    {empty}
                </p>
            ) : (
                <ul className="divide-border border-border bg-card divide-y overflow-hidden rounded-md border">
                    {children}
                </ul>
            )}
        </section>
    );
}

const TONE = {
    open: 'border-border text-foreground',
    waiting: 'border-amber-600 text-amber-800',
    done: 'border-emerald-600 text-emerald-700',
    late: 'border-red-600 text-red-700',
};

interface RowProps {
    href: string;
    name: string;
    detail: string;
    cover: string | null;
    rejected?: string | null;
    status: string;
    tone: keyof typeof TONE;
    late: boolean;
}

function Row({ href, name, detail, cover, rejected, status, tone, late }: RowProps) {
    return (
        <li>
            <Link
                href={href}
                className="focus-visible:ring-ring active:bg-muted flex min-h-16 items-center gap-3 p-3 outline-none focus-visible:ring-2 focus-visible:ring-inset"
            >
                <span className="min-w-0 flex-1">
                    <span className="block font-medium break-words">{name}</span>
                    <span className="text-muted-foreground block text-xs">{detail}</span>
                    {cover && <span className="block text-xs">{cover}</span>}
                    {rejected && (
                        <span className="block text-xs text-red-700">Rejected: {rejected}</span>
                    )}
                </span>
                <span className="shrink-0 text-right text-xs">
                    <span
                        className={cn(
                            'inline-block rounded-full border px-2 py-0.5 font-medium',
                            TONE[tone],
                        )}
                    >
                        {status}
                    </span>
                    {late && <span className="mt-1 block font-semibold text-red-700">Late</span>}
                </span>
                <ChevronRight className="text-muted-foreground size-4 shrink-0" aria-hidden />
            </Link>
        </li>
    );
}
