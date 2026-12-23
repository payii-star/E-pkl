<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Journal;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminBulkApprovalTest extends TestCase
{
    use DatabaseTransactions;

    private function createUserWithRole(string $roleName, array $attributes = []): User
    {
        Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'api']);

        $user = User::create(array_merge([
            'name' => 'User ' . uniqid(),
            'email' => 'bulk.' . uniqid() . '@test.com',
            'password' => bcrypt('12345678'),
            'status' => 'aktif',
        ], $attributes));

        $user->assignRole($roleName);

        return $user;
    }

    public function test_admin_can_bulk_approve_and_bulk_reject_leave_requests(): void
    {
        $now = Carbon::parse('2026-09-02 10:15:00', 'Asia/Jakarta');
        $this->travelTo($now);

        $admin = $this->createUserWithRole('hr-admin');
        $internA = $this->createUserWithRole('karyawan');
        $internB = $this->createUserWithRole('karyawan');

        Attendance::create([
            'user_id' => $internA->id,
            'date' => $now->toDateString(),
            'check_in_time' => '08:00:00',
            'status' => 'hadir',
        ]);

        $lr1 = LeaveRequest::create([
            'user_id' => $internA->id,
            'date' => $now->toDateString(),
            'reason_type' => 'acara_keluarga',
            'status' => 'pending',
        ]);
        $lr2 = LeaveRequest::create([
            'user_id' => $internB->id,
            'date' => '2026-09-03',
            'reason_type' => 'acara_keluarga',
            'status' => 'pending',
        ]);
        $lr3 = LeaveRequest::create([
            'user_id' => $internA->id,
            'date' => '2026-09-04',
            'reason_type' => 'acara_keluarga',
            'status' => 'pending',
        ]);
        $lr4 = LeaveRequest::create([
            'user_id' => $internB->id,
            'date' => '2026-09-05',
            'reason_type' => 'acara_keluarga',
            'status' => 'pending',
        ]);

        // Karyawan tidak boleh akses endpoint admin
        $this->actingAs($internA)
            ->patchJson('/api/admin/leave-requests/bulk-status', [
                'ids' => [$lr1->id, $lr2->id],
                'status' => 'approved',
            ])
            ->assertStatus(403);

        // Bulk approve lr1 & lr2
        $this->actingAs($admin)
            ->patchJson('/api/admin/leave-requests/bulk-status', [
                'ids' => [$lr1->id, $lr2->id],
                'status' => 'approved',
            ])
            ->assertOk()
            ->assertJsonPath('processed_count', 2);

        $this->assertDatabaseHas('leave_requests', [
            'id' => $lr1->id,
            'status' => 'approved',
            'reviewed_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('leave_requests', [
            'id' => $lr2->id,
            'status' => 'approved',
            'reviewed_by' => $admin->id,
        ]);

        $attendance = Attendance::where('user_id', $internA->id)
            ->whereDate('date', $now->toDateString())
            ->first();
        $this->assertNotNull($attendance?->check_out_time);

        // Bulk reject lr3 & lr4
        $this->actingAs($admin)
            ->patchJson('/api/admin/leave-requests/bulk-status', [
                'ids' => [$lr3->id, $lr4->id],
                'status' => 'rejected',
            ])
            ->assertOk()
            ->assertJsonPath('processed_count', 2);

        $this->assertDatabaseHas('leave_requests', [
            'id' => $lr3->id,
            'status' => 'rejected',
        ]);
        $this->assertDatabaseHas('leave_requests', [
            'id' => $lr4->id,
            'status' => 'rejected',
        ]);

        // Mengirim ID yang sudah tidak pending harus mengembalikan 422
        $this->actingAs($admin)
            ->patchJson('/api/admin/leave-requests/bulk-status', [
                'ids' => [$lr1->id, $lr2->id],
                'status' => 'approved',
            ])
            ->assertStatus(422);
    }

    public function test_admin_can_bulk_approve_and_bulk_reject_journals(): void
    {
        $admin = $this->createUserWithRole('hr-admin');
        $atasan = $this->createUserWithRole('atasan');
        $internOwned = $this->createUserWithRole('karyawan', ['atasan_id' => $atasan->id]);
        $internOther = $this->createUserWithRole('karyawan');

        $j1 = Journal::create([
            'user_id' => $internOwned->id,
            'date' => '2026-09-01',
            'status' => 'pending',
        ]);
        $j2 = Journal::create([
            'user_id' => $internOwned->id,
            'date' => '2026-09-02',
            'status' => 'pending',
        ]);
        $j3 = Journal::create([
            'user_id' => $internOther->id,
            'date' => '2026-09-03',
            'status' => 'pending',
        ]);
        $j4 = Journal::create([
            'user_id' => $internOther->id,
            'date' => '2026-09-04',
            'status' => 'pending',
        ]);

        // Atasan tidak boleh bulk approve jika ada jurnal bukan bawahannya
        $this->actingAs($atasan)
            ->postJson('/api/journals/bulk-approve', [
                'ids' => [$j1->id, $j3->id],
            ])
            ->assertStatus(403);

        // Pastikan j1 tetap pending (tidak terproses sebagian)
        $this->assertDatabaseHas('journals', [
            'id' => $j1->id,
            'status' => 'pending',
        ]);

        // Atasan bisa bulk approve jurnal bawahannya
        $this->actingAs($atasan)
            ->postJson('/api/journals/bulk-approve', [
                'ids' => [$j1->id, $j2->id],
            ])
            ->assertOk()
            ->assertJsonPath('processed_count', 2);

        $this->assertDatabaseHas('journals', [
            'id' => $j1->id,
            'status' => 'approved',
            'approved_by' => $atasan->id,
        ]);
        $this->assertDatabaseHas('journals', [
            'id' => $j2->id,
            'status' => 'approved',
            'approved_by' => $atasan->id,
        ]);

        // Bulk reject tanpa catatan harus gagal (422)
        $this->actingAs($admin)
            ->postJson('/api/journals/bulk-reject', [
                'ids' => [$j3->id, $j4->id],
            ])
            ->assertStatus(422);

        // HR Admin bisa bulk reject semua jurnal pending dengan catatan
        $this->actingAs($admin)
            ->postJson('/api/journals/bulk-reject', [
                'ids' => [$j3->id, $j4->id],
                'catatan_approval' => 'Harap lengkapi detail aktivitas harian.',
            ])
            ->assertOk()
            ->assertJsonPath('processed_count', 2);

        $this->assertDatabaseHas('journals', [
            'id' => $j3->id,
            'status' => 'rejected',
            'approved_by' => $admin->id,
            'catatan_approval' => 'Harap lengkapi detail aktivitas harian.',
        ]);
        $this->assertDatabaseHas('journals', [
            'id' => $j4->id,
            'status' => 'rejected',
            'approved_by' => $admin->id,
            'catatan_approval' => 'Harap lengkapi detail aktivitas harian.',
        ]);
    }
}
