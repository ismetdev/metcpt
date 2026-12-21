<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Modern events list: [events_list view="modern"].
 *
 * Called from metcpt_events_list_shortcode() when view="modern". The classic
 * view is not touched. Filtering runs in the browser (assets/js/events-modern.js).
 *
 * Output rules: the whole block is one string with no line breaks, so a
 * Text Editor widget cannot add stray p or br tags. Each event has exactly one
 * link to its post. The buttons are siblings of that link, never inside it.
 */

// ── Small helpers ───────────────────────────────────────────────────────────────

/**
 * Plain, single-line text: no tags, no line breaks, no double spaces.
 *
 * @param mixed $text Raw text.
 * @return string
 */
function metcpt_mev_clean( $text ) {
    return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $text ) ) );
}

/**
 * Read a yes/no shortcode attribute. Only "no", "0" and "false" mean no.
 *
 * @param mixed $value Raw attribute.
 * @return bool
 */
function metcpt_mev_flag( $value ) {
    return ! in_array( strtolower( sanitize_text_field( (string) $value ) ), array( 'no', '0', 'false' ), true );
}

/**
 * Lower-case text for the search index.
 *
 * @param string $text Text.
 * @return string
 */
function metcpt_mev_lower( $text ) {
    return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
}

/**
 * "1 event" or "N events".
 *
 * @param int $n Number.
 * @return string
 */
function metcpt_mev_count_label( $n ) {
    return 'Showing ' . ( 1 === $n ? '1 event' : $n . ' events' );
}

// ── Data ────────────────────────────────────────────────────────────────────────

/**
 * Run the one query and turn each post into a plain array.
 *
 * @param array $args Sanitised options: filter, category, posts_per_page.
 * @return array List of event arrays, each with a valid date.
 */
