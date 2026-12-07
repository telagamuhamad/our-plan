import { ImagePlus, Images, LayoutGrid, Mail, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import { PageHeader } from '@/app/AppShell';
import { Fab } from '@/components/Fab';
import { VoiceRecorder, type VoiceClip } from '@/components/VoiceRecorder';
import { Button, Card, EmptyState, Sheet, Skeleton, Textarea, toast } from '@/components/ui';
import { ApiError } from '@/lib/api';
import { haptic } from '@/lib/haptics';
import { compressImage } from '@/lib/image';
import { useCreateMoment, useMomentsFeed } from './api';
import { MomentCard } from './MomentCard';

export function MomentsPage() {
    const feed = useMomentsFeed();
    const [params, setParams] = useSearchParams();
    const composing = params.get('compose') === '1';
    const moments = feed.data?.pages.flatMap((page) => page.data) ?? [];

    const setComposing = (open: boolean) =>
        setParams(
            (current) => {
                const next = new URLSearchParams(current);
                if (open) next.set('compose', '1');
                else next.delete('compose');
                return next;
            },
            { replace: !open },
        );

    return (
        <>
            <PageHeader
                title="Momen"
                subtitle="Cerita kecil kalian hari ini"
                action={
                    <div className="flex shrink-0 gap-2">
                        <Link to="/letters" className="inline-flex min-h-11 items-center gap-1.5 rounded-full bg-surface-2 px-4 text-sm font-semibold">
                            <Mail aria-hidden className="size-4" /> Surat
                        </Link>
                        <Link to="/gallery" className="inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-full bg-surface-2 px-4 text-sm font-semibold">
                        <LayoutGrid aria-hidden className="size-4" /> Galeri
                    </Link>
                    </div>
                }
            />

            {feed.isPending ? (
                <div className="space-y-4" aria-busy="true" aria-label="Memuat momen">
                    {[0, 1].map((index) => (
                        <Skeleton key={index} className="h-72 rounded-[var(--radius-card)]" />
                    ))}
                </div>
            ) : feed.isError ? (
                <Card>
                    <EmptyState icon={<Images />} title="Momen belum bisa dimuat" description="Periksa koneksi, lalu coba lagi." action={<Button onClick={() => void feed.refetch()}>Coba lagi</Button>} />
                </Card>
            ) : moments.length === 0 ? (
                <Card>
                    <EmptyState
                        icon={<Images />}
                        title="Belum ada momen"
                        description="Foto makan siang, langit sore, atau sekadar “lagi apa”. Hal kecil terasa dekat."
                        action={<Button onClick={() => setComposing(true)}>Bagikan momen pertama</Button>}
                    />
                </Card>
            ) : (
                <div className="space-y-4 pb-16">
                    {moments.map((moment) => (
                        <MomentCard key={moment.id} moment={moment} />
                    ))}
                    {feed.hasNextPage ? <LoadMore loading={feed.isFetchingNextPage} onLoad={() => void feed.fetchNextPage()} /> : null}
                    {!feed.hasNextPage && moments.length > 3 ? <p className="py-4 text-center text-sm text-muted">Sudah sampai momen pertama kalian 💞</p> : null}
                </div>
            )}

            <Fab label="Bagikan momen" onClick={() => setComposing(true)} />

            <ComposeSheet open={composing} onOpenChange={setComposing} />
        </>
    );
}

/** Muat halaman berikutnya saat penanda terlihat; tombol tetap ada untuk pembaca layar / bila observer tidak ada. */
function LoadMore({ loading, onLoad }: { loading: boolean; onLoad: () => void }) {
    const ref = useRef<HTMLDivElement>(null);
    const onLoadRef = useRef(onLoad);
    onLoadRef.current = onLoad;

    useEffect(() => {
        const element = ref.current;
        if (!element || typeof IntersectionObserver === 'undefined') return;

        const observer = new IntersectionObserver((entries) => entries.some((entry) => entry.isIntersecting) && onLoadRef.current(), { rootMargin: '600px 0px' });
        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    return (
        <div ref={ref} className="flex justify-center py-2">
            <Button variant="ghost" loading={loading} onClick={onLoad}>
                Muat momen sebelumnya
            </Button>
        </div>
    );
}

const MAX_CHARS = 5000;

function ComposeSheet({ open, onOpenChange }: { open: boolean; onOpenChange: (open: boolean) => void }) {
    const create = useCreateMoment();
    const [content, setContent] = useState('');
    const [photo, setPhoto] = useState<File | null>(null);
    const [voice, setVoice] = useState<VoiceClip | null>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const [preparing, setPreparing] = useState(false);
    const fileInput = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (!photo) {
            setPreview(null);
            return;
        }
        const url = URL.createObjectURL(photo);
        setPreview(url);

        return () => URL.revokeObjectURL(url);
    }, [photo]);

    const reset = () => {
        setContent('');
        setPhoto(null);
        setVoice(null);
    };

    const canPost = (content.trim().length > 0 || photo !== null || voice !== null) && content.length <= MAX_CHARS;
    const busy = preparing || create.isPending;

    const submit = async () => {
        if (!canPost || busy) return;
        haptic(12);

        let upload = photo;
        if (photo) {
            setPreparing(true);
            upload = await compressImage(photo);
            setPreparing(false);
        }

        create.mutate(
            { content, photo: upload, voice },
            {
                onSuccess: () => {
                    toast.success('Momen terkirim 💌');
                    reset();
                    onOpenChange(false);
                },
                onError: (error) => toast.error(error instanceof ApiError ? error.message : 'Gagal mengirim momen.'),
            },
        );
    };

    return (
        <Sheet
            open={open}
            onOpenChange={onOpenChange}
            title="Bagikan momen"
            footer={
                <Button block loading={busy} disabled={!canPost} onClick={() => void submit()}>
                    {preparing ? 'Menyiapkan foto…' : 'Kirim'}
                </Button>
            }
        >
            <form
                className="space-y-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    void submit();
                }}
            >
                <Textarea
                    aria-label="Tulis momen"
                    placeholder={photo ? 'Tambahkan cerita (opsional)…' : 'Lagi apa? Ceritakan sedikit…'}
                    value={content}
                    maxLength={MAX_CHARS}
                    rows={3}
                    onChange={(event) => setContent(event.target.value)}
                />

                {preview ? (
                    <div className="relative overflow-hidden rounded-2xl bg-surface-2">
                        <img src={preview} alt="Pratinjau foto" className="max-h-80 w-full object-contain" />
                        <button
                            type="button"
                            aria-label="Hapus foto"
                            onClick={() => setPhoto(null)}
                            className="absolute top-2 right-2 inline-flex size-10 items-center justify-center rounded-full bg-[rgb(28_25_23/0.6)] text-white"
                        >
                            <X aria-hidden className="size-5" />
                        </button>
                    </div>
                ) : voice ? null : (
                    <Button type="button" variant="secondary" block icon={<ImagePlus aria-hidden className="size-5" />} onClick={() => fileInput.current?.click()}>
                        Tambah foto
                    </Button>
                )}
                {photo ? null : <VoiceRecorder clip={voice} onChange={setVoice} />}

                <input
                    ref={fileInput}
                    type="file"
                    accept="image/*"
                    className="sr-only"
                    tabIndex={-1}
                    aria-label="Pilih foto"
                    onChange={(event) => {
                        const file = event.target.files?.[0] ?? null;
                        event.target.value = '';
                        if (file && !file.type.startsWith('image/')) {
                            toast.error('Pilih file gambar ya.');
                            return;
                        }
                        setPhoto(file);
                    }}
                />
                <p className="text-xs text-muted">Foto dikecilkan otomatis supaya hemat kuota. Hanya kalian berdua yang bisa melihatnya.</p>
            </form>
        </Sheet>
    );
}
