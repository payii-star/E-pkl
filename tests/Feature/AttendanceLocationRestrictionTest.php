<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Support\AttendanceLocationValidator;
use App\Support\WorkScheduleResolver;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceLocationRestrictionTest extends TestCase
{
    use DatabaseTransactions;

    private const VALID_BASE64_IMAGE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+X2ZkAAAAASUVORK5CYII=';

    private function createWorkingInternOn(string $dateTime): User
    {
        $now = Carbon::parse($dateTime, 'Asia/Jakarta');
        $this->travelTo($now);

        $user = User::create([
            'name' => 'Intern Lokasi ' . uniqid(),
            'email' => 'lokasi.' . uniqid() . '@test.com',
            'password' => bcrypt('12345678'),
            'status' => 'aktif',
        ]);

        WorkSchedule::create([
            'user_id' => $user->id,
            'date' => $now->toDateString(),
            'day' => strtolower($now->englishDayOfWeek),
            'is_working_day' => true,
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
            'min_check_in_time' => '00:00:00',
        ]);

        WorkScheduleResolver::clearCache();

        return $user;
    }

    public function test_today_endpoint_returns_configured_attendance_location(): void
    {
        $user = $this->createWorkingInternOn('2026-09-02 08:30:00');

        $this->actingAs($user)
            ->getJson('/api/attendances/today')
            ->assertOk()
            ->assertJsonPath('attendance_location.latitude', -7.2750211)
            ->assertJsonPath('attendance_location.longitude', 112.6469301)
            ->assertJsonPath('attendance_location.max_radius_meters', 50);
    }

    public function test_distance_calculation_matches_expected_radius(): void
    {
        $insideDistance = AttendanceLocationValidator::distanceMeters(
            -7.2748000,
            112.6469301,
            -7.2750211,
            112.6469301
        );
        $outsideDistance = AttendanceLocationValidator::distanceMeters(
            -7.2741000,
            112.6469301,
            -7.2750211,
            112.6469301
        );

        $this->assertLessThanOrEqual(50.0, $insideDistance);
        $this->assertGreaterThan(50.0, $outsideDistance);
    }

    public function test_web_check_in_and_check_out_blocked_without_location_or_outside_50m(): void
    {
        Storage::fake('public');
        $user = $this->createWorkingInternOn('2026-09-02 08:30:00');

        // Tanpa koordinat GPS -> ditolak
        $this->actingAs($user)
            ->postJson('/api/attendances/check-in-web', [
                'photo' => self::VALID_BASE64_IMAGE,
            ])
            ->assertStatus(422);

        // Di luar 50 meter (~102m) -> ditolak
        $this->actingAs($user)
            ->postJson('/api/attendances/check-in-web', [
                'photo' => self::VALID_BASE64_IMAGE,
                'latitude' => -7.2741000,
                'longitude' => 112.6469301,
            ])
            ->assertStatus(422)
            ->assertJsonPath('max_radius_meters', 50);

        $this->assertDatabaseMissing('attendances', [
            'user_id' => $user->id,
            'date' => '2026-09-02',
        ]);

        // Di dalam 50 meter (~25m) -> check-in berhasil
        $this->actingAs($user)
            ->postJson('/api/attendances/check-in-web', [
                'photo' => self::VALID_BASE64_IMAGE,
                'latitude' => -7.2748000,
                'longitude' => 112.6469301,
            ])
            ->assertCreated();

        // Check-out di luar 50 meter -> ditolak
        $this->actingAs($user)
            ->postJson('/api/attendances/check-out', [
                'photo' => self::VALID_BASE64_IMAGE,
                'latitude' => -7.2741000,
                'longitude' => 112.6469301,
            ])
            ->assertStatus(422);

        // Check-out-web di luar 50 meter -> ditolak
        $this->actingAs($user)
            ->postJson('/api/attendances/check-out-web', [
                'photo' => self::VALID_BASE64_IMAGE,
                'latitude' => -7.2741000,
                'longitude' => 112.6469301,
            ])
            ->assertStatus(422);

        $attendance = Attendance::where('user_id', $user->id)->whereDate('date', '2026-09-02')->first();
        $this->assertNotNull($attendance);
        $this->assertNull($attendance->check_out_time);

        // Check-out di dalam 50 meter -> berhasil
        $this->actingAs($user)
            ->postJson('/api/attendances/check-out', [
                'photo' => self::VALID_BASE64_IMAGE,
                'latitude' => -7.2750211,
                'longitude' => 112.6469301,
            ])
            ->assertOk();

        $attendance->refresh();
        $this->assertNotNull($attendance->check_out_time);
    }

    public function test_mobile_check_in_accepts_location_string_and_blocks_outside_50m(): void
    {
        Storage::fake('public');
        $user = $this->createWorkingInternOn('2026-09-02 08:30:00');

        // Di luar 50m lewat string location="lat,lng" -> ditolak
        $this->actingAs($user)
            ->postJson('/api/attendances/check-in', [
                'photo' => UploadedFile::fake()->image('checkin.jpg', 200, 200),
                'location' => '-7.2741000,112.6469301',
            ])
            ->assertStatus(422);

        // Di dalam 50m -> berhasil
        $this->actingAs($user)
            ->postJson('/api/attendances/check-in', [
                'photo' => UploadedFile::fake()->image('checkin.jpg', 200, 200),
                'location' => '-7.2750211,112.6469301',
            ])
            ->assertCreated();
    }
}
