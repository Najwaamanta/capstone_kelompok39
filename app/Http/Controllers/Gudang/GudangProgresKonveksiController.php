<?php

namespace App\Http\Controllers\Gudang;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\Konveksi;
use App\Models\Order;
use App\Models\OrderHistory;
use App\Models\OrderStage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class GudangProgresKonveksiController extends Controller
{
    /**
     * Menampilkan daftar progres konveksi (3 tahap: Jahit, Obras, Packing).
     */
    public function index(Request $request): Response
    {
        Carbon::setLocale('id');

        $rawOrders = Order::with(['konveksi', 'stages', 'negotiations.proposer', 'histories.user', 'creator'])
            ->whereIn('status', ['dalam_produksi', 'qc_gudang'])
            ->orderByPriority()
            ->get();

        $orders = $rawOrders->map(function ($order) {
            $konveksiStage = $order->stages->firstWhere('tahap', 'konveksi');
            $konveksiDeadline = $konveksiStage?->estimasi_selesai
                ? Carbon::parse($konveksiStage->estimasi_selesai)->format('Y-m-d')
                : ($order->estimasi_gudang
                    ? $order->estimasi_gudang->format('Y-m-d')
                    : ($order->target_selesai ? $order->target_selesai->format('Y-m-d') : null));

            $konveksiStartMin = $konveksiStage?->mulai
                ? Carbon::parse($konveksiStage->mulai)->format('Y-m-d')
                : null;

            $progress = $order->status === 'qc_gudang' ? 100 : (int) $order->konveksi_progress;
            $statusLabel = $order->is_rework
                ? "Rework ({$order->qc_ditolak} pcs)"
                : ($order->status === 'qc_gudang' ? 'Menunggu QC' : 'Produksi Konveksi');

            $rawArr = $order->toArray();
            $rawArr['konveksi_deadline'] = $konveksiDeadline;
            $rawArr['konveksi_start_min'] = $konveksiStartMin;

            return [
                'id' => $order->id,
                'id_pesanan' => $order->id_pesanan,
                'nama_customer' => $order->nama_customer,
                'kode_seri' => $order->kode_seri ?: '-',
                'jumlah' => $order->jumlah ?: 0,
                'target_selesai' => $konveksiDeadline ? Carbon::parse($konveksiDeadline)->translatedFormat('d M Y') : '-',
                'konveksi_id' => $order->konveksi_id,
                'konveksi_nama' => $order->konveksi?->nama ?: 'Konveksi Lilie Belle',
                'status' => $order->status,
                'status_label' => $statusLabel,
                'is_rework' => $order->is_rework,
                'qc_ditolak' => (int) ($order->qc_ditolak ?? 0),
                'progres_persen' => $progress,
                'raw_order' => $rawArr,
            ];
        });

        $konveksis = Konveksi::orderBy('nama')->get(['id', 'nama']);

        return Inertia::render('Gudang/ProgresKonveksi', [
            'orders' => $orders,
            'konveksis' => $konveksis,
        ]);
    }

    /**
     * Menyimpan jadwal & status 3 tahap Konveksi (Jahit, Obras, Packing) dari Gudang.
     */
    public function update(Request $request, Order $order)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'stages' => ['required', 'array', 'size:3'],
            'stages.*.tahap' => ['required', 'string', 'in:jahit,obras,packing'],
            'stages.*.mulai' => ['nullable', 'date'],
            'stages.*.estimasi_selesai' => ['nullable', 'date'],
            'stages.*.status_tahap' => ['required', 'string', 'in:belum_dimulai,sedang_dikerjakan,selesai'],
        ]);

        $stageNames = [
            'jahit' => 'Jahit',
            'obras' => 'Obras',
            'packing' => 'Packing',
        ];

        // Batas maksimal tanggal berdasarkan target tahap Konveksi pada pesanan
        $konveksiStage = $order->stages()->where('tahap', 'konveksi')->first();
        $deadline = $konveksiStage?->estimasi_selesai
            ? Carbon::parse($konveksiStage->estimasi_selesai)->format('Y-m-d')
            : ($order->estimasi_gudang
                ? $order->estimasi_gudang->format('Y-m-d')
                : ($order->target_selesai ? $order->target_selesai->format('Y-m-d') : null));

        $today = Carbon::today()->format('Y-m-d');
        $existingStages = $order->stages()->get()->keyBy('tahap');
        $stagesByKey = collect($validated['stages'])->keyBy('tahap');
        $ordered = ['jahit', 'obras', 'packing'];

        foreach ($ordered as $key) {
            $st = $stagesByKey->get($key);
            if (!$st) continue;
            $name = $stageNames[$key];
            $existing = $existingStages->get($key);
            $oldMulai = $existing?->mulai ? Carbon::parse($existing->mulai)->format('Y-m-d') : null;
            $oldSelesai = $existing?->estimasi_selesai ? Carbon::parse($existing->estimasi_selesai)->format('Y-m-d') : null;

            if (!empty($st['mulai']) && $st['mulai'] !== $oldMulai && $st['mulai'] < $today) {
                return redirect()->back()->with('error', "Tanggal mulai {$name} tidak boleh berupa tanggal lampau.");
            }
            if (!empty($st['estimasi_selesai']) && $st['estimasi_selesai'] !== $oldSelesai && $st['estimasi_selesai'] < $today) {
                return redirect()->back()->with('error', "Estimasi selesai {$name} tidak boleh berupa tanggal lampau.");
            }
            if (!empty($st['mulai']) && !empty($st['estimasi_selesai']) && $st['estimasi_selesai'] < $st['mulai']) {
                return redirect()->back()->with('error', "Estimasi selesai {$name} tidak boleh lebih awal dari tanggal mulai.");
            }
            if ($deadline) {
                if (!empty($st['mulai']) && $st['mulai'] > $deadline) {
                    return redirect()->back()->with('error', "Tanggal mulai {$name} tidak boleh melebihi target konveksi ({$deadline}).");
                }
                if (!empty($st['estimasi_selesai']) && $st['estimasi_selesai'] > $deadline) {
                    return redirect()->back()->with('error', "Estimasi selesai {$name} tidak boleh melebihi target konveksi ({$deadline}).");
                }
            }
        }

        for ($i = 1; $i < count($ordered); $i++) {
            $prev = $stagesByKey->get($ordered[$i - 1]);
            $curr = $stagesByKey->get($ordered[$i]);
            if ($prev && $curr && !empty($prev['estimasi_selesai']) && !empty($curr['mulai']) && $curr['mulai'] < $prev['estimasi_selesai']) {
                return redirect()->back()->with('error', "Tanggal mulai {$stageNames[$ordered[$i]]} tidak boleh mendahului selesai {$stageNames[$ordered[$i - 1]]}.");
            }
        }

        DB::beginTransaction();
        try {
            $doneCount = 0;
            foreach ($ordered as $key) {
                $st = $stagesByKey->get($key);
                OrderStage::updateOrCreate(
                    ['order_id' => $order->id, 'tahap' => $key],
                    [
                        'mulai' => $st['mulai'] ?? null,
                        'estimasi_selesai' => $st['estimasi_selesai'] ?? null,
                        'status_tahap' => $st['status_tahap'],
                    ]
                );

                $col = "konveksi_{$key}";
                $order->{$col} = $st['status_tahap'];
                if ($st['status_tahap'] === 'selesai') {
                    $doneCount++;
                }
            }

            if ($doneCount === 3) {
                OrderStage::updateOrCreate(
                    ['order_id' => $order->id, 'tahap' => 'konveksi'],
                    ['status_tahap' => 'selesai']
                );
                OrderStage::updateOrCreate(
                    ['order_id' => $order->id, 'tahap' => 'qc_gudang'],
                    ['status_tahap' => 'sedang_dikerjakan']
                );
                $order->status = 'qc_gudang';
                if ((int) ($order->qc_ditolak ?? 0) > 0) {
                    $order->qc_ditolak = 0;
                }
            }

            $order->save();

            OrderHistory::record(
                $order->id,
                $user->id,
                'admin_gudang',
                'JADWAL_KONVEKSI_DIPERBARUI',
                "Jadwal tahapan konveksi (Jahit, Obras, Packing) pesanan {$order->id_pesanan} diperbarui oleh {$user->name}."
            );

            AppNotification::send(
                null,
                'admin_konveksi',
                $order->id,
                'progres_diperbarui',
                'Jadwal konveksi diperbarui',
                "Jadwal tahap Jahit, Obras, dan Packing untuk {$order->id_pesanan} ({$order->nama_customer}) telah diperbarui oleh Gudang."
            );

            DB::commit();

            return redirect()->back()->with('success', "Jadwal progres konveksi {$order->id_pesanan} berhasil disimpan.");
        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal menyimpan jadwal konveksi: ' . $e->getMessage());
        }
    }
}
