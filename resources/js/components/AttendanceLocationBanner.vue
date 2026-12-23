<template>
    <div class="w-100 mb-4 text-start">
        <div v-if="checking" class="alert alert-info d-flex align-items-center py-3 mb-0 fs-7">
            <span class="spinner-border spinner-border-sm me-3 flex-shrink-0"></span>
            <span>Mendeteksi lokasi GPS perangkat...</span>
        </div>

        <div
            v-else-if="locationError"
            class="alert alert-danger d-flex flex-wrap align-items-center justify-content-between gap-2 py-3 mb-0 fs-7"
        >
            <span>{{ locationError }}</span>
            <button type="button" class="btn btn-sm btn-light-danger" @click="$emit('refresh')">
                Perbarui Lokasi
            </button>
        </div>

        <div
            v-else-if="isWithinRadius"
            class="alert alert-success d-flex flex-wrap align-items-center justify-content-between gap-2 py-3 mb-0 fs-7"
        >
            <span>
                Lokasi valid — jarak sekitar <strong>{{ distanceMeters }} meter</strong> dari titik absen
                (maks. {{ maxRadiusMeters }} meter).
            </span>
            <button type="button" class="btn btn-sm btn-light-success" @click="$emit('refresh')">
                Perbarui Lokasi
            </button>
        </div>

        <div
            v-else-if="distanceMeters !== null"
            class="alert alert-danger d-flex flex-wrap align-items-center justify-content-between gap-2 py-3 mb-0 fs-7"
        >
            <span>
                Di luar area absensi — jarak sekitar <strong>{{ distanceMeters }} meter</strong>
                (maksimal {{ maxRadiusMeters }} meter). Tidak dapat melakukan absen.
            </span>
            <button type="button" class="btn btn-sm btn-light-danger" @click="$emit('refresh')">
                Perbarui Lokasi
            </button>
        </div>

        <div
            v-else
            class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 py-3 mb-0 fs-7"
        >
            <span>Lokasi GPS belum terdeteksi.</span>
            <button type="button" class="btn btn-sm btn-light-warning" @click="$emit('refresh')">
                Deteksi Lokasi
            </button>
        </div>
    </div>
</template>

<script setup lang="ts">
defineProps<{
    checking: boolean
    locationError: string
    distanceMeters: number | null
    maxRadiusMeters: number
    isWithinRadius: boolean
}>()

defineEmits<{
    (e: 'refresh'): void
}>()
</script>
