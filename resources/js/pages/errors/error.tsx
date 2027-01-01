import { Head, Link, useForm } from '@inertiajs/react';
import { Coffee, LogOut } from 'lucide-react';
import { Button } from '@/components/ui/button';

const messages: Record<number, { title: string; description: string }> = {
    403: { title: 'Forbidden', description: 'You do not have permission to access this page.' },
    404: { title: 'Not Found', description: "Sorry, the page you're looking for doesn't exist." },
    500: {
        title: 'Server Error',
        description: 'Something went wrong on our end. Please try again later.',
    },
    503: { title: 'Service Unavailable', description: 'We are temporarily down for maintenance.' },
};

type Props = { status: number; account?: { name: string; login: string | null } | null };

export default function ErrorPage({ status, account }: Props) {
    const logout = useForm({ switch_account: true });
    const meta = messages[status] ?? { title: 'Error', description: 'An error occurred.' };

    return (
        <>
            <Head title={`${status} — ${meta.title}`} />
            <div className="flex min-h-screen flex-col items-center justify-center bg-gradient-to-br from-amber-50 to-orange-100 px-6 text-center">
                <Coffee className="text-primary mb-4 size-12" />
                <h1 className="text-primary text-6xl font-bold">{status}</h1>
                <h2 className="mt-2 text-xl font-semibold">{meta.title}</h2>
                <p className="text-muted-foreground mt-2 max-w-md">{meta.description}</p>
                {account && (
                    <p className="text-muted-foreground mt-4 max-w-md text-sm break-words">
                        Logged in as <span className="font-semibold">{account.name}</span>
                        {account.login && ` (${account.login})`}. Wrong account? Log out and use
                        another one.
                    </p>
                )}
                <div className="mt-6 flex flex-wrap justify-center gap-3">
                    <Button asChild variant={account ? 'outline' : 'default'}>
                        <Link href="/">Back to home</Link>
                    </Button>
                    {account && (
                        <Button
                            type="button"
                            disabled={logout.processing}
                            onClick={() => logout.post('/logout')}
                        >
                            <LogOut className="size-4" /> Log out
                        </Button>
                    )}
                </div>
            </div>
        </>
    );
}
