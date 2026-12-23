<script setup lang="ts">
import { block, unblock } from "@/libs/utils";
import { onMounted, ref, watch } from "vue";
import * as Yup from "yup";
import axios from "@/libs/axios";
import { toast } from "vue3-toastify";
import type { Statistic } from "@/types";

const props = defineProps({
    selected: {
        type: Object as () => Statistic | null,
        default: null,
    },
});

const emit = defineEmits(["close", "refresh"]);

const statistic = ref<Statistic>({
    icon: "",
    statistic: "",
    label: "",
    urutan: 0,
    is_active: true,
} as Statistic);

const formRef = ref();

const formSchema = Yup.object().shape({
    icon: Yup.string().nullable(),

    statistic: Yup.string().required(
        "Nilai statistik harus diisi"
    ),

    label: Yup.string().required(
        "Label harus diisi"
    ),

    urutan: Yup.number()
        .typeError("Urutan harus berupa angka")
        .required("Urutan harus diisi"),
});

/*
 * Titik ribuan otomatis saat mengetik:
 *   9000000   -> 9.000.000
 *   Rp 500000 -> Rp 500.000
 *
 * Yang tidak diubah: angka < 1000 ("10+"), desimal ("4.5x", "1,5 Jt"),
 * pola lain ("24/7"), dan angka 4 digit 1900-2100 yang dianggap tahun
 * ("2015"). Untuk 2 ribu sebagai jumlah, ketik "2.000".
 */
function formatStatisticInput(next: string, prev: string): string {
    const deleting = next.length < prev.length;

    return next.replace(/\d[\d.]*/g, (token) => {
        const m = token.match(/^(\d[\d.]*?)(\.*)$/);
        if (!m) return token;

        const core = m[1];
        const tail = m[2];
        const parts = core.split(".");
        const hasDots = parts.length > 1;
        let digits = core;

        if (hasDots) {
            const rest = parts.slice(1);

            // mengetik: setiap kelompok setelah titik berisi >= 3 digit
            const insertCase = rest.every((p) => p.length >= 3);

            // menghapus (backspace) dari angka yang sudah bertitik
            const deleteCase =
                deleting &&
                rest.slice(0, -1).every((p) => p.length === 3) &&
                rest[rest.length - 1].length === 2;

            if (!insertCase && !deleteCase) return token;

            digits = parts.join("");
        } else if (digits.length < 4) {
            return token;
        }

        if (digits.startsWith("0")) return token;

        const n = Number(digits);
        if (!hasDots && digits.length === 4 && n >= 1900 && n <= 2100) {
            return token; // tahun
        }

        return digits.replace(/\B(?=(\d{3})+(?!\d))/g, ".") + tail;
    });
}

watch(
    () => statistic.value.statistic,
    (next, prev) => {
        const current = String(next ?? "");
        const formatted = formatStatisticInput(current, String(prev ?? ""));

        if (formatted !== current) {
            statistic.value.statistic = formatted;
        }
    }
);

function fillFromSelected() {
    if (!props.selected) return;

    statistic.value = {
        ...props.selected,
    };
}

function resetForm() {
    statistic.value = {
        icon: "",
        statistic: "",
        label: "",
        urutan: 0,
        is_active: true,
    } as Statistic;
}

function submit() {
    const payload = {
        icon: statistic.value.icon ?? "",
        statistic: statistic.value.statistic ?? "",
        label: statistic.value.label ?? "",
        urutan: Number(statistic.value.urutan),
        is_active: !!statistic.value.is_active,
    };

    block(document.getElementById("form-statistic"));

    axios({
        method: props.selected ? "put" : "post",

        // CREATE:
        // POST /api/master/statistics
        //
        // EDIT:
        // PUT /api/master/statistics/{id}
        url: props.selected
            ? `/master/statistics/${props.selected.id}`
            : "/master/statistics",

        data: payload,
    })
        .then(() => {
            toast.success(
                props.selected
                    ? "Statistik berhasil diperbarui"
                    : "Statistik berhasil ditambahkan"
            );

            formRef.value?.resetForm();

            emit("close");
            emit("refresh");
        })
        .catch((err: any) => {
            if (err.response?.data?.errors) {
                formRef.value?.setErrors(
                    err.response.data.errors
                );
            }

            toast.error(
                err.response?.data?.message ??
                    "Gagal menyimpan statistik"
            );
        })
        .finally(() => {
            unblock(
                document.getElementById("form-statistic")
            );
        });
}

