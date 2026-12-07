import { ChevronRight } from 'lucide-react';
import { Link } from 'react-router';
import { Card } from '@/components/ui';
import type { SpecialDate } from '@/lib/types';
import { KINDS, countdownLabel } from './SpecialDatesPage';

/** Kartu beranda: tanggal spesial terdekat (≤ 30 hari). */
export function SpecialDateCard({ date }: { date: SpecialDate }) {
    return (
        <Link to="/us/dates" className="block">
            <Card className="flex items-center gap-3 p-4">
                <span aria-hidden className="text-2xl">
                    {KINDS[date.kind].emoji}
                </span>
                <span className="min-w-0 flex-1">
                    <span className="block truncate font-semibold">
                        {date.title}
                        {date.years ? ` ke-${date.years}` : ''}
                    </span>
                    <span className="block text-sm text-muted">{countdownLabel(date.days_until)}</span>
                </span>
                <ChevronRight aria-hidden className="size-5 shrink-0 text-muted" />
            </Card>
        </Link>
    );
}
