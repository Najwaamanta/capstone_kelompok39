<script setup>
import { ref, computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import {
    X,
    Calendar,
    CheckCircle2,
    Check,
    AlertTriangle,
    Clock,
    Factory,
    MessageSquare,
    FileText,
    AlertCircle,
    CalendarClock,
    RefreshCw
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

const activeTab = ref('ringkasan'); // 'ringkasan', 'jadwal', 'riwayat'

// Form Persetujuan Pesanan & Penetapan Konveksi
const approveForm = useForm({
    konveksi_id: '',
});

// Helper tanggal lokal YYYY-MM-DD
const getLocalToday = () => {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
};

const toDateInputValue = (val) => {
    if (!val) return '';
    return String(val).slice(0, 10);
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

// Banner Negosiasi Aktif dari Admin Toko
const showNegotiationBanner = ref(false);
const respondMode = ref(null); // null | 'usul_balik'
const respondGudangForm = useForm({
    action: '',
    estimasi_usulan: '',
    catatan: '',
});

const isRespondDatePast = computed(() => {
    return respondMode.value === 'usul_balik' &&
        Boolean(respondGudangForm.estimasi_usulan) &&
        respondGudangForm.estimasi_usulan < todayDate.value;
});

watch(
    () => respondGudangForm.estimasi_usulan,
    (val) => {
        if (val && val >= todayDate.value && respondGudangForm.errors.estimasi_usulan) {
            respondGudangForm.clearErrors('estimasi_usulan');
        }
    }
);

// Negosiasi menunggu dari Admin Toko
const activeTokoNegotiation = computed(() => {
    if (!props.order) return null;
    let neg = props.order.active_negotiation;
    if (!neg && props.order.negotiations && Array.isArray(props.order.negotiations)) {
        neg = props.order.negotiations.find(n => n.status === 'menunggu');
    }
    if (!neg) return null;
    return neg.role_pengaju === 'admin_toko' && neg.status === 'menunggu' ? neg : null;
});

const hasTokoNegotiation = computed(() => !!activeTokoNegotiation.value);

// Form Penjadwalan 4 Tahap Produksi
const scheduleForm = useForm({
    konveksi_id: '',
    stages: [
        { tahap: 'pemotongan', mulai: '', estimasi_selesai: '', status_tahap: 'belum_dimulai', catatan: '' },
        { tahap: 'sablon', mulai: '', estimasi_selesai: '', status_tahap: 'belum_dimulai', catatan: '' },
        { tahap: 'konveksi', mulai: '', estimasi_selesai: '', status_tahap: 'belum_dimulai', catatan: '' },
        { tahap: 'qc_gudang', mulai: '', estimasi_selesai: '', status_tahap: 'belum_dimulai', catatan: '' },
    ],
});

// Draft persistence helper (menyimpan input sementara jika modal ditutup sebelum ACC/Simpan)
const hasDraftRestored = ref(false);
let isHydratingDraft = false;

const getDraftKey = (orderId) => `lilieflow_gudang_order_draft_${orderId}`;

const clearDraft = (orderId) => {
    if (!orderId) return;
    try {
        localStorage.removeItem(getDraftKey(orderId));
        hasDraftRestored.value = false;
    } catch {
        // ignore storage errors
    }
};

const saveDraft = () => {
    if (isHydratingDraft || !props.order?.id) return;
    try {
        const payload = {
            konveksi_id: approveForm.konveksi_id || scheduleForm.konveksi_id || '',
            stages: scheduleForm.stages.map((s) => ({ ...s })),
            saved_at: Date.now(),
        };
        localStorage.setItem(getDraftKey(props.order.id), JSON.stringify(payload));
    } catch {
        // ignore storage errors
    }
};

// Inisialisasi data form saat order berubah (pulihkan draft lokal jika ada)
watch(
    () => [props.order, props.show],
    ([newOrder, isShown]) => {
        if (!newOrder || !isShown) return;
        isHydratingDraft = true;
        hasDraftRestored.value = false;

        let draft = null;
        try {
            const raw = localStorage.getItem(getDraftKey(newOrder.id));
            if (raw) draft = JSON.parse(raw);
        } catch {
            draft = null;
        }

        const stageKeys = ['pemotongan', 'sablon', 'konveksi', 'qc_gudang'];
        const serverStages = stageKeys.map((key) => {
            const found = newOrder.stages?.find((s) => s.tahap === key);
            return {
                tahap: key,
                mulai: found?.mulai ? found.mulai.substring(0, 10) : '',
                estimasi_selesai: found?.estimasi_selesai ? found.estimasi_selesai.substring(0, 10) : '',
                status_tahap: found?.status_tahap || 'belum_dimulai',
                catatan: found?.catatan || '',
            };
        });

        if (draft && Array.isArray(draft.stages) && draft.stages.length === 4) {
            approveForm.konveksi_id = draft.konveksi_id || newOrder.konveksi_id || '';
            scheduleForm.konveksi_id = draft.konveksi_id || newOrder.konveksi_id || '';
            scheduleForm.stages = draft.stages.map((s, idx) => ({
                ...serverStages[idx],
                ...s,
            }));
            hasDraftRestored.value = true;
        } else {
            approveForm.konveksi_id = newOrder.konveksi_id || '';
            scheduleForm.konveksi_id = newOrder.konveksi_id || '';
            scheduleForm.stages = serverStages;
        }

        // Auto-buka banner negosiasi jika ada negosiasi menunggu dari Admin Toko
        if (newOrder.active_negotiation?.role_pengaju === 'admin_toko' &&
            newOrder.active_negotiation?.status === 'menunggu') {
            showNegotiationBanner.value = true;
        }

        setTimeout(() => {
            isHydratingDraft = false;
        }, 0);
    },
    { immediate: true }
);

// Simpan draft otomatis setiap kali konveksi atau jadwal diubah
watch(
    () => [scheduleForm.konveksi_id, approveForm.konveksi_id, scheduleForm.stages],
    () => {
        saveDraft();
    },
    { deep: true }
);

// Sinkronisasi dua arah pilihan konveksi
watch(() => scheduleForm.konveksi_id, (val) => {
    if (approveForm.konveksi_id !== (val || '')) {
        approveForm.konveksi_id = val || '';
    }
});
watch(() => approveForm.konveksi_id, (val) => {
    if (scheduleForm.konveksi_id !== (val || '')) {
        scheduleForm.konveksi_id = val || '';
    }
});

// Submit Setujui Pesanan
const handleApprove = () => {
    if (!props.order || !canApproveOrder.value) return;
    const orderId = props.order.id;
    approveForm.post(`/gudang/orders/${orderId}/approve`, {
        preserveScroll: true,
        onSuccess: () => {
            clearDraft(orderId);
            emit('close');
        },
    });
};

// Buka Modal Negosiasi
const openNegotiateModal = () => {
    todayDate.value = getLocalToday();
    negotiateForm.estimasi_usulan = toDateInputValue(props.order?.estimasi_gudang || props.order?.target_selesai);
    negotiateForm.catatan = '';
    negotiateForm.clearErrors();
    showNegotiateModal.value = true;
};

// Submit Negosiasi Tanggal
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

// Submit Usul Balik Gudang
const handleRespondUsulBalik = () => {
    if (!props.order || !activeTokoNegotiation.value) return;
    todayDate.value = getLocalToday();
    if (!respondGudangForm.estimasi_usulan) {
        respondGudangForm.setError('estimasi_usulan', 'Tanggal usulan balik wajib diisi.');
        return;
    }
    if (respondGudangForm.estimasi_usulan < todayDate.value) {
        respondGudangForm.setError('estimasi_usulan', 'Tanggal usulan tidak boleh berupa tanggal lampau.');
        return;
    }
    respondGudangForm.clearErrors('estimasi_usulan');
    respondGudangForm.action = 'usul_balik';
    respondGudangForm.post(`/gudang/orders/${props.order.id}/negotiations/${activeTokoNegotiation.value.id}/respond`, {
        preserveScroll: true,
        onSuccess: () => {
            respondMode.value = null;
            showNegotiationBanner.value = false;
            emit('close');
        },
    });
};

// 6 Tahapan untuk Stepper (Identik dengan Admin Toko)
const steps = [
    { key: 'pesanan', label: 'Pesanan' },
    { key: 'pemotongan', label: 'Pemotongan' },
    { key: 'sablon', label: 'Sablon' },
    { key: 'konveksi', label: 'Konveksi' },
    { key: 'qc_gudang', label: 'QC Gudang' },
    { key: 'selesai', label: 'Selesai' },
];

const currentStepIndex = computed(() => {
    if (!props.order) return 0;
    if (props.order.current_step_index !== undefined) {
        return props.order.current_step_index;
    }
    const map = {
        menunggu_persetujuan: 0,
        pemotongan: 1,
        sablon: 2,
        dalam_produksi: 3,
        qc_gudang: 4,
        selesai: 5,
        dibatalkan: -1,
    };
    return map[props.order.status] ?? 3;
});

// Metadata 4 Tahap Produksi
const stageInfo = [
    { key: 'pemotongan', number: 1, name: 'Pemotongan' },
    { key: 'sablon', number: 2, name: 'Sablon' },
    { key: 'konveksi', number: 3, name: 'Produksi Konveksi' },
    { key: 'qc_gudang', number: 4, name: 'QC Gudang' },
];

// Batas tanggal persetujuan / target selesai pesanan (YYYY-MM-DD)
const orderDeadline = computed(() => {
    const raw = props.order?.estimasi_gudang || props.order?.target_selesai || '';
    if (!raw) return '';
    return String(raw).split('T')[0];
});

// Validasi Tanggal Sekuensial, Internal, dan Batas Tanggal Persetujuan (Client-side)
const dateErrors = computed(() => {
    const errs = [];
    const stageTitles = {
        pemotongan: 'Pemotongan',
        sablon: 'Sablon',
        konveksi: 'Produksi Konveksi',
        qc_gudang: 'QC Gudang',
    };
    const deadline = orderDeadline.value;

    // 1. Internal check: estimasi_selesai >= mulai & tidak melewati batas tanggal persetujuan
    for (let i = 0; i < scheduleForm.stages.length; i++) {
        const st = scheduleForm.stages[i];
        if (st.mulai && st.estimasi_selesai && st.estimasi_selesai < st.mulai) {
            errs.push({
                stageIndex: i,
                message: `Estimasi selesai ${stageTitles[st.tahap]} tidak boleh lebih awal dari tanggal mulai.`
            });
        }
        if (deadline && st.mulai && st.mulai > deadline) {
            errs.push({
                stageIndex: i,
                message: `Tanggal mulai ${stageTitles[st.tahap]} tidak boleh melewati batas tanggal persetujuan (${deadline}).`
            });
        }
        if (deadline && st.estimasi_selesai && st.estimasi_selesai > deadline) {
            errs.push({
                stageIndex: i,
                message: `Tanggal selesai ${stageTitles[st.tahap]} tidak boleh melewati batas tanggal persetujuan (${deadline}).`
            });
        }
    }

    // 2. Sequential check: mulai tahap i tidak boleh mendahului estimasi_selesai tahap i-1
    for (let i = 1; i < scheduleForm.stages.length; i++) {
        const prev = scheduleForm.stages[i - 1];
        const curr = scheduleForm.stages[i];
        if (prev.estimasi_selesai && curr.mulai && curr.mulai < prev.estimasi_selesai) {
            errs.push({
                stageIndex: i,
                message: `Tanggal mulai ${stageTitles[curr.tahap]} (${curr.mulai}) tidak boleh mendahului tanggal selesainya ${stageTitles[prev.tahap]} (${prev.estimasi_selesai}).`
            });
        }
    }

    return errs;
});

// Cek stok kain dari backend (stock_check)
const stockInfo = computed(() => props.order?.stock_check || null);
const isStockSufficient = computed(() => {
    if (!stockInfo.value) return true;
    return stockInfo.value.is_sufficient === true;
});

// Flag lokal agar tombol "Setujui pesanan" langsung aktif setelah klik Simpan jadwal produksi
const justSavedSchedule = ref(false);
watch(() => props.order?.id, () => {
    justSavedSchedule.value = false;
});

// Cek apakah jadwal produksi dapat disimpan
const canSaveSchedule = computed(() => {
    if (!props.order) return false;
    if (props.order.status === 'dibatalkan') return false;
    if (props.order.status === 'negosiasi') return false;
    if (dateErrors.value.length > 0) return false;
    return true;
});

// Cek apakah jadwal produksi sudah pernah disimpan di database (memiliki tanggal estimasi selesai)
const isScheduleSaved = computed(() => {
    if (justSavedSchedule.value) return true;
    if (!props.order?.stages || props.order.stages.length === 0) return false;
    return props.order.stages.some(st => !!st.estimasi_selesai);
});

// Cek apakah pesanan sudah pernah disetujui (sudah masuk produksi / QC / selesai)
const isAlreadyApproved = computed(() => {
    if (!props.order) return false;
    return ['dalam_produksi', 'qc_gudang', 'selesai'].includes(props.order.status);
});

// Cek apakah ada perubahan tanggal atau status tahap dibandingkan data tersimpan di server
const hasOrderChanges = computed(() => {
    if (!props.order) return false;

    const stageKeys = ['pemotongan', 'sablon', 'konveksi', 'qc_gudang'];
    for (let i = 0; i < stageKeys.length; i++) {
        const key = stageKeys[i];
        const orig = props.order.stages?.find((s) => s.tahap === key);
        const curr = scheduleForm.stages[i];
        if (!curr) continue;

        const origMulai = orig?.mulai ? orig.mulai.substring(0, 10) : '';
        const origSelesai = orig?.estimasi_selesai ? orig.estimasi_selesai.substring(0, 10) : '';
        const origStatus = orig?.status_tahap || 'belum_dimulai';

        if ((curr.mulai || '') !== origMulai) return true;
        if ((curr.estimasi_selesai || '') !== origSelesai) return true;
        if ((curr.status_tahap || 'belum_dimulai') !== origStatus) return true;
    }

    return false;
});

// Cek apakah pesanan dapat di-update (untuk pesanan yang sudah disetujui)
const canUpdateApprovedOrder = computed(() => {
    if (!isAlreadyApproved.value) return false;
    if (!canSaveSchedule.value) return false;
    return hasOrderChanges.value;
});

// Cek apakah pesanan dapat disetujui (ACC): jadwal tersimpan & stok kain cukup (konveksi tunggal otomatis)
const canApproveOrder = computed(() => {
    if (!props.order) return false;
    if (props.order.status === 'dibatalkan') return false;
    if (props.order.status === 'negosiasi') return false;
    if (!isScheduleSaved.value) return false;
    if (!isStockSufficient.value) return false;
    return true;
});

const getMinStartDate = (index) => {
    const today = todayDate.value;
    if (index === 0) return today;
    const prevEnd = scheduleForm.stages[index - 1]?.estimasi_selesai || '';
    return prevEnd && prevEnd > today ? prevEnd : today;
};

// Submit Simpan Jadwal Produksi (langsung aktifkan tombol Setujui pesanan setelah tersimpan)
const handleSaveSchedule = () => {
    if (!props.order || !canSaveSchedule.value) return;
    const orderId = props.order.id;
    const hasDate = scheduleForm.stages.some(st => !!st.estimasi_selesai);
    scheduleForm.post(`/gudang/orders/${orderId}/schedule`, {
        preserveScroll: true,
        onSuccess: () => {
            clearDraft(orderId);
            if (hasDate) {
                justSavedSchedule.value = true;
            }
        },
    });
};

const formatDate = (dateStr) => {
    if (!dateStr) return 'Belum ditetapkan';
    try {
        const d = new Date(dateStr);
        return d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
    } catch {
        return dateStr;
    }
};

const formatTime = (timeStr) => {
    if (!timeStr) return '';
    try {
        const d = new Date(timeStr);
        const datePart = d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
        const timePart = d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }).replace(':', '.');
        return `${datePart} · ${timePart}`;
    } catch {
        return timeStr;
    }
};

const getRelativeTime = (timeStr) => {
    if (!timeStr) return 'baru saja';
    try {
        const diffMs = new Date() - new Date(timeStr);
        const diffMins = Math.floor(diffMs / 60000);
        if (diffMins < 1) return 'baru saja';
        if (diffMins < 60) return `${diffMins} menit lalu`;
        const diffHours = Math.floor(diffMins / 60);
        if (diffHours < 24) return `${diffHours} jam lalu`;
        const diffDays = Math.floor(diffHours / 24);
        return `${diffDays} hari lalu`;
    } catch {
        return 'baru saja';
    }
};

const getHistoryIcon = (actionType) => {
    if (!actionType) return Factory;
    const lower = actionType.toLowerCase();
    if (lower.includes('jadwal') || lower.includes('progres') || lower.includes('tahap') || lower.includes('status')) return Factory;
    if (lower.includes('negosiasi') || lower.includes('tanggal')) return MessageSquare;
    return FileText;
};

const getStatusBadge = (status) => {
    switch (status) {
        case 'dalam_produksi':
            return { label: 'Produksi Konveksi', bg: 'bg-sky-50 text-sky-700 border-sky-200/60', dot: 'bg-sky-500' };
        case 'negosiasi':
            return { label: 'Negosiasi', bg: 'bg-amber-50 text-amber-700 border-amber-200/60', dot: 'bg-amber-500' };
        case 'qc_gudang':
            return { label: 'QC Gudang', bg: 'bg-sky-50 text-sky-700 border-sky-200/60', dot: 'bg-sky-500' };
        case 'selesai':
            return { label: 'Selesai', bg: 'bg-emerald-50 text-emerald-700 border-emerald-200/60', dot: 'bg-emerald-500' };
        case 'dibatalkan':
            return { label: 'Cancel', bg: 'bg-rose-50 text-rose-500 border-rose-200/60', dot: 'bg-rose-400' };
        case 'menunggu_persetujuan':
        default:
            return { label: 'Menunggu Persetujuan', bg: 'bg-amber-50 text-amber-700 border-amber-200/60', dot: 'bg-amber-500' };
    }
};
</script>

<template>
    <div
        v-if="show && order"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4 overflow-hidden"
    >
        <div class="bg-white rounded-3xl max-w-4xl w-full p-6 md:p-8 shadow-2xl border border-gray-100 max-h-[90vh] flex flex-col transition-all">
            <!-- Modal Header (Fixed at top) -->
            <div class="flex items-start justify-between pb-4 border-b border-slate-100 shrink-0">
                <div>
                    <h2 class="text-2xl font-bold text-slate-900 tracking-tight">
                        {{ order.id_pesanan }}
                    </h2>
                    <p class="text-xs text-slate-400 mt-1">
                        {{ order.nama_customer }} · {{ order.kode_seri }} · {{ order.jumlah }} pcs
                    </p>
                    <div class="flex items-center gap-2.5 mt-2.5">
                        <span
                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border"
                            :class="getStatusBadge(order.status).bg"
                        >
                            <span class="w-1.5 h-1.5 rounded-full" :class="getStatusBadge(order.status).dot"></span>
                            {{ getStatusBadge(order.status).label }}
                        </span>
                        <span class="text-xs text-slate-400">
                            Terakhir diperbarui {{ getRelativeTime(order.updated_at) }}
                        </span>
                    </div>
                </div>

                <button
                    type="button"
                    @click="emit('close')"
                    class="p-2 border border-slate-200 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-50 transition cursor-pointer"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <!-- Tab Navigasi Garis Bawah Merah Marun (Fixed at top) -->
            <div class="flex items-center gap-6 border-b border-slate-100 mt-4 mb-4 text-sm shrink-0">
                <button
                    type="button"
                    @click="activeTab = 'ringkasan'"
                    class="pb-3 font-semibold transition border-b-2 cursor-pointer"
                    :class="activeTab === 'ringkasan' ? 'border-[#7A1228] text-[#7A1228] font-bold' : 'border-transparent text-slate-500 hover:text-slate-800'"
                >
                    Ringkasan
                </button>
                <button
                    type="button"
                    @click="activeTab = 'jadwal'"
                    class="pb-3 font-semibold transition border-b-2 cursor-pointer"
                    :class="activeTab === 'jadwal' ? 'border-[#7A1228] text-[#7A1228] font-bold' : 'border-transparent text-slate-500 hover:text-slate-800'"
                >
                    Jadwal & progres
                </button>
                <button
                    type="button"
                    @click="activeTab = 'riwayat'"
                    class="pb-3 font-semibold transition border-b-2 cursor-pointer"
                    :class="activeTab === 'riwayat' ? 'border-[#7A1228] text-[#7A1228] font-bold' : 'border-transparent text-slate-500 hover:text-slate-800'"
                >
                    Riwayat
                </button>
            </div>

            <!-- Konten Modal (Scrollable di dalam modal saja) -->
            <div class="flex-1 overflow-y-auto pr-2 space-y-6">
                <!-- ============================================== -->
                <!-- BANNER NEGOSIASI AKTIF DARI ADMIN TOKO         -->
                <!-- ============================================== -->
                <div v-if="hasTokoNegotiation && showNegotiationBanner" class="bg-amber-50 border border-amber-200 rounded-2xl p-4 space-y-3">
                    <!-- Header -->
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2 text-amber-800 font-bold text-xs">
                            <CalendarClock class="w-4 h-4 shrink-0" />
                            <span>Permintaan Perubahan Tanggal dari Admin Toko</span>
                        </div>
                        <button
                            type="button"
                            @click="showNegotiationBanner = false"
                            class="p-1 text-amber-600 hover:text-amber-900 rounded-lg hover:bg-amber-100/60 transition cursor-pointer"
                            title="Tutup banner"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <!-- Info usulan -->
                    <div class="text-xs text-amber-900 space-y-0.5">
                        <p>
                            Usulan tanggal baru:
                            <strong>{{ activeTokoNegotiation ? new Date(activeTokoNegotiation.estimasi_usulan).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }) : '' }}</strong>
                        </p>
                        <p v-if="activeTokoNegotiation?.catatan" class="italic text-amber-700">
                            "{{ activeTokoNegotiation.catatan }}"
                        </p>
                    </div>

                    <!-- Tombol aksi -->
                    <div v-if="!respondMode" class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            :disabled="respondGudangForm.processing"
                            @click="() => {
                                respondGudangForm.action = 'setuju';
                                respondGudangForm.post(`/gudang/orders/${order.id}/negotiations/${activeTokoNegotiation.id}/respond`, {
                                    preserveScroll: true,
                                    onSuccess: () => {
                                        showNegotiationBanner = false;
                                        activeTab = 'jadwal';
                                        emit('close');
                                    }
                                });
                            }"
                            class="px-4 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl flex items-center gap-1.5 cursor-pointer disabled:opacity-50 transition"
                        >
                            <CheckCircle2 class="w-3.5 h-3.5" />
                            {{ respondGudangForm.processing ? 'Memproses...' : 'Setujui Perubahan Tanggal' }}
                        </button>
                        <button
                            type="button"
                            @click="respondMode = 'usul_balik'"
                            class="px-4 py-2 text-xs font-bold text-amber-800 bg-amber-100 hover:bg-amber-200 rounded-xl flex items-center gap-1.5 cursor-pointer transition"
                        >
                            <RefreshCw class="w-3.5 h-3.5" />
                            Usul Balik
                        </button>
                    </div>

                    <!-- Form Usul Balik -->
                    <div v-if="respondMode === 'usul_balik'" class="space-y-2">
                        <div>
                            <label class="block text-[10px] font-bold text-amber-800 uppercase tracking-wider mb-1">
                                Tanggal Usulan Balik <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="respondGudangForm.estimasi_usulan"
                                type="date"
                                :min="todayDate"
                                required
                                class="w-full px-3 py-2 text-xs rounded-xl border bg-white text-slate-800 outline-hidden focus:ring-2"
                                :class="(isRespondDatePast || respondGudangForm.errors.estimasi_usulan) ? 'border-rose-400 focus:ring-rose-200 focus:border-rose-500' : 'border-amber-200 focus:ring-amber-300 focus:border-amber-400'"
                            />
                            <p v-if="isRespondDatePast || respondGudangForm.errors.estimasi_usulan" class="text-[11px] font-medium text-rose-600 mt-1">
                                {{ respondGudangForm.errors.estimasi_usulan || 'Tanggal usulan tidak boleh berupa tanggal lampau.' }}
                            </p>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-amber-800 uppercase tracking-wider mb-1">
                                Catatan <span class="text-rose-500">*</span>
                            </label>
                            <textarea
                                v-model="respondGudangForm.catatan"
                                rows="2"
                                required
                                placeholder="Jelaskan alasan usulan balik..."
                                class="w-full px-3 py-2 text-xs rounded-xl border border-amber-200 bg-white text-slate-800 outline-hidden focus:ring-2 focus:ring-amber-300 focus:border-amber-400"
                            ></textarea>
                            <p v-if="respondGudangForm.errors.catatan" class="text-[11px] font-medium text-rose-600 mt-1">
                                {{ respondGudangForm.errors.catatan }}
                            </p>
                        </div>
                        <div class="flex gap-2 pt-1">
                            <button
                                type="button"
                                @click="respondMode = null; respondGudangForm.clearErrors()"
                                class="px-3 py-1.5 text-xs text-amber-700 bg-white border border-amber-200 rounded-lg cursor-pointer hover:bg-amber-50 transition"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                :disabled="respondGudangForm.processing || isRespondDatePast"
                                @click="handleRespondUsulBalik"
                                class="px-4 py-1.5 text-xs font-bold text-white bg-amber-700 hover:bg-amber-800 rounded-lg cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed transition"
                            >
                                {{ respondGudangForm.processing ? 'Mengirim...' : 'Kirim Usulan Balik' }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Tombol re-open banner jika ditutup sementara -->
                <div v-if="hasTokoNegotiation && !showNegotiationBanner" class="flex">
                    <button
                        type="button"
                        @click="showNegotiationBanner = true"
                        class="px-3 py-1.5 text-[11px] font-semibold text-amber-700 bg-amber-50 border border-amber-200 rounded-xl hover:bg-amber-100 cursor-pointer transition flex items-center gap-1.5"
                    >
                        <CalendarClock class="w-3.5 h-3.5" />
                        Ada permintaan negosiasi dari Toko — Lihat
                    </button>
                </div>

                <!-- ============================================== -->
                <!-- TAB 1: RINGKASAN (Dibuat sama kaya Admin Toko)  -->
                <!-- ============================================== -->
                <div v-if="activeTab === 'ringkasan'" class="space-y-6">
                    <!-- 6 Grey Rounded Info Boxes (Identik dengan Admin Toko) -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3.5">
                        <div class="bg-[#FBF9F9] p-4 rounded-2xl border border-slate-100">
                            <span class="text-[11px] text-slate-400 block font-medium">Nama customer</span>
                            <span class="font-bold text-slate-900 text-sm mt-0.5 block">{{ order.nama_customer }}</span>
                        </div>

                        <div class="bg-[#FBF9F9] p-4 rounded-2xl border border-slate-100">
                            <span class="text-[11px] text-slate-400 block font-medium">Kode seri</span>
                            <span class="font-bold text-slate-900 text-sm mt-0.5 block">{{ order.kode_seri }}</span>
                        </div>

                        <div class="bg-[#FBF9F9] p-4 rounded-2xl border border-slate-100">
                            <span class="text-[11px] text-slate-400 block font-medium">Jumlah</span>
                            <span class="font-bold text-slate-900 text-sm mt-0.5 block">{{ order.jumlah }} pcs</span>
                        </div>

                        <div class="bg-[#FBF9F9] p-4 rounded-2xl border border-slate-100">
                            <span class="text-[11px] text-slate-400 block font-medium">Target penyelesaian</span>
                            <span class="font-bold text-slate-900 text-sm mt-0.5 block">{{ formatDate(order.target_selesai) }}</span>
                        </div>

                        <div class="bg-[#FBF9F9] p-4 rounded-2xl border border-slate-100">
                            <span class="text-[11px] text-slate-400 block font-medium">Estimasi gudang</span>
                            <span class="font-bold text-slate-900 text-sm mt-0.5 block">{{ formatDate(order.estimasi_gudang) }}</span>
                        </div>

                        <div class="bg-[#FBF9F9] p-4 rounded-2xl border border-slate-100">
                            <span class="text-[11px] text-slate-400 block font-medium">Tempat konveksi</span>
                            <span class="font-bold text-slate-900 text-sm mt-0.5 block">{{ order.konveksi ? order.konveksi.nama : 'Belum ditetapkan' }}</span>
                        </div>
                    </div>

                    <!-- Section: ALUR PENGERJAAN (Identik dengan Admin Toko) -->
                    <div class="pt-2">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest block mb-4">
                            ALUR PENGERJAAN
                        </span>

                        <div class="relative flex items-center justify-between px-2 pt-2 pb-4">
                            <div class="absolute left-6 right-6 top-[22px] h-[2px] bg-slate-200 z-0"></div>

                            <div
                                v-for="(st, idx) in steps"
                                :key="st.key"
                                class="relative z-10 flex flex-col items-center"
                            >
                                <div
                                    class="w-9 h-9 rounded-full flex items-center justify-center text-xs font-bold transition-all shadow-2xs"
                                    :class="[
                                        idx < currentStepIndex
                                            ? 'bg-emerald-700 text-white'
                                            : idx === currentStepIndex
                                            ? 'bg-[#7A1228] text-white shadow-sm'
                                            : 'bg-white text-slate-400 border border-slate-200'
                                    ]"
                                >
                                    <Check v-if="idx < currentStepIndex" class="w-4 h-4 stroke-[3]" />
                                    <span v-else>{{ idx + 1 }}</span>
                                </div>

                                <span
                                    class="text-[11px] mt-2 block text-center"
                                    :class="idx === currentStepIndex ? 'font-bold text-slate-900' : 'text-slate-500 font-medium'"
                                >
                                    {{ st.label }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ============================================== -->
                <!-- TAB 2: JADWAL & PROGRES                        -->
                <!-- ============================================== -->
                <div v-if="activeTab === 'jadwal'" class="space-y-5">
                    <!-- Banner Peringatan Stok Kain (Hanya tampil jika stok kain TIDAK mencukupi sebelum ACC) -->
                    <div
                        v-if="stockInfo && !stockInfo.stok_dikurangi && !stockInfo.is_sufficient"
                        class="rounded-2xl p-3.5 border bg-rose-50 border-rose-200 text-rose-800 flex items-start justify-between gap-3 text-xs"
                    >
                        <div class="space-y-0.5">
                            <p class="font-bold">
                                Stok Kain Tidak Mencukupi — Tidak Dapat ACC
                            </p>
                            <p class="text-[11px] opacity-90">
                                Bahan <strong>{{ stockInfo.material_nama }}</strong> · Kebutuhan:
                                <strong>{{ stockInfo.kebutuhan_total }} {{ stockInfo.satuan }}</strong>
                                ({{ order.jumlah }} pcs × {{ stockInfo.kebutuhan_per_pcs }} {{ stockInfo.satuan }}) ·
                                Stok gudang saat ini: <strong>{{ stockInfo.stok_tersedia }} {{ stockInfo.satuan }}</strong>.
                            </p>
                        </div>
                    </div>

                    <!-- Indikator Draft Tersimpan Otomatis -->
                    <div
                        v-if="hasDraftRestored"
                        class="bg-indigo-50 border border-indigo-200 rounded-2xl px-3.5 py-2.5 flex items-center justify-between text-[11px] text-indigo-800"
                    >
                        <span class="font-medium">Draft isian sementara Anda telah dipulihkan secara otomatis.</span>
                        <button
                            type="button"
                            @click="clearDraft(order.id)"
                            class="font-bold underline hover:text-indigo-950 cursor-pointer"
                        >
                            Hapus draft
                        </button>
                    </div>

                    <!-- Alert: tanggal berubah akibat negosiasi disetujui -->
                    <div
                        v-if="order.histories && order.histories.some(h => h.aksi === 'NEGOSIASI_DISETUJUI')"
                        class="bg-amber-50 border border-amber-200 rounded-2xl p-3.5 flex items-start gap-3 text-xs text-amber-800"
                    >
                        <AlertTriangle class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" />
                        <span class="font-semibold">
                            Tanggal pesanan telah berubah akibat negosiasi yang disetujui. Perbarui jadwal tahap produksi yang <strong>belum selesai</strong> agar sesuai dengan tanggal baru.
                        </span>
                    </div>

                    <!-- Banner Peringatan Rework (Kuning) dengan info kuantitas yang dibutuhkan -->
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

                    <!-- Top Banner: Jadwal produksi gudang -->
                    <div class="bg-[#FDF6F7] border border-[#F6DCE1] rounded-2xl p-4 flex items-center justify-between">
                        <div>
                            <h4 class="text-sm font-bold text-[#7A1228]">Jadwal produksi gudang</h4>
                        </div>
                        <span
                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border"
                            :class="getStatusBadge(order.status).bg"
                        >
                            <span class="w-1.5 h-1.5 rounded-full" :class="getStatusBadge(order.status).dot"></span>
                            {{ getStatusBadge(order.status).label }}
                        </span>
                    </div>

                    <!-- Form 4 Tahapan Produksi Berurutan -->
                    <div class="space-y-3">
                        <div
                            v-for="(info, idx) in stageInfo"
                            :key="info.key"
                            class="p-4 rounded-2xl border border-slate-100 bg-white shadow-2xs hover:border-slate-200 transition"
                        >
                            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                                <div class="flex items-center gap-3 md:w-1/3">
                                    <div class="w-8 h-8 rounded-full bg-[#FDF2F4] text-[#7A1228] font-bold text-xs flex items-center justify-center shrink-0">
                                        {{ info.number }}
                                    </div>
                                    <div>
                                        <h5 class="text-xs font-bold text-slate-900">{{ info.name }}</h5>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 md:w-2/3">
                                    <div>
                                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">
                                            MULAI
                                        </label>
                                        <input
                                            v-model="scheduleForm.stages[idx].mulai"
                                            type="date"
                                            :min="getMinStartDate(idx)"
                                            :max="orderDeadline || undefined"
                                            class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-white text-slate-800 outline-hidden focus:ring-2 focus:ring-[#7A1228]/20 focus:border-[#7A1228]"
                                        />
                                    </div>

                                    <div>
                                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">
                                            ESTIMASI SELESAI
                                        </label>
                                        <input
                                            v-model="scheduleForm.stages[idx].estimasi_selesai"
                                            type="date"
                                            :min="scheduleForm.stages[idx].mulai || getMinStartDate(idx)"
                                            :max="orderDeadline || undefined"
                                            class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-white text-slate-800 outline-hidden focus:ring-2 focus:ring-[#7A1228]/20 focus:border-[#7A1228]"
                                        />
                                    </div>

                                    <div>
                                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">
                                            STATUS TAHAP
                                        </label>
                                        <select
                                            v-model="scheduleForm.stages[idx].status_tahap"
                                            class="w-full px-3 py-2 text-xs font-medium rounded-xl border border-slate-200 bg-white text-slate-800 outline-hidden focus:ring-2 focus:ring-[#7A1228]/20 focus:border-[#7A1228] cursor-pointer"
                                        >
                                            <option value="belum_dimulai">Belum Dimulai</option>
                                            <option value="sedang_dikerjakan">Sedang Dikerjakan</option>
                                            <option value="selesai">Selesai</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div
                                v-if="dateErrors.some(e => e.stageIndex === idx)"
                                class="mt-2 text-rose-600 text-[11px] font-semibold flex items-center gap-1.5"
                            >
                                <AlertCircle class="w-3.5 h-3.5" />
                                <span>{{ dateErrors.find(e => e.stageIndex === idx)?.message }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Tombol Simpan Jadwal Produksi -->
                    <div class="flex items-center justify-end gap-3 pt-2">
                        <button
                            type="button"
                            @click="handleSaveSchedule"
                            :disabled="!canSaveSchedule || scheduleForm.processing"
                            class="px-6 py-2.5 rounded-xl bg-[#7A1228] hover:bg-[#600e1f] text-white text-xs font-bold transition flex items-center gap-2 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed shadow-xs shrink-0"
                        >
                            <Check class="w-4 h-4" />
                            <span>{{ scheduleForm.processing ? 'Menyimpan...' : 'Simpan jadwal produksi' }}</span>
                        </button>
                    </div>
                </div>

                <!-- ============================================== -->
                <!-- TAB 3: RIWAYAT                                 -->
                <!-- ============================================== -->
                <div v-if="activeTab === 'riwayat'" class="space-y-4">
                    <div
                        v-if="!order.histories || order.histories.length === 0"
                        class="text-center py-12 text-slate-400 text-xs"
                    >
                        Belum ada riwayat aktivitas yang tercatat.
                    </div>

                    <div
                        v-for="hist in order.histories"
                        :key="hist.id"
                        class="flex items-start gap-4 py-2 border-b border-slate-50 last:border-b-0"
                    >
                        <div class="w-10 h-10 rounded-full bg-[#FDF2F4] text-[#7A1228] flex items-center justify-center shrink-0">
                            <component :is="getHistoryIcon(hist.aksi)" class="w-4 h-4" />
                        </div>

                        <div class="flex-1">
                            <h5 class="text-xs font-bold text-slate-900">{{ hist.aksi }}</h5>
                            <p class="text-[11px] text-slate-500 mt-0.5">{{ hist.deskripsi }}</p>
                            <p class="text-[10px] text-slate-400 mt-1">
                                {{ formatTime(hist.created_at) }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer Modal (Fixed at bottom, Tanpa Tombol Batalkan) -->
            <div class="pt-5 mt-4 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-4 shrink-0">
                <!-- Kiri: Negosiasi Tanggal (Berfungsi di tab mana pun) -->
                <button
                    type="button"
                    @click="openNegotiateModal"
                    class="w-full sm:w-auto px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-800 text-xs font-bold transition flex items-center justify-center gap-2 cursor-pointer shadow-2xs"
                >
                    <Calendar class="w-4 h-4 text-slate-700" />
                    <span>Negosiasi tanggal</span>
                </button>

                <!-- Kanan: Setujui / Update Pesanan (Konveksi tunggal otomatis) -->
                <div class="flex items-center gap-2 w-full sm:w-auto justify-end">
                    <!-- Jika sudah disetujui: tombol berubah jadi "Update pesanan" dan hanya aktif jika tanggal/status berubah -->
                    <button
                        v-if="isAlreadyApproved"
                        type="button"
                        @click="handleSaveSchedule"
                        :disabled="!canUpdateApprovedOrder || scheduleForm.processing"
                        class="px-5 py-2.5 rounded-xl bg-[#7A1228] hover:bg-[#600e1f] text-white text-xs font-bold transition flex items-center justify-center gap-2 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed shadow-xs whitespace-nowrap"
                    >
                        <CheckCircle2 class="w-4 h-4" />
                        <span>{{ scheduleForm.processing ? 'Memperbarui...' : 'Update pesanan' }}</span>
                    </button>

                    <!-- Jika belum disetujui: tombol "Setujui pesanan" -->
                    <button
                        v-else
                        type="button"
                        @click="handleApprove"
                        :disabled="!canApproveOrder || approveForm.processing"
                        class="px-5 py-2.5 rounded-xl bg-[#7A1228] hover:bg-[#600e1f] text-white text-xs font-bold transition flex items-center justify-center gap-2 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed shadow-xs whitespace-nowrap"
                    >
                        <CheckCircle2 class="w-4 h-4" />
                        <span>{{ approveForm.processing ? 'Menyimpan...' : 'Setujui pesanan' }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Modal Pop-up Negosiasi Tanggal oleh Admin Gudang -->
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
                            class="w-full px-3 py-2 text-xs rounded-xl border bg-white text-slate-800 outline-hidden focus:ring-2"
                            :class="(isNegotiateDatePast || negotiateForm.errors.estimasi_usulan) ? 'border-rose-400 focus:ring-rose-200 focus:border-rose-500' : 'border-slate-200 focus:ring-[#7A1228]/20 focus:border-[#7A1228]'"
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
                            placeholder="Jelaskan alasan penyesuaian tanggal (kapasitas konveksi, kendala bahan, dll)..."
                            class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-white text-slate-800 outline-hidden focus:ring-2 focus:ring-[#7A1228]/20 focus:border-[#7A1228]"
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
