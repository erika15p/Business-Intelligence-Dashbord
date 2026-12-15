
<?php
// Mengambil daftar fitur dari Flask
$ch = curl_init('http://127.0.0.1:5000/features');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

$features = json_decode($response, true);

if ($response === false || $httpCode !== 200 || !isset($features['categorical_features'])) {
    die("Gagal mengambil daftar fitur. Pastikan Flask sedang berjalan. " . htmlspecialchars($curlError));
}

$categoricalFeatures = $features['categorical_features'];
$numericalFeatures = $features['numerical_features'];

$labels = [
    'hotel' => 'Jenis Hotel',
    'arrival_date_month' => 'Bulan Kedatangan',
    'country' => 'Negara Asal',
    'market_segment' => 'Segmen Pasar',
    'distribution_channel' => 'Saluran Distribusi',
    'meal' => 'Jenis Makanan',
    'reserved_room_type' => 'Tipe Kamar yang Dipesan',
    'assigned_room_type' => 'Tipe Kamar yang Diberikan',
    'deposit_type' => 'Jenis Deposit',
    'customer_type' => 'Jenis Pelanggan',
];

$numericLabels = [
    'lead_time' => 'Jarak Waktu Pemesanan (hari)',
    'arrival_date_year' => 'Tahun Kedatangan',
    'arrival_date_week_number' => 'Minggu Kedatangan',
    'arrival_date_day_of_month' => 'Tanggal Kedatangan',
    'stays_in_weekend_nights' => 'Jumlah Malam Akhir Pekan',
    'stays_in_week_nights' => 'Jumlah Malam Hari Kerja',
    'adults' => 'Jumlah Dewasa',
    'children' => 'Jumlah Anak',
    'babies' => 'Jumlah Bayi',
    'is_repeated_guest' => 'Pelanggan Berulang (0 atau 1)',
    'previous_cancellations' => 'Pembatalan Sebelumnya',
    'previous_bookings_not_canceled' => 'Pemesanan Sebelumnya yang Tidak Batal',
    'booking_changes' => 'Perubahan Pemesanan',
    'agent' => 'ID Agen',
    'days_in_waiting_list' => 'Hari dalam Daftar Tunggu',
    'adr' => 'Rata-rata Tarif Harian (ADR)',
    'required_car_parking_spaces' => 'Kebutuhan Tempat Parkir',
    'total_of_special_requests' => 'Jumlah Permintaan Khusus',
];

