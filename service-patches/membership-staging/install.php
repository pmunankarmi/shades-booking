<?php
// Run from CLI only; validates the installed service destination before writing anything.
if (PHP_SAPI !== 'cli' || count($argv) !== 2) exit("Usage: php install.php /absolute/path/to/shadesbeach-service\n");
function membership_patch_source($path) {
    if (!is_file($path) || !is_readable($path)) {
        fwrite(STDERR, "Required patch file missing or unreadable: " . basename($path) . ". No files changed.\n"); exit(1);
    }
    $text = file_get_contents($path);
    if (!is_string($text) || strlen(trim($text)) < 20 || strpos(ltrim($text), '<?php') !== 0) {
        fwrite(STDERR, "Required patch file is empty or invalid: " . basename($path) . ". No files changed.\n"); exit(1);
    }
    return $text;
}
$root = realpath($argv[1]);
if (!$root || !is_file($root . '/config/production.php')) exit("Service configuration missing.\n");
$config = require $root . '/config/production.php';
if (!is_array($config) || rtrim($config['public_url'] ?? '', '/') !== 'https://service.shades.orionstaging.dev') {
    fwrite(STDERR, "Refused: this patch is restricted to the exact staging service URL.\n"); exit(1);
}
$private = $root . '/private';
$loginPath = $private . '/Authentication/Requests/RequestLogin.php';
$login = membership_patch_source($loginPath);
$condition = '!Permissions::HasPermission($staff->GetPermissions(), Permissions::PERM_EMP)';
if (strpos($login, "customer-guard.php") === false) {
    if (substr_count($login, $condition) !== 1) exit("Unrecognised staff login implementation; no files changed.\n");
    // Original employee check remains unless the staging WordPress customer flag is present.
    $login = str_replace($condition, $condition . " && !\$stagingCustomer", $login);
    // Define the flag immediately after Auth inclusion, before any authentication work.
    $include = 'include_once __DIR__ . "/../Auth.php";';
    if (substr_count($login, $include) !== 1) exit("Unrecognised login includes; no files changed.\n");
    $login = str_replace($include, $include . "\n\$stagingCustomer = (\$_POST['Customer'] ?? '') === 'on';\nif (\$stagingCustomer) require __DIR__ . '/../../hosting/membership-customer-guard.php';", $login);
}
$register = membership_patch_source(__DIR__ . '/RequestRegister.php');
$guard = membership_patch_source(__DIR__ . '/customer-guard.php');
$prices = membership_patch_source(__DIR__ . '/GetMembershipPrices.php');
$manifestPath = $private . '/hosting/endpoints.php';
$manifest = require $manifestPath;
if (!is_array($manifest)) exit("Invalid endpoint manifest; no files changed.\n");
$manifest = array_values(array_unique(array_merge($manifest, [
    'Authentication/Requests/RequestRegister.php', 'Membership/Requests/GetMembershipPrices.php'
])));
sort($manifest);
$files = [
    $loginPath=>$login,
    $private . '/Authentication/Requests/RequestRegister.php'=>$register,
    $private . '/hosting/membership-customer-guard.php'=>$guard,
    $private . '/Membership/Requests/GetMembershipPrices.php'=>$prices,
    $manifestPath=>"<?php\nreturn " . var_export($manifest, true) . ";\n",
];
$backup = $root . '/storage/membership-backup-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4));
if (!mkdir($backup, 0700, true)) exit("Cannot create private backup; no files changed.\n");
// Back up all affected files before changing any. Configuration/database/uploads are untouched.
foreach ($files as $path=>$text) {
    if (is_file($path) && !copy($path, $backup . '/' . basename($path))) exit("Backup failed; no files changed.\n");
}
foreach ($files as $path=>$text) {
    $temp = $path . '.membership-new';
    if (file_put_contents($temp, $text, LOCK_EX) !== strlen($text) || !rename($temp, $path)) {
        fwrite(STDERR, "Write failed. Restore files from $backup before retrying.\n"); exit(1);
    }
}
echo "Staging membership routes installed. Backup: $backup\nNo database changes or applications submitted.\n";
