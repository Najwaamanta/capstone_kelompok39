<?php

namespace App\Http\Controllers\Konveksi;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Display the Admin Konveksi dashboard with real synced Order & Notification data.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $firstName = explode(' ', trim($user->name ?? 'Konveksi'))[0];

        $hour = (int) Carbon::now()->format('H');
        if ($hour < 11) {
            $greetingTime = 'pagi';
        } elseif ($hour < 15) {
            $greetingTime = 'siang';
        } elseif ($hour < 18) {
            $greetingTime = 'sore';
        } else {
            $greetingTime = 'malam';
        }

        Carbon::setLocale('id');
        $formattedDate = strtoupper(Carbon::now()->isoFormat('dddd, D MMMM Y'));

        // Ambil data pesanan nyata dari database yang progres Gudangnya sudah sampai tahap Konveksi
        $activeOrders = Order::with(['konveksi', 'stages', 'histories.user', 'apparel.material'])
            ->whereIn('status', ['dalam_produksi', 'qc_gudang'])
            ->reachedKonveksi()
            ->orderBy('target_selesai', 'asc')
            ->get();

        $totalActiveCount = $activeOrders->count();
        $totalActivePcs = (int) $activeOrders->sum('jumlah');
        $dalamProduksiCount = $activeOrders->where('status', 'dalam_produksi')->count();
        $menungguQcCount = $activeOrders->where('status', 'qc_gudang')->count();
        $selesaiCount = Order::where('status', 'selesai')->count();

        $stats = [
            'pekerjaan_aktif' => [
                'label' => 'Pekerjaan aktif',
                'value' => $totalActiveCount,
                'subtext' => "{$totalActivePcs} pcs total",
            ],
            'dalam_produksi' => [
                'label' => 'Dalam produksi',
                'value' => $dalamProduksiCount,
                'subtext' => 'Sedang dikerjakan',
            ],
            'menunggu_qc' => [
                'label' => 'Menunggu QC',
                'value' => $menungguQcCount,
                'subtext' => 'Siap diperiksa Gudang',
            ],
            'siap_dikirim' => [
                'label' => 'Selesai',
                'value' => $selesaiCount,
                'subtext' => 'Lulus QC Gudang',
            ],
        ];

        $priorityJobs = $activeOrders
            ->take(5)
            ->map(fn (Order $order) => PekerjaanController::formatOrderToJob($order))
            ->values()
            ->all();

        $recentActivities = AppNotification::forUserOrRole($user)
            ->latest()
            ->take(5)
            ->get()
            ->map(function ($notif) {
                $tipe = strtolower($notif->tipe ?? '');
                $type = 'progress';
                if (str_contains($tipe, 'qc')) {
                    $type = 'qc';
                } elseif (str_contains($tipe, 'pesanan')) {
                    $type = 'material';
                }

                return [
                    'id' => $notif->id,
                    'title' => $notif->judul,
                    'description' => $notif->pesan,
                    'time_ago' => $notif->created_at ? $notif->created_at->diffForHumans() : 'baru saja',
                    'type' => $type,
                ];
            })
            ->values()
            ->all();

        return Inertia::render('Konveksi/Dashboard', [
            'greeting' => "Selamat {$greetingTime}, {$firstName}",
            'formattedDate' => $formattedDate,
            'stats' => $stats,
            'priorityJobs' => $priorityJobs,
            'recentActivities' => $recentActivities,
        ]);
    }
}
