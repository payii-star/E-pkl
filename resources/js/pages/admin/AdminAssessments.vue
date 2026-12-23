<template>
    <div class="d-flex flex-column gap-5">
        <!-- ══ RINGKASAN STATISTIK ══ -->
        <div class="row g-4">
            <div class="col-6 col-md-3">
                <div
                    class="card h-100 cursor-pointer border"
                    :class="statusFilter === 'all' ? 'border-primary bg-light-primary bg-opacity-25' : 'border-transparent'"
                    @click="statusFilter = 'all'"
                >
                    <div class="card-body py-4 px-5 d-flex align-items-center gap-3">
                        <div class="symbol symbol-45px">
                            <span class="symbol-label bg-light-primary text-primary">
                                <KTIcon icon-name="people" icon-class="fs-2 text-primary" />
                            </span>
                        </div>
                        <div>
                            <div class="fs-2 fw-bold text-gray-800 lh-1">{{ summaryStats.total }}</div>
                            <div class="text-muted fs-8 mt-1">Total Peserta</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-3">
                <div
                    class="card h-100 cursor-pointer border"
                    :class="statusFilter === 'graded' ? 'border-success bg-light-success bg-opacity-25' : 'border-transparent'"
                    @click="statusFilter = statusFilter === 'graded' ? 'all' : 'graded'"
                >
                    <div class="card-body py-4 px-5 d-flex align-items-center gap-3">
                        <div class="symbol symbol-45px">
                            <span class="symbol-label bg-light-success text-success">
                                <KTIcon icon-name="check-circle" icon-class="fs-2 text-success" />
                            </span>
                        </div>
                        <div>
                            <div class="fs-2 fw-bold text-gray-800 lh-1">{{ summaryStats.graded }}</div>
                            <div class="text-muted fs-8 mt-1">Sudah Dinilai</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-3">
                <div
                    class="card h-100 cursor-pointer border"
                    :class="statusFilter === 'ungraded' ? 'border-warning bg-light-warning bg-opacity-25' : 'border-transparent'"
                    @click="statusFilter = statusFilter === 'ungraded' ? 'all' : 'ungraded'"
                >
                    <div class="card-body py-4 px-5 d-flex align-items-center gap-3">
                        <div class="symbol symbol-45px">
                            <span class="symbol-label bg-light-warning text-warning">
                                <KTIcon icon-name="time" icon-class="fs-2 text-warning" />
                            </span>
                        </div>
                        <div>
                            <div class="fs-2 fw-bold text-gray-800 lh-1">{{ summaryStats.ungraded }}</div>
                            <div class="text-muted fs-8 mt-1">Belum Dinilai</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-3">
                <div class="card h-100 border border-transparent">
                    <div class="card-body py-4 px-5 d-flex align-items-center gap-3">
                        <div class="symbol symbol-45px">
                            <span class="symbol-label bg-light-info text-info">
                                <KTIcon icon-name="medal-star" icon-class="fs-2 text-info" />
                            </span>
                        </div>
                        <div>
                            <div class="fs-2 fw-bold text-gray-800 lh-1">
                                {{ summaryStats.avgSystem !== null ? summaryStats.avgSystem : '-' }}
                            </div>
                            <div class="text-muted fs-8 mt-1">
                                Rata-rata Nilai Sistem
                                <span v-if="summaryStats.avgFinal !== null">
                                    · Akhir: <b>{{ summaryStats.avgFinal }}</b>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ══ TABEL REKAP UTAMA ══ -->
        <div class="card">
            <div class="card-header border-0 pt-6 gap-3">
                <div class="card-title d-flex flex-column align-items-start">
                    <h2 class="fw-bold mb-1">Penilaian & Rekap Magang</h2>
                    <div class="text-muted fs-8">
                        Menampilkan {{ filteredInterns.length }} dari {{ interns.length }} peserta magang · Patokan data s.d. {{ formatDate(selectedDate) }}
                    </div>
                </div>

                <div class="card-toolbar d-flex align-items-end gap-2 flex-wrap">
                    <div class="position-relative w-200px">
                        <KTIcon
                            icon-name="magnifier"
                            icon-class="fs-4 text-gray-500 position-absolute top-50 translate-middle-y ms-3"
                        />
                        <input
                            v-model.trim="searchQuery"
                            type="text"
                            class="form-control form-control-sm ps-9"
                            placeholder="Cari nama, NIS, sekolah..."
                        />
                    </div>

                    <select v-model="statusFilter" class="form-select form-select-sm w-160px">
                        <option value="all">Semua Status</option>
                        <option value="ungraded">Belum Dinilai</option>
                        <option value="graded">Sudah Dinilai</option>
                        <option value="no_period">Periode Belum Diatur</option>
                    </select>

                    <select v-model="sortBy" class="form-select form-select-sm w-175px">
                        <option value="name_asc">Urut: Nama (A-Z)</option>
                        <option value="ungraded_first">Urut: Belum Dinilai</option>
                        <option value="system_desc">Urut: Nilai Sistem Tertinggi</option>
                        <option value="system_asc">Urut: Nilai Sistem Terendah</option>
                    </select>

                    <div>
                        <input
                            v-model="selectedDate"
                            type="date"
                            class="form-control form-control-sm"
                            aria-label="Tanggal patokan rekap"
                            @change="loadInterns"
                        />
                    </div>

                    <button class="btn btn-sm btn-light-primary" @click="setToday">Hari Ini</button>
                    <button
                        class="btn btn-sm btn-light-success"
                        :disabled="!filteredInterns.length"
                        @click="exportCsv"
                    >
                        Export CSV
                    </button>
                </div>
            </div>

            <div class="card-body pt-2">
                <div v-if="loading" class="text-center py-10">
                    <div class="spinner-border text-primary"></div>
                </div>
                <div v-else-if="!interns.length" class="text-center text-muted py-10">
                    Belum ada peserta magang.
                </div>
                <div v-else-if="!filteredInterns.length" class="text-center text-muted py-10">
                    Tidak ada peserta yang cocok dengan filter pencarian.
                </div>
                <div v-else class="table-responsive">
                    <table class="table table-row-bordered align-middle gy-3">
                        <thead>
                            <tr class="text-muted fw-bold fs-7 text-uppercase">
                                <th>Peserta</th>
                                <th>Kehadiran & Disiplin (Periode)</th>
                                <th class="text-center" style="min-width: 140px">Progres Tugas</th>
                                <th class="text-center" style="min-width: 130px">Nilai Sistem</th>
                                <th class="text-center" style="min-width: 135px">Nilai Akhir</th>
                                <th class="text-end" style="min-width: 165px">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in filteredInterns" :key="row.user.id">
                                <!-- Peserta -->
                                <td>
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="symbol symbol-40px flex-shrink-0">
                                            <img
                                                v-if="photoUrl(row.user.photo)"
                                                :src="photoUrl(row.user.photo)!"
                                                :alt="row.user.name"
                                                class="rounded object-fit-cover"
                                            />
                                            <span v-else class="symbol-label bg-light-primary text-primary fw-bold fs-6">
                                                {{ row.user.name?.charAt(0)?.toUpperCase() }}
                                            </span>
                                        </div>
                                        <div>
                                            <div class="fw-bold text-gray-800">{{ row.user.name }}</div>
                                            <div class="text-muted fs-8">
                                                {{ row.user.nim_nis || '-' }} · {{ row.user.asal_instansi || row.user.email }}
                                            </div>
                                            <div v-if="row.has_period && row.period" class="text-muted fs-8 mt-1">
                                                Periode: {{ formatDate(row.period.start) }} – {{ formatDate(row.period.end) }}
                                            </div>
                                            <span v-else class="badge badge-light-warning fs-8 mt-1">
                                                Periode belum diatur
                                            </span>
                                        </div>
                                    </div>
                                </td>

                                <!-- Rekap Kehadiran & Disiplin -->
                                <td>
                                    <template v-if="row.has_period">
                                        <div class="d-flex flex-wrap gap-1 mb-1">
                                            <span class="badge badge-light-success fs-8">
                                                Hadir {{ row.attendance_summary.present_days }}h
                                            </span>
                                            <span
                                                v-if="row.attendance_summary.late_count > 0"
                                                class="badge badge-light-warning fs-8"
                                                :title="`Total ${row.attendance_summary.total_late_minutes} menit`"
                                            >
                                                Telat {{ row.attendance_summary.late_count }}x
                                            </span>
                                            <span
                                                v-if="row.attendance_summary.early_leave_count > 0"
                                                class="badge badge-light-warning fs-8"
                                                :title="`Total ${row.attendance_summary.total_early_minutes} menit`"
                                            >
                                                Cepat {{ row.attendance_summary.early_leave_count }}x
                                            </span>
                                            <span
                                                v-if="totalApprovedLeave(row.leave_summary) > 0"
                                                class="badge badge-light-info fs-8"
                                                :title="`Sakit: ${row.leave_summary.sakit}, Acara keluarga: ${row.leave_summary.acara_keluarga}`"
                                            >
                                                Izin {{ totalApprovedLeave(row.leave_summary) }}h
                                            </span>
                                            <span
                                                v-if="row.leave_summary.tanpa_keterangan > 0"
                                                class="badge badge-light-danger fs-8"
                                            >
                                                Alfa {{ row.leave_summary.tanpa_keterangan }}h
                                            </span>
                                        </div>
                                    </template>
                                    <div class="text-muted fs-8">
                                        <span>{{ formatShortDate(selectedDate) }}: </span>
                                        <template v-if="row.attendance.check_in_time">
                                            <span class="text-gray-700 fw-semibold">
                                                {{ row.attendance.check_in_time }}–{{ row.attendance.check_out_time ?? '...' }}
                                            </span>
                                            <span v-if="row.attendance.is_late" class="text-danger ms-1">
                                                (telat {{ row.attendance.late_minutes }}m)
                                            </span>
                                        </template>
                                        <span v-else>Belum absen</span>
                                    </div>
                                </td>

                                <!-- Progres Tugas -->
                                <td class="text-center">
                                    <div class="d-flex flex-column align-items-center gap-1">
                                        <div class="fw-semibold fs-7 text-gray-800">
                                            {{ row.task_summary.completed }} / {{ row.task_summary.total_assigned }} selesai
                                        </div>
                                        <div class="progress h-5px w-100 bg-light" style="max-width: 110px">
                                            <div
                                                class="progress-bar"
                                                :class="row.task_summary.overdue_incomplete > 0 ? 'bg-danger' : 'bg-success'"
                                                :style="{ width: `${taskProgressPercent(row.task_summary)}%` }"
                                            ></div>
                                        </div>
                                        <span v-if="row.task_summary.overdue_incomplete > 0" class="badge badge-light-danger fs-8">
                                            {{ row.task_summary.overdue_incomplete }} lewat deadline
                                        </span>
                                    </div>
                                </td>

                                <!-- Nilai Sistem -->
                                <td class="text-center">
                                    <template v-if="row.has_period">
                                        <span class="badge fs-6 fw-bold" :class="scoreBadgeClass(row.system_score)">
                                            {{ row.system_score }}
                                        </span>
                                        <div v-if="row.score_breakdown" class="text-muted fs-8 mt-1">
                                            <span
                                                v-if="row.score_breakdown.task_deduction > 0 || (row.score_breakdown.late_deduction + row.score_breakdown.early_deduction) > 0"
                                            >
                                                <template v-if="row.score_breakdown.task_deduction > 0">
                                                    Tugas -{{ row.score_breakdown.task_deduction }}
                                                </template>
                                                <template v-if="row.score_breakdown.task_deduction > 0 && (row.score_breakdown.late_deduction + row.score_breakdown.early_deduction) > 0">
                                                    ·
                                                </template>
                                                <template v-if="(row.score_breakdown.late_deduction + row.score_breakdown.early_deduction) > 0">
                                                    Disiplin -{{ row.score_breakdown.late_deduction + row.score_breakdown.early_deduction }}
                                                </template>
                                            </span>
                                            <span v-else>Tanpa potongan</span>
                                        </div>
                                    </template>
                                    <span v-else class="badge badge-light-secondary fs-8">-</span>
                                </td>

                                <!-- Nilai Akhir -->
                                <td class="text-center">
                                    <template v-if="row.assessment">
                                        <span class="badge fs-6 fw-bold" :class="scoreBadgeClass(row.assessment.score)">
                                            {{ row.assessment.score }}
                                        </span>
                                        <div
                                            v-if="row.assessment.note"
                                            class="text-muted fs-8 text-truncate mx-auto mt-1"
                                            style="max-width: 130px"
                                            :title="row.assessment.note"
                                        >
                                            "{{ row.assessment.note }}"
                                        </div>
                                    </template>
                                    <span v-else class="badge badge-light-secondary fs-8">Belum dinilai</span>
                                </td>

                                <!-- Aksi -->
                                <td class="text-end">
                                    <div class="d-inline-flex gap-2">
                                        <button
                                            class="btn btn-sm"
                                            :class="row.assessment ? 'btn-light-success' : 'btn-primary'"
                                            @click="openQuickGrade(row)"
                                        >
                                            {{ row.assessment ? 'Edit Nilai' : 'Beri Nilai' }}
                                        </button>
                                        <button class="btn btn-sm btn-light-primary" @click="openDetail(row.user)">
                                            Detail
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- ══ MODAL CEPAT INPUT NILAI AKHIR ══ -->
    <div v-if="gradingRow" class="modal fade show d-block" tabindex="-1" style="background: rgba(0, 0, 0, 0.5)">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title fw-bold mb-0">Input Nilai Akhir</h5>
                        <div class="text-muted fs-8">
                            {{ gradingRow.user.name }} · {{ gradingRow.user.nim_nis || gradingRow.user.email }}
                        </div>
                    </div>
                    <button class="btn btn-sm btn-icon btn-light" @click="closeQuickGrade">✕</button>
                </div>

                <div class="modal-body">
                    <!-- Ringkasan singkat referensi penilaian -->
                    <div class="border rounded p-3 bg-light mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="text-muted fs-8 fw-semibold text-uppercase">Referensi Rekap Sistem</span>
                            <span v-if="gradingRow.has_period" class="badge fs-6" :class="scoreBadgeClass(gradingRow.system_score)">
                                Nilai Sistem: {{ gradingRow.system_score }}
                            </span>
                            <span v-else class="badge badge-light-warning fs-8">Periode belum diatur</span>
                        </div>
                        <div class="d-flex flex-wrap gap-2 fs-8 text-gray-700">
                            <span>Tugas: <b>{{ gradingRow.task_summary.completed }}/{{ gradingRow.task_summary.total_assigned }}</b></span>
                            <template v-if="gradingRow.has_period">
                                <span>· Hadir: <b>{{ gradingRow.attendance_summary.present_days }}h</b></span>
                                <span>· Telat: <b>{{ gradingRow.attendance_summary.late_count }}x</b></span>
                                <span>· Pulang Cepat: <b>{{ gradingRow.attendance_summary.early_leave_count }}x</b></span>
                                <span>· Izin: <b>{{ totalApprovedLeave(gradingRow.leave_summary) }}h</b></span>
                                <span>· Alfa: <b>{{ gradingRow.leave_summary.tanpa_keterangan }}h</b></span>
                            </template>
                        </div>
                    </div>

                    <div class="mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fs-7 fw-semibold mb-0">Nilai Akhir (0–100)</label>
                            <button
                                v-if="gradingRow.has_period && gradingRow.system_score !== null"
                                type="button"
                                class="btn btn-xs btn-light-primary py-1 px-2 fs-8"
                                @click="useSystemScore(gradingRow.system_score)"
                            >
                                Pakai Nilai Sistem ({{ Math.round(gradingRow.system_score) }})
                            </button>
                        </div>
                        <input
                            v-model.number="scoreForm.score"
                            type="number"
                            min="0"
                            max="100"
                            class="form-control"
                            placeholder="Masukkan angka 0 - 100"
                        />
                    </div>

                    <div class="mb-2">
                        <label class="form-label fs-7 fw-semibold">Catatan Penilaian (opsional)</label>
                        <textarea
                            v-model="scoreForm.note"
                            rows="3"
                            class="form-control"
                            placeholder="Komentar atau alasan penilaian untuk siswa..."
                        ></textarea>
                    </div>

                    <div v-if="scoreFormMsg" class="alert alert-danger py-2 fs-7 mt-3 mb-0">
                        {{ scoreFormMsg }}
                    </div>
                </div>

                <div class="modal-footer">
                    <button class="btn btn-light" @click="closeQuickGrade">Batal</button>
                    <button class="btn btn-primary" :disabled="savingScore" @click="submitScore(gradingRow.user.id, false)">
                        <span v-if="savingScore" class="spinner-border spinner-border-sm me-2"></span>
                        Simpan Nilai
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ══ MODAL DETAIL & REKAP LENGKAP (DENGAN TAB) ══ -->
    <div v-if="selectedUser" class="modal fade show d-block" tabindex="-1" style="background: rgba(0, 0, 0, 0.5)">
        <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title fw-bold mb-0">{{ selectedUser.name }}</h5>
                        <div class="text-muted fs-8">
                            <template v-if="detail">
                                {{ detail.user.nim_nis || '-' }} · {{ detail.user.asal_instansi || detail.user.email }} ·
                            </template>
                            Rekap s.d. {{ formatDate(selectedDate) }}
                        </div>
                    </div>
                    <button class="btn btn-sm btn-icon btn-light" @click="closeDetail">✕</button>
                </div>

                <div class="modal-body">
                    <div v-if="detailLoading" class="text-center py-10">
                        <div class="spinner-border text-primary"></div>
                    </div>

                    <template v-else-if="detail">
                        <!-- Peringatan kalau periode magang belum diatur -->
                        <div v-if="!detail.has_period" class="alert alert-warning fs-7 mb-5">
                            Periode magang siswa ini belum diatur, sehingga <b>nilai sistem tidak dapat dihitung</b>.
                            Atur dulu tanggal mulai & selesai magangnya di menu <b>Periode Magang</b>.
                        </div>

                        <template v-else>
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 text-muted fs-8 mb-4">
                                <span>
                                    Periode magang: <b>{{ formatDate(detail.period.start) }}</b> — <b>{{ formatDate(detail.period.end) }}</b>
                                    (hari ke-{{ detail.score_breakdown.elapsed_days }} dari {{ detail.score_breakdown.total_days }})
                                </span>
                                <span>
                                    {{ detail.score_breakdown.total_tasks_in_period }} tugas dalam periode · bobot {{ detail.score_breakdown.weight_per_task }} poin/tugas
                                </span>
                            </div>

                            <!-- Breakdown Nilai Sistem -->
                            <div class="row g-3 mb-5">
                                <div class="col-6 col-md-3">
                                    <div class="bg-light rounded p-3 text-center">
                                        <div class="text-muted fs-8 fw-semibold mb-1">BASE (WAKTU)</div>
                                        <div class="fw-bold fs-4 text-gray-800">{{ detail.score_breakdown.base_score }}</div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div
                                        class="rounded p-3 text-center"
                                        :class="detail.score_breakdown.task_deduction > 0 ? 'bg-light-danger' : 'bg-light'"
                                    >
                                        <div class="text-muted fs-8 fw-semibold mb-1">POTONGAN TUGAS</div>
                                        <div class="fw-bold fs-4">-{{ detail.score_breakdown.task_deduction }}</div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div
                                        class="rounded p-3 text-center"
                                        :class="
                                            detail.score_breakdown.late_deduction + detail.score_breakdown.early_deduction > 0
                                                ? 'bg-light-danger'
                                                : 'bg-light'
                                        "
                                    >
                                        <div class="text-muted fs-8 fw-semibold mb-1">POTONGAN TELAT / CEPAT</div>
                                        <div class="fw-bold fs-4">
                                            -{{ detail.score_breakdown.late_deduction + detail.score_breakdown.early_deduction }}
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="rounded p-3 text-center" :class="scoreBgClass(detail.system_score)">
                                        <div class="text-muted fs-8 fw-semibold mb-1">NILAI SISTEM</div>
                                        <div class="fw-bold fs-4">{{ detail.system_score }}</div>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <!-- Navigasi Tab Detail -->
                        <ul class="nav nav-tabs nav-line-tabs mb-5 fs-7 fw-semibold">
                            <li class="nav-item">
                                <button
                                    type="button"
                                    class="nav-link"
                                    :class="{ active: detailTab === 'summary' }"
                                    @click="detailTab = 'summary'"
                                >
                                    Ringkasan & Nilai Akhir
                                </button>
                            </li>
                            <li class="nav-item">
                                <button
                                    type="button"
                                    class="nav-link"
                                    :class="{ active: detailTab === 'tasks' }"
                                    @click="detailTab = 'tasks'"
                                >
                                    Daftar Tugas ({{ detail.task_summary.completed }}/{{ detail.task_summary.total_assigned }})
                                </button>
                            </li>
                            <li v-if="detail.has_period" class="nav-item">
                                <button
                                    type="button"
                                    class="nav-link"
                                    :class="{ active: detailTab === 'history' }"
                                    @click="detailTab = 'history'"
                                >
                                    Riwayat Harian ({{ detail.daily_history?.length ?? 0 }})
                                </button>
                            </li>
                        </ul>

                        <!-- TAB 1: Ringkasan Kehadiran, Izin & Input Nilai Akhir -->
                        <div v-show="detailTab === 'summary'">
                            <div v-if="detail.has_period" class="row g-4 mb-5">
                                <div class="col-md-6">
                                    <div class="border rounded p-4 h-100">
                                        <div class="fw-bold fs-6 mb-3">Kehadiran & Kedisiplinan</div>
                                        <table class="table table-sm table-row-dashed align-middle fs-7 mb-0">
                                            <tbody>
                                                <tr>
                                                    <td class="text-muted">Total Hadir</td>
                                                    <td class="text-end fw-bold">{{ detail.attendance_summary.present_days }} hari</td>
                                                </tr>
                                                <tr>
                                                    <td class="text-muted">Terlambat Masuk</td>
                                                    <td class="text-end fw-bold">
                                                        {{ detail.attendance_summary.late_count }}x
                                                        <span v-if="detail.attendance_summary.total_late_minutes > 0" class="text-danger fs-8">
                                                            ({{ detail.attendance_summary.total_late_minutes }} menit)
                                                        </span>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="text-muted">Pulang Lebih Awal</td>
                                                    <td class="text-end fw-bold">
                                                        {{ detail.attendance_summary.early_leave_count }}x
                                                        <span v-if="detail.attendance_summary.total_early_minutes > 0" class="text-danger fs-8">
                                                            ({{ detail.attendance_summary.total_early_minutes }} menit)
                                                        </span>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="border rounded p-4 h-100">
                                        <div class="fw-bold fs-6 mb-3">Rekap Izin & Ketidakhadiran</div>
                                        <table class="table table-sm table-row-dashed align-middle fs-7 mb-0">
                                            <tbody>
                                                <tr>
                                                    <td class="text-muted">Izin Sakit (Disetujui)</td>
                                                    <td class="text-end fw-bold">{{ detail.leave_summary.sakit }} hari</td>
                                                </tr>
                                                <tr>
                                                    <td class="text-muted">Izin Acara Keluarga (Disetujui)</td>
                                                    <td class="text-end fw-bold">{{ detail.leave_summary.acara_keluarga }} hari</td>
                                                </tr>
                                                <tr>
                                                    <td class="text-muted">Tanpa Keterangan (Info)</td>
                                                    <td class="text-end fw-bold">{{ detail.leave_summary.tanpa_keterangan }} hari</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <!-- Input nilai akhir manual (selalu ada, tidak tergantung periode) -->
                            <div class="border rounded p-4 bg-light-primary bg-opacity-25">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <div>
                                        <div class="fw-bold fs-6">Nilai Akhir (Keputusan Admin)</div>
                                        <div v-if="detail.assessment" class="text-muted fs-8">
                                            Terakhir diisi: {{ formatDateTime(detail.assessment.updated_at) }}
                                        </div>
                                    </div>
                                    <button
                                        v-if="detail.has_period && detail.system_score !== null"
                                        type="button"
                                        class="btn btn-sm btn-light-primary"
                                        @click="useSystemScore(detail.system_score)"
                                    >
                                        Pakai Nilai Sistem ({{ Math.round(detail.system_score) }})
                                    </button>
                                </div>

                                <div class="row g-3 align-items-end">
                                    <div class="col-md-3">
                                        <label class="form-label fs-8 fw-semibold">Nilai (0-100)</label>
                                        <input
                                            v-model.number="scoreForm.score"
                                            type="number"
                                            min="0"
                                            max="100"
                                            class="form-control form-control-sm"
                                        />
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fs-8 fw-semibold">Catatan (opsional)</label>
                                        <input
                                            v-model="scoreForm.note"
                                            type="text"
                                            class="form-control form-control-sm"
                                            placeholder="Alasan / catatan penilaian..."
                                        />
                                    </div>
                                    <div class="col-md-3">
                                        <button
                                            class="btn btn-sm btn-primary w-100"
                                            :disabled="savingScore"
                                            @click="submitScore(selectedUser.id, true)"
                                        >
                                            <span v-if="savingScore" class="spinner-border spinner-border-sm me-2"></span>
                                            Simpan Nilai
                                        </button>
                                    </div>
                                    <div v-if="scoreFormMsg" class="col-md-12">
                                        <div class="alert alert-danger py-2 fs-7 mb-0">{{ scoreFormMsg }}</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- TAB 2: Daftar Tugas -->
                        <div v-show="detailTab === 'tasks'">
                            <div v-if="!detail.task_list.length" class="text-center text-muted py-8 fs-7">
                                Belum ada tugas yang diberikan.
                            </div>
                            <div v-else class="table-responsive">
                                <table class="table table-sm table-row-dashed align-middle fs-7">
                                    <thead>
                                        <tr class="text-muted fw-bold text-uppercase fs-8">
                                            <th>Judul</th>
                                            <th>Diberikan</th>
                                            <th>Deadline</th>
                                            <th>Dikumpulkan</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="t in detail.task_list" :key="t.id">
                                            <td class="fw-semibold text-gray-800">{{ t.title }}</td>
                                            <td>{{ formatDate(t.given_at) }}</td>
                                            <td>{{ t.due_date ? formatDate(t.due_date) : '-' }}</td>
                                            <td>{{ t.submitted_at ? formatDateTime(t.submitted_at) : '-' }}</td>
                                            <td>
                                                <span class="badge" :class="taskStatusBadge[t.status] ?? 'badge-light-secondary'">
                                                    {{ taskStatusLabel[t.status] ?? t.status }}
                                                </span>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- TAB 3: Riwayat Harian -->
                        <div v-show="detailTab === 'history' && detail.has_period">
                            <div v-if="!detail.daily_history?.length" class="text-center text-muted py-8 fs-7">
                                Belum ada riwayat harian pada rentang periode ini.
                            </div>
                            <div v-else class="table-responsive" style="max-height: 360px; overflow-y: auto">
                                <table class="table table-sm table-row-dashed align-middle fs-7">
                                    <thead>
                                        <tr class="text-muted fw-bold text-uppercase fs-8">
                                            <th>Tanggal</th>
                                            <th>Masuk</th>
                                            <th>Pulang</th>
                                            <th>Tugas Jatuh Tempo</th>
                                            <th class="text-center">Nilai Kumulatif</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="h in detail.daily_history" :key="h.date">
                                            <td>{{ formatDate(h.date) }}</td>
                                            <td>
                                                <span v-if="h.check_in_time">
                                                    {{ h.check_in_time }}
                                                    <span v-if="h.is_late" class="badge badge-light-danger fs-8 ms-1">
                                                        telat {{ h.late_minutes }}m
                                                    </span>
                                                </span>
                                                <span v-else class="text-muted">-</span>
                                            </td>
                                            <td>
                                                <span v-if="h.check_out_time">
                                                    {{ h.check_out_time }}
                                                    <span v-if="h.is_early_leave" class="badge badge-light-warning fs-8 ms-1">
                                                        cepat {{ h.early_minutes }}m
                                                    </span>
                                                </span>
                                                <span v-else class="text-muted">-</span>
                                            </td>
                                            <td>
                                                <div v-if="h.tasks_due?.length" class="d-flex flex-wrap gap-1">
                                                    <span
                                                        v-for="(td, idx) in h.tasks_due"
                                                        :key="idx"
                                                        class="badge fs-8"
                                                        :class="taskStatusBadge[td.status] ?? 'badge-light-secondary'"
                                                    >
                                                        {{ td.title }}
                                                    </span>
                                                </div>
                                                <span v-else class="text-muted">-</span>
                                            </td>
                                            <td class="text-center fw-bold">{{ h.cumulative_score }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </template>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-light" @click="closeDetail">Tutup</button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import axios from '@/libs/axios'
import { toast } from 'vue3-toastify'

interface LeaveSummary {
    sakit: number
    acara_keluarga: number
    tanpa_keterangan: number
}

interface AttendanceSummary {
    present_days: number
    late_count: number
    early_leave_count: number
    total_late_minutes: number
    total_early_minutes: number
}

interface ScoreBreakdown {
    total_days: number
    elapsed_days: number
    base_score: number
    total_tasks_in_period: number
    weight_per_task: number
    task_deduction: number
    late_deduction: number
    early_deduction: number
}

interface InternRow {
    user: {
        id: number
        name: string
        email: string
        photo?: string | null
        nim_nis?: string | null
        asal_instansi?: string | null
    }
    period: { start: string; end: string } | null
    has_period: boolean
    attendance: {
        check_in_time: string | null
        check_out_time: string | null
        is_late: boolean
        late_minutes: number
        is_early_leave: boolean
        early_minutes: number
    }
    attendance_summary: AttendanceSummary
    task_summary: { total_assigned: number; completed: number; overdue_incomplete: number }
    leave_summary: LeaveSummary
    system_score: number | null
    score_breakdown: ScoreBreakdown | null
    assessment: { score: number; note: string | null; updated_at: string } | null
}

const interns = ref<InternRow[]>([])
const loading = ref(false)
const selectedDate = ref('')
const searchQuery = ref('')
const statusFilter = ref<'all' | 'graded' | 'ungraded' | 'no_period'>('all')
const sortBy = ref<'name_asc' | 'ungraded_first' | 'system_desc' | 'system_asc'>('name_asc')

const gradingRow = ref<InternRow | null>(null)
const selectedUser = ref<{ id: number; name: string } | null>(null)
const detail = ref<any>(null)
const detailLoading = ref(false)
const detailTab = ref<'summary' | 'tasks' | 'history'>('summary')

const scoreForm = ref({
    score: 0,
    note: '',
})
const scoreFormMsg = ref('')
const savingScore = ref(false)

const taskStatusLabel: Record<string, string> = {
    belum: 'Belum Dikerjakan',
    sedang: 'Sedang Dikerjakan',
    submitted: 'Menunggu Review',
    revisi: 'Perlu Revisi',
    selesai: 'Selesai',
    ditolak: 'Ditolak',
}

const taskStatusBadge: Record<string, string> = {
    belum: 'badge-light-warning',
    sedang: 'badge-light-primary',
    submitted: 'badge-light-info',
    revisi: 'badge-light-danger',
    selesai: 'badge-light-success',
    ditolak: 'badge-light-danger',
}

const summaryStats = computed(() => {
    const total = interns.value.length
    const gradedRows = interns.value.filter((r) => r.assessment !== null)
    const graded = gradedRows.length
    const ungraded = total - graded

    const systemScores = interns.value
        .filter((r) => r.has_period && r.system_score !== null)
        .map((r) => Number(r.system_score))
    const avgSystem = systemScores.length
        ? Math.round((systemScores.reduce((a, b) => a + b, 0) / systemScores.length) * 10) / 10
        : null

    const finalScores = gradedRows.map((r) => Number(r.assessment!.score))
    const avgFinal = finalScores.length
        ? Math.round((finalScores.reduce((a, b) => a + b, 0) / finalScores.length) * 10) / 10
        : null

    return { total, graded, ungraded, avgSystem, avgFinal }
})

const filteredInterns = computed(() => {
    const q = searchQuery.value.toLowerCase()

    const list = interns.value.filter((row) => {
        if (statusFilter.value === 'graded' && !row.assessment) return false
        if (statusFilter.value === 'ungraded' && row.assessment) return false
        if (statusFilter.value === 'no_period' && row.has_period) return false

        if (!q) return true

        return (
            row.user.name?.toLowerCase().includes(q) ||
            row.user.email?.toLowerCase().includes(q) ||
            (row.user.nim_nis ?? '').toLowerCase().includes(q) ||
            (row.user.asal_instansi ?? '').toLowerCase().includes(q)
        )
    })

    return [...list].sort((a, b) => {
        if (sortBy.value === 'ungraded_first') {
            const aGraded = a.assessment ? 1 : 0
            const bGraded = b.assessment ? 1 : 0
            if (aGraded !== bGraded) return aGraded - bGraded
            return a.user.name.localeCompare(b.user.name, 'id')
        }
        if (sortBy.value === 'system_desc') {
            return (b.system_score ?? -1) - (a.system_score ?? -1)
        }
        if (sortBy.value === 'system_asc') {
            return (a.system_score ?? 999) - (b.system_score ?? 999)
        }
        return a.user.name.localeCompare(b.user.name, 'id')
    })
})

function toDateInput(d: Date) {
    const year = d.getFullYear()
    const month = String(d.getMonth() + 1).padStart(2, '0')
    const day = String(d.getDate()).padStart(2, '0')
    return `${year}-${month}-${day}`
}

function setToday() {
    selectedDate.value = toDateInput(new Date())
    loadInterns()
}

function photoUrl(photo?: string | null) {
    if (!photo) return null
    if (photo.startsWith('http://') || photo.startsWith('https://') || photo.startsWith('/')) {
        return photo
    }
    return `/storage/${photo}`
}

function totalApprovedLeave(leave: LeaveSummary) {
    return (leave?.sakit ?? 0) + (leave?.acara_keluarga ?? 0)
}

function taskProgressPercent(summary: { total_assigned: number; completed: number }) {
    if (!summary.total_assigned) return 0
    return Math.min(100, Math.round((summary.completed / summary.total_assigned) * 100))
}

function formatDate(dateStr: string) {
    if (!dateStr) return '-'
    return new Date(dateStr).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
}

function formatShortDate(dateStr: string) {
    if (!dateStr) return '-'
    return new Date(dateStr).toLocaleDateString('id-ID', { day: '2-digit', month: 'short' })
}

function formatDateTime(dateStr: string) {
    if (!dateStr) return '-'
    return new Date(dateStr).toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    })
}

