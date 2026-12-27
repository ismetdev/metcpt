<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Modern tender and career lists: [tenders_list view="modern"] and
 * [careers_list view="modern"].
 *
 * Both lists share one renderer. The server prints every item with its close
 * timestamp. The page script (assets/js/listing-modern.js) works out status,
 * days left, tab counts and order from the visitor's clock, so a cached page is
 * still right.
 *
 * Markup rules: one string, no line breaks, so a Text Editor widget cannot add
 * stray p or br tags. Class prefix: mxl- (list), mx- (shared), mxg- (terms block).
 */

// ── Small helpers ───────────────────────────────────────────────────────────────

/**
 * Plain, single-line text.
 *
 * @param mixed $text Raw text.
 * @return string
 */
function metcpt_mx_clean( $text ) {
    return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $text ) ) );
}

/**
 * Read the view attribute. Only classic and modern are allowed.
 *
 * @param mixed $value Raw attribute.
 * @return string
 */
function metcpt_mx_view( $value ) {
    $value = strtolower( sanitize_text_field( (string) $value ) );
    return 'modern' === $value ? 'modern' : 'classic';
}

/**
 * URL of the list page for a type, from Settings. Works for a path or a full URL.
 *
 * @param string $type tender or career.
 * @return string
 */
function metcpt_mx_page_url( $type ) {
    if ( 'tender' === $type ) {
        $value = trim( (string) get_option( 'metcpt_tenders_page_url', '/tenders' ) );
        $path  = '/tenders';
    } else {
        $value = trim( (string) get_option( 'metcpt_careers_page_url', '/careers' ) );
        $path  = '/careers';
    }

    if ( '' === $value ) {
        $value = $path;
    }

    if ( preg_match( '#^https?://#i', $value ) ) {
        return esc_url_raw( $value );
    }

    return trailingslashit( home_url( '/' . trim( $value, '/' ) ) );
}

/**
 * Time zone details for the page script.
 *
 * @return array Keys tz (IANA name or empty) and offset (seconds, now).
 */
function metcpt_mx_timezone_data() {
    $name = wp_timezone_string();
    $tz   = wp_timezone();

    return array(
        'tz'     => ( false !== strpos( $name, '/' ) || 'UTC' === $name ) ? $name : '',
        'offset' => (int) $tz->getOffset( new DateTimeImmutable( 'now', $tz ) ),
    );
}

/**
 * Date as "15 Dec 2026", or "TBC" when empty or not a real date.
 *
 * @param string $date Y-m-d.
 * @return string
 */
function metcpt_mx_date_short( $date ) {
    $dt = metcpt_listing_close_datetime( $date );
    return $dt ? $dt->format( 'd M Y' ) : 'TBC';
}

// ── Terms and apply lines ───────────────────────────────────────────────────────

/**
 * The General Terms and Conditions block. Empty when no URL is set.
 *
 * @param string $variant list (white box) or single (cream box).
 * @return string
 */
function metcpt_mx_terms_html( $variant ) {
    $url = trim( (string) get_option( 'metcpt_tender_terms_url', '' ) );
    $url = '' === $url ? '' : esc_url_raw( $url, array( 'http', 'https' ) );
    if ( '' === $url ) {
        return '';
    }

    return '<div class="mxg-box mxg-' . ( 'single' === $variant ? 'single' : 'list' ) . '">'
        . '<div class="mxg-text">'
        . '<h2 class="mxg-title">General Terms and Conditions</h2>'
        . '<p class="mxg-copy">These terms apply to all goods and services supplied to IIUM Holdings, its subsidiaries and sister companies. Please read them before you submit a tender.</p>'
        . '</div>'
        . '<a class="mxg-btn" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer" aria-label="Download General Terms and Conditions (opens in a new tab)">Download</a>'
        . '</div>';
}

/**
 * The line under the careers list. Empty when both settings are empty.
 *
 * @return string
 */
