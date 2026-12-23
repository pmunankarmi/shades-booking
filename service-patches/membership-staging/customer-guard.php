<?php
// Included before any customer account mutation. No staff permissions are granted.
if (parse_url(PUBLIC_URL, PHP_URL_HOST) !== 'service.shades.orionstaging.dev') {
    http_response_code(404); exit(json_encode(['Error'=>'Endpoint not found.']));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['Username'] ?? null;
    $password = $_POST['Password'] ?? null;
    if (!is_string($username) || !filter_var($username, FILTER_VALIDATE_EMAIL) || strlen($username) > 254
        || !is_string($password) || strlen($password) < 1 || strlen($password) > 72) {
        http_response_code(422); exit(json_encode(['Error'=>'Provide a valid email and password (maximum 72 bytes).']));
    }
    // Private, locked per-IP counter. No email/password is written to disk.
    $key = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
    $dir = STORAGE_PATH . '/membership-rate';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        http_response_code(503); exit(json_encode(['Error'=>'Account access unavailable.']));
    }
    $file = fopen($dir . '/' . $key, 'c+');
    if (!$file || !flock($file, LOCK_EX)) {
        http_response_code(503); exit(json_encode(['Error'=>'Account access unavailable.']));
    }
    $rate = json_decode(stream_get_contents($file), true);
    if (!is_array($rate) || ($rate['until'] ?? 0) <= time()) $rate = ['until'=>time()+900, 'count'=>0];
    if ($rate['count'] >= 20) {
        flock($file, LOCK_UN); fclose($file);
        http_response_code(429); exit(json_encode(['Error'=>'Too many account attempts. Please wait 15 minutes.']));
    }
    $rate['count']++; rewind($file); ftruncate($file, 0); fwrite($file, json_encode($rate));
    flock($file, LOCK_UN); fclose($file);
}
