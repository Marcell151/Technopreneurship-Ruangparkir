<?php
/**
 * API Operasional Lapangan (Isolasi Pos Jaga Juru Parkir + Rolling Shift, Check-In/Out QR,
 * Settlement 40:30:30 + Booking Fee Rp1.000, Pelunasan Overstay Auto-Saldo/QRIS Pos, & Dashboard Pemilik Lahan)
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

$pdo = getDB();
$action = $_GET['action'] ?? 'overview';

function resolveAttendantActiveSpot(PDO $pdo, array $user): ?array
{
    $activeSpotId = !empty($user['active_spot_id']) ? (int)$user['active_spot_id'] : 0;
    if ($activeSpotId > 0) {
        $stmt = $pdo->prepare(
            'SELECT id, name, short_name, address, attendant_id, landowner_id, is_open, slots_car, slots_bike, occupied_car, occupied_bike
             FROM parking_spots WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$activeSpotId]);
        $spot = $stmt->fetch();
        if ($spot) {
            return $spot;
        }
    }

    // Fallback: jika punya pos tugas tetap (parking_spots.attendant_id = user.id), aktifkan pos pertamanya otomatis
    $aStmt = $pdo->prepare(
        'SELECT id, name, short_name, address, attendant_id, landowner_id, is_open, slots_car, slots_bike, occupied_car, occupied_bike
         FROM parking_spots WHERE attendant_id = ? ORDER BY id ASC LIMIT 1'
    );
    $aStmt->execute([$user['id']]);
    $assigned = $aStmt->fetch();
    if ($assigned) {
        $pdo->prepare('UPDATE users SET active_spot_id = ? WHERE id = ?')->execute([(int)$assigned['id'], $user['id']]);
        return $assigned;
    }

    return null;
}

try {
    $user = requireAuthUser($pdo);

    if ($action === 'set_active_spot') {
        if ($user['role'] !== 'ATTENDANT') {
            jsonResponse(['ok' => false, 'message' => 'Hanya Petugas Juru Parkir yang dapat mengganti Pos Jaga aktif.'], 403);
        }
        $data = getJsonBody();
        $spotId = (int)($data['spot_id'] ?? 0);
        if ($spotId <= 0) {
            jsonResponse(['ok' => false, 'message' => 'Pilih lokasi Pos Jaga yang valid.'], 422);
        }

        $sStmt = $pdo->prepare('SELECT id, name, short_name, address, attendant_id FROM parking_spots WHERE id = ? LIMIT 1');
        $sStmt->execute([$spotId]);
        $spot = $sStmt->fetch();
        if (!$spot) {
            jsonResponse(['ok' => false, 'message' => 'Lahan parkir tujuan tidak ditemukan.'], 404);
        }

        $pdo->prepare('UPDATE users SET active_spot_id = ? WHERE id = ?')->execute([$spotId, $user['id']]);
        $isAssigned = ((int)($spot['attendant_id'] ?? 0) === $user['id']);

        jsonResponse([
            'ok'             => true,
            'active_spot_id' => $spotId,
            'is_assigned'    => $isAssigned,
            'message'        => $isAssigned
                ? 'Pos Jaga aktif dipindah ke Pos Tugas Anda: ' . $spot['short_name'] . '.'
                : 'Shift Pengganti aktif di ' . $spot['short_name'] . '. Daftar Check-In/Out & scanner kini khusus untuk pos ini.',
        ]);
    }

    if ($action === 'overview') {
        $activeSpotRow = null;
        $bRows = [];

        if ($user['role'] === 'LANDOWNER') {
            $bStmt = $pdo->prepare(
                "SELECT b.*, p.name AS spot_name, p.short_name AS spot_short, p.attendant_id AS spot_attendant_id,
                        u.name AS driver_name, u.wallet_balance AS driver_balance,
                        IF(b.checked_in_at IS NOT NULL AND b.status = 'ACTIVE', TIMESTAMPDIFF(SECOND, b.checked_in_at, NOW()), 0) AS elapsed_sec
                 FROM bookings b
                 JOIN parking_spots p ON p.id = b.spot_id
                 JOIN users u ON u.id = b.driver_id
                 WHERE p.landowner_id = ? AND b.status IN ('WAITING_CHECKIN', 'ACTIVE')
                 ORDER BY FIELD(b.status, 'WAITING_CHECKIN', 'ACTIVE'), b.id DESC"
            );
            $bStmt->execute([$user['id']]);
            $bRows = $bStmt->fetchAll();
        } elseif ($user['role'] === 'ATTENDANT') {
            $activeSpotRow = resolveAttendantActiveSpot($pdo, $user);
            if ($activeSpotRow) {
                // Isolasi ketat: Juru Parkir HANYA melihat & melayani kendaraan di Pos Jaga aktifnya saat ini!
                $bStmt = $pdo->prepare(
                    "SELECT b.*, p.name AS spot_name, p.short_name AS spot_short, p.attendant_id AS spot_attendant_id,
                            u.name AS driver_name, u.wallet_balance AS driver_balance,
                            IF(b.checked_in_at IS NOT NULL AND b.status = 'ACTIVE', TIMESTAMPDIFF(SECOND, b.checked_in_at, NOW()), 0) AS elapsed_sec
                     FROM bookings b
                     JOIN parking_spots p ON p.id = b.spot_id
                     JOIN users u ON u.id = b.driver_id
                     WHERE b.spot_id = ? AND b.status IN ('WAITING_CHECKIN', 'ACTIVE')
                     ORDER BY FIELD(b.status, 'WAITING_CHECKIN', 'ACTIVE'), b.id DESC"
                );
                $bStmt->execute([(int)$activeSpotRow['id']]);
                $bRows = $bStmt->fetchAll();
            }
        }

        $waitingQueue = [];
        $activeVehicles = [];
        foreach ($bRows as $r) {
            $sec = max(0, (int)$r['elapsed_sec']);
            $item = [
                'id'                => (int)$r['id'],
                'code'              => $r['booking_code'],
                'spotId'            => (int)$r['spot_id'],
                'spotName'          => $r['spot_name'],
                'spotShort'         => $r['spot_short'],
                'driverName'        => $r['driver_name'],
                'driverBalance'     => (int)$r['driver_balance'],
                'isMySpot'          => ((int)($r['spot_attendant_id'] ?? 0) === $user['id']),
                'plate'             => $r['plate_number'],
                'type'              => $r['vehicle_label'],
                'vehicleKind'       => $r['vehicle_type'],
                'slot'              => $r['slot_label'],
                'status'            => $r['status'],
                'elapsedSec'        => $sec,
                'baseParkingTariff' => (int)$r['base_parking_tariff'],
                'platformFee'       => (int)$r['platform_fee'],
                'usedRuangPass'     => (bool)$r['used_ruangpass'],
                'paymentMethod'     => $r['payment_method'],
                'note'              => $r['used_ruangpass'] ? ('RuangPass #' . $r['booking_code']) : ('Booking #' . $r['booking_code']),
            ];
            if ($r['status'] === 'WAITING_CHECKIN') {
                $waitingQueue[] = $item;
            }
            $activeVehicles[] = $item;
        }

        $ownerId = ($user['role'] === 'LANDOWNER') ? $user['id'] : getDefaultUserIdByRole($pdo, 'LANDOWNER');
        $jukirId = ($user['role'] === 'ATTENDANT') ? $user['id'] : getDefaultUserIdByRole($pdo, 'ATTENDANT');

        $balStmt = $pdo->prepare('SELECT wallet_balance FROM users WHERE id = ?');
        $balStmt->execute([$ownerId]);
        $ownerBal = (int)$balStmt->fetchColumn();

        $balStmt->execute([$jukirId]);
        $jukirBal = (int)$balStmt->fetchColumn();

        // Statistik pendapatan nyata dari database db_parkir
        $ownerTodayStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(b.share_landowner), 0)
             FROM bookings b
             JOIN parking_spots p ON p.id = b.spot_id
             WHERE p.landowner_id = ? AND b.status = 'FINISHED' AND DATE(b.checked_out_at) = CURDATE()"
        );
        $ownerTodayStmt->execute([$ownerId]);
        $ownerToday = (int)$ownerTodayStmt->fetchColumn();

        $allOwnerStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(b.share_landowner), 0)
             FROM bookings b
             JOIN parking_spots p ON p.id = b.spot_id
             WHERE p.landowner_id = ? AND b.status = 'FINISHED'"
        );
        $allOwnerStmt->execute([$ownerId]);
        $ownerAllTime = (int)$allOwnerStmt->fetchColumn();

        $jukirStatsStmt = $pdo->prepare(
            "SELECT COUNT(*) AS handled_count,
                    COALESCE(SUM(share_jukir), 0) AS jukir_sum,
                    COALESCE(SUM(share_platform), 0) AS platform_sum
             FROM bookings
             WHERE attendant_id = ? AND status IN ('ACTIVE', 'FINISHED')"
        );
        $jukirStatsStmt->execute([$jukirId]);
        $jukirStats = $jukirStatsStmt->fetch();

        // Daftar garasi milik Landowner
        $gStmt = $pdo->prepare('SELECT * FROM parking_spots WHERE landowner_id = ? ORDER BY id ASC');
        $gStmt->execute([$ownerId]);
        $garages = array_map(fn($g) => [
            'id'            => (int)$g['id'],
            'name'          => $g['name'],
            'shortName'     => $g['short_name'],
            'address'       => $g['address'],
            'accessNote'    => $g['access_note'] ?: $g['address'],
            'attendantId'   => $g['attendant_id'] ? (int)$g['attendant_id'] : null,
            'jukirName'     => $g['jukir_label'],
            'slotsCar'      => (int)$g['slots_car'],
            'slotsBike'     => (int)$g['slots_bike'],
            'occupiedCar'   => (int)$g['occupied_car'],
            'occupiedBike'  => (int)$g['occupied_bike'],
            'priceFlatCar'  => (int)$g['price_mobil'],
            'priceFlatBike' => (int)$g['price_motor'],
            'isOpen'        => (bool)$g['is_open'],
        ], $gStmt->fetchAll());

        // Pos tugas tetap & daftar seluruh pos mitra (untuk fitur Rolling Shift Jukir)
        $aSpotStmt = $pdo->prepare('SELECT id, name, short_name, address, is_open FROM parking_spots WHERE attendant_id = ? ORDER BY id ASC');
        $aSpotStmt->execute([$jukirId]);
        $assignedSpots = array_map(fn($s) => [
            'id'        => (int)$s['id'],
            'name'      => $s['name'],
            'shortName' => $s['short_name'],
            'address'   => $s['address'],
            'isOpen'    => (bool)$s['is_open'],
        ], $aSpotStmt->fetchAll());

        $allSpotsRows = $pdo->query(
            "SELECT p.id, p.name, p.short_name, p.address, p.attendant_id, p.jukir_label, p.is_open,
                    (SELECT COUNT(*) FROM bookings b WHERE b.spot_id = p.id AND b.status IN ('WAITING_CHECKIN','ACTIVE')) AS live_count
             FROM parking_spots p ORDER BY p.id ASC"
        )->fetchAll();
        $allPartnerSpots = array_map(fn($s) => [
            'id'             => (int)$s['id'],
            'name'           => $s['name'],
            'shortName'      => $s['short_name'],
            'address'        => $s['address'],
            'jukirLabel'     => $s['jukir_label'],
            'isOpen'         => (bool)$s['is_open'],
            'isAssignedToMe' => ((int)($s['attendant_id'] ?? 0) === $user['id']),
            'liveCount'      => (int)$s['live_count'],
        ], $allSpotsRows);

        $activeSpot = $activeSpotRow ? [
            'id'             => (int)$activeSpotRow['id'],
            'name'           => $activeSpotRow['name'],
            'shortName'      => $activeSpotRow['short_name'],
            'address'        => $activeSpotRow['address'],
            'isOpen'         => (bool)$activeSpotRow['is_open'],
            'isAssignedToMe' => ((int)($activeSpotRow['attendant_id'] ?? 0) === $user['id']),
            'slotsCar'       => (int)$activeSpotRow['slots_car'],
            'slotsBike'      => (int)$activeSpotRow['slots_bike'],
            'occupiedCar'    => (int)$activeSpotRow['occupied_car'],
            'occupiedBike'   => (int)$activeSpotRow['occupied_bike'],
        ] : null;

        // Riwayat dompet & pencairan user aktif
        $txStmt = $pdo->prepare(
            'SELECT id, tx_type, amount, balance_after, description, created_at
             FROM wallet_transactions WHERE user_id = ? ORDER BY id DESC LIMIT 15'
        );
        $txStmt->execute([$user['id']]);

        $wdStmt = $pdo->prepare(
            'SELECT id, amount, bank_account, status, created_at
             FROM withdrawals WHERE user_id = ? ORDER BY id DESC LIMIT 10'
        );
        $wdStmt->execute([$user['id']]);

        jsonResponse([
            'ok'                    => true,
            'activeSpot'            => $activeSpot,
            'waitingQueue'          => $waitingQueue,
            'parkedVehicles'        => $activeVehicles,
            'myGarages'             => $garages,
            'assignedSpots'         => $assignedSpots,
            'allPartnerSpots'       => $allPartnerSpots,
            'landownerBalance'      => $ownerBal,
            'todayLandownerRevenue' => $ownerToday > 0 ? $ownerToday : $ownerAllTime,
            'landownerAllTime'      => $ownerAllTime,
            'attendantEarnings'     => $jukirBal,
            'attendantTotalEarned'  => (int)($jukirStats['jukir_sum'] ?? 0),
            'vehiclesManagedToday'  => (int)($jukirStats['handled_count'] ?? 0),
            'platformRevenueToday'  => (int)($jukirStats['platform_sum'] ?? 0),
            'walletLogs'            => $txStmt->fetchAll(),
            'withdrawals'           => $wdStmt->fetchAll(),
        ]);
    }

    if ($action === 'scan_in') {
        if ($user['role'] !== 'ATTENDANT') {
            jsonResponse(['ok' => false, 'message' => 'Hanya Petugas Juru Parkir yang dapat memvalidasi Check-In.'], 403);
        }
        $activeSpotRow = resolveAttendantActiveSpot($pdo, $user);
        if (!$activeSpotRow) {
            jsonResponse(['ok' => false, 'message' => 'Anda belum memilih Pos Jaga aktif. Pilih Pos Jaga terlebih dahulu di Terminal Juru Parkir.'], 422);
        }

        $data = getJsonBody();
        $bookingId   = (int)($data['booking_id'] ?? 0);
        $bookingCode = strtoupper(ltrim(trim((string)($data['booking_code'] ?? '')), '#'));

        if ($bookingId <= 0 && $bookingCode === '') {
            jsonResponse(['ok' => false, 'message' => 'Kode booking atau ID tiket wajib disertakan untuk Check-In.'], 422);
        }

        if ($bookingId > 0 && $bookingCode !== '') {
            $stmt = $pdo->prepare('SELECT b.*, p.short_name AS spot_short FROM bookings b JOIN parking_spots p ON p.id = b.spot_id WHERE b.id = ? LIMIT 1');
            $stmt->execute([$bookingId]);
            $booking = $stmt->fetch();
            if (!$booking || strtoupper($booking['booking_code']) !== $bookingCode) {
                jsonResponse(['ok' => false, 'message' => 'Kode booking #' . $bookingCode . ' tidak cocok dengan tiket yang dipilih!'], 422);
            }
        } elseif ($bookingCode !== '') {
            $stmt = $pdo->prepare('SELECT b.*, p.short_name AS spot_short FROM bookings b JOIN parking_spots p ON p.id = b.spot_id WHERE b.booking_code = ? LIMIT 1');
            $stmt->execute([$bookingCode]);
            $booking = $stmt->fetch();
        } else {
            $stmt = $pdo->prepare('SELECT b.*, p.short_name AS spot_short FROM bookings b JOIN parking_spots p ON p.id = b.spot_id WHERE b.id = ? LIMIT 1');
            $stmt->execute([$bookingId]);
            $booking = $stmt->fetch();
        }

        if (!$booking) {
            jsonResponse(['ok' => false, 'message' => 'Kode booking #' . ($bookingCode ?: (string)$bookingId) . ' tidak ditemukan di sistem.'], 404);
        }
        // Validasi isolasi Pos Jaga aktif!
        if ((int)$booking['spot_id'] !== (int)$activeSpotRow['id']) {
            jsonResponse([
                'ok'      => false,
                'message' => 'Ditolak: Tiket #' . $booking['booking_code'] . ' terdaftar di ' . $booking['spot_short'] . ', bukan di Pos Jaga aktif Anda (' . $activeSpotRow['short_name'] . '). Ganti Pos Jaga bila Anda sedang bertugas di sana.',
            ], 403);
        }
        if ($booking['status'] === 'ACTIVE') {
            jsonResponse(['ok' => false, 'message' => 'Tiket #' . $booking['booking_code'] . ' sudah berstatus Parkir Aktif. Gunakan menu Scan Keluar (Check-Out).'], 409);
        }
        if ($booking['status'] === 'FINISHED') {
            jsonResponse(['ok' => false, 'message' => 'Tiket #' . $booking['booking_code'] . ' sudah selesai (Check-Out) dan tidak dapat di-Check-In lagi.'], 409);
        }
        if ($booking['status'] !== 'WAITING_CHECKIN') {
            jsonResponse(['ok' => false, 'message' => 'Tiket #' . $booking['booking_code'] . ' sudah dibatalkan dan tidak valid untuk Check-In.'], 409);
        }

        $upd = $pdo->prepare("UPDATE bookings SET status = 'ACTIVE', checked_in_at = NOW(), attendant_id = ? WHERE id = ?");
        $upd->execute([$user['id'], $booking['id']]);

        jsonResponse([
            'ok'           => true,
            'booking_id'   => (int)$booking['id'],
            'booking_code' => $booking['booking_code'],
            'message'      => 'Scan Check-In #' . $booking['booking_code'] . ' (' . $booking['plate_number'] . ') di ' . $activeSpotRow['short_name'] . ' berhasil! Argometer server aktif.',
        ]);
    }

    if ($action === 'scan_out') {
        if ($user['role'] !== 'ATTENDANT') {
            jsonResponse(['ok' => false, 'message' => 'Hanya Petugas Juru Parkir yang dapat memproses Check-Out.'], 403);
        }
        $activeSpotRow = resolveAttendantActiveSpot($pdo, $user);
        if (!$activeSpotRow) {
            jsonResponse(['ok' => false, 'message' => 'Anda belum memilih Pos Jaga aktif. Pilih Pos Jaga terlebih dahulu di Terminal Juru Parkir.'], 422);
        }

        $data = getJsonBody();
        $bookingId             = (int)($data['booking_id'] ?? 0);
        $bookingCode           = strtoupper(ltrim(trim((string)($data['booking_code'] ?? '')), '#'));
        $scenario              = (string)($data['scenario'] ?? 'scenario_realtime');
        $overstayPaymentMethod = strtoupper(trim((string)($data['overstay_payment_method'] ?? 'AUTO_SALDO')));

        if ($bookingId <= 0 && $bookingCode === '') {
            jsonResponse(['ok' => false, 'message' => 'Kode booking atau ID tiket wajib disertakan untuk Check-Out.'], 422);
        }

        $pdo->beginTransaction();

        if ($bookingId > 0 && $bookingCode !== '') {
            $stmt = $pdo->prepare('SELECT b.*, p.short_name AS spot_short FROM bookings b JOIN parking_spots p ON p.id = b.spot_id WHERE b.id = ? LIMIT 1 FOR UPDATE');
            $stmt->execute([$bookingId]);
            $booking = $stmt->fetch();
            if (!$booking || strtoupper($booking['booking_code']) !== $bookingCode) {
                $pdo->rollBack();
                jsonResponse(['ok' => false, 'message' => 'Kode booking #' . $bookingCode . ' tidak cocok dengan tiket yang dipilih!'], 422);
            }
        } elseif ($bookingCode !== '') {
            $stmt = $pdo->prepare('SELECT b.*, p.short_name AS spot_short FROM bookings b JOIN parking_spots p ON p.id = b.spot_id WHERE b.booking_code = ? LIMIT 1 FOR UPDATE');
            $stmt->execute([$bookingCode]);
            $booking = $stmt->fetch();
        } else {
            $stmt = $pdo->prepare('SELECT b.*, p.short_name AS spot_short FROM bookings b JOIN parking_spots p ON p.id = b.spot_id WHERE b.id = ? LIMIT 1 FOR UPDATE');
            $stmt->execute([$bookingId]);
            $booking = $stmt->fetch();
        }

        if (!$booking) {
            $pdo->rollBack();
            jsonResponse(['ok' => false, 'message' => 'Kode booking #' . ($bookingCode ?: (string)$bookingId) . ' tidak ditemukan di sistem.'], 404);
        }
        // Validasi isolasi Pos Jaga aktif!
        if ((int)$booking['spot_id'] !== (int)$activeSpotRow['id']) {
            $pdo->rollBack();
            jsonResponse([
                'ok'      => false,
                'message' => 'Ditolak: Tiket #' . $booking['booking_code'] . ' terdaftar di ' . $booking['spot_short'] . ', bukan di Pos Jaga aktif Anda (' . $activeSpotRow['short_name'] . ').',
            ], 403);
        }
        if ($booking['status'] === 'WAITING_CHECKIN') {
            $pdo->rollBack();
            jsonResponse(['ok' => false, 'message' => 'Tiket #' . $booking['booking_code'] . ' belum Check-In. Lakukan Scan Masuk terlebih dahulu!'], 409);
        }
        if ($booking['status'] === 'FINISHED') {
            $pdo->rollBack();
            jsonResponse(['ok' => false, 'message' => 'Tiket #' . $booking['booking_code'] . ' sudah selesai (Check-Out) sebelumnya.'], 409);
        }
        if ($booking['status'] !== 'ACTIVE') {
            $pdo->rollBack();
            jsonResponse(['ok' => false, 'message' => 'Tiket #' . $booking['booking_code'] . ' berstatus dibatalkan dan tidak dapat di-Check-Out.'], 409);
        }

        // Perhitungan durasi & overstay server-side aktual (batas 3 jam Reguler / 6 jam Membership)
        $usedRuangPass = (bool)$booking['used_ruangpass'];
        $vehicleType   = strtoupper((string)$booking['vehicle_type']) === 'MOBIL' ? 'MOBIL' : 'MOTOR';
        $freeHours     = $usedRuangPass ? RP_MEMBERSHIP_DAILY_HRS : RP_REGULAR_FLAT_HOURS;
        $freeSec       = $freeHours * 3600;

        $overstayHours = 0;
        $durationLabel = $usedRuangPass ? '< 1 Menit (Paket 6j)' : '< 1 Menit (Flat)';
        $scenarioHoursMap = [
            'scenario_4h' => 4,
            'scenario_5h' => 5,
            'scenario_6h' => 6,
            'scenario_7h' => 7,
            'scenario_8h' => 8,
        ];
        if (isset($scenarioHoursMap[$scenario])) {
            $simHours = $scenarioHoursMap[$scenario];
            $overstayHours = max(0, $simHours - $freeHours);
            $durationLabel = $overstayHours > 0
                ? "{$simHours} Jam (+{$overstayHours} Jam)"
                : "{$simHours} Jam (" . ($usedRuangPass ? 'Paket 6j' : 'Flat') . ")";
        } else {
            $elapsedSec = 0;
            if (!empty($booking['checked_in_at'])) {
                $eStmt = $pdo->prepare('SELECT GREATEST(0, TIMESTAMPDIFF(SECOND, ?, NOW()))');
                $eStmt->execute([$booking['checked_in_at']]);
                $elapsedSec = (int)$eStmt->fetchColumn();
            }
            $h = (int)floor($elapsedSec / 3600);
            $m = (int)floor(($elapsedSec % 3600) / 60);
            if ($elapsedSec > $freeSec) {
                $overstayHours = (int)ceil(($elapsedSec - $freeSec) / 3600);
                $durationLabel = "{$h}j {$m}m (+{$overstayHours} Jam)";
            } else {
                $overstayHours = 0;
                $tag = $usedRuangPass ? 'Paket 6j' : 'Flat';
                $durationLabel = ($h > 0 || $m > 0) ? "{$h}j {$m}m ({$tag})" : "< 1 Menit ({$tag})";
            }
        }

        $overstayFee = $overstayHours * RP_OVERSTAY_PER_HOUR;
        $split = calculateSplitServer(
            (int)$booking['base_parking_tariff'],
            $overstayFee,
            (int)$booking['platform_fee'],
            $usedRuangPass,
            $vehicleType
        );

        // Pelunasan overstay yang konsisten untuk Reguler MAUPUN RuangPass (Auto-Debit Saldo atau QRIS di Pos bila saldo kurang)
        $driverId = (int)$booking['driver_id'];
        if ($overstayFee > 0) {
            $dStmt = $pdo->prepare('SELECT wallet_balance FROM users WHERE id = ? FOR UPDATE');
            $dStmt->execute([$driverId]);
            $driverBal = (int)$dStmt->fetchColumn();

            if ($overstayPaymentMethod === 'QRIS_POS') {
                $ovDesc = ($usedRuangPass ? 'Pelunasan Overstay RuangPass' : 'Pelunasan Overstay')
                    . ' via QRIS di Pos #' . $booking['booking_code'] . ' (' . $durationLabel . ' — Rp' . number_format($overstayFee, 0, ',', '.') . ')';
                logWalletTx($pdo, $driverId, (int)$booking['id'], 'OVERSTAY_PAY', 0, $driverBal, $ovDesc);
            } else {
                if ($driverBal < $overstayFee) {
                    $pdo->rollBack();
                    jsonResponse([
                        'ok'             => false,
                        'code'           => 'INSUFFICIENT_BALANCE',
                        'driver_balance' => $driverBal,
                        'overstay_fee'   => $overstayFee,
                        'message'        => 'Saldo RuangPay pengemudi (Rp ' . number_format($driverBal, 0, ',', '.') . ') tidak cukup untuk overstay Rp ' . number_format($overstayFee, 0, ',', '.') . '. Minta pengemudi Top Up atau lunasi via QRIS di Pos.',
                    ], 402);
                }
                $driverBal -= $overstayFee;
                $pdo->prepare('UPDATE users SET wallet_balance = ? WHERE id = ?')->execute([$driverBal, $driverId]);
                $ovDesc = $usedRuangPass
                    ? 'Auto-Debit Overstay RuangPass #' . $booking['booking_code'] . ' (' . $durationLabel . ')'
                    : 'Auto-Debit Overstay #' . $booking['booking_code'] . ' (' . $durationLabel . ')';
                logWalletTx($pdo, $driverId, (int)$booking['id'], 'OVERSTAY_PAY', -$overstayFee, $driverBal, $ovDesc);
            }
        }

        // Ambil pemilik lahan secara dinamis; upah Jukir 30% masuk ke Jukir yang bertugas & memproses Check-Out di pos!
        $spStmt = $pdo->prepare('SELECT id, landowner_id, attendant_id FROM parking_spots WHERE id = ? FOR UPDATE');
        $spStmt->execute([(int)$booking['spot_id']]);
        $spot = $spStmt->fetch();
        $landownerId = (int)($spot['landowner_id'] ?? getDefaultUserIdByRole($pdo, 'LANDOWNER'));
        $attendantId = (int)$user['id'];

        // Kredit Pemilik Lahan (40% reguler atau Pool Membership Rp2.400 Motor / Rp5.200 Mobil + 40% overstay)
        $lStmt = $pdo->prepare('SELECT wallet_balance FROM users WHERE id = ? FOR UPDATE');
        $lStmt->execute([$landownerId]);
        $ownerNewBal = (int)$lStmt->fetchColumn() + $split['share_landowner'];
        $pdo->prepare('UPDATE users SET wallet_balance = ? WHERE id = ?')->execute([$ownerNewBal, $landownerId]);
        $poolOwnerFmt = 'Rp' . number_format((int)($split['pool_landowner_base'] ?? 0), 0, ',', '.');
        $poolJukirFmt = 'Rp' . number_format((int)($split['pool_jukir_base'] ?? 0), 0, ',', '.');
        $ownerTxDesc = $usedRuangPass
            ? 'Alokasi Pool Membership ' . ucfirst(strtolower($vehicleType)) . ' Pemilik (' . $poolOwnerFmt . ($overstayFee > 0 ? ' + 40% Overstay' : '') . ') #' . $booking['booking_code']
            : 'Bagi Hasil Pemilik (40%) #' . $booking['booking_code'];
        logWalletTx($pdo, $landownerId, (int)$booking['id'], 'REVENUE_SHARE', $split['share_landowner'], $ownerNewBal, $ownerTxDesc);

        // Kredit Juru Parkir (30% reguler atau Pool Membership Rp1.800 Motor / Rp3.900 Mobil + 30% overstay)
        $aStmt = $pdo->prepare('SELECT wallet_balance FROM users WHERE id = ? FOR UPDATE');
        $aStmt->execute([$attendantId]);
        $jukirNewBal = (int)$aStmt->fetchColumn() + $split['share_jukir'];
        $pdo->prepare('UPDATE users SET wallet_balance = ? WHERE id = ?')->execute([$jukirNewBal, $attendantId]);
        $jukirTxDesc = $usedRuangPass
            ? 'Alokasi Pool Membership ' . ucfirst(strtolower($vehicleType)) . ' Jukir (' . $poolJukirFmt . ($overstayFee > 0 ? ' + 30% Overstay' : '') . ') #' . $booking['booking_code']
            : 'Upah Bagi Hasil Jukir (30%) #' . $booking['booking_code'];
        logWalletTx($pdo, $attendantId, (int)$booking['id'], 'REVENUE_SHARE', $split['share_jukir'], $jukirNewBal, $jukirTxDesc);

        // Lepaskan slot terisi
        if ($booking['vehicle_type'] === 'MOBIL') {
            $pdo->prepare('UPDATE parking_spots SET occupied_car = GREATEST(0, occupied_car - 1) WHERE id = ?')->execute([(int)$booking['spot_id']]);
        } else {
            $pdo->prepare('UPDATE parking_spots SET occupied_bike = GREATEST(0, occupied_bike - 1) WHERE id = ?')->execute([(int)$booking['spot_id']]);
        }

        // Finalisasi catatan booking
        $updB = $pdo->prepare(
            "UPDATE bookings
             SET status = 'FINISHED',
                 attendant_id = ?,
                 checked_out_at = NOW(),
                 actual_duration_label = ?,
                 overstay_hours = ?,
                 overstay_fee = ?,
                 total_user_paid = ?,
                 share_landowner = ?,
                 share_jukir = ?,
                 share_platform = ?
             WHERE id = ?"
        );
        $updB->execute([
            $attendantId,
            $durationLabel,
            $overstayHours,
            $overstayFee,
            $split['total_user_paid'],
            $split['share_landowner'],
            $split['share_jukir'],
            $split['share_platform'],
            (int)$booking['id'],
        ]);

        $pdo->commit();

        jsonResponse([
            'ok'           => true,
            'booking_id'   => (int)$booking['id'],
            'booking_code' => $booking['booking_code'],
            'duration'     => $durationLabel,
            'split'        => $split,
            'message'      => $usedRuangPass
                ? 'Check-out Membership ' . ucfirst(strtolower($vehicleType)) . ' #' . $booking['booking_code'] . ' selesai. Alokasi Pool 40:30:30 (Pemilik ' . $poolOwnerFmt . ', Jukir ' . $poolJukirFmt . ') tersalurkan.'
                : 'Check-out #' . $booking['booking_code'] . ' selesai! Bagi hasil 40:30:30 + Booking Fee Rp' . number_format($split['platform_fee'], 0, ',', '.') . ' tersalurkan.',
        ]);
    }

    jsonResponse(['ok' => false, 'message' => 'Aksi attendant tidak dikenal.'], 400);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonResponse(['ok' => false, 'message' => 'Kesalahan server: ' . $e->getMessage()], 500);
}
