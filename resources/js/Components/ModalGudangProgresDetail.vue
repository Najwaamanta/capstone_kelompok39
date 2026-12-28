<script setup>
import { ref, computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import {
    X,
    CheckCircle2,
    Check,
    AlertTriangle,
    AlertCircle,
    CalendarClock
} from 'lucide-vue-next';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    order: {
        type: Object,
        default: null,
    },
    konveksis: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['close']);

const activeTab = ref('jadwal'); // 'ringkasan', 'jadwal', 'riwayat'

const getLocalToday = () => {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
};

const todayDate = ref(getLocalToday());

// Modal Pop-up Negosiasi Tanggal oleh Admin Gudang
const showNegotiateModal = ref(false);
const negotiateForm = useForm({
    estimasi_usulan: '',
    catatan: '',
});

const isNegotiateDatePast = computed(() => {
    return Boolean(negotiateForm.estimasi_usulan) && negotiateForm.estimasi_usulan < todayDate.value;
});

watch(
    () => negotiateForm.estimasi_usulan,
    (val) => {
        if (val && val >= todayDate.value && negotiateForm.errors.estimasi_usulan) {
            negotiateForm.clearErrors('estimasi_usulan');
        }
    }
);

// Form Penjadwalan 3 Tahap Khusus Konveksi: Jahit, Obras, Packing
const scheduleForm = useForm({
    stages: [
        { tahap: 'jahit', mulai: '', estimasi_selesai: '', status_tahap: 'belum_dimulai' },
        { tahap: 'obras', mulai: '', estimasi_selesai: '', status_tahap: 'belum_dimulai' },
        { tahap: 'packing', mulai: '', estimasi_selesai: '', status_tahap: 'belum_dimulai' },
    ],
});

const stageInfo = [
    { key: 'jahit', number: 1, name: 'Jahit' },
    { key: 'obras', number: 2, name: 'Obras' },
    { key: 'packing', number: 3, name: 'Packing' },
];

// Batas tanggal target untuk progres konveksi (maksimal tanggal tahap konveksi)
const konveksiDeadline = computed(() => {
    if (!props.order) return '';
    if (props.order.konveksi_deadline) return String(props.order.konveksi_deadline).split('T')[0];
    const konvStage = props.order.stages?.find((s) => s.tahap === 'konveksi');
    const raw = konvStage?.estimasi_selesai || props.order.estimasi_gudang || props.order.target_selesai || '';
    return raw ? String(raw).split('T')[0] : '';
});

const konveksiStartMin = computed(() => {
    if (!props.order) return '';
    if (props.order.konveksi_start_min) return String(props.order.konveksi_start_min).split('T')[0];
    const konvStage = props.order.stages?.find((s) => s.tahap === 'konveksi');
    return konvStage?.mulai ? String(konvStage.mulai).split('T')[0] : '';
});

// Inisialisasi data form saat order berubah
watch(
    () => props.order,
    (newOrder) => {
        if (!newOrder) return;
        activeTab.value = 'jadwal';

        const stageKeys = ['jahit', 'obras', 'packing'];
        scheduleForm.stages = stageKeys.map((key) => {
            const found = newOrder.stages?.find((s) => s.tahap === key);
            const fallbackStatus = newOrder[`konveksi_${key}`] || 'belum_dimulai';
            return {
                tahap: key,
                mulai: found?.mulai ? String(found.mulai).substring(0, 10) : '',
                estimasi_selesai: found?.estimasi_selesai ? String(found.estimasi_selesai).substring(0, 10) : '',
                status_tahap: found?.status_tahap || fallbackStatus,
            };
        });
    },
    { immediate: true }
);

const openNegotiateModal = () => {
    todayDate.value = getLocalToday();
    const rawDate = props.order?.estimasi_gudang || props.order?.target_selesai || '';
    negotiateForm.estimasi_usulan = rawDate ? String(rawDate).substring(0, 10) : '';
    negotiateForm.catatan = '';
    negotiateForm.clearErrors();
    showNegotiateModal.value = true;
};

