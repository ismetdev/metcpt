<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Modern single pages for tenders and careers.
 *
 * Used only when the design setting is "modern" (Settings > Tenders and
 * Settings > Careers). The templates in templates/tenders/single.php and
 * templates/careers/single.php call metcpt_mx_single_is_modern() first and hand
 * over to metcpt_mx_render_single() when it is true. With the setting on classic,
 * nothing here runs.
 *
 * Class prefix: mxs-. The post content goes through the_content, unchanged.
 */

/**
 * Whether the modern design is on for a type.
 *
 * @param string $type tender or career.
 * @return bool
 */
function metcpt_mx_single_is_modern( $type ) {
    $option = 'tender' === $type ? 'metcpt_tender_single_design' : 'metcpt_career_single_design';
    return 'modern' === get_option( $option, 'classic' );
}

// ── Phones ──────────────────────────────────────────────────────────────────────

/**
 * Replace the last digits of a phone number, keeping its spaces and dashes.
 * Used to turn a short part such as "5564" into a full number.
 *
 * @param string $number Full number as typed, for example "03-4162 5562".
 * @param string $digits Replacement digits, for example "5564".
 * @return string
 */
function metcpt_mx_replace_tail_digits( $number, $digits ) {
    $chars = str_split( $number );
    $j     = strlen( $digits ) - 1;

    for ( $k = count( $chars ) - 1; $k >= 0 && $j >= 0; $k-- ) {
        if ( ctype_digit( $chars[ $k ] ) ) {
            $chars[ $k ] = $digits[ $j ];
            $j--;
        }
    }

    return implode( '', $chars );
}

/**
 * Phone field to one line per number, each with its own valid tel: link.
 *
 * "03-4162 5562 / 5564 / 5565" gives three links. A short part takes the prefix
 * of the first number. A part that cannot be read safely is printed as plain
 * text, never linked.
 *
 * @param string $text Raw phone field.
 * @return string HTML, or an empty string.
 */
function metcpt_mx_phone_html( $text ) {
    $text = metcpt_mx_clean( $text );
    if ( '' === $text ) {
        return '';
    }

    $has_letters = (bool) preg_match( '/[a-z]/i', $text );
    $parts       = preg_split( '#\s*(?:/|,|;|&)\s*#', $text );
    $parts       = array_values( array_filter( array_map( 'trim', $parts ), 'strlen' ) );

    $first_display = null;
    $first_digits  = null;
    $first_plus    = '';
    $lines         = array();

    foreach ( $parts as $part ) {
        $readable = (bool) preg_match( '/^\+?[\d\s().\-]+$/', $part );
        $digits   = preg_replace( '/\D/', '', $part );
        $len      = strlen( $digits );
        $plus     = 0 === strpos( ltrim( $part ), '+' ) ? '+' : '';

        if ( $readable && $len >= 8 && $len <= 15 ) {
            if ( null === $first_digits ) {
                $first_display = $part;
                $first_digits  = $digits;
                $first_plus    = $plus;
            }
            $lines[] = '<a href="' . esc_url( 'tel:' . $plus . $digits ) . '">' . esc_html( $part ) . '</a>';
        } elseif ( $readable && ! $has_letters && null !== $first_digits && $len >= 2 && $len <= 5 && strlen( $first_digits ) - $len >= 4 ) {
            $full    = substr( $first_digits, 0, -$len ) . $digits;
            $display = metcpt_mx_replace_tail_digits( $first_display, $digits );
            $lines[] = '<a href="' . esc_url( 'tel:' . $first_plus . $full ) . '">' . esc_html( $display ) . '</a>';
        } else {
            $lines[] = esc_html( $part );
        }
    }

    $html = '';
    foreach ( $lines as $line ) {
        $html .= '<span class="mxs-line">' . $line . '</span>';
    }
    return $html;
}

// ── Pieces ──────────────────────────────────────────────────────────────────────

