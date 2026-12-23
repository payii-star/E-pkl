<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminAssessmentRecapTest extends TestCase
{
    public function test_admin_assessment_recap_includes_attendance_and_leave_summary(): void
    {
        Role::firstOrCreate(['name' => 'hr-admin', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'karyawan', 'guard_name' => 'api']);

        $admin = User::create([
            'name' => 'Admin Recap',
            'email' => 'admin.recap.' . uniqid() . '@test.com',
            'password' => bcrypt('12345678'),
            'status' => 'aktif',
        ]);
        $admin->assignRole('hr-admin');

        $intern = User::create([
            'name' => 'Siswa Recap',
            'email' => 'siswa.recap.' . uniqid() . '@test.com',
            'password' => bcrypt('12345678'),
            'nim_nis' => 'NIS' . rand(10000, 99999),
            'asal_instansi' => 'SMK Negeri 1',
            'status' => 'aktif',
            'tanggal_mulai' => '2025-01-06',
            'tanggal_selesai' => '2025-01-10',
        ]);
        $intern->assignRole('karyawan');

        WorkSchedule::create([
            'user_id' => $intern->id,
            'day' => 'monday',
            'is_working_day' => true,
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
            'min_check_in_time' => '00:00:00',
        ]);

        // Hari 1 (Senin): hadir telat 15 menit & pulang cepat 10 menit
        Attendance::create([
            'user_id' => $intern->id,
            'date' => '2025-01-06',
            'check_in_time' => '08:15:00',
            'check_out_time' => '15:50:00',
            'status' => 'hadir',
        ]);

        // Hari 2 (Selasa): hadir tepat waktu
        Attendance::create([
            'user_id' => $intern->id,
            'date' => '2025-01-07',
            'check_in_time' => '07:55:00',
            'check_out_time' => '16:05:00',
            'status' => 'hadir',
        ]);

        // Hari 3 (Rabu): izin sakit disetujui
        LeaveRequest::create([
            'user_id' => $intern->id,
            'date' => '2025-01-08',
            'reason_type' => 'sakit',
            'status' => 'approved',
        ]);

        $this->travelTo(Carbon::parse('2025-01-08 17:00:00'));

        $listResponse = $this->actingAs($admin)
            ->getJson('/api/admin/assessments?date=2025-01-08');

        $listResponse->assertOk();

        $row = collect($listResponse->json('data'))
            ->firstWhere('user.id', $intern->id);

        $this->assertNotNull($row);
        $this->assertSame(2, $row['attendance_summary']['present_days']);
        $this->assertSame(1, $row['attendance_summary']['late_count']);
        $this->assertSame(1, $row['attendance_summary']['early_leave_count']);
        $this->assertSame(15, $row['attendance_summary']['total_late_minutes']);
        $this->assertSame(10, $row['attendance_summary']['total_early_minutes']);
        $this->assertSame(1, $row['leave_summary']['sakit']);

        $showResponse = $this->actingAs($admin)
            ->getJson("/api/admin/assessments/{$intern->id}?date=2025-01-08");

        $showResponse->assertOk()
            ->assertJsonPath('data.attendance_summary.present_days', 2)
            ->assertJsonPath('data.attendance_summary.late_count', 1)
            ->assertJsonPath('data.attendance_summary.early_leave_count', 1);
    }

    public function test_intern_without_attendance_has_zero_score_and_does_not_increase_daily(): void
    {
        Role::firstOrCreate(['name' => 'hr-admin', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'karyawan', 'guard_name' => 'api']);

        $admin = User::create([
            'name' => 'Admin Zero Score',
            'email' => 'admin.zero.' . uniqid() . '@test.com',
            'password' => bcrypt('12345678'),
            'status' => 'aktif',
        ]);
        $admin->assignRole('hr-admin');

        $intern = User::create([
            'name' => 'Siswa Tanpa Absen',
            'email' => 'siswa.zero.' . uniqid() . '@test.com',
            'password' => bcrypt('12345678'),
            'status' => 'aktif',
            'tanggal_mulai' => '2025-01-01',
            'tanggal_selesai' => '2025-01-10',
        ]);
        $intern->assignRole('karyawan');

        $this->travelTo(Carbon::parse('2025-01-05 17:00:00'));

        $response = $this->actingAs($admin)
            ->getJson("/api/admin/assessments/{$intern->id}?date=2025-01-05");

        $response->assertOk()
            ->assertJsonPath('data.system_score', 0)
            ->assertJsonPath('data.score_breakdown.has_attendance', false)
            ->assertJsonMissingPath('data.score_breakdown.base_score');

        $dailyHistory = $response->json('data.daily_history');
        $this->assertCount(5, $dailyHistory);

        foreach ($dailyHistory as $day) {
            $this->assertEquals(0, $day['cumulative_score']);
        }
    }
}
