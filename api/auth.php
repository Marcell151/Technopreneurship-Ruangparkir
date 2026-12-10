<?php
/**
 * API Autentikasi Lengkap (Login, Registrasi Multi-Peran, Lupa Kata Sandi OTP, Ubah Kata Sandi, Profil, Logout)
 * Enkripsi kata sandi BCRYPT & perlindungan data sesuai UU PDP No. 27/2022
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

$pdo = getDB();
$action = $_GET['action'] ?? ($_POST['action'] ?? 'me');

function makeAvatarInitials(string $name): string
{
    $clean = trim(preg_replace('/[^a-zA-Z0-9\s]/', '', $name));
    $parts = preg_split('/\s+/', $clean ?: 'RP');
    $first = strtoupper(substr($parts[0] ?? 'R', 0, 1));
    $second = isset($parts[1]) && $parts[1] !== ''
        ? strtoupper(substr($parts[1], 0, 1))
        : strtoupper(substr($parts[0] ?? 'P', 1, 1) ?: 'P');
    return $first . $second;
}

function maskPhone(string $phone): string
{
    $len = strlen($phone);
    if ($len <= 6) {
        return str_repeat('*', max(0, $len - 2)) . substr($phone, -2);
    }
    return substr($phone, 0, 4) . str_repeat('*', $len - 7) . substr($phone, -3);
}

function maskEmail(string $email): string
{
    if (!str_contains($email, '@')) {
        return '***';
    }
    [$local, $domain] = explode('@', $email, 2);
    $vis = min(2, strlen($local));
    return substr($local, 0, $vis) . str_repeat('*', max(3, strlen($local) - $vis)) . '@' . $domain;
}

function fetchUserPayload(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, role, name, phone, email, avatar_text, subtitle, nik_ktp, address,
                default_vehicle_type, default_plate, vehicle_model, attendant_code, shift_schedule,
                active_spot_id, bank_info, wallet_balance, is_verified, created_at
         FROM users WHERE id = ?'
    );
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if (!$user) {
        return ['user' => null];
    }
    $user['id'] = (int)$user['id'];
    $user['wallet_balance'] = (int)$user['wallet_balance'];
    $user['active_spot_id'] = $user['active_spot_id'] !== null ? (int)$user['active_spot_id'] : null;
    $user['is_verified'] = (bool)$user['is_verified'];

    $rpStmt = $pdo->prepare(
        "SELECT id, vehicle_type, price_paid, total_quota, remaining_quota, starts_at, expires_at, status
         FROM ruangpass_subscriptions
         WHERE user_id = ? AND status = 'ACTIVE' AND remaining_quota > 0 AND expires_at >= NOW()
         ORDER BY id DESC"
    );
    $rpStmt->execute([$userId]);
    $rpRows = $rpStmt->fetchAll();

    $memberships = [
        'MOTOR' => [
            'active'         => false,
            'id'             => null,
            'vehicleType'    => 'MOTOR',
            'remainingQuota' => 0,
            'totalQuota'     => RP_RUANGPASS_QUOTA,
            'validUntil'     => '30 Hari',
        ],
        'MOBIL' => [
            'active'         => false,
            'id'             => null,
            'vehicleType'    => 'MOBIL',
            'remainingQuota' => 0,
            'totalQuota'     => RP_RUANGPASS_QUOTA,
            'validUntil'     => '30 Hari',
        ],
    ];
    foreach ($rpRows as $row) {
        $vt = strtoupper((string)($row['vehicle_type'] ?? 'MOTOR')) === 'MOBIL' ? 'MOBIL' : 'MOTOR';
        if (!$memberships[$vt]['active']) {
            $memberships[$vt] = [
                'active'         => true,
                'id'             => (int)$row['id'],
                'vehicleType'    => $vt,
                'remainingQuota' => (int)$row['remaining_quota'],
                'totalQuota'     => (int)$row['total_quota'],
                'validUntil'     => date('d M Y', strtotime($row['expires_at'])),
            ];
        }
    }

    $primaryRp = $memberships['MOTOR']['active'] ? $memberships['MOTOR'] : ($memberships['MOBIL']['active'] ? $memberships['MOBIL'] : $memberships['MOTOR']);
    $ruangPass = [
        'active'         => $memberships['MOTOR']['active'] || $memberships['MOBIL']['active'],
        'id'             => $primaryRp['id'],
        'vehicleType'    => $primaryRp['vehicleType'],
        'remainingQuota' => $primaryRp['remainingQuota'],
        'totalQuota'     => $primaryRp['totalQuota'],
        'validUntil'     => $primaryRp['validUntil'],
        'motor'          => $memberships['MOTOR'],
        'mobil'          => $memberships['MOBIL'],
    ];

    $bmStmt = $pdo->prepare('SELECT spot_id FROM bookmarks WHERE user_id = ?');
    $bmStmt->execute([$userId]);
    $bookmarks = array_map(fn($r) => (int)$r['spot_id'], $bmStmt->fetchAll());

    return [
        'user'        => $user,
        'ruangPass'   => $ruangPass,
        'memberships' => $memberships,
        'bookmarks'   => $bookmarks,
    ];
}

try {
    if ($action === 'me') {
        if (empty($_SESSION['user_id'])) {
            jsonResponse(['ok' => true, 'authenticated' => false, 'user' => null]);
        }
        $payload = fetchUserPayload($pdo, (int)$_SESSION['user_id']);
        jsonResponse(['ok' => true, 'authenticated' => (bool)$payload['user']] + $payload);
    }

    if ($action === 'quick_accounts') {
        $rows = $pdo->query(
            "SELECT id, role, name, phone, email, avatar_text, subtitle, attendant_code, default_plate, wallet_balance
             FROM users
             ORDER BY FIELD(role, 'DRIVER', 'LANDOWNER', 'ATTENDANT'), id ASC"
        )->fetchAll();

        $accounts = array_map(fn($r) => [
            'id'            => (int)$r['id'],
            'role'          => $r['role'],
            'name'          => $r['name'],
            'phone'         => $r['phone'],
            'email'         => $r['email'],
            'avatarText'    => $r['avatar_text'],
            'subtitle'      => $r['subtitle'],
            'attendantCode' => $r['attendant_code'],
            'defaultPlate'  => $r['default_plate'],
            'walletBalance' => (int)$r['wallet_balance'],
        ], $rows);

        jsonResponse(['ok' => true, 'accounts' => $accounts]);
    }

    if ($action === 'login') {
        $data = getJsonBody();
        $identifier = trim((string)($data['identifier'] ?? ''));
        $password   = (string)($data['password'] ?? '');

        if ($identifier === '' || $password === '') {
            jsonResponse(['ok' => false, 'message' => 'Nomor HP/email dan kata sandi wajib diisi.'], 422);
        }

        $cleanPhone = preg_replace('/[^0-9]/', '', $identifier);
        $stmt = $pdo->prepare('SELECT * FROM users WHERE phone = ? OR phone = ? OR LOWER(email) = ? LIMIT 1');
        $stmt->execute([$identifier, $cleanPhone, strtolower($identifier)]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            jsonResponse(['ok' => false, 'message' => 'Nomor HP/email atau kata sandi tidak sesuai.'], 401);
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['user_role'] = $user['role'];

        $payload = fetchUserPayload($pdo, (int)$user['id']);
        jsonResponse(['ok' => true, 'message' => 'Selamat datang kembali, ' . $user['name'] . '!'] + $payload);
    }

    if ($action === 'register') {
        $data = getJsonBody();
        $role       = strtoupper(trim((string)($data['role'] ?? 'DRIVER')));
        $name       = trim((string)($data['name'] ?? ''));
        $phone      = preg_replace('/[^0-9]/', '', (string)($data['phone'] ?? ''));
        $email      = strtolower(trim((string)($data['email'] ?? '')));
        $pin        = (string)($data['pin'] ?? ($data['password'] ?? ''));
        $pinConfirm = (string)($data['pin_confirm'] ?? ($data['password_confirm'] ?? ''));
        $address    = trim((string)($data['address'] ?? ''));
        $nikKtp     = preg_replace('/[^0-9]/', '', (string)($data['nik_ktp'] ?? ''));
        $bankInfo   = trim((string)($data['bank_info'] ?? ''));

        // Driver fields
        $vehType    = strtoupper(trim((string)($data['default_vehicle_type'] ?? 'MOTOR')));
        $plate      = strtoupper(trim((string)($data['default_plate'] ?? ($data['detail'] ?? ''))));
        $vehModel   = trim((string)($data['vehicle_model'] ?? ''));

        // Attendant fields
        $shift      = trim((string)($data['shift_schedule'] ?? 'Shift Penuh (07:00–21:00)'));

        if (!in_array($role, ['DRIVER', 'LANDOWNER', 'ATTENDANT'], true)) {
            $role = 'DRIVER';
        }
        if (strlen($name) < 3) {
            jsonResponse(['ok' => false, 'message' => 'Nama lengkap minimal 3 karakter.'], 422);
        }
        if (strlen($phone) < 10 || strlen($phone) > 15) {
            jsonResponse(['ok' => false, 'message' => 'Nomor HP/WhatsApp harus terdiri dari 10–15 digit angka.'], 422);
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonResponse(['ok' => false, 'message' => 'Alamat email aktif yang valid wajib diisi.'], 422);
        }
        if (strlen($pin) < 6) {
            jsonResponse(['ok' => false, 'message' => 'Kata sandi / PIN keamanan minimal 6 karakter.'], 422);
        }
        if ($pinConfirm !== '' && $pin !== $pinConfirm) {
            jsonResponse(['ok' => false, 'message' => 'Konfirmasi kata sandi tidak cocok.'], 422);
        }

        // Validasi kelengkapan sesuai peran standar aplikasi nyata
        if ($role === 'DRIVER') {
            if (!in_array($vehType, ['MOTOR', 'MOBIL'], true)) {
                $vehType = 'MOTOR';
            }
            if ($plate === '') {
                jsonResponse(['ok' => false, 'message' => 'Nomor pelat kendaraan utama wajib diisi untuk Pengemudi.'], 422);
            }
            if ($vehModel === '') {
                $vehModel = $vehType === 'MOBIL' ? 'Mobil Pribadi' : 'Sepeda Motor';
            }
            $nikKtp = $nikKtp !== '' ? $nikKtp : null;
            $bankInfo = $bankInfo !== '' ? $bankInfo : null;
            $attCode = null;
            $shiftVal = null;
            $subtitle = $vehModel . ' • ' . $plate;
        } elseif ($role === 'LANDOWNER') {
            if (strlen($nikKtp) !== 16) {
                jsonResponse(['ok' => false, 'message' => 'NIK KTP (16 digit) wajib diisi untuk verifikasi Pemilik Lahan.'], 422);
            }
            if (strlen($address) < 8) {
                jsonResponse(['ok' => false, 'message' => 'Alamat lengkap domisili / lokasi lahan wajib diisi.'], 422);
            }
            if (strlen($bankInfo) < 6) {
                jsonResponse(['ok' => false, 'message' => 'Rekening bank / e-wallet pencairan bagi hasil wajib diisi.'], 422);
            }
            $vehType = 'MOTOR';
            $plate = null;
            $vehModel = null;
            $attCode = null;
            $shiftVal = null;
            $subtitle = 'Mitra Pemilik Lahan • ' . mb_substr($address, 0, 42);
        } else {
            // ATTENDANT
            if (strlen($nikKtp) !== 16) {
                jsonResponse(['ok' => false, 'message' => 'NIK KTP (16 digit) wajib diisi untuk pendaftaran Juru Parkir.'], 422);
            }
            if (strlen($address) < 8) {
                jsonResponse(['ok' => false, 'message' => 'Alamat domisili Juru Parkir wajib diisi.'], 422);
            }
            if (strlen($bankInfo) < 6) {
                jsonResponse(['ok' => false, 'message' => 'Rekening bank / e-wallet penerimaan upah (30%) wajib diisi.'], 422);
            }
            $vehType = 'MOTOR';
            $plate = null;
            $vehModel = null;
            $shiftVal = $shift !== '' ? $shift : 'Shift Penuh (07:00–21:00)';

            // Generate next unique attendant code (JK-06, JK-07, ...)
            $maxNum = (int)$pdo->query(
                "SELECT COALESCE(MAX(CAST(SUBSTRING(attendant_code, 4) AS UNSIGNED)), 0)
                 FROM users WHERE attendant_code LIKE 'JK-%'"
            )->fetchColumn();
            $attCode = 'JK-' . str_pad((string)($maxNum + 1), 2, '0', STR_PAD_LEFT);
            $subtitle = 'Petugas Juru Parkir • ID ' . $attCode;
        }

        $chk = $pdo->prepare('SELECT id, phone, email FROM users WHERE phone = ? OR LOWER(email) = ? LIMIT 1');
        $chk->execute([$phone, $email]);
        if ($existing = $chk->fetch()) {
            $dupField = ($existing['phone'] === $phone) ? 'Nomor HP' : 'Email';
            jsonResponse(['ok' => false, 'message' => $dupField . ' sudah terdaftar. Silakan masuk atau gunakan fitur Lupa Kata Sandi.'], 409);
        }

        $avatar = makeAvatarInitials($name);
        $hash = password_hash($pin, PASSWORD_BCRYPT);

        $ins = $pdo->prepare(
            'INSERT INTO users
             (role, name, phone, email, password_hash, avatar_text, subtitle, nik_ktp, address,
              default_vehicle_type, default_plate, vehicle_model, attendant_code, shift_schedule,
              bank_info, wallet_balance, is_verified)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1)'
        );
        $ins->execute([
            $role,
            $name,
            $phone,
            $email,
            $hash,
            $avatar,
            $subtitle,
            $nikKtp,
            $address !== '' ? $address : null,
            $vehType,
            $plate,
            $vehModel,
            $attCode,
            $shiftVal,
            $bankInfo,
        ]);
        $newId = (int)$pdo->lastInsertId();

        session_regenerate_id(true);
        $_SESSION['user_id'] = $newId;
        $_SESSION['user_role'] = $role;

        $payload = fetchUserPayload($pdo, $newId);
        jsonResponse(['ok' => true, 'message' => 'Pendaftaran akun berhasil! Selamat datang di RuangParkir, ' . $name . '.'] + $payload, 201);
    }

    if ($action === 'update_profile') {
        $user = requireAuthUser($pdo);
        $data = getJsonBody();

        $name         = trim((string)($data['name'] ?? $user['name']));
        $email        = strtolower(trim((string)($data['email'] ?? $user['email'])));
        $address      = trim((string)($data['address'] ?? ($user['address'] ?? '')));
        $vehType      = strtoupper(trim((string)($data['default_vehicle_type'] ?? ($user['default_vehicle_type'] ?? 'MOTOR'))));
        $defaultPlate = strtoupper(trim((string)($data['default_plate'] ?? ($user['default_plate'] ?? ''))));
        $vehModel     = trim((string)($data['vehicle_model'] ?? ($user['vehicle_model'] ?? '')));
        $nikKtp       = preg_replace('/[^0-9]/', '', (string)($data['nik_ktp'] ?? ($user['nik_ktp'] ?? '')));
        $bankInfo     = trim((string)($data['bank_info'] ?? ($user['bank_info'] ?? '')));
        $shift        = trim((string)($data['shift_schedule'] ?? ($user['shift_schedule'] ?? '')));

        if (strlen($name) < 3) {
            jsonResponse(['ok' => false, 'message' => 'Nama lengkap minimal 3 karakter.'], 422);
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonResponse(['ok' => false, 'message' => 'Format alamat email tidak valid.'], 422);
        }
        if ($nikKtp !== '' && strlen($nikKtp) !== 16) {
            jsonResponse(['ok' => false, 'message' => 'NIK KTP harus terdiri dari tepat 16 digit angka.'], 422);
        }
        if (!in_array($vehType, ['MOTOR', 'MOBIL'], true)) {
            $vehType = 'MOTOR';
        }

        // Check duplicate email against other accounts
        $chk = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = ? AND id <> ? LIMIT 1');
        $chk->execute([$email, $user['id']]);
        if ($chk->fetch()) {
            jsonResponse(['ok' => false, 'message' => 'Email tersebut sudah digunakan oleh akun lain.'], 409);
        }

        $avatar = makeAvatarInitials($name);
        $subtitle = match ($user['role']) {
            'LANDOWNER' => 'Mitra Pemilik Lahan' . ($address !== '' ? (' • ' . mb_substr($address, 0, 42)) : ''),
            'ATTENDANT' => 'Petugas Juru Parkir' . (!empty($user['attendant_code']) ? (' • ID ' . $user['attendant_code']) : ''),
            default     => ($vehModel !== '' ? $vehModel : ($vehType === 'MOBIL' ? 'Mobil Pribadi' : 'Sepeda Motor'))
                           . ($defaultPlate !== '' ? (' • ' . $defaultPlate) : ''),
        };

        $upd = $pdo->prepare(
            'UPDATE users
             SET name = ?, email = ?, avatar_text = ?, subtitle = ?, nik_ktp = ?, address = ?,
                 default_vehicle_type = ?, default_plate = ?, vehicle_model = ?, shift_schedule = ?, bank_info = ?
             WHERE id = ?'
        );
        $upd->execute([
            $name,
            $email,
            $avatar,
            $subtitle,
            $nikKtp !== '' ? $nikKtp : null,
            $address !== '' ? $address : null,
            $vehType,
            $defaultPlate !== '' ? $defaultPlate : null,
            $vehModel !== '' ? $vehModel : null,
            $shift !== '' ? $shift : null,
            $bankInfo !== '' ? $bankInfo : null,
            $user['id'],
        ]);

        $payload = fetchUserPayload($pdo, $user['id']);
        jsonResponse(['ok' => true, 'message' => 'Profil berhasil diperbarui dan tersimpan di database.'] + $payload);
    }

    if ($action === 'change_password') {
        $user = requireAuthUser($pdo);
        $data = getJsonBody();
        $currentPassword = (string)($data['current_password'] ?? '');
        $newPassword     = (string)($data['new_password'] ?? '');
        $confirmPassword = (string)($data['confirm_password'] ?? '');

        if ($currentPassword === '' || $newPassword === '') {
            jsonResponse(['ok' => false, 'message' => 'Kata sandi lama dan kata sandi baru wajib diisi.'], 422);
        }
        if (strlen($newPassword) < 6) {
            jsonResponse(['ok' => false, 'message' => 'Kata sandi baru minimal 6 karakter.'], 422);
        }
        if ($confirmPassword !== '' && $newPassword !== $confirmPassword) {
            jsonResponse(['ok' => false, 'message' => 'Konfirmasi kata sandi baru tidak cocok.'], 422);
        }

        $hStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $hStmt->execute([$user['id']]);
        $currentHash = (string)$hStmt->fetchColumn();
        if (!password_verify($currentPassword, $currentHash)) {
            jsonResponse(['ok' => false, 'message' => 'Kata sandi saat ini tidak sesuai.'], 401);
        }

        $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, $user['id']]);

        jsonResponse(['ok' => true, 'message' => 'Kata sandi berhasil diperbarui. Gunakan kata sandi baru pada sesi masuk berikutnya.']);
    }

    if ($action === 'forgot_request') {
        $data = getJsonBody();
        $identifier = trim((string)($data['identifier'] ?? ''));
        if ($identifier === '') {
            jsonResponse(['ok' => false, 'message' => 'Masukkan nomor HP atau alamat email akun yang terdaftar.'], 422);
        }

        $cleanPhone = preg_replace('/[^0-9]/', '', $identifier);
        $stmt = $pdo->prepare('SELECT id, name, phone, email FROM users WHERE phone = ? OR phone = ? OR LOWER(email) = ? LIMIT 1');
        $stmt->execute([$identifier, $cleanPhone, strtolower($identifier)]);
        $u = $stmt->fetch();

        if (!$u) {
            jsonResponse(['ok' => false, 'message' => 'Akun dengan nomor HP atau email tersebut tidak ditemukan.'], 404);
        }

        // Batalkan kode OTP lama yang belum dipakai
        $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')
            ->execute([(int)$u['id']]);

        $otp = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        $pdo->prepare(
            'INSERT INTO password_resets (user_id, reset_code, expires_at)
             VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))'
        )->execute([(int)$u['id'], $otp]);

        $isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', 'localhost'], true);
        $res = [
            'ok'              => true,
            'account_name'    => $u['name'],
            'masked_phone'    => maskPhone((string)$u['phone']),
            'masked_email'    => maskEmail((string)$u['email']),
            'expires_minutes' => 15,
            'message'         => 'Kode verifikasi 6 digit telah diterbitkan untuk akun ' . $u['name'] . ' (berlaku 15 menit).',
        ];
        if ($isLocal) {
            // Di server lokal tanpa SMTP/WhatsApp gateway eksternal, tampilkan kode di notifikasi in-app agar alur reset sandi bisa langsung diuji nyata
            $res['otp_code'] = $otp;
        }
        jsonResponse($res);
    }

    if ($action === 'forgot_reset') {
        $data = getJsonBody();
        $identifier      = trim((string)($data['identifier'] ?? ''));
        $resetCodeRaw    = trim((string)($data['reset_code'] ?? ''));
        $newPassword     = (string)($data['new_password'] ?? '');
        $confirmPassword = (string)($data['confirm_password'] ?? '');

        if ($identifier === '' || !preg_match('/^\d{6}$/', $resetCodeRaw)) {
            jsonResponse(['ok' => false, 'message' => 'Nomor HP/email dan kode OTP tepat 6 digit angka wajib diisi.'], 422);
        }
        $resetCode = $resetCodeRaw;
        if (strlen($newPassword) < 6) {
            jsonResponse(['ok' => false, 'message' => 'Kata sandi baru minimal 6 karakter.'], 422);
        }
        if ($confirmPassword !== '' && $newPassword !== $confirmPassword) {
            jsonResponse(['ok' => false, 'message' => 'Konfirmasi kata sandi baru tidak cocok.'], 422);
        }

        $cleanPhone = preg_replace('/[^0-9]/', '', $identifier);
        $uStmt = $pdo->prepare('SELECT id, name FROM users WHERE phone = ? OR phone = ? OR LOWER(email) = ? LIMIT 1');
        $uStmt->execute([$identifier, $cleanPhone, strtolower($identifier)]);
        $u = $uStmt->fetch();
        if (!$u) {
            jsonResponse(['ok' => false, 'message' => 'Akun tidak ditemukan.'], 404);
        }

        $pdo->beginTransaction();
        $rStmt = $pdo->prepare(
            'SELECT id FROM password_resets
             WHERE user_id = ? AND reset_code = ? AND used_at IS NULL AND expires_at >= NOW()
             ORDER BY id DESC LIMIT 1 FOR UPDATE'
        );
        $rStmt->execute([(int)$u['id'], $resetCode]);
        $resetRow = $rStmt->fetch();
        if (!$resetRow) {
            $pdo->rollBack();
            jsonResponse(['ok' => false, 'message' => 'Kode OTP tidak valid atau sudah kedaluwarsa. Silakan minta kode baru.'], 400);
        }

        $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, (int)$u['id']]);
        $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?')->execute([(int)$resetRow['id']]);
        $pdo->commit();

        jsonResponse([
            'ok'      => true,
            'message' => 'Kata sandi akun ' . $u['name'] . ' berhasil diatur ulang! Silakan masuk dengan kata sandi baru Anda.',
        ]);
    }

    if ($action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        jsonResponse(['ok' => true, 'message' => 'Anda telah keluar dari sistem.']);
    }

    jsonResponse(['ok' => false, 'message' => 'Aksi autentikasi tidak dikenal.'], 400);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonResponse(['ok' => false, 'message' => 'Kesalahan server: ' . $e->getMessage()], 500);
}
