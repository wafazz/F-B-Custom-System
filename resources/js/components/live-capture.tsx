import axios from 'axios';
import { Camera } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface Props {
    subject: 'item' | 'task';
    id: number;
    kind: 'item' | 'before' | 'after';
    label: string;
    onDone: () => void;
}

/** Opens the camera inside the app. There is deliberately no file input, so the gallery cannot be used. */
export default function LiveCapture({ subject, id, kind, label, onDone }: Props) {
    const video = useRef<HTMLVideoElement>(null);
    const stream = useRef<MediaStream | null>(null);
    const [open, setOpen] = useState(false);
    const [ready, setReady] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    function close() {
        stream.current?.getTracks().forEach((track) => track.stop());
        stream.current = null;
        setOpen(false);
        setReady(false);
    }

    useEffect(() => close, []);

    async function start() {
        setError(null);
        if (!navigator.mediaDevices?.getUserMedia) {
            setError('This browser cannot open the camera. Use Safari or Chrome over HTTPS.');
            return;
        }
        try {
            stream.current = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'environment', width: { ideal: 1600 } },
                audio: false,
            });
            setOpen(true);
        } catch {
            setError('Camera access was blocked. Allow the camera for this site and try again.');
        }
    }

    useEffect(() => {
        if (open && video.current) {
            video.current.srcObject = stream.current;
            void video.current.play().catch(() => undefined);
        }
    }, [open]);

    async function shoot() {
        const source = video.current;
        if (!source?.videoWidth) return;
        setBusy(true);
        setError(null);

        const canvas = document.createElement('canvas');
        canvas.width = source.videoWidth;
        canvas.height = source.videoHeight;
        canvas.getContext('2d')?.drawImage(source, 0, 0);
        const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));

        try {
            if (!blob) throw new Error('empty frame');
            const { data } = await axios.post<{ token: string }>('/staff/capture/token', { subject, id, kind });
            const form = new FormData();
            form.append('token', data.token);
            form.append('photo', blob, 'capture.jpg');
            await axios.post('/staff/capture', form);
            close();
            onDone();
        } catch (e) {
            const message = axios.isAxiosError<{ message?: string }>(e) ? e.response?.data?.message : null;
            setError(message ?? 'The photo was not saved. Check the connection and try again.');
        } finally {
            setBusy(false);
        }
    }

    return (
        <div className="space-y-2">
            {open ? (
                <div className="space-y-2">
                    <video
                        ref={video}
                        playsInline
                        muted
                        onLoadedData={() => setReady(true)}
                        className="w-full rounded-md bg-black"
                    />
                    <div className="flex gap-2">
                        <button
                            type="button"
                            disabled={!ready || busy}
                            onClick={shoot}
                            className="bg-primary text-primary-foreground min-h-11 flex-1 rounded-md px-4 text-sm font-semibold disabled:opacity-50"
                        >
                            {busy ? 'Saving…' : 'Take photo'}
                        </button>
                        <button type="button" onClick={close} className="border-border min-h-11 rounded-md border px-4 text-sm">
                            Cancel
                        </button>
                    </div>
                </div>
            ) : (
                <button
                    type="button"
                    onClick={start}
                    className="border-border inline-flex min-h-11 items-center gap-2 rounded-md border px-3 text-sm"
                >
                    <Camera className="size-4" /> {label}
                </button>
            )}
            {error && (
                <p role="alert" className="text-sm text-red-600">
                    {error}
                </p>
            )}
        </div>
    );
}
