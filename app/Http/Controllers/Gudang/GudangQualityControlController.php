<?php

namespace App\Http\Controllers\Gudang;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\Order;
use App\Models\OrderHistory;
use App\Models\OrderStage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GudangQualityControlController extends Controller
{
    /**
     * Menampilkan daftar pesanan dalam antrean Quality Control (Pemeriksaan Produk).
     */
    public function index(Request $request): Response
    {
        Carbon::setLocale('id');

        // Hanya tampilkan pesanan yang berstatus Menunggu QC (qc_gudang)
        $rawOrders = Order::with(['konveksi', 'stages'])
            ->where('status', 'qc_gudang')
            ->orderBy('target_selesai', 'asc')
            ->get();

        $orders = $rawOrders->map(function ($order) {
            $target = $order->target_selesai ? Carbon::parse($order->target_selesai)->translatedFormat('d M Y') : '-';
            
            return [
                'id' => $order->id,
                'id_pesanan' => $order->id_pesanan,
                'nama_customer' => $order->nama_customer,
                'kode_seri' => $order->kode_seri ?: '-',
                'jumlah' => $order->jumlah ?: 0,
                'qc_lulus' => (int) ($order->qc_lulus ?? 0),
                'qc_ditolak' => (int) ($order->qc_ditolak ?? 0),
                'target_selesai' => $target,
                'target_selesai_raw' => $order->target_selesai ? $order->target_selesai->format('Y-m-d') : null,
                'konveksi_nama' => $order->konveksi?->nama ?: 'Belum ditetapkan',
                'status' => $order->status,
                'status_label' => 'Menunggu QC',
                'catatan' => $order->catatan,
            ];
        });

        return Inertia::render('Gudang/QualityControl', [
            'orders' => $orders,
        ]);
    }

    /**
     * Menyimpan hasil pemeriksaan QC (Tandai Lulus atau Perlu Rework).
     */
    public function store(Request $request, Order $order)
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:simpan,lulus,rework'],
            'jumlah_lulus' => ['required', 'integer', 'min:0'],
            'jumlah_ditolak' => ['required', 'integer', 'min:0'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ], [
            'jumlah_lulus.required' => 'Jumlah lulus wajib diisi.',
            'jumlah_lulus.integer' => 'Jumlah lulus harus berupa angka bulat.',
            'jumlah_lulus.min' => 'Jumlah lulus tidak boleh bernilai negatif.',
            'jumlah_ditolak.required' => 'Jumlah ditolak wajib diisi.',
            'jumlah_ditolak.integer' => 'Jumlah ditolak harus berupa angka bulat.',
            'jumlah_ditolak.min' => 'Jumlah ditolak tidak boleh bernilai negatif.',
        ]);

        $user = Auth::user();
        $action = $validated['action'];
        $lulus = (int) $validated['jumlah_lulus'];
        $ditolak = (int) $validated['jumlah_ditolak'];
        $catatan = $validated['catatan'] ?? '-';

        $totalQc = $lulus + $ditolak;
        $jumlahPesanan = (int) $order->jumlah;

        if ($totalQc > $jumlahPesanan) {
            throw ValidationException::withMessages([
                'jumlah_lulus' => "Total jumlah lulus dan ditolak tidak boleh melebihi jumlah pesanan ({$jumlahPesanan} pcs).",
            ]);
        }

        // Cari atau buat stage qc_gudang
        $qcStage = OrderStage::firstOrCreate(
            ['order_id' => $order->id, 'tahap' => 'qc_gudang'],
            ['status_tahap' => 'sedang_dikerjakan']
        );

        if ($action === 'simpan') {
            if ($ditolak > 0) {
                return redirect()->back()->with('error', 'Terdapat produk ditolak, silakan gunakan aksi Perlu Rework.');
            }

            $qcStage->update([
                'status_tahap' => 'sedang_dikerjakan',
                'catatan' => "Progres QC: {$lulus}/{$order->jumlah} pcs lulus. Catatan: {$catatan}",
            ]);

            $order->update([
                'qc_lulus' => $lulus,
                'qc_ditolak' => 0,
                'status' => 'qc_gudang',
            ]);

            OrderHistory::record(
                $order->id,
                $user->id,
                'admin_gudang',
                'Progres QC Disimpan',
                "Progres QC {$order->id_pesanan}: {$lulus} dari {$order->jumlah} pcs lulus pemeriksaan. Catatan: {$catatan}"
            );

            return redirect()->back()->with('success', "Progres QC {$order->id_pesanan} ({$lulus}/{$order->jumlah} pcs) berhasil disimpan.");
        }

        if ($action === 'lulus') {
            if ($ditolak > 0 || $lulus < (int) $order->jumlah) {
                return redirect()->back()->with('error', 'Tandai lulus hanya dapat dilakukan jika seluruh pesanan lulus tanpa ada yang ditolak.');
            }
            // Update stage QC menjadi selesai
            $qcStage->update([
                'status_tahap' => 'selesai',
                'catatan' => "QC Lulus: {$lulus} pcs lulus, 0 pcs ditolak. Catatan: {$catatan}",
                'estimasi_selesai' => Carbon::now()->toDateString(),
            ]);

            // Update status pesanan menjadi selesai
            $order->update([
                'qc_lulus' => $lulus,
                'qc_ditolak' => 0,
                'status' => 'selesai',
            ]);

            // Catat Riwayat
            OrderHistory::record(
                $order->id,
                $user->id,
                'admin_gudang',
                'Hasil QC: Lulus',
                "Hasil QC: Seluruh {$lulus} pcs lolos pemeriksaan. Catatan: {$catatan}"
            );

            // Kirim Notifikasi ke Admin Toko & Konveksi
            AppNotification::send(
                null,
                'admin_toko',
                $order->id,
                'qc_lulus',
                'Hasil QC: Lulus',
                "Pesanan {$order->id_pesanan} ({$order->nama_customer}) telah lulus QC dan selesai diperiksa."
            );
            AppNotification::send(
                null,
                'admin_konveksi',
                $order->id,
                'qc_lulus',
                'Hasil QC: Lulus',
                "Pesanan {$order->id_pesanan} ({$order->nama_customer}) telah dinyatakan lulus QC oleh Admin Gudang."
            );

            return redirect()->back()->with('success', "Hasil QC untuk pesanan {$order->id_pesanan} berhasil dicatat (Lulus).");
        } else {
            if ($ditolak <= 0) {
                return redirect()->back()->with('error', 'Masukkan jumlah produk yang ditolak untuk menandai Perlu Rework.');
            }

            // Perlu Rework: reset progress produksi Gudang dari awal (Pemotongan) dan reset 3 tahap Konveksi
            foreach (['pemotongan', 'sablon', 'konveksi', 'qc_gudang'] as $stageKey) {
                OrderStage::updateOrCreate(
                    ['order_id' => $order->id, 'tahap' => $stageKey],
                    [
                        'status_tahap' => 'belum_dimulai',
                        'catatan' => $stageKey === 'pemotongan'
                            ? "Rework dimulai dari awal ({$ditolak} pcs). Catatan QC: {$catatan}"
                            : null,
                    ]
                );
            }

            $order->update([
                'qc_lulus' => $lulus,
                'qc_ditolak' => $ditolak,
                'konveksi_jahit' => 'belum_dimulai',
                'konveksi_obras' => 'belum_dimulai',
                'konveksi_packing' => 'belum_dimulai',
                'status' => 'dalam_produksi',
            ]);

            // Catat Riwayat
            OrderHistory::record(
                $order->id,
                $user->id,
                'admin_gudang',
                'Hasil QC: Perlu rework',
                "Rework diperlukan sebanyak {$ditolak} pcs ({$lulus} pcs sudah lulus). Progres produksi di-reset dari tahap Pemotongan. Catatan: {$catatan}"
            );

            // Kirim Notifikasi kuning (qc_rework) ke Admin Gudang, Admin Toko, dan Konveksi
            AppNotification::send(
                null,
                'admin_gudang',
                $order->id,
                'qc_rework',
                "Rework diperlukan ({$ditolak} pcs)",
                "Pesanan {$order->id_pesanan} ({$order->nama_customer}) berstatus Rework ({$ditolak} pcs)."
            );
            AppNotification::send(
                null,
                'admin_toko',
                $order->id,
                'qc_rework',
                "Rework diperlukan ({$ditolak} pcs)",
                "Pesanan {$order->id_pesanan} ({$order->nama_customer}) memerlukan rework untuk {$ditolak} pcs produk."
            );
            AppNotification::send(
                null,
                'admin_konveksi',
                $order->id,
                'qc_rework',
                "Rework diperlukan ({$ditolak} pcs)",
                "Pesanan {$order->id_pesanan} ({$order->nama_customer}) memerlukan pengerjaan ulang untuk {$ditolak} pcs ({$lulus} pcs sudah lulus). Catatan: {$catatan}"
            );

            return redirect()->back()->with('info', "Hasil QC pesanan {$order->id_pesanan} dicatat: {$ditolak} pcs dikembalikan ke Konveksi untuk rework.");
        }
    }
}