const handleNegotiateSubmit = () => {
    if (!props.order) return;
    todayDate.value = getLocalToday();
    if (!negotiateForm.estimasi_usulan) {
        negotiateForm.setError('estimasi_usulan', 'Tanggal usulan wajib diisi.');
        return;
    }
    if (negotiateForm.estimasi_usulan < todayDate.value) {
        negotiateForm.setError('estimasi_usulan', 'Tanggal usulan tidak boleh berupa tanggal lampau.');
        return;
    }
    negotiateForm.clearErrors('estimasi_usulan');
    negotiateForm.post(`/gudang/orders/${props.order.id}/negotiate`, {
        preserveScroll: true,
        onSuccess: () => {
            showNegotiateModal.value = false;
            emit('close');
        },
    });
};

const formatDate = (dateStr) => {
    if (!dateStr) return '-';
    const clean = String(dateStr).split('T')[0];
    try {
        const d = new Date(clean + 'T00:00:00');
        return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
    } catch {
        return clean;
    }
};

// Validasi tanggal sekuensial & batas target progres konveksi
const dateErrors = computed(() => {
    const errs = [];
    const titles = { jahit: 'Jahit', obras: 'Obras', packing: 'Packing' };
    const deadline = konveksiDeadline.value;

    for (let i = 0; i < scheduleForm.stages.length; i++) {
        const st = scheduleForm.stages[i];
        const name = titles[st.tahap];
        if (st.mulai && st.estimasi_selesai && st.estimasi_selesai < st.mulai) {
            errs.push({ stageIndex: i, message: `Estimasi selesai ${name} tidak boleh lebih awal dari tanggal mulai.` });
        }
        if (deadline && st.mulai && st.mulai > deadline) {
            errs.push({ stageIndex: i, message: `Tanggal mulai ${name} tidak boleh melebihi target konveksi (${deadline}).` });
        }
        if (deadline && st.estimasi_selesai && st.estimasi_selesai > deadline) {
            errs.push({ stageIndex: i, message: `Estimasi selesai ${name} tidak boleh melebihi target konveksi (${deadline}).` });
        }
    }

    for (let i = 1; i < scheduleForm.stages.length; i++) {
        const prev = scheduleForm.stages[i - 1];
        const curr = scheduleForm.stages[i];
        if (prev.estimasi_selesai && curr.mulai && curr.mulai < prev.estimasi_selesai) {
            errs.push({
                stageIndex: i,
                message: `Tanggal mulai ${titles[curr.tahap]} tidak boleh mendahului selesai ${titles[prev.tahap]} (${prev.estimasi_selesai}).`,
            });
        }
    }

    return errs;
});

const getMinStartDate = (index) => {
    const today = todayDate.value;
    const baseMin = konveksiStartMin.value && konveksiStartMin.value > today ? konveksiStartMin.value : today;
    if (index === 0) return baseMin;
    const prevEnd = scheduleForm.stages[index - 1]?.estimasi_selesai || '';
    return prevEnd && prevEnd > baseMin ? prevEnd : baseMin;
};

const canSaveSchedule = computed(() => {
    if (!props.order) return false;
    if (props.order.status === 'dibatalkan') return false;
    return dateErrors.value.length === 0;
});

