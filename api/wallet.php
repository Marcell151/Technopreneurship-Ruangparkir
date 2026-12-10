<?php
/**
 * API Dompet RuangPay (Top Up), Pencairan Saldo Mitra Pemilik Lahan & Juru Parkir (Min. Rp50.000),
 * serta Pembelian Membership Bulanan (Motor Rp210.000 / Mobil Rp430.000 — 30 Hari, Patokan 6 Jam/Hari)
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

$pdo = getDB();
$action = $_GET['action'] ?? 'logs';

try {
    $user = requireAuthUser($pdo);

    if ($action === 'topup') {
        if ($user['role'] !== 'DRIVER') {
            jsonResponse(['ok' => false, 'message' => 'Top Up RuangPay hanya tersedia untuk akun Pengemudi.'], 403);
        }
        $data = getJsonBody();
        $amount = (int)($data['amount'] ?? 0);
        if ($amount < 10000 || $amount > 5000000) {
            jsonResponse(['ok' => false, 'message' => 'Nominal Top Up harus antara Rp10.000 hingga Rp5.000.000.'], 422);
        }

        $pdo->beginTransaction();
        $uStmt = $pdo->prepare('SELECT wallet_balance FROM users WHERE id = ? FOR UPDATE');
        $uStmt->execute([$user['id']]);
        $newBal = (int)$uStmt->fetchColumn() + $amount;
        $pdo->prepare('UPDATE users SET wallet_balance = ? WHERE id = ?')->execute([$newBal, $user['id']]);
        logWalletTx($pdo, $user['id'], null, 'TOPUP', $amount, $newBal, 'Top Up Saldo RuangPay');
        $pdo->commit();

        jsonResponse([
            'ok'             => true,
            'wallet_balance' => $newBal,
            'message'        => 'Top Up Rp ' . number_format($amount, 0, ',', '.') . ' berhasil masuk ke saldo RuangPay!',
        ]);
    }

    if ($action === 'withdraw') {
        if (!in_array($user['role'], ['LANDOWNER', 'ATTENDANT'], true)) {
            jsonResponse(['ok' => false, 'message' => 'Pencairan saldo hanya tersedia untuk Mitra Pemilik Lahan dan Juru Parkir.'], 403);
        }
        $data = getJsonBody();
        $amount = (int)($data['amount'] ?? 0);
        if ($amount < RP_MIN_WITHDRAW) {
            jsonResponse(['ok' => false, 'message' => 'Minimal pencairan dana sesuai ketentuan adalah Rp 50.000.'], 422);
        }

        $pdo->beginTransaction();
        $uStmt = $pdo->prepare('SELECT wallet_balance, bank_info, name, role FROM users WHERE id = ? FOR UPDATE');
        $uStmt->execute([$user['id']]);
        $u = $uStmt->fetch();
        $bal = (int)$u['wallet_balance'];
        if ($bal < $amount) {
            $pdo->rollBack();
            jsonResponse(['ok' => false, 'message' => 'Saldo tersedia tidak mencukupi untuk penarikan ini.'], 402);
        }

        $newBal = $bal - $amount;
        $bank = trim((string)($u['bank_info'] ?? ''));
        if ($bank === '') {
            $pdo->rollBack();
            jsonResponse(['ok' => false, 'message' => 'Harap lengkapi rekening bank / e-wallet di menu Profil sebelum menarik dana.'], 422);
        }

        $roleLabel = $u['role'] === 'ATTENDANT' ? 'Upah Juru Parkir' : 'Saldo Pemilik Lahan';
        $pdo->prepare('UPDATE users SET wallet_balance = ? WHERE id = ?')->execute([$newBal, $user['id']]);
        $pdo->prepare("INSERT INTO withdrawals (user_id, amount, bank_account, status) VALUES (?, ?, ?, 'PROCESSED')")
            ->execute([$user['id'], $amount, $bank]);
        logWalletTx($pdo, $user['id'], null, 'WITHDRAW', -$amount, $newBal, 'Pencairan ' . $roleLabel . ' ke ' . $bank);
        $pdo->commit();

        jsonResponse([
            'ok'             => true,
            'wallet_balance' => $newBal,
            'message'        => 'Pencairan Rp ' . number_format($amount, 0, ',', '.') . ' ke ' . $bank . ' berhasil diproses!',
        ]);
    }

    if ($action === 'buy_ruangpass') {
        if ($user['role'] !== 'DRIVER') {
            jsonResponse(['ok' => false, 'message' => 'Paket Membership Bulanan khusus untuk akun Pengemudi.'], 403);
        }
        $data = getJsonBody();
        $method = strtoupper(trim((string)($data['payment_method'] ?? 'SALDO')));
        if (!in_array($method, ['SALDO', 'QRIS'], true)) {
            $method = 'SALDO';
        }
        $vehicleType = strtoupper(trim((string)($data['vehicle_type'] ?? 'MOTOR')));
        if (!in_array($vehicleType, ['MOTOR', 'MOBIL'], true)) {
            $vehicleType = 'MOTOR';
        }
        $plan = getMembershipPlan($vehicleType);

        $pdo->beginTransaction();
        $uStmt = $pdo->prepare('SELECT wallet_balance FROM users WHERE id = ? FOR UPDATE');
        $uStmt->execute([$user['id']]);
        $bal = (int)$uStmt->fetchColumn();

        if ($method === 'SALDO') {
            if ($bal < $plan['price']) {
                $pdo->rollBack();
                jsonResponse([
                    'ok'      => false,
                    'code'    => 'INSUFFICIENT_BALANCE',
                    'message' => 'Saldo RuangPay kurang untuk ' . $plan['short_label'] . ' (Rp ' . number_format($plan['price'], 0, ',', '.') . '). Silakan Top Up terlebih dahulu.',
                ], 402);
            }
            $bal -= $plan['price'];
            $pdo->prepare('UPDATE users SET wallet_balance = ? WHERE id = ?')->execute([$bal, $user['id']]);
            logWalletTx($pdo, $user['id'], null, 'RUANGPASS_BUY', -$plan['price'], $bal, 'Pembelian ' . $plan['label']);
        }

        $rpStmt = $pdo->prepare(
            "SELECT * FROM ruangpass_subscriptions WHERE user_id = ? AND vehicle_type = ? AND status = 'ACTIVE' AND expires_at >= NOW() ORDER BY id DESC LIMIT 1 FOR UPDATE"
        );
        $rpStmt->execute([$user['id'], $plan['vehicle_type']]);
        $existing = $rpStmt->fetch();

        if ($existing) {
            $newRem = (int)$existing['remaining_quota'] + $plan['quota'];
            $newTot = (int)$existing['total_quota'] + $plan['quota'];
            $newExp = date('Y-m-d H:i:s', strtotime('+30 days'));
            $pdo->prepare('UPDATE ruangpass_subscriptions SET remaining_quota = ?, total_quota = ?, expires_at = ? WHERE id = ?')
                ->execute([$newRem, $newTot, $newExp, $existing['id']]);
        } else {
            $starts = date('Y-m-d H:i:s');
            $expires = date('Y-m-d H:i:s', strtotime('+30 days'));
            $pdo->prepare(
                'INSERT INTO ruangpass_subscriptions
                 (user_id, vehicle_type, price_paid, total_quota, remaining_quota, landowner_pool, jukir_pool, platform_margin, payment_method, status, starts_at, expires_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "ACTIVE", ?, ?)'
            )->execute([
                $user['id'], $plan['vehicle_type'], $plan['price'], $plan['quota'], $plan['quota'],
                $plan['owner_pool'], $plan['jukir_pool'], $plan['platform_margin'],
                $method, $starts, $expires,
            ]);
            $newRem = $plan['quota'];
            $newTot = $plan['quota'];
            $newExp = $expires;
        }

        $pdo->commit();

        jsonResponse([
            'ok'             => true,
            'wallet_balance' => $bal,
            'vehicle_type'   => $plan['vehicle_type'],
            'ruangPass'      => [
                'active'         => true,
                'vehicleType'    => $plan['vehicle_type'],
                'remainingQuota' => $newRem,
                'totalQuota'     => $newTot,
                'validUntil'     => date('d M Y', strtotime($newExp)),
            ],
            'message'        => $plan['short_label'] . ' aktif! ' . $newRem . ' sesi harian (maks. 6 jam/hari, bebas Booking Fee) siap digunakan.',
        ]);
    }

    // Default: logs + withdrawals
    $stmt = $pdo->prepare('SELECT * FROM wallet_transactions WHERE user_id = ? ORDER BY id DESC LIMIT 25');
    $stmt->execute([$user['id']]);
    $wStmt = $pdo->prepare('SELECT id, amount, bank_account, status, created_at FROM withdrawals WHERE user_id = ? ORDER BY id DESC LIMIT 10');
    $wStmt->execute([$user['id']]);

    jsonResponse([
        'ok'          => true,
        'logs'        => $stmt->fetchAll(),
        'withdrawals' => $wStmt->fetchAll(),
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonResponse(['ok' => false, 'message' => 'Kesalahan server: ' . $e->getMessage()], 500);
}
