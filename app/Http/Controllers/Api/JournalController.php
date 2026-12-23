<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class JournalController extends Controller
{
    /**
     * GET /api/journals
     */
   public function index(Request $request)
{
    try {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User belum terautentikasi.',
            ], 401);
        }

        return response()->json([
            'success' => true,
            'message' => 'Endpoint journals berhasil.',
            'data' => [],
            'user_id' => $user->id,
        ], 200);

    } catch (\Throwable $e) {

        \Log::error('Journal index error', [
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]);

        return response()->json([
            'success' => false,
            'message' => $e->getMessage(),
        ], 500);
    }
}

    /**
     * POST /api/journals
     */
    public function store(Request $request)
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'date' => 'required|date',

            'activities' => 'required|array|min:1',

            'activities.*.jam_mulai' => [
                'required',
                'date_format:H:i',
            ],

            'activities.*.jam_selesai' => [
                'required',
                'date_format:H:i',
            ],

            'activities.*.kegiatan' => [
                'required',
                'string',
            ],

            'foto' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png',
                'max:1024',
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
            ], 422);
        }

        foreach ($request->input('activities', []) as $index => $activity) {

            $jamMulai = $activity['jam_mulai'] ?? '';
            $jamSelesai = $activity['jam_selesai'] ?? '';

            if ($jamSelesai <= $jamMulai) {
                return response()->json([
                    'message' =>
                        'Jam selesai pada aktivitas ke-' .
                        ($index + 1) .
                        ' harus lebih besar dari jam mulai.',
                ], 422);
            }
        }

        // Cegah 1 user membuat lebih dari 1 jurnal di tanggal yang sama.
        // Kalau sudah ada, user harus mengedit lewat Riwayat Jurnal.
        $existing = Journal::where('user_id', $user->id)
            ->whereDate('date', $request->date)
            ->first();

        if ($existing) {
            return response()->json([
                'message' => 'Kamu sudah membuat jurnal di tanggal ini. Silakan edit lewat menu Riwayat Jurnal.',
                'existing_journal_id' => $existing->id,
            ], 422);
        }

        $fotoPath = null;

        if ($request->hasFile('foto')) {
            $fotoPath = $request
                ->file('foto')
                ->store('journals', 'public');
        }

        $journal = Journal::create([
            'user_id' => $user->id,
            'date' => $request->date,
            'foto' => $fotoPath,
            'status' => 'pending',
        ]);

        foreach ($request->activities as $activity) {

            $journal->activities()->create([
                'jam_mulai' => $activity['jam_mulai'],
                'jam_selesai' => $activity['jam_selesai'],
                'kegiatan' => $activity['kegiatan'],
            ]);
        }

        return response()->json([
            'message' => 'Jurnal berhasil disimpan.',
            'data' => $journal->load('activities'),
        ], 201);
    }

    /**
     * GET /api/journals/dates-taken
     * Dipakai frontend untuk men-disable tanggal yang sudah ada jurnalnya di datepicker.
     */
    public function datesTaken(Request $request)
    {
        $user = $request->user();

        $dates = Journal::where('user_id', $user->id)
            ->pluck('date')
            ->map(fn ($d) => $d->format('Y-m-d'))
            ->values();

        return response()->json([
            'data' => $dates,
        ]);
    }

    /**
     * PUT /api/journals/{journal}
     * Edit jurnal yang sudah pernah dibuat (dipanggil dari Riwayat Jurnal).
     * Kalau jurnal sebelumnya sudah 'approved', status otomatis balik jadi 'pending'
     * karena isinya berubah dan perlu diperiksa ulang oleh pembimbing.
     */
    public function update(Request $request, Journal $journal)
    {
        $user = $request->user();

        if ($journal->user_id !== $user->id) {
            abort(403, 'Kamu tidak bisa mengedit jurnal milik orang lain.');
        }

        $validator = Validator::make($request->all(), [
            'activities' => 'required|array|min:1',
            'activities.*.jam_mulai' => ['required', 'date_format:H:i'],
            'activities.*.jam_selesai' => ['required', 'date_format:H:i'],
            'activities.*.kegiatan' => ['required', 'string'],
            'foto' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:1024'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
            ], 422);
        }

        foreach ($request->input('activities', []) as $index => $activity) {
            $jamMulai = $activity['jam_mulai'] ?? '';
            $jamSelesai = $activity['jam_selesai'] ?? '';

            if ($jamSelesai <= $jamMulai) {
                return response()->json([
                    'message' =>
                        'Jam selesai pada aktivitas ke-' .
                        ($index + 1) .
                        ' harus lebih besar dari jam mulai.',
                ], 422);
            }
        }

        // Kalau jurnal sebelumnya sudah diputuskan (disetujui ATAU ditolak),
        // begitu diedit isinya, keputusan lama tidak relevan lagi -> balik ke pending
        // supaya diperiksa ulang oleh pembimbing.
        $wasDecided = in_array($journal->status, ['approved', 'rejected'], true);

        $fotoPath = $journal->foto;
        if ($request->hasFile('foto')) {
            $fotoPath = $request->file('foto')->store('journals', 'public');
        }

        $journal->update([
            'foto' => $fotoPath,
            'status' => $wasDecided ? 'pending' : $journal->status,
            'approved_by' => $wasDecided ? null : $journal->approved_by,
            'approved_at' => $wasDecided ? null : $journal->approved_at,
            'catatan_approval' => $wasDecided ? null : $journal->catatan_approval,
            'last_edited_at' => now(),
            'edit_count' => $journal->edit_count + 1,
        ]);

        $journal->activities()->delete();
        foreach ($request->activities as $activity) {
            $journal->activities()->create([
                'jam_mulai' => $activity['jam_mulai'],
                'jam_selesai' => $activity['jam_selesai'],
                'kegiatan' => $activity['kegiatan'],
            ]);
        }

        return response()->json([
            'message' => $wasDecided
                ? 'Jurnal diperbarui. Status kembali menunggu approval pembimbing.'
                : 'Jurnal berhasil diperbarui.',
            'data' => $journal->fresh('activities'),
        ]);
    }

    /**
     * GET /api/journals/history
     */
    public function history(Request $request)
    {
        $user = $request->user();

        $journals = Journal::where('user_id', $user->id)
            ->with('activities')
            ->orderByDesc('date')
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'data' => $journals,
        ]);
    }

    /**
     * GET /api/journals/approval-history
     */
    public function approvalHistory(Request $request)
    {
        $userId = $request->user()->id;

        $journals = Journal::query()
            ->where('approved_by', $userId)
            ->whereIn('status', ['approved', 'rejected'])
            ->with(['user', 'activities'])
            ->latest('approved_at')
            ->get();

        return response()->json([
            'data' => $journals,
        ]);
    }

    /**
     * GET /api/journals/pending-approval
     */
    public function pendingApproval(Request $request)
    {
        $user = $request->user();

        $journals = Journal::query()
            ->when(! $user->hasAnyRole(['admin', 'hr-admin']), function ($query) use ($user) {
                $query->whereHas('user', function ($q) use ($user) {
                    $q->where('atasan_id', $user->id);
                });
            })
            ->where('status', 'pending')
            ->with([
                'user',
                'activities',
            ])
            ->latest('date')
            ->get();

        return response()->json([
            'data' => $journals,
        ]);
    }

    /**
     * POST /api/journals/{journal}/approve
     */
    public function approve(
        Request $request,
        Journal $journal
    ) {
        $this->authorizeApprover($request, $journal);

        $journal->update([
            'status' => 'approved',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        return response()->json([
            'message' => 'Jurnal berhasil disetujui.',
            'data' => $journal->fresh(),
        ]);
    }

    /**
     * POST /api/journals/{journal}/reject
     */
    public function reject(
        Request $request,
        Journal $journal
    ) {
        $this->authorizeApprover($request, $journal);

        $validator = Validator::make($request->all(), [
            'catatan_approval' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $journal->update([
            'status' => 'rejected',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'catatan_approval' => $request->catatan_approval,
        ]);

        return response()->json([
            'message' => 'Jurnal ditolak.',
            'data' => $journal->fresh(),
        ]);
    }

    /**
     * POST /api/journals/bulk-approve
     */
    public function bulkApprove(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:journals,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
            ], 422);
        }

        return $this->processBulkDecision($request, $request->ids, 'approved');
    }

    /**
     * POST /api/journals/bulk-reject
     */
    public function bulkReject(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:journals,id',
            'catatan_approval' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
            ], 422);
        }

        return $this->processBulkDecision(
            $request,
            $request->ids,
            'rejected',
            $request->catatan_approval
        );
    }

    private function processBulkDecision(Request $request, array $ids, string $status, ?string $note = null)
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $ids)));

        $journals = Journal::with('user')
            ->whereIn('id', $uniqueIds)
            ->where('status', 'pending')
            ->get();

        if ($journals->isEmpty()) {
            return response()->json([
                'message' => 'Tidak ada jurnal menunggu approval yang dipilih.',
            ], 422);
        }

        foreach ($journals as $journal) {
            $this->authorizeApprover($request, $journal);
        }

        $updated = DB::transaction(function () use ($journals, $request, $status, $note) {
            $payload = [
                'status' => $status,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ];

            if ($status === 'rejected') {
                $payload['catatan_approval'] = $note;
            }

            return $journals->map(function (Journal $journal) use ($payload) {
                $journal->update($payload);
                return $journal->fresh();
            });
        });

        $count = $updated->count();

        return response()->json([
            'message' => $status === 'approved'
                ? "{$count} jurnal berhasil disetujui."
                : "{$count} jurnal berhasil ditolak.",
            'processed_count' => $count,
            'data' => $updated->values(),
        ]);
    }

    /**
     * Check pembimbing.
     */
    private function authorizeApprover(
        Request $request,
        Journal $journal
    ) {
        $journal->loadMissing('user');
        $user = $request->user();

        if ($user->hasAnyRole(['admin', 'hr-admin'])) {
            return;
        }

        if (
            $journal->user?->atasan_id !==
            $user->id
        ) {
            abort(
                403,
                'Kamu bukan pembimbing dari peserta magang ini.'
            );
        }
    }
}