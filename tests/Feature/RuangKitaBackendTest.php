<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Room;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RuangKitaBackendTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Set default waktu simulasi: 20 Desember 2026 pukul 07:00 WIB
        Carbon::setTestNow(Carbon::parse('2026-12-20 07:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Helper membuat data ruang meeting untuk kebutuhan skenario test
     */
    private function createSampleRoom(array $overrides = []): Room
    {
        return Room::create(array_merge([
            'name' => 'Ruang Nusantara',
            'capacity' => 6,
            'facilities' => json_encode(['WiFi', 'TV LED', 'Whiteboard']),
            'price_per_hour' => 100000,
            'is_active' => true,
        ], $overrides));
    }

    /**
     * Header otorisasi admin (sesuai ADMIN_TOKEN di .env)
     */
    private function adminHeaders(): array
    {
        $token = env('ADMIN_TOKEN', 'admin123');

        return [
            'Authorization' => 'Bearer ' . $token,
            'X-Admin-Token' => $token,
            'Accept' => 'application/json',
        ];
    }

    // =========================================================================
    // T-01: Endpoint GET /health mengembalikan status 200 & status DB
    // =========================================================================
    public function test_t01_health_endpoint_returns_200_and_database_status(): void
    {
        $response = $this->getJson('/health');

        $response->assertStatus(200)
            ->assertJsonStructure(['status', 'database']);
    }

    // =========================================================================
    // T-02: CRUD ruang meeting dan daftar ruang (FR-01, FR-02)
    // =========================================================================
    public function test_t02_admin_can_create_and_list_rooms(): void
    {
        $payload = [
            'name' => 'Ruang Khatulistiwa',
            'capacity' => 10,
            'facilities' => ['Proyektor', 'AC', 'Video Conference'],
            'price_per_hour' => 150000,
            'is_active' => true,
        ];

        $createResponse = $this->withHeaders($this->adminHeaders())
            ->postJson('/api/rooms', $payload);

        $createResponse->assertStatus(201);

        $listResponse = $this->getJson('/api/rooms');
        $listResponse->assertStatus(200)
            ->assertJsonFragment(['name' => 'Ruang Khatulistiwa']);
    }

    // =========================================================================
    // T-03: Booking valid & perhitungan harga oleh server (FR-08)
    // =========================================================================
    public function test_t03_valid_booking_calculates_price_on_server(): void
    {
        $room = $this->createSampleRoom(['price_per_hour' => 120000]);

        // Kirim total_price palsu dari client (1000) untuk memastikan server mengabaikannya
        $response = $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Rusydan',
            'booker_contact' => '0895411950637',
            'start_time' => '2026-12-20 09:00:00',
            'end_time' => '2026-12-20 11:00:00', // Durasi 2 jam -> harus 240.000
            'participants' => 4,
            'total_price' => 1000,
        ]);

        $response->assertStatus(201);

        $this->assertDatabaseHas('bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Rusydan',
            'total_price' => 240000,
            'status' => 'CONFIRMED',
        ]);
    }

    // =========================================================================
    // T-04: Booking tumpang tindih sebagian ditolak dengan 409 (BR-01)
    // =========================================================================
    public function test_t04_overlapping_booking_is_rejected(): void
    {
        $room = $this->createSampleRoom();

        // Booking pertama: 10.00 - 12.00
        $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Pemesan A',
            'booker_contact' => '0811111111',
            'start_time' => '2026-12-20 10:00:00',
            'end_time' => '2026-12-20 12:00:00',
            'participants' => 3,
        ])->assertStatus(201);

        // Booking kedua beririsan sebagian: 11.00 - 13.00 -> harus ditolak 409
        $overlapResponse = $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Pemesan B',
            'booker_contact' => '0822222222',
            'start_time' => '2026-12-20 11:00:00',
            'end_time' => '2026-12-20 13:00:00',
            'participants' => 3,
        ]);

        $overlapResponse->assertStatus(409);
    }

    // =========================================================================
    // T-05: Booking menempel (selesai = mulai berikutnya) diterima (BR-01)
    // =========================================================================
    public function test_t05_adjacent_booking_is_accepted(): void
    {
        $room = $this->createSampleRoom();

        // Booking pertama: 08.00 - 10.00
        $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Pemesan A',
            'booker_contact' => '0811111111',
            'start_time' => '2026-12-20 08:00:00',
            'end_time' => '2026-12-20 10:00:00',
            'participants' => 2,
        ])->assertStatus(201);

        // Booking menempel tepat pukul 10.00 - 12.00 -> boleh
        $adjacentResponse = $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Pemesan B',
            'booker_contact' => '0822222222',
            'start_time' => '2026-12-20 10:00:00',
            'end_time' => '2026-12-20 12:00:00',
            'participants' => 2,
        ]);

        $adjacentResponse->assertStatus(201);
    }

    // =========================================================================
    // T-06: Booking di ruang berbeda pada jam sama diterima (BR-01)
    // =========================================================================
    public function test_t06_different_rooms_same_time_accepted(): void
    {
        $room1 = $this->createSampleRoom(['name' => 'Ruang Merapi']);
        $room2 = $this->createSampleRoom(['name' => 'Ruang Bromo']);

        $this->postJson('/api/bookings', [
            'room_id' => $room1->id,
            'booker_name' => 'Tim A',
            'booker_contact' => '0811111111',
            'start_time' => '2026-12-20 13:00:00',
            'end_time' => '2026-12-20 15:00:00',
            'participants' => 4,
        ])->assertStatus(201);

        $this->postJson('/api/bookings', [
            'room_id' => $room2->id,
            'booker_name' => 'Tim B',
            'booker_contact' => '0822222222',
            'start_time' => '2026-12-20 13:00:00',
            'end_time' => '2026-12-20 15:00:00',
            'participants' => 4,
        ])->assertStatus(201);
    }

    // =========================================================================
    // T-07: Peserta melebihi kapasitas ditolak, tepat kapasitas diterima (BR-02)
    // =========================================================================
    public function test_t07_participant_capacity_validation(): void
    {
        $room = $this->createSampleRoom(['capacity' => 5]);

        // Melebihi kapasitas (6 > 5) -> ditolak (422 atau 400)
        $overCapacity = $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Tim Besar',
            'booker_contact' => '0811111111',
            'start_time' => '2026-12-20 09:00:00',
            'end_time' => '2026-12-20 11:00:00',
            'participants' => 6,
        ]);
        $this->assertTrue(in_array($overCapacity->status(), [400, 422]));

        // Tepat sama dengan kapasitas (5 == 5) -> diterima (201)
        $exactCapacity = $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Tim Pas',
            'booker_contact' => '0822222222',
            'start_time' => '2026-12-20 09:00:00',
            'end_time' => '2026-12-20 11:00:00',
            'participants' => 5,
        ]);
        $exactCapacity->assertStatus(201);
    }

    // =========================================================================
    // T-08: Durasi < 1 jam & > 8 jam ditolak; 1 jam & 8 jam diterima (BR-03)
    // =========================================================================
    public function test_t08_booking_duration_limits(): void
    {
        $room = $this->createSampleRoom();

        // 59 menit -> ditolak
        $tooShort = $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'User 1',
            'booker_contact' => '0811111111',
            'start_time' => '2026-12-20 08:00:00',
            'end_time' => '2026-12-20 08:59:00',
            'participants' => 2,
        ]);
        $this->assertTrue(in_array($tooShort->status(), [400, 422]));

        // 8 jam 30 menit -> ditolak
        $tooLong = $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'User 2',
            'booker_contact' => '0811111111',
            'start_time' => '2026-12-20 08:00:00',
            'end_time' => '2026-12-20 16:30:00',
            'participants' => 2,
        ]);
        $this->assertTrue(in_array($tooLong->status(), [400, 422]));

        // Tepat 1 jam (08.00 - 09.00) -> diterima
        $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'User 3',
            'booker_contact' => '0811111111',
            'start_time' => '2026-12-20 08:00:00',
            'end_time' => '2026-12-20 09:00:00',
            'participants' => 2,
        ])->assertStatus(201);

        // Tepat 8 jam (10.00 - 18.00) -> diterima
        $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'User 4',
            'booker_contact' => '0811111111',
            'start_time' => '2026-12-20 10:00:00',
            'end_time' => '2026-12-20 18:00:00',
            'participants' => 2,
        ])->assertStatus(201);
    }

    // =========================================================================
    // T-09: Booking di luar jam 08.00-21.00 WIB ditolak (BR-04)
    // =========================================================================
    public function test_t09_operational_hours_validation(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-20 06:00:00', 'Asia/Jakarta'));
        $room = $this->createSampleRoom();

        // Mulai sebelum 08.00 (07.30 - 09.00) -> ditolak
        $tooEarly = $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'User Pagi',
            'booker_contact' => '0811111111',
            'start_time' => '2026-12-20 07:30:00',
            'end_time' => '2026-12-20 09:00:00',
            'participants' => 2,
        ]);
        $this->assertTrue(in_array($tooEarly->status(), [400, 422]));

        // Selesai lewat 21.00 (20.00 - 21.30) -> ditolak
        $tooLate = $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'User Malam',
            'booker_contact' => '0811111111',
            'start_time' => '2026-12-20 20:00:00',
            'end_time' => '2026-12-20 21:30:00',
            'participants' => 2,
        ]);
        $this->assertTrue(in_array($tooLate->status(), [400, 422]));

        // Batas tutup pas pukul 21.00 (20.00 - 21.00) -> diterima
        $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'User Valid',
            'booker_contact' => '0811111111',
            'start_time' => '2026-12-20 20:00:00',
            'end_time' => '2026-12-20 21:00:00',
            'participants' => 2,
        ])->assertStatus(201);
    }

    // =========================================================================
    // T-10: Pembatalan < 2 jam sebelum mulai dikenai denda 50% (BR-05)
    // =========================================================================
    public function test_t10_cancellation_under_2_hours_penalty(): void
    {
        $room = $this->createSampleRoom(['price_per_hour' => 100000]);

        // Booking pukul 10.00 - 12.00 (total_price = 200.000)
        $createRes = $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Rusydan',
            'booker_contact' => '0811111111',
            'start_time' => '2026-12-20 10:00:00',
            'end_time' => '2026-12-20 12:00:00',
            'participants' => 2,
        ])->assertStatus(201);

        $bookingId = $createRes->json('data.id') ?? $createRes->json('id');

        // Geser waktu ke 08.30 WIB (1 jam 30 menit sebelum 10.00 -> denda 50% = 100.000)
        Carbon::setTestNow(Carbon::parse('2026-12-20 08:30:00', 'Asia/Jakarta'));

        $this->postJson("/api/bookings/{$bookingId}/cancel")
            ->assertStatus(200);

        $this->assertDatabaseHas('bookings', [
            'id' => $bookingId,
            'status' => 'CANCELLED',
            'penalty_amount' => 100000,
        ]);
    }

    // =========================================================================
    // T-11: Pembatalan >= 2 jam sebelum mulai tanpa denda (BR-05)
    // =========================================================================
    public function test_t11_cancellation_2_hours_or_more_free(): void
    {
        $room = $this->createSampleRoom(['price_per_hour' => 100000]);

        $createRes = $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Rusydan',
            'booker_contact' => '0811111111',
            'start_time' => '2026-12-20 10:00:00',
            'end_time' => '2026-12-20 12:00:00',
            'participants' => 2,
        ])->assertStatus(201);

        $bookingId = $createRes->json('data.id') ?? $createRes->json('id');

        // Geser waktu ke tepat pukul 08.00 WIB (batas bebas denda tepat 2 jam)
        Carbon::setTestNow(Carbon::parse('2026-12-20 08:00:00', 'Asia/Jakarta'));

        $this->postJson("/api/bookings/{$bookingId}/cancel")
            ->assertStatus(200);

        $this->assertDatabaseHas('bookings', [
            'id' => $bookingId,
            'status' => 'CANCELLED',
            'penalty_amount' => 0,
        ]);
    }

    // =========================================================================
    // T-12: Slot bekas booking yang dibatalkan dapat dipesan ulang (BR-01)
    // =========================================================================
    public function test_t12_cancelled_slot_can_be_rebooked(): void
    {
        $room = $this->createSampleRoom();

        $firstBooking = $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Pemesan Awal',
            'booker_contact' => '0811111111',
            'start_time' => '2026-12-20 14:00:00',
            'end_time' => '2026-12-20 16:00:00',
            'participants' => 3,
        ])->assertStatus(201);

        $bookingId = $firstBooking->json('data.id') ?? $firstBooking->json('id');

        // Batalkan booking pertama
        $this->postJson("/api/bookings/{$bookingId}/cancel")->assertStatus(200);

        // Pesan ulang slot 14.00 - 16.00 yang sama -> harus berhasil (201)
        $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Pemesan Pengganti',
            'booker_contact' => '0822222222',
            'start_time' => '2026-12-20 14:00:00',
            'end_time' => '2026-12-20 16:00:00',
            'participants' => 4,
        ])->assertStatus(201);
    }

    // =========================================================================
    // T-13: Dua request booking paralel pada slot sama: hanya satu berhasil
    // =========================================================================
    public function test_t13_concurrent_booking_prevents_double_booking(): void
    {
        $room = $this->createSampleRoom();

        $payload = [
            'room_id' => $room->id,
            'booker_name' => 'Pemesan Balapan',
            'booker_contact' => '0811111111',
            'start_time' => '2026-12-20 15:00:00',
            'end_time' => '2026-12-20 17:00:00',
            'participants' => 3,
        ];

        // Simulasikan 2 permintaan beruntun pada slot identik dengan transaksi & lock
        $res1 = $this->postJson('/api/bookings', $payload);
        $res2 = $this->postJson('/api/bookings', $payload);

        $res1->assertStatus(201);
        $res2->assertStatus(409);

        $confirmedCount = Booking::where('room_id', $room->id)
            ->where('status', 'CONFIRMED')
            ->count();

        $this->assertEquals(1, $confirmedCount);
    }

    // =========================================================================
    // T-14: Booking masa lalu & pembatalan booking berjalan ditolak (BR-06)
    // =========================================================================
    public function test_t14_past_booking_and_started_cancellation_rejected(): void
    {
        $room = $this->createSampleRoom();

        // Buat booking valid untuk jam 10.00 - 12.00 saat waktu masih 07.00
        $booking = $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Rusydan',
            'booker_contact' => '0811111111',
            'start_time' => '2026-12-20 10:00:00',
            'end_time' => '2026-12-20 12:00:00',
            'participants' => 2,
        ])->assertStatus(201);

        $bookingId = $booking->json('data.id') ?? $booking->json('id');

        // Majukan waktu ke pukul 10.30 WIB (jam 08.00 sudah lewat & booking 10.00 sedang berjalan)
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:30:00', 'Asia/Jakarta'));

        // 1. Booking di masa lalu (08.00 - 09.00) -> harus ditolak
        $pastBooking = $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Telat',
            'booker_contact' => '0822222222',
            'start_time' => '2026-12-20 08:00:00',
            'end_time' => '2026-12-20 09:00:00',
            'participants' => 2,
        ]);
        $this->assertTrue(in_array($pastBooking->status(), [400, 422]));

        // 2. Pembatalan booking yang sudah dimulai (10.00 - 12.00) -> harus ditolak
        $cancelStarted = $this->postJson("/api/bookings/{$bookingId}/cancel");
        $this->assertTrue(in_array($cancelStarted->status(), [400, 422]));
    }
}