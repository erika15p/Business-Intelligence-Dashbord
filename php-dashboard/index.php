
<?php

$file = __DIR__ . '/hotel_bookings_processed.csv';
$handle = fopen($file, 'r');

if (!$handle) {
    die("Dataset tidak dapat dibuka!");
}

$headers = fgetcsv($handle, 0, ',', '"', '\\');

$targetIndex = array_search('is_canceled', $headers, true);
$yearIndex = array_search('arrival_date_year', $headers, true);
$monthIndex = array_search('arrival_date_month', $headers, true);
$segmentIndex = array_search('market_segment', $headers, true);
$customerIndex = array_search('customer_type', $headers, true);
$countryIndex = array_search('country', $headers, true);
$leadTimeIndex = array_search('lead_time', $headers, true);
$adrIndex = array_search('adr', $headers, true);

$requiredIndexes = [
    $targetIndex, $yearIndex, $monthIndex,
    $segmentIndex, $customerIndex, $countryIndex,
    $leadTimeIndex, $adrIndex
];

if (in_array(false, $requiredIndexes, true)) {
    die("Kolom dataset tidak ditemukan!");
}

$totalBooking = 0;
$totalCancel = 0;
$totalNotCancel = 0;

$monthOrder = [
    'January' => 1, 'February' => 2, 'March' => 3,
    'April' => 4, 'May' => 5, 'June' => 6,
    'July' => 7, 'August' => 8, 'September' => 9,
    'October' => 10, 'November' => 11, 'December' => 12
];

$monthlyStats = [];
$customerStats = [];
$segmentStats = [];
$countryStats = [];

$scatterCanceled = [];
$scatterNotCanceled = [];

while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {

    if (!isset(
        $row[$targetIndex],
        $row[$yearIndex],
        $row[$monthIndex]
    )) {
        continue;
    }

    $totalBooking++;

    $isCanceled = trim($row[$targetIndex]) === '1';

    if ($isCanceled) {
        $totalCancel++;
    } else {
        $totalNotCancel++;
    }

    // Statistik customer type
    $customer = trim($row[$customerIndex]);

    if ($customer !== '') {
        $customerStats[$customer] = ($customerStats[$customer] ?? 0) + 1;
    }

    // Statistik bulanan
    $year = trim($row[$yearIndex]);
    $month = trim($row[$monthIndex]);

    if (isset($monthOrder[$month])) {
        $key = sprintf('%04d-%02d', $year, $monthOrder[$month]);

        if (!isset($monthlyStats[$key])) {
            $monthlyStats[$key] = [
                'label' => $month . ' ' . $year,
                'total' => 0
            ];
        }

        $monthlyStats[$key]['total']++;
    }

    // Statistik market segment
    $segment = trim($row[$segmentIndex]);

    if ($segment !== '') {
        if (!isset($segmentStats[$segment])) {
            $segmentStats[$segment] = [
                'total' => 0,
                'cancel' => 0,
                'not_cancel' => 0
            ];
        }

        $segmentStats[$segment]['total']++;
        $segmentStats[$segment][$isCanceled ? 'cancel' : 'not_cancel']++;
    }

    // Statistik negara
    $country = trim($row[$countryIndex]);

    if ($country !== '') {
        $countryStats[$country] = ($countryStats[$country] ?? 0) + 1;
    }

    // Data Lead Time dan ADR
    $leadTime = (float) $row[$leadTimeIndex];
    $adr = (float) $row[$adrIndex];

    if (is_finite($leadTime) && is_finite($adr)) {
        if ($isCanceled && count($scatterCanceled) < 2500) {
            $scatterCanceled[] = ['x' => $leadTime, 'y' => $adr];
        } elseif (!$isCanceled && count($scatterNotCanceled) < 2500) {
            $scatterNotCanceled[] = ['x' => $leadTime, 'y' => $adr];
        }
    }
}

fclose($handle);

// Mengurutkan statistik
ksort($monthlyStats);
arsort($countryStats);
arsort($customerStats);

uasort($segmentStats, function ($a, $b) {
    return $b['total'] <=> $a['total'];
});

$topCountries = array_slice($countryStats, 0, 15, true);

// Menghitung cancellation rate
$cancelRate = $totalBooking > 0
    ? ($totalCancel / $totalBooking) * 100
    : 0;

// Data grafik
$monthlyLabels = array_column($monthlyStats, 'label');
$monthlyValues = array_column($monthlyStats, 'total');

$customerLabels = array_keys($customerStats);
$customerValues = array_values($customerStats);

$marketLabels = array_keys($segmentStats);
$marketValues = array_column($segmentStats, 'total');

$countryLabels = array_keys($topCountries);
$countryValues = array_values($topCountries);

$segmentLabels = array_keys($segmentStats);
$segmentCancellationRates = [];

