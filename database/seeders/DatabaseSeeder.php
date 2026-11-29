<?php

namespace Database\Seeders;

use App\Models\AdditionalFacility;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's master data (Admin & Customer accounts, Meeting Rooms, Additional Facilities, and Sample Bookings per FR-14).
     */
    public function run(): void
    {
        // 1. Akun Default Admin & Contoh Penyewa (Customer)
        User::updateOrCreate(
            ['email' => 'admin@ruangkita.id'],
            [
                'name' => 'Admin RuangKita',
                'phone' => '081100001111',
                'role' => 'admin',
                'password' => bcrypt('password'),
            ]
        );

        $customerBudi = User::updateOrCreate(
            ['email' => 'budi@ruangkita.id'],
            [
                'name' => 'Budi Santoso',
                'phone' => '081234567890',
                'role' => 'customer',
                'password' => bcrypt('password'),
            ]
        );

        $customerSiti = User::updateOrCreate(
            ['email' => 'siti@ruangkita.id'],
            [
                'name' => 'Siti Rahmawati',
                'phone' => '081298765432',
                'role' => 'customer',
                'password' => bcrypt('password'),
            ]
        );

        // 2. Data Master Ruangan Meeting (Minimal 3 ruang sesuai FR-14)
        $roomNusantara = Room::updateOrCreate(
            ['name' => 'Ruang Nusantara'],
            [
                'capacity' => 12,
                'length_m' => 8.0,
                'width_m' => 5.0,
                'layout_type' => Room::LAYOUT_BOARDROOM,
                'facilities' => ['Smart TV 65"', 'Proyektor HD', 'Whiteboard', 'High-Speed WiFi', 'AC', 'Video Conference'],
                'price_per_hour' => 200000,
                'is_active' => true,
            ]
        );

        $roomGaruda = Room::updateOrCreate(
            ['name' => 'Ruang Garuda'],
            [
                'capacity' => 8,
                'length_m' => 6.0,
                'width_m' => 4.0,
                'layout_type' => Room::LAYOUT_BOARDROOM,
                'facilities' => ['Smart TV 55"', 'Whiteboard', 'High-Speed WiFi', 'AC'],
                'price_per_hour' => 150000,
                'is_active' => true,
            ]
        );

        $roomKhatulistiwa = Room::updateOrCreate(
            ['name' => 'Ruang Khatulistiwa'],
            [
                'capacity' => 6,
                'length_m' => 4.5,
                'width_m' => 3.5,
                'layout_type' => Room::LAYOUT_POD,
                'facilities' => ['Monitor HDMI', 'Whiteboard', 'High-Speed WiFi', 'AC'],
                'price_per_hour' => 100000,
                'is_active' => true,
            ]
        );

        $roomMerapi = Room::updateOrCreate(
            ['name' => 'Ruang Merapi'],
            [
                'capacity' => 20,
                'length_m' => 10.0,
                'width_m' => 6.5,
                'layout_type' => Room::LAYOUT_U_SHAPE,
                'facilities' => ['Dual Proyektor', 'Sound System', 'Podium', 'Whiteboard', 'High-Speed WiFi', 'AC'],
                'price_per_hour' => 350000,
                'is_active' => true,
            ]
        );

        // 3. Data Master Fasilitas Tambahan (Add-ons)
        AdditionalFacility::updateOrCreate(
            ['name' => 'Paket Coffee Break & Snack'],
            [
                'description' => 'Kopi, teh, air mineral, dan 2 macam kudapan per peserta',
                'price' => 35000,
                'pricing_type' => AdditionalFacility::PRICING_PER_PARTICIPANT,
                'is_active' => true,
            ]
        );

        AdditionalFacility::updateOrCreate(
            ['name' => 'Proyektor & Layar Portable Ekstra'],
            [
                'description' => 'Unit proyektor Full HD tambahan beserta layar tripod',
                'price' => 50000,
                'pricing_type' => AdditionalFacility::PRICING_PER_HOUR,
                'is_active' => true,
            ]
        );

        AdditionalFacility::updateOrCreate(
            ['name' => 'Kamera Video Conference 360° & Speakerphone'],
            [
                'description' => 'Set kamera omnidirectional + mikrofon speaker untuk hybrid meeting',
                'price' => 100000,
                'pricing_type' => AdditionalFacility::PRICING_PER_BOOKING,
                'is_active' => true,
            ]
        );

        AdditionalFacility::updateOrCreate(
            ['name' => 'Papan Flipchart & Kertas A1 + Spidol'],
            [
                'description' => 'Standing flipchart lengkap dengan 20 lembar kertas A1 dan spidol warna',
                'price' => 45000,
                'pricing_type' => AdditionalFacility::PRICING_PER_BOOKING,
                'is_active' => true,
            ]
        );

        AdditionalFacility::updateOrCreate(
            ['name' => 'Paket Makan Siang Bento Eksekutif'],
            [
                'description' => 'Nasi bento hangat lengkap dengan lauk utama, sayur, buah, dan minuman',
                'price' => 55000,
                'pricing_type' => AdditionalFacility::PRICING_PER_PARTICIPANT,
                'is_active' => true,
            ]
        );

        // 4. Data Booking Contoh (FR-14: minimal beberapa booking contoh)
        $tomorrowWib = Carbon::now('Asia/Jakarta')->addDay()->startOfDay();
        $dayAfterWib = $tomorrowWib->copy()->addDay();
        $datePart1 = $tomorrowWib->format('Ymd');
        $datePart2 = $dayAfterWib->format('Ymd');

        // Booking Contoh 1: CONFIRMED & PAID di Ruang Nusantara (besok 09:00 - 11:00 WIB)
        $code1 = "RK-{$datePart1}-SMP1";
        Booking::updateOrCreate(
            ['booking_code' => $code1],
            [
                'user_id' => $customerBudi->id,
                'room_id' => $roomNusantara->id,
                'booker_name' => $customerBudi->name,
                'booker_contact' => $customerBudi->phone,
                'start_time' => $tomorrowWib->copy()->setTime(9, 0)->utc()->format('Y-m-d H:i:s'),
                'end_time' => $tomorrowWib->copy()->setTime(11, 0)->utc()->format('Y-m-d H:i:s'),
                'participants' => 8,
                'room_price' => 400000,
                'additional_facilities_price' => 0,
                'total_price' => 400000,
                'payment_method' => Booking::PAYMENT_METHOD_QRIS,
                'payment_status' => Booking::PAYMENT_STATUS_PAID,
                'payment_reference' => 'QRIS-RK-SAMPLE0001',
                'qris_payload' => BookingService::buildQrisPayload($code1, 400000),
                'paid_at' => Carbon::now('UTC')->format('Y-m-d H:i:s'),
                'status' => Booking::STATUS_CONFIRMED,
                'cancelled_at' => null,
                'penalty_amount' => 0,
            ]
        );

        // Booking Contoh 2: CONFIRMED & UNPAID di Ruang Garuda (besok 13:00 - 15:00 WIB)
        $code2 = "RK-{$datePart1}-SMP2";
        Booking::updateOrCreate(
            ['booking_code' => $code2],
            [
                'user_id' => $customerSiti->id,
                'room_id' => $roomGaruda->id,
                'booker_name' => $customerSiti->name,
                'booker_contact' => $customerSiti->phone,
                'start_time' => $tomorrowWib->copy()->setTime(13, 0)->utc()->format('Y-m-d H:i:s'),
                'end_time' => $tomorrowWib->copy()->setTime(15, 0)->utc()->format('Y-m-d H:i:s'),
                'participants' => 6,
                'room_price' => 300000,
                'additional_facilities_price' => 0,
                'total_price' => 300000,
                'payment_method' => Booking::PAYMENT_METHOD_QRIS,
                'payment_status' => Booking::PAYMENT_STATUS_UNPAID,
                'payment_reference' => 'QRIS-RK-SAMPLE0002',
                'qris_payload' => BookingService::buildQrisPayload($code2, 300000),
                'payment_expired_at' => Carbon::now('UTC')->addHours(2)->format('Y-m-d H:i:s'),
                'paid_at' => null,
                'status' => Booking::STATUS_CONFIRMED,
                'cancelled_at' => null,
                'penalty_amount' => 0,
            ]
        );

        // Booking Contoh 3: CANCELLED dengan Denda 50% di Ruang Khatulistiwa (lusa 10:00 - 12:00 WIB)
        $code3 = "RK-{$datePart2}-SMP3";
        Booking::updateOrCreate(
            ['booking_code' => $code3],
            [
                'user_id' => $customerBudi->id,
                'room_id' => $roomKhatulistiwa->id,
                'booker_name' => $customerBudi->name,
                'booker_contact' => $customerBudi->phone,
                'start_time' => $dayAfterWib->copy()->setTime(10, 0)->utc()->format('Y-m-d H:i:s'),
                'end_time' => $dayAfterWib->copy()->setTime(12, 0)->utc()->format('Y-m-d H:i:s'),
                'participants' => 4,
                'room_price' => 200000,
                'additional_facilities_price' => 0,
                'total_price' => 200000,
                'payment_method' => Booking::PAYMENT_METHOD_QRIS,
                'payment_status' => Booking::PAYMENT_STATUS_PAID,
                'payment_reference' => 'QRIS-RK-SAMPLE0003',
                'qris_payload' => BookingService::buildQrisPayload($code3, 200000),
                'paid_at' => Carbon::now('UTC')->subHour()->format('Y-m-d H:i:s'),
                'status' => Booking::STATUS_CANCELLED,
                'cancelled_at' => Carbon::now('UTC')->format('Y-m-d H:i:s'),
                'penalty_amount' => 100000,
            ]
        );
    }
}

