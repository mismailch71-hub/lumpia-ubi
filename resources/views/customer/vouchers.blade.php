<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Voucher &amp; Tukar Poin - Lumpia Ubi</title>
    <link rel="stylesheet" href="{{ asset('css/admin-style.css') }}?v={{ time() }}">
    <link rel="stylesheet" href="{{ asset('css/courier-style.css') }}?v={{ time() }}">
    <link rel="stylesheet" href="{{ asset('css/customer-style.css') }}?v={{ time() }}">
</head>
<body class="admin-body">

    @php
        $currentUser = $user ?? auth()->user();
        $userPoints = (int) ($currentUser->points ?? 0);
    @endphp

    <div class="mobile-top-header">
        <span>Lumbi Uwuu Store</span>
    </div>

    <aside class="sidebar">
        <div>
            <div class="sidebar-brand">
                <img src="{{ asset('images/logo-lumbi.jpeg') }}"
                     onerror="if (this.src.endsWith('.jpeg')) { this.src='{{ asset('images/logo-lumbi.jpg') }}'; } else if (this.src.endsWith('.jpg')) { this.src='{{ asset('images/logo-lumbi.png') }}'; }"
                     alt="Logo Lumbi Uwuu"
                     class="admin-brand-logo">
                <span class="admin-brand-text">Lumbi Uwuu Store</span>
            </div>
            <ul class="sidebar-menu">
                <li><a href="{{ route('customer.orders.index') }}" class="{{ request()->routeIs('customer.orders.*') ? 'active' : '' }}">Pesanan</a></li>
                <li><a href="{{ route('customer.catalog') }}" class="{{ request()->routeIs('customer.catalog') ? 'active' : '' }}">Katalog</a></li>
                <li><a href="{{ route('customer.vouchers.index') }}" class="{{ request()->routeIs('customer.vouchers.*') ? 'active' : '' }}">Voucher</a></li>
                <li>
                    <a href="{{ \Illuminate\Support\Facades\Route::has('customer.profile') ? route('customer.profile') : '#profil-section' }}"
                       class="{{ request()->routeIs('customer.profile') ? 'active' : '' }}"
                       onclick="openProfileModalIfNeeded(event)">
                        Profil
                    </a>
                </li>
            </ul>
        </div>

        <form action="{{ route('logout') }}" method="POST">
            @csrf
            <button type="submit" class="btn-logout">Logout</button>
        </form>
    </aside>

    <main class="main-content">
        <div class="header-flex">
            <div class="header-title">
                <h2>Voucher &amp; Tukar Poin</h2>
                <p>Tukarkan poin kamu menjadi voucher diskon. Setiap voucher hanya bisa digunakan 1 kali saat pembayaran.</p>
            </div>

            <div class="customer-header-actions">
                <span class="points-badge">Poin Kamu: {{ $userPoints }} Poin</span>
                <button type="button" id="btnToggleLayout" class="btn-layout-toggle" onclick="toggleSidebarPosition()">
                    Pindah Menu ke Bawah
                </button>
            </div>
        </div>

        <div id="insufficientPointsAlert" class="customer-error-box customer-alert-gap" style="display: none;"></div>

        @if(session('success'))
            <div class="alert-success-custom customer-alert-gap">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="customer-error-box customer-alert-gap">
                <strong>Poin tidak cukup:</strong> {{ session('error') }}
            </div>
        @endif

        <div class="section-box">
            <h3>Tukar Poin Menjadi Voucher</h3>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Kode Voucher</th>
                            <th>Potongan</th>
                            <th>Min. Belanja</th>
                            <th>Biaya Tukar</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($availableVouchers as $v)
                            @php
                                $cost = (int) ($v->points_cost ?? 10);
                            @endphp
                            <tr>
                                <td><strong>{{ $v->code }}</strong></td>
                                <td>
                                    @if($v->discount_type === 'percent')
                                        Diskon {{ $v->discount_value }}%
                                        @if(!empty($v->max_discount))
                                            (Maks Rp {{ number_format($v->max_discount, 0, ',', '.') }})
                                        @endif
                                    @else
                                        Potongan Rp {{ number_format($v->discount_value, 0, ',', '.') }}
                                    @endif
                                </td>
                                <td>Rp {{ number_format($v->min_order_amount ?? 0, 0, ',', '.') }}</td>
                                <td><strong>{{ $cost }} Poin</strong></td>
                                <td>
                                    <form action="{{ route('customer.vouchers.redeem', $v->id) }}" method="POST"
                                          onsubmit="return checkPointsBeforeRedeem(event, {{ $userPoints }}, {{ $cost }}, '{{ addslashes($v->code) }}');">
                                        @csrf
                                        <button type="submit" class="btn-submit-small btn-online">
                                            Tukar Poin
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="admin-table-empty">Belum ada voucher yang bisa ditukar saat ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="section-box" style="margin-top: 24px;">
            <h3>Voucher Saya (Aktif &amp; Tidak Aktif — Sekali Pakai)</h3>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Kode Voucher</th>
                            <th>Potongan</th>
                            <th>Min. Belanja</th>
                            <th>Status</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($myVouchers as $mv)
                            @php
                                $isUsed = (int) ($mv->is_used ?? 0) === 1;
                            @endphp
                            <tr>
                                <td><strong>{{ $mv->code }}</strong></td>
                                <td>
                                    @if($mv->discount_type === 'percent')
                                        Diskon {{ $mv->discount_value }}%
                                        @if(!empty($mv->max_discount))
                                            (Maks Rp {{ number_format($mv->max_discount, 0, ',', '.') }})
                                        @endif
                                    @else
                                        Potongan Rp {{ number_format($mv->discount_value, 0, ',', '.') }}
                                    @endif
                                </td>
                                <td>Rp {{ number_format($mv->min_order_amount ?? 0, 0, ',', '.') }}</td>
                                <td>
                                    @if(!$isUsed)
                                        <span class="badge-order badge-success">Aktif</span>
                                    @else
                                        <span class="badge-order badge-canceled">Tidak Aktif</span>
                                    @endif
                                </td>
                                <td>
                                    @if(!$isUsed)
                                        Siap dipakai 1 kali saat pembayaran di Katalog
                                    @else
                                        Sudah digunakan{{ !empty($mv->used_order_id) ? ' pada #ORD-' . $mv->used_order_id : '' }}
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="admin-table-empty">Kamu belum memiliki voucher. Tukarkan poin di tabel atas.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <script src="{{ asset('js/customer-script.js') }}?v={{ time() }}"></script>
    <script>
        function checkPointsBeforeRedeem(event, currentPoints, pointsCost, voucherCode) {
            const pts = Number(currentPoints || 0);
            const cost = Number(pointsCost || 0);
            if (pts < cost) {
                event.preventDefault();
                const kurang = cost - pts;
                const pesan = 'Poin tidak cukup! Saldo kamu ' + pts + ' poin, butuh ' + cost + ' poin untuk menukar voucher ' + voucherCode + ' (kurang ' + kurang + ' poin).';
                const alertBox = document.getElementById('insufficientPointsAlert');
                if (alertBox) {
                    alertBox.innerHTML = '<strong>Poin tidak cukup:</strong> ' + pesan;
                    alertBox.style.display = 'block';
                    alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
                alert(pesan);
                return false;
            }
            return true;
        }
    </script>
</body>
</html>