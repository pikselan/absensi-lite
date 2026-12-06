<?php
declare(strict_types=1);
require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../../src/AttendanceEngine.php';
$uid = $body['uid'] ?? null;
$tid = $body['transaction_id'] ?? null;
if (!is_string($uid) || strlen($uid)>64 || !is_string($tid) || !preg_match('/^[A-Za-z0-9_-]{8,64}$/D', $tid)) {
    api_json(422, ['success'=>false, 'status'=>'invalid', 'message'=>'UID dan Transaction ID (8–64 huruf/angka/strip/garis bawah) wajib dikirim.']);
}
$result = (new AttendanceEngine())->processScan($device, $uid, $tid);
api_json($result['status'] === 'transaction_conflict' ? 409 : 200, $result);
