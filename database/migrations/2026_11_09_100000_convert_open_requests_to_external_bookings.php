<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Neuer Ablauf: Gast-Anfragen sind direkt „externe“ Vormerkungen in den Freigaben.
 * Offene Anfragen aus dem alten Ablauf (noch ohne Buchung) werden hier umgewandelt.
 */
return new class extends Migration
{
    public function up(): void
    {
        $open = DB::table('booking_requests')
            ->where('status', 'new')
            ->whereNull('anonymized_at')
            ->whereNotExists(fn ($q) => $q->from('bookings')->whereColumn('bookings.booking_request_id', 'booking_requests.id'))
            ->get();

        foreach ($open as $r) {
            $label = $r->organization ? " ({$r->organization})" : '';
            $bookingId = DB::table('bookings')->insertGetId([
                'booking_request_id' => $r->id,
                'title' => $r->purpose.$label,
                'description' => $r->message,
                'is_title_public' => false,
                'starts_at' => $r->starts_at,
                'ends_at' => $r->ends_at,
                'is_whole_house' => $r->is_whole_house,
                'status' => 'pending',
                'contact_name' => $r->name.$label,
                'contact_email' => $r->email,
                'contact_phone' => $r->phone,
                'attendees' => $r->attendees,
                'price' => $r->price_estimate,
                'created_at' => $r->created_at,
                'updated_at' => now(),
            ]);

            $rooms = DB::table('booking_request_room')->where('booking_request_id', $r->id)->pluck('room_id');
            DB::table('booking_room')->insert($rooms->map(fn ($room) => ['booking_id' => $bookingId, 'room_id' => $room])->all());
        }
    }

    public function down(): void
    {
        // Nicht umkehrbar ohne Datenverlust; die Buchungen bleiben bestehen.
    }
};