const handleSaveSchedule = () => {
    if (!props.order || !canSaveSchedule.value) return;
    scheduleForm.post(`/gudang/progres-konveksi/${props.order.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            emit('close');
        },
    });
};

const getStatusBadge = (status) => {
    switch (status) {
        case 'menunggu_persetujuan':
            return { label: 'Menunggu Persetujuan', bg: 'bg-purple-50', text: 'text-purple-700', border: 'border-purple-200/60' };
        case 'negosiasi':
            return { label: 'Negosiasi', bg: 'bg-amber-50', text: 'text-amber-700', border: 'border-amber-200/60' };
        case 'dalam_produksi':
            return { label: 'Produksi Konveksi', bg: 'bg-blue-50', text: 'text-blue-700', border: 'border-blue-200/60' };
        case 'qc_gudang':
            return { label: 'Menunggu QC', bg: 'bg-sky-50', text: 'text-sky-700', border: 'border-sky-200/60' };
        case 'selesai':
            return { label: 'Selesai', bg: 'bg-emerald-50', text: 'text-emerald-700', border: 'border-emerald-200/60' };
        case 'dibatalkan':
            return { label: 'Cancel', bg: 'bg-rose-50', text: 'text-rose-700', border: 'border-rose-200/60' };
        default:
            return { label: status, bg: 'bg-slate-50', text: 'text-slate-700', border: 'border-slate-200/60' };
    }
};
</script>

<template>
    <div
        v-if="show && order"
        class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-black/40 backdrop-blur-xs overflow-hidden"
        @click.self="emit('close')"
    >
        <div class="bg-white rounded-3xl border border-slate-100 shadow-2xl w-full max-w-3xl max-h-[92vh] flex flex-col overflow-hidden p-6 sm:p-7">
            <!-- Header Modal -->
            <div class="flex items-start justify-between pb-3 shrink-0">
                <div>
                    <h2 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                        {{ order.id_pesanan }}
                    </h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        {{ order.nama_customer }} &bull; {{ order.kode_seri }} &bull; {{ order.jumlah }} pcs
                    </p>
                    <div class="mt-2 flex items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-semibold bg-sky-50 text-sky-700 border border-sky-100">
                            <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span>
                            <span>{{ order.is_rework ? `Rework (${order.qc_ditolak} pcs)` : getStatusBadge(order.status).label }}</span>
                        </span>
                        <span v-if="konveksiDeadline" class="text-[11px] text-slate-500 font-medium">
                            Target konveksi: <strong class="text-slate-800">{{ formatDate(konveksiDeadline) }}</strong>
                        </span>
                    </div>
                </div>

                <button
                    type="button"
                    @click="emit('close')"
                    class="p-2 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition cursor-pointer"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <!-- Tab Navigasi -->
            <div class="flex items-center gap-6 border-b border-slate-100 mt-2 shrink-0">
                <button
                    type="button"
                    @click="activeTab = 'ringkasan'"
                    class="pb-2.5 text-xs font-bold transition border-b-2 cursor-pointer"
                    :class="activeTab === 'ringkasan' ? 'border-[#7A1228] text-slate-900' : 'border-transparent text-slate-400 hover:text-slate-700'"
                >
                    Ringkasan
                </button>
                <button
                    type="button"
                    @click="activeTab = 'jadwal'"
                    class="pb-2.5 text-xs font-bold transition border-b-2 cursor-pointer"
                    :class="activeTab === 'jadwal' ? 'border-[#7A1228] text-slate-900' : 'border-transparent text-slate-400 hover:text-slate-700'"
                >
                    Jadwal & progres konveksi
                </button>
                <button
                    type="button"
                    @click="activeTab = 'riwayat'"
                    class="pb-2.5 text-xs font-bold transition border-b-2 cursor-pointer"
                    :class="activeTab === 'riwayat' ? 'border-[#7A1228] text-slate-900' : 'border-transparent text-slate-400 hover:text-slate-700'"
                >
                    Riwayat
                </button>
            </div>

            <!-- Modal Body (Scrollable) -->
            <div class="overflow-y-auto flex-1 py-4 space-y-5 pr-1">
                <!-- TAB 1: RINGKASAN -->
                <div v-if="activeTab === 'ringkasan'" class="space-y-4">
                    <div class="bg-slate-50 rounded-2xl p-4 border border-slate-100 space-y-3">
                        <div class="grid grid-cols-2 gap-4 text-xs">
                            <div>
                                <span class="text-slate-400 text-[11px] block">Customer</span>
                                <span class="font-bold text-slate-800">{{ order.nama_customer }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 text-[11px] block">Model & Seri</span>
                                <span class="font-bold text-slate-800">{{ order.kode_seri }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 text-[11px] block">Jumlah Total</span>
                                <span class="font-bold text-slate-800">{{ order.jumlah }} pcs</span>
                            </div>
                            <div>
                                <span class="text-slate-400 text-[11px] block">Target Selesai</span>
                                <span class="font-bold text-slate-800">{{ order.formatted_target || formatDate(order.target_selesai) }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB 2: JADWAL & PROGRES KONVEKSI (3 Tahap: Jahit, Obras, Packing) -->
                <div v-if="activeTab === 'jadwal'" class="space-y-4">
                    <!-- Banner Rework -->
                    <div
                        v-if="order.is_rework"
                        class="rounded-2xl p-3.5 border bg-amber-50 border-amber-300 text-amber-900 flex items-start gap-3 text-xs"
                    >
                        <AlertTriangle class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                        <div class="space-y-0.5">
                            <p class="font-bold">Rework Diperlukan: {{ order.qc_ditolak }} pcs</p>
                            <p class="text-[11px] text-amber-800">
                                {{ order.qc_lulus || 0 }} / {{ order.jumlah }} pcs lulus QC
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-bold text-slate-900">
                            Jadwal progres konveksi
                        </h3>
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-semibold bg-sky-50 text-sky-700 border border-sky-100">
                            <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span>
                            <span>{{ getStatusBadge(order.status).label }}</span>
                        </span>
                    </div>

                    <!-- 3 Kartu Tahap Konveksi: Jahit, Obras, Packing -->
                    <div class="space-y-3">
                        <div
                            v-for="(info, index) in stageInfo"
                            :key="info.key"
                            class="p-4 rounded-2xl border border-slate-200/90 bg-white space-y-2 shadow-2xs"
                        >
                            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-[160px]">
                                    <div class="w-7 h-7 rounded-full bg-[#FDF2F4] text-[#7A1228] font-bold text-xs flex items-center justify-center shrink-0">
                                        {{ info.number }}
                                    </div>
                                    <div class="text-xs font-bold text-slate-900">
                                        {{ info.name }}
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 flex-1 max-w-xl">
                                    <div>
                                        <label class="text-[10px] text-slate-400 uppercase font-bold block mb-1">MULAI</label>
                                        <input
                                            v-model="scheduleForm.stages[index].mulai"
                                            type="date"
                                            :min="getMinStartDate(index) || undefined"
                                            :max="konveksiDeadline || undefined"
                                            class="w-full px-2.5 py-1.5 text-xs text-slate-800 bg-white border border-slate-200 rounded-lg focus:border-[#7A1228] outline-none"
                                        />
                                    </div>
                                    <div>
                                        <label class="text-[10px] text-slate-400 uppercase font-bold block mb-1">ESTIMASI SELESAI</label>
                                        <input
                                            v-model="scheduleForm.stages[index].estimasi_selesai"
                                            type="date"
                                            :min="scheduleForm.stages[index].mulai || getMinStartDate(index) || undefined"
                                            :max="konveksiDeadline || undefined"
                                            class="w-full px-2.5 py-1.5 text-xs text-slate-800 bg-white border border-slate-200 rounded-lg focus:border-[#7A1228] outline-none"
                                        />
                                    </div>
                                    <div>
                                        <label class="text-[10px] text-slate-400 uppercase font-bold block mb-1">STATUS TAHAP</label>
                                        <select
                                            v-model="scheduleForm.stages[index].status_tahap"
                                            class="w-full px-2.5 py-1.5 text-xs text-slate-800 bg-white border border-slate-200 rounded-lg focus:border-[#7A1228] outline-none cursor-pointer"
                                        >
                                            <option value="belum_dimulai">Belum Dimulai</option>
                                            <option value="sedang_dikerjakan">Sedang Dikerjakan</option>
                                            <option value="selesai">Selesai</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div
                                v-if="dateErrors.some(e => e.stageIndex === index)"
                                class="text-rose-600 text-[11px] font-semibold flex items-center gap-1.5"
                            >
                                <AlertCircle class="w-3.5 h-3.5" />
                                <span>{{ dateErrors.find(e => e.stageIndex === index)?.message }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Tombol Simpan Jadwal Konveksi -->
                    <div class="flex justify-end pt-1">
                        <button
                            type="button"
                            @click="handleSaveSchedule"
                            :disabled="!canSaveSchedule || scheduleForm.processing"
                            class="px-5 py-2.5 rounded-xl bg-[#7A1228] hover:bg-[#600e1f] text-white text-xs font-bold transition flex items-center gap-2 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed shadow-xs"
                        >
                            <Check class="w-4 h-4 stroke-[2.5]" />
                            <span>{{ scheduleForm.processing ? 'Menyimpan...' : 'Simpan jadwal konveksi' }}</span>
                        </button>
                    </div>
                </div>

                <!-- TAB 3: RIWAYAT -->
                <div v-if="activeTab === 'riwayat'" class="space-y-3">
                    <div v-if="!order.histories || order.histories.length === 0" class="text-center py-8 text-xs text-slate-400">
                        Belum ada riwayat aktivitas tercatat.
                    </div>
                    <div v-for="h in order.histories" :key="h.id" class="p-3 bg-slate-50 rounded-xl border border-slate-100 flex items-start gap-3 text-xs">
                        <div class="w-2 h-2 rounded-full bg-[#7A1228] mt-1.5 shrink-0"></div>
                        <div class="flex-1">
                            <div class="font-bold text-slate-800">{{ h.aksi }}</div>
                            <div class="text-slate-500 mt-0.5">{{ h.deskripsi }}</div>
                            <div class="text-[10px] text-slate-400 mt-1">{{ h.created_at ? h.created_at.substring(0, 10) : '' }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer Modal -->
            <div class="pt-4 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3 shrink-0">
                <button
                    type="button"
                    @click="openNegotiateModal"
                    class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition flex items-center gap-1.5 cursor-pointer shadow-2xs"
                >
                    <CalendarClock class="w-4 h-4 text-slate-600" />
                    <span>Negosiasi tanggal</span>
                </button>

                <button
                    type="button"
                    @click="handleSaveSchedule"
                    :disabled="!canSaveSchedule || scheduleForm.processing"
                    class="px-5 py-2.5 rounded-xl bg-[#7A1228] hover:bg-[#600e1f] text-white text-xs font-bold transition flex items-center gap-1.5 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed shadow-xs whitespace-nowrap"
                >
                    <CheckCircle2 class="w-4 h-4" />
                    <span>{{ scheduleForm.processing ? 'Memperbarui...' : 'Update pesanan' }}</span>
                </button>
            </div>
        </div>

        <!-- Pop-up Negosiasi Tanggal -->
        <div
            v-if="showNegotiateModal"
            class="fixed inset-0 z-60 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4"
        >
            <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-100">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <h3 class="text-sm font-bold text-slate-900">Negosiasi Tanggal Penyelesaian</h3>
                    <button
                        type="button"
                        @click="showNegotiateModal = false"
                        class="p-1 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-100 transition cursor-pointer"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <form @submit.prevent="handleNegotiateSubmit" class="space-y-4 mt-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">
                            Usulan Tanggal Selesai Gudang <span class="text-rose-500">*</span>
                        </label>
                        <input
                            v-model="negotiateForm.estimasi_usulan"
                            type="date"
                            :min="todayDate"
                            required
                            class="w-full px-3 py-2 text-xs rounded-xl border bg-white text-slate-800 outline-none"
                            :class="(isNegotiateDatePast || negotiateForm.errors.estimasi_usulan) ? 'border-rose-400 focus:border-rose-500' : 'border-slate-200 focus:border-[#7A1228]'"
                        />
                        <p v-if="isNegotiateDatePast || negotiateForm.errors.estimasi_usulan" class="text-[11px] font-medium text-rose-600 mt-1">
                            {{ negotiateForm.errors.estimasi_usulan || 'Tanggal usulan tidak boleh berupa tanggal lampau.' }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">
                            Alasan / Catatan Negosiasi <span class="text-rose-500">*</span>
                        </label>
                        <textarea
                            v-model="negotiateForm.catatan"
                            rows="3"
                            required
                            placeholder="Jelaskan alasan penyesuaian tanggal..."
                            class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-white text-slate-800 outline-none focus:border-[#7A1228]"
                        ></textarea>
                        <p v-if="negotiateForm.errors.catatan" class="text-[11px] font-medium text-rose-600 mt-1">
                            {{ negotiateForm.errors.catatan }}
                        </p>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="showNegotiateModal = false"
                            class="px-4 py-2 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl transition cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="negotiateForm.processing || isNegotiateDatePast"
                            class="px-5 py-2 text-xs font-bold text-white bg-[#7A1228] hover:bg-[#600e1f] rounded-xl transition shadow-xs disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                        >
                            {{ negotiateForm.processing ? 'Mengirim...' : 'Kirim Usulan Negosiasi' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
