import { Head, Link } from '@inertiajs/react';
import StaffLayout from '@/layouts/staff-layout';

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

const STATUS = { due: 'Due', pending_approval: 'Waiting approval', done: 'Done', overdue: 'Overdue' };

export default function StaffToday({ checklists, tasks }: { checklists: Checklist[]; tasks: Task[] }) {
    return (
        <StaffLayout title="Today">
            <Head title="Today" />

            <section>
                <h2 className="mb-2 text-sm font-semibold">Checklists</h2>
                {checklists.length === 0 && <p className="text-muted-foreground text-sm">No checklist for today.</p>}
                <ul className="divide-border border-border divide-y rounded-md border empty:hidden">
                    {checklists.map((c) => (
                        <li key={c.id}>
                            <Link href={`/staff/checklists/${c.id}`} className="flex justify-between gap-3 p-3">
                                <span className="min-w-0">
                                    <span className="block font-medium break-words">{c.name}</span>
                                    <span className="text-muted-foreground block text-xs">
                                        {c.branch} · by {c.deadline}
                                    </span>
                                    {c.cover && <span className="block text-xs">{c.cover}</span>}
                                </span>
                                <span className="shrink-0 text-right text-xs">
                                    {c.submitted ? 'Submitted' : 'Not done'}
                                    {c.late && <span className="block font-semibold text-red-600">Late</span>}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            </section>

            <section>
                <h2 className="mb-2 text-sm font-semibold">Tasks</h2>
                {tasks.length === 0 && <p className="text-muted-foreground text-sm">No task for today.</p>}
                <ul className="divide-border border-border divide-y rounded-md border empty:hidden">
                    {tasks.map((t) => (
                        <li key={t.id}>
                            <Link href={`/staff/tasks/${t.id}`} className="flex justify-between gap-3 p-3">
                                <span className="min-w-0">
                                    <span className="block font-medium break-words">{t.name}</span>
                                    <span className="text-muted-foreground block text-xs">
                                        {t.branch} · {t.who} · by {t.due}
                                    </span>
                                    {t.cover && <span className="block text-xs">{t.cover}</span>}
                                    {t.rejected && <span className="block text-xs text-red-600">Rejected: {t.rejected}</span>}
                                </span>
                                <span className="shrink-0 text-right text-xs">
                                    {STATUS[t.status]}
                                    {t.late && <span className="block font-semibold text-red-600">Late</span>}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            </section>
        </StaffLayout>
    );
}