function scoreBadgeClass(score: number | null) {
    if (score === null || score === undefined) return 'badge-light-secondary'
    if (score >= 85) return 'badge-light-success'
    if (score >= 70) return 'badge-light-warning'
    return 'badge-light-danger'
}

function scoreBgClass(score: number | null) {
    if (score === null || score === undefined) return 'bg-light'
    if (score >= 85) return 'bg-light-success'
    if (score >= 70) return 'bg-light-warning'
    return 'bg-light-danger'
}

function useSystemScore(systemScore: number) {
    scoreForm.value.score = Math.min(100, Math.max(0, Math.round(systemScore)))
}

async function loadInterns() {
    loading.value = true
    try {
        const res = await axios.get('/admin/assessments', { params: { date: selectedDate.value } })
        interns.value = res.data?.data ?? []
    } catch (e) {
        console.error('Gagal memuat rekap penilaian:', e)
        toast.error('Gagal memuat data rekap penilaian')
    } finally {
        loading.value = false
    }
}

function openQuickGrade(row: InternRow) {
    gradingRow.value = row
    scoreFormMsg.value = ''
    scoreForm.value = {
        score: row.assessment?.score ?? (row.system_score !== null ? Math.round(row.system_score) : 0),
        note: row.assessment?.note ?? '',
    }
}

