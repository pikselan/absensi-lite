<?php
/**
 * Absensi Lite — Mesin Validasi & Pencatatan Absensi
 *
 * Dipakai oleh POST /api/v1/attendance/scan.
 * Aturan:
 *  - Transaction ID unik mencegah duplikasi saat request dikirim ulang.
 *  - Waktu transaksi selalu dari SERVER, bukan ESP32.
 *  - Validasi kartu, anggota, jendela jam, dan duplikasi scan.
 *  - Semua transaksi (sukses & gagal) dicatat ke attendance_records.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

class AttendanceEngine
{
    private PDO $db;

    public function __construct()
    {
        $this->db = get_db();
    }

    /**
     * Proses satu scan kartu.
     *
     * @param array $device Baris perangkat yang sudah terautentikasi.
     * @param string $uid UID mentah dari ESP32 (akan dinormalisasi).
     * @param string $transactionId UUID unik dari ESP32.
     * @param array $rawPayload Payload asli untuk audit.
     * @return array Hasil dengan kunci: success, status, message, data
     */
    public function processScan(array $device, string $uid, string $transactionId, array $rawPayload = []): array
    {
        $this->db->beginTransaction();
        try {
            // Satu lock pendek lintas perangkat: validasi + insert selalu atomik.
            $this->db->query('SELECT id FROM attendance_settings WHERE id=1 FOR UPDATE')->fetch();
            $lock = $this->db->prepare('SELECT * FROM devices WHERE id=? FOR UPDATE');
            $lock->execute([$device['id']]);
            $fresh = $lock->fetch();
            if (!$fresh || !(int) $fresh['is_active'] || $fresh['token_hash'] !== $device['token_hash']) {
                throw new RuntimeException('Kredensial perangkat berubah.');
            }
            $result = $this->processLocked($device, $uid, $transactionId, ['uid' => normalize_uid($uid), 'transaction_id' => $transactionId]);
            $this->db->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) { $this->db->rollBack(); }
            throw $error;
        }
    }

    private function processLocked(array $device, string $uid, string $transactionId, array $rawPayload): array
    {
        $deviceRowId = (int) $device['id'];
        $uid = normalize_uid($uid);
        $transactionId = trim($transactionId);
        $now = new DateTime('now');

        // 1) Anti-duplikasi Transaction ID: kembalikan hasil sebelumnya.
        $stmt = $this->db->prepare('SELECT * FROM attendance_records WHERE transaction_id = :tid LIMIT 1');
        $stmt->execute([':tid' => $transactionId]);
        $existing = $stmt->fetch();
        if ($existing) {
            if ((int) $existing['device_id'] !== $deviceRowId || $existing['uid'] !== $uid) {
                return ['success' => false, 'status' => 'transaction_conflict', 'message' => 'Transaction ID sudah digunakan untuk payload lain.'];
            }
            return $this->resultFromRecord($existing, true);
        }

        // 2) Validasi format UID.
        if (!is_valid_uid($uid)) {
            return $this->recordAndReturn($deviceRowId, null, null, $uid, 'invalid', 'unknown', 0, $transactionId, $rawPayload, 'Format UID tidak valid.');
        }

        // 3) Cari kartu + anggota.
        $stmt = $this->db->prepare(
            'SELECT c.id AS card_id, c.is_active AS card_active, m.id AS member_id, m.status AS member_status,
                    m.member_code, m.full_name, m.department
             FROM rfid_cards c JOIN members m ON m.id = c.member_id
             WHERE c.uid = :uid LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([':uid' => $uid]);
        $card = $stmt->fetch();

        if (!$card) {
            return $this->recordAndReturn($deviceRowId, null, null, $uid, 'unknown_card', 'unknown', 0, $transactionId, $rawPayload, 'Kartu tidak dikenal. Silakan hubungi petugas.');
        }
        if ((int) $card['card_active'] !== 1) {
            return $this->recordAndReturn($deviceRowId, (int) $card['member_id'], (int) $card['card_id'], $uid, 'inactive_card', 'unknown', 0, $transactionId, $rawPayload, 'Kartu sudah dinonaktifkan.');
        }
        if ($card['member_status'] !== 'active') {
            return $this->recordAndReturn($deviceRowId, (int) $card['member_id'], (int) $card['card_id'], $uid, 'inactive_member', 'unknown', 0, $transactionId, $rawPayload, 'Anggota sudah dinonaktifkan.');
        }

        $memberId = (int) $card['member_id'];
        $cardId = (int) $card['card_id'];

        // 4) Pengaturan absensi.
        $settings = $this->db->query('SELECT * FROM attendance_settings WHERE id = 1')->fetch();
        if (!$settings) {
            return $this->recordAndReturn($deviceRowId, $memberId, $cardId, $uid, 'invalid', 'unknown', 0, $transactionId, $rawPayload, 'Pengaturan absensi belum dikonfigurasi.');
        }

        // Waktu "sekarang" dalam zona waktu pengaturan (untuk jendela jam).
        $tzName = $settings['timezone'] ?: APP_TIMEZONE;
        try {
            $tz = new DateTimeZone($tzName);
        } catch (Throwable $e) {
            $tz = new DateTimeZone(APP_TIMEZONE);
        }
        $nowInTz = clone $now;
        $nowInTz->setTimezone($tz);
        $timeNow = $nowInTz->format('H:i:s');
        $today = $nowInTz->format('Y-m-d');

        // 5) Cegah scan ganda dalam jendela duplikat.
        $dupSeconds = (int) $settings['duplicate_window_seconds'];
        if ($dupSeconds > 0) {
            $stmt = $this->db->prepare(
                "SELECT id FROM attendance_records
                 WHERE member_id = :card AND status = 'success'
                 AND server_time >= DATE_SUB(NOW(), INTERVAL :sec SECOND)
                 ORDER BY server_time DESC LIMIT 1"
            );
            $stmt->execute([':card' => $memberId, ':sec' => $dupSeconds]);
            if ($stmt->fetch()) {
                return $this->recordAndReturn($deviceRowId, $memberId, $cardId, $uid, 'duplicate', 'unknown', 0, $transactionId, $rawPayload, 'Scan duplikat. Tunggu sebentar sebelum scan lagi.');
            }
        }

        // 6) Tentukan tipe: check-in / check-out / di luar jendela.
        $type = $this->determineType($settings, $timeNow, $memberId, $today);

        if ($type === null) {
            return $this->recordAndReturn($deviceRowId, $memberId, $cardId, $uid, 'outside_window', 'unknown', 0, $transactionId, $rawPayload, 'Di luar jam absensi. Check-in ' . substr($settings['check_in_start'], 0, 5) . '–' . substr($settings['check_in_end'], 0, 5) . ', check-out ' . substr($settings['check_out_start'], 0, 5) . '–' . substr($settings['check_out_end'], 0, 5) . '.');
        }

        // 7) Cegah check-in/out ganda pada hari yang sama.
        $done = $this->db->prepare("SELECT attendance_type FROM attendance_records WHERE member_id=? AND status='success' AND server_time>=? AND server_time<?");
        $done->execute([$memberId, $today . ' 00:00:00', date('Y-m-d', strtotime($today . ' +1 day')) . ' 00:00:00']);
        $types = $done->fetchAll(PDO::FETCH_COLUMN);
        if ($type === 'check_in' && in_array('check_in', $types, true)) {
            return $this->recordAndReturn($deviceRowId, $memberId, $cardId, $uid, 'already_checked_in', 'check_in', 0, $transactionId, $rawPayload, 'Anda sudah check-in hari ini.');
        }
        if ($type === 'check_out' && in_array('check_out', $types, true)) {
            return $this->recordAndReturn($deviceRowId, $memberId, $cardId, $uid, 'already_checked_out', 'check_out', 0, $transactionId, $rawPayload, 'Anda sudah check-out hari ini.');
        }

        // 8) Terlambat?
        $isLate = ($type === 'check_in' && $timeNow > substr($settings['late_after'], 0, 8)) ? 1 : 0;

        $message = $type === 'check_in'
            ? 'Check-in berhasil. Selamat datang, ' . $card['full_name'] . '.'
            : 'Check-out berhasil. Terima kasih, ' . $card['full_name'] . '.';

        return $this->recordAndReturn($deviceRowId, $memberId, $cardId, $uid, 'success', $type, $isLate, $transactionId, $rawPayload, $message);
    }

    /** Tentukan check_in/check_out berdasarkan jendela jam, atau null jika di luar jendela. */
    private function determineType(array $settings, string $timeNow, int $memberId, string $today): ?string
    {
        $ciStart = substr($settings['check_in_start'], 0, 8);
        $ciEnd = substr($settings['check_in_end'], 0, 8);
        $coStart = substr($settings['check_out_start'], 0, 8);
        $coEnd = substr($settings['check_out_end'], 0, 8);

        if ($timeNow >= $ciStart && $timeNow <= $ciEnd) {
            return 'check_in';
        }
        if ($timeNow >= $coStart && $timeNow <= $coEnd) {
            return 'check_out';
        }
        if ((int) $settings['allow_outside_window'] === 1) {
            $last = $this->lastSuccessToday($memberId, $today);
            return ($last && $last['attendance_type'] === 'check_in') ? 'check_out' : 'check_in';
        }
        return null;
    }

    /** Transaksi sukses terakhir anggota pada hari ini (waktu server). */
    private function lastSuccessToday(int $memberId, string $today): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT attendance_type FROM attendance_records
             WHERE member_id = :member AND status = 'success' AND server_time >= :today AND server_time < :tomorrow
             ORDER BY server_time DESC, id DESC LIMIT 1"
        );
        $stmt->execute([':member' => $memberId, ':today' => $today . ' 00:00:00', ':tomorrow' => date('Y-m-d', strtotime($today . ' +1 day')) . ' 00:00:00']);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** Simpan record lalu bangun respons API. */
    private function recordAndReturn(
        int $deviceRowId,
        ?int $memberId,
        ?int $cardId,
        string $uid,
        string $status,
        string $type,
        int $isLate,
        string $transactionId,
        array $rawPayload,
        string $message
    ): array {
        $recordId = null;
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO attendance_records
                 (transaction_id, device_id, member_id, card_id, uid, status, attendance_type, is_late, server_time, raw_payload)
                 VALUES (:tid, :device, :member, :card, :uid, :status, :type, :late, NOW(), :payload)'
            );
            $stmt->execute([
                ':tid' => $transactionId,
                ':device' => $deviceRowId,
                ':member' => $memberId,
                ':card' => $cardId,
                ':uid' => $uid,
                ':status' => $status,
                ':type' => $type,
                ':late' => $isLate,
                ':payload' => $rawPayload ? json_encode($rawPayload) : null,
            ]);
            $recordId = (int) $this->db->lastInsertId();
        } catch (PDOException $e) {
            throw $e;
        }

        $member = null;
        if ($memberId !== null) {
            $stmt = $this->db->prepare('SELECT id, member_code, full_name, department FROM members WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $memberId]);
            $member = $stmt->fetch() ?: null;
        }

        $saved = $this->db->prepare('SELECT server_time FROM attendance_records WHERE id=?');
        $saved->execute([$recordId]);
        $time = ['server_time' => $saved->fetchColumn()];
        return [
            'success' => $status === 'success',
            'status' => $status,
            'message' => $message,
            'data' => [
                'transaction_id' => $transactionId,
                'uid' => $uid,
                'member' => $member,
                'attendance_type' => $type,
                'is_late' => $isLate === 1,
                'server_time' => $time['server_time'],
                'record_id' => $recordId,
            ],
        ];
    }

    /** Bangun respons dari record yang sudah tersimpan (untuk retry Transaction ID). */
    private function resultFromRecord(array $record, bool $isDuplicate): array
    {
        $member = null;
        if (!empty($record['member_id'])) {
            $stmt = $this->db->prepare('SELECT id, member_code, full_name, department FROM members WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => (int) $record['member_id']]);
            $member = $stmt->fetch() ?: null;
        }
        $time = api_server_time_safe();
        return [
            'success' => $record['status'] === 'success',
            'status' => $record['status'],
            'replayed' => $isDuplicate,
            'message' => $isDuplicate
                ? 'Transaksi ini sudah diproses sebelumnya (Transaction ID duplikat).'
                : 'OK',
            'data' => [
                'transaction_id' => $record['transaction_id'],
                'uid' => $record['uid'],
                'member' => $member,
                'attendance_type' => $record['attendance_type'],
                'is_late' => (int) $record['is_late'] === 1,
                'server_time' => $record['server_time'],
                'record_id' => (int) $record['id'],
            ],
        ];
    }
}

/** Helper waktu server tanpa dependensi ke api/device_auth.php. */
function api_server_time_safe(): array
{
    try {
        $settings = get_db()->query('SELECT timezone FROM attendance_settings WHERE id = 1')->fetch();
        $tzName = $settings['timezone'] ?? APP_TIMEZONE;
        $tz = new DateTimeZone($tzName);
    } catch (Throwable $e) {
        $tzName = APP_TIMEZONE;
        $tz = new DateTimeZone(APP_TIMEZONE);
    }
    $now = new DateTime('now', $tz);
    return ['server_time' => $now->format('Y-m-d H:i:s'), 'timezone' => $tzName];
}
