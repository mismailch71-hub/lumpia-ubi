<?php

use App\Http\Controllers\Admin\CourierController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Courier\CourierDashboardController;
use App\Http\Controllers\Customer\CustomerOrderController;
use App\Http\Controllers\OrderChatController;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

// 1. Landing Page Publik
Route::get('/', function () {
    $products = Product::where('is_available', true)->get();
    return view('welcome', compact('products'));
});

// 2. Route Autentikasi Manual (Guest)
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

// Persetujuan Login Admin via Email (di luar middleware guest)
Route::get('/admin/login/waiting', [AuthController::class, 'showAdminApprovalWaiting'])
    ->name('admin.login.waiting');
Route::get('/admin/login/status/{token}', [AuthController::class, 'checkAdminApprovalStatus'])
    ->name('admin.login.status');
Route::get('/admin/login/approve/{token}', [AuthController::class, 'approveAdminLogin'])
    ->middleware('signed')
    ->name('admin.login.approve');
Route::get('/admin/login/reject/{token}', [AuthController::class, 'rejectAdminLogin'])
    ->middleware('signed')
    ->name('admin.login.reject');

// Logout
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// 3. Redirect / Dashboard User Berdasarkan Role
Route::get('/dashboard', function () {
    $user = auth()->user();

    if ($user->hasRole('admin')) {
        return redirect()->route('admin.dashboard');
    }

    if ($user->hasRole('kurir')) {
        return redirect()->route('courier.dashboard');
    }

    return redirect()->route('customer.orders.index');
})->middleware('auth')->name('dashboard');