// Memproses prediksi
$result = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payload = [];

    // Validasi fitur kategorikal
    foreach ($categoricalFeatures as $field => $options) {
        $value = $_POST[$field] ?? '';

        if (!in_array($value, $options, true)) {
            $error = "Pilihan tidak valid pada " . $field;
            break;
        }

        $payload[$field] = $value;
    }

    // Validasi fitur numerik
    if (!$error) {
        foreach ($numericalFeatures as $field) {
            $value = $_POST[$field] ?? '';

            if ($value === '' || !is_numeric($value)) {
                $error = "Input numerik " . $field . " belum valid.";
                break;
            }

            $payload[$field] = $field === 'adr'
                ? (float) $value
                : (int) $value;
        }
    }

    // Mengirim data ke Flask
    if (!$error) {
        $ch = curl_init('http://127.0.0.1:5000/predict');

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload),
        ]);

        $predictionResponse = curl_exec($ch);
        $predictionCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $predictionCurlError = curl_error($ch);

        curl_close($ch);

        $result = json_decode($predictionResponse, true);

        if ($predictionResponse === false) {
            $error = "Tidak dapat terhubung ke layanan prediksi Flask: " . $predictionCurlError;
            $result = null;
        } elseif ($predictionCode !== 200 || !is_array($result) || isset($result['error'])) {
            $error = $result['error'] ?? 'Prediksi gagal diproses.';
            $result = null;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Prediksi Pembatalan Hotel</title>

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

        /* Pengantar */
        .intro-card {
            background: white;
            padding: 20px;
            border-radius: 13px;
            border: 1px solid #edf0f5;
            box-shadow: 0 3px 12px rgba(30, 50, 80, 0.06);
            margin-bottom: 20px;
        }

        .intro-card h2 {
            color: #263b5a;
            font-size: 17px;
            margin: 0 0 8px;
        }

        .intro-card p {
            font-size: 13px;
            line-height: 1.6;
            color: #647084;
            margin: 0;
        }

        /* Form Card */
        .form-card {
            background: white;
            padding: 22px;
            border-radius: 13px;
            border: 1px solid #edf0f5;
            box-shadow: 0 3px 12px rgba(30, 50, 80, 0.06);
            margin-bottom: 20px;
        }

        .section-title {
            color: #263b5a;
            font-size: 18px;
            margin: 0 0 18px;
            padding-bottom: 12px;
            border-bottom: 1px solid #edf0f5;
        }

        .section-description {
            color: #778195;
            font-size: 12px;
            margin: -8px 0 18px;
        }

        /* Grid Form */
        .grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .field {
            min-width: 0;
        }

        .field label {
            display: block;
            margin-bottom: 8px;
            font-size: 13px;
            font-weight: bold;
            color: #39465a;
        }

        input,
        select {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #dce1e9;
            border-radius: 7px;
            background: #ffffff;
            color: #39465a;
            font-family: Arial, sans-serif;
            font-size: 13px;
            outline: none;
            transition: 0.2s;
        }

        input:focus,
        select:focus {
            border-color: #873D50;
            box-shadow: 0 0 0 3px rgba(135, 61, 80, 0.1);
        }

        input:hover,
        select:hover {
            border-color: #b8a0a6;
        }

        /* Tombol */
        .form-actions {
            margin-top: 22px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        button {
            padding: 12px 24px;
            background: #873D50;
            color: white;
            border: none;
            border-radius: 7px;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.2s;
        }

        button:hover {
            background: #6f3041;
            box-shadow: 0 3px 10px rgba(135, 61, 80, 0.2);
        }

        /* Pesan Error */
        .error {
            margin-top: 20px;
            padding: 16px;
            border-radius: 8px;
            background: #fff0f0;
            border-left: 4px solid #c0392b;
            color: #a93226;
            font-size: 13px;
            line-height: 1.6;
        }

        /* Hasil Prediksi */
        .result {
            margin-top: 20px;
            padding: 22px;
            border-radius: 13px;
            background: white;
            border: 1px solid #edf0f5;
            border-left: 5px solid #873D50;
            box-shadow: 0 3px 12px rgba(30, 50, 80, 0.06);
        }

        .result h2 {
            color: #263b5a;
            font-size: 19px;
            margin: 0 0 18px;
        }

        .result-details {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .result-item {
            background: #f8f2f4;
            padding: 15px;
            border-radius: 8px;
        }

        .result-item span {
            display: block;
            font-size: 12px;
            color: #687387;
            margin-bottom: 8px;
        }

        .result-item strong {
            display: block;
            font-size: 18px;
            color: #873D50;
        }

        .result-note {
            font-size: 12px;
            color: #687387;
            margin: 15px 0 0;
            line-height: 1.5;
        }

        /* Responsive Tablet */
        @media (max-width: 1100px) {
            .main-content {
                padding: 20px;
            }
        }

        /* Responsive Mobile */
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

            .grid,
            .result-details {
                grid-template-columns: 1fr;
            }

            .form-card {
                padding: 17px;
            }

            .form-actions button {
                width: 100%;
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
            <a href="index.php">
                <span class="menu-icon">▦</span>
                <span>Dashboard</span>
            </a>

            <a href="prediksi.php" class="active">
                <span class="menu-icon">⌁</span>
                <span>Prediksi</span>
            </a>
        </nav>

    </aside>

    <!-- KONTEN PREDIKSI -->
    <main class="main-content">

        <div class="container">

            <!-- Header -->
            <header>
                <div class="header-title">
                    <h1>Prediksi Pembatalan Reservasi Hotel</h1>
                    <p>Prediksi kemungkinan pembatalan reservasi menggunakan model Random Forest</p>
                </div>
            </header>

            <!-- Pengantar -->
            <div class="intro-card">
                <h2>Formulir Prediksi Reservasi</h2>
                <p>
                    Masukkan informasi pemesanan hotel pada formulir berikut.
                    Sistem akan memproses data menggunakan model Random Forest
                    untuk memprediksi kemungkinan pembatalan reservasi.
                </p>
            </div>

            <form method="POST">

                <!-- Informasi Kategorikal -->
                <div class="form-card">

                    <h2 class="section-title">Informasi Kategorikal</h2>

                    <p class="section-description">
                        Pilih kategori yang sesuai dengan informasi reservasi hotel.
                    </p>

                    <div class="grid">

                        <?php foreach ($categoricalFeatures as $field => $options): ?>

                            <div class="field">

                                <label for="<?= htmlspecialchars($field) ?>">
                                    <?= htmlspecialchars($labels[$field] ?? $field) ?>
                                </label>

                                <select
                                    id="<?= htmlspecialchars($field) ?>"
                                    name="<?= htmlspecialchars($field) ?>"
                                    required
                                >
                                    <option value="">-- Pilih --</option>

                                    <?php foreach ($options as $option): ?>

                                        <option
                                            value="<?= htmlspecialchars($option) ?>"
                                            <?= (($_POST[$field] ?? '') === $option) ? 'selected' : '' ?>
                                        >
                                            <?= htmlspecialchars($option) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </div>

                <!-- Informasi Numerik -->
                <div class="form-card">

                    <h2 class="section-title">Informasi Numerik</h2>

                    <p class="section-description">
                        Masukkan nilai numerik sesuai dengan informasi pemesanan hotel.
                    </p>

                    <div class="grid">

                        <?php foreach ($numericalFeatures as $field): ?>

                            <div class="field">

                                <label for="<?= htmlspecialchars($field) ?>">
                                    <?= htmlspecialchars($numericLabels[$field] ?? $field) ?>
                                </label>

                                <input
                                    type="number"
                                    id="<?= htmlspecialchars($field) ?>"
                                    name="<?= htmlspecialchars($field) ?>"
                                    value="<?= htmlspecialchars($_POST[$field] ?? '') ?>"
                                    min="0"
                                    step="<?= $field === 'adr' ? '0.01' : '1' ?>"
                                    required
                                >

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <div class="form-actions">
                        <button type="submit">
                            Prediksi Sekarang
                        </button>
                    </div>

                </div>

            </form>

            <!-- Pesan Error -->
            <?php if ($error): ?>

                <div class="error">
                    <strong>Terjadi Kesalahan</strong>
                    <p><?= htmlspecialchars($error) ?></p>
                </div>

            <?php endif; ?>

            <!-- Hasil Prediksi -->
            <?php if ($result && isset($result['status'], $result['probability'])): ?>

                <div class="result">

                    <h2>Hasil Prediksi</h2>

                    <div class="result-details">

                        <div class="result-item">
                            <span>Status Prediksi</span>
                            <strong>
                                <?= htmlspecialchars($result['status']) ?>
                            </strong>
                        </div>

                        <div class="result-item">
                            <span>Keyakinan Model</span>
                            <strong>
                                <?= number_format((float) $result['probability'] * 100, 2) ?>%
                            </strong>
                        </div>

                    </div>

                    <p class="result-note">
                        Hasil prediksi diperoleh berdasarkan informasi reservasi
                        yang dimasukkan dan diproses oleh model Random Forest.
                    </p>

                </div>

            <?php endif; ?>

        </div>

    </main>

</div>

</body>
</html>
