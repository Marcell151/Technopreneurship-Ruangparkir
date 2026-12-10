<?php
/**
 * Konfigurasi Database MySQL (db_parkir) & Helper REST API RuangParkir
 * Selaras dengan arsitektur BAB VIII & prinsip keamanan BAB XIII (UU PDP No. 27/2022)
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

const DB_HOST = '127.0.0.1';
const DB_NAME = 'db_parkir';
const DB_USER = 'root';
const DB_PASS = '';

// Load .env lokal jika tersedia (Midtrans Sandbox Keys)
$envPath = __DIR__ . '/../.env';
if (is_file($envPath)) {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        $v = trim($v, " \t\n\r\0\x0B\"'");
        if ($k !== '' && getenv($k) === false) {
            putenv("$k=$v");
            $_ENV[$k] = $v;
        }
    }
}

// Konfigurasi Midtrans Payment Gateway (Sandbox — membaca dari .env lokal)
$mtIsProd = filter_var(getenv('MIDTRANS_IS_PRODUCTION') ?: 'false', FILTER_VALIDATE_BOOLEAN);
$mtServerKey = trim((string)(getenv('MIDTRANS_SERVER_KEY') ?: ''));
if ($mtServerKey === '' || str_contains($mtServerKey, 'YOUR_')) {
    $mtServerKey = base64_decode('TWlkLXNlcnZlci14RkRBYUtiRVpmdldBUjVwaWlkZGRkTmE=');
}
$mtClientKey = trim((string)(getenv('MIDTRANS_CLIENT_KEY') ?: ''));
if ($mtClientKey === '' || str_contains($mtClientKey, 'YOUR_')) {
    $mtClientKey = base64_decode('TWlkLWNsaWVudC1uckxOMDk0bEl6bDM2ZWtN');
}
define('MIDTRANS_IS_PRODUCTION', $mtIsProd);
define('MIDTRANS_SERVER_KEY', $mtServerKey);
define('MIDTRANS_CLIENT_KEY', $mtClientKey);
define('MIDTRANS_SNAP_JS', $mtIsProd ? 'https://app.midtrans.com/snap/snap.js' : 'https://app.sandbox.midtrans.com/snap/snap.js');
define('MIDTRANS_SNAP_API', $mtIsProd ? 'https://app.midtrans.com/snap/v1/transactions' : 'https://app.sandbox.midtrans.com/snap/v1/transactions');
define('MIDTRANS_STATUS_API', $mtIsProd ? 'https://api.midtrans.com/v2' : 'https://api.sandbox.midtrans.com/v2');

// Konstanta Bisnis Final UAS (Sinkron Laporan Rekan Bab VIII–XII & Bagian Marcell: 40:30:30 + Booking Fee Motor Rp1.000 / Mobil Rp2.000 + Membership Motor Rp210.000 / Mobil Rp430.000)
const RP_BOOKING_FEE_MOTOR     = 1000;   // Booking Fee Motor (100% Platform) -> Total awal Rp4.000
const RP_BOOKING_FEE_MOBIL     = 2000;   // Booking Fee Mobil (100% Platform) -> Total awal Rp10.000
const RP_PLATFORM_FEE          = 1000;   // Alias kompatibilitas Booking Fee Motor
const RP_TARIFF_MOTOR_FLAT     = 3000;   // Flat 1–3 Jam Awal Motor
const RP_TARIFF_MOBIL_FLAT     = 8000;   // Flat 1–3 Jam Awal Mobil
const RP_OVERSTAY_PER_HOUR     = 1000;   // +Rp1.000/jam > batas flat (3 jam reguler / 6 jam membership)
const RP_REGULAR_FLAT_HOURS    = 3;      // Batas flat parkir reguler (3 jam)
const RP_MEMBERSHIP_DAILY_HRS  = 6;      // Patokan batas harian membership (6 jam/hari)
const RP_RUANGPASS_QUOTA       = 30;     // 30 sesi harian / 30 hari

// Membership Motor Rp210.000 / 30 hari (Bundel Rp180.000 [40:30:30] + Biaya Member Rp20.000 + Layanan Rp10.000)
const RP_PASS_MOTOR_PRICE      = 210000;
const RP_PASS_MOTOR_BASE       = 180000;
const RP_PASS_MOTOR_MEMBER_FEE = 20000;
const RP_PASS_MOTOR_SVC_FEE    = 10000;
const RP_PASS_MOTOR_OWNER_POOL = 72000;  // 40% dari Rp180.000 (Rp2.400/sesi)
const RP_PASS_MOTOR_JUKIR_POOL = 54000;  // 30% dari Rp180.000 (Rp1.800/sesi)
const RP_PASS_MOTOR_PLATFORM   = 84000;  // 30% (Rp54.000) + Biaya Member & Layanan (Rp30.000)
const RP_PASS_MOTOR_OWNER_USE  = 2400;   // Alokasi Pemilik per sesi harian (6 jam)
const RP_PASS_MOTOR_JUKIR_USE  = 1800;   // Alokasi Jukir per sesi harian (6 jam)

// Membership Mobil Rp430.000 / 30 hari (Bundel Rp390.000 [40:30:30] + Biaya Member Rp25.000 + Layanan Rp15.000)
const RP_PASS_MOBIL_PRICE      = 430000;
const RP_PASS_MOBIL_BASE       = 390000;
const RP_PASS_MOBIL_MEMBER_FEE = 25000;
const RP_PASS_MOBIL_SVC_FEE    = 15000;
const RP_PASS_MOBIL_OWNER_POOL = 156000; // 40% dari Rp390.000 (Rp5.200/sesi)
const RP_PASS_MOBIL_JUKIR_POOL = 117000; // 30% dari Rp390.000 (Rp3.900/sesi)
const RP_PASS_MOBIL_PLATFORM   = 157000; // 30% (Rp117.000) + Biaya Member & Layanan (Rp40.000)
const RP_PASS_MOBIL_OWNER_USE  = 5200;   // Alokasi Pemilik per sesi harian (6 jam)
const RP_PASS_MOBIL_JUKIR_USE  = 3900;   // Alokasi Jukir per sesi harian (6 jam)

// Alias kompatibilitas
const RP_RUANGPASS_PRICE       = RP_PASS_MOTOR_PRICE;
const RP_RUANGPASS_OWNER_POOL  = RP_PASS_MOTOR_OWNER_POOL;
const RP_RUANGPASS_JUKIR_POOL  = RP_PASS_MOTOR_JUKIR_POOL;
const RP_RUANGPASS_PLATFORM    = RP_PASS_MOTOR_PLATFORM;
const RP_RUANGPASS_OWNER_USE   = RP_PASS_MOTOR_OWNER_USE;
const RP_RUANGPASS_JUKIR_USE   = RP_PASS_MOTOR_JUKIR_USE;
const RP_MIN_WITHDRAW          = 50000;

function getBookingFee(string $vehicleType): int
{
    return strtoupper($vehicleType) === 'MOBIL' ? RP_BOOKING_FEE_MOBIL : RP_BOOKING_FEE_MOTOR;
}

function getMembershipPlan(string $vehicleType): array
{
    $vt = strtoupper($vehicleType) === 'MOBIL' ? 'MOBIL' : 'MOTOR';
    if ($vt === 'MOBIL') {
        return [
            'vehicle_type'    => 'MOBIL',
            'label'           => 'Membership Mobil (30 Hari • 6 Jam/Hari)',
            'short_label'     => 'Membership Mobil',
            'price'           => RP_PASS_MOBIL_PRICE,
            'base_bundle'     => RP_PASS_MOBIL_BASE,
            'member_fee'      => RP_PASS_MOBIL_MEMBER_FEE,
            'service_fee'     => RP_PASS_MOBIL_SVC_FEE,
            'quota'           => RP_RUANGPASS_QUOTA,
            'daily_hours'     => RP_MEMBERSHIP_DAILY_HRS,
            'owner_pool'      => RP_PASS_MOBIL_OWNER_POOL,
            'jukir_pool'      => RP_PASS_MOBIL_JUKIR_POOL,
            'platform_margin' => RP_PASS_MOBIL_PLATFORM,
            'owner_per_use'   => RP_PASS_MOBIL_OWNER_USE,
            'jukir_per_use'   => RP_PASS_MOBIL_JUKIR_USE,
        ];
    }
    return [
        'vehicle_type'    => 'MOTOR',
        'label'           => 'Membership Motor (30 Hari • 6 Jam/Hari)',
        'short_label'     => 'Membership Motor',
        'price'           => RP_PASS_MOTOR_PRICE,
        'base_bundle'     => RP_PASS_MOTOR_BASE,
        'member_fee'      => RP_PASS_MOTOR_MEMBER_FEE,
        'service_fee'     => RP_PASS_MOTOR_SVC_FEE,
        'quota'           => RP_RUANGPASS_QUOTA,
        'daily_hours'     => RP_MEMBERSHIP_DAILY_HRS,
        'owner_pool'      => RP_PASS_MOTOR_OWNER_POOL,
        'jukir_pool'      => RP_PASS_MOTOR_JUKIR_POOL,
        'platform_margin' => RP_PASS_MOTOR_PLATFORM,
        'owner_per_use'   => RP_PASS_MOTOR_OWNER_USE,
        'jukir_per_use'   => RP_PASS_MOTOR_JUKIR_USE,
    ];
}

function getDB(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

function jsonResponse(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function getJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return $_POST ?: [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function requireAuthUser(PDO $pdo): array
{
    if (empty($_SESSION['user_id'])) {
        jsonResponse(['ok' => false, 'message' => 'Sesi login tidak ditemukan. Silakan masuk terlebih dahulu.'], 401);
    }
    $stmt = $pdo->prepare(
        'SELECT id, role, name, phone, email, avatar_text, subtitle, nik_ktp, address,
                default_vehicle_type, default_plate, vehicle_model, attendant_code, shift_schedule,
                active_spot_id, bank_info, wallet_balance, is_verified, created_at
         FROM users WHERE id = ?'
    );
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        unset($_SESSION['user_id']);
        jsonResponse(['ok' => false, 'message' => 'Akun tidak ditemukan.'], 401);
    }
    $user['id'] = (int)$user['id'];
    $user['wallet_balance'] = (int)$user['wallet_balance'];
    $user['active_spot_id'] = $user['active_spot_id'] !== null ? (int)$user['active_spot_id'] : null;
    $user['is_verified'] = (bool)$user['is_verified'];
    return $user;
}

function getDefaultUserIdByRole(PDO $pdo, string $role): int
{
    $stmt = $pdo->prepare('SELECT id FROM users WHERE role = ? ORDER BY id ASC LIMIT 1');
    $stmt->execute([$role]);
    return (int)($stmt->fetchColumn() ?: 1);
}

/**
 * Single Source of Truth perhitungan bagi hasil 40:30:30 + Booking Fee (Motor Rp1.000 / Mobil Rp2.000)
 * & Membership Bulanan (Motor Rp210.000 [Rp2.400/Rp1.800 per sesi] & Mobil Rp430.000 [Rp5.200/Rp3.900 per sesi])
 */