function metcpt_mx_apply_line_html() {
    $jobstreet = trim( (string) get_option( 'metcpt_careers_jobstreet_url', '' ) );
    $jobstreet = '' === $jobstreet ? '' : esc_url_raw( $jobstreet, array( 'http', 'https' ) );
    $email     = sanitize_email( (string) get_option( 'metcpt_careers_apply_email', '' ) );

    if ( '' === $jobstreet && '' === $email ) {
        return '';
    }

    $parts = array();
    if ( '' !== $jobstreet ) {
        $parts[] = 'our <a href="' . esc_url( $jobstreet ) . '" target="_blank" rel="noopener noreferrer">JobStreet page<span class="mx-sr"> (opens in a new tab)</span></a>';
    }
    if ( '' !== $email ) {
        $parts[] = '<a href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>';
    }

    return '<p class="mxl-apply">Apply through our official channels only: ' . implode( ' or ', $parts ) . '.</p>';
}

// ── Items ───────────────────────────────────────────────────────────────────────

/**
 * Sort: open items by nearest closing time first (no date last), closed items by
 * latest closing time first. Open and closing soon come before closed.
 *
 * @param array $items Items with status and close_ts.
 * @return array
 */
function metcpt_mx_sort_items( $items ) {
    $open   = array();
    $closed = array();

    foreach ( $items as $item ) {
        if ( 'closed' === $item['status'] ) {
            $closed[] = $item;
        } else {
            $open[] = $item;
        }
    }

    usort(
        $open,
        static function ( $a, $b ) {
            $ta = null === $a['close_ts'] ? PHP_INT_MAX : $a['close_ts'];
            $tb = null === $b['close_ts'] ? PHP_INT_MAX : $b['close_ts'];
            return $ta <=> $tb;
        }
    );
    usort(
        $closed,
        static function ( $a, $b ) {
            return (int) $b['close_ts'] <=> (int) $a['close_ts'];
        }
    );

    return array_merge( $open, $closed );
}

/**
 * Tender items for the modern list.
 *
 * @param array $args Keys category, posts_per_page, filter.
 * @return array
 */
function metcpt_mx_get_tenders( $args ) {
    $query_args = array(
        'post_type'              => 'metcpt_tender',
        'post_status'            => 'publish',
        'posts_per_page'         => $args['posts_per_page'],
        'orderby'                => 'date',
        'order'                  => 'DESC',
        'no_found_rows'          => true,
        'ignore_sticky_posts'    => true,
        'update_post_meta_cache' => true,
        'update_post_term_cache' => false,
    );

    if ( '' !== $args['category'] ) {
        $term = get_term_by( 'slug', $args['category'], 'category' );
        if ( $term && ! is_wp_error( $term ) ) {
            $query_args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
                array(
                    'taxonomy'         => 'category',
                    'field'            => 'term_id',
                    'terms'            => $term->term_id,
                    'include_children' => true,
                ),
            );
        }
    }

    $query = new WP_Query( $query_args );
    $items = array();

    foreach ( $query->posts as $post ) {
        $id         = (int) $post->ID;
        $title      = metcpt_mx_clean( get_the_title( $post ) );
        $ref        = metcpt_mx_clean( get_post_meta( $id, 'tender_ref', true ) );
        $category   = metcpt_mx_clean( get_post_meta( $id, 'tender_category', true ) );
        $issuer     = metcpt_mx_clean( get_post_meta( $id, 'tender_issuer', true ) );
        $close_date = (string) get_post_meta( $id, 'tender_close_date', true );
        $close_time = metcpt_mx_clean( get_post_meta( $id, 'tender_close_time', true ) );
        $company    = metcpt_company_by_issuer( $issuer );

        $briefing_date = (string) get_post_meta( $id, 'tender_briefing_date', true );
        $briefing      = '';
        if ( metcpt_listing_close_datetime( $briefing_date ) ) {
            $attendance = (string) get_post_meta( $id, 'tender_briefing_attendance', true );
            $briefing   = '<strong>' . esc_html( metcpt_mx_date_short( $briefing_date ) ) . '</strong>';
            if ( 'compulsory' === $attendance ) {
                $briefing .= '<span class="mxl-note">Compulsory</span>';
            } elseif ( 'not_compulsory' === $attendance ) {
                $briefing .= '<span class="mxl-note">Not compulsory</span>';
            }
        }

        $status = metcpt_get_tender_status( $close_date, $close_time );

        $items[] = array(
            'id'         => $id,
            'title'      => $title,
            'url'        => get_permalink( $post ),
            'sub'        => implode( ' · ', array_filter( array( $ref, $category ) ) ),
            'company'    => $issuer,
            'logo'       => metcpt_company_logo_html( $company, $company ? ( '' !== $company['title'] ? $company['title'] : $issuer ) : $issuer ),
            'extra'      => $briefing,
            'close_date' => $close_date,
            'close_time' => $close_time,
            'close_ts'   => metcpt_listing_close_timestamp( $close_date, $close_time ),
            'status'     => $status,
            'pill'       => metcpt_listing_days_label( $close_date, $close_time ),
        );
    }

    return $items;
}

