<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Add to calendar: Google and Outlook links, and the .ics download.
 *
 * The .ics comes from /?metcpt_ics=POST_ID. It is read only, needs no nonce, and
 * works for published event posts only. Times are written in UTC (the Z form), so
 * every calendar app shows the right local time whatever the WordPress timezone
 * is, and no VTIMEZONE block is needed.
 */

// ── iCalendar text helpers ───────────────────────────────────────────────────────

/**
 * Escape a TEXT value per RFC 5545 section 3.3.11.
 *
 * @param string $text Plain text.
 * @return string
 */
function metcpt_ics_escape( $text ) {
    $text = str_replace( '\\', '\\\\', (string) $text );
    $text = str_replace( array( ';', ',' ), array( '\;', '\,' ), $text );
    return preg_replace( '/\r\n|\r|\n/', '\n', $text );
}

/**
 * Fold one content line at 75 octets (RFC 5545 section 3.1) without cutting a
 * multi-byte character.
 *
 * @param string $line Unfolded line.
 * @return string Folded line, joined with CRLF + space.
 */
function metcpt_ics_fold( $line ) {
    if ( strlen( $line ) <= 75 ) {
        return $line;
    }

    $chars  = preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY );
    $out    = '';
    $size   = 0;
    $limit  = 75;
    foreach ( $chars as $char ) {
        $bytes = strlen( $char );
        if ( $size + $bytes > $limit ) {
            $out  .= "\r\n ";
            $size  = 1;
            $limit = 75;
        }
        $out  .= $char;
        $size += $bytes;
    }
    return $out;
}

/**
 * Format a moment in UTC for iCalendar and Google, for example 20260520T113000Z.
 *
 * @param DateTimeImmutable $dt Any timezone.
 * @return string
 */
function metcpt_ics_utc( $dt ) {
    return $dt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
}

/**
 * Build the .ics body for one event.
 *
 * @param array  $event Keys id, title, url, venue, location, excerpt, modified (unix time).
 * @param array  $dt    Result of metcpt_event_datetimes().
 * @param string $host  Site host, used in the UID.
 * @param string $site  Site name, used as the calendar name.
 * @return string
 */
function metcpt_build_ics( $event, $dt, $host, $site ) {
    $where = trim( implode( ', ', array_filter( array( $event['venue'], $event['location'] ) ) ) );

    $description = $event['excerpt'];
    $description = trim( $description . "\n" . $event['url'] );

    $lines = array(
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//MetCPT//Events ' . ( defined( 'METCPT_VERSION' ) ? METCPT_VERSION : '1' ) . '//EN',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'X-WR-CALNAME:' . metcpt_ics_escape( $site ),
        'BEGIN:VEVENT',
        'UID:metcpt-' . (int) $event['id'] . '@' . $host,
        'DTSTAMP:' . gmdate( 'Ymd\THis\Z', (int) $event['modified'] ),
    );

    if ( $dt['all_day'] ) {
        $lines[] = 'DTSTART;VALUE=DATE:' . $dt['start']->format( 'Ymd' );
        $lines[] = 'DTEND;VALUE=DATE:' . $dt['end']->format( 'Ymd' );
    } else {
        $lines[] = 'DTSTART:' . metcpt_ics_utc( $dt['start'] );
        $lines[] = 'DTEND:' . metcpt_ics_utc( $dt['end'] );
    }

    $lines[] = 'SUMMARY:' . metcpt_ics_escape( $event['title'] );
    if ( '' !== $where ) {
        $lines[] = 'LOCATION:' . metcpt_ics_escape( $where );
    }
    $lines[] = 'DESCRIPTION:' . metcpt_ics_escape( $description );
    $lines[] = 'URL:' . $event['url'];
    $lines[] = 'STATUS:CONFIRMED';
    $lines[] = 'END:VEVENT';
    $lines[] = 'END:VCALENDAR';

    return implode( "\r\n", array_map( 'metcpt_ics_fold', $lines ) ) . "\r\n";
}

// ── Calendar links ──────────────────────────────────────────────────────────────

/**
 * Links for the Add to calendar menu.
 *
 * An editor-pasted event_cal_url replaces the generated Google link, as the
 * meta box hint promises ("Leave blank to auto-generate").
 *
 * @param array  $event   Keys id, title, url, venue, location, excerpt, cal_url.
 * @param array  $dt      Result of metcpt_event_datetimes().
 * @param string $ics_url URL of the .ics endpoint for this event.
 * @return array Keys google, outlook, ics (raw URLs, escape on output).
 */