function metcpt_mev_get_events( $args ) {
    $today = wp_date( 'Y-m-d' );

    $meta_query = array(
        array(
            'key'     => 'metcpt_is_event',
            'compare' => 'EXISTS',
        ),
        array(
            'key'     => 'event_date',
            'compare' => 'EXISTS',
        ),
    );

    if ( 'upcoming' === $args['filter'] ) {
        $meta_query[] = array(
            'key'     => 'event_date',
            'value'   => $today,
            'compare' => '>=',
            'type'    => 'DATE',
        );
    } elseif ( 'past' === $args['filter'] ) {
        $meta_query[] = array(
            'key'     => 'event_date',
            'value'   => $today,
            'compare' => '<',
            'type'    => 'DATE',
        );
    }

    $query_args = array(
        'post_type'              => 'post',
        'post_status'            => 'publish',
        'posts_per_page'         => $args['posts_per_page'],
        'orderby'                => 'meta_value',
        'meta_key'               => 'event_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        'order'                  => 'ASC',
        'meta_query'             => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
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

    // One query for all thumbnails, so the loop below runs no extra queries.
    update_post_thumbnail_cache( $query );

    $events = array();

    foreach ( $query->posts as $post ) {
        $id   = (int) $post->ID;
        $date = (string) get_post_meta( $id, 'event_date', true );
        $time = metcpt_mev_clean( get_post_meta( $id, 'event_time', true ) );
        $dt   = metcpt_event_datetimes( $date, $time );

        if ( ! $dt ) {
            continue; // No usable date: cannot be placed in Upcoming or Past.
        }

        $title = metcpt_mev_clean( get_the_title( $post ) );
        $venue = metcpt_mev_clean( get_post_meta( $id, 'event_venue', true ) );

        $rsvp    = esc_url_raw( trim( (string) get_post_meta( $id, 'event_rsvp_url', true ) ), array( 'http', 'https' ) );
        $cal_url = esc_url_raw( trim( (string) get_post_meta( $id, 'event_cal_url', true ) ), array( 'http', 'https' ) );

        $events[] = array(
            'id'        => $id,
            'title'     => $title,
            'url'       => get_permalink( $post ),
            'date'      => $date,
            'year'      => substr( $date, 0, 4 ),
            'month_key' => substr( $date, 0, 7 ),
            'time'      => $time,
            'venue'     => $venue,
            'location'  => metcpt_mev_clean( get_post_meta( $id, 'event_location', true ) ),
            'organiser' => metcpt_mev_clean( get_post_meta( $id, 'event_organiser', true ) ),
            'rsvp'      => $rsvp,
            'cal_url'   => $cal_url,
            'capacity'  => (int) get_post_meta( $id, 'event_capacity', true ),
            'excerpt'   => wp_trim_words( metcpt_mev_clean( get_the_excerpt( $post ) ), 28, '...' ),
            'thumb_id'  => (int) get_post_thumbnail_id( $id ),
            'status'    => $date >= $today ? 'upcoming' : 'past',
            'dt'        => $dt,
            'search'    => metcpt_mev_lower( $title . ' ' . $venue ),
        );
    }

    return $events;
}

// ── Markup pieces ───────────────────────────────────────────────────────────────

/**
 * The image tag for an event, or an empty string when there is no thumbnail.
 *
 * @param array  $e     Event.
 * @param string $sizes Value for the sizes attribute.
 * @return string
 */
function metcpt_mev_image( $e, $sizes ) {
    if ( empty( $e['thumb_id'] ) ) {
        return '';
    }

    $img = wp_get_attachment_image(
        $e['thumb_id'],
        'medium_large',
        false,
        array(
            'class'    => 'mev-img',
            'alt'      => $e['title'],
            'sizes'    => $sizes,
            'loading'  => 'lazy',
            'decoding' => 'async',
        )
    );

    return $img ? $img : '';
}

/**
 * The "Add to calendar" disclosure with its three links.
 *
 * @param array $e Event.
 * @return string
 */
function metcpt_mev_calendar_menu( $e ) {
    $links = metcpt_event_calendar_links(
        array(
            'id'       => $e['id'],
            'title'    => $e['title'],
            'url'      => $e['url'],
            'venue'    => $e['venue'],
            'location' => $e['location'],
            'excerpt'  => $e['excerpt'],
            'cal_url'  => $e['cal_url'],
        ),
        $e['dt'],
        metcpt_event_ics_url( $e['id'] )
    );

    return '<details class="mev-cal">'
        . '<summary class="mev-btn mev-btn-ghost">Add to calendar</summary>'
        . '<div class="mev-menu">'
        . '<a href="' . esc_url( $links['google'] ) . '" target="_blank" rel="noopener noreferrer">Google Calendar</a>'
        . '<a href="' . esc_url( $links['outlook'] ) . '" target="_blank" rel="noopener noreferrer">Outlook</a>'
        . '<a href="' . esc_url( $links['ics'] ) . '" download>Download .ics</a>'
        . '</div>'
        . '</details>';
}

/**
 * Common data attributes for an item the script filters.
 *
 * @param array $e Event.
 * @return string
 */
function metcpt_mev_item_attrs( $e ) {
    return ' data-status="' . esc_attr( $e['status'] ) . '"'
        . ' data-year="' . esc_attr( $e['year'] ) . '"'
        . ' data-search="' . esc_attr( $e['search'] ) . '"';
}

/**
 * Date and time line, for example "Wed, 20 May 2026 · 7.30PM - 11.30PM".
 *
 * @param array $e Event.
 * @return string
 */
function metcpt_mev_when( $e ) {
    $label = wp_date( 'D, j M Y', $e['dt']['start']->getTimestamp() );
    $html  = '<p class="mev-when"><time datetime="' . esc_attr( $e['date'] ) . '">' . esc_html( $label ) . '</time>';
    if ( '' !== $e['time'] ) {
        $html .= '<span class="mev-time">' . esc_html( $e['time'] ) . '</span>';
    }
    return $html . '</p>';
}

/**
 * One upcoming event as a card.
 *
 * @param array $e    Event.
 * @param array $opts Keys show_excerpt, show_date.
 * @return string
 */
function metcpt_mev_card( $e, $opts ) {
    $html = '<article class="mev-item mev-card"' . metcpt_mev_item_attrs( $e ) . '>';

    $img = metcpt_mev_image( $e, '(max-width: 599px) 100vw, (max-width: 1023px) 50vw, 400px' );
    if ( '' !== $img ) {
        $html .= '<div class="mev-media">' . $img . '</div>';
    }

    $html .= '<div class="mev-body"><div class="mev-head">';

    if ( $opts['show_date'] ) {
        $html .= '<span class="mev-badge" aria-hidden="true">'
            . '<span class="mev-badge-m">' . esc_html( wp_date( 'M', $e['dt']['start']->getTimestamp() ) ) . '</span>'
            . '<span class="mev-badge-d">' . esc_html( wp_date( 'j', $e['dt']['start']->getTimestamp() ) ) . '</span>'
            . '</span>';
    }

    $html .= '<div class="mev-head-text">';
    if ( $opts['show_date'] ) {
        $html .= metcpt_mev_when( $e );
    }
    $html .= '<h3 class="mev-title"><a class="mev-link" href="' . esc_url( $e['url'] ) . '">' . esc_html( $e['title'] ) . '</a></h3>';
    $html .= '</div></div>';

    if ( '' !== $e['venue'] ) {
        $html .= '<p class="mev-venue">' . esc_html( $e['venue'] ) . '</p>';
    }
    if ( $opts['show_excerpt'] && '' !== $e['excerpt'] ) {
        $html .= '<p class="mev-excerpt">' . esc_html( $e['excerpt'] ) . '</p>';
    }

    $html .= '<div class="mev-actions">' . metcpt_mev_calendar_menu( $e );
    if ( '' !== $e['rsvp'] ) {
        $html .= '<a class="mev-btn mev-btn-solid" href="' . esc_url( $e['rsvp'] ) . '" target="_blank" rel="noopener noreferrer">Register</a>';
    }
    $html .= '</div></div></article>';

    return $html;
}

/**
 * One past event as a timeline row.
 *
 * @param array $e    Event.
 * @param array $opts Keys show_excerpt, show_date.
 * @return string
 */
function metcpt_mev_row( $e, $opts ) {
    $ts   = $e['dt']['start']->getTimestamp();
    $html = '<article class="mev-item mev-row"' . metcpt_mev_item_attrs( $e ) . '>';

    if ( $opts['show_date'] ) {
        $html .= '<div class="mev-row-date" aria-hidden="true">'
            . '<span class="mev-row-dow">' . esc_html( wp_date( 'D', $ts ) ) . '</span>'
            . '<span class="mev-row-day">' . esc_html( wp_date( 'j', $ts ) ) . '</span>'
            . '</div>';
    }

    $html .= '<div class="mev-row-body">';
    if ( $opts['show_date'] ) {
        $html .= metcpt_mev_when( $e );
    }
    $html .= '<h3 class="mev-title"><a class="mev-link" href="' . esc_url( $e['url'] ) . '">' . esc_html( $e['title'] ) . '</a></h3>';
    if ( '' !== $e['venue'] ) {
        $html .= '<p class="mev-venue">' . esc_html( $e['venue'] ) . '</p>';
    }
    if ( $opts['show_excerpt'] && '' !== $e['excerpt'] ) {
        $html .= '<p class="mev-excerpt">' . esc_html( $e['excerpt'] ) . '</p>';
    }
    $html .= '</div>';

    $img = metcpt_mev_image( $e, '120px' );
    if ( '' !== $img ) {
        $html .= '<div class="mev-row-thumb">' . $img . '</div>';
    }

    return $html . '</article>';
}

// ── Structured data ─────────────────────────────────────────────────────────────

/**
 * One JSON-LD script with an ItemList of Event objects. Printed once per page.
 *
 * @param array $events Event arrays.
 * @return string Script tag, or an empty string if already printed or no events.
 */
function metcpt_mev_jsonld( $events ) {
    static $printed = false;

    if ( $printed || empty( $events ) ) {
        return '';
    }
    $printed = true;

    $site     = metcpt_mev_clean( get_bloginfo( 'name' ) );
    $site_url = home_url( '/' );
    $items    = array();
    $position = 0;

    foreach ( $events as $e ) {
        $dt = $e['dt'];

        $event = array(
            '@type'               => 'Event',
            'name'                => $e['title'],
            'startDate'           => $dt['all_day'] ? $dt['start']->format( 'Y-m-d' ) : $dt['start']->format( 'c' ),
            'eventStatus'         => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'url'                 => $e['url'],
        );

        if ( $dt['end_known'] ) {
            $event['endDate'] = $dt['end']->format( 'c' );
        }

        $place_name = '' !== $e['venue'] ? $e['venue'] : $e['location'];
        if ( '' !== $place_name ) {
            $event['location'] = array(
                '@type'   => 'Place',
                'name'    => $place_name,
                'address' => '' !== $e['location'] ? $e['location'] : $place_name,
            );
        }

        $event['organizer'] = array(
            '@type' => 'Organization',
            'name'  => '' !== $e['organiser'] ? $e['organiser'] : $site,
            'url'   => $site_url,
        );

        if ( '' !== $e['excerpt'] ) {
            $event['description'] = $e['excerpt'];
        }

        if ( $e['thumb_id'] ) {
            $image = wp_get_attachment_image_url( $e['thumb_id'], 'large' );
            if ( $image ) {
                $event['image'] = array( $image );
            }
        }

        if ( $e['capacity'] > 0 ) {
            $event['maximumAttendeeCapacity'] = $e['capacity'];
        }

        $position++;
        $items[] = array(
            '@type'    => 'ListItem',
            'position' => $position,
            'item'     => $event,
        );
    }

    $data = array(
        '@context'        => 'https://schema.org',
        '@type'           => 'ItemList',
        'itemListElement' => $items,
    );

    // JSON_HEX_TAG keeps a "</script>" inside a title from ending the script block.
    $json = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );

    return $json ? '<script type="application/ld+json">' . $json . '</script>' : '';
}

