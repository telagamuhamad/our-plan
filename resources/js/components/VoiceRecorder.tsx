import { Mic, Square, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button, toast } from '@/components/ui';

export interface VoiceClip {
    file: File;
    durationMs: number;
}

const MAX_MS = 120_000;

/** Format yang didukung browser ini; iOS Safari merekam audio/mp4, Chrome/Android audio/webm. */
function pickMimeType(): string | undefined {
    if (typeof MediaRecorder === 'undefined') return undefined;

    return ['audio/mp4', 'audio/webm;codecs=opus', 'audio/webm'].find((type) => MediaRecorder.isTypeSupported(type));
}

function clock(ms: number): string {
    const seconds = Math.floor(ms / 1000);

    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
}

/** Rekam voice note (maks. 2 menit) langsung dari PWA lewat MediaRecorder. */
export function VoiceRecorder({ clip, onChange }: { clip: VoiceClip | null; onChange: (clip: VoiceClip | null) => void }) {
    const [elapsed, setElapsed] = useState(0);
    const [recording, setRecording] = useState(false);
    const [url, setUrl] = useState<string | null>(null);
    const recorder = useRef<MediaRecorder | null>(null);
    const startedAt = useRef(0);
    const timer = useRef<number | undefined>(undefined);

    useEffect(() => {
        if (!clip) {
            setUrl(null);
            return;
        }
        const objectUrl = URL.createObjectURL(clip.file);
        setUrl(objectUrl);

        return () => URL.revokeObjectURL(objectUrl);
    }, [clip]);

    // Matikan mikrofon bila sheet ditutup saat masih merekam.
    useEffect(() => () => stop(true), []);

    const stop = (discard = false) => {
        window.clearInterval(timer.current);
        const active = recorder.current;
        if (active && active.state !== 'inactive') {
            if (discard) active.ondataavailable = null;
            active.stop();
        }
        setRecording(false);
    };

    const start = async () => {
        const mimeType = pickMimeType();
        if (!navigator.mediaDevices?.getUserMedia || mimeType === undefined) {
            toast.error('Browser ini belum bisa merekam suara.');
            return;
        }
        let stream: MediaStream;
        try {
            stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        } catch {
            toast.error('Izinkan akses mikrofon dulu ya.');
            return;
        }

        const chunks: Blob[] = [];
        const media = new MediaRecorder(stream, { mimeType });
        media.ondataavailable = (event) => {
            if (event.data.size) chunks.push(event.data);
        };
        media.onstop = () => {
            stream.getTracks().forEach((track) => track.stop());
            if (!chunks.length || media.ondataavailable === null) return;
            const type = (media.mimeType || mimeType).split(';')[0];
            const durationMs = Math.min(MAX_MS, Date.now() - startedAt.current);
            onChange({ file: new File(chunks, `voice.${type === 'audio/mp4' ? 'm4a' : 'webm'}`, { type }), durationMs });
        };

        recorder.current = media;
        startedAt.current = Date.now();
        setElapsed(0);
        setRecording(true);
        media.start(1000);
        timer.current = window.setInterval(() => {
            const ms = Date.now() - startedAt.current;
            setElapsed(ms);
            if (ms >= MAX_MS) stop();
        }, 250);
    };

    if (clip && url) {
        return (
            <div className="flex items-center gap-2 rounded-2xl bg-surface-2 p-2">
                <audio controls src={url} className="h-10 min-w-0 flex-1" aria-label="Pratinjau voice note" />
                <button type="button" aria-label="Hapus voice note" onClick={() => onChange(null)} className="inline-flex size-10 shrink-0 items-center justify-center rounded-full text-muted hover:bg-surface">
                    <X aria-hidden className="size-5" />
                </button>
            </div>
        );
    }

    return recording ? (
        <Button type="button" variant="danger" block icon={<Square aria-hidden className="size-4" />} onClick={() => stop()}>
            <span className="tabular">Berhenti · {clock(elapsed)} / 2:00</span>
        </Button>
    ) : (
        <Button type="button" variant="secondary" block icon={<Mic aria-hidden className="size-5" />} onClick={() => void start()}>
            Rekam suara
        </Button>
    );
}
