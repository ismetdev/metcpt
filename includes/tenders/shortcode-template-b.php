<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ── Template B: Full list renderer ────────────────────────────────────────────
if ( ! function_exists( 'metcpt_tenders_render_template_b_list' ) ) {
    function metcpt_tenders_render_template_b_list( $atts ) {

        $today  = wp_date( 'Y-m-d' );
        $filter = sanitize_text_field( $atts['filter'] );

        // ── Meta query ────────────────────────────────────────────────────────
        $meta_query = array(
            'relation' => 'AND',
            array(
                'key'     => 'tender_close_date',
                'compare' => 'EXISTS',
            ),
        );

        if ( $filter === 'open' ) {
            $meta_query[] = array(
                'key'     => 'tender_close_date',
                'value'   => $today,
                'compare' => '>=',
                'type'    => 'DATE',
            );
        } elseif ( $filter === 'closed' ) {
            $meta_query[] = array(
                'key'     => 'tender_close_date',
                'value'   => $today,
                'compare' => '<',
                'type'    => 'DATE',
            );
        }

        // ── Always query metcpt_tender CPT ───────────────────────────────────────
        $query_args = array(
            'post_type'      => 'metcpt_tender',
            'post_status'    => 'publish',
            'posts_per_page' => intval( $atts['posts_per_page'] ),
            'orderby'        => 'meta_value',
            'meta_key'       => 'tender_close_date',
            'order'          => sanitize_text_field( $atts['order'] ),
            'meta_query'     => $meta_query,
        );

        // ── Optional category filter ──────────────────────────────────────────
        if ( ! empty( $atts['category'] ) ) {
            $term = get_term_by(
                'slug',
                sanitize_text_field( $atts['category'] ),
                'category'
            );
            if ( $term && ! is_wp_error( $term ) ) {
                $query_args['tax_query'] = array(
                    array(
                        'taxonomy'         => 'category',
                        'field'            => 'term_id',
                        'terms'            => $term->term_id,
                        'include_children' => true,
                    ),
                );
            }
        }

        $query   = new WP_Query( $query_args );
        $tenders = array();

        if ( $query->have_posts() ) :
            while ( $query->have_posts() ) :
                $query->the_post();
                $post_id    = get_the_ID();
                $close_date = get_post_meta( $post_id, 'tender_close_date', true );
                $tenders[]  = array(
                    'id'        => $post_id,
                    'title'     => get_the_title(),
                    'permalink' => get_permalink(),
                    'ref'       => get_post_meta( $post_id, 'tender_ref',          true ),
                    'doc_url'   => get_post_meta( $post_id, 'tender_document_url', true ),
                    'close_date'=> $close_date,
                    'close_fmt' => metcpt_format_tender_date( $close_date ),
                    'status'    => metcpt_get_tender_status( $close_date, get_post_meta( $post_id, 'tender_close_time', true ) ),
                );
            endwhile;
            wp_reset_postdata();
        endif;

        // ── Pull settings ─────────────────────────────────────────────────────
        $label           = ! empty( $atts['label'] )           ? $atts['label']           : get_option( 'metcpt_tenders_b_label',           'Tender Opportunities' );
        $headline        = ! empty( $atts['headline'] )        ? $atts['headline']        : get_option( 'metcpt_tenders_b_headline',        'Open procurement' );
        $headline_italic = ! empty( $atts['headline_italic'] ) ? $atts['headline_italic'] : get_option( 'metcpt_tenders_b_headline_italic', 'across the group.' );
        $all_text        = ! empty( $atts['view_all_text'] )   ? $atts['view_all_text']   : get_option( 'metcpt_tenders_b_all_text',        'All tenders' );
        $view_all_text   = get_option( 'metcpt_tenders_b_view_all_text', 'View all' );
        $view_all_url    = get_option( 'metcpt_tenders_page_url', home_url( '/tenders' ) );

        $uid = 'tdb-' . uniqid();

        ob_start();
        ?>

        <div class="mcpt-tb-wrap" id="<?php echo esc_attr( $uid ); ?>">

            <div class="mcpt-tb-header">
                <div class="mcpt-tb-header-left">
                    <?php if ( ! empty( $label ) ) : ?>
                        <div class="mcpt-tb-label">
                            <span class="mcpt-tb-label-dash">&mdash;</span>
                            <?php echo esc_html( $label ); ?>
                        </div>
                    <?php endif; ?>
                    <h2 class="mcpt-tb-headline">
                        <?php echo esc_html( $headline ); ?>
                        <?php if ( ! empty( $headline_italic ) ) : ?>
                            <em><?php echo esc_html( $headline_italic ); ?></em>
                        <?php endif; ?>
                    </h2>
                </div>
                <a class="mcpt-tb-all-link"
                   href="<?php echo esc_url( $view_all_url ); ?>">
                    <?php echo esc_html( $all_text ); ?> &nbsp;&rarr;
                </a>
            </div>

            <div class="mcpt-tb-panel">

                <div class="mcpt-tb-tabs">
                    <button class="mcpt-tb-tab active" data-tab="open">
                        <span class="mcpt-tb-tab-dot mcpt-tb-dot-green"></span>
                        Open Tenders
                    </button>
                    <button class="mcpt-tb-tab" data-tab="closed">
                        <span class="mcpt-tb-tab-dot mcpt-tb-dot-gray"></span>
                        Closed
                    </button>
                    <a class="mcpt-tb-tab-viewall"
                       href="<?php echo esc_url( $view_all_url ); ?>">
                        <?php echo esc_html( $view_all_text ); ?> &rarr;
                    </a>
                </div>

                <div class="mcpt-tb-list" data-panel="open">
                    <?php
                    $open_tenders = array_filter( $tenders, function( $t ) {
                        return $t['status'] === 'open' || $t['status'] === 'soon';
                    } );
                    ?>
                    <?php if ( empty( $open_tenders ) ) : ?>
                        <div class="mcpt-tb-empty">No open tenders at this time.</div>
                    <?php else : ?>
                        <?php foreach ( $open_tenders as $t ) : ?>
                            <div class="mcpt-tb-row">
                                <span class="mcpt-tb-ref">
                                    <?php echo esc_html( $t['ref'] ? $t['ref'] : '—' ); ?>
                                </span>
                                <a class="mcpt-tb-title"
                                   href="<?php echo esc_url( $t['permalink'] ); ?>">
                                    <?php echo esc_html( $t['title'] ); ?>
                                </a>
                                <?php if ( $t['status'] === 'soon' ) : ?>
                                    <span class="mcpt-tb-badge mcpt-tb-badge-soon">Closing Soon</span>
                                <?php else : ?>
                                    <span class="mcpt-tb-badge mcpt-tb-badge-open">Open</span>
                                <?php endif; ?>
                                <span class="mcpt-tb-date">
                                    Closes <?php echo esc_html( $t['close_fmt'] ); ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="mcpt-tb-list" data-panel="closed" style="display:none;">
                    <?php
                    $closed_tenders = array_filter( $tenders, function( $t ) {
                        return $t['status'] === 'closed';
                    } );
                    ?>
                    <?php if ( empty( $closed_tenders ) ) : ?>
                        <div class="mcpt-tb-empty">No closed tenders found.</div>
                    <?php else : ?>
                        <?php foreach ( $closed_tenders as $t ) : ?>
                            <div class="mcpt-tb-row">
                                <span class="mcpt-tb-ref">
                                    <?php echo esc_html( $t['ref'] ? $t['ref'] : '—' ); ?>
                                </span>
                                <a class="mcpt-tb-title"
                                   href="<?php echo esc_url( $t['permalink'] ); ?>">
                                    <?php echo esc_html( $t['title'] ); ?>
                                </a>
                                <span class="mcpt-tb-badge mcpt-tb-badge-closed">Closed</span>
                                <span class="mcpt-tb-date">
                                    Closed <?php echo esc_html( $t['close_fmt'] ); ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

            </div>

        </div>

        <script>
        (function() {
            var wrap = document.getElementById('<?php echo esc_js( $uid ); ?>');
            var tabs = wrap.querySelectorAll('.mcpt-tb-tab');
            var panels = wrap.querySelectorAll('.mcpt-tb-list');

            tabs.forEach(function(tab) {
                tab.addEventListener('click', function() {
                    var target = tab.getAttribute('data-tab');
                    tabs.forEach(function(t) { t.classList.remove('active'); });
                    tab.classList.add('active');
                    panels.forEach(function(panel) {
                        panel.style.display =
                            panel.getAttribute('data-panel') === target ? 'block' : 'none';
                    });
                });
            });
        })();
        </script>

        <?php
        return ob_get_clean();
    }
}


