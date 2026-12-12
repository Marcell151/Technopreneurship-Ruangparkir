<?php
/**
 * API Lahan Parkir Warga (Spots), Daftar Petugas, Ulasan, & Bookmark — Fokus Layanan Parkir Inti
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

$pdo = getDB();
$action = $_GET['action'] ?? 'list';

function getSpotRequestData(): array
{
    $ct = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_contains($ct, 'multipart/form-data') || !empty($_POST) || !empty($_FILES)) {
        return $_POST;
    }
    return getJsonBody();
}

function handleSpotPhotoUpload(string $fieldName = 'photo'): ?string
{
    if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
        return null;
    }
    $f = $_FILES[$fieldName];
    $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($err !== UPLOAD_ERR_OK) {
        jsonResponse(['ok' => false, 'message' => 'Gagal mengunggah foto lokasi (kode error: ' . $err . ').'], 422);
    }
    $size = (int)($f['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        jsonResponse(['ok' => false, 'message' => 'Ukuran foto lokasi maksimal 5 MB.'], 422);
    }
    $tmp = (string)($f['tmp_name'] ?? '');
    $imgInfo = @getimagesize($tmp);
    if ($imgInfo === false || empty($imgInfo['mime'])) {
        jsonResponse(['ok' => false, 'message' => 'File yang diunggah bukan gambar yang valid (gunakan JPG, PNG, atau WebP).'], 422);
    }
    $mimeMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    $mime = strtolower((string)$imgInfo['mime']);
    if (!isset($mimeMap[$mime])) {
        jsonResponse(['ok' => false, 'message' => 'Format foto harus JPG, PNG, atau WebP.'], 422);
    }
    $ext = $mimeMap[$mime];
    $uploadDir = __DIR__ . '/../assets/uploads';
    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0775, true)) {
        jsonResponse(['ok' => false, 'message' => 'Folder penyimpanan foto (assets/uploads) tidak dapat dibuat.'], 500);
    }
    $filename = 'spot_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $dest = $uploadDir . '/' . $filename;
    if (!@move_uploaded_file($tmp, $dest)) {
        if (!@copy($tmp, $dest)) {
            jsonResponse(['ok' => false, 'message' => 'Gagal menyimpan file foto lokasi ke server.'], 500);
        }
    }
    return './assets/uploads/' . $filename;
}

try {
    if ($action === 'list') {
        $rows = $pdo->query(
            'SELECT p.*, u.name AS landowner_name
             FROM parking_spots p
             LEFT JOIN users u ON u.id = p.landowner_id
             ORDER BY p.distance_m ASC, p.id ASC'
        )->fetchAll();

        // Ambil ulasan nyata per lahan dalam satu query efisien
        $revRows = $pdo->query(
            'SELECT r.spot_id, r.rating, r.feedback_tags, r.comment, r.created_at,
                    u.name AS driver_name, u.avatar_text
             FROM reviews r
             JOIN users u ON u.id = r.driver_id
             ORDER BY r.id DESC'
        )->fetchAll();
        $reviewsBySpot = [];
        foreach ($revRows as $rv) {
            $sid = (int)$rv['spot_id'];
            if (!isset($reviewsBySpot[$sid])) {
                $reviewsBySpot[$sid] = [];
            }
            if (count($reviewsBySpot[$sid]) < 5) {
                $reviewsBySpot[$sid][] = [
                    'driverName'   => $rv['driver_name'],
                    'avatarText'   => $rv['avatar_text'],
                    'rating'       => (int)$rv['rating'],
                    'feedbackTags' => $rv['feedback_tags'] ? array_values(array_filter(array_map('trim', explode(',', $rv['feedback_tags'])))) : [],
                    'comment'      => $rv['comment'] ?: '',
                    'date'         => date('d M Y', strtotime($rv['created_at'])),
                ];
            }
        }

        $spots = [];
        foreach ($rows as $r) {
            $availCar  = max(0, (int)$r['slots_car'] - (int)$r['occupied_car']);
            $availBike = max(0, (int)$r['slots_bike'] - (int)$r['occupied_bike']);
            $availMain = ($r['category'] === 'Motor') ? $availBike : ($availCar > 0 ? $availCar : $availBike);
            $totalMain = ($r['category'] === 'Motor') ? (int)$r['slots_bike'] : (int)$r['slots_car'];
            $sid = (int)$r['id'];

            $spots[] = [
                'id'             => $sid,
                'landownerId'    => (int)$r['landowner_id'],
                'landownerName'  => $r['landowner_name'] ?: 'Mitra Pemilik Lahan',
                'attendantId'    => $r['attendant_id'] ? (int)$r['attendant_id'] : null,
                'name'           => $r['name'],
                'shortName'      => $r['short_name'],
                'category'       => $r['category'],
                'address'        => $r['address'],
                'accessNote'     => $r['access_note'] ?: $r['address'],
                'distance'       => (int)$r['distance_m'] . 'm',
                'distanceNum'    => (int)$r['distance_m'],
                'slotsCar'       => (int)$r['slots_car'],
                'slotsBike'      => (int)$r['slots_bike'],
                'occupiedCar'    => (int)$r['occupied_car'],
                'occupiedBike'   => (int)$r['occupied_bike'],
                'availableCar'   => $availCar,
                'availableBike'  => $availBike,
                'availableSlots' => $availMain,
                'totalSlots'     => max(1, $totalMain),
                'rating'         => (float)$r['rating_avg'],
                'reviews'        => (int)$r['reviews_count'],
                'recentReviews'  => $reviewsBySpot[$sid] ?? [],
                'priceMotor'     => (int)$r['price_motor'],
                'priceMobil'     => (int)$r['price_mobil'],
                'jukirName'      => $r['jukir_label'],
                'jukirPhone'     => $r['jukir_phone'],
                'facilities'     => json_decode($r['facilities_json'] ?: '[]', true) ?: [],
                'photo'          => $r['photo_url'],
                'top'            => $r['map_top'],
                'left'           => $r['map_left'],
                'lat'            => isset($r['latitude']) ? (float)$r['latitude'] : -7.9428,
                'lng'            => isset($r['longitude']) ? (float)$r['longitude'] : 112.6163,
                'isOpen'         => (bool)$r['is_open'],
                'isFull'         => ($availCar <= 0 && $availBike <= 0),
            ];
        }

        jsonResponse(['ok' => true, 'spots' => $spots]);
    }

    if ($action === 'attendants') {
        $rows = $pdo->query(
            "SELECT id, name, phone, attendant_code, shift_schedule
             FROM users WHERE role = 'ATTENDANT' ORDER BY id ASC"
        )->fetchAll();
        $list = array_map(fn($a) => [
            'id'            => (int)$a['id'],
            'name'          => $a['name'],
            'phone'         => $a['phone'],
            'attendantCode' => $a['attendant_code'] ?: ('JK-0' . $a['id']),
            'shiftSchedule' => $a['shift_schedule'] ?: 'Shift Penuh (07:00–21:00)',
        ], $rows);
        jsonResponse(['ok' => true, 'attendants' => $list]);
    }

    if ($action === 'create') {
        $user = requireAuthUser($pdo);
        if ($user['role'] !== 'LANDOWNER') {
            jsonResponse(['ok' => false, 'message' => 'Hanya akun Pemilik Lahan yang dapat mendaftarkan garasi baru.'], 403);
        }
        $data = getSpotRequestData();
        $name        = trim((string)($data['name'] ?? ''));
        $address     = trim((string)($data['address'] ?? ''));
        $accessNote  = trim((string)($data['access_note'] ?? $address));
        $slotsCar    = max(0, (int)($data['slots_car'] ?? 2));
        $slotsBike   = max(0, (int)($data['slots_bike'] ?? 5));
        $attendantId = (int)($data['attendant_id'] ?? 0);
        $rawFac      = $data['facilities'] ?? null;
        if (is_string($rawFac) && $rawFac !== '') {
            $decodedFac = json_decode($rawFac, true);
            $rawFac = is_array($decodedFac) ? $decodedFac : array_map('trim', explode(',', $rawFac));
        }
        $facilities  = is_array($rawFac) && count($rawFac) > 0
            ? array_values(array_filter(array_map('trim', $rawFac)))
            : ['Mitra Terverifikasi', 'Dijaga Jukir', 'Akses Mudah'];

        if ($name === '' || $address === '' || ($slotsCar + $slotsBike) <= 0) {
            jsonResponse(['ok' => false, 'message' => 'Nama lahan, alamat, dan minimal 1 slot wajib diisi.'], 422);
        }

        $uploadedPhoto = handleSpotPhotoUpload('photo');

        // Ambil petugas juru parkir valid dari database
        if ($attendantId > 0) {
            $aStmt = $pdo->prepare("SELECT id, name, phone, attendant_code FROM users WHERE id = ? AND role = 'ATTENDANT' LIMIT 1");
            $aStmt->execute([$attendantId]);
            $att = $aStmt->fetch();
        } else {
            $att = false;
        }
        if (!$att) {
            $att = $pdo->query("SELECT id, name, phone, attendant_code FROM users WHERE role = 'ATTENDANT' ORDER BY id ASC LIMIT 1")->fetch();
        }
        $realAttId = $att ? (int)$att['id'] : null;
        $jukirLabel = $att
            ? ($att['name'] . ' (ID: ' . ($att['attendant_code'] ?: 'JK-01') . ')')
            : 'Petugas Juru Parkir Resmi';
        $jukirPhone = $att ? $att['phone'] : '0878-9988-7766';

        $shortName = implode(' ', array_slice(preg_split('/\s+/', $name), 0, 2));
        $category  = $slotsCar > 0 ? 'Mobil' : 'Motor';
        $positions = [['38%', '64%'], ['62%', '20%'], ['22%', '68%'], ['50%', '72%']];
        $malangCoords = [[-7.9465, 112.6138], [-7.9512, 112.6185], [-7.9401, 112.6202], [-7.9554, 112.6152]];
        $cnt = (int)$pdo->query('SELECT COUNT(*) FROM parking_spots')->fetchColumn();
        $pos = $positions[$cnt % count($positions)];
        $defCoord = $malangCoords[$cnt % count($malangCoords)];
        $lat = isset($data['lat']) && is_numeric($data['lat']) ? (float)$data['lat'] : $defCoord[0];
        $lng = isset($data['lng']) && is_numeric($data['lng']) ? (float)$data['lng'] : $defCoord[1];

        $photoUrl = $uploadedPhoto
            ?: (trim((string)($data['photo_url'] ?? '')) !== ''
                ? trim((string)$data['photo_url'])
                : ('./assets/spots/spot-' . (($cnt % 8) + 1) . '.jpg'));

        $stmt = $pdo->prepare(
            'INSERT INTO parking_spots
             (landowner_id, attendant_id, name, short_name, category, address, access_note, distance_m,
              slots_car, slots_bike, occupied_car, occupied_bike, price_motor, price_mobil,
              jukir_label, jukir_phone, facilities_json, photo_url, map_top, map_left, latitude, longitude, rating_avg, reviews_count, is_open)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 5.00, 0, 1)'
        );
        $stmt->execute([
            $user['id'],
            $realAttId,
            $name,
            $shortName,
            $category,
            $address,
            $accessNote,
            260 + ($cnt * 55),
            $slotsCar,
            $slotsBike,
            RP_TARIFF_MOTOR_FLAT,
            RP_TARIFF_MOBIL_FLAT,
            $jukirLabel,
            $jukirPhone,
            json_encode($facilities, JSON_UNESCAPED_UNICODE),
            $photoUrl,
            $pos[0],
            $pos[1],
            $lat,
            $lng,
        ]);

        $newSpotId = (int)$pdo->lastInsertId();
        if ($realAttId) {
            $pdo->prepare('UPDATE users SET active_spot_id = COALESCE(active_spot_id, ?) WHERE id = ?')
                ->execute([$newSpotId, $realAttId]);
        }

        jsonResponse([
            'ok'        => true,
            'spot_id'   => $newSpotId,
            'photo_url' => $photoUrl,
            'message'   => 'Lahan "' . $name . '" berhasil didaftarkan dan langsung tampil pada peta Pengemudi!',
        ], 201);
    }

    if ($action === 'toggle') {
        $user = requireAuthUser($pdo);
        if ($user['role'] !== 'LANDOWNER') {
            jsonResponse(['ok' => false, 'message' => 'Hanya Pemilik Lahan yang dapat mengubah status garasi.'], 403);
        }
        $data = getJsonBody();
        $spotId = (int)($data['spot_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT id, name, is_open, landowner_id FROM parking_spots WHERE id = ?');
        $stmt->execute([$spotId]);
        $spot = $stmt->fetch();
        if (!$spot || (int)$spot['landowner_id'] !== $user['id']) {
            jsonResponse(['ok' => false, 'message' => 'Lahan tidak ditemukan atau bukan milik akun Anda.'], 404);
        }
        $next = $spot['is_open'] ? 0 : 1;
        $upd = $pdo->prepare('UPDATE parking_spots SET is_open = ? WHERE id = ?');
        $upd->execute([$next, $spotId]);

        jsonResponse([
            'ok'      => true,
            'is_open' => (bool)$next,
            'message' => $next ? 'Lahan "' . $spot['name'] . '" dibuka untuk pemesanan.' : 'Lahan "' . $spot['name'] . '" ditutup sementara.',
        ]);
    }

    if ($action === 'update') {
        $user = requireAuthUser($pdo);
        if ($user['role'] !== 'LANDOWNER') {
            jsonResponse(['ok' => false, 'message' => 'Hanya Pemilik Lahan yang dapat memperbarui data garasi.'], 403);
        }
        $data = getSpotRequestData();
        $spotId      = (int)($data['spot_id'] ?? 0);
        $name        = trim((string)($data['name'] ?? ''));
        $address     = trim((string)($data['address'] ?? ''));
        $accessNote  = trim((string)($data['access_note'] ?? ''));
        $slotsCar    = max(0, (int)($data['slots_car'] ?? 0));
        $slotsBike   = max(0, (int)($data['slots_bike'] ?? 0));
        $attendantId = (int)($data['attendant_id'] ?? 0);

        if ($spotId <= 0 || $name === '' || $address === '' || ($slotsCar + $slotsBike) <= 0) {
            jsonResponse(['ok' => false, 'message' => 'Nama lahan, alamat, dan minimal 1 slot mobil/motor wajib diisi.'], 422);
        }

        $chk = $pdo->prepare('SELECT * FROM parking_spots WHERE id = ? AND landowner_id = ? LIMIT 1');
        $chk->execute([$spotId, $user['id']]);
        $cur = $chk->fetch();
        if (!$cur) {
            jsonResponse(['ok' => false, 'message' => 'Lahan tidak ditemukan atau bukan milik akun Anda.'], 404);
        }
        if ($slotsCar < (int)$cur['occupied_car'] || $slotsBike < (int)$cur['occupied_bike']) {
            jsonResponse([
                'ok'      => false,
                'message' => 'Kuota tidak boleh lebih kecil dari kendaraan yang sedang terparkir (' . $cur['occupied_car'] . ' mobil, ' . $cur['occupied_bike'] . ' motor).',
            ], 422);
        }

        $uploadedPhoto = handleSpotPhotoUpload('photo');
        $photoUrl = $uploadedPhoto ?: (string)$cur['photo_url'];

        $realAttId  = $cur['attendant_id'] ? (int)$cur['attendant_id'] : null;
        $jukirLabel = $cur['jukir_label'];
        $jukirPhone = $cur['jukir_phone'];

        if ($attendantId > 0) {
            $aStmt = $pdo->prepare("SELECT id, name, phone, attendant_code, active_spot_id FROM users WHERE id = ? AND role = 'ATTENDANT' LIMIT 1");
            $aStmt->execute([$attendantId]);
            $att = $aStmt->fetch();
            if (!$att) {
                jsonResponse(['ok' => false, 'message' => 'Petugas Juru Parkir yang dipilih tidak valid.'], 422);
            }
            $realAttId  = (int)$att['id'];
            $jukirLabel = $att['name'] . ' (ID: ' . ($att['attendant_code'] ?: ('JK-0' . $att['id'])) . ')';
            $jukirPhone = $att['phone'];

            // Jika jukir baru ini belum punya pos aktif sama sekali, aktifkan otomatis ke garasi ini
            if (empty($att['active_spot_id'])) {
                $pdo->prepare('UPDATE users SET active_spot_id = ? WHERE id = ?')->execute([$spotId, $realAttId]);
            }
        }

        $shortName = implode(' ', array_slice(preg_split('/\s+/', $name), 0, 2));
        $category  = $slotsCar > 0 ? 'Mobil' : 'Motor';

        $upd = $pdo->prepare(
            'UPDATE parking_spots
             SET name = ?, short_name = ?, category = ?, address = ?, access_note = ?,
                 slots_car = ?, slots_bike = ?, attendant_id = ?, jukir_label = ?, jukir_phone = ?, photo_url = ?
             WHERE id = ? AND landowner_id = ?'
        );
        $upd->execute([
            $name,
            $shortName,
            $category,
            $address,
            $accessNote !== '' ? $accessNote : $address,
            $slotsCar,
            $slotsBike,
            $realAttId,
            $jukirLabel,
            $jukirPhone,
            $photoUrl,
            $spotId,
            $user['id'],
        ]);

        jsonResponse([
            'ok'        => true,
            'photo_url' => $photoUrl,
            'message'   => 'Data garasi "' . $name . '" & penugasan Juru Parkir berhasil diperbarui!',
        ]);
    }

    if ($action === 'update_quota') {
        $user = requireAuthUser($pdo);
        if ($user['role'] !== 'LANDOWNER') {
            jsonResponse(['ok' => false, 'message' => 'Hanya Pemilik Lahan yang dapat mengubah kuota slot.'], 403);
        }
        $data = getJsonBody();
        $spotId    = (int)($data['spot_id'] ?? 0);
        $slotsCar  = max(0, (int)($data['slots_car'] ?? 0));
        $slotsBike = max(0, (int)($data['slots_bike'] ?? 0));
        if ($spotId <= 0 || ($slotsCar + $slotsBike) <= 0) {
            jsonResponse(['ok' => false, 'message' => 'Minimal harus ada 1 slot mobil atau motor.'], 422);
        }
        $chk = $pdo->prepare('SELECT occupied_car, occupied_bike FROM parking_spots WHERE id = ? AND landowner_id = ?');
        $chk->execute([$spotId, $user['id']]);
        $cur = $chk->fetch();
        if (!$cur) {
            jsonResponse(['ok' => false, 'message' => 'Lahan tidak ditemukan atau bukan milik akun Anda.'], 404);
        }
        if ($slotsCar < (int)$cur['occupied_car'] || $slotsBike < (int)$cur['occupied_bike']) {
            jsonResponse([
                'ok'      => false,
                'message' => 'Kuota tidak boleh lebih kecil dari kendaraan yang sedang terparkir (' . $cur['occupied_car'] . ' mobil, ' . $cur['occupied_bike'] . ' motor).',
            ], 422);
        }
        $upd = $pdo->prepare('UPDATE parking_spots SET slots_car = ?, slots_bike = ?, category = ? WHERE id = ? AND landowner_id = ?');
        $upd->execute([$slotsCar, $slotsBike, $slotsCar > 0 ? 'Mobil' : 'Motor', $spotId, $user['id']]);
        jsonResponse(['ok' => true, 'message' => 'Kuota slot garasi berhasil diperbarui di database.']);
    }

    if ($action === 'bookmark') {
        $user = requireAuthUser($pdo);
        $data = getJsonBody();
        $spotId = (int)($data['spot_id'] ?? 0);
        $chk = $pdo->prepare('SELECT 1 FROM bookmarks WHERE user_id = ? AND spot_id = ?');
        $chk->execute([$user['id'], $spotId]);
        if ($chk->fetch()) {
            $del = $pdo->prepare('DELETE FROM bookmarks WHERE user_id = ? AND spot_id = ?');
            $del->execute([$user['id'], $spotId]);
            $saved = false;
        } else {
            $ins = $pdo->prepare('INSERT INTO bookmarks (user_id, spot_id) VALUES (?, ?)');
            $ins->execute([$user['id'], $spotId]);
            $saved = true;
        }
        jsonResponse([
            'ok'      => true,
            'saved'   => $saved,
            'message' => $saved ? 'Disimpan ke daftar favorit.' : 'Dihapus dari garasi tersimpan.',
        ]);
    }

    jsonResponse(['ok' => false, 'message' => 'Aksi spots tidak dikenal.'], 400);
} catch (Throwable $e) {
    jsonResponse(['ok' => false, 'message' => 'Kesalahan server: ' . $e->getMessage()], 500);
}
