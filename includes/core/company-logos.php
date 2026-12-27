<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Company names and logos for the modern tender and career views.
 *
 * Careers point at a company by ID (career_company_id). Tenders only hold the
 * issuer as free text (tender_issuer), so it is matched to a metcpt_company by
 * title, full name or short name. The match is exact, after the text is made
 * comparable (case, dots, spaces, "Sdn Bhd" and "Sendirian Berhad").
 *
 * All companies load once per request. There is no query per row.
 */

/**
 * Make a company name comparable.
 *
 * "Daya Bersih Sdn. Bhd." and "daya bersih" give the same result.
 *
 * @param string $name Company name.
 * @return string
 */
function metcpt_company_normalise( $name ) {
    $name = strtolower( html_entity_decode( wp_strip_all_tags( (string) $name ), ENT_QUOTES, 'UTF-8' ) );
    $name = str_replace( '.', '', $name );
    $name = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $name );
    $name = preg_replace( '/\b(sendirian berhad|sdn bhd)\b/u', ' ', $name );
    return trim( preg_replace( '/\s+/', ' ', $name ) );
}

/**
 * All companies, indexed by ID and by normalised name. Built once per request.
 *
 * @return array Keys by_id (id => array) and by_key (normalised name => id or 0 when ambiguous).
 */
function metcpt_company_index() {
    static $index = null;

    if ( null !== $index ) {
        return $index;
    }

    $index = array(
        'by_id'  => array(),
        'by_key' => array(),
    );

    $query = new WP_Query(
        array(
            'post_type'              => 'metcpt_company',
            'post_status'            => 'publish',
            'posts_per_page'         => -1,
            'orderby'                => 'ID',
            'order'                  => 'ASC',
            'no_found_rows'          => true,
            'ignore_sticky_posts'    => true,
            'update_post_meta_cache' => true,
            'update_post_term_cache' => false,
        )
    );

    // One query for every thumbnail.
    update_post_thumbnail_cache( $query );

    foreach ( $query->posts as $post ) {
        $id    = (int) $post->ID;
        $title = metcpt_mx_clean( get_the_title( $post ) );
        $short = metcpt_mx_clean( get_post_meta( $id, 'company_short_name', true ) );
        $full  = metcpt_mx_clean( get_post_meta( $id, 'company_full_name', true ) );

        $index['by_id'][ $id ] = array(
            'id'       => $id,
            'title'    => $title,
            'short'    => $short,
            'thumb_id' => (int) get_post_thumbnail_id( $id ),
        );

        foreach ( array( $title, $short, $full ) as $candidate ) {
            $key = metcpt_company_normalise( $candidate );
            if ( '' === $key ) {
                continue;
            }
            if ( ! isset( $index['by_key'][ $key ] ) ) {
                $index['by_key'][ $key ] = $id;
            } elseif ( $index['by_key'][ $key ] !== $id ) {
                $index['by_key'][ $key ] = 0; // Two companies share this name: do not guess.
            }
        }
    }

    return $index;
}

/**
 * Company record for a career (by ID) or null.
 *
 * @param int $company_id career_company_id.
 * @return array|null
 */
function metcpt_company_by_id( $company_id ) {
    $index = metcpt_company_index();
    $id    = (int) $company_id;
    return isset( $index['by_id'][ $id ] ) ? $index['by_id'][ $id ] : null;
}

/**
 * Company record for a tender issuer text, or null when there is no exact match.
 *
 * @param string $issuer tender_issuer.
 * @return array|null
 */
function metcpt_company_by_issuer( $issuer ) {
    $key = metcpt_company_normalise( $issuer );
    if ( '' === $key ) {
        return null;
    }

    $index = metcpt_company_index();
    if ( empty( $index['by_key'][ $key ] ) ) {
        return null;
    }

    return $index['by_id'][ $index['by_key'][ $key ] ];
}

/**
 * Logo markup for a company, or an empty string when it has no image.
 * The image sits in a 128 x 62 box (see the stylesheet), contained, not cropped.
 *
 * @param array|null $company Record from metcpt_company_by_id() or metcpt_company_by_issuer().
 * @param string     $name    Name for the alt text.
 * @return string
 */
function metcpt_company_logo_html( $company, $name ) {
    if ( empty( $company ) || empty( $company['thumb_id'] ) ) {
        return '';
    }

    $img = wp_get_attachment_image(
        $company['thumb_id'],
        'medium',
        false,
        array(
            'class'    => 'mx-logo-img',
            'alt'      => $name,
            'sizes'    => '128px',
            'loading'  => 'lazy',
            'decoding' => 'async',
        )
    );

    return $img ? '<span class="mx-logo">' . $img . '</span>' : '';
}
