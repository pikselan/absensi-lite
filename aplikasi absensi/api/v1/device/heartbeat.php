<?php
declare(strict_types=1);
require_once __DIR__ . '/../../bootstrap.php';
api_json(200, [
    'success' => true, 'status' => 'ok', 'message' => 'Perangkat terhubung.',
    'data' => array_merge(api_server_time(), [
        'device_id' => $device['device_id'], 'heartbeat_interval' => 60, 'offline_after' => DEVICE_OFFLINE_AFTER,
    ]),
]);