/**
 * Career items for the modern list.
 *
 * @param array $args Keys company, department, location, type, posts_per_page.
 * @return array
 */
function metcpt_mx_get_careers( $args ) {
    $meta_query = array();

    if ( '' !== $args['department'] ) {
        $meta_query[] = array(
            'key'     => 'career_department',
            'value'   => $args['department'],
            'compare' => '=',
        );
    }
    if ( '' !== $args['type'] ) {
        $meta_query[] = array(
            'key'     => 'career_type',
            'value'   => $args['type'],
            'compare' => '=',
        );
    }
    if ( '' !== $args['location'] ) {
        $meta_query[] = array(
            'key'     => 'career_location',
            'value'   => $args['location'],
            'compare' => 'LIKE',
        );
    }
    if ( '' !== $args['company'] ) {
        $company_post = get_page_by_path( $args['company'], OBJECT, 'metcpt_company' );
        if ( $company_post ) {
            $meta_query[] = array(
                'key'     => 'career_company_id',
                'value'   => $company_post->ID,
                'compare' => '=',
                'type'    => 'NUMERIC',
            );
        }
    }

    $query_args = array(
        'post_type'              => 'metcpt_career',
        'post_status'            => 'publish',
        'posts_per_page'         => $args['posts_per_page'],
        'orderby'                => 'date',
        'order'                  => 'DESC',
        'no_found_rows'          => true,
        'ignore_sticky_posts'    => true,
        'update_post_meta_cache' => true,
        'update_post_term_cache' => false,
    );
    if ( ! empty( $meta_query ) ) {
        $query_args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
    }

    $query = new WP_Query( $query_args );
    $items = array();

    foreach ( $query->posts as $post ) {
        $id         = (int) $post->ID;
        $close_date = (string) get_post_meta( $id, 'career_close_date', true );
        $company    = metcpt_company_by_id( get_post_meta( $id, 'career_company_id', true ) );

        $company_name = '';
        if ( $company ) {
            $company_name = '' !== $company['short'] ? $company['short'] : $company['title'];
        }

        $location = metcpt_mx_clean( get_post_meta( $id, 'career_location', true ) );

        $items[] = array(
            'id'         => $id,
            'title'      => metcpt_mx_clean( get_the_title( $post ) ),
            'url'        => get_permalink( $post ),
            'sub'        => metcpt_mx_clean( get_post_meta( $id, 'career_department', true ) ),
            'company'    => $company_name,
            'logo'       => metcpt_company_logo_html( $company, $company ? ( '' !== $company['title'] ? $company['title'] : $company_name ) : $company_name ),
            'extra'      => '' !== $location ? '<strong>' . esc_html( $location ) . '</strong>' : '',
            'close_date' => $close_date,
            'close_time' => '',
            'close_ts'   => metcpt_listing_close_timestamp( $close_date ),
            'status'     => metcpt_get_career_status( $close_date ),
            'pill'       => metcpt_listing_days_label( $close_date ),
        );
    }

    return $items;
}

