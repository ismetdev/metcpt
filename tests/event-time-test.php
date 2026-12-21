<?php
/**
 * CLI test for metcpt_parse_event_time() and metcpt_event_datetimes().
 *
 * Run: php tests/event-time-test.php
 * Not shipped in the release zip.
 */
define( 'ABSPATH', __DIR__ . '/' );
require dirname( __DIR__ ) . '/includes/events/event-time.php';

$fail = 0;
foreach ( metcpt_event_time_test_cases() as $case ) {
    list( $text, $start, $end ) = $case;
    $got = metcpt_parse_event_time( $text );
    $ok  = $got['start'] === $start && $got['end'] === $end;
    if ( ! $ok ) {
        $fail++;
    }
    printf( "%s  %-24s => %s / %s\n", $ok ? 'PASS' : 'FAIL', '"' . $text . '"', var_export( $got['start'], true ), var_export( $got['end'], true ) );
}

$tz = new DateTimeZone( 'Asia/Kuala_Lumpur' );
$checks = array(
    array( '2026-05-20', '7.30PM - 11.30PM', false, '2026-05-20 19:30', '2026-05-20 23:30', true ),
    array( '2026-05-20', '10.00 PM - 1.00 AM', false, '2026-05-20 22:00', '2026-05-21 01:00', true ),
    array( '2026-05-20', '8.00 AM', false, '2026-05-20 08:00', '2026-05-20 09:00', false ),
    array( '2026-05-20', 'TBA', true, '2026-05-20 00:00', '2026-05-21 00:00', false ),
    array( '2026-13-40', '8.00 AM', null, null, null, null ),
);
foreach ( $checks as $c ) {
    $r  = metcpt_event_datetimes( $c[0], $c[1], $tz );
    $ok = null === $c[2]
        ? null === $r
        : ( $r && $r['all_day'] === $c[2] && $r['start']->format( 'Y-m-d H:i' ) === $c[3] && $r['end']->format( 'Y-m-d H:i' ) === $c[4] && $r['end_known'] === $c[5] );
    if ( ! $ok ) {
        $fail++;
    }
    printf( "%s  datetimes %s | %s\n", $ok ? 'PASS' : 'FAIL', $c[0], $c[1] );
}

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