function closeQuickGrade() {
    gradingRow.value = null
    scoreFormMsg.value = ''
}

async function openDetail(user: { id: number; name: string }) {
    selectedUser.value = user
    detail.value = null
    detailTab.value = 'summary'
    scoreFormMsg.value = ''
    await loadDetail()
}

async function loadDetail() {
    if (!selectedUser.value) return
    detailLoading.value = true
    try {
        const res = await axios.get(`/admin/assessments/${selectedUser.value.id}`, { params: { date: selectedDate.value } })
        detail.value = res.data?.data ?? null
        scoreForm.value = {
            score: detail.value?.assessment?.score ?? (detail.value?.system_score !== null ? Math.round(detail.value.system_score) : 0),
            note: detail.value?.assessment?.note ?? '',
        }
    } catch (e) {
        console.error('Gagal memuat detail penilaian:', e)
        toast.error('Gagal memuat detail penilaian siswa ini')
    } finally {
        detailLoading.value = false
    }
}

function closeDetail() {
    selectedUser.value = null
    detail.value = null
    scoreFormMsg.value = ''
}

async function submitScore(userId: number, fromDetailModal: boolean) {
    if (scoreForm.value.score < 0 || scoreForm.value.score > 100 || Number.isNaN(scoreForm.value.score)) {
        scoreFormMsg.value = 'Nilai harus di antara 0 - 100'
        return
    }

    savingScore.value = true
    scoreFormMsg.value = ''
    try {
        await axios.post(`/admin/assessments/${userId}/score`, {
            score: Math.round(scoreForm.value.score),
            note: scoreForm.value.note,
        })
        toast.success('Nilai akhir berhasil disimpan')

        if (fromDetailModal) {
            await loadDetail()
        } else {
            closeQuickGrade()
        }
        await loadInterns()
    } catch (e: any) {
        scoreFormMsg.value = e.response?.data?.message ?? 'Gagal menyimpan nilai akhir'
    } finally {
        savingScore.value = false
    }
}

