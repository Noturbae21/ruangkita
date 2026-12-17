<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Support\Clock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PromoCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Wednesday 2026-11-25 07:00:00 WIB
        Clock::setTestNow('2026-11-25T07:00:00+07:00');
    }

    protected function tearDown(): void
    {
        Clock::reset();
        parent::tearDown();
    }

    protected function createRoom(array $overrides = []): Room
    {
        return Room::create(array_merge([
            'name' => 'Ruang Nusantara',
            'capacity' => 12,
            'length_m' => 8.0,
            'width_m' => 5.0,
            'layout_type' => Room::LAYOUT_BOARDROOM,
            'facilities' => ['Smart TV', 'WiFi'],
            'price_per_hour' => 200000,
            'is_active' => true,
        ], $overrides));
    }

    public function test_halfday15_applies_15_percent_discount_on_weekday_min_4_hours(): void
    {
        $room = $this->createRoom(['price_per_hour' => 100000]);

        $response = $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Budi Santoso',
            'booker_contact' => '081234567890',
            'date' => '2026-11-25', // Wednesday
            'start_time' => '09:00',
            'end_time' => '13:00', // 4 hours = 400,000 -> 15% = 60,000
            'participants' => 4,
            'promo_code' => 'halfday15',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.room_price', 400000)
            ->assertJsonPath('data.promo_code', 'HALFDAY15')
            ->assertJsonPath('data.discount_amount', 60000)
            ->assertJsonPath('data.total_price', 340000);
    }

    public function test_halfday15_rejects_weekend_or_short_duration(): void
    {
        $room = $this->createRoom(['price_per_hour' => 100000]);

        // Weekend (Saturday 2026-11-28)
        $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Budi',
            'booker_contact' => '081234567890',
            'date' => '2026-11-28',
            'start_time' => '09:00',
            'end_time' => '13:00',
            'participants' => 4,
            'promo_code' => 'HALFDAY15',
        ])->assertStatus(422)->assertJsonPath('error', 'PROMO_NOT_ELIGIBLE');

        // Weekday but < 4 hours
        $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Budi',
            'booker_contact' => '081234567890',
            'date' => '2026-11-25',
            'start_time' => '09:00',
            'end_time' => '11:00',
            'participants' => 4,
            'promo_code' => 'HALFDAY15',
        ])->assertStatus(422)->assertJsonPath('error', 'PROMO_NOT_ELIGIBLE');
    }

    public function test_workshop25_applies_25_percent_discount_on_full_day_boardroom_or_conference(): void
    {
        $boardroom = $this->createRoom(['price_per_hour' => 200000, 'capacity' => 12, 'layout_type' => Room::LAYOUT_BOARDROOM]);

        $this->postJson('/api/bookings', [
            'room_id' => $boardroom->id,
            'booker_name' => 'Siti Rahmawati',
            'booker_contact' => '081298765432',
            'date' => '2026-11-25',
            'start_time' => '09:00',
            'end_time' => '17:00', // 8 hours = 1,600,000 -> 25% = 400,000
            'participants' => 10,
            'promo_code' => 'WORKSHOP25',
        ])->assertStatus(201)
            ->assertJsonPath('data.room_price', 1600000)
            ->assertJsonPath('data.promo_code', 'WORKSHOP25')
            ->assertJsonPath('data.discount_amount', 400000)
            ->assertJsonPath('data.total_price', 1200000);

        $pod = $this->createRoom(['name' => 'Ruang Pod', 'capacity' => 6, 'layout_type' => Room::LAYOUT_POD, 'price_per_hour' => 100000]);

        $this->postJson('/api/bookings', [
            'room_id' => $pod->id,
            'booker_name' => 'Siti',
            'booker_contact' => '081298765432',
            'date' => '2026-11-25',
            'start_time' => '09:00',
            'end_time' => '17:00',
            'participants' => 4,
            'promo_code' => 'WORKSHOP25',
        ])->assertStatus(422)->assertJsonPath('error', 'PROMO_NOT_ELIGIBLE');
    }

    public function test_pagiproduktif_applies_50000_flat_discount_starting_0800_min_2_hours(): void
    {
        $room = $this->createRoom(['price_per_hour' => 100000]);

        $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Rina',
            'booker_contact' => '081111111111',
            'date' => '2026-11-25',
            'start_time' => '08:00',
            'end_time' => '10:00', // 2 hours = 200,000 - 50,000 = 150,000
            'participants' => 4,
            'promo_code' => 'PAGIPRODUKTIF',
        ])->assertStatus(201)
            ->assertJsonPath('data.promo_code', 'PAGIPRODUKTIF')
            ->assertJsonPath('data.discount_amount', 50000)
            ->assertJsonPath('data.total_price', 150000);

        // Wrong start time (non-overlapping slot 10:00-12:00)
        $this->postJson('/api/bookings', [
            'room_id' => $room->id,
            'booker_name' => 'Rina',
            'booker_contact' => '081111111111',
            'date' => '2026-11-25',
            'start_time' => '10:00',
            'end_time' => '12:00',
            'participants' => 4,
            'promo_code' => 'PAGIPRODUKTIF',
        ])->assertStatus(422)->assertJsonPath('error', 'PROMO_NOT_ELIGIBLE');
    }

    public function test_preview_promo_and_invalid_code_handling(): void
    {
        $room = $this->createRoom(['price_per_hour' => 150000]);

        $this->postJson('/api/bookings/preview-promo', [
            'room_id' => $room->id,
            'date' => '2026-11-25',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'participants' => 4,
            'promo_code' => 'PAGIPRODUKTIF',
        ])->assertStatus(200)
            ->assertJsonPath('data.promo_code', 'PAGIPRODUKTIF')
            ->assertJsonPath('data.discount_amount', 50000)
            ->assertJsonPath('data.total_price', 250000);

        $this->postJson('/api/bookings/preview-promo', [
            'room_id' => $room->id,
            'date' => '2026-11-25',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'participants' => 4,
            'promo_code' => 'TIDAKADA',
        ])->assertStatus(422)->assertJsonPath('error', 'INVALID_PROMO_CODE');
    }
}
