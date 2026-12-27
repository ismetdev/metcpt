<?php
/**
 * CLI test for includes/core/listing-status.php.
 *
 * Run: php tests/listing-status-test.php
 * Not shipped in the release zip.
 */
define( 'ABSPATH', __DIR__ . '/' );
function get_option( $name, $default = false ) { return 'metcpt_closing_soon_days' === $name ? 7 : $default; }
function wp_timezone() { return new DateTimeZone( 'Asia/Kuala_Lumpur' ); }
require dirname( __DIR__ ) . '/includes/core/listing-status.php';

$tz   = new DateTimeZone( 'Asia/Kuala_Lumpur' );
$ts   = function ( $s ) use ( $tz ) { return ( new DateTimeImmutable( $s, $tz ) )->getTimestamp(); };
$fail = 0;
$check = function ( $label, $got, $want ) use ( &$fail ) {
    $ok = $got === $want;
    if ( ! $ok ) { $fail++; }
    printf( "%s  %-62s => %s\n", $ok ? 'PASS' : 'FAIL', $label, var_export( $got, true ) . ( $ok ? '' : '  (want ' . var_export( $want, true ) . ')' ) );
};

// Time parsing.
foreach ( array(
    array( '3.00 PM', array( 15, 0 ) ), array( '2.30 pm', array( 14, 30 ) ), array( '4:00 PM', array( 16, 0 ) ),
    array( '15:00', array( 15, 0 ) ), array( '12 noon', array( 12, 0 ) ), array( '12.00 AM', array( 0, 0 ) ),
    array( '12.00 PM', array( 12, 0 ) ), array( '3PM', array( 15, 0 ) ), array( '10.00 AM (MYT)', array( 10, 0 ) ),
    array( '', null ), array( 'TBA', null ), array( '25:00', null ), array( '13.00 PM', null ), array( '3', null ),
) as $c ) {
    $check( 'time "' . $c[0] . '"', metcpt_listing_parse_time( $c[0] ), $c[1] );
}

// Close today at 3.00 PM, Asia/Kuala_Lumpur.
$d = '2026-12-21';
$check( '3.00 PM today, at 14:59:00 is soon (open)', metcpt_listing_status( $d, '3.00 PM', $ts( '2026-12-21 14:59:00' ) ), 'soon' );
$check( '3.00 PM today, at 15:00:00 is still open', metcpt_listing_status( $d, '3.00 PM', $ts( '2026-12-21 15:00:00' ) ), 'soon' );
$check( '3.00 PM today, at 15:01:00 is closed', metcpt_listing_status( $d, '3.00 PM', $ts( '2026-12-21 15:01:00' ) ), 'closed' );
$check( 'no time, at 23:59:00 is still open', metcpt_listing_status( $d, '', $ts( '2026-12-21 23:59:00' ) ), 'soon' );
$check( 'no time, next day 00:00:01 is closed', metcpt_listing_status( $d, '', $ts( '2026-12-22 00:00:01' ) ), 'closed' );
$check( 'unreadable time behaves like no time', metcpt_listing_status( $d, 'TBA', $ts( '2026-12-21 20:00:00' ) ), 'soon' );
$check( 'UTC would be 8h late: 00:30 KL on the close day is open', metcpt_listing_status( '2026-12-21', '', $ts( '2026-12-21 00:30:00' ) ), 'soon' );

// Days and labels.
$now = $ts( '2026-12-21 10:00:00' );
$check( 'label today', metcpt_listing_days_label( '2026-12-21', '3.00 PM', $now ), 'Closes today' );
$check( 'label 1 day', metcpt_listing_days_label( '2026-12-22', '', $now ), '1 day left' );
$check( 'label 5 days', metcpt_listing_days_label( '2026-12-26', '', $now ), '5 days left' );
$check( 'label 7 days (threshold, soon)', metcpt_listing_days_label( '2026-12-28', '', $now ), '7 days left' );
$check( 'label 8 days (open, no label)', metcpt_listing_days_label( '2026-12-29', '', $now ), '' );
$check( 'status 8 days is open', metcpt_listing_status( '2026-12-29', '', $now ), 'open' );
$check( 'label closed is empty', metcpt_listing_days_label( '2026-12-20', '', $now ), '' );
$check( 'status yesterday is closed', metcpt_listing_status( '2026-12-20', '', $now ), 'closed' );

// Bad dates.
$check( 'empty date is open', metcpt_listing_status( '', '', $now ), 'open' );
$check( 'invalid date is open', metcpt_listing_status( '2026-13-45', '', $now ), 'open' );
$check( 'garbage date is open', metcpt_listing_status( 'soon', '', $now ), 'open' );
$check( 'close timestamp for invalid date', metcpt_listing_close_timestamp( 'nope' ), null );
$check( 'public tender fn, first arg only', metcpt_get_tender_status( '' ), 'open' );
$check( 'public career fn, with time arg', metcpt_get_career_status( '2000-01-01', '3.00 PM' ), 'closed' );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