// ── Markup ──────────────────────────────────────────────────────────────────────

/**
 * One table row, which becomes a card on small screens.
 *
 * @param array  $item   Item.
 * @param string $type   tenders or careers.
 * @param bool   $hidden Print the row hidden (not part of the starting tab).
 * @return string
 */
function metcpt_mx_row( $item, $type, $hidden ) {
    $state = 'closed' === $item['status'] ? 'closed' : 'open';
    $label = 'tenders' === $type ? 'Briefing' : 'Location';

    $search = metcpt_mx_lower( $item['title'] . ' ' . $item['sub'] . ' ' . $item['company'] );

    $html = '<tr class="mxl-item" role="row"'
        . ( $hidden ? ' hidden' : '' )
        . ' data-state="' . esc_attr( $state ) . '"'
        . ' data-status="' . esc_attr( $item['status'] ) . '"'
        . ' data-close-ts="' . esc_attr( null === $item['close_ts'] ? '' : (string) $item['close_ts'] ) . '"'
        . ' data-close-date="' . esc_attr( metcpt_listing_close_datetime( $item['close_date'] ) ? $item['close_date'] : '' ) . '"'
        . ' data-search="' . esc_attr( $search ) . '">';

    // Company.
    $html .= '<td class="mxl-c-logo" role="cell">';
    if ( '' !== $item['logo'] ) {
        $html .= $item['logo'];
    } elseif ( '' !== $item['company'] ) {
        $html .= '<span class="mxl-co">' . esc_html( $item['company'] ) . '</span>';
    }
    $html .= '</td>';

    // Title and sub line.
    $html .= '<td class="mxl-c-title" role="cell"><a class="mxl-title" href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['title'] ) . '</a>';
    if ( '' !== $item['sub'] ) {
        $html .= '<span class="mxl-sub">' . esc_html( $item['sub'] ) . '</span>';
    }
    $html .= '</td>';

    // Briefing (tenders) or location (careers).
    $html .= '<td class="mxl-c-extra' . ( '' === $item['extra'] ? ' is-empty' : '' ) . '" role="cell" data-label="' . esc_attr( $label ) . '">' . $item['extra'] . '</td>';

    // Closing date, time and the days pill.
    $html .= '<td class="mxl-c-close" role="cell" data-label="Closing date"><strong class="mxl-date">' . esc_html( metcpt_mx_date_short( $item['close_date'] ) ) . '</strong>';
    if ( '' !== $item['close_time'] ) {
        $html .= '<span class="mxl-time">' . esc_html( $item['close_time'] ) . '</span>';
    }
    if ( '' !== $item['pill'] ) {
        $html .= '<span class="mxl-pill">' . esc_html( $item['pill'] ) . '</span>';
    }
    $html .= '</td>';

    // View button.
    $html .= '<td class="mxl-c-view" role="cell"><a class="mxl-btn" href="' . esc_url( $item['url'] ) . '" aria-label="' . esc_attr( 'View ' . $item['title'] ) . '">View</a></td>';

    return $html . '</tr>';
}

/**
 * Lower-case text for the search index.
 *
 * @param string $text Text.
 * @return string
 */
function metcpt_mx_lower( $text ) {
    return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
}

/**
 * The whole list block.
 *
 * @param string $type  tenders or careers.
 * @param array  $items Items.
 * @param array  $opts  Keys band (bool).
 * @return string
 */