foreach ($segmentStats as $segment) {
    $segmentCancellationRates[] = $segment['total'] > 0
        ? round(($segment['cancel'] / $segment['total']) * 100, 2)
        : 0;
}

// Performa model Random Forest
$modelMetrics = [
    'Accuracy' => 85.43,
    'Precision' => 78.89,
    'Recall' => 64.26,
    'F1-Score' => 70.83
];

// Insight otomatis
$highestCustomer = !empty($customerStats)
    ? array_key_first($customerStats) : '-';

$highestSegment = !empty($segmentStats)
    ? array_key_first($segmentStats) : '-';

$highestCountry = !empty($topCountries)
    ? array_key_first($topCountries) : '-';

$highestCancellationSegment = '-';
$highestCancellationRate = 0;

foreach ($segmentCancellationRates as $i => $rate) {
    if ($rate > $highestCancellationRate) {
        $highestCancellationRate = $rate;
        $highestCancellationSegment = $segmentLabels[$i];
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hotel Booking Dashboard</title>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4f6fa;
            color: #26344a;
        }

        /* Layout utama */
        .layout {
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar */
        .sidebar {
            width: 235px;
            min-width: 235px;
            background: #263b5a;
            color: white;
            padding: 25px 16px;
            min-height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            bottom: 0;
        }

        .sidebar-brand {
            padding: 5px 10px 28px;
            border-bottom: 1px solid rgba(255,255,255,0.15);
            margin-bottom: 25px;
        }

        .sidebar-brand h2 {
            font-size: 19px;
            margin: 0 0 7px;
            color: white;
        }

        .sidebar-brand p {
            font-size: 11px;
            color: #c5cedb;
            margin: 0;
            line-height: 1.5;
        }

        .sidebar-menu {
            display: flex;
            flex-direction: column;
            gap: 9px;
        }

        .sidebar-menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 13px 14px;
            border-radius: 8px;
            color: #dce3ed;
            font-size: 14px;
            text-decoration: none;
            transition: 0.2s;
        }

        .sidebar-menu a:hover {
            background: rgba(255,255,255,0.1);
            color: white;
        }

        .sidebar-menu a.active {
            background: #873D50;
            color: white;
            font-weight: bold;
        }

        .menu-icon {
            width: 20px;
            text-align: center;
            font-size: 17px;
        }

        /* Konten */
        .main-content {
            margin-left: 235px;
            width: calc(100% - 235px);
            padding: 25px;
        }

        .container {
            max-width: 1450px;
            margin: auto;
        }

        /* Header */
        header {
            margin-bottom: 25px;
            padding: 10px 5px 18px;
            border-bottom: 1px solid #e5e8ef;
        }

        .header-title h1 {
            color: #873D50;
            font-size: 27px;
            margin: 0 0 7px;
        }

        .header-title p {
            font-size: 14px;
            color: #647084;
            margin: 0;
        }

        .section-title {
            margin: 22px 0 13px;
            color: #263b5a;
            font-size: 20px;
        }

        /* Grafik utama: 3 kolom */
        .chart-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            width: 100%;
        }

        .chart-card {
            background: white;
            border: 1px solid #edf0f5;
            padding: 18px;
            border-radius: 13px;
            min-width: 0;
            width: 100%;
            box-shadow: 0 3px 12px rgba(30, 50, 80, 0.06);
        }

        .chart-card h3 {
            margin: 2px 0 15px;
            color: #263b5a;
            font-size: 15px;
        }

        .chart-container {
            position: relative;
            width: 100%;
            height: 230px;
        }

        /* Grafik full width */
        .chart-card.wide {
            grid-column: 1 / -1;
        }

        /* Tren Booking Bulanan */
        .chart-card.monthly-chart .chart-container {
            height: 250px;
        }

        /* Baris Market Segment: dua kolom sama besar */
        .market-row {
            grid-column: 1 / -1;
            width: 100%;
            min-width: 0;
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .market-row .chart-card {
            width: 100%;
            min-width: 0;
        }

        /* Cancellation Rate */
        .cancellation-card {
            display: flex;
            flex-direction: column;
        }

        .cancellation-card h3 {
            text-align: center;
        }

        .cancellation-content {
            flex: 1;
            min-height: 220px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
        }

        .cancellation-circle {
            width: 150px;
            height: 150px;
            min-width: 150px;
            border-radius: 50%;
            background: #873D50;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 30px;
            font-weight: bold;
            box-shadow: 0 4px 12px rgba(135, 61, 80, 0.2);
        }

        .cancellation-description {
            font-size: 12px;
            color: #687387;
            margin: 0;
        }

        /* Insight */
        .insight {
            margin-top: 12px;
            padding: 10px;
            background: #f8f2f4;
            border-left: 3px solid #873D50;
            border-radius: 5px;
            font-size: 11px;
            line-height: 1.5;
            color: #505b6d;
        }

        /* Performa model */
        .metric-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 14px;
        }

        .metric-card {
            background: white;
            padding: 17px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(30, 50, 80, 0.06);
        }

        .metric-card h3 {
            color: #778195;
            font-size: 13px;
            margin-top: 0;
        }

        .metric-card p {
            color: #873D50;
            font-size: 23px;
            font-weight: bold;
            margin-bottom: 0;
        }

        /* Responsive tablet */
        @media (max-width: 1100px) {
            .chart-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .chart-card.wide,
            .market-row {
                grid-column: 1 / -1;
            }

            .metric-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        /* Responsive mobile */
        @media (max-width: 700px) {
            .layout {
                display: block;
            }

            .sidebar {
                position: relative;
                width: 100%;
                min-width: 0;
                min-height: auto;
                padding: 15px;
            }

            .sidebar-brand {
                padding: 5px 5px 15px;
                margin-bottom: 12px;
            }

            .sidebar-menu {
                flex-direction: row;
                gap: 8px;
            }

            .sidebar-menu a {
                flex: 1;
                justify-content: center;
                padding: 11px 8px;
                font-size: 12px;
            }

            .main-content {
                margin-left: 0;
                width: 100%;
                padding: 15px;
            }

            .header-title h1 {
                font-size: 22px;
            }

            .chart-grid,
            .metric-grid {
                grid-template-columns: 1fr;
            }

            .chart-card.wide,
            .market-row {
                grid-column: auto;
            }

            .market-row {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<div class="layout">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="sidebar-brand">
            <h2>Hotel Booking</h2>
            <p>Dashboard Analisis dan Prediksi</p>
        </div>

        <nav class="sidebar-menu">
            <a href="index.php" class="active">
                <span class="menu-icon">▦</span>
                <span>Dashboard</span>
            </a>

            <a href="prediksi.php">
                <span class="menu-icon">⌁</span>
                <span>Prediksi</span>
            </a>
        </nav>

    </aside>

    <!-- KONTEN DASHBOARD -->
    <main class="main-content">

        <div class="container">

            <header>
                <div class="header-title">
                    <h1>Hotel Booking Dashboard</h1>
                    <p>Analisis Data Pemesanan dan Pembatalan Hotel</p>
                </div>
            </header>

            <!-- Analisis Booking -->
            <div class="chart-grid">

                <!-- Cancellation Rate -->
                <div class="chart-card cancellation-card">
                    <h3>Cancellation Rate</h3>

                    <div class="cancellation-content">
                        <div class="cancellation-circle">
                            <?= number_format($cancelRate, 2, ',', '.'); ?>%
                        </div>

                        <p class="cancellation-description">
                            Dibatalkan dari total
                            <?= number_format($totalBooking); ?> booking
                        </p>
                    </div>
                </div>

                <!-- Distribusi Negara -->
                <div class="chart-card">
                    <h3>Distribusi Booking Berdasarkan Negara</h3>

                    <div class="chart-container">
                        <canvas id="countryChart"></canvas>
                    </div>

                    <div class="insight">
                        Negara dengan jumlah booking terbanyak dalam 15 negara teratas
                        adalah <strong><?= htmlspecialchars($highestCountry); ?></strong>.
                    </div>
                </div>

                <!-- Customer Type -->
                <div class="chart-card">
                    <h3>Booking Berdasarkan Customer Type</h3>

                    <div class="chart-container">
                        <canvas id="customerChart"></canvas>
                    </div>

                    <div class="insight">
                        Customer type dengan jumlah booking terbanyak adalah
                        <strong><?= htmlspecialchars($highestCustomer); ?></strong>.
                    </div>
                </div>

                <!-- Tren Booking Bulanan -->
                <div class="chart-card wide monthly-chart">
                    <h3>Tren Booking Bulanan</h3>

                    <div class="chart-container">
                        <canvas id="monthlyChart"></canvas>
                    </div>

                    <div class="insight">
                        Grafik menunjukkan perubahan jumlah booking berdasarkan
                        bulan dan tahun kedatangan tamu.
                    </div>
                </div>

                <!-- Baris khusus Market Segment -->
                <div class="market-row">

                    <!-- Booking Berdasarkan Market Segment -->
                    <div class="chart-card">
                        <h3>Booking Berdasarkan Market Segment</h3>

                        <div class="chart-container">
                            <canvas id="marketChart"></canvas>
                        </div>

                        <div class="insight">
                            Market segment dengan jumlah booking terbanyak adalah
                            <strong><?= htmlspecialchars($highestSegment); ?></strong>.
                        </div>
                    </div>

                    <!-- Cancellation Rate per Market Segment -->
                    <div class="chart-card">
                        <h3>Cancellation Rate per Market Segment</h3>

                        <div class="chart-container">
                            <canvas id="cancellationRateChart"></canvas>
                        </div>

                        <div class="insight">
                            Tingkat pembatalan tertinggi terdapat pada segment
                            <strong><?= htmlspecialchars($highestCancellationSegment); ?></strong>,
                            sebesar <?= number_format($highestCancellationRate, 2); ?>%.
                        </div>
                    </div>

                </div>

                <!-- Hubungan Lead Time dan ADR -->
                <div class="chart-card wide">
                    <h3>Hubungan Lead Time dan ADR</h3>

                    <div class="chart-container">
                        <canvas id="scatterChart"></canvas>
                    </div>

                    <div class="insight">
                        Scatter plot memperlihatkan hubungan antara jarak waktu
                        pemesanan sebelum kedatangan (Lead Time) dan rata-rata tarif
                        harian (ADR), berdasarkan status pembatalan.
                    </div>
                </div>

            </div>

            <!-- Performa Model -->
            <h2 class="section-title">Performa Model Random Forest</h2>

            <div class="metric-grid">
                <?php foreach ($modelMetrics as $metric => $score): ?>
                    <div class="metric-card">
                        <h3><?= htmlspecialchars($metric); ?></h3>
                        <p><?= number_format($score, 2); ?>%</p>
                    </div>
                <?php endforeach; ?>
            </div>

        </div>

    </main>

</div>

<script>
const maroon = '#873D50';
const gold = '#C49A53';

const lightMaroon = 'rgba(135, 61, 80, 0.65)';
const lightGold = 'rgba(196, 154, 83, 0.65)';

// 1. Distribusi Booking Berdasarkan Negara
new Chart(document.getElementById('countryChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($countryLabels); ?>,
        datasets: [{
            label: 'Jumlah Booking',
            data: <?= json_encode($countryValues); ?>,
            backgroundColor: maroon,
            borderRadius: 3
        }]
    },
    options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                display: false
            }
        },
        scales: {
            x: {
                beginAtZero: true
            }
        }
    }
});