// ── Template B: Preview strip renderer ───────────────────────────────────────
if ( ! function_exists( 'metcpt_tenders_render_template_b_preview' ) ) {
    function metcpt_tenders_render_template_b_preview( $atts ) {

        $today = wp_date( 'Y-m-d' );

        // ── Always query metcpt_tender CPT ───────────────────────────────────────
        $query_args = array(
            'post_type'      => 'metcpt_tender',
            'post_status'    => 'publish',
            'posts_per_page' => intval( $atts['posts_per_page'] ),
            'orderby'        => 'meta_value',
            'meta_key'       => 'tender_close_date',
            'order'          => 'ASC',
            'meta_query'     => array(
                array(
                    'key'     => 'tender_close_date',
                    'value'   => $today,
                    'compare' => '>=',
                    'type'    => 'DATE',
                ),
            ),
        );

        $query           = new WP_Query( $query_args );
        $label           = get_option( 'metcpt_tenders_b_label',           'Tender Opportunities' );
        $headline        = get_option( 'metcpt_tenders_b_headline',        'Open procurement' );
        $headline_italic = get_option( 'metcpt_tenders_b_headline_italic', 'across the group.' );
        $all_text        = get_option( 'metcpt_tenders_b_all_text',        'All tenders' );
        $view_all_text   = get_option( 'metcpt_tenders_b_view_all_text',   'View all' );
        $view_all_url    = get_option( 'metcpt_tenders_page_url',          home_url( '/tenders' ) );
        $total           = $query->post_count;
        $uid             = 'tbp-' . uniqid();

        ob_start();
        ?>

        <div class="mcpt-tb-wrap" id="<?php echo esc_attr( $uid ); ?>">

            <div class="mcpt-tb-header">
                <div class="mcpt-tb-header-left">
                    <?php if ( ! empty( $label ) ) : ?>
                        <div class="mcpt-tb-label">
                            <span class="mcpt-tb-label-dash">&mdash;</span>
                            <?php echo esc_html( $label ); ?>
                        </div>
                    <?php endif; ?>
                    <h2 class="mcpt-tb-headline">
                        <?php echo esc_html( $headline ); ?>
                        <?php if ( ! empty( $headline_italic ) ) : ?>
                            <em><?php echo esc_html( $headline_italic ); ?></em>
                        <?php endif; ?>
                    </h2>
                </div>
                <a class="mcpt-tb-all-link"
                   href="<?php echo esc_url( $view_all_url ); ?>">
                    <?php echo esc_html( $all_text ); ?> &nbsp;&rarr;
                </a>
            </div>

            <div class="mcpt-tb-panel">
                <div class="mcpt-tb-tabs mcpt-tb-tabs-preview">
                    <div class="mcpt-tb-tab active mcpt-tb-tab-static">
                        <span class="mcpt-tb-tab-dot mcpt-tb-dot-green"></span>
                        Open Tenders
                        <?php if ( $total > 0 ) : ?>
                            <span class="mcpt-tb-tab-count">
                                <?php echo esc_html( $total ); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <a class="mcpt-tb-tab-viewall"
                       href="<?php echo esc_url( $view_all_url ); ?>">
                        <?php echo esc_html( $view_all_text ); ?> &rarr;
                    </a>
                </div>

                <div class="mcpt-tb-list">
                    <?php if ( $query->have_posts() ) : ?>
                        <?php while ( $query->have_posts() ) : $query->the_post(); ?>
                            <?php
                            $post_id    = get_the_ID();
                            $close_date = get_post_meta( $post_id, 'tender_close_date', true );
                            $ref        = get_post_meta( $post_id, 'tender_ref',        true );
                            $status     = metcpt_get_tender_status( $close_date, get_post_meta( $post_id, 'tender_close_time', true ) );
                            $close_fmt  = metcpt_format_tender_date( $close_date );
                            ?>
                            <div class="mcpt-tb-row">
                                <span class="mcpt-tb-ref">
                                    <?php echo esc_html( $ref ? $ref : '—' ); ?>
                                </span>
                                <a class="mcpt-tb-title"
                                   href="<?php echo esc_url( get_permalink() ); ?>">
                                    <?php echo esc_html( get_the_title() ); ?>
                                </a>
                                <?php if ( $status === 'soon' ) : ?>
                                    <span class="mcpt-tb-badge mcpt-tb-badge-soon">Closing Soon</span>
                                <?php else : ?>
                                    <span class="mcpt-tb-badge mcpt-tb-badge-open">Open</span>
                                <?php endif; ?>
                                <span class="mcpt-tb-date">
                                    Closes <?php echo esc_html( $close_fmt ); ?>
                                </span>
                            </div>
                        <?php endwhile; ?>
                        <?php wp_reset_postdata(); ?>
                    <?php else : ?>
                        <div class="mcpt-tb-empty">No open tenders at this time.</div>
                    <?php endif; ?>

                    <div class="mcpt-tb-footer-row">
                        <a class="mcpt-tb-footer-link"
                           href="<?php echo esc_url( $view_all_url ); ?>">
                            View all tender opportunities &rarr;
                        </a>
                    </div>
                </div>
            </div>

        </div>

        <?php
        return ob_get_clean();
    }
}