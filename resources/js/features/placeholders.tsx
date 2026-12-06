import { CalendarHeart, Images, PiggyBank } from 'lucide-react';
import { PageHeader } from '@/app/AppShell';
import { Card, EmptyState } from '@/components/ui';

/** Tab yang fiturnya dibangun di Fase 3–4. Untuk sementara versi lama masih bisa dipakai. */
function ComingSoon({ title, subtitle, icon, description }: { title: string; subtitle: string; icon: React.ReactNode; description: string }) {
    return (
        <>
            <PageHeader title={title} subtitle={subtitle} />
            <Card>
                <EmptyState
                    icon={icon}
                    title="Segera hadir"
                    description={description}
                    action={
                        <a href="/dashboard" className="text-[15px] font-semibold text-primary-strong">
                            Buka versi lama
                        </a>
                    }
                />
            </Card>
        </>
    );
}

export function MomentsPage() {
    return <ComingSoon title="Momen" subtitle="Cerita kecil kalian hari ini" icon={<Images />} description="Foto, tulisan, dan voice note berdua akan tinggal di sini." />;
}

export function PlansPage() {
    return (
        <ComingSoon title="Rencana" subtitle="Ketemuan, perjalanan, dan target" icon={<CalendarHeart />} description="Hitung mundur ketemu, checklist persiapan, perjalanan, goals, dan tugas berdua." />
    );
}

export function SavingsPage() {
    return <ComingSoon title="Tabungan" subtitle="Menabung untuk mimpi berdua" icon={<PiggyBank />} description="Target, setoran, setoran rutin, dan perkembangan tabungan kalian." />;
}