function metcpt_event_calendar_links( $event, $dt, $ics_url ) {
    $where   = trim( implode( ', ', array_filter( array( $event['venue'], $event['location'] ) ) ) );
    $details = trim( $event['excerpt'] . ' ' . $event['url'] );

    if ( $dt['all_day'] ) {
        $g_dates = $dt['start']->format( 'Ymd' ) . '/' . $dt['end']->format( 'Ymd' );
    } else {
        $g_dates = metcpt_ics_utc( $dt['start'] ) . '/' . metcpt_ics_utc( $dt['end'] );
    }

    $google = 'https://calendar.google.com/calendar/render?' . http_build_query(
        array(
            'action'   => 'TEMPLATE',
            'text'     => $event['title'],
            'dates'    => $g_dates,
            'details'  => $details,
            'location' => $where,
        ),
        '',
        '&',
        PHP_QUERY_RFC3986
    );

    if ( ! empty( $event['cal_url'] ) ) {
        $google = $event['cal_url'];
    }

    if ( $dt['all_day'] ) {
        $o_start = $dt['start']->format( 'Y-m-d' );
        $o_end   = $dt['end']->format( 'Y-m-d' );
    } else {
        $o_start = $dt['start']->format( 'c' );
        $o_end   = $dt['end']->format( 'c' );
    }

    $outlook = 'https://outlook.live.com/calendar/0/deeplink/compose?' . http_build_query(
        array(
            'path'     => '/calendar/action/compose',
            'rru'      => 'addevent',
            'subject'  => $event['title'],
            'startdt'  => $o_start,
            'enddt'    => $o_end,
            'allday'   => $dt['all_day'] ? 'true' : 'false',
            'location' => $where,
            'body'     => $details,
        ),
        '',
        '&',
        PHP_QUERY_RFC3986
    );

    return array(
        'google'  => $google,
        'outlook' => $outlook,
        'ics'     => $ics_url,
    );
}

/**
 * URL of the .ics endpoint for a post.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function metcpt_event_ics_url( $post_id ) {
    return add_query_arg( 'metcpt_ics', (int) $post_id, home_url( '/' ) );
}

// ── The /?metcpt_ics=POST_ID endpoint ───────────────────────────────────────────

/**
 * Serve the .ics for one published event post, then stop.
 *
 * Anything else (missing id, not a post, not published, not flagged as an event,
 * password protected, bad date) gets a plain 404.
 */
function metcpt_maybe_serve_ics() {
    // Read only, public data, no state change: a nonce does not apply here.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( ! isset( $_GET['metcpt_ics'] ) ) {
        return;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $post_id = absint( wp_unslash( $_GET['metcpt_ics'] ) );
    $post    = $post_id ? get_post( $post_id ) : null;

    $valid = $post
        && 'post' === $post->post_type
        && 'publish' === $post->post_status
        && ! post_password_required( $post )
        && get_post_meta( $post_id, 'metcpt_is_event', true );

    $dt = null;
    if ( $valid ) {
        $dt = metcpt_event_datetimes(
            (string) get_post_meta( $post_id, 'event_date', true ),
            (string) get_post_meta( $post_id, 'event_time', true )
        );
    }

    if ( ! $valid || ! $dt ) {
        status_header( 404 );
        nocache_headers();
        header( 'Content-Type: text/plain; charset=utf-8' );
        echo 'Event not found.';
        exit;
    }

    $excerpt = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( get_the_excerpt( $post ) ) ) );

    $event = array(
        'id'       => $post_id,
        'title'    => trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( get_the_title( $post ) ) ) ),
        'url'      => get_permalink( $post ),
        'venue'    => trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) get_post_meta( $post_id, 'event_venue', true ) ) ) ),
        'location' => trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) get_post_meta( $post_id, 'event_location', true ) ) ) ),
        'excerpt'  => $excerpt,
        'modified' => strtotime( $post->post_modified_gmt . ' UTC' ),
    );

    $host = wp_parse_url( home_url(), PHP_URL_HOST );
    $body = metcpt_build_ics( $event, $dt, $host ? $host : 'localhost', wp_strip_all_tags( get_bloginfo( 'name' ) ) );

    $filename = sanitize_file_name( $post->post_name ? $post->post_name : 'event-' . $post_id ) . '.ics';

    status_header( 200 );
    header( 'Content-Type: text/calendar; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
    header( 'Cache-Control: public, max-age=300' );
    header( 'X-Content-Type-Options: nosniff' );
    echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar text, escaped per RFC 5545 in metcpt_build_ics().
    exit;
}
add_action( 'template_redirect', 'metcpt_maybe_serve_ics', 1 );
