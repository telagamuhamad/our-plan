import { ArrowLeft, ImageOff, SendHorizontal, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { Avatar, Button, Card, EmptyState, Sheet, Skeleton, Textarea, toast } from '@/components/ui';
import { ApiError } from '@/lib/api';
import { timeAgo } from '@/lib/format';
import { haptic } from '@/lib/haptics';
import type { Comment, Moment } from '@/lib/types';
import { useAddComment, useComments, useDeleteComment, useDeleteMoment, useMoment } from './api';
import { MomentBody, MomentHeader, ReactionBar } from './MomentCard';

export function MomentDetailPage() {
    const id = Number(useParams().id);
    const moment = useMoment(id);
    const notFound = moment.error instanceof ApiError && (moment.error.status === 404 || moment.error.status === 403);

    return (
        <>
            <div className="mb-3 pt-2">
                <BackLink />
            </div>

            {moment.data ? (
                <MomentDetail moment={moment.data} />
            ) : moment.isPending ? (
                <Skeleton className="h-96 rounded-[var(--radius-card)]" aria-label="Memuat momen" />
            ) : (
                <Card>
                    <EmptyState
                        icon={<ImageOff />}
                        title={notFound ? 'Momen tidak ditemukan' : 'Momen belum bisa dimuat'}
                        description={notFound ? 'Mungkin sudah dihapus.' : 'Periksa koneksi, lalu coba lagi.'}
                        action={notFound ? undefined : <Button onClick={() => void moment.refetch()}>Coba lagi</Button>}
                    />
                </Card>
            )}
        </>
    );
}

function BackLink() {
    const navigate = useNavigate();

    // Dibuka dari notifikasi (tanpa riwayat): kembali ke feed, bukan keluar app.
    const hasHistory = typeof window !== 'undefined' && (window.history.state?.idx ?? 0) > 0;

    return (
        <Link
            to="/moments"
            onClick={(event) => {
                if (hasHistory) {
                    event.preventDefault();
                    navigate(-1);
                }
            }}
            className="-ml-2 inline-flex min-h-11 items-center gap-1.5 rounded-full px-2 font-semibold text-muted hover:bg-surface-2"
        >
            <ArrowLeft aria-hidden className="size-5" /> Momen
        </Link>
    );
}

function MomentDetail({ moment }: { moment: Moment }) {
    const navigate = useNavigate();
    const remove = useDeleteMoment();
    const [confirming, setConfirming] = useState(false);

    return (
        <div className="space-y-4">
            <Card className="overflow-hidden p-0">
                <MomentHeader
                    moment={moment}
                    action={
                        moment.is_mine ? (
                            <button
                                type="button"
                                aria-label="Hapus momen"
                                onClick={() => setConfirming(true)}
                                className="-mr-2 inline-flex size-11 items-center justify-center rounded-full text-muted hover:bg-surface-2"
                            >
                                <Trash2 aria-hidden className="size-5" />
                            </button>
                        ) : null
                    }
                />
                <MomentBody moment={moment} full />
                <div className="px-4 pt-3 pb-4">
                    <ReactionBar moment={moment} />
                </div>
            </Card>

            <Comments momentId={moment.id} />

            <Sheet
                open={confirming}
                onOpenChange={setConfirming}
                title="Hapus momen ini?"
                description="Foto, reaksi, dan komentarnya ikut terhapus. Tidak bisa dibatalkan."
                footer={
                    <div className="flex gap-2">
                        <Button variant="secondary" block onClick={() => setConfirming(false)}>
                            Batal
                        </Button>
                        <Button
                            variant="danger"
                            block
                            loading={remove.isPending}
                            onClick={() =>
                                remove.mutate(moment.id, {
                                    onSuccess: () => {
                                        toast.success('Momen dihapus.');
                                        void navigate('/moments', { replace: true });
                                    },
                                    onError: (error) => toast.error(error instanceof ApiError ? error.message : 'Gagal menghapus.'),
                                })
                            }
                        >
                            Hapus
                        </Button>
                    </div>
                }
            >
                <span />
            </Sheet>
        </div>
    );
}

function Comments({ momentId }: { momentId: number }) {
    const comments = useComments(momentId);
    const add = useAddComment(momentId);
    const [draft, setDraft] = useState('');

    const submit = () => {
        const content = draft.trim();
        if (!content || add.isPending) return;
        haptic(8);
        add.mutate(content, {
            onSuccess: () => setDraft(''),
            onError: (error) => toast.error(error instanceof ApiError ? error.message : 'Gagal mengirim komentar.'),
        });
    };

    return (
        <section aria-labelledby="comments-title" className="space-y-3">
            <h2 id="comments-title" className="px-1 text-sm font-semibold text-muted">
                Komentar{comments.data?.length ? ` (${comments.data.length})` : ''}
            </h2>

            {comments.isPending ? (
                <Skeleton className="h-16 rounded-2xl" />
            ) : comments.isError ? (
                <p className="px-1 text-[15px] text-muted">
                    Komentar belum bisa dimuat.{' '}
                    <button type="button" className="font-semibold text-primary-strong" onClick={() => void comments.refetch()}>
                        Coba lagi
                    </button>
                </p>
            ) : comments.data.length === 0 ? (
                <p className="px-1 text-[15px] text-muted">Belum ada komentar. Jadilah yang pertama.</p>
            ) : (
                <ul className="space-y-3">
                    {comments.data.map((comment) => (
                        <CommentItem key={comment.id} comment={comment} momentId={momentId} />
                    ))}
                </ul>
            )}

            <form
                className="flex items-end gap-2"
                onSubmit={(event) => {
                    event.preventDefault();
                    submit();
                }}
            >
                <Textarea
                    aria-label="Tulis komentar"
                    placeholder="Tulis komentar…"
                    rows={1}
                    maxLength={1000}
                    value={draft}
                    onChange={(event) => setDraft(event.target.value)}
                    className="max-h-40 min-h-12"
                />
                <Button type="submit" size="icon" aria-label="Kirim komentar" loading={add.isPending} disabled={!draft.trim()} icon={<SendHorizontal aria-hidden className="size-5" />} />
            </form>
        </section>
    );
}

function CommentItem({ comment, momentId }: { comment: Comment; momentId: number }) {
    const remove = useDeleteComment(momentId);

    return (
        <li className="flex gap-3">
            <Avatar name={comment.author.name} src={comment.author.avatar_url} size="sm" />
            <div className="min-w-0 flex-1 rounded-2xl rounded-tl-md bg-surface-2 px-3.5 py-2.5">
                <p className="text-sm">
                    <span className="font-semibold">{comment.is_mine ? 'Kamu' : comment.author.name}</span>{' '}
                    <span className="text-muted">· {timeAgo(comment.created_at)}</span>
                </p>
                <p className="text-[15px] break-words whitespace-pre-wrap">{comment.content}</p>
            </div>
            {comment.is_mine ? (
                <button
                    type="button"
                    aria-label="Hapus komentar"
                    disabled={remove.isPending}
                    onClick={() => remove.mutate(comment.id, { onError: () => toast.error('Gagal menghapus komentar.') })}
                    className="inline-flex size-11 shrink-0 items-center justify-center rounded-full text-muted hover:bg-surface-2 disabled:opacity-50"
                >
                    <Trash2 aria-hidden className="size-4" />
                </button>
            ) : null}
        </li>
    );
}
