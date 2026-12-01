<script setup>
import { ref, computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import KonveksiLayout from '@/Layouts/KonveksiLayout.vue';
import JobDetailModal from '@/Components/JobDetailModal.vue';
import {
    Shirt,
    Eye,
    PenLine,
    X,
    Check
} from 'lucide-vue-next';

const props = defineProps({
    jobs: {
        type: Array,
        default: () => [],
    },
    currentStatus: {
        type: String,
        default: 'semua',
    },
});

// Modals State
const selectedDetailJob = ref(null);
const selectedUpdateJob = ref(null);

// Form 3 Tahap Khusus Konveksi: Jahit (33%), Obras (33%), Packing (33% -> 100%)
const updateForm = useForm({
    konveksi_jahit: 'belum_dimulai',
    konveksi_obras: 'belum_dimulai',
    konveksi_packing: 'belum_dimulai',
    notes: '',
});

const computedKonveksiPercent = computed(() => {
    let done = 0;
    if (updateForm.konveksi_jahit === 'selesai') done++;
    if (updateForm.konveksi_obras === 'selesai') done++;
    if (updateForm.konveksi_packing === 'selesai') done++;
    if (done === 1) return 33;
    if (done === 2) return 67;
    if (done === 3) return 100;
    return 0;
});

// Toggle ringkas sekali klik untuk 3 tahap konveksi (Jahit -> Obras -> Packing)
const toggleKonveksiStage = (stageKey) => {
    if (stageKey === 'jahit') {
        const next = updateForm.konveksi_jahit === 'selesai' ? 'belum_dimulai' : 'selesai';
        updateForm.konveksi_jahit = next;
        if (next !== 'selesai') {
            updateForm.konveksi_obras = 'belum_dimulai';
            updateForm.konveksi_packing = 'belum_dimulai';
        }
    } else if (stageKey === 'obras') {
        const next = updateForm.konveksi_obras === 'selesai' ? 'belum_dimulai' : 'selesai';
        updateForm.konveksi_obras = next;
        if (next === 'selesai') {
            updateForm.konveksi_jahit = 'selesai';
        } else {
            updateForm.konveksi_packing = 'belum_dimulai';
        }
    } else if (stageKey === 'packing') {
        const next = updateForm.konveksi_packing === 'selesai' ? 'belum_dimulai' : 'selesai';
        updateForm.konveksi_packing = next;
        if (next === 'selesai') {
            updateForm.konveksi_jahit = 'selesai';
            updateForm.konveksi_obras = 'selesai';
        }
    }
};

const openDetailModal = (job) => {
    selectedDetailJob.value = job;
};

const closeDetailModal = () => {
    selectedDetailJob.value = null;
};

const openUpdateModal = (job) => {
    selectedUpdateJob.value = job;
    updateForm.konveksi_jahit = job.konveksi_jahit || 'belum_dimulai';
    updateForm.konveksi_obras = job.konveksi_obras || 'belum_dimulai';
    updateForm.konveksi_packing = job.konveksi_packing || 'belum_dimulai';
    updateForm.notes = '';
};

const closeUpdateModal = () => {
    if (updateForm.processing) return;
    selectedUpdateJob.value = null;
    updateForm.reset();
};

const submitStatusUpdate = () => {
    if (!selectedUpdateJob.value) return;

    updateForm.post(`/konveksi/pekerjaan/${selectedUpdateJob.value.id}/status`, {
        preserveScroll: true,
        onSuccess: () => {
            selectedUpdateJob.value = null;
        },
    });
};

const getBadgeStyle = (status) => {
    if (status.includes('Rework')) {
        return {
            container: 'bg-amber-100 text-amber-900 border border-amber-300',
            dot: 'bg-amber-600',
        };
    }
    if (status.includes('Produksi') || status.includes('Jahit') || status.includes('Obras') || status.includes('Packing')) {
        return {
            container: 'bg-[#E0F2FE] text-[#0369A1]',
            dot: 'bg-[#0284C7]',
        };
    }
    if (status.includes('QC')) {
        return {
            container: 'bg-amber-50 text-amber-800',
            dot: 'bg-amber-500',
        };
    }
    return {
        container: 'bg-emerald-50 text-emerald-700',
        dot: 'bg-emerald-600',
    };
};
</script>

<template>
    <Head title="Pekerjaan Saya - Admin Konveksi" />

    <KonveksiLayout title="Pekerjaan Saya">
        <!-- Page Header -->
        <div class="mb-7">
            <!-- Eyebrow Tag -->
            <div class="text-[11px] font-bold tracking-wider text-[#7A1228] uppercase">
                PRODUKSI
            </div>

            <!-- Main Heading -->
            <h1 class="text-3xl font-extrabold text-[#1F2937] tracking-tight mt-1">
                Pekerjaan saya
            </h1>
        </div>

        <!-- 2-Columns Grid of Job Cards -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
            <div
                v-for="job in jobs"
                :key="job.id"
                class="rounded-2xl p-6 border shadow-xs transition-all flex flex-col justify-between"
                :class="job.is_rework ? 'bg-amber-50 border-amber-300' : 'bg-white border-[#F0E6E8] hover:border-[#E8D4D8]'"
            >
                <div>
                    <!-- Header Section: Shirt Icon + Order Code + Status Badge -->
                    <div class="flex items-start justify-between gap-4">
                        <div class="flex items-center gap-3.5 min-w-0">
                            <!-- Shirt Icon in Soft Pink Rounded Box -->
                            <div class="w-12 h-12 rounded-xl bg-[#FDF1F3] text-[#7A1228] flex items-center justify-center shrink-0">
                                <Shirt class="w-6 h-6" />
                            </div>

                            <!-- Order Number and Product Details -->
                            <div class="min-w-0">
                                <h3 class="text-base font-bold text-[#1F2937] tracking-tight leading-tight">
                                    {{ job.order_number }}
                                </h3>
                                <div class="text-xs text-[#8E7E84] mt-1 truncate">
                                    {{ job.item_name }} · {{ job.sku }}
                                </div>
                            </div>
                        </div>

                        <!-- Status Badge Pill with Dot -->
                        <div
                            :class="[
                                'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold shrink-0',
                                getBadgeStyle(job.status).container
                            ]"
                        >
                            <span :class="['w-1.5 h-1.5 rounded-full', getBadgeStyle(job.status).dot]"></span>
                            <span>{{ job.status }}</span>
                        </div>
                    </div>

                    <!-- 3-Column Metadata Row (Jumlah | Target | Konveksi) -->
                    <div class="bg-[#FAF6F7]/60 rounded-xl p-3.5 my-5 grid grid-cols-3 gap-2 border border-[#F3ECEE]/50">
                        <!-- Column 1: Jumlah -->
                        <div>
                            <span class="text-[11px] font-medium text-[#8E7E84] block">
                                {{ job.rework_qty > 0 ? 'Rework' : 'Jumlah' }}
                            </span>
                            <span class="text-sm font-bold block mt-0.5" :class="job.rework_qty > 0 ? 'text-rose-700' : 'text-[#1F2937]'">
                                {{ job.rework_qty > 0 ? `${job.rework_qty} pcs` : `${job.quantity} pcs` }}
                            </span>
                            <span v-if="job.rework_qty > 0" class="text-[10px] text-[#8E7E84] block">
                                {{ job.passed_qty }}/{{ job.quantity }} lulus
                            </span>
                        </div>

                        <!-- Column 2: Target -->
                        <div>
                            <span class="text-[11px] font-medium text-[#8E7E84] block">
                                Target
                            </span>
                            <span class="text-sm font-bold text-[#1F2937] block mt-0.5">
                                {{ job.target_date }}
                            </span>
                        </div>

                        <!-- Column 3: Konveksi -->
                        <div class="min-w-0">
                            <span class="text-[11px] font-medium text-[#8E7E84] block">
                                Konveksi
                            </span>
                            <span class="text-sm font-bold text-[#1F2937] block mt-0.5 truncate" :title="job.konveksi_name">
                                {{ job.konveksi_name }}
                            </span>
                        </div>
                    </div>

                    <!-- Progress Section -->
                    <div class="space-y-2 mb-2">
                        <div class="flex items-center justify-between text-xs">
                            <span class="text-[#5A4B50] font-medium">
                                Progres keseluruhan
                            </span>
                            <span class="font-bold text-[#1F2937]">
                                {{ job.progress_percentage }}%
                            </span>
                        </div>

                        <!-- Progress Bar with Maroon Wine Fill -->
                        <div class="h-2 bg-[#EFE8EA] rounded-full overflow-hidden">
                            <div
                                class="h-full bg-[#7A1228] rounded-full transition-all duration-500"
                                :style="{ width: `${job.progress_percentage}%` }"
                            ></div>
                        </div>
                    </div>
                </div>

                <!-- Bottom Action Buttons: Detail & Perbarui Status -->
                <div class="flex items-center justify-end gap-3 mt-6 pt-2">
                    <!-- Detail Button -->
                    <button
                        type="button"
                        @click="openDetailModal(job)"
                        class="px-4 py-2 rounded-xl border border-[#D9CDD0] bg-white text-xs font-bold text-[#3A2227] hover:bg-[#FDF1F3] hover:border-[#7A1228] hover:text-[#7A1228] transition-colors flex items-center gap-1.5 shadow-2xs"
                    >
                        <Eye class="w-4 h-4 text-[#5A4B50]" />
                        <span>Detail</span>
                    </button>

                    <!-- Perbarui Status Button -->
                    <button
                        type="button"
                        @click="openUpdateModal(job)"
                        class="px-4 py-2 rounded-xl bg-[#7A1228] text-white text-xs font-bold hover:bg-[#600D1E] transition-colors flex items-center gap-1.5 shadow-xs"
                    >
                        <PenLine class="w-4 h-4 text-white" />
                        <span>Perbarui status</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Detail Modal Component matching exact 3-tabs design -->
        <JobDetailModal
            :show="!!selectedDetailJob"
            :job="selectedDetailJob"
            @close="selectedDetailJob = null"
        />

        <!-- Perbarui Status Modal -->
        <div
            v-if="selectedUpdateJob"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 backdrop-blur-xs p-4"
        >
            <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-[#F0E6E8] animate-in fade-in zoom-in-95">
                <!-- Modal Header -->
                <div class="flex items-center justify-between pb-4 border-b border-[#F0E6E8]">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-xl bg-[#FDF1F3] text-[#7A1228] flex items-center justify-center shrink-0">
                            <PenLine class="w-5 h-5" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-[#1F2937]">
                                Perbarui Status Pekerjaan
                            </h3>
                            <p class="text-[11px] text-[#8E7E84]">
                                {{ selectedUpdateJob.order_number }} · {{ selectedUpdateJob.item_name }}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="closeUpdateModal"
                        class="p-1 rounded-lg text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition-colors"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <!-- Modal Form: 3 Tahap Konveksi (Jahit 33%, Obras 33%, Packing 33% -> 100%) -->
                <form @submit.prevent="submitStatusUpdate" class="py-4 space-y-4">
                    <!-- Ringkasan Progres Konveksi -->
                    <div class="bg-[#FAF6F7] rounded-xl p-3.5 border border-[#F0E6E8]">
                        <div class="flex items-center justify-between text-xs font-semibold mb-1.5">
                            <span class="text-gray-700">Progres Konveksi</span>
                            <span class="text-[#7A1228] font-extrabold text-sm">{{ computedKonveksiPercent }}%</span>
                        </div>
                        <div class="h-2 bg-[#EFE8EA] rounded-full overflow-hidden">
                            <div
                                class="h-full bg-[#7A1228] rounded-full transition-all duration-300"
                                :style="{ width: `${computedKonveksiPercent}%` }"
                            ></div>
                        </div>
                    </div>

                    <!-- Checklist Ringkas 3 Tahap Konveksi (Sekali Klik, Tanpa Dropdown) -->
                    <div class="space-y-2">
                        <button
                            v-for="stg in [
                                { key: 'jahit', num: 1, label: 'Jahit', done: updateForm.konveksi_jahit === 'selesai', est: selectedUpdateJob.jahit_estimate },
                                { key: 'obras', num: 2, label: 'Obras', done: updateForm.konveksi_obras === 'selesai', est: selectedUpdateJob.obras_estimate },
                                { key: 'packing', num: 3, label: 'Packing', done: updateForm.konveksi_packing === 'selesai', est: selectedUpdateJob.packing_estimate }
                            ]"
                            :key="stg.key"
                            type="button"
                            @click="toggleKonveksiStage(stg.key)"
                            class="w-full px-4 py-3 rounded-xl border transition-all flex items-center justify-between gap-3 cursor-pointer text-left"
                            :class="
                                stg.done
                                    ? 'bg-emerald-50/70 border-emerald-300 text-emerald-900'
                                    : 'bg-white border-gray-200 text-gray-700 hover:border-[#7A1228]/40 hover:bg-[#FDF1F3]/30'
                            "
                        >
                            <div class="flex items-center gap-3">
                                <span
                                    class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold shrink-0 transition-colors"
                                    :class="stg.done ? 'bg-emerald-600 text-white' : 'bg-gray-100 text-gray-500'"
                                >
                                    <Check v-if="stg.done" class="w-3.5 h-3.5 stroke-[3]" />
                                    <span v-else>{{ stg.num }}</span>
                                </span>
                                <span class="text-xs font-bold">{{ stg.label }}</span>
                            </div>

                            <div class="flex items-center gap-2.5">
                                <span v-if="stg.est && stg.est !== 'Belum dijadwalkan'" class="text-[11px] text-slate-400">
                                    {{ stg.est }}
                                </span>
                                <span
                                    class="px-2.5 py-0.5 rounded-full text-[10px] font-bold"
                                    :class="stg.done ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500'"
                                >
                                    {{ stg.done ? 'Selesai' : 'Belum' }}
                                </span>
                            </div>
                        </button>
                    </div>

                    <!-- Catatan Pembaruan -->
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                            Catatan
                        </label>
                        <textarea
                            v-model="updateForm.notes"
                            rows="2"
                            placeholder="Catatan progres..."
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 text-xs focus:outline-none focus:border-[#7A1228] focus:ring-1 focus:ring-[#7A1228]"
                        ></textarea>
                    </div>

                    <!-- Form Actions -->
                    <div class="pt-3 border-t border-gray-100 flex items-center justify-end gap-2.5">
                        <button
                            type="button"
                            @click="closeUpdateModal"
                            class="px-4 py-2 rounded-xl border border-gray-200 text-xs font-semibold text-gray-700 hover:bg-gray-50 transition-colors"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="updateForm.processing"
                            class="px-4 py-2 rounded-xl bg-[#7A1228] text-white text-xs font-bold hover:bg-[#600D1E] transition-colors disabled:opacity-60 shadow-xs"
                        >
                            {{ updateForm.processing ? 'Menyimpan...' : 'Simpan Pembaruan' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </KonveksiLayout>
</template>