function metcpt_mx_render_list( $type, $items, $opts ) {
    static $instance = 0;
    $instance++;

    wp_enqueue_style(
        'metcpt-listing-modern',
        METCPT_URL . 'assets/css/style-listing-modern.css',
        array(),
        file_exists( METCPT_PATH . 'assets/css/style-listing-modern.css' ) ? filemtime( METCPT_PATH . 'assets/css/style-listing-modern.css' ) : METCPT_VERSION
    );
    wp_enqueue_script(
        'metcpt-listing-modern',
        METCPT_URL . 'assets/js/listing-modern.js',
        array(),
        file_exists( METCPT_PATH . 'assets/js/listing-modern.js' ) ? filemtime( METCPT_PATH . 'assets/js/listing-modern.js' ) : METCPT_VERSION,
        true
    );

    $is_tender = 'tenders' === $type;
    $items     = metcpt_mx_sort_items( $items );

    $open_n   = 0;
    $closed_n = 0;
    foreach ( $items as $item ) {
        if ( 'closed' === $item['status'] ) {
            $closed_n++;
        } else {
            $open_n++;
        }
    }

    $words = $is_tender
        ? array(
            'noun'        => 'tenders',
            'placeholder' => 'Search title, reference or company',
            'aria'        => 'Search tenders',
            'col_title'   => 'Tender',
            'col_extra'   => 'Briefing',
            'empty_open'  => 'There are no open tenders at the moment.',
            'empty_closed' => 'There are no closed tenders at the moment.',
        )
        : array(
            'noun'        => 'positions',
            'placeholder' => 'Search position or company',
            'aria'        => 'Search positions',
            'col_title'   => 'Position',
            'col_extra'   => 'Location',
            'empty_open'  => 'There are no vacancies at the moment.',
            'empty_closed' => 'There are no closed vacancies at the moment.',
        );

    $tzd  = metcpt_mx_timezone_data();
    $uid  = 'mxl-' . $instance;
    $html = '<div class="mxl-wrap mxl-' . esc_attr( $type ) . ( $opts['band'] ? ' has-band' : '' ) . ( 0 === $open_n ? ' is-empty' : '' ) . '"'
        . ' id="' . esc_attr( $uid ) . '" data-mxl'
        . ' data-type="' . esc_attr( $type ) . '"'
        . ' data-soon="' . esc_attr( (string) metcpt_listing_soon_days() ) . '"'
        . ' data-tz="' . esc_attr( $tzd['tz'] ) . '"'
        . ' data-offset="' . esc_attr( (string) $tzd['offset'] ) . '"'
        . ' data-empty-open="' . esc_attr( $words['empty_open'] ) . '"'
        . ' data-empty-closed="' . esc_attr( $words['empty_closed'] ) . '">';

    // Without JavaScript the list shows every row.
    $html .= '<noscript><style>#' . esc_attr( $uid ) . ' .mxl-item[hidden]{display:var(--mxl-row-display,table-row)!important}#' . esc_attr( $uid ) . ' .mxl-toolbar{display:none}</style></noscript>';

    $html .= '<div class="mxl-inner">';

    // Toolbar.
    $html .= '<div class="mxl-toolbar">'
        . '<div class="mxl-tabs" role="group" aria-label="Show ' . esc_attr( $words['noun'] ) . '">'
        . '<button type="button" class="mxl-tab is-active" data-tab="open" data-label="Open" aria-pressed="true">Open (' . (int) $open_n . ')</button>'
        . '<button type="button" class="mxl-tab" data-tab="closed" data-label="Closed" aria-pressed="false">Closed (' . (int) $closed_n . ')</button>'
        . '</div>'
        . '<input class="mxl-search" type="search" placeholder="' . esc_attr( $words['placeholder'] ) . '" aria-label="' . esc_attr( $words['aria'] ) . '" autocomplete="off">'
        . '</div>';

    $html .= '<p class="mxl-sr" aria-live="polite"></p>';

    // Table inside a white box.
    $html .= '<div class="mxl-box"><table class="mxl-table" role="table" aria-label="' . esc_attr( ucfirst( $words['noun'] ) ) . '">'
        . '<thead role="rowgroup"><tr role="row">'
        . '<th role="columnheader" scope="col">Company</th>'
        . '<th role="columnheader" scope="col">' . esc_html( $words['col_title'] ) . '</th>'
        . '<th role="columnheader" scope="col">' . esc_html( $words['col_extra'] ) . '</th>'
        . '<th role="columnheader" scope="col">Closing date</th>'
        . '<th role="columnheader" scope="col"><span class="mx-sr">View</span></th>'
        . '</tr></thead>'
        . '<tbody role="rowgroup" class="mxl-body">';

    foreach ( $items as $item ) {
        $html .= metcpt_mx_row( $item, $type, 'closed' === $item['status'] );
    }

    $html .= '</tbody></table>'
        . '<p class="mxl-message mxl-empty"' . ( 0 === $open_n ? '' : ' hidden' ) . '>' . esc_html( $words['empty_open'] ) . '</p>'
        . '<p class="mxl-message mxl-noresult" hidden>No match found. Try a different word.</p>'
        . '</div>';

    // Below the list.
    if ( $is_tender ) {
        $html .= metcpt_mx_terms_html( 'list' );
    } else {
        $html .= metcpt_mx_apply_line_html();
    }

    $html .= '</div></div>';

    return str_replace( array( "\r", "\n", "\t" ), '', $html );
}

