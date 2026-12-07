import { motion } from 'motion/react';
import { useEffect, useState } from 'react';
import { Button, Card, CardTitle, Sheet, Textarea, toast } from '@/components/ui';
import { ApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import { MOODS, moodInfo } from '@/lib/daily';
import { haptic } from '@/lib/haptics';
import type { HomePerson, MoodKey } from '@/lib/types';
import { useSetMood } from './api';

/** Mood hari ini: 1 ketukan untuk check-in, catatan opsional lewat sheet. */
export function MoodCard({ me, partner }: { me: HomePerson; partner: HomePerson }) {
    const setMood = useSetMood();
    const [noteOpen, setNoteOpen] = useState(false);
    const mine = me.mood_today;
    const theirs = partner.mood_today;

    const pick = (mood: MoodKey) => {
        haptic(10);
        setMood.mutate(
            { mood, note: mine?.note ?? null },
            {
                onSuccess: () => toast.success(mine ? 'Mood diperbarui.' : `Tersimpan. ${partner.user.name} akan melihatnya.`),
                onError: (error) => toast.error(error instanceof ApiError ? error.message : 'Gagal menyimpan mood.'),
            },
        );
    };

    return (
        <Card className="p-4">
            <CardTitle className="mb-3">Mood hari ini</CardTitle>

            <div className="grid grid-cols-7 gap-1" role="radiogroup" aria-label="Mood kamu hari ini">
                {MOODS.map((mood) => {
                    const active = mine?.mood === mood.key;

                    return (
                        <motion.button
                            key={mood.key}
                            type="button"
                            role="radio"
                            aria-checked={active}
                            aria-label={mood.label}
                            disabled={setMood.isPending}
                            whileTap={{ scale: 0.85 }}
                            onClick={() => pick(mood.key)}
                            className={cn(
                                'flex aspect-square min-h-11 items-center justify-center rounded-2xl text-[26px] transition-[background-color,opacity]',
                                active ? 'ring-2 ring-inset' : mine ? 'opacity-45' : 'bg-surface-2',
                            )}
                            style={active ? { backgroundColor: `color-mix(in srgb, ${mood.color} 28%, transparent)`, ['--tw-ring-color' as string]: mood.color } : undefined}
                        >
                            <span aria-hidden>{mood.emoji}</span>
                        </motion.button>
                    );
                })}
            </div>

            {mine ? (
                <button type="button" onClick={() => setNoteOpen(true)} className="mt-2 min-h-9 text-sm font-semibold text-primary-strong">
                    {mine.note ? `“${mine.note}” · ubah` : '+ Tambah catatan'}
                </button>
            ) : (
                <p className="mt-2 text-sm text-muted">Ketuk satu, {partner.user.name} langsung tahu kabarmu.</p>
            )}

            <div className="mt-3 flex items-center gap-3 rounded-2xl bg-surface-2 px-3 py-2.5">
                <span aria-hidden className="text-2xl">
                    {theirs ? moodInfo(theirs.mood).emoji : '…'}
                </span>
                <p className="min-w-0 flex-1 text-[15px]">
                    <span className="font-semibold">{partner.user.name}</span>{' '}
                    {theirs ? (
                        <>
                            merasa {moodInfo(theirs.mood).label.toLowerCase()}
                            {theirs.note ? <span className="block truncate text-sm text-muted">“{theirs.note}”</span> : null}
                        </>
                    ) : (
                        <span className="text-muted">belum check-in hari ini</span>
                    )}
                </p>
            </div>

            <MoodNoteSheet open={noteOpen} onClose={() => setNoteOpen(false)} mood={mine?.mood ?? null} note={mine?.note ?? ''} />
        </Card>
    );
}

function MoodNoteSheet({ open, onClose, mood, note }: { open: boolean; onClose: () => void; mood: MoodKey | null; note: string }) {
    const setMood = useSetMood();
    const [value, setValue] = useState(note);

    useEffect(() => {
        if (open) setValue(note);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    if (!mood) {
        return null;
    }

    return (
        <Sheet
            open={open}
            onOpenChange={(next) => !next && onClose()}
            title={`${moodInfo(mood).emoji} Catatan mood`}
            description="Cerita singkat kenapa hari ini terasa begini."
            footer={
                <Button
                    block
                    loading={setMood.isPending}
                    onClick={() =>
                        setMood.mutate(
                            { mood, note: value.trim() || null },
                            { onSuccess: onClose, onError: (error) => toast.error(error instanceof ApiError ? error.message : 'Gagal menyimpan.') },
                        )
                    }
                >
                    Simpan
                </Button>
            }
        >
            <Textarea aria-label="Catatan mood" maxLength={500} placeholder="mis. semangat, hari ini presentasi!" value={value} onChange={(event) => setValue(event.target.value)} />
        </Sheet>
    );
}