// Group Route Khusus Admin
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {

    // Admin Dashboard
    Route::get('/dashboard', [AdminController::class, 'index'])->name('dashboard');

    // Kelola Pesanan Admin
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::post('/orders/{id}/assign-kurir', [OrderController::class, 'assignKurir'])->name('orders.assign-kurir');
    Route::post('/orders/{id}/update-status', [OrderController::class, 'updateStatus'])->name('orders.update-status');

    // Verifikasi & Tolak Bukti Pembayaran QRIS
    Route::post('/orders/{id}/verify', [OrderController::class, 'verifyPayment'])->name('orders.verify');
    Route::post('/orders/{id}/reject', [OrderController::class, 'rejectPayment'])->name('orders.reject');

    // CRUD Produk Lumpia Ubi
    Route::resource('products', ProductController::class);

    // Menu Promo, Pengaturan Poin & Voucher
    Route::get('/promos', function () {
        $promo = DB::table('promos')->orderByDesc('id')->first();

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

        $vouchers = Schema::hasTable('vouchers')
            ? DB::table('vouchers')->orderByDesc('id')->get()
            : collect();

        return view('admin.promos.index', compact('promo', 'loyaltySetting', 'vouchers'));
    })->name('promos.index');

    Route::post('/promos', function (Request $request) {
        $data = $request->validate([
            'title'             => ['required', 'string', 'max:255'],
            'description'       => ['required', 'string', 'max:1000'],
            'is_active'         => ['required', 'boolean'],
            'points_per_item'   => ['nullable', 'integer', 'min:0', 'max:100'],
            'rupiah_per_point'  => ['nullable', 'integer', 'min:1', 'max:100000'],
            'min_redeem_points' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'is_points_active'  => ['nullable', 'boolean'],
        ]);

        $existing = DB::table('promos')->orderByDesc('id')->first();

        if ($existing) {
            DB::table('promos')
                ->where('id', $existing->id)
                ->update([
                    'title'       => $data['title'],
                    'description' => $data['description'],
                    'is_active'   => (bool) $data['is_active'],
                    'updated_at'  => now(),
                ]);
        } else {
            DB::table('promos')->insert([
                'title'       => $data['title'],
                'description' => $data['description'],
                'is_active'   => (bool) $data['is_active'],
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }

        if (Schema::hasTable('loyalty_settings')) {
            $settingData = [
                'points_per_item'   => (int) ($data['points_per_item'] ?? 1),
                'rupiah_per_point'  => (int) ($data['rupiah_per_point'] ?? 1),
                'min_redeem_points' => (int) ($data['min_redeem_points'] ?? 1),
                'is_points_active'  => $request->has('is_points_active') ? (bool) $request->input('is_points_active') : true,
                'updated_at'        => now(),
            ];

            $existingSetting = DB::table('loyalty_settings')->orderByDesc('id')->first();
            if ($existingSetting) {
                DB::table('loyalty_settings')->where('id', $existingSetting->id)->update($settingData);
            } else {
                $settingData['created_at'] = now();
                DB::table('loyalty_settings')->insert($settingData);
            }
        }

        return redirect()->route('admin.promos.index')->with('success', 'Pengaturan promo & poin berhasil disimpan.');
    })->name('promos.store');

    Route::post('/promos/vouchers', function (Request $request) {
        if (!Schema::hasTable('vouchers')) {
            return redirect()->route('admin.promos.index')->with('error', 'Tabel vouchers belum tersedia. Jalankan migrasi terlebih dahulu.');
        }

        $data = $request->validate([
            'code'             => ['required', 'string', 'max:50', 'unique:vouchers,code'],
            'discount_type'    => ['required', 'in:fixed,percent'],
            'discount_value'   => ['required', 'integer', 'min:1'],
            'points_cost'      => ['nullable', 'integer', 'min:1', 'max:100000'],
            'min_order_amount' => ['nullable', 'integer', 'min:0'],
            'max_discount'     => ['nullable', 'integer', 'min:1'],
            'is_active'        => ['required', 'boolean'],
        ]);

        if ($data['discount_type'] === 'percent' && $data['discount_value'] > 100) {
            return back()->withErrors(['discount_value' => 'Diskon persentase maksimal 100%.'])->withInput();
        }

        $insertData = [
            'code'             => strtoupper(trim($data['code'])),
            'discount_type'    => $data['discount_type'],
            'discount_value'   => (int) $data['discount_value'],
            'min_order_amount' => (int) ($data['min_order_amount'] ?? 0),
            'max_discount'     => $data['discount_type'] === 'percent' ? ($data['max_discount'] ?? null) : null,
            'is_active'        => (bool) $data['is_active'],
            'created_at'       => now(),
            'updated_at'       => now(),
        ];

        if (Schema::hasColumn('vouchers', 'points_cost')) {
            $insertData['points_cost'] = (int) ($data['points_cost'] ?? 10);
        }

        DB::table('vouchers')->insert($insertData);

        return redirect()->route('admin.promos.index')->with('success', 'Voucher baru berhasil ditambahkan.');
    })->name('promos.vouchers.store');

    Route::delete('/promos/vouchers/{id}', function ($id) {
        if (Schema::hasTable('vouchers')) {
            DB::table('vouchers')->where('id', $id)->delete();
        }

        return redirect()->route('admin.promos.index')->with('success', 'Voucher berhasil dihapus.');
    })->name('promos.vouchers.destroy');

    // Menu Ulasan & Rating
    Route::get('/reviews', function () {
        $query = DB::table('orders')
            ->leftJoin('users as customers', 'orders.user_id', '=', 'customers.id')
            ->leftJoin('users as couriers', 'orders.courier_id', '=', 'couriers.id')
            ->select(
                'orders.*',
                'customers.name as customer_name',
                'couriers.name as courier_name'
            );

        $hasRatingCol = Schema::hasColumn('orders', 'rating');
        $hasReviewCol = Schema::hasColumn('orders', 'review');
        $hasUlasanCol = Schema::hasColumn('orders', 'ulasan');

        if ($hasRatingCol || $hasReviewCol || $hasUlasanCol) {
            $query->where(function ($q) use ($hasRatingCol, $hasReviewCol, $hasUlasanCol) {
                $added = false;

                if ($hasRatingCol) {
                    $q->whereNotNull('orders.rating');
                    $added = true;
                }
                if ($hasReviewCol) {
                    $method = $added ? 'orWhere' : 'where';
                    $q->{$method}(function ($sub) {
                        $sub->whereNotNull('orders.review')
                            ->where('orders.review', '!=', '');
                    });
                    $added = true;
                }
                if ($hasUlasanCol) {
                    $method = $added ? 'orWhere' : 'where';
                    $q->{$method}(function ($sub) {
                        $sub->whereNotNull('orders.ulasan')
                            ->where('orders.ulasan', '!=', '');
                    });
                }
            });
        }

        $orders = $query->orderByDesc('orders.id')->get();

        return view('admin.reviews.index', compact('orders'));
    })->name('reviews.index');

    // Kelola Daftar Kurir (Dinamis)
    Route::get('/couriers', [CourierController::class, 'index'])->name('couriers.index');
    Route::post('/couriers', [CourierController::class, 'store'])->name('couriers.store');
    Route::put('/couriers/{id}', function (Request $request, $id) {
        $courier = DB::table('users')->where('id', $id)->first();

        if (! $courier) {
            return redirect()->route('admin.couriers.index')->with('error', 'Data kurir tidak ditemukan.');
        }

        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:150'],
            'email'    => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($id)],
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
        ]);

        $updateData = [
            'name'       => $validated['name'],
            'email'      => $validated['email'],
            'updated_at' => now(),
        ];

        if (! empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        DB::table('users')->where('id', $id)->update($updateData);

        return redirect()->route('admin.couriers.index')->with('success', 'Data kurir berhasil diperbarui.');
    })->name('couriers.update');
    Route::delete('/couriers/{id}', [CourierController::class, 'destroy'])->name('couriers.destroy');

    // Kelola Data Customer (Dinamis)
    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::put('/customers/{id}', function (Request $request, $id) {
        $customer = DB::table('users')->where('id', $id)->first();

        if (! $customer) {
            return redirect()->route('admin.customers.index')->with('error', 'Data customer tidak ditemukan.');
        }

        $hasPhoneCol = Schema::hasColumn('users', 'phone');
        $hasNoHpCol = Schema::hasColumn('users', 'no_hp');
        $hasWaCol = Schema::hasColumn('users', 'whatsapp');

        $rules = [
            'name'     => ['required', 'string', 'max:150'],
            'email'    => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($id)],
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
        ];

        if ($hasPhoneCol || $hasNoHpCol || $hasWaCol) {
            $rules['phone'] = ['nullable', 'string', 'max:30'];
        }

        $validated = $request->validate($rules);

        $updateData = [
            'name'       => $validated['name'],
            'email'      => $validated['email'],
            'updated_at' => now(),
        ];

        if ($hasPhoneCol) {
            $updateData['phone'] = $validated['phone'] ?? null;
        }
        if ($hasNoHpCol) {
            $updateData['no_hp'] = $validated['phone'] ?? null;
        }
        if ($hasWaCol) {
            $updateData['whatsapp'] = $validated['phone'] ?? null;
        }
        if (! empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        DB::table('users')->where('id', $id)->update($updateData);

        return redirect()->route('admin.customers.index')->with('success', 'Data customer berhasil diperbarui.');
    })->name('customers.update');
    Route::delete('/customers/{id}', [CustomerController::class, 'destroy'])->name('customers.destroy');

    // Laporan Penjualan
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');

    // Menu Pengeluaran (Bahan Baku & Biaya Produksi)
    Route::get('/expenses', function (Request $request) {
        $query = DB::table('expenses');

        if ($request->filled('category') && in_array($request->category, ['bahan_baku', 'biaya_produksi'])) {
            $query->where('category', $request->category);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('item_name', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        if ($request->filled('date_from')) {
            $query->whereDate('expense_date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('expense_date', '<=', $request->date_to);
        }

        $expenses = (clone $query)
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->get();

        $filteredTotal = (clone $query)->sum('amount');

        $totalBahanBaku = DB::table('expenses')->where('category', 'bahan_baku')->sum('amount');
        $totalBiayaProduksi = DB::table('expenses')->where('category', 'biaya_produksi')->sum('amount');
        $totalExpenses = $totalBahanBaku + $totalBiayaProduksi;

        return view('admin.expenses.index', compact(
            'expenses',
            'filteredTotal',
            'totalBahanBaku',
            'totalBiayaProduksi',
            'totalExpenses'
        ));
    })->name('expenses.index');

    Route::post('/expenses', function (Request $request) {
        $data = $request->validate([
            'category'     => 'required|in:bahan_baku,biaya_produksi',
            'item_name'    => 'required|string|max:150',
            'amount'       => 'required|numeric|min:1',
            'expense_date' => 'required|date',
            'notes'        => 'nullable|string|max:500',
        ]);

        DB::table('expenses')->insert([
            'category'     => $data['category'],
            'item_name'    => $data['item_name'],
            'amount'       => $data['amount'],
            'expense_date' => $data['expense_date'],
            'notes'        => $data['notes'] ?? null,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        return redirect()->route('admin.expenses.index')->with('success', 'Data pengeluaran berhasil dicatat.');
    })->name('expenses.store');

    Route::delete('/expenses/{id}', function ($id) {
        DB::table('expenses')->where('id', $id)->delete();

        return redirect()->route('admin.expenses.index')->with('success', 'Data pengeluaran dihapus.');
    })->name('expenses.destroy');
});

// Group Route Khusus Kurir
Route::middleware(['auth', 'role:kurir'])->prefix('courier')->name('courier.')->group(function () {
    Route::get('/dashboard', [CourierDashboardController::class, 'index'])->name('dashboard');
    Route::get('/history', [CourierDashboardController::class, 'history'])->name('history');
    Route::delete('/history/{id}', [CourierDashboardController::class, 'destroyHistory'])->name('orders.destroy');
    Route::get('/profile', [CourierDashboardController::class, 'profile'])->name('profile');
    Route::put('/profile/update', [CourierDashboardController::class, 'updateProfile'])->name('profile.update');
    Route::post('/orders/{id}/update-status', [CourierDashboardController::class, 'updateStatus'])->name('orders.update-status');
});

// RUTE KHUSUS CUSTOMER
Route::middleware(['auth', 'role:customer'])->prefix('customer')->name('customer.')->group(function () {
    Route::get('/catalog', [CustomerOrderController::class, 'catalog'])->name('catalog');
    Route::get('/vouchers', [CustomerOrderController::class, 'vouchers'])->name('vouchers.index');
    Route::post('/vouchers/{id}/redeem', [CustomerOrderController::class, 'redeemVoucher'])->name('vouchers.redeem');
    Route::post('/orders/store', [CustomerOrderController::class, 'storeOrder'])->name('orders.store');
    Route::get('/orders', [CustomerOrderController::class, 'index'])->name('orders.index');

    // Simpan Rating & Ulasan Pesanan Customer
    Route::post('/orders/{id}/rating', function (Request $request, $id) {
        $validated = $request->validate([
            'rating'      => ['required', 'integer', 'min:1', 'max:5'],
            'with_review' => ['nullable'],
            'review'      => ['nullable', 'string', 'max:1000'],
            'ulasan'      => ['nullable', 'string', 'max:1000'],
            'comment'     => ['nullable', 'string', 'max:1000'],
        ]);

        $userId = auth()->id();
        $orderQuery = DB::table('orders')->where('id', $id);

        if (Schema::hasColumn('orders', 'user_id')) {
            $orderQuery->where('user_id', $userId);
        } elseif (Schema::hasColumn('orders', 'customer_id')) {
            $orderQuery->where('customer_id', $userId);
        }

        $order = $orderQuery->first();

        if (! $order) {
            return back()->with('error', 'Pesanan tidak ditemukan.');
        }

        $rawReview = trim((string) (
            $validated['review']
            ?? $validated['ulasan']
            ?? $validated['comment']
            ?? ''
        ));

        $withReviewFlag = $request->has('with_review')
            ? $request->boolean('with_review')
            : ($rawReview !== '');

        $reviewText = ($withReviewFlag && $rawReview !== '') ? $rawReview : null;

        $updateData = [];
        if (Schema::hasColumn('orders', 'rating')) {
            $updateData['rating'] = (int) $validated['rating'];
        }
        if (Schema::hasColumn('orders', 'review')) {
            $updateData['review'] = $reviewText;
        }
        if (Schema::hasColumn('orders', 'ulasan')) {
            $updateData['ulasan'] = $reviewText;
        }
        if (Schema::hasColumn('orders', 'updated_at')) {
            $updateData['updated_at'] = now();
        }

        if (! empty($updateData)) {
            DB::table('orders')->where('id', $id)->update($updateData);
        }

        return back()->with('success', 'Rating dan ulasan pesanan #ORD-' . $id . ' berhasil disimpan.');
    })->name('orders.rating');

    // Hapus Riwayat / Pesanan Milik Customer
    Route::delete('/orders/{id}', function ($id) {
        $userId = auth()->id();
        $orderQuery = DB::table('orders')->where('id', $id);

        if (Schema::hasColumn('orders', 'user_id')) {
            $orderQuery->where('user_id', $userId);
        } elseif (Schema::hasColumn('orders', 'customer_id')) {
            $orderQuery->where('customer_id', $userId);
        }

        $order = $orderQuery->first();

        if (! $order) {
            return back()->with('error', 'Pesanan tidak ditemukan.');
        }

        $statusLower = strtolower((string) ($order->status ?? ''));
        $allowedStatuses = [
            'selesai',
            'lunas',
            'diproses',
            'menunggu_verifikasi',
            'pending',
            'dibatalkan',
            'batal',
            'ditolak',
        ];

        if (! in_array($statusLower, $allowedStatuses)) {
            return back()->with('error', 'Pesanan yang sedang dalam pengiriman tidak dapat dihapus.');
        }

        DB::transaction(function () use ($id, $statusLower) {
            if (Schema::hasTable('order_items')) {
                $items = DB::table('order_items')->where('order_id', $id)->get();

                if (
                    ! in_array($statusLower, ['selesai', 'lunas', 'ditolak', 'dibatalkan', 'batal'])
                    && Schema::hasTable('products')
                    && Schema::hasColumn('products', 'stock')
                ) {
                    foreach ($items as $item) {
                        $product = DB::table('products')->where('id', $item->product_id)->lockForUpdate()->first();
                        if ($product) {
                            $productUpdate = [
                                'stock' => (int) ($product->stock ?? 0) + (int) ($item->quantity ?? 0),
                            ];
                            if (Schema::hasColumn('products', 'updated_at')) {
                                $productUpdate['updated_at'] = now();
                            }
                            DB::table('products')->where('id', $product->id)->update($productUpdate);
                        }
                    }
                }

                DB::table('order_items')->where('order_id', $id)->delete();
            }

            if (Schema::hasTable('order_messages')) {
                if (Schema::hasColumn('order_messages', 'order_id')) {
                    DB::table('order_messages')->where('order_id', $id)->delete();
                } elseif (Schema::hasColumn('order_messages', 'id_order')) {
                    DB::table('order_messages')->where('id_order', $id)->delete();
                }
            }

            DB::table('orders')->where('id', $id)->delete();
        });

        return back()->with('success', 'Pesanan #ORD-' . $id . ' berhasil dihapus.');
    })->name('orders.destroy');

    Route::get('/profile', function () {
        return view('customer.profile', ['user' => auth()->user()]);
    })->name('profile');

    Route::put('/profile', [CustomerOrderController::class, 'updateProfile'])->name('profile.update');
});

Route::middleware('auth')->group(function () {
    Route::get('/orders/{orderId}/chat', [OrderChatController::class, 'index'])->name('orders.chat.index');
    Route::post('/orders/{orderId}/chat', [OrderChatController::class, 'store'])->name('orders.chat.store');
});