// ── Entry points called from the two shortcodes ────────────────────────────────

/**
 * [tenders_list view="modern"]
 *
 * @param array $atts Attributes merged with defaults by the shortcode.
 * @return string
 */
function metcpt_tenders_render_modern( $atts ) {
    $per_page = intval( $atts['posts_per_page'] );
    if ( 0 === $per_page || $per_page < -1 ) {
        $per_page = -1;
    }

    $items = metcpt_mx_get_tenders(
        array(
            'category'       => sanitize_text_field( $atts['category'] ),
            'posts_per_page' => $per_page,
        )
    );

    $items = metcpt_mx_apply_filter( $items, $atts['filter'] );

    return metcpt_mx_render_list( 'tenders', $items, array( 'band' => metcpt_mx_flag( $atts['band'] ) ) );
}

/**
 * [careers_list view="modern"]
 *
 * @param array $atts Attributes merged with defaults by the shortcode.
 * @return string
 */
function metcpt_careers_render_modern( $atts ) {
    $per_page = intval( $atts['posts_per_page'] );
    if ( 0 === $per_page || $per_page < -1 ) {
        $per_page = -1;
    }

    $items = metcpt_mx_get_careers(
        array(
            'company'        => sanitize_text_field( $atts['company'] ),
            'department'     => sanitize_text_field( $atts['department'] ),
            'location'       => sanitize_text_field( $atts['location'] ),
            'type'           => sanitize_text_field( $atts['type'] ),
            'posts_per_page' => $per_page,
        )
    );

    $items = metcpt_mx_apply_filter( $items, $atts['filter'] );

    return metcpt_mx_render_list( 'careers', $items, array( 'band' => metcpt_mx_flag( $atts['band'] ) ) );
}

/**
 * Keep only open or only closed items when the shortcode asks for it.
 *
 * @param array $items  Items.
 * @param mixed $filter Raw filter attribute.
 * @return array
 */
function metcpt_mx_apply_filter( $items, $filter ) {
    $filter = strtolower( sanitize_text_field( (string) $filter ) );

    if ( 'open' === $filter ) {
        return array_values(
            array_filter(
                $items,
                static function ( $item ) {
                    return 'closed' !== $item['status'];
                }
            )
        );
    }

    if ( 'closed' === $filter ) {
        return array_values(
            array_filter(
                $items,
                static function ( $item ) {
                    return 'closed' === $item['status'];
                }
            )
        );
    }

    return $items;
}

/**
 * Read a yes/no attribute. Only "no", "0" and "false" mean no.
 *
 * @param mixed $value Raw attribute.
 * @return bool
 */
function metcpt_mx_flag( $value ) {
    return ! in_array( strtolower( sanitize_text_field( (string) $value ) ), array( 'no', '0', 'false' ), true );
}
