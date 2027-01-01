import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import StaffLayout from '@/layouts/staff-layout';

interface Row {
    id: number;
    name: string;
    type: string;
    from: string;
    to: string;
    reason: string;
    replacement: string;
    step: 'replacement' | 'manager' | 'final';
    has_attachment: boolean;
    others_away: string[];
}

export default function StaffApprovals({ requests }: { requests: Row[] }) {
    return (
        <StaffLayout title="Approvals">
            <Head title="Approvals" />
            {requests.length === 0 && <p className="text-muted-foreground text-sm">Nothing is waiting for you.</p>}
            {requests.map((r) => (
                <Request key={r.id} row={r} />
            ))}
        </StaffLayout>
    );
}

function Request({ row }: { row: Row }) {
    const [reason, setReason] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };

    function reject() {
        if (!reason.trim()) {
            setError('Give a reason to reject.');
            return;
        }
        router.post(`/staff/leave/${row.id}/reject`, { reason }, options);
    }

    return (
        <article className="border-border bg-card space-y-2 rounded-md border p-3 text-sm">
            <h2 className="font-semibold">{row.name}</h2>
            <p>
                {row.type} · {row.from} to {row.to}
            </p>
            <p>{row.reason}</p>
            <p className="text-muted-foreground">
                {row.step === 'replacement' ? 'You are asked to cover these dates.' : `Replacement: ${row.replacement}`}
            </p>
            {row.step !== 'replacement' && row.others_away.length > 0 && (
                <p className="text-amber-700">Also away then: {row.others_away.join(', ')}</p>
            )}
            {row.step !== 'replacement' && row.has_attachment && (
                <a className="block underline" href={`/staff/leave/${row.id}/attachment`}>
                    Attachment
                </a>
            )}
            <input
                aria-label="Reason if rejecting"
                placeholder="Reason (needed to reject)"
                maxLength={500}
                value={reason}
                onChange={(e) => setReason(e.target.value)}
                className="border-border bg-background min-h-11 w-full rounded-md border px-3"
            />
            {error && (
                <p role="alert" className="text-red-600">
                    {error}
                </p>
            )}
            <div className="flex gap-2">
                <button
                    type="button"
                    disabled={busy}
                    onClick={() => router.post(`/staff/leave/${row.id}/approve`, {}, options)}
                    className="bg-primary text-primary-foreground min-h-11 flex-1 rounded-md font-semibold disabled:opacity-50"
                >
                    {row.step === 'replacement' ? 'Accept' : 'Approve'}
                </button>
                <button type="button" disabled={busy} onClick={reject} className="border-border min-h-11 flex-1 rounded-md border disabled:opacity-50">
                    {row.step === 'replacement' ? 'Decline' : 'Reject'}
                </button>
            </div>
        </article>
    );
}