onMounted(() => {
    if (props.selected) {
        fillFromSelected();
    } else {
        resetForm();
    }
});

watch(
    () => props.selected,
    () => {
        if (props.selected) {
            fillFromSelected();
        } else {
            resetForm();
        }
    }
);
</script>

<template>
    <VForm
        class="form card mb-10"
        @submit="submit"
        :validation-schema="formSchema"
        id="form-statistic"
        ref="formRef"
    >
        <div class="card-header align-items-center">
            <h2 class="mb-0">
                {{ selected ? "Edit" : "Tambah" }} Statistik
            </h2>

            <button
                type="button"
                class="btn btn-sm btn-light-danger ms-auto"
                @click="emit('close')"
            >
                Batal

                <i class="la la-times-circle p-0"></i>
            </button>
        </div>

        <div class="card-body">
            <div class="row">
                <!-- ICON -->
                <div class="col-md-4">
                    <div class="fv-row mb-7">
                        <label class="form-label fw-bold fs-6">
                            Icon (Font Awesome)
                        </label>

                        <Field
                            class="form-control form-control-lg form-control-solid"
                            type="text"
                            name="icon"
                            autocomplete="off"
                            v-model="statistic.icon"
                            placeholder="cth: briefcase, users, calendar"
                        />

                        <div class="form-text">
                            Nama ikon Font Awesome tanpa prefix
                            "fa-", cth: "briefcase"
                        </div>

                        <div
                            class="fv-plugins-message-container"
                        >
                            <div class="fv-help-block">
                                <ErrorMessage name="icon" />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- NILAI STATISTIK -->
                <div class="col-md-4">
                    <div class="fv-row mb-7">
                        <label
                            class="form-label fw-bold fs-6 required"
                        >
                            Nilai Statistik
                        </label>

                        <Field
                            class="form-control form-control-lg form-control-solid"
                            type="text"
                            name="statistic"
                            autocomplete="off"
                            v-model="statistic.statistic"
                            placeholder="cth: 10+ atau 9000000"
                        />

                        <div class="form-text">
                            Angka 1000 ke atas otomatis diberi titik
                            (9000000 menjadi 9.000.000). Tahun seperti
                            2015 tidak diubah.
                        </div>

                        <div
                            class="fv-plugins-message-container"
                        >
                            <div class="fv-help-block">
                                <ErrorMessage name="statistic" />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- LABEL -->
                <div class="col-md-4">
                    <div class="fv-row mb-7">
                        <label
                            class="form-label fw-bold fs-6 required"
                        >
                            Label
                        </label>

                        <Field
                            class="form-control form-control-lg form-control-solid"
                            type="text"
                            name="label"
                            autocomplete="off"
                            v-model="statistic.label"
                            placeholder="cth: Proyek Selesai"
                        />

                        <div
                            class="fv-plugins-message-container"
                        >
                            <div class="fv-help-block">
                                <ErrorMessage name="label" />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- URUTAN -->
                <div class="col-md-3">
                    <div class="fv-row mb-7">
                        <label
                            class="form-label fw-bold fs-6 required"
                        >
                            Urutan
                        </label>

                        <Field
                            class="form-control form-control-lg form-control-solid"
                            type="number"
                            name="urutan"
                            autocomplete="off"
                            v-model="statistic.urutan"
                            placeholder="0"
                        />

                        <div
                            class="fv-plugins-message-container"
                        >
                            <div class="fv-help-block">
                                <ErrorMessage name="urutan" />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- STATUS -->
                <div class="col-md-3">
                    <div class="fv-row mb-7">
                        <label
                            class="form-label fw-bold fs-6 d-block"
                        >
                            Aktif?
                        </label>

                        <div
                            class="form-check form-check-solid form-switch"
                        >
                            <Field
                                class="form-check-input w-45px h-30px"
                                type="checkbox"
                                name="is_active"
                                :value="true"
                                v-model="statistic.is_active"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-footer d-flex">
            <button
                type="submit"
                class="btn btn-primary btn-sm ms-auto"
            >
                Simpan
            </button>
        </div>
    </VForm>
</template>