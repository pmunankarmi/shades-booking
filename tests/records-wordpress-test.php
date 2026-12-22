<?php
// Run with wp eval-file on local WordPress only. All inserted rows are rolled back.
if (!defined('ABSPATH') || wp_get_environment_type() !== 'local') { throw new RuntimeException('Use local WordPress for this database test.'); }
require_once dirname(__DIR__) . '/shades-booking-connector/includes/class-booking-records.php';
Shades_Booking_Records::install();
global $wpdb;
$table = Shades_Booking_Records::table();
$engine = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($table)), ARRAY_A);
if (($engine['Engine'] ?? '') !== 'InnoDB') { throw new RuntimeException('Transactional InnoDB is required for rollback tests.'); }
$checks = 0;
$assert = function ($condition, $message) use (&$checks) { if (!$condition) { throw new RuntimeException($message); } $checks++; };
$before = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table");
$wpdb->query('START TRANSACTION');
try {
    $_COOKIE['shades_booking_session'] = 'database-record-test';
    $reference = random_int(2000000000, 3000000000);
    $options = array('target'=>'staging','base'=>'https://staging-records.example.invalid/api/');
    $guest = array('isPrimary'=>true,'forename'=>'Record','surname'=>'Test','gender'=>'Female','age'=>'30+','email'=>'record@example.invalid','phone'=>'0500000000','ID'=>'NO-ID-STORED');
    $payload = array('SearchDate'=>'2027-01-04','TimeSlot'=>'After6PM_NoDinner','GuestData'=>wp_json_encode(array($guest)));
    Shades_Booking_Records::remember_quote('visit', $payload, 120, $options);
    $assert(Shades_Booking_Records::capture($reference, 'visit', $payload, $options), 'capture failed');
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE service_reference=%d", $reference), ARRAY_A);
    $assert($row['primary_name']==='Record Test' && $row['primary_email']==='record@example.invalid', 'contact mapping');
    $assert($row['total_sar']==='120.00' && (int)$row['guest_count']===1, 'validated quote total and guest count');
    $assert(strpos(wp_json_encode($row), 'NO-ID-STORED')===false && !isset($row['GuestData']), 'identity/raw guest data must not be retained');
    $assert(Shades_Booking_Records::capture($reference, 'visit', $payload, $options), 'idempotent capture');
    $assert((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE service_reference=%d", $reference))===1, 'duplicate capture created a second receipt');
    $other = array('target'=>'local','base'=>'https://other-records.example.invalid/api/');
    $assert(Shades_Booking_Records::capture($reference, 'visit', $payload, $other), 'same reference at another destination');
    $assert((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE service_reference=%d", $reference))===2, 'destinations collided');
    $stay = array('SearchDateStart'=>'2027-01-04','SearchDateEnd'=>'2027-01-07','SearchType'=>'villa-1','GuestData'=>wp_json_encode(array($guest)));
    Shades_Booking_Records::remember_quote('stay', array_merge($stay,array('SearchGuests'=>1,'GuestData'=>'[{}]')), 1350, $options);
    $assert(Shades_Booking_Records::capture($reference+1, 'stay', $stay, $options), 'stay capture');
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE service_reference=%d", $reference+1), ARRAY_A);
    $assert($row['total_sar']==='1350.00' && $row['date_end']==='2027-01-07' && $row['booking_selection']==='villa-1', 'stay quote fingerprint/date mapping');
    $payload['SearchDate']='2027-01-05';
    $assert(Shades_Booking_Records::capture($reference+2,'visit',$payload,$options), 'unquoted capture');
    $assert($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE service_reference=%d",$reference+2),ARRAY_A)['total_sar']===null,'unmatched quote must not supply an amount');
} finally {
    $wpdb->query('ROLLBACK');
}
$assert((int)$wpdb->get_var("SELECT COUNT(*) FROM $table")===$before,'test rows were not rolled back');
echo "Passed $checks real database checks. Test rows rolled back; no service requests.\n";
