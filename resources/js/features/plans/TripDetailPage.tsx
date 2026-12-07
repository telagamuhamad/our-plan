import { CheckCircle2, ImagePlus, Images, Pencil, Star, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { BackLink } from '@/components/BackLink';
import { ConfirmSheet } from '@/components/ConfirmSheet';
import { Button, Card, EmptyState, Sheet, Skeleton, TextField, toast } from '@/components/ui';
import { ApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import { formatDate } from '@/lib/format';
import { JOURNAL_MOODS } from '@/lib/plans';
import type { Journal, Trip, TripPhoto } from '@/lib/types';
import { useDeleteJournal, useDeleteTrip, useDeleteTripPhoto, useFavoriteJournal, useJournals, useSaveTrip, useTrip, useTripPhotos, useUpdatePhotoCaption, useUploadTripPhotos } from './api';
import { JournalFormSheet, TripFormSheet } from './forms';

const MAX_PER_UPLOAD = 10;

export function TripDetailPage() {
    const id = Number(useParams().id);
    const trip = useTrip(id);
    const notFound = trip.error instanceof ApiError && trip.error.status === 404;

    return (
        <>
            <div className="mb-3 pt-2">
                <BackLink to="/plans?tab=trips" label="Rencana" />
            </div>
            {trip.data ? (
                <TripDetailView trip={trip.data} />
            ) : trip.isPending ? (
                <Skeleton className="h-64 rounded-[var(--radius-card)]" aria-label="Memuat perjalanan" />
            ) : (
                <Card>
                    <EmptyState
                        icon={<Images />}
                        title={notFound ? 'Perjalanan tidak ditemukan' : 'Belum bisa dimuat'}
                        action={notFound ? undefined : <Button onClick={() => void trip.refetch()}>Coba lagi</Button>}
                    />
                </Card>
            )}
        </>
    );
}

function TripDetailView({ trip }: { trip: Trip }) {
    const navigate = useNavigate();
    const save = useSaveTrip();
    const remove = useDeleteTrip();
    const [sheet, setSheet] = useState<'edit' | 'delete' | 'journal' | null>(null);

    return (
        <div className="space-y-5 pb-8">
            <Card className="p-5">
                <h1 className="font-display text-[26px] leading-tight font-semibold">{trip.destination}</h1>
                <p className="mt-1 text-[15px] text-muted">
                    {trip.visit_date ? formatDate(trip.visit_date) : 'Tanggal belum ditentukan'}
                    {trip.meeting ? (
                        <>
                            {' · '}
                            <Link to={`/plans/meetings/${trip.meeting.id}`} className="font-semibold text-primary-strong">
                                Ketemuan {trip.meeting.location}
                            </Link>
                        </>
                    ) : null}
                </p>
                <div className="mt-4 flex flex-wrap gap-2">
                    <Button
                        variant={trip.completed ? 'secondary' : 'primary'}
                        icon={<CheckCircle2 aria-hidden className="size-4" />}
                        loading={save.isPending}
                        aria-pressed={trip.completed}
                        onClick={() =>
                            save.mutate(
                                { id: trip.id, completed: !trip.completed },
                                {
                                    onSuccess: (updated) => toast.success(updated.completed ? 'Ditandai sudah dikunjungi 🎉' : 'Dikembalikan ke rencana.'),
                                    onError: () => toast.error('Gagal menyimpan.'),
                                },
                            )
                        }
                    >
                        {trip.completed ? 'Sudah dikunjungi' : 'Tandai sudah dikunjungi'}
                    </Button>
                    <Button variant="ghost" icon={<Pencil aria-hidden className="size-4" />} onClick={() => setSheet('edit')}>
                        Ubah
                    </Button>
                    <Button variant="ghost" icon={<Trash2 aria-hidden className="size-4" />} onClick={() => setSheet('delete')}>
                        Hapus
                    </Button>
                </div>
            </Card>

            <Photos tripId={trip.id} />
            <Journals tripId={trip.id} onAdd={() => setSheet('journal')} />

            <TripFormSheet open={sheet === 'edit'} onOpenChange={(open) => !open && setSheet(null)} initial={trip} />
            <JournalFormSheet open={sheet === 'journal'} onOpenChange={(open) => !open && setSheet(null)} tripId={trip.id} />
            <ConfirmSheet
                open={sheet === 'delete'}
                onOpenChange={(open) => !open && setSheet(null)}
                title="Hapus perjalanan ini?"
                description="Semua foto dan jurnalnya ikut terhapus."
                loading={remove.isPending}
                onConfirm={() =>
                    remove.mutate(trip.id, {
                        onSuccess: () => {
                            toast.success('Perjalanan dihapus.');
                            void navigate('/plans?tab=trips', { replace: true });
                        },
                        onError: () => toast.error('Gagal menghapus.'),
                    })
                }
            />
        </div>
    );
}

/* ---------- Foto ---------- */

function Photos({ tripId }: { tripId: number }) {
    const photos = useTripPhotos(tripId);
    const upload = useUploadTripPhotos(tripId);
    const [viewing, setViewing] = useState<TripPhoto | null>(null);
    const [progress, setProgress] = useState<string | null>(null);
    const fileInput = useRef<HTMLInputElement>(null);

    const uploadAll = async (files: File[]) => {
        const images = files.filter((file) => file.type.startsWith('image/'));
        if (!images.length) return;

        // Server menerima maks. 10 per request: kirim bertahap.
        try {
            for (let index = 0; index < images.length; index += MAX_PER_UPLOAD) {
                setProgress(`Mengunggah ${Math.min(index + MAX_PER_UPLOAD, images.length)} dari ${images.length}…`);
                await upload.mutateAsync(images.slice(index, index + MAX_PER_UPLOAD));
            }
            toast.success(images.length === 1 ? 'Foto ditambahkan.' : `${images.length} foto ditambahkan.`);
        } catch (error) {
            toast.error(error instanceof ApiError ? error.message : 'Sebagian foto gagal diunggah.');
        } finally {
            setProgress(null);
        }
    };

    return (
        <section aria-labelledby="trip-photos">
            <div className="mb-2 flex items-center justify-between px-1">
                <h2 id="trip-photos" className="text-sm font-semibold text-muted">
                    Foto{photos.data?.length ? ` (${photos.data.length})` : ''}
                </h2>
                <Button variant="ghost" icon={<ImagePlus aria-hidden className="size-4" />} loading={progress !== null} onClick={() => fileInput.current?.click()}>
                    {progress ?? 'Tambah foto'}
                </Button>
            </div>
            <input
                ref={fileInput}
                type="file"
                accept="image/*"
                multiple
                className="sr-only"
                tabIndex={-1}
                aria-label="Pilih foto perjalanan"
                onChange={(event) => {
                    const files = Array.from(event.target.files ?? []);
                    event.target.value = '';
                    void uploadAll(files);
                }}
            />
            {photos.isPending ? (
                <Skeleton className="h-28 rounded-2xl" />
            ) : photos.data?.length ? (
                <ul className="grid grid-cols-3 gap-1.5">
                    {photos.data.map((photo) => (
                        <li key={photo.id}>
                            <button type="button" onClick={() => setViewing(photo)} className="block aspect-square w-full overflow-hidden rounded-xl bg-surface-2">
                                <img src={photo.thumb_url} alt={photo.caption ?? 'Foto perjalanan'} loading="lazy" className="size-full object-cover" />
                            </button>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="px-1 text-[15px] text-muted">Belum ada foto. Pilih beberapa sekaligus, akan dikecilkan otomatis.</p>
            )}
            <PhotoSheet tripId={tripId} photo={viewing} onClose={() => setViewing(null)} />
        </section>
    );
}

function PhotoSheet({ tripId, photo, onClose }: { tripId: number; photo: TripPhoto | null; onClose: () => void }) {
    const caption = useUpdatePhotoCaption(tripId);
    const remove = useDeleteTripPhoto(tripId);
    const [draft, setDraft] = useState('');
    const [lastId, setLastId] = useState<number | null>(null);

    if (photo && photo.id !== lastId) {
        setLastId(photo.id);
        setDraft(photo.caption ?? '');
    }

    return (
        <Sheet open={photo !== null} onOpenChange={(open) => !open && onClose()} title="Foto">
            {photo ? (
                <div className="space-y-3 pb-2">
                    <img src={photo.url} alt={photo.caption ?? 'Foto perjalanan'} className="max-h-[55dvh] w-full rounded-2xl bg-surface-2 object-contain" />
                    <TextField label="Keterangan" value={draft} maxLength={255} onChange={(e) => setDraft(e.target.value)} />
                    <div className="flex gap-2">
                        <Button
                            block
                            loading={caption.isPending}
                            disabled={draft === (photo.caption ?? '')}
                            onClick={() => caption.mutate({ id: photo.id, caption: draft.trim() || null }, { onSuccess: () => toast.success('Keterangan disimpan.'), onError: () => toast.error('Gagal menyimpan.') })}
                        >
                            Simpan
                        </Button>
                        <Button
                            variant="danger"
                            loading={remove.isPending}
                            icon={<Trash2 aria-hidden className="size-4" />}
                            onClick={() =>
                                remove.mutate(photo.id, {
                                    onSuccess: () => {
                                        toast.success('Foto dihapus.');
                                        onClose();
                                    },
                                    onError: () => toast.error('Gagal menghapus foto.'),
                                })
                            }
                        >
                            Hapus
                        </Button>
                    </div>
                </div>
            ) : null}
        </Sheet>
    );
}

/* ---------- Jurnal ---------- */

function Journals({ tripId, onAdd }: { tripId: number; onAdd: () => void }) {
    const journals = useJournals({ trip_id: tripId });
    const [reading, setReading] = useState<Journal | null>(null);

    return (
        <section aria-labelledby="trip-journals">
            <div className="mb-2 flex items-center justify-between px-1">
                <h2 id="trip-journals" className="text-sm font-semibold text-muted">
                    Jurnal
                </h2>
                <button type="button" className="min-h-9 text-sm font-semibold text-primary-strong" onClick={onAdd}>
                    + Tulis
                </button>
            </div>
            {journals.data?.length ? (
                <div className="space-y-2">
                    {journals.data.map((journal) => (
                        <button key={journal.id} type="button" onClick={() => setReading(journal)} className="block w-full text-left">
                            <Card className="p-4">
                                <p className="flex items-center gap-2 font-semibold">
                                    {journal.mood_emoji ? <span aria-hidden>{journal.mood_emoji}</span> : null}
                                    <span className="min-w-0 flex-1 truncate">{journal.title}</span>
                                    {journal.is_favorite ? <Star aria-label="Favorit" className="size-4 shrink-0 fill-accent-2 text-accent-2" /> : null}
                                </p>
                                <p className="mt-1 line-clamp-2 text-[15px] text-muted">{journal.content}</p>
                                <p className="mt-1 text-xs text-muted">
                                    {[journal.author ? (journal.is_mine ? 'Kamu' : journal.author.name) : null, journal.journal_date ? formatDate(journal.journal_date) : null].filter(Boolean).join(' · ')}
                                </p>
                            </Card>
                        </button>
                    ))}
                </div>
            ) : (
                <p className="px-1 text-[15px] text-muted">{journals.isPending ? 'Memuat…' : 'Belum ada jurnal. Tulis cerita kecil dari tempat ini.'}</p>
            )}
            <JournalSheet journal={reading} tripId={tripId} onClose={() => setReading(null)} />
        </section>
    );
}

function JournalSheet({ journal, tripId, onClose }: { journal: Journal | null; tripId: number; onClose: () => void }) {
    const favorite = useFavoriteJournal();
    const remove = useDeleteJournal();
    const [mode, setMode] = useState<'read' | 'edit' | 'delete'>('read');
    const [current, setCurrent] = useState<Journal | null>(journal);

    if (journal !== null && journal.id !== current?.id) {
        setCurrent(journal);
        setMode('read');
    }

    const open = journal !== null;
    const mood = current?.mood ? JOURNAL_MOODS[current.mood] : null;

    return (
        <>
            <Sheet open={open && mode === 'read'} onOpenChange={(value) => !value && onClose()} title={current?.title ?? 'Jurnal'} description={current ? [current.journal_date ? formatDate(current.journal_date) : null, current.location, mood ? `${mood.emoji} ${mood.label}` : null].filter(Boolean).join(' · ') : undefined}>
                {current ? (
                    <div className="space-y-4 pb-2">
                        <p className="text-[16px] leading-relaxed break-words whitespace-pre-wrap">{current.content}</p>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                variant="secondary"
                                icon={<Star aria-hidden className={cn('size-4', current.is_favorite && 'fill-current')} />}
                                aria-pressed={current.is_favorite}
                                loading={favorite.isPending}
                                onClick={() => favorite.mutate(current.id, { onSuccess: (updated) => setCurrent(updated), onError: () => toast.error('Gagal menyimpan.') })}
                            >
                                {current.is_favorite ? 'Favorit' : 'Jadikan favorit'}
                            </Button>
                            {current.is_mine ? (
                                <>
                                    <Button variant="ghost" icon={<Pencil aria-hidden className="size-4" />} onClick={() => setMode('edit')}>
                                        Ubah
                                    </Button>
                                    <Button variant="ghost" icon={<Trash2 aria-hidden className="size-4" />} onClick={() => setMode('delete')}>
                                        Hapus
                                    </Button>
                                </>
                            ) : null}
                        </div>
                    </div>
                ) : null}
            </Sheet>
            <JournalFormSheet
                open={open && mode === 'edit'}
                onOpenChange={(value) => !value && setMode('read')}
                initial={current}
                tripId={tripId}
                onSaved={(saved) => {
                    setCurrent(saved);
                    setMode('read');
                }}
            />
            <ConfirmSheet
                open={open && mode === 'delete'}
                onOpenChange={(value) => !value && setMode('read')}
                title="Hapus jurnal ini?"
                description={current?.title}
                loading={remove.isPending}
                onConfirm={() =>
                    current &&
                    remove.mutate(current.id, {
                        onSuccess: () => {
                            toast.success('Jurnal dihapus.');
                            onClose();
                        },
                        onError: () => toast.error('Gagal menghapus.'),
                    })
                }
            />
        </>
    );
}
