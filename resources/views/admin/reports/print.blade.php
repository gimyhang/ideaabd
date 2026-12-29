<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>বিক্রি ও ভিজিটরের প্রতিবেদন — আইডিয়া প্রকাশন</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f8fafc;
            color: #1e293b;
            padding: 20px;
        }
        .report-container {
            max-width: 900px;
            margin: 0 auto;
            background: #fff;
            padding: 35px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }
        .header-logo {
            font-weight: 800;
            font-size: 24px;
            color: #0066cc;
        }
        .stat-card {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 12px 16px;
            background: #f8fafc;
        }
        .table th {
            background-color: #f1f5f9;
            font-size: 13px;
            text-transform: uppercase;
        }
        @media print {
            body {
                background: #fff;
                padding: 0;
            }
            .report-container {
                box-shadow: none;
                padding: 0;
                max-width: 100%;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body>

<div class="report-container">
    
    <!-- Action Bar (hidden in print) -->
    <div class="d-flex align-items-center justify-content-between mb-4 pb-3 border-bottom no-print">
        <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
            ড্যাশবোর্ডে ফিরুন
        </a>
        <div class="d-flex gap-2">
            <button onclick="window.print()" class="btn btn-primary btn-sm rounded-pill px-3 fw-bold shadow-xs">
                প্রিন্ট / PDF রাখুন
            </button>
        </div>
    </div>

    <!-- Letterhead -->
    <div class="row align-items-center mb-4 pb-3 border-bottom">
        <div class="col-7">
            <div class="header-logo mb-1">আইডিয়া প্রকাশন</div>
            <div class="text-muted small">বই বিক্রি ও প্রকাশনা</div>
            <div class="text-muted small">Website: ideaabd.com | Phone: 01558712810</div>
        </div>
        <div class="col-5 text-end">
            <h5 class="fw-bold text-dark mb-1">সার্বিক প্রতিবেদন</h5>
            <div class="badge bg-primary text-white p-1.5 mb-1 rounded-pill">{{ $stats['filter_label'] }}</div>
            <div class="text-muted small">তৈরি: {{ now()->format('d M Y, h:i A') }}</div>
        </div>
    </div>

    <!-- KPI Summary Grid -->
    <div class="row g-3 mb-4">
        <div class="col-3">
            <div class="stat-card">
                <small class="text-muted d-block fw-semibold">মোট বিক্রি</small>
                <h4 class="fw-bold text-primary mb-0 font-monospace">৳{{ number_format($stats['filtered_revenue'], 2) }}</h4>
                <small class="text-success fw-semibold">Online paid: ৳{{ number_format($stats['paid_revenue'], 2) }}</small>
            </div>
        </div>
        <div class="col-3">
            <div class="stat-card">
                <small class="text-muted d-block fw-semibold">মোট অর্ডার</small>
                <h4 class="fw-bold text-dark mb-0 font-monospace">{{ number_format($stats['filtered_orders']) }}</h4>
                <small class="text-muted">পৌঁছেছে: {{ number_format($stats['delivered_orders']) }}</small>
            </div>
        </div>
        <div class="col-3">
            <div class="stat-card">
                <small class="text-muted d-block fw-semibold">মোট পাতা দেখা</small>
                <h4 class="fw-bold text-info mb-0 font-monospace">{{ number_format($stats['visitor']['filtered_views']) }}</h4>
                <small class="text-muted">আজ: {{ number_format($stats['visitor']['today_views']) }} views</small>
            </div>
        </div>
        <div class="col-3">
            <div class="stat-card">
                <small class="text-muted d-block fw-semibold">আলাদা ভিজিটর</small>
                <h4 class="fw-bold text-success mb-0 font-monospace">{{ number_format($stats['visitor']['filtered_uniques']) }}</h4>
                <small class="text-muted">আজ: {{ number_format($stats['visitor']['today_uniques']) }} visitors</small>
            </div>
        </div>
    </div>

    <!-- Payment Gateways Collection Breakdown -->
    <div class="mb-4">
        <h6 class="fw-bold text-dark border-bottom pb-2 mb-3"><i class="fa-solid fa-credit-card me-1.5 text-primary"></i> মাধ্যম ধরে আদায়</h6>
        <div class="table-responsive">
            <table class="table table-bordered align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>পরিশোধের মাধ্যম</th>
                        <th class="text-end">Collected Amount (৳)</th>
                        <th class="text-end">ভাগ (%)</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $totRev = $stats['filtered_revenue'] > 0 ? $stats['filtered_revenue'] : 1;
                        $bkashPct = round(($stats['payment_split']['bkash'] / $totRev) * 100, 1);
                        $nagadPct = round(($stats['payment_split']['nagad'] / $totRev) * 100, 1);
                        $rocketPct = round(($stats['payment_split']['rocket'] / $totRev) * 100, 1);
                        $codPct = round(($stats['payment_split']['cod'] / $totRev) * 100, 1);
                    @endphp
                    <tr>
                        <td><strong>bKash (Mobile Banking)</strong></td>
                        <td class="text-end fw-bold font-monospace">৳{{ number_format($stats['payment_split']['bkash'], 2) }}</td>
                        <td class="text-end font-monospace">{{ $bkashPct }}%</td>
                    </tr>
                    <tr>
                        <td><strong>নগদ (মোবাইল ব্যাংকিং)</strong></td>
                        <td class="text-end fw-bold font-monospace">৳{{ number_format($stats['payment_split']['nagad'], 2) }}</td>
                        <td class="text-end font-monospace">{{ $nagadPct }}%</td>
                    </tr>
                    <tr>
                        <td><strong>রকেট (ডাচ্-বাংলা)</strong></td>
                        <td class="text-end fw-bold font-monospace">৳{{ number_format($stats['payment_split']['rocket'], 2) }}</td>
                        <td class="text-end font-monospace">{{ $rocketPct }}%</td>
                    </tr>
                    <tr>
                        <td><strong>হাতে পেয়ে টাকা</strong></td>
                        <td class="text-end fw-bold font-monospace">৳{{ number_format($stats['payment_split']['cod'], 2) }}</td>
                        <td class="text-end font-monospace">{{ $codPct }}%</td>
                    </tr>
                    @foreach(['upay' => 'উপায়', 'cellfin' => 'সেলফিন', 'card' => 'কার্ড', 'bank' => 'ব্যাংক', 'other' => 'অন্যান্য'] as $key => $word)
                    @if(($stats['payment_split'][$key] ?? 0) > 0)
                    <tr>
                        <td><strong>{{ $word }}</strong></td>
                        <td class="text-end fw-bold font-monospace">৳{{ number_format($stats['payment_split'][$key], 2) }}</td>
                        <td class="text-end font-monospace">{{ round($stats['payment_split'][$key] / $totRev * 100, 1) }}%</td>
                    </tr>
                    @endif
                    @endforeach
                    @if(($stats['invoice_revenue'] ?? 0) > 0)
                    <tr>
                        <td><strong>বিল ও চালান</strong></td>
                        <td class="text-end fw-bold font-monospace">৳{{ number_format($stats['invoice_revenue'], 2) }}</td>
                        <td class="text-end font-monospace">{{ round($stats['invoice_revenue'] / $totRev * 100, 1) }}%</td>
                    </tr>
                    @endif
                    @if (($stats['counter_revenue'] ?? 0) > 0)
                    <tr>
                        <td><strong>Counter &amp; Invoices</strong></td>
                        <td class="text-end fw-bold font-monospace">৳{{ number_format($stats['counter_revenue'], 2) }}</td>
                        <td class="text-end font-monospace">{{ round(($stats['counter_revenue'] / $totRev) * 100, 1) }}%</td>
                    </tr>
                    @endif
                    <tr class="table-light fw-bold">
                        <td>মোট বিক্রি</td>
                        <td class="text-end text-primary font-monospace">৳{{ number_format($stats['filtered_revenue'], 2) }}</td>
                        <td class="text-end font-monospace">100%</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recent Orders in this timeframe -->
    <div class="mb-4">
        <h6 class="fw-bold text-dark border-bottom pb-2 mb-3">শেষ অর্ডারগুলো</h6>
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>অর্ডার নম্বর</th>
                        <th>গ্রাহকের নাম ও ফোন</th>
                        <th>বইয়ের তথ্য</th>
                        <th>পরিশোধ</th>
                        <th class="text-end">মোট টাকা</th>
                        <th>তারিখ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentOrders as $o)
                        <tr>
                            <td><strong>#{{ $o->order_number }}</strong></td>
                            <td>
                                <div class="fw-semibold text-dark">{{ $o->customer_name }}</div>
                                <div class="small text-muted font-monospace">{{ $o->customer_phone }}</div>
                            </td>
                            <td>{{ $o->book?->title ?? 'Book Order' }}</td>
                            <td>
                                <span class="badge bg-light text-dark border text-uppercase rounded-pill px-2">{{ $o->payment_method ?? 'COD' }}</span>
                            </td>
                            <td class="text-end fw-bold font-monospace">৳{{ number_format($o->total_amount, 2) }}</td>
                            <td class="small text-muted">{{ $o->created_at?->format('d/m/Y h:i A') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-3">এ সময়ে কোনো অর্ডার নেই।</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Footer Signature Area -->
    <div class="row mt-5 pt-4 border-top">
        <div class="col-6">
            <div class="text-muted small">কম্পিউটারে তৈরি প্রতিবেদন</div>
            <div class="text-muted small">Idea Prokashon © {{ date('Y') }}</div>
        </div>
        <div class="col-6 text-end">
            <div class="d-inline-block border-top border-dark px-4 pt-1 small fw-bold">
                কর্মকর্তার স্বাক্ষর
            </div>
        </div>
    </div>

</div>

</body>
</html>
