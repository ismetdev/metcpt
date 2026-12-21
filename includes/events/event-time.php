<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Event time helpers for the modern events list and the .ics endpoint.
 *
 * event_time is free text typed by an editor, for example "7.30PM - 11.30PM".
 * These helpers read it. They never change the stored meta.
 */

/**
 * Parse free text such as "7.30PM - 11.30PM" into a start and an end time.
 *
 * Returns array( 'start' => 'H:i'|null, 'end' => 'H:i'|null ). When the text
 * cannot be read, both are null and the caller treats the event as all day.
 *
 * Test strings: see metcpt_event_time_test_cases() below and tests/event-time-test.php.
 *
 * @param mixed $text Raw event_time value.
 * @return array
 */
function metcpt_parse_event_time( $text ) {
    $none = array(
        'start' => null,
        'end'   => null,
    );

    if ( ! is_string( $text ) || trim( $text ) === '' ) {
        return $none;
    }

    $text = strtolower( $text );

    // A token is hour, optional minutes, optional am/pm. It counts only when it
    // has minutes or am/pm, so a bare number such as the "20" in "20 May" is ignored.
    preg_match_all(
        '/(?<!\d)(\d{1,2})(?:\s*[:.]\s*(\d{2}))?\s*(?:([ap])\.?\s*m\b\.?)?(?!\d)/',
        $text,
        $found,
        PREG_SET_ORDER
    );

    $tokens = array();
    foreach ( $found as $m ) {
        $has_min = isset( $m[2] ) && $m[2] !== '';
        $mer     = isset( $m[3] ) && $m[3] !== '' ? $m[3] : null;
        if ( ! $has_min && null === $mer ) {
            continue;
        }
        $tokens[] = array(
            'h'   => (int) $m[1],
            'm'   => $has_min ? (int) $m[2] : 0,
            'mer' => $mer,
        );
        if ( count( $tokens ) === 2 ) {
            break;
        }
    }

    if ( empty( $tokens ) ) {
        return $none;
    }

    // "9.00 - 11.00 AM": the first time has no am/pm, so borrow it from the second.
    if ( count( $tokens ) === 2 && null === $tokens[0]['mer'] && null !== $tokens[1]['mer']
        && $tokens[0]['h'] >= 1 && $tokens[0]['h'] <= 12 ) {
        $end_min   = metcpt_event_token_minutes( $tokens[1] );
        $tokens[0]['mer'] = $tokens[1]['mer'];
        $start_min = metcpt_event_token_minutes( $tokens[0] );
        if ( false !== $start_min && false !== $end_min && $start_min > $end_min ) {
            // "11.00 - 1.00 PM" means 11 AM to 1 PM.
            $tokens[0]['mer'] = 'p' === $tokens[1]['mer'] ? 'a' : 'p';
        }
    }

    $minutes = array();
    foreach ( $tokens as $token ) {
        $value = metcpt_event_token_minutes( $token );
        if ( false === $value ) {
            return $none;
        }
        $minutes[] = $value;
    }

    return array(
        'start' => sprintf( '%02d:%02d', intdiv( $minutes[0], 60 ), $minutes[0] % 60 ),
        'end'   => isset( $minutes[1] ) ? sprintf( '%02d:%02d', intdiv( $minutes[1], 60 ), $minutes[1] % 60 ) : null,
    );
}

/**
 * Minutes since midnight for one parsed token, or false when it is not a real time.
 *
 * @param array $token Keys h, m, mer.
 * @return int|false
 */
function metcpt_event_token_minutes( $token ) {
    $h = $token['h'];
    $m = $token['m'];

    if ( $m < 0 || $m > 59 ) {
        return false;
    }

    if ( null === $token['mer'] ) {
        // No am/pm: read as a 24 hour clock, for example "19:30".
        if ( $h < 0 || $h > 23 ) {
            return false;
        }
        return $h * 60 + $m;
    }

    if ( $h < 1 || $h > 12 ) {
        return false;
    }

    $h = $h % 12;
    if ( 'p' === $token['mer'] ) {
        $h += 12;
    }
    return $h * 60 + $m;
}

/**
 * Strings the parser must handle, with the expected result.
 *
 * Run them with: php tests/event-time-test.php
 *
 * @return array Each item is array( text, start, end ).
 */
function metcpt_event_time_test_cases() {
    return array(
        array( '7.30PM - 11.30PM',    '19:30', '23:30' ),
        array( '9.00 AM - 12.30 PM',  '09:00', '12:30' ),
        array( '2.30PM-5.00PM',       '14:30', '17:00' ),
        array( '10.00 am - 12.00pm',  '10:00', '12:00' ),
        array( '8.00 AM',             '08:00', null ),
        array( '11:00 AM - 2:00 PM',  '11:00', '14:00' ),
        array( '9.00 - 11.00 AM',     '09:00', '11:00' ),
        array( '11.00 - 1.00 PM',     '11:00', '13:00' ),
        array( '12.00 AM',            '00:00', null ),
        array( '12.00 PM - 1.00 PM',  '12:00', '13:00' ),
        array( '19:30 - 22:00',       '19:30', '22:00' ),
        array( '5pm',                 '17:00', null ),
        array( '20 May',              null,    null ),
        array( 'To be announced',     null,    null ),
        array( '25.00 PM',            null,    null ),
        array( '',                    null,    null ),
    );
}

/**
 * Work out the start and end moments of an event.
 *
 * All day when the time text cannot be read. For an all day event the end is the
 * next midnight, which is how iCalendar and Google Calendar expect it. When only
 * a start is known, the end is start plus one hour for calendar links and
 * end_known is false, so structured data does not claim an end time.
 *
 * @param string            $date      Y-m-d.
 * @param string            $time_text Raw event_time.
 * @param DateTimeZone|null $tz        Defaults to the WordPress timezone.
 * @return array|null Keys all_day, start, end, end_known. Null for a bad date.
 */
function metcpt_event_datetimes( $date, $time_text, $tz = null ) {
    if ( ! is_string( $date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
        return null;
    }

    if ( null === $tz ) {
        $tz = wp_timezone();
    }

    $day = date_create_immutable( $date . ' 00:00:00', $tz );
    if ( ! $day ) {
        return null;
    }

    $parsed = metcpt_parse_event_time( $time_text );

    if ( null === $parsed['start'] ) {
        return array(
            'all_day'   => true,
            'start'     => $day,
            'end'       => $day->modify( '+1 day' ),
            'end_known' => false,
        );
    }

    list( $sh, $sm ) = array_map( 'intval', explode( ':', $parsed['start'] ) );
    $start = $day->setTime( $sh, $sm );

    if ( null === $parsed['end'] ) {
        return array(
            'all_day'   => false,
            'start'     => $start,
            'end'       => $start->modify( '+1 hour' ),
            'end_known' => false,
        );
    }

    list( $eh, $em ) = array_map( 'intval', explode( ':', $parsed['end'] ) );
    $end = $day->setTime( $eh, $em );
    if ( $end <= $start ) {
        // Runs past midnight, for example 10.00 PM - 1.00 AM.
        $end = $end->modify( '+1 day' );
    }

    return array(
        'all_day'   => false,
        'start'     => $start,
        'end'       => $end,
        'end_known' => true,
    );
}
