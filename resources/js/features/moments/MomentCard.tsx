import { MessageCircle } from 'lucide-react';
import { motion } from 'motion/react';
import { Link } from 'react-router';
import { Avatar, Card, toast } from '@/components/ui';
import { ApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import { REACTIONS } from '@/lib/daily';
import { timeAgo } from '@/lib/format';
import { haptic } from '@/lib/haptics';
import type { Moment } from '@/lib/types';
import { useReact } from './api';

/** Isi momen: foto, voice note, dan/atau tulisan. `full` = foto ukuran asli (halaman detail). */
export function MomentBody({ moment, full = false }: { moment: Moment; full?: boolean }) {
    const media = moment.media;

    return (
        <>
            {moment.type === 'photo' && media ? (
                <img
                    src={full ? media.url : (media.thumb_url ?? media.url)}
                    alt={moment.content ?? `Foto dari ${moment.author.name}`}
                    loading="lazy"
                    width={media.width ?? undefined}
                    height={media.height ?? undefined}
                    className="max-h-[70dvh] w-full bg-surface-2 object-cover"
                    style={media.width && media.height ? { aspectRatio: `${media.width} / ${media.height}` } : undefined}
                />
            ) : null}
            {moment.type === 'voice' && media ? (
                <div className="px-4 pt-1">
                    <audio controls preload="none" src={media.url} className="w-full" aria-label={`Pesan suara dari ${moment.author.name}`} />
                </div>
            ) : null}
            {moment.content ? (
                <p className={cn('px-4 text-[16px] break-words whitespace-pre-wrap', moment.type === 'text' ? 'pt-1 text-[17px]' : 'pt-3', !full && 'line-clamp-[12]')}>
                    {moment.content}
                </p>
            ) : null}
        </>
    );
}

export function MomentHeader({ moment, action }: { moment: Moment; action?: React.ReactNode }) {
    return (
        <div className="flex items-center gap-3 px-4 pt-4 pb-3">
            <Avatar name={moment.author.name} src={moment.author.avatar_url} size="sm" />
            <div className="min-w-0 flex-1">
                <p className="truncate font-semibold">{moment.is_mine ? 'Kamu' : moment.author.name}</p>
                <p className="text-xs text-muted">
                    <time dateTime={moment.posted_at ?? undefined}>{timeAgo(moment.posted_at)}</time>
                </p>
            </div>
            {action}
        </div>
    );
}

/** Satu reaksi per orang. Ketuk emoji yang sama lagi untuk membatalkan. */
export function ReactionBar({ moment }: { moment: Moment }) {
    const react = useReact(moment);
    const { summary, mine } = moment.reactions;

    return (
        <div className="flex flex-wrap gap-1" role="group" aria-label="Reaksi">
            {REACTIONS.map((reaction) => {
                const count = summary[reaction.key] ?? 0;
                const active = mine === reaction.key;

                return (
                    <motion.button
                        key={reaction.key}
                        type="button"
                        whileTap={{ scale: 0.85 }}
                        aria-pressed={active}
                        aria-label={`${reaction.label}${count ? `, ${count}` : ''}`}
                        onClick={() => {
                            haptic(8);
                            react.mutate(active ? null : reaction.key, {
                                onError: (error) => toast.error(error instanceof ApiError ? error.message : 'Gagal menyimpan reaksi.'),
                            });
                        }}
                        className={cn(
                            'inline-flex min-h-10 min-w-11 items-center justify-center gap-1 rounded-full px-2 text-[15px] transition-colors',
                            active ? 'bg-primary-soft font-semibold text-on-primary-soft ring-1 ring-primary ring-inset' : count ? 'bg-surface-2' : 'bg-surface-2 opacity-70',
                        )}
                    >
                        <span aria-hidden>{reaction.emoji}</span>
                        {count ? <span className="text-sm tabular">{count}</span> : null}
                    </motion.button>
                );
            })}
        </div>
    );
}

/** Kartu di feed: ketuk isi atau jumlah komentar untuk membuka detail. */
export function MomentCard({ moment }: { moment: Moment }) {
    const href = `/moments/${moment.id}`;

    return (
        <article aria-label={`Momen dari ${moment.is_mine ? 'kamu' : moment.author.name}`}>
            <Card className="overflow-hidden p-0">
                <MomentHeader moment={moment} />
                <Link to={href} className="block">
                    <MomentBody moment={moment} />
                </Link>
                <div className="flex items-center justify-between gap-2 px-4 pt-3 pb-4">
                    <ReactionBar moment={moment} />
                    <Link to={href} className="inline-flex min-h-9 shrink-0 items-center gap-1.5 text-sm font-semibold text-muted">
                        <MessageCircle aria-hidden className="size-4" />
                        <span className="tabular">{moment.comments_count}</span>
                        <span className="sr-only">komentar</span>
                    </Link>
                </div>
            </Card>
        </article>
    );
}
