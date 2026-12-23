<template>
    <div class="card">
        <div class="card-header border-0 pt-6">
            <div class="card-title">
                <h2>Approval Jurnal</h2>
            </div>
            <div v-if="activeTab === 'pending'" class="card-toolbar">
                <label
                    class="form-check form-check-sm form-check-custom form-check-solid d-flex align-items-center gap-2 border rounded px-3 py-2 mb-0 cursor-pointer"
                    :class="selectionMode ? 'border-primary bg-light-primary' : 'bg-light'"
                >
                    <input
                        type="checkbox"
                        class="form-check-input border border-gray-400"
                        :checked="selectionMode"
                        :disabled="!pendingIds.length || bulkProcessing"
                        @change="toggleJournalSelectionMode"
                    />
                    <span class="form-check-label fw-semibold text-gray-800 fs-7">
                        Pilih Banyak
                    </span>
                </label>
            </div>
        </div>
        <div class="card-body">
            <!--begin::Tabs (tombol solid, bukan nav-tabs default)-->
            <div class="d-flex gap-2 mb-5">
                <button
                    type="button"
                    class="btn btn-sm"
                    :class="activeTab === 'pending' ? 'btn-primary' : 'btn-light text-gray-600'"
                    @click="switchTab('pending')"
                >
                    Menunggu Approval
                </button>
                <button
                    type="button"
                    class="btn btn-sm"
                    :class="activeTab === 'history' ? 'btn-primary' : 'btn-light text-gray-600'"
                    @click="switchTab('history')"
                >
                    Riwayat Approval
                </button>
            </div>
            <!--end::Tabs-->

            <div v-if="errorMessage" class="alert alert-danger">{{ errorMessage }}</div>

            <div
                v-if="selectionMode && activeTab === 'pending'"
                class="p-3 mb-4 rounded bg-light-primary"
            >
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <label class="form-check form-check-sm form-check-custom form-check-solid mb-0 cursor-pointer">
                            <input
                                type="checkbox"
                                class="form-check-input border border-gray-400"
                                :checked="isAllSelected"
                                :disabled="!pendingIds.length || bulkProcessing"
                                @change="toggleSelectAll"
                            />
                            <span class="form-check-label fw-semibold text-gray-800">
                                Pilih Semua
                            </span>
                        </label>
                        <span v-if="selectedCount > 0" class="text-muted fs-7">{{ selectedCount }} dipilih</span>
                    </div>
                    <div class="d-flex gap-2">
                        <button
                            type="button"
                            class="btn btn-sm btn-success"
                            :disabled="selectedCount === 0 || bulkProcessing"
                            @click="bulkApprove"
                        >
                            <span v-if="bulkProcessing && !bulkRejectOpen" class="spinner-border spinner-border-sm me-2"></span>
                            Setujui Terpilih
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm btn-danger"
                            :disabled="selectedCount === 0 || bulkProcessing"
                            @click="openBulkReject"
                        >
                            Tolak Terpilih
                        </button>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-row-bordered align-middle">
                    <thead>
                        <tr>
                            <th v-if="selectionMode && activeTab === 'pending'" style="width: 42px">
                                <input
                                    type="checkbox"
                                    class="form-check-input border border-gray-400"
                                    :checked="isAllSelected"
                                    :disabled="!pendingIds.length || bulkProcessing"
                                    aria-label="Pilih semua jurnal pending"
                                    @change="toggleSelectAll"
                                />
                            </th>
                            <th class="text-nowrap">Nama Karyawan</th>
                            <th class="text-nowrap">Tanggal</th>
                            <th class="text-nowrap">Ringkasan</th>
                            <th v-if="activeTab === 'history'" class="text-nowrap">Status</th>
                            <th v-if="activeTab === 'history'" class="text-nowrap">Catatan</th>
                            <th class="text-nowrap">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="loading">
                            <td colspan="7" class="text-center text-gray-500">Memuat data...</td>
                        </tr>
                        <tr v-else-if="!journals.length">
                            <td colspan="7" class="text-center text-gray-500">
                                {{ activeTab === 'pending' ? 'Tidak ada jurnal yang menunggu approval' : 'Belum ada riwayat approval' }}
                            </td>
                        </tr>
                        <template v-for="journal in journals" :key="journal.id">
                            <tr>
                                <td v-if="selectionMode && activeTab === 'pending'">
                                    <input
                                        type="checkbox"
                                        class="form-check-input border border-gray-400"
                                        :checked="isSelected(journal.id)"
                                        :disabled="bulkProcessing"
                                        :aria-label="`Pilih jurnal ${journal.user?.name ?? journal.id}`"
                                        @change="toggleItem(journal.id)"
                                    />
                                </td>
                                <td class="text-nowrap">{{ journal.user?.name }}</td>
                                <td class="text-nowrap">{{ formatDate(journal.date) }}</td>
                                <td style="min-width: 220px">
                                    <div v-for="act in journal.activities" :key="act.id" class="mb-1">
                                        <span class="fw-bold text-nowrap">{{ act.jam_mulai }}–{{ act.jam_selesai }}</span>
                                        <span class="text-gray-600"> — {{ truncate(act.kegiatan) }}</span>
                                    </div>
                                </td>
                                <td v-if="activeTab === 'history'" class="text-nowrap">
                                    <span
                                        class="badge"
                                        :class="{
                                            'badge-light-success': journal.status === 'approved',
                                            'badge-light-danger': journal.status === 'rejected',
                                        }"
                                    >
                                        {{ journal.status === 'approved' ? 'Disetujui' : 'Ditolak' }}
                                    </span>
                                </td>
                                <!--begin::Catatan - sekarang dipotong pakai truncate()-->
                                <td v-if="activeTab === 'history'" style="min-width: 160px">
                                    <span v-if="journal.catatan_approval" :class="journal.status === 'rejected' ? 'text-danger' : 'text-gray-700'">
                                        {{ truncate(journal.catatan_approval) }}
                                    </span>
                                    <span v-else class="text-gray-500 fst-italic">-</span>
                                </td>
                                <!--end::Catatan-->
                                <td class="text-nowrap">
                                    <div class="d-flex gap-2">
                                        <button class="btn btn-sm btn-light-primary" @click="openDetail(journal)">Detail</button>
                                        <template v-if="activeTab === 'pending'">
                                            <button
                                                class="btn btn-sm btn-light-success"
                                                :disabled="processingId === journal.id"
                                                @click="approve(journal)"
                                            >
                                                Setuju
                                            </button>
                                            <button
                                                class="btn btn-sm btn-light-danger"
                                                :disabled="processingId === journal.id"
                                                @click="toggleReject(journal.id)"
                                            >
                                                Tolak
                                            </button>
                                        </template>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="rejectingId === journal.id">
                                <td colspan="6" class="bg-light-danger">
                                    <div class="d-flex gap-2 align-items-start py-2">
                                        <textarea
                                            v-model="rejectNote"
                                            class="form-control form-control-sm"
                                            rows="2"
                                            placeholder="Catatan penolakan (wajib diisi)..."
                                        ></textarea>
                                        <button
                                            class="btn btn-sm btn-danger"
                                            :disabled="!rejectNote.trim() || processingId === journal.id"
                                            @click="reject(journal)"
                                        >
                                            Kirim Penolakan
                                        </button>
                                        <button class="btn btn-sm btn-light" @click="toggleReject(null)">Batal</button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        <div v-if="selected" class="modal-backdrop-custom" @click.self="selected = null">
            <div class="modal-box-custom">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h3 class="mb-0">{{ selected.user?.name }} — {{ formatDate(selected.date) }}</h3>
                    <button class="btn btn-sm btn-icon btn-light" @click="selected = null">✕</button>
                </div>
                <div v-for="act in selected.activities" :key="act.id" class="mb-4 p-3 border rounded">
                    <div class="fw-bold mb-1">{{ act.jam_mulai }} - {{ act.jam_selesai }}</div>
                    <div class="text-gray-700">{{ act.kegiatan }}</div>
                </div>
                <div v-if="selected.foto" class="mb-2">
                    <label class="form-label d-block">Foto Kegiatan</label>
                    <img :src="fotoUrl(selected.foto)" class="rounded" style="max-width: 100%; max-height: 400px" />
                </div>
                <div v-if="selected.catatan_approval" class="mt-3">
                    <label class="form-label d-block">Catatan Pembimbing</label>
                    <div :class="selected.status === 'rejected' ? 'text-danger' : 'text-gray-700'">
                        {{ selected.catatan_approval }}
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Alasan Penolakan Massal (Select All / Pilih Banyak) -->
        <div v-if="bulkRejectOpen" class="modal-backdrop-custom" @click.self="closeBulkReject">
            <div class="modal-box-custom">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h3 class="mb-0">Alasan Menolak Jurnal</h3>
                    <button
                        type="button"
                        class="btn btn-sm btn-icon btn-light"
                        :disabled="bulkProcessing"
                        @click="closeBulkReject"
                    >
                        ✕
                    </button>
                </div>

                <div class="alert alert-light-danger border border-danger border-dashed p-3 mb-4">
                    <div class="fw-semibold text-danger mb-2">
                        {{ isAllSelected ? 'Semua jurnal yang dipilih akan ditolak' : 'Jurnal terpilih akan ditolak' }} — {{ selectedJournals.length }} jurnal
                    </div>
                    <div class="d-flex flex-column gap-1" style="max-height: 140px; overflow-y: auto">
                        <div
                            v-for="item in selectedJournals"
                            :key="item.id"
                            class="fs-7 text-gray-800"
                        >
                            • <span class="fw-semibold">{{ item.user?.name ?? '-' }}</span> — {{ formatDate(item.date) }}
                        </div>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label required fw-semibold">Keterangan Alasan Penolakan</label>
                    <textarea
                        v-model="bulkRejectNote"
                        class="form-control"
                        rows="3"
                        placeholder="Tuliskan alasan menolak jurnal yang dipilih..."
                        @input="bulkRejectError = ''"
                    ></textarea>
                    <div v-if="bulkRejectError" class="text-danger fs-7 mt-2">
                        {{ bulkRejectError }}
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <button
                        type="button"
                        class="btn btn-sm btn-light"
                        :disabled="bulkProcessing"
                        @click="closeBulkReject"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        class="btn btn-sm btn-danger"
                        :disabled="selectedCount === 0 || bulkProcessing"
                        @click="bulkReject"
                    >
                        <span v-if="bulkProcessing" class="spinner-border spinner-border-sm me-2"></span>
                        Kirim Penolakan
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue';
import ApiService from '@/core/services/ApiService';
import { toast } from 'vue3-toastify';
import { useBulkSelection } from '@/composables/useBulkSelection';

