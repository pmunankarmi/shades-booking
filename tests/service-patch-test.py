"""Test the staging patch installer and pricing response using isolated local fixtures."""
from pathlib import Path
import json, os, subprocess, tempfile, shutil

root = Path(__file__).resolve().parents[1]
patch = Path(os.environ.get('SHADES_MEMBERSHIP_PATCH', root / 'service-patches/membership-staging'))
php = os.environ.get('PHP_BIN', 'php')

with tempfile.TemporaryDirectory(prefix='shades-member-fixture-') as temp:
    service = Path(temp)
    for path in ['config', 'private/Authentication/Requests', 'private/Membership/Requests', 'private/hosting', 'storage']:
        (service/path).mkdir(parents=True, exist_ok=True)
    login = '''<?php
include_once __DIR__ . "/../../core.php";
include_once __DIR__ . "/../Auth.php";
$staff = new User(1);
if (!Permissions::HasPermission($staff->GetPermissions(), Permissions::PERM_EMP)) {
    http_response_code(401); echo json_encode(['Error'=>'Employee access required.']); exit;
}
Cookie::CreateLogin(1, false);
'''
    target=service/'private/Authentication/Requests/RequestLogin.php';target.write_text(login)
    manifest=service/'private/hosting/endpoints.php';manifest.write_text("<?php return ['Authentication/Requests/RequestLogin.php', 'Bookings/Requests/CreateVisit.php'];")
    config=service/'config/production.php'
    # This is a fabricated wrong-host fixture; no request to the real live site occurs.
    config.write_text("<?php return ['public_url'=>'https://example.invalid/'];")
    result=subprocess.run([php,str(patch/'install.php'),str(service)],capture_output=True,text=True)
    assert result.returncode==1 and 'Refused' in result.stderr
    assert target.read_text()==login
    config.write_text("<?php return ['public_url'=>'https://service.shades.orionstaging.dev/'];")
    # Test an incomplete/empty packaged helper before any service files can change.
    broken = service/'incomplete-patch'
    shutil.copytree(patch,broken)
    (broken/'customer-guard.php').unlink()
    result=subprocess.run([php,str(broken/'install.php'),str(service)],capture_output=True,text=True)
    assert result.returncode==1 and 'missing or unreadable' in result.stderr
    assert target.read_text()==login and not list((service/'storage').glob('membership-backup-*'))
    (broken/'customer-guard.php').write_text('')
    result=subprocess.run([php,str(broken/'install.php'),str(service)],capture_output=True,text=True)
    assert result.returncode==1 and 'empty or invalid' in result.stderr
    assert target.read_text()==login and not list((service/'storage').glob('membership-backup-*'))
    for _ in range(2):
        result=subprocess.run([php,str(patch/'install.php'),str(service)],capture_output=True,text=True,check=True)
        assert 'installed' in result.stdout
        assert result.stderr=='', result.stderr
    updated=target.read_text()
    assert updated.count('$stagingCustomer =')==1 and '&& !$stagingCustomer' in updated
    assert 'RequestRegister.php' in manifest.read_text() and 'GetMembershipPrices.php' in manifest.read_text()
    assert 'CreateVisit.php' in manifest.read_text(), 'existing routes preserved'
    assert len(list((service/'storage').glob('membership-backup-*')))==2
    helper=service/'private/hosting/membership-customer-guard.php'
    assert helper.read_bytes()==(patch/'customer-guard.php').read_bytes(), 'complete guard installed byte-for-byte'
    assert (service/'private/Authentication/Requests/RequestRegister.php').read_bytes()==(patch/'RequestRegister.php').read_bytes()
    # Execute the installed guard with a fabricated wrong-host constant (no real network).
    result=subprocess.run([php,'-r',"define('PUBLIC_URL','https://example.invalid/'); $_SERVER['REQUEST_METHOD']='GET'; require "+repr(str(helper))+'; echo "GUARD_BYPASSED";'],capture_output=True,text=True,check=True)
    assert json.loads(result.stdout)=={'Error':'Endpoint not found.'} and 'GUARD_BYPASSED' not in result.stdout
    for path in (service/'private').rglob('*.php'):
        subprocess.run([php,'-l',str(path)],check=True,capture_output=True)
    # Execute only the price endpoint against stub price functions; no DB/services.
    (service/'private/core.php').write_text("<?php define('PUBLIC_URL','https://service.shades.orionstaging.dev/');")
    (service/'private/Membership/MembershipController.php').write_text("""<?php class Memberships {
      static function CalculatePrice($id) { return [1=>12000,2=>0,3=>-1,4=>'8000',5=>'invalid',6=>26000][$id]; }
      static function GetTierGuestLimit($id) { return [1=>1,2=>2,3=>5,4=>1,5=>2,6=>5][$id]; }
    }""")
    script="$_SERVER['REQUEST_METHOD']='GET'; require " + repr(str(service/'private/Membership/Requests/GetMembershipPrices.php')) + ';'
    result=subprocess.run([php,'-r',script],capture_output=True,text=True,check=True)
    prices=json.loads(result.stdout)
    assert prices['currency']=='SAR' and [p['package'] for p in prices['packages']]==[1,4,6]
    assert prices['packages'][0]['price']==12000
    assert 'configuration' not in result.stdout.lower()
    # A GET registration route reaches the correct helper and rejects its method without creating an account.
    (service/'private/core.php').write_text("<?php define('PUBLIC_URL','https://service.shades.orionstaging.dev/');")
    (service/'private/Authentication/Auth.php').write_text('<?php // No real authentication or database in this fixture.')
    result=subprocess.run([php,'-r',"$_SERVER['REQUEST_METHOD']='GET'; require "+repr(str(service/'private/Authentication/Requests/RequestRegister.php'))+';'],capture_output=True,text=True,check=True)
    assert json.loads(result.stdout)=={'Error':'Unsupported request method.'} and result.stderr==''
print('Passed staging-only installation, repeat safety, backup, staff restriction, route preservation and read-only price filtering. No real service/DB requests.')
