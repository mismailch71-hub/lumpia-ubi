<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Menu Promo, Poin &amp; Voucher - Lumbi Uwuu Store</title>
    <link rel="stylesheet" href="{{ asset('css/admin-style.css') }}?v={{ time() }}">
</head>
<body class="admin-body">

    <aside class="sidebar">
        <div>
            <div class="sidebar-brand admin-brand-box">
                <img src="{{ asset('images/logo-lumbi.jpeg') }}"
                     onerror="if (this.src.endsWith('.jpeg')) { this.src='{{ asset('images/logo-lumbi.jpg') }}'; } else if (this.src.endsWith('.jpg')) { this.src='{{ asset('images/logo-lumbi.png') }}'; }"
                     alt="Logo Lumbi Uwuu"
                     class="admin-brand-logo">
                <span class="admin-brand-text">Admin Lumbi Uwuu</span>
            </div>
            <ul class="sidebar-menu">
                <li><a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">Dashboard</a></li>
                <li><a href="{{ route('admin.orders.index') }}" class="{{ request()->routeIs('admin.orders.*') ? 'active' : '' }}">Kelola Pesanan</a></li>
                <li><a href="{{ route('admin.products.index') }}" class="{{ request()->routeIs('admin.products.*') ? 'active' : '' }}">Kelola Produk</a></li>
                <li><a href="{{ route('admin.expenses.index') }}" class="{{ request()->routeIs('admin.expenses.*') ? 'active' : '' }}">Pengeluaran</a></li>
                <li><a href="{{ route('admin.promos.index') }}" class="{{ request()->routeIs('admin.promos.*') ? 'active' : '' }}">Promo</a></li>
                <li><a href="{{ route('admin.reviews.index') }}" class="{{ request()->routeIs('admin.reviews.*') ? 'active' : '' }}">Ulasan &amp; Rating</a></li>
                <li><a href="{{ route('admin.couriers.index') }}" class="{{ request()->routeIs('admin.couriers.*') ? 'active' : '' }}">Daftar Kurir</a></li>
                <li><a href="{{ route('admin.customers.index') }}" class="{{ request()->routeIs('admin.customers.*') ? 'active' : '' }}">Data Customer</a></li>
                <li><a href="{{ route('admin.reports.index') }}" class="{{ request()->routeIs('admin.reports.*') ? 'active' : '' }}">Laporan</a></li>
            </ul>
        </div>

        <form action="{{ route('logout') }}" method="POST">
            @csrf
            <button type="submit" class="btn-logout">Logout</button>
        </form>
    </aside>

    <main class="main-content">
        <div class="header-title">
            <h2>Pemberitahuan &amp; Pengaturan Promo</h2>
            <p>Kelola informasi promo, aturan poin loyalitas (1 poin = Rp 1 setelah pembayaran lunas), serta kode voucher.</p>
        </div>

        @if(session('success'))
            <div class="alert-success admin-alert-spacing">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="admin-alert-error admin-alert-spacing">
                {{ session('error') }}
            </div>
        @endif

        @if($errors->any())
            <div class="admin-alert-error admin-alert-spacing">
                <ul class="admin-error-list">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="section-box promo-section-card">
            <h3>Form Promo &amp; Pengaturan Poin</h3>
            <form action="{{ route('admin.promos.store') }}" method="POST" id="adminPromoForm">
                @csrf
                <div class="form-group promo-form-group">
                    <label for="adminPromoTitle">Judul Promo</label>
                    <input type="text"
                           id="adminPromoTitle"
                           name="title"
                           class="form-control"
                           value="{{ old('title', $promo->title ?? 'Ongkir Rp 0 Area Kampus Unram & Poin Loyalitas (1 Poin = Rp 1)') }}"
                           required>
                </div>

                <div class="form-group promo-form-group">
                    <label for="adminPromoDesc">Keterangan Promo</label>
                    <textarea id="adminPromoDesc"
                              name="description"
                              rows="3"
                              class="form-control"
                              required>{{ old('description', $promo->description ?? 'Pesan Coklat, Keju, dan Mix dalam satu keranjang dengan ongkir area Kampus Unram Rp 0 (luar Unram Rp 1.000/km). Poin didapat setelah pembayaran lunas dengan 1 produk sama dengan 1 poin (1 poin = Rp 1) dan dapat digunakan sebagai potongan saat checkout.') }}</textarea>
                </div>

                <div class="form-group promo-form-group">
                    <label for="adminPromoStatus">Status Promo</label>
                    <select id="adminPromoStatus" name="is_active" class="form-control">
                        <option value="1" {{ (int) old('is_active', $promo->is_active ?? 1) === 1 ? 'selected' : '' }}>Aktif</option>
                        <option value="0" {{ (int) old('is_active', $promo->is_active ?? 1) === 0 ? 'selected' : '' }}>Nonaktif</option>
                    </select>
                </div>

                <hr class="promo-divider">
                <h4>Pengaturan Poin Loyalitas</h4>

                <div class="promo-grid-spacing">
                    <div class="form-group">
                        <label for="pointsPerItem">Poin per Produk Terjual</label>
                        <input type="number" id="pointsPerItem" name="points_per_item" min="0" max="100" class="form-control"
                               value="{{ old('points_per_item', $loyaltySetting->points_per_item ?? 1) }}">
                    </div>

                    <div class="form-group">
                        <label for="rupiahPerPoint">Nilai Tukar 1 Poin (Rp)</label>
                        <input type="number" id="rupiahPerPoint" name="rupiah_per_point" min="1" max="100000" class="form-control"
                               value="{{ old('rupiah_per_point', $loyaltySetting->rupiah_per_point ?? 1) }}">
                    </div>

                    <div class="form-group">
                        <label for="minRedeemPoints">Minimal Tukar Poin</label>
                        <input type="number" id="minRedeemPoints" name="min_redeem_points" min="1" max="100000" class="form-control"
                               value="{{ old('min_redeem_points', $loyaltySetting->min_redeem_points ?? 1) }}">
                    </div>

                    <div class="form-group">
                        <label for="isPointsActive">Status Poin</label>
                        <select id="isPointsActive" name="is_points_active" class="form-control">
                            <option value="1" {{ (int) old('is_points_active', $loyaltySetting->is_points_active ?? 1) === 1 ? 'selected' : '' }}>Aktif</option>
                            <option value="0" {{ (int) old('is_points_active', $loyaltySetting->is_points_active ?? 1) === 0 ? 'selected' : '' }}>Nonaktif</option>
                        </select>
                    </div>
                </div>

                <div class="modal-footer-actions promo-actions-spaced">
                    <button type="submit" class="btn-submit-small">Simpan Promo &amp; Poin</button>
                </div>
            </form>
        </div>

        <div class="section-box promo-section-card voucher-card-spaced">
            <h3>Tambah Voucher Diskon</h3>
            <form action="{{ route('admin.promos.vouchers.store') }}" method="POST">
                @csrf
                <div class="promo-grid-spacing">
                    <div class="form-group">
                        <label for="voucherCode">Kode Voucher</label>
                        <input type="text" id="voucherCode" name="code" class="form-control" placeholder="Contoh: LUMBI5RB" value="{{ old('code') }}" required>
                    </div>

                    <div class="form-group">
                        <label for="discountType">Tipe Diskon</label>
                        <select id="discountType" name="discount_type" class="form-control">
                            <option value="fixed" {{ old('discount_type') === 'fixed' ? 'selected' : '' }}>Potongan Rupiah (Rp)</option>
                            <option value="percent" {{ old('discount_type') === 'percent' ? 'selected' : '' }}>Persentase (%)</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="discountValue">Nilai Diskon</label>
                        <input type="number" id="discountValue" name="discount_value" min="1" class="form-control" placeholder="Contoh: 5000 atau 10" value="{{ old('discount_value') }}" required>
                    </div>

                    <div class="form-group">
                        <label for="pointsCost">Biaya Tukar (Poin)</label>
                        <input type="number" id="pointsCost" name="points_cost" min="1" max="100000" class="form-control" value="{{ old('points_cost', 10) }}" required>
                    </div>

                    <div class="form-group">
                        <label for="minOrderAmount">Minimal Belanja (Rp)</label>
                        <input type="number" id="minOrderAmount" name="min_order_amount" min="0" class="form-control" value="{{ old('min_order_amount', 0) }}">
                    </div>

                    <div class="form-group">
                        <label for="maxDiscount">Maks. Diskon % (Opsional)</label>
                        <input type="number" id="maxDiscount" name="max_discount" min="1" class="form-control" value="{{ old('max_discount') }}">
                    </div>

                    <div class="form-group">
                        <label for="voucherActive">Status</label>
                        <select id="voucherActive" name="is_active" class="form-control">
                            <option value="1" selected>Aktif</option>
                            <option value="0">Nonaktif</option>
                        </select>
                    </div>
                </div>

                <div class="modal-footer-actions promo-actions-spaced">
                    <button type="submit" class="btn-submit-small">Tambah Voucher</button>
                </div>
            </form>

            <div class="table-responsive voucher-table-wrap">
                <table class="data-table voucher-table">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Diskon</th>
                            <th>Biaya Tukar</th>
                            <th>Min. Belanja</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($vouchers as $voucher)
                            <tr>
                                <td><strong>{{ $voucher->code }}</strong></td>
                                <td>
                                    @if($voucher->discount_type === 'percent')
                                        {{ $voucher->discount_value }}%
                                        @if(!empty($voucher->max_discount))
                                            (Maks Rp {{ number_format($voucher->max_discount, 0, ',', '.') }})
                                        @endif
                                    @else
                                        Rp {{ number_format($voucher->discount_value, 0, ',', '.') }}
                                    @endif
                                </td>
                                <td>{{ (int) ($voucher->points_cost ?? 10) }} Poin</td>
                                <td>Rp {{ number_format($voucher->min_order_amount ?? 0, 0, ',', '.') }}</td>
                                <td>{{ (int) ($voucher->is_active ?? 0) === 1 ? 'Aktif' : 'Nonaktif' }}</td>
                                <td>
                                    <form action="{{ route('admin.promos.vouchers.destroy', $voucher->id) }}" method="POST" class="js-confirm-delete-voucher">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-delete-small">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="voucher-empty-cell">Belum ada voucher terdaftar.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <script src="{{ asset('js/admin-script.js') }}?v={{ time() }}"></script>
</body>
</html>