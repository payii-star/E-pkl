<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class LeaveRequestController extends Controller
{
    private const MAX_ATTEMPTS_PER_DATE = 2;

    // GET /leave-requests -> daftar izin milik user yang sedang login
    public function index(Request $request)
    {
        $leaveRequests = LeaveRequest::where('user_id', $request->user()->id)
            ->latest('date')
            ->latest('id')
            ->get();

        return response()->json(['data' => $leaveRequests]);
    }

    // POST /leave-requests -> user mengajukan izin tidak masuk
    public function store(Request $request)
    {
        $userId = $request->user()->id;

        $validator = Validator::make($request->all(), [
            'date' => [
                'required',
                'date',
            ],
            'reason_type' => 'required|in:tanpa_keterangan,sakit,acara_keluarga',
            'note' => 'nullable|string|max:1000',
            // surat dokter wajib dilampirkan khusus alasan "sakit"
            'attachment' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'max:2048',
                $request->reason_type === 'sakit' ? 'required' : 'nullable',
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($eligibilityError = $this->checkDateEligibility($userId, $request->date)) {
            return response()->json([
                'message' => $eligibilityError,
                'errors' => ['date' => [$eligibilityError]],
            ], 422);
        }

        $data = [
            'user_id' => $userId,
            'date' => $request->date,
            'reason_type' => $request->reason_type,
            'note' => $request->note,
            'status' => 'pending',
        ];

        if ($request->hasFile('attachment')) {
            $data['attachment'] = $request->file('attachment')->store('leave-requests', 'public');
        }

        $leaveRequest = LeaveRequest::create($data);

        return response()->json([
            'data' => $leaveRequest,
            'message' => 'Pengajuan izin berhasil dikirim',
        ], 201);
    }

    // POST /leave-requests/{leaveRequest} (dengan _method=PUT) -> user edit izin miliknya sendiri
    // Hanya bisa selama status masih "pending" (belum direview admin).
    public function update(Request $request, LeaveRequest $leaveRequest)
    {
        $userId = $request->user()->id;

        if ($leaveRequest->user_id !== $userId) {
            return response()->json(['message' => 'Tidak diizinkan'], 403);
        }

        if ($leaveRequest->status !== 'pending') {
            return response()->json([
                'message' => 'Izin yang sudah direview tidak bisa diedit lagi',
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'date' => [
                'required',
                'date',
            ],
            'reason_type' => 'required|in:tanpa_keterangan,sakit,acara_keluarga',
            'note' => 'nullable|string|max:1000',
            'attachment' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'max:2048',
                // Wajib upload ulang HANYA kalau alasan "sakit" dan belum ada lampiran sama sekali
                ($request->reason_type === 'sakit' && !$leaveRequest->attachment) ? 'required' : 'nullable',
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($eligibilityError = $this->checkDateEligibility($userId, $request->date, $leaveRequest->id)) {
            return response()->json([
                'message' => $eligibilityError,
                'errors' => ['date' => [$eligibilityError]],
            ], 422);
        }

        $data = [
            'date' => $request->date,
            'reason_type' => $request->reason_type,
            'note' => $request->note,
        ];

        if ($request->reason_type !== 'sakit' && $leaveRequest->attachment) {
            Storage::disk('public')->delete($leaveRequest->attachment);
            $data['attachment'] = null;
        } elseif ($request->hasFile('attachment')) {
            // Hapus lampiran lama kalau ada, baru simpan yang baru
            if ($leaveRequest->attachment) {
                Storage::disk('public')->delete($leaveRequest->attachment);
            }
            $data['attachment'] = $request->file('attachment')->store('leave-requests', 'public');
        }

        $leaveRequest->update($data);

        return response()->json([
            'data' => $leaveRequest->fresh(),
            'message' => 'Pengajuan izin berhasil diperbarui',
        ]);
    }

    // GET /admin/leave-requests -> semua pengajuan izin (buat hr-admin)
    public function adminIndex(Request $request)
    {
        $leaveRequests = LeaveRequest::with('user:id,name,email')
            ->when($request->status, fn($q, $status) => $q->where('status', $status))
            ->latest('date')
            ->latest('id')
            ->get();

        return response()->json(['data' => $leaveRequests]);
    }

    // PATCH /admin/leave-requests/{leaveRequest}/status -> hr-admin approve/reject
    public function updateStatus(Request $request, LeaveRequest $leaveRequest)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:approved,rejected',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $this->applyStatusUpdate($leaveRequest, $request->status, $request->user()->id);

        return response()->json([
            'data' => $leaveRequest->load('user:id,name,email', 'reviewer:id,name'),
            'message' => $request->status === 'approved' ? 'Izin disetujui' : 'Izin ditolak',
        ]);
    }

    // PATCH /admin/leave-requests/bulk-status -> hr-admin approve/reject banyak izin sekaligus
    public function bulkUpdateStatus(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:leave_requests,id',
            'status' => 'required|in:approved,rejected',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $ids = array_values(array_unique(array_map('intval', $request->ids)));
        $status = $request->status;
        $reviewerId = $request->user()->id;

        $pendingRequests = LeaveRequest::whereIn('id', $ids)
            ->where('status', 'pending')
            ->get();

        if ($pendingRequests->isEmpty()) {
            return response()->json([
                'message' => 'Tidak ada pengajuan izin berstatus menunggu yang dipilih.',
            ], 422);
        }

        $updated = DB::transaction(function () use ($pendingRequests, $status, $reviewerId) {
            return $pendingRequests->map(function (LeaveRequest $leaveRequest) use ($status, $reviewerId) {
                return $this->applyStatusUpdate($leaveRequest, $status, $reviewerId)
                    ->load('user:id,name,email', 'reviewer:id,name');
            });
        });

        $count = $updated->count();

        return response()->json([
            'data' => $updated->values(),
            'processed_count' => $count,
            'message' => $status === 'approved'
                ? "{$count} pengajuan izin berhasil disetujui"
                : "{$count} pengajuan izin berhasil ditolak",
        ]);
    }

    private function applyStatusUpdate(LeaveRequest $leaveRequest, string $status, int $reviewerId): LeaveRequest
    {
        $leaveRequest->update([
            'status' => $status,
            'reviewed_by' => $reviewerId,
            'reviewed_at' => now(),
        ]);

        if ($status === 'approved') {
            $today = now()->setTimezone(config('app.timezone', 'Asia/Jakarta'))->toDateString();
            $dateColumn = Attendance::dateColumn();
            $checkInTimeColumn = Attendance::checkInTimeColumn();
            $checkOutTimeColumn = Attendance::checkOutTimeColumn();

            $attendance = Attendance::where('user_id', $leaveRequest->user_id)
                ->where($dateColumn, $today)
                ->first();

            if ($attendance && $attendance->{$checkInTimeColumn} && !$attendance->{$checkOutTimeColumn}) {
                $attendance->update([
                    $checkOutTimeColumn => now()
                        ->setTimezone(config('app.timezone', 'Asia/Jakarta'))
                        ->toTimeString(),
                ]);
            }
        }

        return $leaveRequest;
    }

    /**
     * Pastikan user maksimal mengajukan 2x pada tanggal yang sama (hanya boleh
     * mengajukan ulang jika pengajuan pertama berstatus rejected).
     */
    private function checkDateEligibility(int $userId, string $date, ?int $ignoreId = null): ?string
    {
        $normalizedDate = Carbon::parse($date)->toDateString();

        $existing = LeaveRequest::query()
            ->where('user_id', $userId)
            ->whereDate('date', $normalizedDate)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->get(['id', 'status']);

        if ($existing->contains('status', 'pending')) {
            return 'Kamu masih memiliki pengajuan izin yang menunggu persetujuan untuk tanggal ini.';
        }

        if ($existing->contains('status', 'approved')) {
            return 'Pengajuan izin untuk tanggal ini sudah disetujui.';
        }

        if ($existing->where('status', 'rejected')->count() >= self::MAX_ATTEMPTS_PER_DATE) {
            return 'Kamu sudah mengajukan izin 2 kali dan keduanya ditolak pada tanggal ini, sehingga tidak dapat mengajukan izin lagi.';
        }

        return null;
    }
}