// 2. Booking Berdasarkan Customer Type
new Chart(document.getElementById('customerChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($customerLabels); ?>,
        datasets: [{
            label: 'Jumlah Booking',
            data: <?= json_encode($customerValues); ?>,
            backgroundColor: maroon,
            borderRadius: 3
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                display: false
            }
        },
        scales: {
            y: {
                beginAtZero: true
            }
        }
    }
});

// 3. Tren Booking Bulanan
new Chart(document.getElementById('monthlyChart'), {
    type: 'line',
    data: {
        labels: <?= json_encode($monthlyLabels); ?>,
        datasets: [{
            label: 'Jumlah Booking',
            data: <?= json_encode($monthlyValues); ?>,
            borderColor: maroon,
            backgroundColor: 'rgba(135, 61, 80, 0.12)',
            pointBackgroundColor: maroon,
            pointRadius: 4,
            borderWidth: 2.5,
            tension: 0.3,
            fill: true
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            y: {
                beginAtZero: true
            }
        }
    }
});

// 4. Booking Berdasarkan Market Segment
new Chart(document.getElementById('marketChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($marketLabels); ?>,
        datasets: [{
            label: 'Jumlah Booking',
            data: <?= json_encode($marketValues); ?>,
            backgroundColor: gold,
            borderRadius: 3
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                display: false
            }
        },
        scales: {
            y: {
                beginAtZero: true
            }
        }
    }
});

