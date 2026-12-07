import { ChevronRight, Images } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { BackLink } from '@/components/BackLink';
import { Button, Card, Chip, EmptyState, Sheet, Skeleton } from '@/components/ui';
import { monthLabel } from '@/lib/plans';
import { useSession } from '@/lib/session';
import type { GalleryItem } from '@/lib/types';
import { useGallery } from './api';

type Source = 'all' | 'moment' | 'trip' | 'story';

const SOURCES: { key: Source; label: string }[] = [
    { key: 'all', label: 'Semua' },
    { key: 'moment', label: 'Momen' },
    { key: 'trip', label: 'Jalan-jalan' },
    { key: 'story', label: 'Cerita ketemuan' },
];

/** "YYYY-MM" di zona waktu user. */
function monthOf(iso: string | null, timeZone: string): string {
    if (!iso) return '0000-00';
    const parts = new Intl.DateTimeFormat('en-CA', { year: 'numeric', month: '2-digit', timeZone }).formatToParts(new Date(iso));

    return `${parts.find((p) => p.type === 'year')?.value}-${parts.find((p) => p.type === 'month')?.value}`;
}

function sourceLink(item: GalleryItem): { to: string; label: string } {
    if (item.source === 'moment') return { to: `/moments/${item.parent_id}`, label: 'Buka momen' };
    if (item.source === 'trip') return { to: `/plans/trips/${item.parent_id}`, label: `Buka ${item.parent_title ?? 'perjalanan'}` };

    return { to: `/plans/meetings/${item.parent_id}`, label: `Cerita ketemuan ${item.parent_title ?? ''}`.trim() };
}

/** Galeri bersama: foto momen, perjalanan, dan cerita ketemuan, dikelompokkan per bulan. */
export function GalleryPage() {
    const { user } = useSession();
    const [source, setSource] = useState<Source>('all');
    const gallery = useGallery(source);
    const [viewing, setViewing] = useState<GalleryItem | null>(null);
    const zone = user?.timezone ?? 'Asia/Jakarta';

    const items = gallery.data?.pages.flatMap((page) => page.data) ?? [];
    const groups: { month: string; items: GalleryItem[] }[] = [];
    for (const item of items) {
        const month = monthOf(item.taken_at, zone);
        const last = groups[groups.length - 1];
        if (last?.month === month) last.items.push(item);
        else groups.push({ month, items: [item] });
    }

    return (
        <>
            <div className="pt-2">
                <BackLink to="/moments" label="Kembali" />
            </div>
            <header className="mt-1 mb-4">
                <h1 className="font-display text-[28px] leading-tight font-semibold">Galeri</h1>
                <p className="mt-1 text-[15px] text-muted">Semua foto kalian di satu tempat</p>
            </header>

            <div className="-mx-4 mb-4 flex gap-2 overflow-x-auto px-4 [scrollbar-width:none]" role="group" aria-label="Sumber foto">
                {SOURCES.map((item) => (
                    <Chip key={item.key} className="shrink-0" selected={source === item.key} onClick={() => setSource(item.key)}>
                        {item.label}
                    </Chip>
                ))}
            </div>

            {gallery.isPending ? (
                <div className="grid grid-cols-3 gap-1.5" aria-busy="true" aria-label="Memuat galeri">
                    {Array.from({ length: 9 }, (_, index) => (
                        <Skeleton key={index} className="aspect-square rounded-xl" />
                    ))}
                </div>
            ) : gallery.isError ? (
                <Card>
                    <EmptyState icon={<Images />} title="Galeri belum bisa dimuat" action={<Button onClick={() => void gallery.refetch()}>Coba lagi</Button>} />
                </Card>
            ) : items.length === 0 ? (
                <Card>
                    <EmptyState icon={<Images />} title="Belum ada foto" description="Foto dari momen, perjalanan, dan cerita ketemuan akan terkumpul di sini." />
                </Card>
            ) : (
                <div className="space-y-5 pb-8">
                    {groups.map((group) => (
                        <section key={group.month} aria-label={monthLabel(group.month, 'long')}>
                            <h2 className="mb-2 px-1 text-sm font-semibold text-muted">{monthLabel(group.month, 'long')}</h2>
                            <ul className="grid grid-cols-3 gap-1.5">
                                {group.items.map((item) => (
                                    <li key={item.key}>
                                        <button type="button" onClick={() => setViewing(item)} className="block aspect-square w-full overflow-hidden rounded-xl bg-surface-2">
                                            <img src={item.thumb_url} alt={item.caption ?? item.parent_title ?? 'Foto'} loading="lazy" className="size-full object-cover" />
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))}
                    {gallery.hasNextPage ? (
                        <div className="flex justify-center">
                            <Button variant="ghost" loading={gallery.isFetchingNextPage} onClick={() => void gallery.fetchNextPage()}>
                                Muat foto sebelumnya
                            </Button>
                        </div>
                    ) : null}
                </div>
            )}

            <Sheet open={viewing !== null} onOpenChange={(open) => !open && setViewing(null)} title={viewing?.parent_title ?? 'Foto'}>
                {viewing ? (
                    <div className="space-y-3 pb-2">
                        <img src={viewing.url} alt={viewing.caption ?? 'Foto'} className="max-h-[60dvh] w-full rounded-2xl bg-surface-2 object-contain" />
                        {viewing.caption ? <p className="text-[15px] break-words whitespace-pre-wrap">{viewing.caption}</p> : null}
                        <Link to={sourceLink(viewing).to} className="flex min-h-11 items-center justify-between rounded-2xl bg-surface-2 px-4 font-semibold">
                            {sourceLink(viewing).label}
                            <ChevronRight aria-hidden className="size-5" />
                        </Link>
                    </div>
                ) : null}
            </Sheet>
        </>
    );
}
