<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Shared status helpers for tenders and careers.
 *
 * One place decides whether a listing is open, closing soon or closed. It works
 * in the WordPress timezone (Settings > General), not in UTC, and it honours the
 * closing time. A listing without a readable time closes at 23:59:59 of its
 * closing date.
 *
 * Loaded before the tender and career files, so they can call these helpers.
 */

/**
 * Read a clock time such as "3.00 PM", "2.30 pm", "4:00 PM", "15:00" or "12 noon".
 *
 * @param mixed $text Raw time text.
 * @return array|null array( hour, minute ) on a 24 hour clock, or null if unreadable.
 */
function metcpt_listing_parse_time( $text ) {
    if ( ! is_string( $text ) || '' === trim( $text ) ) {
        return null;
    }

    $text = strtolower( trim( $text ) );

    if ( ! preg_match( '/(?<!\d)(\d{1,2})(?:\s*[:.]\s*(\d{2}))?\s*(?:([ap])\.?\s*m\b\.?|(noon)|(midnight))?(?!\d)/', $text, $m ) ) {
        return null;
    }

    $hour   = (int) $m[1];
    $minute = ( isset( $m[2] ) && '' !== $m[2] ) ? (int) $m[2] : 0;
    $mer    = ( isset( $m[3] ) && '' !== $m[3] ) ? $m[3] : '';
    $noon   = ! empty( $m[4] );
    $mid    = ! empty( $m[5] );

    if ( $minute > 59 ) {
        return null;
    }

    if ( $noon ) {
        return 12 === $hour ? array( 12, $minute ) : null;
    }

    if ( $mid ) {
        return 12 === $hour ? array( 0, $minute ) : null;
    }

    if ( '' !== $mer ) {
        if ( $hour < 1 || $hour > 12 ) {
            return null;
        }
        $hour = $hour % 12;
        if ( 'p' === $mer ) {
            $hour += 12;
        }
        return array( $hour, $minute );
    }

    // No am or pm: only a 24 hour clock with minutes counts ("15:00"). A bare
    // number is too easy to misread.
    if ( ! isset( $m[2] ) || '' === $m[2] || $hour > 23 ) {
        return null;
    }

    return array( $hour, $minute );
}

/**
 * Close moment as a DateTimeImmutable in the WordPress timezone.
 *
 * @param string            $date Y-m-d.
 * @param string            $time Optional time text.
 * @param DateTimeZone|null $tz   Defaults to the WordPress timezone.
 * @return DateTimeImmutable|null Null when the date is empty or not a real date.
 */
