<?php

namespace App\Http\Controllers\Gudang;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\Konveksi;
use App\Models\Material;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class GudangDashboardController extends Controller
{
    public function index(Request $request): Response
    {
        Carbon::setLocale('id');
        $user = Auth::user();

        // Sapaan waktu
        $hour = Carbon::now()->hour;
        if ($hour < 11) {
            $greetingTime = 'Selamat pagi';
        } elseif ($hour < 15) {
            $greetingTime = 'Selamat siang';
        } elseif ($hour < 18) {
            $greetingTime = 'Selamat sore';
        } else {
            $greetingTime = 'Selamat malam';
        }
        $firstName = explode(' ', $user?->name ?? 'Raka')[0];
        $greeting = "{$greetingTime}, {$firstName}";

        // Format tanggal hari ini sesuai UI Figma: SENIN, 23 JUNI 2025
        $tanggalHariIni = strtoupper(Carbon::now()->isoFormat('dddd, D MMMM Y'));

        // 4 Kartu Metrik Utama murni dari Database (tanpa angka dummy)
        $countPesananMasuk = Order::whereIn('status', ['menunggu_persetujuan', 'negosiasi'])->count();
        $countPesananBaruHariIni = Order::whereDate('created_at', Carbon::today())->count();

        $countProduksiBerjalan = Order::whereIn('status', ['dalam_produksi', 'qc_gudang'])->count();
        $countDiKonveksi = Order::where('status', 'dalam_produksi')->count();

        $stokHabis = Material::where('stok', '<=', 0)->count();
        $stokRendah = Material::where('stok', '>', 0)->whereColumn('stok', '<', 'stok_minimum')->count();
        $stokPerhatian = $stokHabis + $stokRendah;
        if ($stokHabis > 0) {
            $stokPerhatianSub = "{$stokHabis} bahan habis";
        } elseif ($stokRendah > 0) {
            $stokPerhatianSub = "{$stokRendah} stok rendah";
        } else {
            $stokPerhatianSub = 'Semua stok aman';
        }

        $countMenungguQc = Order::where('status', 'qc_gudang')->count();
        $pcsMenungguQc = (int) Order::where('status', 'qc_gudang')->sum('jumlah');

        $metrics = [
            'pesanan_masuk' => $countPesananMasuk,
            'pesanan_masuk_sub' => "{$countPesananBaruHariIni} baru hari ini",
            'produksi_berjalan' => $countProduksiBerjalan,
            'produksi_berjalan_sub' => "{$countDiKonveksi} di konveksi",
            'stok_perhatian' => $stokPerhatian,
            'stok_perhatian_sub' => $stokPerhatianSub,
            'menunggu_qc' => $countMenungguQc,
            'menunggu_qc_sub' => "{$pcsMenungguQc} pcs diperiksa",
        ];

        // Pesanan yang perlu perhatian (urut target penyelesaian terdekat)
        $orders = Order::with(['konveksi', 'stages', 'negotiations.proposer', 'histories.user', 'creator'])
            ->whereNotIn('status', ['selesai', 'dibatalkan'])
            ->orderBy('target_selesai', 'asc')
            ->take(5)
            ->get();

        $perluPerhatian = $orders->map(function ($order) {
            $badgeLabel = 'Produksi Konveksi';
            $badgeClass = 'bg-blue-50 text-blue-700';
            $iconBg = 'bg-rose-50 text-[#7A1228]';
            $progress = 75;

            if ($order->status === 'negosiasi') {
                $badgeLabel = 'Negosiasi';
                $badgeClass = 'bg-amber-50 text-amber-700';
                $iconBg = 'bg-amber-50 text-amber-600';
                $progress = 20;
            } elseif ($order->status === 'qc_gudang') {
                $badgeLabel = 'QC Gudang';
                $badgeClass = 'bg-sky-50 text-sky-700';
                $iconBg = 'bg-rose-50 text-[#7A1228]';
                $progress = 92;
            } elseif ($order->status === 'menunggu_persetujuan') {
                $badgeLabel = 'Menunggu Persetujuan';
                $badgeClass = 'bg-purple-50 text-purple-700';
                $iconBg = 'bg-purple-50 text-purple-600';
                $progress = 10;
            }

            return [
                'id' => $order->id,
                'id_pesanan' => $order->id_pesanan,
                'nama_customer' => $order->nama_customer,
                'kode_seri' => $order->kode_seri,
                'jumlah' => $order->jumlah,
                'status' => $order->status,
                'badge_label' => $badgeLabel,
                'badge_class' => $badgeClass,
                'icon_bg' => $iconBg,
                'target_formatted' => $order->target_selesai ? $order->target_selesai->isoFormat('D MMM') : '-',
                'progress' => $progress,
                'raw_order' => $order,
            ];
        });

        // Aktivitas terbaru lintas divisi (murni dari database)
        $notifs = AppNotification::forUserOrRole($user)->latest()->take(5)->get();
        $feedAktivitas = $notifs->map(function ($n) {
            $iconType = 'bell';
            $iconBg = 'bg-sky-50 text-sky-600';

            $judulLower = strtolower($n->judul);
            if (str_contains($judulLower, 'negosiasi')) {
                $iconType = 'calendar';
                $iconBg = 'bg-amber-50 text-amber-600';
            } elseif (str_contains($judulLower, 'baru') || str_contains($judulLower, 'diterima')) {
                $iconType = 'package';
                $iconBg = 'bg-rose-50 text-[#7A1228]';
            } elseif (str_contains($judulLower, 'qc') || str_contains($judulLower, 'lulus')) {
                $iconType = 'check';
                $iconBg = 'bg-emerald-50 text-emerald-600';
            }

            return [
                'id' => $n->id,
                'judul' => $n->judul,
                'pesan' => $n->pesan,
                'waktu' => $n->created_at->diffForHumans(),
                'icon_type' => $iconType,
                'icon_bg' => $iconBg,
            ];
        });

        // Peringatan stok nyata dari database (berdasarkan pesanan aktif yang kekurangan bahan,
        // lalu bahan yang habis/di bawah stok minimum)
        $stockAlerts = [];
        $shortMaterialIds = [];

        $activeOrdersForStock = Order::with(['apparel.material'])
            ->whereNotIn('status', ['selesai', 'dibatalkan'])
            ->orderBy('target_selesai', 'asc')
            ->get();

        foreach ($activeOrdersForStock as $order) {
            $check = $order->stock_check;
            if ($check && !$check['is_sufficient']) {
                $needed = round((float) $check['kebutuhan_total'], 2);
                $available = round((float) $check['stok_tersedia'], 2);
                $deficit = round(max(0, $needed - $available), 2);
                $shortMaterialIds[] = $check['material_id'];

                $stockAlerts[] = [
                    'type' => 'order',
                    'key' => "order-{$order->id}",
                    'material_nama' => $check['material_nama'],
                    'satuan' => $check['satuan'],
                    'order_id_pesanan' => $order->id_pesanan,
                    'order_customer' => $order->nama_customer,
                    'order_jumlah' => (int) $order->jumlah,
                    'kebutuhan_total' => $needed,
                    'stok_tersedia' => $available,
                    'kekurangan' => $deficit,
                    'title' => "{$check['material_nama']} tidak mencukupi untuk {$order->id_pesanan}",
                ];
            }
        }

        // Tambahkan bahan yang habis/rendah (jika belum tercantum di peringatan pesanan)
        $lowMaterials = Material::where(function ($q) {
            $q->where('stok', '<=', 0)
              ->orWhereColumn('stok', '<', 'stok_minimum');
        })
            ->orderBy('stok', 'asc')
            ->get();

        foreach ($lowMaterials as $mat) {
            if (in_array($mat->id, $shortMaterialIds, true)) {
                continue;
            }
            $available = round((float) $mat->stok, 2);
            $minimum = round((float) $mat->stok_minimum, 2);
            $deficit = round(max(0, $minimum - $available), 2);
            $statusText = $available <= 0 ? 'habis' : 'rendah';

            $stockAlerts[] = [
                'type' => 'material',
                'key' => "material-{$mat->id}",
                'material_nama' => $mat->nama,
                'satuan' => $mat->satuan,
                'order_id_pesanan' => null,
                'order_customer' => null,
                'order_jumlah' => null,
                'kebutuhan_total' => $minimum,
                'stok_tersedia' => $available,
                'kekurangan' => $deficit,
                'title' => "Stok {$mat->nama} {$statusText}",
            ];
        }

        $konveksis = Konveksi::orderBy('nama')->get();

        return Inertia::render('Gudang/Dashboard', [
            'greeting' => $greeting,
            'tanggalHariIni' => $tanggalHariIni,
            'metrics' => $metrics,
            'perlu_perhatian' => $perluPerhatian,
            'feed_aktivitas' => $feedAktivitas,
            'stock_alerts' => $stockAlerts,
            'konveksis' => $konveksis,
        ]);
    }
}