// ── The shortcode view ──────────────────────────────────────────────────────────

/**
 * Render [events_list view="modern"].
 *
 * @param array $atts Attributes already merged with defaults by the shortcode.
 * @return string
 */
function metcpt_events_render_modern( $atts ) {
    static $instance = 0;
    $instance++;

    // Load the sheet and script only when this view is on the page.
    wp_enqueue_style(
        'metcpt-events-modern',
        METCPT_URL . 'assets/css/style-events-modern.css',
        array(),
        file_exists( METCPT_PATH . 'assets/css/style-events-modern.css' ) ? filemtime( METCPT_PATH . 'assets/css/style-events-modern.css' ) : METCPT_VERSION
    );
    wp_enqueue_script(
        'metcpt-events-modern',
        METCPT_URL . 'assets/js/events-modern.js',
        array(),
        file_exists( METCPT_PATH . 'assets/js/events-modern.js' ) ? filemtime( METCPT_PATH . 'assets/js/events-modern.js' ) : METCPT_VERSION,
        true
    );

    // ── Sanitise attributes ──────────────────────────────────────────────────
    $filter = strtolower( sanitize_text_field( $atts['filter'] ) );
    if ( ! in_array( $filter, array( 'upcoming', 'past' ), true ) ) {
        $filter = 'all';
    }

    $per_page = intval( $atts['posts_per_page'] );
    if ( 0 === $per_page || $per_page < -1 ) {
        $per_page = -1;
    }

    $default_tab = strtolower( sanitize_text_field( $atts['default_tab'] ) );
    if ( ! in_array( $default_tab, array( 'upcoming', 'past', 'all' ), true ) ) {
        $default_tab = '';
    }

    $opts = array(
        'show_excerpt' => metcpt_mev_flag( $atts['show_excerpt'] ),
        'show_date'    => metcpt_mev_flag( $atts['show_date'] ),
    );
    $show_search = metcpt_mev_flag( $atts['show_search'] );

    $events = metcpt_mev_get_events(
        array(
            'filter'         => $filter,
            'category'       => sanitize_text_field( $atts['category'] ),
            'posts_per_page' => $per_page,
        )
    );

    if ( empty( $events ) ) {
        return '<div class="mev-wrap"><p class="mev-empty">No events found.</p></div>';
    }

    // ── Sort and group ───────────────────────────────────────────────────────
    // Upcoming: soonest first. Past: newest first. The order attribute does not
    // apply here, because both lists have one natural order.
    $upcoming = array();
    $past     = array();
    $years    = array();
    foreach ( $events as $e ) {
        if ( 'upcoming' === $e['status'] ) {
            $upcoming[] = $e;
        } else {
            $past[] = $e;
        }
        $years[ $e['year'] ] = true;
    }

    usort(
        $upcoming,
        static function ( $a, $b ) {
            return $a['dt']['start'] <=> $b['dt']['start'];
        }
    );
    usort(
        $past,
        static function ( $a, $b ) {
            return $b['dt']['start'] <=> $a['dt']['start'];
        }
    );

    krsort( $years );

    // ── Starting tab ─────────────────────────────────────────────────────────
    $tab = $default_tab;
    if ( '' === $tab ) {
        $tab = ! empty( $upcoming ) ? 'upcoming' : 'past';
    }

    $counts = array(
        'upcoming' => count( $upcoming ),
        'past'     => count( $past ),
        'all'      => count( $events ),
    );

    // ── Build the markup as one string ───────────────────────────────────────
    $uid   = 'mev-' . $instance;
    $html  = '<div class="mev-wrap" id="' . esc_attr( $uid ) . '" data-mev data-tab="' . esc_attr( $tab ) . '">';

    // Toolbar.
    $html .= '<div class="mev-toolbar">';
    if ( $show_search ) {
        $html .= '<input class="mev-search" type="search" placeholder="Search by title or venue..." aria-label="Search events" autocomplete="off">';
    }

    $tab_labels = array(
        'upcoming' => 'Upcoming',
        'past'     => 'Past',
        'all'      => 'All',
    );
    $html .= '<div class="mev-tabs" role="tablist" aria-label="Show events">';
    foreach ( $tab_labels as $key => $label ) {
        $selected = $key === $tab;
        $html    .= '<button type="button" role="tab" class="mev-tab' . ( $selected ? ' is-active' : '' ) . '"'
            . ' id="' . esc_attr( $uid . '-tab-' . $key ) . '"'
            . ' data-tab="' . esc_attr( $key ) . '"'
            . ' aria-selected="' . ( $selected ? 'true' : 'false' ) . '"'
            . ' aria-controls="' . esc_attr( $uid . '-panel' ) . '">' . esc_html( $label ) . '</button>';
    }
    $html .= '</div>';

    $html .= '<select class="mev-year" aria-label="Filter by year"><option value="">All years</option>';
    foreach ( array_keys( $years ) as $year ) {
        $html .= '<option value="' . esc_attr( $year ) . '">' . esc_html( $year ) . '</option>';
    }
    $html .= '</select>';

    $html .= '<span class="mev-count" aria-live="polite">' . esc_html( metcpt_mev_count_label( $counts[ $tab ] ) ) . '</span>';
    $html .= '</div>';

    // Panel.
    $html .= '<div class="mev-panel" id="' . esc_attr( $uid . '-panel' ) . '" role="tabpanel" aria-labelledby="' . esc_attr( $uid . '-tab-' . $tab ) . '">';

    if ( empty( $upcoming ) ) {
        $html .= '<div class="mev-empty mev-empty-upcoming"' . ( 'upcoming' === $tab ? '' : ' hidden' ) . '>'
            . '<p>No upcoming events right now.</p>'
            . '<button type="button" class="mev-btn mev-btn-solid" data-goto="past">View past events</button>'
            . '</div>';
    }

    $html .= '<p class="mev-noresults" hidden>No events match your search.</p>';

    if ( ! empty( $upcoming ) ) {
        $show = 'upcoming' === $tab || 'all' === $tab;
        $html .= '<div class="mev-group" data-group="upcoming"' . ( $show ? '' : ' hidden' ) . '>'
            . '<p class="mev-group-title">Upcoming events</p><div class="mev-grid">';
        foreach ( $upcoming as $e ) {
            $html .= metcpt_mev_card( $e, $opts );
        }
        $html .= '</div></div>';
    }

    if ( ! empty( $past ) ) {
        $show = 'past' === $tab || 'all' === $tab;
        $html .= '<div class="mev-group" data-group="past"' . ( $show ? '' : ' hidden' ) . '>'
            . '<p class="mev-group-title">Past events</p>';

        $current_month = '';
        foreach ( $past as $e ) {
            if ( $e['month_key'] !== $current_month ) {
                if ( '' !== $current_month ) {
                    $html .= '</div>';
                }
                $current_month = $e['month_key'];
                $html .= '<div class="mev-month">'
                    . '<div class="mev-month-divider"><span class="mev-month-label">'
                    . esc_html( wp_date( 'F Y', $e['dt']['start']->getTimestamp() ) )
                    . '</span><span class="mev-month-line"></span></div>';
            }
            $html .= metcpt_mev_row( $e, $opts );
        }
        $html .= '</div></div>';
    }

    $html .= '</div>'; // Panel.

    $html .= metcpt_mev_jsonld( $events );

    $html .= '</div>';

    // Guard for Text Editor widgets: no line breaks anywhere in the output.
    return str_replace( array( "\r", "\n", "\t" ), '', $html );
}
