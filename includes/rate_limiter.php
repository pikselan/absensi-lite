<?php
declare(strict_types=1);

/** Fixed-window limiter; seluruh read-modify-write dilindungi flock. */
function rate_limit_hit(string $key, int $max, int $window): bool
{
    $dir = __DIR__ . '/../storage/rate_limits';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Penyimpanan rate limit tidak tersedia.');
    }
    $file = $dir . '/' . hash('sha256', $key) . '.json';
    $handle = fopen($file, 'c+');
    if (!$handle) { throw new RuntimeException('Rate limiter tidak tersedia.'); }
    try {
        if (!flock($handle, LOCK_EX)) { throw new RuntimeException('Rate limiter terkunci.'); }
        $now = time();
        $data = json_decode(stream_get_contents($handle), true);
        if (!is_array($data) || $now >= (int) ($data['reset'] ?? 0)) {
            $data = ['count' => 0, 'reset' => $now + max(1, $window)];
        }
        $data['count'] = min((int) $data['count'] + 1, max(1, $max) + 1);
        rewind($handle);
        ftruncate($handle, 0);
        if (fwrite($handle, json_encode($data)) === false) { throw new RuntimeException('Rate limiter gagal disimpan.'); }
        return $data['count'] <= max(1, $max);
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function rate_limit_clear(string $key): void
{
    // Tetap pertahankan limit IP walau satu login berhasil; cegah bypass.
}
