<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OrderController extends Controller
{
    /**
     * Menampilkan Seluruh Daftar Pesanan dengan Fitur Search Pintar & Filter
     */
    public function index(Request $request)
    {
        $query = DB::table('orders')
            ->join('users as customers', 'orders.user_id', '=', 'customers.id')
            ->leftJoin('users as couriers', 'orders.courier_id', '=', 'couriers.id')
            ->select(
                'orders.*',
                'customers.name as customer_name',
                'customers.email as customer_email',
                'couriers.name as courier_name'
            );

        // Filter berdasarkan status jika dipilih oleh admin
        if ($request->filled('status')) {
            $query->where('orders.status', $request->status);
        }

        // Fitur Search Pintar (Nama Customer / ID Angka / Formatted #ORD-X)
        if ($request->filled('search')) {
            $search = trim($request->search);
            $cleanId = preg_replace('/[^0-9]/', '', $search);

            $query->where(function ($q) use ($search, $cleanId) {
                $q->where('customers.name', 'like', "%{$search}%");
                if (!empty($cleanId)) {
                    $q->orWhere('orders.id', $cleanId);
                }
            });
        }

        $orders = $query->orderBy('orders.created_at', 'desc')->get();

        // Ambil Rincian Item untuk Setiap Pesanan
        foreach ($orders as $order) {
            $order->items = DB::table('order_items')
                ->join('products', 'order_items.product_id', '=', 'products.id')
                ->where('order_items.order_id', $order->id)
                ->select('order_items.*', 'products.name as product_name', 'products.image')
                ->get();
        }

        // Ambil Daftar Kurir Aktif
        $couriers = User::role('kurir')->get();

        return view('admin.orders.index', compact('orders', 'couriers'));
    }

    /**
     * Konfirmasi Bukti Pembayaran QRIS Valid -> Ubah Status ke Diproses
     */
    public function verifyPayment($id)
    {
        DB::table('orders')->where('id', $id)->update([
            'status'     => 'diproses',
            'updated_at' => now(),
        ]);

        return redirect()->back()->with('success', 'Pembayaran QRIS untuk pesanan #ORD-' . $id . ' dikonfirmasi VALID! Pesanan siap ditugaskan ke kurir.');
    }

    /**
     * Tolak Bukti Pembayaran QRIS Tidak Valid / Palsu
     */
    public function rejectPayment($id)
    {
        DB::table('orders')->where('id', $id)->update([
            'status'     => 'ditolak',
            'updated_at' => now(),
        ]);

        return redirect()->back()->with('error', 'Bukti pembayaran pesanan #ORD-' . $id . ' ditolak.');
    }

    /**
     * Fitur Assign Kurir ke Pesanan (Otomatis mengubah status ke 'dalam_pengiriman')
     */
    public function assignKurir(Request $request, $id)
    {
        $request->validate([
            'courier_id' => 'required|exists:users,id',
        ]);

        DB::table('orders')
            ->where('id', $id)
            ->update([
                'courier_id' => $request->courier_id,
                'status'     => 'dalam_pengiriman',
                'updated_at' => now(),
            ]);

        return redirect()->back()->with('success', 'Kurir berhasil ditugaskan untuk mengantar pesanan!');
    }

    /**
     * Update Status Pesanan Manual oleh Admin & Cairkan Poin Saat Lunas/Selesai
     */
    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:pending,menunggu_verifikasi,diproses,dalam_pengiriman,selesai,dibatalkan,ditolak',
        ]);

        DB::beginTransaction();
        try {
            DB::table('orders')
                ->where('id', $id)
                ->update([
                    'status'     => $request->status,
                    'updated_at' => now(),
                ]);

            if (in_array(strtolower($request->status), ['selesai', 'lunas'], true)) {
                $this->awardPointsIfPaid((int) $id);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal memperbarui status pesanan: ' . $e->getMessage());
        }

        return redirect()->back()->with('success', 'Status pesanan berhasil diperbarui!');
    }

    /**
     * Cairkan poin pesanan ke saldo customer hanya saat status pesanan lunas/selesai
     */
    protected function awardPointsIfPaid(int $orderId): void
    {
        if (!Schema::hasTable('orders') || !Schema::hasTable('users') || !Schema::hasColumn('users', 'points')) {
            return;
        }

        $order = DB::table('orders')->where('id', $orderId)->lockForUpdate()->first();
        if (!$order || empty($order->user_id)) {
            return;
        }

        $statusLower = strtolower((string) ($order->status ?? ''));
        if (!in_array($statusLower, ['selesai', 'lunas'], true)) {
            return;
        }

        if (Schema::hasColumn('orders', 'points_awarded') && (int) ($order->points_awarded ?? 0) === 1) {
            return;
        }

        $pointsToAdd = 0;
        if (Schema::hasColumn('orders', 'points_earned')) {
            $pointsToAdd = max(0, (int) ($order->points_earned ?? 0));
        }

        if ($pointsToAdd === 0 && Schema::hasTable('order_items')) {
            $totalQty = (int) DB::table('order_items')->where('order_id', $orderId)->sum('quantity');
            $loyaltySetting = Schema::hasTable('loyalty_settings')
                ? DB::table('loyalty_settings')->orderByDesc('id')->first()
                : null;
            $pointsActive = $loyaltySetting ? (bool) ($loyaltySetting->is_points_active ?? true) : true;
            $pointsPerItem = $loyaltySetting ? max(0, (int) ($loyaltySetting->points_per_item ?? 1)) : 1;
            $pointsToAdd = $pointsActive ? ($totalQty * $pointsPerItem) : 0;
        }

        if ($pointsToAdd > 0) {
            $customer = DB::table('users')->where('id', $order->user_id)->lockForUpdate()->first();
            if ($customer) {
                $newPoints = (int) ($customer->points ?? 0) + $pointsToAdd;
                $userUpdate = ['points' => $newPoints];
                if (Schema::hasColumn('users', 'updated_at')) {
                    $userUpdate['updated_at'] = now();
                }
                DB::table('users')->where('id', $customer->id)->update($userUpdate);
            }
        }

        if (Schema::hasColumn('orders', 'points_awarded')) {
            DB::table('orders')->where('id', $orderId)->update([
                'points_awarded' => 1,
                'updated_at'     => now(),
            ]);
        }
    }
}