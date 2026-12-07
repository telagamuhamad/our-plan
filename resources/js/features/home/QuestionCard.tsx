import { Lock, MessageCircleHeart, Phone } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router';
import { Button, Card, Sheet, Textarea, toast } from '@/components/ui';
import { ApiError } from '@/lib/api';
import { haptic } from '@/lib/haptics';
import type { Question } from '@/lib/types';
import { useAnswerQuestion } from './api';

/**
 * Pertanyaan hari ini. Jawaban pasangan baru terlihat setelah aku menjawab
 * (disembunyikan di API, bukan hanya di UI). Dibuka otomatis dari push (?sheet=question).
 */
export function QuestionCard({ question, partnerName }: { question: Question; partnerName: string }) {
    const [params, setParams] = useSearchParams();
    const open = params.get('sheet') === 'question';
    const answered = question.my_answer !== null;
    const byCall = question.my_answer_mode === 'call' && !answered;

    const setOpen = (value: boolean) =>
        setParams(
            (current) => {
                const next = new URLSearchParams(current);
                if (value) next.set('sheet', 'question');
                else next.delete('sheet');

                return next;
            },
            { replace: !value },
        );

    return (
        <Card className="p-4">
            <p className="flex items-center gap-2 text-sm font-semibold text-muted">
                <MessageCircleHeart aria-hidden className="size-4 text-primary" />
                Pertanyaan hari ini
            </p>
            <p className="mt-2 font-display text-lg leading-snug font-semibold">“{question.question}”</p>

            <div className="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
                <Button size="md" variant={answered ? 'secondary' : 'primary'} onClick={() => setOpen(true)}>
                    {answered ? (question.partner_answer ? 'Lihat jawaban berdua' : 'Lihat jawabanku') : byCall ? 'Jawab di sini saja' : 'Jawab'}
                </Button>
                <PartnerState question={question} partnerName={partnerName} />
            </div>

            <QuestionSheet open={open} onClose={() => setOpen(false)} question={question} partnerName={partnerName} />
        </Card>
    );
}

function PartnerState({ question, partnerName }: { question: Question; partnerName: string }) {
    if (question.my_answer_mode === 'call' && question.my_answer === null) {
        return (
            <span className="flex items-center gap-1.5 text-sm text-muted">
                <Phone aria-hidden className="size-4" /> Dijawab saat telepon
            </span>
        );
    }

    if (!question.partner_answered) {
        return <span className="text-sm text-muted">{partnerName} belum menjawab</span>;
    }

    return question.partner_answer === null ? (
        <span className="flex items-center gap-1.5 text-sm font-semibold text-primary-strong">
            <Lock aria-hidden className="size-4" /> {partnerName} sudah menjawab
        </span>
    ) : (
        <span className="text-sm text-muted">Kalian berdua sudah menjawab 💞</span>
    );
}

function QuestionSheet({ open, onClose, question, partnerName }: { open: boolean; onClose: () => void; question: Question; partnerName: string }) {
    const answer = useAnswerQuestion();
    const [value, setValue] = useState(question.my_answer ?? '');
    const [editing, setEditing] = useState(question.my_answer === null);

    useEffect(() => {
        if (open) {
            setValue(question.my_answer ?? '');
            setEditing(question.my_answer === null);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const submit = (mode: 'app' | 'call') => {
        haptic(12);
        answer.mutate(mode === 'call' ? { id: question.id, answer_mode: 'call' } : { id: question.id, answer: value.trim(), answer_mode: 'app' }, {
            onSuccess: (updated) => {
                setEditing(false);
                if (mode === 'call') {
                    toast.success('Oke, dijawab saat telepon nanti 📞');
                    onClose();
                } else if (updated.partner_answer !== null && question.partner_answer === null) {
                    toast.success(`Jawaban ${partnerName} sekarang terbuka 💞`);
                } else {
                    toast.success('Jawaban tersimpan.');
                }
            },
            onError: (error) => toast.error(error instanceof ApiError ? error.message : 'Gagal menyimpan jawaban.'),
        });
    };

    return (
        <Sheet open={open} onOpenChange={(next) => !next && onClose()} title="Pertanyaan hari ini" description={`“${question.question}”`}>
            <div className="space-y-4 pb-2">
                <section>
                    <h3 className="mb-2 text-sm font-semibold text-muted">Jawabanmu</h3>
                    {editing ? (
                        <div className="space-y-3">
                            <Textarea aria-label="Jawabanmu" rows={4} maxLength={2000} autoFocus placeholder="Tulis dengan jujur, dia akan senang membacanya." value={value} onChange={(event) => setValue(event.target.value)} />
                            <Button block loading={answer.isPending} disabled={value.trim() === ''} onClick={() => submit('app')}>
                                Kirim jawaban
                            </Button>
                            {question.my_answer === null ? (
                                <Button block variant="ghost" icon={<Phone aria-hidden className="size-4" />} disabled={answer.isPending} onClick={() => submit('call')}>
                                    Jawab saat telepon saja
                                </Button>
                            ) : null}
                        </div>
                    ) : (
                        <div className="rounded-2xl bg-surface-2 p-3">
                            <p className="whitespace-pre-wrap">{question.my_answer}</p>
                            <button type="button" className="mt-2 min-h-9 text-sm font-semibold text-primary-strong" onClick={() => setEditing(true)}>
                                Ubah jawaban
                            </button>
                        </div>
                    )}
                </section>

                <section>
                    <h3 className="mb-2 text-sm font-semibold text-muted">Jawaban {partnerName}</h3>
                    {question.partner_answer !== null ? (
                        <p className="rounded-2xl bg-primary-soft p-3 whitespace-pre-wrap text-on-primary-soft">{question.partner_answer}</p>
                    ) : (
                        <p className="flex items-center gap-2 rounded-2xl bg-surface-2 p-3 text-[15px] text-muted">
                            <Lock aria-hidden className="size-4 shrink-0" />
                            {question.partner_answered
                                ? `${partnerName} sudah menjawab. Jawabanmu dulu, lalu jawabannya terbuka.`
                                : question.partner_answer_mode === 'call'
                                  ? `${partnerName} ingin menjawab saat telepon.`
                                  : `${partnerName} belum menjawab. Nanti kamu dikabari.`}
                        </p>
                    )}
                </section>
            </div>
        </Sheet>
    );
}
