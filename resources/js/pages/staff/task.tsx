import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import LiveCapture from '@/components/live-capture';
import StaffLayout from '@/layouts/staff-layout';

interface Task {
    id: number;
    name: string;
    instruction: string | null;
    branch: string;
    due: string;
    status: string;
    late: boolean;
    needs_photos: boolean;
    needs_approval: boolean;
    before: number;
    after: number;
    note: string | null;
    rejected: string | null;
    cover: string | null;
    submitted: string | null;
    can_work: boolean;
}

export default function StaffTask({ task, errors }: { task: Task; errors: Record<string, string> }) {
    const [note, setNote] = useState(task.note ?? '');
    const [busy, setBusy] = useState(false);
    const reload = () => router.reload({ only: ['task'] });

    function submit() {
        router.post(
            `/staff/tasks/${task.id}`,
            { note },
            { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
        );
    }

    return (
        <StaffLayout title={task.name} back={{ href: '/staff', label: 'Today' }}>
            <Head title={task.name} />
            <p className="text-muted-foreground text-sm">
                {task.branch} · due {task.due}
                {task.late && <span className="font-semibold text-red-600"> · Late</span>}
            </p>
            {task.cover && <p className="text-sm">{task.cover}</p>}
            {task.instruction && <p className="text-sm whitespace-pre-line">{task.instruction}</p>}
            {task.rejected && (
                <p className="rounded-md border border-red-600 p-3 text-sm text-red-700">
                    Rejected: {task.rejected}. Take new photos and submit again.
                </p>
            )}
            {task.submitted && (
                <p className="text-sm font-semibold">
                    {task.status === 'pending_approval' ? 'Waiting for approval. ' : 'Done. '}
                    Submitted by {task.submitted}
                </p>
            )}

            {task.can_work && (
                <>
                    {task.needs_photos &&
                        (['before', 'after'] as const).map((kind) => (
                            <section key={kind} className="border-border bg-card space-y-2 rounded-md border p-3">
                                <h2 className="text-sm font-semibold">
                                    {kind === 'before' ? '1. Before photo' : '2. After photo'}
                                    {task[kind] > 0 && <span className="font-normal"> · saved</span>}
                                </h2>
                                {kind === 'after' && task.before === 0 ? (
                                    <p className="text-muted-foreground text-sm">Take the before photo first.</p>
                                ) : (
                                    <LiveCapture
                                        subject="task"
                                        id={task.id}
                                        kind={kind}
                                        label={task[kind] > 0 ? 'Retake photo' : 'Open camera'}
                                        onDone={reload}
                                    />
                                )}
                            </section>
                        ))}
                    <textarea
                        aria-label="Note"
                        placeholder="Note (optional)"
                        maxLength={500}
                        rows={3}
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                        className="border-border bg-background w-full rounded-md border p-3 text-sm"
                    />
                    {errors.task && (
                        <p role="alert" className="text-sm text-red-600">
                            {errors.task}
                        </p>
                    )}
                    <button
                        type="button"
                        onClick={submit}
                        disabled={busy || (task.needs_photos && (task.before === 0 || task.after === 0))}
                        className="bg-primary text-primary-foreground min-h-12 w-full rounded-md font-semibold disabled:opacity-50"
                    >
                        {busy ? 'Submitting…' : task.needs_approval ? 'Submit for approval' : 'Submit task'}
                    </button>
                </>
            )}
        </StaffLayout>
    );
}
