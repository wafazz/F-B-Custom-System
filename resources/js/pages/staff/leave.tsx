import { Head, useForm } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';
import StaffLayout from '@/layouts/staff-layout';

interface Row {
    id: number;
    type: string;
    from: string;
    to: string;
    reason: string;
    replacement: string;
    status: string;
    status_label: string;
    reject_reason: string | null;
    has_attachment: boolean;
}

interface Props {
    types: Record<string, string>;
    replacements: { id: number; name: string }[];
    requests: Row[];
}

const input = 'border-border bg-background min-h-11 w-full rounded-md border px-3 text-sm';

export default function StaffLeave({ types, replacements, requests }: Props) {
    const form = useForm({
        type: 'annual',
        start_date: '',
        end_date: '',
        reason: '',
        replacement_user_id: '',
        attachment: null as File | null,
    });

    function submit(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        const element = e.currentTarget;
        form.post('/staff/leave', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                element.reset();
            },
        });
    }

    return (
        <StaffLayout title="Leave">
            <Head title="Leave" />

            <form onSubmit={submit} className="border-border bg-card space-y-3 rounded-md border p-3">
                <Field label="Leave type" error={form.errors.type}>
                    <select className={input} value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>
                        {Object.entries(types).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                </Field>
                <div className="grid grid-cols-2 gap-3">
                    <Field label="From" error={form.errors.start_date}>
                        <input type="date" required className={input} value={form.data.start_date} onChange={(e) => form.setData('start_date', e.target.value)} />
                    </Field>
                    <Field label="To" error={form.errors.end_date}>
                        <input type="date" required min={form.data.start_date} className={input} value={form.data.end_date} onChange={(e) => form.setData('end_date', e.target.value)} />
                    </Field>
                </div>
                <Field label="Replacement staff" error={form.errors.replacement_user_id}>
                    <select required className={input} value={form.data.replacement_user_id} onChange={(e) => form.setData('replacement_user_id', e.target.value)}>
                        <option value="">Choose…</option>
                        {replacements.map((r) => (
                            <option key={r.id} value={r.id}>
                                {r.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="Reason" error={form.errors.reason}>
                    <textarea required rows={2} maxLength={500} className={`${input} py-2`} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                </Field>
                <Field label="Attachment (optional, e.g. medical certificate)" error={form.errors.attachment}>
                    <input type="file" accept="image/jpeg,image/png,application/pdf" className="text-sm" onChange={(e) => form.setData('attachment', e.target.files?.[0] ?? null)} />
                </Field>
                <button type="submit" disabled={form.processing} className="bg-primary text-primary-foreground min-h-12 w-full rounded-md font-semibold disabled:opacity-50">
                    {form.processing ? 'Sending…' : 'Apply for leave'}
                </button>
            </form>

            <section>
                <h2 className="mb-2 text-sm font-semibold">My requests</h2>
                {requests.length === 0 && <p className="text-muted-foreground text-sm">No leave request yet.</p>}
                <ul className="space-y-2">
                    {requests.map((r) => (
                        <li key={r.id} className="border-border bg-card rounded-md border p-3 text-sm">
                            <p className="font-medium">
                                {r.type} · {r.from} to {r.to}
                            </p>
                            <p className={r.status === 'rejected' ? 'text-red-600' : ''}>{r.status_label}</p>
                            {r.reject_reason && <p className="text-red-600">{r.reject_reason}</p>}
                            <p className="text-muted-foreground">Replacement: {r.replacement}</p>
                            {r.has_attachment && (
                                <a className="underline" href={`/staff/leave/${r.id}/attachment`}>
                                    Attachment
                                </a>
                            )}
                        </li>
                    ))}
                </ul>
            </section>
        </StaffLayout>
    );
}

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return (
        <label className="block space-y-1">
            <span className="text-sm font-medium">{label}</span>
            {children}
            {error && (
                <span role="alert" className="block text-sm text-red-600">
                    {error}
                </span>
            )}
        </label>
    );
}