// 5. Hubungan Lead Time dan ADR
new Chart(document.getElementById('scatterChart'), {
    type: 'scatter',
    data: {
        datasets: [
            {
                label: 'Dibatalkan',
                data: <?= json_encode($scatterCanceled); ?>,
                backgroundColor: lightMaroon,
                pointRadius: 2
            },
            {
                label: 'Tidak Dibatalkan',
                data: <?= json_encode($scatterNotCanceled); ?>,
                backgroundColor: lightGold,
                pointRadius: 2
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            x: {
                title: {
                    display: true,
                    text: 'Lead Time'
                }
            },
            y: {
                title: {
                    display: true,
                    text: 'ADR'
                }
            }
        }
    }
});

// 6. Cancellation Rate per Market Segment
new Chart(document.getElementById('cancellationRateChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($segmentLabels); ?>,
        datasets: [{
            label: 'Cancellation Rate (%)',
            data: <?= json_encode($segmentCancellationRates); ?>,
            backgroundColor: gold,
            borderRadius: 3
        }]
    },
    options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                display: false
            }
        },
        scales: {
            x: {
                beginAtZero: true,
                max: 100,
                title: {
                    display: true,
                    text: 'Cancellation Rate (%)'
                }
            }
        }
    }
});
</script>

</body>
</html>