function escapeCsv(val: unknown) {
    const str = String(val ?? '')
    return `"${str.replace(/"/g, '""')}"`
}

function exportCsv() {
    const headers = [
        'Nama',
        'NIS',
        'Asal Instansi',
        'Email',
        'Periode Mulai',
        'Periode Selesai',
        'Hadir (Hari)',
        'Telat (x)',
        'Pulang Cepat (x)',
        'Izin Sakit (Hari)',
        'Izin Acara Keluarga (Hari)',
        'Tanpa Keterangan (Hari)',
        'Tugas Selesai',
        'Total Tugas',
        'Tugas Lewat Deadline',
        'Nilai Sistem',
        'Nilai Akhir',
        'Catatan Admin',
    ]

    const rows = filteredInterns.value.map((r) => [
        r.user.name,
        r.user.nim_nis ?? '',
        r.user.asal_instansi ?? '',
        r.user.email,
        r.period?.start ?? '',
        r.period?.end ?? '',
        r.attendance_summary?.present_days ?? 0,
        r.attendance_summary?.late_count ?? 0,
        r.attendance_summary?.early_leave_count ?? 0,
        r.leave_summary?.sakit ?? 0,
        r.leave_summary?.acara_keluarga ?? 0,
        r.leave_summary?.tanpa_keterangan ?? 0,
        r.task_summary.completed,
        r.task_summary.total_assigned,
        r.task_summary.overdue_incomplete,
        r.system_score ?? '',
        r.assessment?.score ?? '',
        r.assessment?.note ?? '',
    ])

    const csv = [headers, ...rows].map((line) => line.map(escapeCsv).join(',')).join('\n')
    const blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' })
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = `rekap-penilaian-magang-${selectedDate.value || 'all'}.csv`
    link.click()
    URL.revokeObjectURL(url)
}

onMounted(() => {
    setToday()
})
</script>