/**
 * Email as a mailto link when valid, otherwise plain text.
 *
 * @param string $email Raw email.
 * @return string
 */
function metcpt_mx_email_html( $email ) {
    $email = trim( (string) $email );
    if ( '' === $email ) {
        return '';
    }
    if ( is_email( $email ) ) {
        return '<span class="mxs-line"><a href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a></span>';
    }
    return '<span class="mxs-line">' . esc_html( metcpt_mx_clean( $email ) ) . '</span>';
}

/**
 * Whether a URL points at a JobStreet site.
 *
 * @param string $url URL.
 * @return bool
 */
function metcpt_mx_is_jobstreet( $url ) {
    $host = wp_parse_url( (string) $url, PHP_URL_HOST );
    return $host && (bool) preg_match( '/(^|\.)jobstreet\.[a-z.]+$/i', $host );
}

/**
 * Date as "15 December 2026" (and the time, when there is one).
 *
 * @param string $date Y-m-d.
 * @param string $time Optional time text, printed as typed.
 * @return string Plain text, empty when the date is not usable.
 */
function metcpt_mx_date_long( $date, $time = '' ) {
    $dt = metcpt_listing_close_datetime( $date );
    if ( ! $dt ) {
        return '';
    }
    $text = $dt->format( 'j F Y' );
    return '' !== $time ? $text . ', ' . $time : $text;
}

/**
 * One summary item.
 *
 * @param string $label Label.
 * @param string $html  Value, already escaped.
 * @return string
 */
function metcpt_mx_dl_item( $label, $html ) {
    if ( '' === $html ) {
        return '';
    }
    return '<div class="mxs-item"><dt>' . esc_html( $label ) . '</dt><dd>' . $html . '</dd></div>';
}

/**
 * Plain text value as one line of HTML.
 *
 * @param string $text Raw text.
 * @return string
 */
function metcpt_mx_text_html( $text ) {
    $text = metcpt_mx_clean( $text );
    return '' === $text ? '' : '<span class="mxs-line">' . esc_html( $text ) . '</span>';
}

/**
 * Print the modern single page for the current post. Keeps get_header() and
 * get_footer(), so the site header and footer stay.
 *
 * @param string $type tender or career.
 */