const activeTab = ref<'pending' | 'history'>('pending');
const journals = ref<any[]>([]);
const loading = ref(false);
const errorMessage = ref('');
const processingId = ref<number | null>(null);
const rejectingId = ref<number | null>(null);
const rejectNote = ref('');
const selected = ref<any>(null);
const bulkProcessing = ref(false);
const bulkRejectOpen = ref(false);
const bulkRejectNote = ref('');
const bulkRejectError = ref('');

const pendingIds = computed(() =>
    activeTab.value === 'pending' ? journals.value.map((j) => j.id) : []
);

const selectedJournals = computed(() =>
    journals.value.filter((j) => selectedIds.value.includes(j.id))
);

const {
    selectionMode,
    selectedIds,
    selectedCount,
    isAllSelected,
    isSelected,
    toggleItem,
    toggleSelectAll,
    toggleSelectionMode,
    exitSelectionMode,
} = useBulkSelection(pendingIds);

const truncate = (text: string, len = 15) =>
    text && text.length > len ? text.slice(0, len) + '.........' : text;

const fetchData = async () => {
    loading.value = true;
    errorMessage.value = '';
    try {
        const url = activeTab.value === 'pending' ? '/journals/pending-approval' : '/journals/approval-history';
        const { data } = await ApiService.get(url);
        journals.value = data.data ?? data;
    } catch (e: any) {
        errorMessage.value = e?.response?.data?.message ?? 'Gagal memuat data.';
    } finally {
        loading.value = false;
    }
};

