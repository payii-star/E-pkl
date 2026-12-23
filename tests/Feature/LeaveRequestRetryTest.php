<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeaveRequestRetryTest extends TestCase
{
    use DatabaseTransactions;

    private function createUserWithRole(?string $roleName = null): User
    {
        $user = User::create([
            'name' => 'Test User ' . uniqid(),
            'email' => 'leave.' . uniqid() . '@test.com',
            'password' => bcrypt('12345678'),
            'status' => 'aktif',
        ]);

        if ($roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'api']);
            $user->assignRole($roleName);
        }

        return $user;
    }

    public function test_user_can_reapply_once_after_rejection_and_is_blocked_after_second_rejection(): void
    {
        $intern = $this->createUserWithRole('karyawan');
        $admin = $this->createUserWithRole('hr-admin');
        $date = '2026-12-24';

        // Pengajuan ke-1 berhasil
        $first = $this->actingAs($intern)
            ->postJson('/api/leave-requests', [
                'date' => $date,
                'reason_type' => 'acara_keluarga',
                'note' => 'Pengajuan pertama',
            ])
            ->assertCreated();

        $firstId = $first->json('data.id');

        // Saat masih pending, tidak boleh ajukan lagi di tanggal yang sama
        $this->actingAs($intern)
            ->postJson('/api/leave-requests', [
                'date' => $date,
                'reason_type' => 'acara_keluarga',
            ])
            ->assertStatus(422);

        // Admin menolak pengajuan ke-1
        $this->actingAs($admin)
            ->patchJson("/api/admin/leave-requests/{$firstId}/status", [
                'status' => 'rejected',
            ])
            ->assertOk();

        // Pengajuan ke-2 di tanggal yang sama diperbolehkan
        $second = $this->actingAs($intern)
            ->postJson('/api/leave-requests', [
                'date' => $date,
                'reason_type' => 'acara_keluarga',
                'note' => 'Pengajuan kedua',
            ])
            ->assertCreated();

        $secondId = $second->json('data.id');

        // Saat pengajuan ke-2 masih pending, tidak boleh ajukan lagi
        $this->actingAs($intern)
            ->postJson('/api/leave-requests', [
                'date' => $date,
                'reason_type' => 'acara_keluarga',
            ])
            ->assertStatus(422);

        // Admin menolak pengajuan ke-2
        $this->actingAs($admin)
            ->patchJson("/api/admin/leave-requests/{$secondId}/status", [
                'status' => 'rejected',
            ])
            ->assertOk();

        // Pengajuan ke-3 di tanggal yang sama harus ditolak
        $this->actingAs($intern)
            ->postJson('/api/leave-requests', [
                'date' => $date,
                'reason_type' => 'acara_keluarga',
                'note' => 'Pengajuan ketiga',
            ])
            ->assertStatus(422);

        // Tanggal lain tetap bisa diajukan
        $this->actingAs($intern)
            ->postJson('/api/leave-requests', [
                'date' => '2026-12-25',
                'reason_type' => 'acara_keluarga',
            ])
            ->assertCreated();
    }

    public function test_user_cannot_submit_again_after_first_request_is_approved(): void
    {
        $intern = $this->createUserWithRole('karyawan');
        $admin = $this->createUserWithRole('hr-admin');
        $date = '2026-12-26';

        $first = $this->actingAs($intern)
            ->postJson('/api/leave-requests', [
                'date' => $date,
                'reason_type' => 'acara_keluarga',
            ])
            ->assertCreated();

        $this->actingAs($admin)
            ->patchJson('/api/admin/leave-requests/' . $first->json('data.id') . '/status', [
                'status' => 'approved',
            ])
            ->assertOk();

        $this->actingAs($intern)
            ->postJson('/api/leave-requests', [
                'date' => $date,
                'reason_type' => 'acara_keluarga',
            ])
            ->assertStatus(422);
    }

    public function test_user_cannot_move_pending_request_to_date_with_two_rejections_but_can_move_to_date_with_one_rejection(): void
    {
        $intern = $this->createUserWithRole('karyawan');

        // Tanggal A: 2 kali ditolak
        LeaveRequest::create([
            'user_id' => $intern->id,
            'date' => '2026-12-27',
            'reason_type' => 'acara_keluarga',
            'status' => 'rejected',
        ]);
        LeaveRequest::create([
            'user_id' => $intern->id,
            'date' => '2026-12-27',
            'reason_type' => 'acara_keluarga',
            'status' => 'rejected',
        ]);

        // Tanggal B: baru 1 kali ditolak
        LeaveRequest::create([
            'user_id' => $intern->id,
            'date' => '2026-12-28',
            'reason_type' => 'acara_keluarga',
            'status' => 'rejected',
        ]);

        // Pengajuan pending di tanggal C
        $pending = LeaveRequest::create([
            'user_id' => $intern->id,
            'date' => '2026-12-29',
            'reason_type' => 'acara_keluarga',
            'status' => 'pending',
        ]);

        // Tidak boleh pindah ke tanggal A (sudah 2x ditolak)
        $this->actingAs($intern)
            ->putJson("/api/leave-requests/{$pending->id}", [
                'date' => '2026-12-27',
                'reason_type' => 'acara_keluarga',
            ])
            ->assertStatus(422);

        // Boleh pindah ke tanggal B (baru 1x ditolak)
        $this->actingAs($intern)
            ->putJson("/api/leave-requests/{$pending->id}", [
                'date' => '2026-12-28',
                'reason_type' => 'acara_keluarga',
            ])
            ->assertOk();
    }
}