function metcpt_listing_close_datetime( $date, $time = '', $tz = null ) {
    if ( ! is_string( $date ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', trim( $date ), $d ) ) {
        return null;
    }

    if ( ! checkdate( (int) $d[2], (int) $d[3], (int) $d[1] ) ) {
        return null;
    }

    if ( null === $tz ) {
        $tz = wp_timezone();
    }

    $day = date_create_immutable( $d[1] . '-' . $d[2] . '-' . $d[3] . ' 00:00:00', $tz );
    if ( ! $day ) {
        return null;
    }

    $clock = metcpt_listing_parse_time( $time );
    if ( null === $clock ) {
        return $day->setTime( 23, 59, 59 );
    }

    return $day->setTime( $clock[0], $clock[1], 0 );
}

/**
 * Close timestamp (Unix) or null when there is no usable date.
 *
 * @param string            $date Y-m-d.
 * @param string            $time Optional time text.
 * @param DateTimeZone|null $tz   Defaults to the WordPress timezone.
 * @return int|null
 */
function metcpt_listing_close_timestamp( $date, $time = '', $tz = null ) {
    $dt = metcpt_listing_close_datetime( $date, $time, $tz );
    return $dt ? $dt->getTimestamp() : null;
}

/**
 * Whole calendar days from today to the closing date, in the site timezone.
 * Zero means the closing date is today. Negative means it is in the past.
 *
 * @param string            $date Y-m-d.
 * @param int|null          $now  Unix time, default now.
 * @param DateTimeZone|null $tz   Defaults to the WordPress timezone.
 * @return int|null Null when the date is not usable.
 */
function metcpt_listing_days_left( $date, $now = null, $tz = null ) {
    $close = metcpt_listing_close_datetime( $date, '', $tz );
    if ( ! $close ) {
        return null;
    }

    if ( null === $now ) {
        $now = time();
    }
    if ( null === $tz ) {
        $tz = wp_timezone();
    }

    $today = ( new DateTimeImmutable( '@' . (int) $now ) )->setTimezone( $tz )->setTime( 0, 0, 0 );
    $day   = $close->setTime( 0, 0, 0 );

    return (int) $today->diff( $day )->format( '%r%a' );
}

/**
 * Days threshold for the closing soon state (Settings > Tenders).
 *
 * @return int
 */
function metcpt_listing_soon_days() {
    $days = (int) get_option( 'metcpt_closing_soon_days', 7 );
    return $days > 0 ? $days : 7;
}

/**
 * Status of a listing: open, soon or closed.
 *
 * @param string            $date      Y-m-d.
 * @param string            $time      Optional time text.
 * @param int|null          $now       Unix time, default now.
 * @param DateTimeZone|null $tz        Defaults to the WordPress timezone.
 * @param int|null          $threshold Closing soon days, default from settings.
 * @return string
 */
function metcpt_listing_status( $date, $time = '', $now = null, $tz = null, $threshold = null ) {
    $close = metcpt_listing_close_datetime( $date, $time, $tz );
    if ( ! $close ) {
        return 'open';
    }

    if ( null === $now ) {
        $now = time();
    }
    if ( null === $threshold ) {
        $threshold = metcpt_listing_soon_days();
    }

    if ( (int) $now > $close->getTimestamp() ) {
        return 'closed';
    }

    $days = metcpt_listing_days_left( $date, $now, $tz );
    if ( null !== $days && $days <= $threshold ) {
        return 'soon';
    }

    return 'open';
}

/**
 * Label for a closing soon listing: "Closes today", "1 day left", "N days left".
 * Empty for any other status.
 *
 * @param string            $date      Y-m-d.
 * @param string            $time      Optional time text.
 * @param int|null          $now       Unix time, default now.
 * @param DateTimeZone|null $tz        Defaults to the WordPress timezone.
 * @param int|null          $threshold Closing soon days, default from settings.
 * @return string
 */
function metcpt_listing_days_label( $date, $time = '', $now = null, $tz = null, $threshold = null ) {
    if ( 'soon' !== metcpt_listing_status( $date, $time, $now, $tz, $threshold ) ) {
        return '';
    }

    $days = metcpt_listing_days_left( $date, $now, $tz );
    if ( null === $days ) {
        return '';
    }
    if ( $days <= 0 ) {
        return 'Closes today';
    }
    return 1 === $days ? '1 day left' : $days . ' days left';
}

// ── Public status functions ─────────────────────────────────────────────────────
// Same names and first argument as before 1.9.0. The time is a new optional
// second argument. Callers that do not pass it close at the end of the day.

/**
 * Tender status.
 *
 * @param string $close_date_str Y-m-d.
 * @param string $close_time     Optional closing time text.
 * @return string open, soon or closed.
 */
function metcpt_get_tender_status( $close_date_str, $close_time = '' ) {
    return metcpt_listing_status( $close_date_str, $close_time );
}

/**
 * Career status.
 *
 * @param string $close_date_str Y-m-d.
 * @param string $close_time     Optional closing time text.
 * @return string open, soon or closed.
 */
function metcpt_get_career_status( $close_date_str, $close_time = '' ) {
    return metcpt_listing_status( $close_date_str, $close_time );
}