const switchTab = (tab: 'pending' | 'history') => {
    activeTab.value = tab;
    exitSelectionMode();
    bulkRejectOpen.value = false;
    bulkRejectNote.value = '';
    fetchData();
};

const toggleJournalSelectionMode = () => {
    toggleSelectionMode();
    bulkRejectOpen.value = false;
    bulkRejectNote.value = '';
};

const openBulkReject = () => {
    bulkRejectOpen.value = true;
    bulkRejectNote.value = '';
    bulkRejectError.value = '';
};

const closeBulkReject = () => {
    if (bulkProcessing.value) return;
    bulkRejectOpen.value = false;
    bulkRejectNote.value = '';
    bulkRejectError.value = '';
};

const bulkApprove = async () => {
    if (!selectedIds.value.length || bulkProcessing.value) return;
    bulkProcessing.value = true;
    errorMessage.value = '';
    try {
        const idsToProcess = [...selectedIds.value];
        const { data } = await ApiService.post('/journals/bulk-approve', { ids: idsToProcess });
        const approvedIds = new Set((data.data ?? []).map((j: any) => j.id));
        journals.value = journals.value.filter((j) => !approvedIds.has(j.id));
        toast.success(data.message ?? 'Jurnal terpilih berhasil disetujui.');
        exitSelectionMode();
    } catch (e: any) {
        errorMessage.value = e?.response?.data?.message ?? 'Gagal menyetujui jurnal terpilih.';
    } finally {
        bulkProcessing.value = false;
    }
};

