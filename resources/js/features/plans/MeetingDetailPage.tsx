import { Check, ImagePlus, Lock, Pencil, Trash2, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useNavigate, useParams } from 'react-router';
import { BackLink } from '@/components/BackLink';
import { ConfirmSheet } from '@/components/ConfirmSheet';
import { Avatar, Button, Card, CardTitle, EmptyState, Skeleton, Textarea, toast } from '@/components/ui';
import { ApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import { haptic } from '@/lib/haptics';
import { dateRange } from '@/lib/plans';
import { useSession } from '@/lib/session';
import type { MeetingDetail, MeetingStory } from '@/lib/types';
import { useAddStoryPhoto, useDeleteMeeting, useDeleteStoryPhoto, useMeeting, useStories, useToggleChecklist, useTrips, useWriteStory } from './api';
import { MeetingFormSheet, TripFormSheet } from './forms';
import { MeetingBadge, TripGrid } from './PlansPage';

export function MeetingDetailPage() {
    const id = Number(useParams().id);
    const meeting = useMeeting(id);
    const notFound = meeting.error instanceof ApiError && meeting.error.status === 404;

    return (
        <>
            <div className="mb-3 pt-2">
                <BackLink to="/plans" label="Rencana" />
            </div>
            {meeting.data ? (
                <MeetingDetailView meeting={meeting.data} />
            ) : meeting.isPending ? (
                <Skeleton className="h-64 rounded-[var(--radius-card)]" aria-label="Memuat ketemuan" />
            ) : (
                <Card>
                    <EmptyState
                        icon={<span>🧳</span>}
                        title={notFound ? 'Ketemuan tidak ditemukan' : 'Belum bisa dimuat'}
                        description={notFound ? 'Mungkin sudah dihapus.' : 'Periksa koneksi, lalu coba lagi.'}
                        action={notFound ? undefined : <Button onClick={() => void meeting.refetch()}>Coba lagi</Button>}
                    />
                </Card>
            )}
        </>
    );
}

function MeetingDetailView({ meeting }: { meeting: MeetingDetail }) {
    const navigate = useNavigate();
    const { user, couple } = useSession();
    const remove = useDeleteMeeting();
    const [sheet, setSheet] = useState<'edit' | 'delete' | 'trip' | null>(null);
    const traveller = meeting.travelling_user_id === user?.id ? 'Kamu' : meeting.travelling_user_id === couple?.partner?.id ? couple?.partner?.name : null;

    return (
        <div className="space-y-4 pb-8">
            <Card className="overflow-hidden p-0">
                <div className="bg-[color-mix(in_srgb,var(--accent-2)_18%,transparent)] p-5">
                    <div className="flex items-start justify-between gap-3">
                        <div className="min-w-0">
                            <h1 className="font-display text-[26px] leading-tight font-semibold">{meeting.location ?? 'Ketemuan'}</h1>
                            <p className="mt-1 text-[15px] text-muted">{dateRange(meeting.start_date, meeting.end_date)}</p>
                        </div>
                        <MeetingBadge meeting={meeting} />
                    </div>
                    {meeting.status === 'upcoming' ? (
                        <p className="mt-4 font-display text-hero leading-none font-semibold tabular">
                            {meeting.days_until}
                            <span className="ml-2 font-sans text-base font-semibold text-muted">hari lagi</span>
                        </p>
                    ) : null}
                    {traveller ? <p className="mt-3 text-sm">✈️ {traveller} yang berangkat</p> : null}
                    {meeting.note ? <p className="mt-3 text-[15px] break-words whitespace-pre-wrap">{meeting.note}</p> : null}
                </div>
                <div className="flex gap-2 p-3">
                    <Button variant="ghost" icon={<Pencil aria-hidden className="size-4" />} onClick={() => setSheet('edit')}>
                        Ubah
                    </Button>
                    <Button variant="ghost" icon={<Trash2 aria-hidden className="size-4" />} onClick={() => setSheet('delete')}>
                        Hapus
                    </Button>
                </div>
            </Card>

            {meeting.status !== 'done' ? <Checklist meeting={meeting} /> : null}

            <Stories meeting={meeting} />

            <MeetingTrips meetingId={meeting.id} onAdd={() => setSheet('trip')} />

            <MeetingFormSheet open={sheet === 'edit'} onOpenChange={(open) => !open && setSheet(null)} initial={meeting} />
            <TripFormSheet open={sheet === 'trip'} onOpenChange={(open) => !open && setSheet(null)} meetingId={meeting.id} />
            <ConfirmSheet
                open={sheet === 'delete'}
                onOpenChange={(open) => !open && setSheet(null)}
                title="Hapus ketemuan ini?"
                description="Perjalanan yang terkait tetap ada, hanya tidak lagi terhubung ke ketemuan ini."
                loading={remove.isPending}
                onConfirm={() =>
                    remove.mutate(meeting.id, {
                        onSuccess: () => {
                            toast.success('Ketemuan dihapus.');
                            void navigate('/plans', { replace: true });
                        },
                        onError: () => toast.error('Gagal menghapus.'),
                    })
                }
            />
        </div>
    );
}

const CHECKLIST = [
    { key: 'departure_transport', field: 'is_departure_transport_ready', label: 'Tiket berangkat' },
    { key: 'return_transport', field: 'is_return_transport_ready', label: 'Tiket pulang' },
    { key: 'rest_place', field: 'is_rest_place_ready', label: 'Penginapan' },
] as const;

function Checklist({ meeting }: { meeting: MeetingDetail }) {
    const toggle = useToggleChecklist(meeting);

    return (
        <Card className="p-4">
            <CardTitle className="mb-2">
                Persiapan · {meeting.checklist_ready}/{meeting.checklist_total}
            </CardTitle>
            <ul>
                {CHECKLIST.map((item) => {
                    const done = meeting.checklist[item.key];

                    return (
                        <li key={item.key}>
                            <button
                                type="button"
                                role="checkbox"
                                aria-checked={done}
                                onClick={() => {
                                    haptic(done ? 6 : 12);
                                    toggle.mutate({ [item.field]: !done }, { onError: () => toast.error('Gagal menyimpan persiapan.') });
                                }}
                                className="flex min-h-12 w-full items-center gap-3 rounded-2xl px-1 text-left"
                            >
                                <span className={cn('inline-flex size-6 items-center justify-center rounded-md ring-2 ring-inset', done ? 'bg-primary-strong text-on-primary ring-primary-strong' : 'ring-muted')}>
                                    {done ? <Check aria-hidden className="size-4" strokeWidth={3} /> : null}
                                </span>
                                <span className={cn('text-[15px]', done && 'text-muted line-through')}>{item.label}</span>
                            </button>
                        </li>
                    );
                })}
            </ul>
        </Card>
    );
}

function MeetingTrips({ meetingId, onAdd }: { meetingId: number; onAdd: () => void }) {
    const trips = useTrips({ meeting_id: meetingId });

    return (
        <section aria-labelledby="meeting-trips">
            <div className="mb-2 flex items-center justify-between px-1">
                <h2 id="meeting-trips" className="text-sm font-semibold text-muted">
                    Tempat yang dikunjungi
                </h2>
                <button type="button" className="min-h-9 text-sm font-semibold text-primary-strong" onClick={onAdd}>
                    + Tambah
                </button>
            </div>
            {trips.data?.length ? <TripGrid trips={trips.data} /> : <p className="px-1 text-[15px] text-muted">{trips.isPending ? 'Memuat…' : 'Belum ada tempat. Tambahkan untuk menyimpan foto dan jurnalnya.'}</p>}
        </section>
    );
}

/* ---------- Cerita Ketemuan ---------- */

function Stories({ meeting }: { meeting: MeetingDetail }) {
    const { couple } = useSession();
    const stories = useStories(meeting.id);
    const partnerName = couple?.partner?.name ?? 'Pasanganmu';

    if (!stories.data) return null;
    const { can_write: canWrite, mine, partner } = stories.data;

    if (!canWrite && !mine) {
        return (
            <Card className="p-4">
                <CardTitle>Cerita ketemuan</CardTitle>
                <p className="mt-1 text-[15px] text-muted">Setelah ketemuan dimulai, kalian masing-masing bisa menulis momen favorit + 3 foto.</p>
            </Card>
        );
    }

    return (
        <section aria-labelledby="stories" className="space-y-3">
            <h2 id="stories" className="px-1 text-sm font-semibold text-muted">
                Cerita ketemuan
            </h2>
            <MyStory meetingId={meeting.id} story={mine} />
            <Card className="p-4">
                {partner.story ? (
                    <StoryView story={partner.story} />
                ) : partner.written ? (
                    <p className="flex items-center gap-2 text-[15px] font-semibold text-primary-strong">
                        <Lock aria-hidden className="size-4" /> {partnerName} sudah menulis. Tulis ceritamu untuk membukanya.
                    </p>
                ) : (
                    <p className="text-[15px] text-muted">{partnerName} belum menulis cerita.</p>
                )}
            </Card>
        </section>
    );
}

function StoryView({ story, onRemovePhoto }: { story: MeetingStory; onRemovePhoto?: (photoId: number) => void }) {
    return (
        <div>
            {story.author ? (
                <p className="mb-2 flex items-center gap-2 text-sm font-semibold">
                    <Avatar name={story.author.name} src={story.author.avatar_url} size="sm" /> {story.is_mine ? 'Ceritaku' : `Cerita ${story.author.name}`}
                </p>
            ) : null}
            <p className="text-[15px] break-words whitespace-pre-wrap">{story.highlight}</p>
            {story.photos.length ? (
                <div className="mt-3 grid grid-cols-3 gap-2">
                    {story.photos.map((photo, index) => (
                        <div key={photo.id} className="relative">
                            <a href={photo.url} target="_blank" rel="noreferrer" className="block aspect-square overflow-hidden rounded-xl bg-surface-2">
                                <img src={photo.thumb_url} alt={`Foto cerita ${index + 1}`} loading="lazy" className="size-full object-cover" />
                            </a>
                            {onRemovePhoto ? (
                                <button
                                    type="button"
                                    aria-label={`Hapus foto ${index + 1}`}
                                    onClick={() => onRemovePhoto(photo.id)}
                                    className="absolute top-1 right-1 inline-flex size-9 items-center justify-center rounded-full bg-[rgb(28_25_23/0.6)] text-white"
                                >
                                    <X aria-hidden className="size-4" />
                                </button>
                            ) : null}
                        </div>
                    ))}
                </div>
            ) : null}
        </div>
    );
}

function MyStory({ meetingId, story }: { meetingId: number; story: MeetingStory | null }) {
    const write = useWriteStory(meetingId);
    const addPhoto = useAddStoryPhoto(meetingId);
    const removePhoto = useDeleteStoryPhoto(meetingId);
    const [editing, setEditing] = useState(story === null);
    const [draft, setDraft] = useState(story?.highlight ?? '');
    const fileInput = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (!editing) setDraft(story?.highlight ?? '');
    }, [story, editing]);

    const save = () =>
        write.mutate(draft.trim(), {
            onSuccess: (result) => {
                setEditing(false);
                toast.success(story ? 'Cerita diperbarui.' : result && result.partner.story ? 'Tersimpan. Cerita pasanganmu sekarang terbuka 💞' : 'Ceritamu tersimpan 📖');
            },
            onError: (error) => toast.error(error instanceof ApiError ? error.message : 'Gagal menyimpan cerita.'),
        });

    if (editing || !story) {
        return (
            <Card className="space-y-3 p-4">
                <Textarea aria-label="Ceritaku" rows={4} maxLength={2000} placeholder="Momen yang paling kamu ingat dari ketemuan ini…" value={draft} onChange={(e) => setDraft(e.target.value)} />
                <div className="flex gap-2">
                    <Button loading={write.isPending} disabled={!draft.trim()} onClick={save}>
                        Simpan cerita
                    </Button>
                    {story ? (
                        <Button variant="ghost" onClick={() => setEditing(false)}>
                            Batal
                        </Button>
                    ) : null}
                </div>
            </Card>
        );
    }

    return (
        <Card className="p-4">
            <StoryView story={story} onRemovePhoto={(photoId) => removePhoto.mutate(photoId, { onError: () => toast.error('Gagal menghapus foto.') })} />
            <div className="mt-3 flex flex-wrap gap-2">
                <Button variant="secondary" icon={<Pencil aria-hidden className="size-4" />} onClick={() => setEditing(true)}>
                    Ubah
                </Button>
                {story.photos.length < 3 ? (
                    <Button variant="secondary" icon={<ImagePlus aria-hidden className="size-4" />} loading={addPhoto.isPending} onClick={() => fileInput.current?.click()}>
                        Tambah foto ({story.photos.length}/3)
                    </Button>
                ) : null}
            </div>
            <input
                ref={fileInput}
                type="file"
                accept="image/*"
                className="sr-only"
                tabIndex={-1}
                aria-label="Pilih foto cerita"
                onChange={(event) => {
                    const file = event.target.files?.[0];
                    event.target.value = '';
                    if (file) addPhoto.mutate(file, { onError: (error) => toast.error(error instanceof ApiError ? error.message : 'Gagal mengunggah foto.') });
                }}
            />
        </Card>
    );
}
