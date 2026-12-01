<?php

namespace App\Http\Controllers\Konveksi;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AppNotification;
use App\Models\Order;
use App\Models\OrderHistory;
use App\Models\OrderStage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PekerjaanController extends Controller
{
    /**
     * Format single source of truth Order ke struktur job Konveksi
     * dengan 3 tahap terpisah khusus Konveksi: Jahit (33%), Obras (33%), Packing (33% -> 100%).
     */
    public static function formatOrderToJob(Order $order): array
    {
        Carbon::setLocale('id');

        $jahit = $order->konveksi_jahit ?? 'belum_dimulai';
        $obras = $order->konveksi_obras ?? 'belum_dimulai';
        $packing = $order->konveksi_packing ?? 'belum_dimulai';

        // Kalkulasi progres khusus Konveksi: 3 tahap rata (33%, 67%, 100%)
        $completedKonveksi = 0;
        if ($jahit === 'selesai') $completedKonveksi++;
        if ($obras === 'selesai') $completedKonveksi++;
        if ($packing === 'selesai') $completedKonveksi++;

        $progress = match ($completedKonveksi) {
            1 => 33,
            2 => 67,
            3 => 100,
            default => 0,
        };
        if (in_array($order->status, ['qc_gudang', 'selesai'])) {
            $progress = 100;
        }

        $reworkQty = (int) ($order->qc_ditolak ?? 0);
        $passedQty = (int) ($order->qc_lulus ?? 0);

        $statusLabel = 'Produksi Konveksi';
        $statusColor = 'cyan';
        if ($order->status === 'selesai') {
            $statusLabel = 'Selesai';
            $statusColor = 'emerald';
        } elseif ($order->status === 'qc_gudang') {
            $statusLabel = 'Menunggu QC';
            $statusColor = 'amber';
        } elseif ($reworkQty > 0 && $order->status === 'dalam_produksi') {
            $statusLabel = "Rework ({$reworkQty} pcs)";
            $statusColor = 'amber';
        } elseif ($packing === 'sedang_dikerjakan') {
            $statusLabel = 'Packing';
            $statusColor = 'blue';
        } elseif ($obras === 'sedang_dikerjakan') {
            $statusLabel = 'Obras';
            $statusColor = 'blue';
        } elseif ($jahit === 'sedang_dikerjakan') {
            $statusLabel = 'Jahit';
            $statusColor = 'blue';
        }

        $mapStep = fn (string $raw) => $raw === 'selesai' ? 'done' : ($raw === 'sedang_dikerjakan' ? 'active' : 'pending');
        $mapLabel = fn (string $raw) => $raw === 'selesai' ? 'Selesai' : ($raw === 'sedang_dikerjakan' ? 'Sedang Dikerjakan' : 'Belum Dimulai');

        $stages = $order->stages ?? collect();
        $jahitStage = $stages->firstWhere('tahap', 'jahit');
        $obrasStage = $stages->firstWhere('tahap', 'obras');
        $packingStage = $stages->firstWhere('tahap', 'packing');

        $fmtStageDate = fn ($st) => $st?->estimasi_selesai
            ? Carbon::parse($st->estimasi_selesai)->isoFormat('D MMM Y')
            : 'Belum dijadwalkan';

        // 3 Tahapan Khusus Konveksi (tanpa angka 33% eksplisit)
        $steps = [
            ['name' => 'Jahit', 'status' => $mapStep($jahit)],
            ['name' => 'Obras', 'status' => $mapStep($obras)],
            ['name' => 'Packing', 'status' => $mapStep($packing)],
        ];

        $schedules = [
            ['name' => 'Jahit', 'status' => $mapLabel($jahit), 'estimate' => $fmtStageDate($jahitStage), 'type' => $mapStep($jahit)],
            ['name' => 'Obras', 'status' => $mapLabel($obras), 'estimate' => $fmtStageDate($obrasStage), 'type' => $mapStep($obras)],
            ['name' => 'Packing', 'status' => $mapLabel($packing), 'estimate' => $fmtStageDate($packingStage), 'type' => $mapStep($packing)],
        ];

        $history = ($order->histories ?? collect())->map(function ($h) {
            $aksi = strtolower($h->aksi ?? '');
            $type = 'file';
            if (str_contains($aksi, 'status') || str_contains($aksi, 'jadwal') || str_contains($aksi, 'qc') || str_contains($aksi, 'setuju') || str_contains($aksi, 'konveksi')) {
                $type = 'factory';
            } elseif (str_contains($aksi, 'negosiasi') || str_contains($aksi, 'estimasi')) {
                $type = 'message';
            }

            return [
                'title' => $h->aksi,
                'author' => $h->deskripsi ?: ('Oleh ' . ($h->user?->name ?? $h->role)),
                'time' => $h->created_at ? $h->created_at->isoFormat('D MMM Y · HH.mm') : '',
                'type' => $type,
            ];
        })->values()->all();

        $fabricText = '-';
        if ($order->apparel && $order->apparel->material) {
            $needed = $order->kebutuhan_kain ?? round($order->jumlah * $order->apparel->kebutuhan_per_pcs, 2);
            $fabricText = "{$order->apparel->material->nama} ({$needed} {$order->apparel->material->satuan})";
        }

        return [
            'id' => $order->id,
            'order_number' => $order->id_pesanan,
            'item_name' => $order->nama_customer,
            'sku' => $order->kode_seri,
            'status' => $statusLabel,
            'status_raw' => $order->status,
            'status_type' => $statusColor,
            'status_color' => $statusColor,
            'quantity' => $order->jumlah,
            'rework_qty' => $reworkQty,
            'passed_qty' => $passedQty,
            'is_rework' => $reworkQty > 0 && !in_array($order->status, ['selesai', 'dibatalkan']),
            'konveksi_jahit' => $jahit,
            'konveksi_obras' => $obras,
            'konveksi_packing' => $packing,
            'jahit_estimate' => $fmtStageDate($jahitStage),
            'obras_estimate' => $fmtStageDate($obrasStage),
            'packing_estimate' => $fmtStageDate($packingStage),
            'target_date' => $order->target_selesai ? $order->target_selesai->isoFormat('D MMM') : '-',
            'target_date_full' => $order->target_selesai ? $order->target_selesai->isoFormat('D MMM Y') : '-',
            'estimated_warehouse' => $order->estimasi_gudang ? $order->estimasi_gudang->isoFormat('D MMM Y') : '-',
            'konveksi_name' => $order->konveksi?->nama ?? 'Konveksi Lilie Belle',
            'last_updated' => 'Diperbarui ' . ($order->updated_at ? $order->updated_at->diffForHumans() : 'baru saja'),
            'progress_percentage' => $progress,
            'category' => $order->apparel?->nama ?? 'Apparel',
            'fabric' => $fabricText,
            'notes' => $order->catatan ?? '-',
            'steps' => $steps,
            'schedules' => $schedules,
            'history' => $history,
        ];
    }

    /**
     * Daftar pekerjaan Konveksi: Rework di paling atas, lalu pesanan terbaru di atas.
     */
    public function index(Request $request): Response
    {
        $statusFilter = $request->query('status', 'semua');

        $query = Order::with(['konveksi', 'stages', 'histories.user', 'apparel.material'])
            ->whereIn('status', ['dalam_produksi', 'qc_gudang', 'selesai'])
            ->reachedKonveksi()
            ->orderByPriority();

        if ($statusFilter === 'dalam_produksi') {
            $query->where('status', 'dalam_produksi');
        } elseif ($statusFilter === 'qc_gudang') {
            $query->where('status', 'qc_gudang');
        } elseif ($statusFilter === 'selesai') {
            $query->where('status', 'selesai');
        }

        $jobs = $query->get()->map(fn (Order $order) => self::formatOrderToJob($order))->values()->all();

        return Inertia::render('Konveksi/Pekerjaan/Index', [
            'jobs' => $jobs,
            'currentStatus' => $statusFilter,
        ]);
    }

    /**
     * Update 3 tahap khusus Konveksi (Jahit 33%, Obras 33%, Packing 33% -> 100%).
     */
    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'konveksi_jahit' => ['required', 'in:belum_dimulai,sedang_dikerjakan,selesai'],
            'konveksi_obras' => ['required', 'in:belum_dimulai,sedang_dikerjakan,selesai'],
            'konveksi_packing' => ['required', 'in:belum_dimulai,sedang_dikerjakan,selesai'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $order = Order::with('stages')->findOrFail($id);
        $user = $request->user();

        $jahit = $validated['konveksi_jahit'];
        $obras = $validated['konveksi_obras'];
        $packing = $validated['konveksi_packing'];

        $done = 0;
        if ($jahit === 'selesai') $done++;
        if ($obras === 'selesai') $done++;
        if ($packing === 'selesai') $done++;
        $progress = match ($done) {
            1 => 33,
            2 => 67,
            3 => 100,
            default => 0,
        };

        DB::beginTransaction();
        try {
            $order->konveksi_jahit = $jahit;
            $order->konveksi_obras = $obras;
            $order->konveksi_packing = $packing;

            // Sinkronkan status pada order_stages (jahit, obras, packing)
            foreach (['jahit' => $jahit, 'obras' => $obras, 'packing' => $packing] as $k => $stVal) {
                OrderStage::updateOrCreate(
                    ['order_id' => $order->id, 'tahap' => $k],
                    ['status_tahap' => $stVal]
                );
            }

            if ($done === 3) {
                // Semua 3 tahap Konveksi selesai (100%) -> kirim ke QC Gudang
                foreach (['pemotongan', 'sablon', 'konveksi'] as $key) {
                    OrderStage::updateOrCreate(
                        ['order_id' => $order->id, 'tahap' => $key],
                        ['status_tahap' => 'selesai']
                    );
                }
                OrderStage::updateOrCreate(
                    ['order_id' => $order->id, 'tahap' => 'qc_gudang'],
                    ['status_tahap' => 'sedang_dikerjakan', 'catatan' => $validated['notes'] ?? null]
                );
                $order->status = 'qc_gudang';
                if ((int) ($order->qc_ditolak ?? 0) > 0) {
                    $order->qc_ditolak = 0;
                }
                $statusSummary = 'Menunggu QC (100%)';
            } else {
                OrderStage::updateOrCreate(
                    ['order_id' => $order->id, 'tahap' => 'konveksi'],
                    ['status_tahap' => $done > 0 || $jahit === 'sedang_dikerjakan' || $obras === 'sedang_dikerjakan' || $packing === 'sedang_dikerjakan' ? 'sedang_dikerjakan' : 'belum_dimulai', 'catatan' => $validated['notes'] ?? null]
                );
                $order->status = 'dalam_produksi';
                $statusSummary = "Produksi Konveksi ({$progress}%)";
            }

            $order->save();

            $noteDesc = !empty($validated['notes']) ? " Catatan: {$validated['notes']}" : '';
            OrderHistory::record(
                $order->id,
                $user->id,
                'admin_konveksi',
                'PROGRES_KONVEKSI',
                "Admin Konveksi ({$user->name}) memperbarui progres: Jahit ({$jahit}), Obras ({$obras}), Packing ({$packing}) — {$progress}%.{$noteDesc}"
            );

            AppNotification::send(
                null,
                'admin_gudang',
                $order->id,
                'progres_diperbarui',
                'Progres konveksi diperbarui',
                "{$order->id_pesanan} ({$order->nama_customer}) diperbarui oleh Konveksi menjadi {$statusSummary}."
            );

            AppNotification::send(
                null,
                'admin_toko',
                $order->id,
                'progres_diperbarui',
                'Progres konveksi diperbarui',
                "{$order->id_pesanan} ({$order->nama_customer}) kini pada tahap {$statusSummary}."
            );

            ActivityLog::record(
                $user->id,
                'STATUS_UPDATE',
                "Progres konveksi {$order->id_pesanan} diperbarui menjadi {$progress}% oleh {$user->name}."
            );

            DB::commit();

            return back()->with('success', "Progres konveksi {$order->id_pesanan} berhasil diperbarui ({$progress}%).");
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal memperbarui progres konveksi: ' . $e->getMessage());
        }
    }
}
