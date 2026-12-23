<?php
require_once __DIR__ . '/../../core.php';
require_once __DIR__ . '/../MembershipController.php';
header('Cache-Control: no-store, private');
if (parse_url(PUBLIC_URL, PHP_URL_HOST) !== 'service.shades.orionstaging.dev') {
    http_response_code(404); exit(json_encode(['Error'=>'Endpoint not found.']));
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); header('Allow: GET'); exit(json_encode(['Error'=>'Use GET.']));
}
// Only regular customer packages; no administration settings, discounts or special tiers.
$packages = [];
foreach ([1, 2, 3, 4, 5, 6] as $id) {
    $raw = Memberships::CalculatePrice($id);
    if (!is_numeric($raw) || !is_finite((float)$raw) || (float)$raw <= 0) continue;
    $packages[] = ['package'=>$id, 'price'=>round((float)$raw, 2),
        'members'=>(int)Memberships::GetTierGuestLimit($id), 'months'=>$id <= 3 ? 12 : 6];
}
echo json_encode(['currency'=>'SAR', 'packages'=>$packages]);
