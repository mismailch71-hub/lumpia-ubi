<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class CustomerOrderController extends Controller
{
    /**
     * Tampilkan Katalog Produk untuk Customer
     */
    public function catalog()
    {
        $products = DB::table('products')->get();
        $user = Auth::user();

        $activePromo = null;
        if (Schema::hasTable('promos')) {
            $query = DB::table('promos');
            if (Schema::hasColumn('promos', 'is_active')) {
                $query->where('is_active', 1);
            }
            $activePromo = $query->orderByDesc('id')->first();
        }

        $loyaltySetting = Schema::hasTable('loyalty_settings')
            ? DB::table('loyalty_settings')->orderByDesc('id')->first()
            : null;

        if (!$loyaltySetting) {
            $loyaltySetting = (object) [
                'points_per_item'   => 1,
                'rupiah_per_point'  => 1,
                'min_redeem_points' => 1,
                'is_points_active'  => 1,
            ];
        }

        // Hanya voucher hasil tukar poin customer yang masih aktif (is_used = 0)
        $activeVouchers = Schema::hasTable('user_vouchers')
            ? DB::table('user_vouchers')
                ->where('user_id', Auth::id())
                ->where('is_used', 0)
                ->orderByDesc('id')
                ->get()
            : collect();

        return view('customer.catalog', compact(
            'products',
            'user',
            'activePromo',
            'loyaltySetting',
            'activeVouchers'
        ));
    }

    /**
     * Tampilkan Halaman Tukar Poin & Daftar Voucher Customer (Aktif & Tidak Aktif)
     */
    public function vouchers()
    {
        $user = Auth::user();

        $availableVouchers = Schema::hasTable('vouchers')
            ? DB::table('vouchers')->where('is_active', 1)->orderBy('code')->get()
            : collect();

        $myVouchers = Schema::hasTable('user_vouchers')
            ? DB::table('user_vouchers')
                ->where('user_id', $user->id)
                ->orderBy('is_used')
                ->orderByDesc('id')
                ->get()
            : collect();

        return view('customer.vouchers', compact('user', 'availableVouchers', 'myVouchers'));
    }

    /**
     * Tukar Poin Customer Menjadi Voucher Sekali Pakai
     */
    public function redeemVoucher(Request $request, $id)
    {
        if (!Schema::hasTable('vouchers') || !Schema::hasTable('user_vouchers')) {
            return back()->with('error', 'Fitur voucher belum siap. Jalankan migrasi terlebih dahulu.');
        }

        $voucher = DB::table('vouchers')->where('id', $id)->where('is_active', 1)->first();
        if (!$voucher) {
            return back()->with('error', 'Voucher tidak ditemukan atau sedang tidak aktif.');
        }

        $pointsCost = Schema::hasColumn('vouchers', 'points_cost')
            ? max(1, (int) ($voucher->points_cost ?? 10))
            : 10;

        $alreadyUnused = DB::table('user_vouchers')
            ->where('user_id', Auth::id())
            ->where('code', $voucher->code)
            ->where('is_used', 0)
            ->exists();

        if ($alreadyUnused) {
            return back()->with('error', "Kamu masih memiliki voucher {$voucher->code} yang aktif. Pakai dulu saat pembayaran sebelum menukar lagi.");
        }

        DB::beginTransaction();
        try {
            $user = DB::table('users')->where('id', Auth::id())->lockForUpdate()->first();
            $currentPoints = (int) ($user->points ?? 0);

            if ($currentPoints < $pointsCost) {
                $kurang = $pointsCost - $currentPoints;
                DB::rollBack();
                return back()->with('error', "Poin tidak cukup! Saldo kamu {$currentPoints} poin, butuh {$pointsCost} poin untuk menukar voucher {$voucher->code} (kurang {$kurang} poin).");
            }

            DB::table('users')->where('id', $user->id)->update([
                'points'     => $currentPoints - $pointsCost,
                'updated_at' => now(),
            ]);

            DB::table('user_vouchers')->insert([
                'user_id'          => $user->id,
                'voucher_id'       => $voucher->id,
                'code'             => $voucher->code,
                'discount_type'    => $voucher->discount_type,
                'discount_value'   => (int) $voucher->discount_value,
                'min_order_amount' => (int) ($voucher->min_order_amount ?? 0),
                'max_discount'     => $voucher->max_discount ?? null,
                'points_spent'     => $pointsCost,
                'is_used'          => 0,
                'used_at'          => null,
                'used_order_id'    => null,
                'created_at'       => now(),
                'updated_at'       => now(),
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal menukar poin: ' . $e->getMessage());
        }

        return redirect()->route('customer.vouchers.index')
            ->with('success', "Berhasil menukar {$pointsCost} poin menjadi voucher {$voucher->code} (Aktif, 1x pakai saat pembayaran).");
    }

    /**
     * Tampilkan Riwayat & Status Pesanan Saya
     */
    public function index()
    {
        $userId = Auth::id();
        $user = Auth::user();

        $orders = DB::table('orders')
            ->leftJoin('users as couriers', 'orders.courier_id', '=', 'couriers.id')
            ->select(
                'orders.*',
                'couriers.name as courier_name',
                'couriers.no_hp as courier_phone'
            )
            ->where('orders.user_id', $userId)
            ->orderBy('orders.created_at', 'desc')
            ->get();

        $orderIds = $orders->pluck('id')->toArray();
        $orderItems = DB::table('order_items')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->select('order_items.order_id', 'order_items.quantity', 'order_items.price', 'products.name as product_name')
            ->whereIn('order_items.order_id', $orderIds)
            ->get()
            ->groupBy('order_id');

        foreach ($orders as $order) {
            $order->items = $orderItems->get($order->id, collect());
        }

        $products = DB::table('products')->get();

        return view('customer.orders', compact('orders', 'products', 'user'));
    }

    /**
     * Perbarui data profil, foto avatar, alamat, dan password customer
     */
    public function updateProfile(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name'             => ['required', 'string', 'max:255'],
            'email'            => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone'            => ['nullable', 'string', 'max:30'],
            'address'          => ['nullable', 'string', 'max:1000'],
            'avatar'           => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'current_password' => ['nullable', 'string'],
            'password'         => ['nullable', 'string', 'min:6', 'confirmed'],
        ]);

        $updateData = [
            'name'       => $validated['name'],
            'email'      => $validated['email'],
            'updated_at' => now(),
        ];

        $phoneInput = $validated['phone'] ?? null;
        if (Schema::hasColumn('users', 'phone')) {
            $updateData['phone'] = $phoneInput;
        }
        if (Schema::hasColumn('users', 'no_hp')) {
            $updateData['no_hp'] = $phoneInput;
        }
        if (Schema::hasColumn('users', 'whatsapp')) {
            $updateData['whatsapp'] = $phoneInput;
        }

        $addressInput = $validated['address'] ?? null;
        if (Schema::hasColumn('users', 'alamat')) {
            $updateData['alamat'] = $addressInput;
        }
        if (Schema::hasColumn('users', 'address')) {
            $updateData['address'] = $addressInput;
        }

        if ($request->hasFile('avatar') && $request->file('avatar')->isValid() && Schema::hasColumn('users', 'avatar')) {
            $currentAvatar = $user->avatar ?? null;
            if (!empty($currentAvatar) && Storage::disk('public')->exists($currentAvatar)) {
                Storage::disk('public')->delete($currentAvatar);
            }
            $updateData['avatar'] = $request->file('avatar')->store('avatars', 'public');
        }

        if ($request->filled('password')) {
            if (empty($validated['current_password']) || !Hash::check($validated['current_password'], $user->password)) {
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['current_password' => 'Password saat ini tidak sesuai.']);
            }
            $updateData['password'] = Hash::make($validated['password']);
        }

        DB::table('users')
            ->where('id', $user->id)
            ->update($updateData);

        return redirect()->route('customer.profile')
            ->with('success', 'Profil akun berhasil diperbarui!');
    }

    /**
     * Proses Pembuatan Pesanan Baru dari Keranjang Katalog
     */
    public function storeOrder(Request $request)
    {
        $request->validate([
            'cart_items'       => 'required|string',
            'whatsapp_phone'   => 'required|string|max:30',
            'shipping_address' => 'required|string|max:500',
            'payment_method'   => 'required|in:cod,qris',
            'payment_proof'    => 'required_if:payment_method,qris|nullable|file|mimes:jpeg,png,jpg,webp,jfif|max:4096',
            'notes'            => 'nullable|string|max:255',
            'shipping_cost'    => 'nullable|numeric|min:0',
            'redeem_points'    => 'nullable|integer|min:0',
            'voucher_code'     => 'nullable|string|max:50',
        ], [
            'cart_items.required'         => 'Keranjang masih kosong. Silakan tambahkan produk terlebih dahulu.',
            'whatsapp_phone.required'     => 'Nomor HP WhatsApp wajib diisi untuk verifikasi pembayaran.',
            'payment_proof.required_if' => 'Anda wajib mengunggah bukti pembayaran (screenshot) untuk metode QRIS.',
        ]);

        $items = json_decode($request->input('cart_items'), true);
        if (!is_array($items) || count($items) === 0) {
            return back()->withErrors([
                'cart_items' => 'Keranjang masih kosong. Silakan tambahkan minimal 1 varian produk.'
            ])->withInput();
        }

        $subtotal = 0;
        $totalQty = 0;
        $variantSummary = [];

        foreach ($items as $item) {
            $qty = max(1, (int) ($item['qty'] ?? 1));
            $price = max(0, (int) ($item['price'] ?? 0));
            $subtotal += $price * $qty;
            $totalQty += $qty;
            $sizeLabel = strtoupper($item['sizeLabel'] ?? ($item['size'] ?? 'MEDIUM'));
            $variantSummary[] = ($item['name'] ?? 'Produk') . " ({$sizeLabel} x{$qty})";
        }

        $shippingFee = max(0, (int) $request->input('shipping_cost', 0));
        $grossTotal = $subtotal + $shippingFee;

        $loyaltySetting = Schema::hasTable('loyalty_settings')
            ? DB::table('loyalty_settings')->orderByDesc('id')->first()
            : null;

        $pointsActive = $loyaltySetting ? (bool) ($loyaltySetting->is_points_active ?? true) : true;
        $pointsPerItem = $loyaltySetting ? max(0, (int) ($loyaltySetting->points_per_item ?? 1)) : 1;
        $rupiahPerPoint = $loyaltySetting ? max(1, (int) ($loyaltySetting->rupiah_per_point ?? 1)) : 1;
        $minRedeemPoints = $loyaltySetting ? max(1, (int) ($loyaltySetting->min_redeem_points ?? 1)) : 1;

        $proofPath = null;
        $proofHash = null;

        if ($request->hasFile('payment_proof')) {
            $file = $request->file('payment_proof');
            $proofHash = md5_file($file->getRealPath());

            $isDuplicate = DB::table('orders')->where('proof_hash', $proofHash)->exists();
            if ($isDuplicate) {
                return back()->withErrors([
                    'payment_proof' => 'Bukti pembayaran ini sudah pernah digunakan sebelumnya! Harap unggah screenshot pembayaran terbaru.'
                ])->withInput();
            }

            $proofPath = $file->store('payment_proofs', 'public');
        }

        $whatsappPhone = trim((string) $request->input('whatsapp_phone'));
        $initialStatus = ($request->payment_method === 'qris') ? 'menunggu_verifikasi' : 'diproses';
        $voucherCodeInput = strtoupper(trim((string) $request->input('voucher_code', '')));
        $requestedPoints = max(0, (int) $request->input('redeem_points', 0));

        DB::beginTransaction();
        try {
            $user = DB::table('users')->where('id', Auth::id())->lockForUpdate()->first();
            $availablePoints = (int) ($user->points ?? 0);

            $pointsUsed = 0;
            if ($pointsActive && $requestedPoints > 0) {
                if ($requestedPoints < $minRedeemPoints) {
                    DB::rollBack();
                    return back()->withErrors([
                        'redeem_points' => "Minimal penukaran adalah {$minRedeemPoints} poin."
                    ])->withInput();
                }
                if ($requestedPoints > $availablePoints) {
                    DB::rollBack();
                    return back()->withErrors([
                        'redeem_points' => 'Poin yang ingin ditukar melebihi saldo poin Anda.'
                    ])->withInput();
                }

                $maxPointsByTotal = (int) floor($grossTotal / $rupiahPerPoint);
                $pointsUsed = min($requestedPoints, $availablePoints, $maxPointsByTotal);
            }

            $pointsDiscount = $pointsUsed * $rupiahPerPoint;

            $voucherDiscount = 0;
            $appliedVoucherCode = null;
            $claimedVoucherId = null;

            if ($voucherCodeInput !== '') {
                $userVoucher = Schema::hasTable('user_vouchers')
                    ? DB::table('user_vouchers')
                        ->where('user_id', Auth::id())
                        ->where('code', $voucherCodeInput)
                        ->where('is_used', 0)
                        ->lockForUpdate()
                        ->first()
                    : null;

                if (!$userVoucher) {
                    DB::rollBack();
                    return back()->withErrors([
                        'voucher_code' => 'Voucher belum ditukarkan, sudah terpakai, atau tidak aktif.'
                    ])->withInput();
                }

                if ($subtotal < (int) ($userVoucher->min_order_amount ?? 0)) {
                    DB::rollBack();
                    return back()->withErrors([
                        'voucher_code' => 'Minimal belanja untuk voucher ini adalah Rp ' . number_format((int) $userVoucher->min_order_amount, 0, ',', '.') . '.'
                    ])->withInput();
                }

                $remainingAfterPoints = max(0, $grossTotal - $pointsDiscount);

                if ($userVoucher->discount_type === 'percent') {
                    $voucherDiscount = (int) floor(($subtotal * (int) $userVoucher->discount_value) / 100);
                    if (!empty($userVoucher->max_discount)) {
                        $voucherDiscount = min($voucherDiscount, (int) $userVoucher->max_discount);
                    }
                } else {
                    $voucherDiscount = (int) $userVoucher->discount_value;
                }

                $voucherDiscount = min($voucherDiscount, $remainingAfterPoints);
                $appliedVoucherCode = $userVoucher->code;
                $claimedVoucherId = $userVoucher->id;
            }

            $totalPrice = max(0, $grossTotal - $pointsDiscount - $voucherDiscount);

            // Poin baru akan masuk saat status pesanan lunas/selesai, bukan saat memesan
            $earnedPoints = $pointsActive ? ($totalQty * $pointsPerItem) : 0;

            $extraNotes = [];
            if ($pointsUsed > 0) {
                $extraNotes[] = "Tukar {$pointsUsed} Poin (-Rp " . number_format($pointsDiscount, 0, ',', '.') . ')';
            }
            if ($appliedVoucherCode) {
                $extraNotes[] = "Voucher {$appliedVoucherCode} (-Rp " . number_format($voucherDiscount, 0, ',', '.') . ')';
            }
            if ($earnedPoints > 0) {
                $extraNotes[] = "Potensi +{$earnedPoints} Poin (masuk saat lunas)";
            }
            $promoSummaryText = count($extraNotes) ? ' [' . implode(' | ', $extraNotes) . ']' : '';
            $notesCombined = '[' . implode(', ', $variantSummary) . '] (WA: ' . $whatsappPhone . ')' . $promoSummaryText . ' ' . ($request->notes ?? '');

            $orderInsertData = [
                'user_id'          => Auth::id(),
                'total_price'      => $totalPrice,
                'status'           => $initialStatus,
                'payment_method'   => $request->payment_method,
                'payment_proof'    => $proofPath,
                'proof_hash'       => $proofHash,
                'shipping_address' => $request->shipping_address,
                'notes'            => trim($notesCombined),
                'created_at'       => now(),
                'updated_at'       => now(),
            ];

            if (Schema::hasColumn('orders', 'whatsapp_phone')) {
                $orderInsertData['whatsapp_phone'] = $whatsappPhone;
            } elseif (Schema::hasColumn('orders', 'no_hp')) {
                $orderInsertData['no_hp'] = $whatsappPhone;
            } elseif (Schema::hasColumn('orders', 'phone')) {
                $orderInsertData['phone'] = $whatsappPhone;
            }

            if (Schema::hasColumn('orders', 'points_used')) {
                $orderInsertData['points_used'] = $pointsUsed;
            }
            if (Schema::hasColumn('orders', 'points_earned')) {
                $orderInsertData['points_earned'] = $earnedPoints;
            }
            if (Schema::hasColumn('orders', 'points_awarded')) {
                $orderInsertData['points_awarded'] = 0;
            }

            $orderId = DB::table('orders')->insertGetId($orderInsertData);

            if ($claimedVoucherId && Schema::hasTable('user_vouchers')) {
                DB::table('user_vouchers')
                    ->where('id', $claimedVoucherId)
                    ->update([
                        'is_used'       => 1,
                        'used_at'       => now(),
                        'used_order_id' => $orderId,
                        'updated_at'    => now(),
                    ]);
            }

            foreach ($items as $item) {
                $productId = (int) ($item['id'] ?? 0);
                $qty = max(1, (int) ($item['qty'] ?? 1));
                $unitPrice = max(0, (int) ($item['price'] ?? 0));

                $product = DB::table('products')->where('id', $productId)->lockForUpdate()->first();
                if ($product) {
                    DB::table('order_items')->insert([
                        'order_id'   => $orderId,
                        'product_id' => $product->id,
                        'quantity'   => $qty,
                        'price'      => $unitPrice,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $currentStock = (int) ($product->stock ?? 25);
                    $newStock = max(0, $currentStock - $qty);
                    DB::table('products')->where('id', $product->id)->update([
                        'stock'      => $newStock,
                        'updated_at' => now(),
                    ]);
                }
            }

            if ($user) {
                $userUpdate = [];
                if (Schema::hasColumn('users', 'points') && $pointsUsed > 0) {
                    $userUpdate['points'] = max(0, $availablePoints - $pointsUsed);
                }
                if (Schema::hasColumn('users', 'no_hp') && empty($user->no_hp) && $whatsappPhone !== '') {
                    $userUpdate['no_hp'] = $whatsappPhone;
                }
                if (!empty($userUpdate)) {
                    if (Schema::hasColumn('users', 'updated_at')) {
                        $userUpdate['updated_at'] = now();
                    }
                    DB::table('users')->where('id', $user->id)->update($userUpdate);
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->withErrors([
                'order' => 'Terjadi kesalahan saat menyimpan pesanan: ' . $e->getMessage()
            ])->withInput();
        }

        $successMessage = ($request->payment_method === 'qris')
            ? 'Pesanan berhasil dibuat! Pembayaran QRIS sedang diverifikasi; poin baru akan masuk setelah pesanan lunas/selesai.'
            : 'Pesanan COD berhasil dibuat! Pesanan sedang diproses dan poin baru akan masuk setelah pesanan lunas/selesai.';

        return redirect()->route('customer.orders.index')->with('success', $successMessage);
    }
}