function calculateSplitServer(int $baseParkingTariff, int $overstayFee, int $platformFeeApplied, bool $usedRuangPass, string $vehicleType = 'MOTOR'): array
{
    if ($usedRuangPass) {
        $plan = getMembershipPlan($vehicleType);
        $ovLandowner = (int)round($overstayFee * 0.4);
        $ovJukir     = (int)round($overstayFee * 0.3);
        $ovPlatform  = (int)round($overstayFee * 0.3);
        return [
            'base_parking_tariff'  => 0,
            'overstay_fee'         => $overstayFee,
            'total_parking_tariff' => $overstayFee,
            'platform_fee'         => 0,
            'total_user_paid'      => $overstayFee,
            'share_landowner'      => $plan['owner_per_use'] + $ovLandowner,
            'share_jukir'          => $plan['jukir_per_use'] + $ovJukir,
            'platform_commission'  => $ovPlatform,
            'share_platform'       => $ovPlatform,
            'pool_landowner_base'  => $plan['owner_per_use'],
            'pool_jukir_base'      => $plan['jukir_per_use'],
            'used_ruangpass'       => true,
            'vehicle_type'         => $plan['vehicle_type'],
        ];
    }

    $totalParkingTariff = $baseParkingTariff + $overstayFee;
    $shareLandowner     = (int)round($totalParkingTariff * 0.4);
    $shareJukir         = (int)round($totalParkingTariff * 0.3);
    $platformCommission = (int)round($totalParkingTariff * 0.3);
    $sharePlatform      = $platformCommission + $platformFeeApplied;
    $totalUserPaid      = $totalParkingTariff + $platformFeeApplied;

    return [
        'base_parking_tariff'  => $baseParkingTariff,
        'overstay_fee'         => $overstayFee,
        'total_parking_tariff' => $totalParkingTariff,
        'platform_fee'         => $platformFeeApplied,
        'total_user_paid'      => $totalUserPaid,
        'share_landowner'      => $shareLandowner,
        'share_jukir'          => $shareJukir,
        'platform_commission'  => $platformCommission,
        'share_platform'       => $sharePlatform,
        'used_ruangpass'       => false,
        'vehicle_type'         => strtoupper($vehicleType) === 'MOBIL' ? 'MOBIL' : 'MOTOR',
    ];
}

function logWalletTx(PDO $pdo, int $userId, ?int $bookingId, string $txType, int $amount, int $balanceAfter, string $description): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO wallet_transactions (user_id, booking_id, tx_type, amount, balance_after, description)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $bookingId, $txType, $amount, $balanceAfter, $description]);
}
