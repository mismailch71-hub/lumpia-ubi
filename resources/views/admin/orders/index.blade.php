<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pesanan - Lumpia Ubi Admin</title>
    <link rel="stylesheet" href="{{ asset('css/admin-style.css') }}?v={{ time() }}">
</head>
<body class="admin-body">

    <!-- SIDEBAR NAVIGASI TUNGGAL -->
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

    <!-- KONTEN UTAMA TUNGGAL -->
    <main class="main-content">
        <div class="header-title">
            <h2>Kelola Pesanan Customer</h2>
            <p>Verifikasi bukti pembayaran QRIS, atur penugasan kurir, dan pantau status transaksi pemesanan.</p>
        </div>

        @if(session('success'))
            <div class="alert-success">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="admin-alert-error">
                {{ session('error') }}
            </div>
        @endif

        <div class="section-box">
            <!-- BARIS FILTER & CARI -->
            <div class="orders-filter-bar">
                <h3 class="orders-filter-title">Daftar Seluruh Pesanan Masuk</h3>

                <form action="{{ route('admin.orders.index') }}" method="GET" class="orders-filter-form">
                    <input type="text"
                           name="search"
                           class="orders-search-input"
                           placeholder="Cari customer / ID..."
                           value="{{ request('search') }}">

                    <select name="status" class="orders-status-select" onchange="this.form.submit()">
                        <option value="">-- Semua Status --</option>
                        <option value="menunggu_verifikasi" {{ request('status') == 'menunggu_verifikasi' ? 'selected' : '' }}>Menunggu Verifikasi QRIS</option>
                        <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>Pending</option>
                        <option value="diproses" {{ request('status') == 'diproses' ? 'selected' : '' }}>Diproses</option>
                        <option value="dalam_pengiriman" {{ request('status') == 'dalam_pengiriman' ? 'selected' : '' }}>Dalam Pengiriman</option>
                        <option value="selesai" {{ request('status') == 'selesai' ? 'selected' : '' }}>Selesai</option>
                        <option value="ditolak" {{ request('status') == 'ditolak' ? 'selected' : '' }}>Ditolak</option>
                        <option value="dibatalkan" {{ request('status') == 'dibatalkan' ? 'selected' : '' }}>Dibatalkan</option>
                    </select>

                    <button type="submit" class="btn-submit-small orders-search-btn">Cari</button>

                    @if(request('status') || request('search'))
                        <a href="{{ route('admin.orders.index') }}" class="btn-secondary orders-reset-btn">Reset</a>
                    @endif
                </form>
            </div>

            <!-- TABEL PESANAN RINGKAS -->
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th style="width: 13%;">ID Order</th>
                            <th style="width: 25%;">Customer &amp; Alamat</th>
                            <th style="width: 20%;">Total &amp; Bukti Bayar</th>
                            <th style="width: 14%;">Status</th>
                            <th style="width: 28%;">Verifikasi / Penugasan Kurir</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($orders as $order)
                            <tr>
                                <td>
                                    <strong>#ORD-{{ $order->id }}</strong><br>
                                    <button type="button" class="btn-action-small" onclick="openModal('modal-{{ $order->id }}')">Detail</button>
                                </td>
                                <td>
                                    <strong>{{ $order->customer_name }}</strong><br>
                                    <span class="admin-wa-subtext">{{ $order->shipping_address }}</span>
                                </td>
                                <td>
                                    <strong>Rp {{ number_format($order->total_price, 0, ',', '.') }}</strong><br>
                                    @if(strtolower($order->payment_method) == 'qris')
                                        <span class="admin-pay-badge admin-pay-qris">QRIS</span>
                                        @if(!empty($order->payment_proof))
                                            <div class="admin-proof-row">
                                                <a href="{{ asset('storage/' . $order->payment_proof) }}" target="_blank" title="Klik untuk perbesar bukti QRIS">
                                                    <img src="{{ asset('storage/' . $order->payment_proof) }}"
                                                         alt="Bukti QRIS"
                                                         class="admin-proof-thumb">
                                                </a>
                                                <a href="{{ asset('storage/' . $order->payment_proof) }}" target="_blank" class="admin-proof-link">
                                                    Lihat Bukti
                                                </a>
                                            </div>
                                        @else
                                            <div class="admin-proof-missing">Tanpa bukti</div>
                                        @endif
                                    @else
                                        <span class="admin-pay-badge admin-pay-cod">COD</span>
                                    @endif
                                </td>
                                <td>
                                    @if($order->status == 'menunggu_verifikasi')
                                        <span class="badge-order badge-verify-qris">Cek Bukti QRIS</span>
                                    @elseif($order->status == 'pending')
                                        <span class="badge-order badge-pending">Menunggu Konfirmasi</span>
                                    @elseif($order->status == 'diproses')
                                        <span class="badge-order badge-diproses-info">Diproses</span>
                                    @elseif($order->status == 'dalam_pengiriman')
                                        <span class="badge-order badge-process">Dalam Pengiriman</span>
                                    @elseif($order->status == 'selesai')
                                        <span class="badge-order badge-success">Selesai</span>
                                    @elseif($order->status == 'ditolak')
                                        <span class="badge-order badge-canceled">Bukti Ditolak</span>
                                    @elseif($order->status == 'dibatalkan')
                                        <span class="badge-order badge-canceled">Dibatalkan</span>
                                    @else
                                        <span class="badge-order badge-default-status">{{ ucfirst($order->status) }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if($order->status == 'menunggu_verifikasi')
                                        <div class="admin-action-group">
                                            <form action="{{ route('admin.orders.verify', $order->id) }}" method="POST" onsubmit="return confirm('Yakin saldo QRIS Rp {{ number_format($order->total_price, 0, ',', '.') }} sudah masuk dan bukti valid?')">
                                                @csrf
                                                <button type="submit" class="btn-verify-valid">Valid / Lunas</button>
                                            </form>

                                            <form action="{{ route('admin.orders.reject', $order->id) }}" method="POST" onsubmit="return confirm('Tolak pesanan ini karena bukti pembayaran tidak valid/palsu?')">
                                                @csrf
                                                <button type="submit" class="btn-verify-reject">Tolak</button>
                                            </form>
                                        </div>
                                    @elseif(in_array($order->status, ['ditolak', 'dibatalkan']))
                                        <span class="admin-rejected-label">Pesanan dihentikan</span>
                                    @else
                                        <form action="{{ route('admin.orders.assign-kurir', $order->id) }}" method="POST" class="admin-assign-form">
                                            @csrf
                                            <select name="courier_id" class="admin-assign-select" required>
                                                <option value="">-- Pilih Kurir --</option>
                                                @foreach($couriers as $courier)
                                                    @php
                                                        $cleanCourierName = trim(str_replace(['Kurir ', '(Kurir 1)', '(Kurir 2)', '(Kurir 3)'], '', $courier->name));
                                                    @endphp
                                                    <option value="{{ $courier->id }}" {{ $order->courier_id == $courier->id ? 'selected' : '' }}>
                                                        Kurir {{ $cleanCourierName }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            <button type="submit" class="btn-submit-small admin-assign-btn">
                                                {{ $order->courier_id ? 'Ubah' : 'Tugaskan' }}
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="admin-table-empty">Belum ada pesanan transaksi masuk.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- MODAL POPUP RINCIAN PESANAN & BUKTI TRANSFER -->
    @foreach($orders as $order)
        <div id="modal-{{ $order->id }}" class="modal-overlay">
            <div class="modal-box">
                <div class="modal-header">
                    <h3>Rincian Pesanan #ORD-{{ $order->id }}</h3>
                    <button type="button" class="btn-close-modal" onclick="closeModal('modal-{{ $order->id }}')" aria-label="Tutup">&times;</button>
                </div>
                <div class="modal-body">
                    <p><strong>Customer:</strong> {{ $order->customer_name }} ({{ $order->customer_email }})</p>
                    <p><strong>Alamat Pengiriman:</strong> {{ $order->shipping_address }}</p>
                    <p><strong>Metode Bayar:</strong> {{ strtoupper($order->payment_method ?? 'COD') }}</p>
                    <p><strong>Kurir Pengantar:</strong> {{ $order->courier_name ?? 'Belum Ditugaskan' }}</p>

                    @if(strtolower($order->payment_method) == 'qris' && !empty($order->payment_proof))
                        <div class="product-image-preview-wrap">
                            <div class="admin-wa-subtext"><strong>Bukti Pembayaran QRIS Customer:</strong></div>
                            <a href="{{ asset('storage/' . $order->payment_proof) }}" target="_blank">
                                <img src="{{ asset('storage/' . $order->payment_proof) }}" alt="Bukti Pembayaran" class="product-image-preview">
                            </a>
                            <div>
                                <a href="{{ asset('storage/' . $order->payment_proof) }}" target="_blank" class="admin-proof-link">
                                    Buka Ukuran Penuh di Tab Baru
                                </a>
                            </div>
                        </div>
                    @endif

                    <h4>Produk yang Dipesan:</h4>
                    <table class="item-list-table">
                        <thead>
                            <tr>
                                <th>Nama Produk</th>
                                <th>Jumlah</th>
                                <th>Harga Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($order->items as $item)
                                <tr>
                                    <td>{{ $item->product_name }}</td>
                                    <td>{{ $item->quantity }} Porsi</td>
                                    <td>Rp {{ number_format($item->price * $item->quantity, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="admin-table-empty">Tidak ada rincian item.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>

                    <div class="modal-footer-actions">
                        <strong>Total Pembayaran: Rp {{ number_format($order->total_price, 0, ',', '.') }}</strong>
                    </div>
                </div>
            </div>
        </div>
    @endforeach

    <script src="{{ asset('js/admin-script.js') }}?v={{ time() }}"></script>
    <script src="{{ asset('js/admin-orders.js') }}?v={{ time() }}"></script>
</body>
</html>