const bulkReject = async () => {
    if (!selectedIds.value.length || bulkProcessing.value) return;
    if (!bulkRejectNote.value.trim()) {
        bulkRejectError.value = 'Keterangan alasan penolakan wajib diisi.';
        return;
    }
    bulkProcessing.value = true;
    errorMessage.value = '';
    bulkRejectError.value = '';
    try {
        const idsToProcess = [...selectedIds.value];
        const { data } = await ApiService.post('/journals/bulk-reject', {
            ids: idsToProcess,
            catatan_approval: bulkRejectNote.value.trim(),
        });
        const rejectedIds = new Set((data.data ?? []).map((j: any) => j.id));
        journals.value = journals.value.filter((j) => !rejectedIds.has(j.id));
        toast.success(data.message ?? 'Jurnal terpilih berhasil ditolak.');
        bulkProcessing.value = false;
        closeBulkReject();
        exitSelectionMode();
    } catch (e: any) {
        bulkRejectError.value = e?.response?.data?.message ?? 'Gagal menolak jurnal terpilih.';
    } finally {
        bulkProcessing.value = false;
    }
};

const formatDate = (d: string) =>
    new Date(d).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });

const openDetail = (journal: any) => {
    selected.value = journal;
};

const fotoUrl = (path: string) => {
    if (!path) return '';
    if (path.startsWith('http://') || path.startsWith('https://')) return path;
    return path.startsWith('/storage/') ? path : `/storage/${path.replace(/^\/+/, '')}`;
};

const approve = async (journal: any) => {
    processingId.value = journal.id;
    try {
        await ApiService.post(`/journals/${journal.id}/approve`, {});
        journals.value = journals.value.filter((j) => j.id !== journal.id);
    } catch (e: any) {
        errorMessage.value = e?.response?.data?.message ?? 'Gagal menyetujui jurnal.';
    } finally {
        processingId.value = null;
    }
};

const toggleReject = (id: number | null) => {
    rejectingId.value = rejectingId.value === id ? null : id;
    rejectNote.value = '';
};

const reject = async (journal: any) => {
    processingId.value = journal.id;
    try {
        await ApiService.post(`/journals/${journal.id}/reject`, { catatan_approval: rejectNote.value });
        journals.value = journals.value.filter((j) => j.id !== journal.id);
        rejectingId.value = null;
    } catch (e: any) {
        errorMessage.value = e?.response?.data?.message ?? 'Gagal menolak jurnal.';
    } finally {
        processingId.value = null;
    }
};

onMounted(fetchData);
</script>

<style scoped>
.modal-backdrop-custom {
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.6);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 1050;
}
.modal-box-custom {
    background: var(--bs-body-bg, #1e1e2d);
    border-radius: 8px;
    padding: 24px;
    width: 90%;
    max-width: 600px;
    max-height: 85vh;
    overflow-y: auto;
}
</style>