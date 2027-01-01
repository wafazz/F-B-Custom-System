import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import LiveCapture from '@/components/live-capture';
import StaffLayout from '@/layouts/staff-layout';

interface Item {
    id: number;
    label: string;
    photo_required: boolean;
    before: number;
    after: number;
    is_done: boolean;
    skip_reason: string | null;
    note: string | null;
}

interface Run {
    id: number;
    name: string;
    branch: string;
    date: string;
    deadline: string;
    opens: string | null;
    submitted: string | null;
    late: boolean;
    cover: string | null;
    items: Item[];
}

type Answer = { is_done: boolean; skip_reason: string; note: string };

export default function StaffChecklist({
    run,
    errors,
}: {
    run: Run;
    errors: Record<string, string>;
}) {
    const [answers, setAnswers] = useState<Record<number, Answer>>(() =>
        Object.fromEntries(
            run.items.map((i) => [
                i.id,
                { is_done: i.is_done, skip_reason: i.skip_reason ?? '', note: i.note ?? '' },
            ]),
        ),
    );
    const [busy, setBusy] = useState(false);
    const locked = run.submitted !== null;

    function set(id: number, patch: Partial<Answer>) {
        setAnswers((current) => ({ ...current, [id]: { ...current[id], ...patch } }));
    }

    function submit() {
        router.post(
            `/staff/checklists/${run.id}`,
            { items: answers },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    }

    return (
        <StaffLayout title={run.name} back={{ href: '/staff', label: 'Today' }}>
            <Head title={run.name} />
            <p className="text-muted-foreground text-sm">
                {run.branch} · {run.date} · deadline {run.deadline}
            </p>
            {run.cover && <p className="text-sm">{run.cover}</p>}
            {run.opens && <p className="text-sm font-semibold">You can submit from {run.opens}.</p>}
            {locked && (
                <p className="text-sm font-semibold">
                    Submitted by {run.submitted}
                    {run.late && <span className="text-red-600"> · Late</span>}
                </p>
            )}

            <ul className="space-y-3">
                {run.items.map((item) => {
                    const answer = answers[item.id];
                    const needsPhoto =
                        item.photo_required && (item.before === 0 || item.after === 0);
                    return (
                        <li
                            key={item.id}
                            className="border-border bg-card space-y-2 rounded-md border p-3"
                        >
                            <label className="flex min-h-11 items-center gap-3">
                                <input
                                    type="checkbox"
                                    className="size-5"
                                    checked={answer.is_done}
                                    disabled={locked || needsPhoto}
                                    onChange={(e) => set(item.id, { is_done: e.target.checked })}
                                />
                                <span className="min-w-0 break-words">{item.label}</span>
                            </label>
                            {item.photo_required && (
                                <div className="space-y-3">
                                    {(['before', 'after'] as const).map((kind) => (
                                        <div key={kind} className="space-y-1">
                                            <p className="text-xs font-semibold">
                                                {kind === 'before'
                                                    ? '1. Before photo'
                                                    : '2. After photo'}
                                                {item[kind] > 0 && (
                                                    <span className="font-normal text-emerald-700">
                                                        {' '}
                                                        · saved
                                                    </span>
                                                )}
                                            </p>
                                            {!locked &&
                                                (kind === 'after' && item.before === 0 ? (
                                                    <p className="text-muted-foreground text-xs">
                                                        Take the before photo first.
                                                    </p>
                                                ) : (
                                                    <LiveCapture
                                                        subject="item"
                                                        id={item.id}
                                                        kind={kind}
                                                        label={
                                                            item[kind] > 0
                                                                ? 'Retake'
                                                                : 'Open camera'
                                                        }
                                                        onDone={() =>
                                                            router.reload({ only: ['run'] })
                                                        }
                                                    />
                                                ))}
                                        </div>
                                    ))}
                                </div>
                            )}
                            {!locked && needsPhoto && (
                                <p className="text-muted-foreground text-xs">
                                    Both photos are needed before you can tick this.
                                </p>
                            )}
                            {!locked && (
                                <>
                                    {!answer.is_done && (
                                        <input
                                            aria-label={`Reason for not ticking ${item.label}`}
                                            placeholder="Reason if not done (required)"
                                            maxLength={255}
                                            value={answer.skip_reason}
                                            onChange={(e) =>
                                                set(item.id, { skip_reason: e.target.value })
                                            }
                                            className="border-border bg-background min-h-11 w-full rounded-md border px-3 text-sm"
                                        />
                                    )}
                                    <input
                                        aria-label={`Note for ${item.label}`}
                                        placeholder="Note (optional)"
                                        maxLength={255}
                                        value={answer.note}
                                        onChange={(e) => set(item.id, { note: e.target.value })}
                                        className="border-border bg-background min-h-11 w-full rounded-md border px-3 text-sm"
                                    />
                                </>
                            )}
                            {locked && item.skip_reason && (
                                <p className="text-sm">Not done: {item.skip_reason}</p>
                            )}
                            {locked && item.note && (
                                <p className="text-muted-foreground text-sm">{item.note}</p>
                            )}
                            {errors[`items.${item.id}`] && (
                                <p role="alert" className="text-sm text-red-600">
                                    {errors[`items.${item.id}`]}
                                </p>
                            )}
                        </li>
                    );
                })}
            </ul>

            {errors.checklist && (
                <p role="alert" className="text-sm text-red-600">
                    {errors.checklist}
                </p>
            )}
            {!locked && (
                <>
                    {Object.keys(errors).length > 0 && (
                        <p role="alert" className="text-sm text-red-600">
                            Not submitted. Check the messages above.
                        </p>
                    )}
                    <button
                        type="button"
                        onClick={submit}
                        disabled={busy || run.opens !== null}
                        className="bg-primary text-primary-foreground min-h-12 w-full rounded-md font-semibold disabled:opacity-50"
                    >
                        {busy ? 'Submitting…' : 'Submit checklist'}
                    </button>
                </>
            )}
        </StaffLayout>
    );
}