function metcpt_mx_render_single( $type ) {
    $post = get_post();
    if ( ! $post ) {
        return;
    }

    $id        = (int) $post->ID;
    $is_tender = 'tender' === $type;
    $title     = metcpt_mx_clean( get_the_title( $post ) );

    wp_enqueue_style(
        'metcpt-single-modern',
        METCPT_URL . 'assets/css/style-single-modern.css',
        array(),
        file_exists( METCPT_PATH . 'assets/css/style-single-modern.css' ) ? filemtime( METCPT_PATH . 'assets/css/style-single-modern.css' ) : METCPT_VERSION
    );
    wp_enqueue_script(
        'metcpt-single-modern',
        METCPT_URL . 'assets/js/single-modern.js',
        array(),
        file_exists( METCPT_PATH . 'assets/js/single-modern.js' ) ? filemtime( METCPT_PATH . 'assets/js/single-modern.js' ) : METCPT_VERSION,
        true
    );

    // ── Data ──────────────────────────────────────────────────────────────────
    $meta = static function ( $key ) use ( $id ) {
        return metcpt_mx_clean( get_post_meta( $id, $key, true ) );
    };

    if ( $is_tender ) {
        $close_date = (string) get_post_meta( $id, 'tender_close_date', true );
        $close_time = $meta( 'tender_close_time' );
        $status     = metcpt_get_tender_status( $close_date, $close_time );
    } else {
        $close_date = (string) get_post_meta( $id, 'career_close_date', true );
        $close_time = '';
        $status     = metcpt_get_career_status( $close_date );
    }
    $closed = 'closed' === $status;

    // ── Hero buttons and closing text ─────────────────────────────────────────
    $buttons = '';

    if ( $is_tender ) {
        $doc = trim( (string) get_post_meta( $id, 'tender_document_url', true ) );
        $doc = '' === $doc ? '' : esc_url_raw( $doc, array( 'http', 'https' ) );
        if ( '' !== $doc ) {
            $buttons .= '<a class="mxs-btn mxs-btn-gold" href="' . esc_url( $doc ) . '" target="_blank" rel="noopener noreferrer">Download<span class="mxs-sr"> (opens in a new tab)</span></a>';
        }
    } elseif ( ! $closed ) {
        $apply = trim( (string) get_post_meta( $id, 'career_apply_url', true ) );
        $apply = '' === $apply ? '' : esc_url_raw( $apply, array( 'http', 'https' ) );
        if ( '' !== $apply ) {
            $label    = metcpt_mx_is_jobstreet( $apply ) ? 'Apply on JobStreet' : 'Apply now';
            $buttons .= '<a class="mxs-btn mxs-btn-gold" href="' . esc_url( $apply ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '<span class="mxs-sr"> (opens in a new tab)</span></a>';
        }

        $mail = trim( (string) get_post_meta( $id, 'career_contact_email', true ) );
        if ( ! is_email( $mail ) ) {
            $mail = sanitize_email( (string) get_option( 'metcpt_careers_apply_email', '' ) );
        }
        if ( is_email( $mail ) ) {
            $buttons .= '<a class="mxs-btn mxs-btn-outline" href="' . esc_url( 'mailto:' . $mail . '?subject=' . rawurlencode( $title ) ) . '">Apply by email</a>';
        }
    }

    $closes = '';
    if ( metcpt_listing_close_datetime( $close_date ) ) {
        if ( $closed ) {
            $closes = 'Closed on ' . metcpt_mx_date_long( $close_date );
        } else {
            $closes = 'Closes ' . metcpt_mx_date_long( $close_date, $close_time );
        }
    }

    // ── Summary ───────────────────────────────────────────────────────────────
    $items = '';

    if ( $is_tender ) {
        $briefing      = '';
        $briefing_date = (string) get_post_meta( $id, 'tender_briefing_date', true );
        if ( metcpt_listing_close_datetime( $briefing_date ) ) {
            $briefing  = '<span class="mxs-line">' . esc_html( metcpt_mx_date_long( $briefing_date, $meta( 'tender_briefing_time' ) ) ) . '</span>';
            $briefing .= metcpt_mx_text_html( $meta( 'tender_briefing_place' ) );
            $attendance = (string) get_post_meta( $id, 'tender_briefing_attendance', true );
            if ( 'compulsory' === $attendance ) {
                $briefing .= '<span class="mxs-line">Compulsory</span>';
            } elseif ( 'not_compulsory' === $attendance ) {
                $briefing .= '<span class="mxs-line">Not compulsory</span>';
            }
        }

        $submit = '';
        $addr   = trim( (string) get_post_meta( $id, 'tender_submission_address', true ) );
        if ( '' !== $addr ) {
            $lines = array_filter( array_map( 'metcpt_mx_clean', preg_split( '/\r\n|\r|\n/', $addr ) ), 'strlen' );
            foreach ( $lines as $line ) {
                $submit .= '<span class="mxs-line">' . esc_html( $line ) . '</span>';
            }
        }

        $enquiries  = metcpt_mx_text_html( $meta( 'tender_contact_name' ) );
        $enquiries .= metcpt_mx_email_html( $meta( 'tender_contact_email' ) );
        $enquiries .= metcpt_mx_phone_html( $meta( 'tender_contact_phone' ) );

        $items .= metcpt_mx_dl_item( 'Reference', metcpt_mx_text_html( $meta( 'tender_ref' ) ) );
        $items .= metcpt_mx_dl_item( 'Issued by', metcpt_mx_text_html( $meta( 'tender_issuer' ) ) );
        $items .= metcpt_mx_dl_item( 'Category', metcpt_mx_text_html( $meta( 'tender_category' ) ) );
        $items .= metcpt_mx_dl_item( 'Closing date and time', metcpt_mx_text_html( metcpt_mx_date_long( $close_date, $close_time ) ) );
        $items .= metcpt_mx_dl_item( 'Briefing', $briefing );
        $items .= metcpt_mx_dl_item( 'Submit to', $submit );
        $items .= metcpt_mx_dl_item( 'Enquiries', $enquiries );
        $items .= metcpt_mx_dl_item( 'Location', metcpt_mx_text_html( $meta( 'tender_location' ) ) );
        $items .= metcpt_mx_dl_item( 'Tender validity', metcpt_mx_text_html( $meta( 'tender_validity' ) ) );
        $items .= metcpt_mx_dl_item( 'Tender fee', metcpt_mx_text_html( $meta( 'tender_fee' ) ) );
    } else {
        $company      = metcpt_company_by_id( get_post_meta( $id, 'career_company_id', true ) );
        $company_name = '';
        if ( $company ) {
            $company_name = '' !== $company['short'] ? $company['short'] : $company['title'];
        }

        $enquiries  = metcpt_mx_text_html( $meta( 'career_contact_name' ) );
        $enquiries .= metcpt_mx_email_html( $meta( 'career_contact_email' ) );
        $enquiries .= metcpt_mx_phone_html( $meta( 'career_contact_phone' ) );

        $items .= metcpt_mx_dl_item( 'Company', metcpt_mx_text_html( $company_name ) );
        $items .= metcpt_mx_dl_item( 'Department', metcpt_mx_text_html( $meta( 'career_department' ) ) );
        $items .= metcpt_mx_dl_item( 'Location', metcpt_mx_text_html( $meta( 'career_location' ) ) );
        $items .= metcpt_mx_dl_item( 'Type', metcpt_mx_text_html( $meta( 'career_type' ) ) );
        $items .= metcpt_mx_dl_item( 'Salary', metcpt_mx_text_html( $meta( 'career_salary' ) ) );
        $items .= metcpt_mx_dl_item( 'Enquiries', $enquiries );
    }

    // ── Content: through the_content, unchanged ───────────────────────────────
    ob_start();
    the_content();
    $content = trim( ob_get_clean() );

    $terms = $is_tender ? metcpt_mx_terms_html( 'single' ) : '';

    // ── Page ──────────────────────────────────────────────────────────────────
    get_header();

    echo '<main class="mxs-page mxs-' . esc_attr( $type ) . '"><article>';

    // Hero.
    echo '<section class="mxs-hero"><div class="mxs-container">';
    echo '<a class="mxs-eyebrow" href="' . esc_url( metcpt_mx_page_url( $type ) ) . '"><span class="mxs-eyebrow-line" aria-hidden="true"></span>' . ( $is_tender ? 'TENDERS' : 'CAREERS' ) . '</a>';
    echo '<h1 class="mxs-title">' . esc_html( $title ) . '</h1>';
    if ( '' !== $buttons || '' !== $closes ) {
        echo '<div class="mxs-actions">' . $buttons; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
        if ( '' !== $closes ) {
            echo '<p class="mxs-closes">' . esc_html( $closes ) . '</p>';
        }
        echo '</div>';
    }
    echo '</div></section>';

    // Summary.
    if ( '' !== $items ) {
        echo '<section class="mxs-summary"><div class="mxs-container"><dl class="mxs-dl">' . $items . '</dl></div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
    }

    // Content.
    if ( '' !== $content ) {
        echo '<section class="mxs-content"><div class="mxs-container"><div class="mxs-prose">' . $content . '</div></div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the_content output.
    }

    // Terms block (tenders, only when the URL is set).
    if ( '' !== $terms ) {
        echo '<section class="mxs-terms"><div class="mxs-container">' . $terms . '</div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
    }

    echo '</article></main>';

    get_footer();
}
