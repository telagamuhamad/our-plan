<?php

namespace App\Http\Resources\V1;

use App\Models\Meeting;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Meeting
 */
class MeetingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Semua tanggal dibaca di zona waktu user supaya perbandingan "hari ini" tepat.
        $today = $request->user()->localToday();
        $tz = $today->getTimezone();
        $start = $this->start_date ? CarbonImmutable::parse(substr((string) $this->start_date, 0, 10), $tz) : null;
        $end = $this->end_date ? CarbonImmutable::parse(substr((string) $this->end_date, 0, 10), $tz) : $start;

        $status = match (true) {
            $start === null => 'unscheduled',
            $today->lt($start) => 'upcoming',
            $today->gt($end) => 'done',
            default => 'ongoing',
        };

        $checklist = [
            'departure_transport' => (bool) $this->is_departure_transport_ready,
            'return_transport' => (bool) $this->is_return_transport_ready,
            'rest_place' => (bool) $this->is_rest_place_ready,
        ];

        return [
            'id' => $this->id,
            'location' => $this->location,
            'start_date' => $start?->toDateString(),
            'end_date' => $end?->toDateString(),
            'status' => $status,
            // Dihitung dari tanggal lokal user, bukan jam server.
            'days_until' => $status === 'upcoming' ? (int) $today->diffInDays($start) : 0,
            'note' => $this->note,
            'travelling_user_id' => $this->travelling_user_id,
            'checklist' => $checklist,
            'checklist_ready' => count(array_filter($checklist)),
            'checklist_total' => count($checklist),
            'trips_count' => $this->whenCounted('travels'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
