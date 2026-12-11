<?php
/**
 * Rookie Business theme functions.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'after_setup_theme', function () {
	add_theme_support( 'woocommerce' );
	add_theme_support( 'wc-product-gallery-zoom' );
	add_theme_support( 'wc-product-gallery-lightbox' );
	add_theme_support( 'wc-product-gallery-slider' );
	add_theme_support( 'editor-styles' );
	add_editor_style( 'style.css' );
} );

add_action( 'wp_enqueue_scripts', function () {
	$ver = wp_get_theme()->get( 'Version' );
	wp_enqueue_style( 'rookie-business', get_stylesheet_uri(), array(), $ver );
	wp_enqueue_script( 'rookie-business', get_theme_file_uri( 'assets/js/rookie.js' ), array(), $ver, array( 'in_footer' => true, 'strategy' => 'defer' ) );
} );

/**
 * Block templates reference theme images as {{img}}/card-1.svg and shop
 * links as {{shop}}. Both are swapped for real URLs when the block renders.
 */
add_filter( 'render_block', function ( $content ) {
	if ( false === strpos( $content, '{{' ) ) {
		return $content;
	}
	$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
	$cart = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' );
	$content = strtr( $content, array(
		'{{img}}'  => esc_url( get_theme_file_uri( 'assets/img' ) ),
		'{{shop}}' => esc_url( $shop ),
		'{{cart}}' => esc_url( $cart ),
		'{{home}}' => esc_url( home_url( '/' ) ),
	) );

	// Carousel with the 10 newest cards.
	if ( false !== strpos( $content, '{{minprice}}' ) ) {
		$content = str_replace( '{{minprice}}', function_exists( 'rk_seo_min_price' ) ? esc_html( rk_seo_euro( rk_seo_min_price() ) ) : '2 €', $content );
	}
	if ( false !== strpos( $content, '{{bioimg}}' ) ) {
		$bio = get_stylesheet_directory() . '/assets/img/marcel.webp';
		$content = str_replace( '{{bioimg}}', file_exists( $bio ) ? '<img src="' . esc_url( get_stylesheet_directory_uri() . '/assets/img/marcel.webp?v=' . filemtime( $bio ) ) . '" alt="Marcel von Rookie Business" width="88" height="88" loading="lazy">' : '<b>MW</b>', $content );
	}
	if ( false !== strpos( $content, '{{latest}}' ) ) {
		$content = str_replace( '{{latest}}', rk_latest_grid( 20 ), $content );
	}

	// Newsletter form from the Rookie Business Newsletter plugin.
	if ( false !== strpos( $content, '{{newsletter}}' ) ) {
		$content = str_replace( '{{newsletter}}', shortcode_exists( 'rookie_newsletter' ) ? do_shortcode( '[rookie_newsletter]' ) : '', $content );
	}

	// Cache busting: theme images get the theme version appended.
	$ver     = rawurlencode( wp_get_theme()->get( 'Version' ) );
	$img     = preg_quote( esc_url( get_theme_file_uri( 'assets/img' ) ), '#' );
	$content = preg_replace( '#(' . $img . '/[^"\'\s?]+\.(?:webp|png|jpg|svg))#', '$1?v=' . $ver, $content );

	// {{cat:slug}} links to a product category, falling back to the shop page.
	return preg_replace_callback( '/\{\{cat:([a-z0-9\-]+)\}\}/', function ( $m ) use ( $shop ) {
		$link = taxonomy_exists( 'product_cat' ) ? get_term_link( $m[1], 'product_cat' ) : '';
		return esc_url( ( $link && ! is_wp_error( $link ) ) ? $link : $shop );
	}, $content );
} );

/** Pattern category for the shop sections. */
add_action( 'init', function () {
	register_block_pattern_category( 'rookie', array( 'label' => 'Rookie Business' ) );
} );

/** 30 products per shop and category page (5 columns x 6 rows). */
add_filter( 'loop_shop_per_page', function () {
	return 30;
}, 20 );
add_action( 'pre_get_posts', function ( $q ) {
	if ( ! is_admin() && $q->is_main_query() && ( $q->is_post_type_archive( 'product' ) || $q->is_tax( array( 'product_cat', 'product_tag' ) ) ) ) {
		$q->set( 'posts_per_page', 30 );
	}
} );

/** Show whole cards in product grids instead of square crops. */
add_filter( 'single_product_archive_thumbnail_size', function () {
	return 'woocommerce_single';
} );
add_filter( 'woocommerce_get_image_size_gallery_thumbnail', function ( $size ) {
	$size['crop'] = 0;
	$size['height'] = 0;
	return $size;
} );

/**
 * Product page: show the full description right under the add to cart
 * button and drop the separate "Beschreibung" tab.
 */
add_filter( 'render_block_woocommerce/add-to-cart-form', function ( $content ) {
	if ( ! is_product() ) {
		return $content;
	}
	$product = wc_get_product( get_the_ID() );
	if ( ! $product || '' === trim( $product->get_description() ) ) {
		return $content;
	}
	$desc = apply_filters( 'the_content', $product->get_description() );
	return $content . '<div class="rk-product-desc"><p class="rk-label">Beschreibung</p>' . $desc . '</div>';
} );
add_filter( 'woocommerce_product_tabs', function ( $tabs ) {
	unset( $tabs['description'] );
	return $tabs;
}, 98 );

/* Eine Karte im rk-ng Raster (Frisch gezogen, Empfehlungen). */
function rk_ng_item( $p, $n = 99, $eager = 10 ) {
	$set    = trim( (string) $p->get_attribute( 'Set' ) );
	$nr     = trim( (string) $p->get_attribute( 'Kartennummer' ) );
	$var    = trim( (string) $p->get_attribute( 'Variante' ) );
	$player = trim( (string) $p->get_attribute( 'Spieler' ) );
	$team   = trim( (string) $p->get_attribute( 'Team' ) );
	$name   = $p->get_name();
	if ( '' === $player ) {
		$player = trim( preg_replace( '/\s+#.*$/', '', $name ) );
	}
	$line = $set;
	if ( '' !== $var && 'base' !== strtolower( $var ) ) {
		$line .= ( $line ? ' · ' : '' ) . $var;
	}
	if ( '' !== $nr ) {
		$line .= ( $line ? ' ' : '' ) . '#' . ltrim( $nr, '#' );
	}
	if ( '' === $line ) {
		$line = $name;
	}
	$rc     = ( false !== stripos( $name, 'Rookie' ) ) ? '<i class="rk-ng__rc">RC</i>' : '';
	$img_id = $p->get_image_id();
	$img    = $img_id ? wp_get_attachment_image( $img_id, 'medium', false, array( 'loading' => ( $n <= $eager ? 'eager' : 'lazy' ), 'alt' => $name, 'sizes' => '(max-width: 640px) 45vw, 220px' ) ) : wc_placeholder_img( 'woocommerce_single' );
	return '<li class="rk-ng__item"><a href="' . esc_url( $p->get_permalink() ) . '" title="' . esc_attr( $name ) . '">'
		. '<span class="rk-ng__img">' . $img . '</span>'
		. '<span class="rk-ng__set">' . esc_html( $line ) . '</span>'
		. '<span class="rk-ng__name">' . esc_html( $player ) . $rc . ( $team ? '<small>' . esc_html( $team ) . '</small>' : '' ) . '</span>'
		. '<span class="rk-ng__price">' . wp_kses_post( $p->get_price_html() ) . '</span>'
		. '</a></li>';
}

/** Auto scrolling carousel with the newest products. */
/* Frisch gezogen als Raster wie "Recently Added": Set Zeile, Spieler, Preis (27.11.2026) */
function rk_latest_grid( $limit = 20 ) {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return '';
	}
	$products = array_values( array_filter( array_map( 'wc_get_product', rk_frisch_ids( $limit ) ) ) );
	if ( ! $products ) {
		return '<p class="rk-section__lead">Neue Karten sind gleich da.</p>';
	}
	$chips = '';
	foreach ( array( 'nfl' => 'NFL', 'nba' => 'NBA', 'mlb' => 'MLB', 'fussball' => 'Fußball', 'tcg' => 'TCG' ) as $slug => $label ) {
		$t = get_term_by( 'slug', $slug, 'product_cat' );
		if ( $t && ! is_wp_error( $t ) ) {
			$link = get_term_link( $t );
			if ( ! is_wp_error( $link ) ) {
				$chips .= '<a class="rk-ng__chip" href="' . esc_url( add_query_arg( 'orderby', 'date', $link ) ) . '">' . esc_html( $label ) . '</a>';
			}
		}
	}
	$items = '';
	$n     = 0;
	foreach ( $products as $p ) {
		$n++;
		$items .= rk_ng_item( $p, $n );
	}
	return '<div class="rk-ng">' . ( $chips ? '<nav class="rk-ng__chips" aria-label="Neu nach Kategorie">' . $chips . '</nav>' : '' ) . '<ul class="rk-ng__grid">' . $items . '</ul></div>';
}

function rk_latest_carousel( $limit = 10 ) {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return '';
	}
	$products = array_values( array_filter( array_map( 'wc_get_product', rk_frisch_ids( $limit ) ) ) );
	if ( ! $products ) {
		return '<p class="rk-section__lead">Neue Karten sind gleich da.</p>';
	}
	$items = '';
	foreach ( $products as $p ) {
		$img_id = $p->get_image_id();
		$img    = $img_id ? wp_get_attachment_image( $img_id, 'woocommerce_single', false, array( 'loading' => 'eager', 'alt' => $p->get_name(), 'sizes' => '220px' ) ) : wc_placeholder_img( 'woocommerce_single' );
		$items .= '<li class="rk-car__item"><a href="' . esc_url( $p->get_permalink() ) . '">'
			. '<span class="rk-car__img">' . $img . '</span>'
			. '<span class="rk-car__name">' . esc_html( $p->get_name() ) . '</span>'
			. '<span class="rk-car__price">' . wp_kses_post( $p->get_price_html() ) . '</span>'
			. '</a></li>';
	}
	// Repeat the set so the loop is seamless even with few cards.
	$reps  = max( 2, (int) ceil( 12 / count( $products ) ) * 2 );
	$track = '';
	for ( $i = 0; $i < $reps; $i++ ) {
		$track .= $i ? str_replace( '<li class="rk-car__item">', '<li class="rk-car__item" aria-hidden="true">', $items ) : $items;
	}
	$secs = max( 30, count( $products ) * $reps * 3 );
	return '<div class="rk-car" style="--rk-car-dur:' . (int) $secs . 's"><ul class="rk-car__track">' . $track . '</ul></div>';
}

/* ------------------------------------------------------------------
 * Filter dropdowns on shop and category pages:
 * Mannschaft, Position, Kartenart, Serie (global product attributes).
 * Uses WooCommerce's own filter_{attribute} query parameters.
 * ------------------------------------------------------------------ */
function rk_filter_taxonomies() {
	return array(
		'pa_team'      => 'Mannschaft',
		'pa_position'  => 'Position',
		'pa_kartenart' => 'Kartenart',
		'pa_serie'     => 'Serie',
	);
}

function rk_filter_options() {
	$term     = is_product_taxonomy() ? get_queried_object() : null;
	$cache_id = 'rk_filters_' . ( $term ? $term->term_id : 'shop' ) . '_' . (int) get_option( 'rk_filters_ver', 1 );
	$cached   = get_transient( $cache_id );
	if ( false !== $cached ) {
		return $cached;
	}
	$args = array(
		'post_type'      => 'product',
		'post_status'    => 'publish',
		'fields'         => 'ids',
		'posts_per_page' => -1,
		'no_found_rows'  => true,
	);
	if ( $term ) {
		$args['tax_query'] = array( array( 'taxonomy' => $term->taxonomy, 'field' => 'term_id', 'terms' => $term->term_id ) );
	}
	$ids = get_posts( $args );
	$out = array();
	foreach ( rk_filter_taxonomies() as $tax => $label ) {
		if ( ! taxonomy_exists( $tax ) || ! $ids ) {
			continue;
		}
		$terms = wp_get_object_terms( $ids, $tax, array( 'orderby' => 'name', 'order' => 'ASC' ) );
		if ( is_wp_error( $terms ) || count( $terms ) < 1 ) {
			continue;
		}
		$opts = array();
		foreach ( $terms as $t ) {
			$opts[ $t->slug ] = $t->name;
		}
		$out[ $tax ] = array( 'label' => $label, 'options' => $opts );
	}
	set_transient( $cache_id, $out, DAY_IN_SECONDS );
	return $out;
}

/** Refresh the filter options whenever a product changes. */
add_action( 'save_post_product', function () {
	update_option( 'rk_filters_ver', (int) get_option( 'rk_filters_ver', 1 ) + 1, false );
} );

function rk_filter_form() {
	$filters = rk_filter_options();
	if ( ! $filters ) {
		return '';
	}
	$html   = '<form class="rk-filters alignwide" method="get" action="">';
	$active = false;
	/* Sportart (11.12.2026): springt in die passende Kategorie */
	$sports = array( 'nfl' => 'Football (NFL)', 'nba' => 'Basketball (NBA)', 'mlb' => 'Baseball (MLB)', 'fussball' => 'Fußball', 'pokemon' => 'Pokémon' );
	$cur_s  = '';
	if ( is_product_taxonomy() ) {
		$qo = get_queried_object();
		if ( $qo && ! empty( $qo->slug ) && isset( $sports[ $qo->slug ] ) ) {
			$cur_s = $qo->slug;
		}
	}
	$shop_u = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' );
	$html  .= '<label class="rk-filters__field"><span class="rk-filters__label screen-reader-text">Sportart</span><select data-rk-nav="1" aria-label="Sportart"' . ( '' !== $cur_s ? ' class="is-set"' : '' ) . '><option value="' . esc_url( $shop_u ) . '">Sportart: Alle</option>';
	foreach ( $sports as $slug => $name ) {
		$t = get_term_by( 'slug', $slug, 'product_cat' );
		if ( ! $t || ! $t->count ) {
			continue;
		}
		$link = get_term_link( $t );
		if ( is_wp_error( $link ) ) {
			continue;
		}
		$html .= '<option value="' . esc_url( $link ) . '"' . selected( $cur_s, $slug, false ) . '>' . esc_html( $name ) . '</option>';
	}
	$html .= '</select></label>';
	foreach ( $filters as $tax => $f ) {
		$param   = 'filter_' . substr( $tax, 3 );
		$current = isset( $_GET[ $param ] ) ? sanitize_title( wp_unslash( $_GET[ $param ] ) ) : '';
		$active  = $active || '' !== $current;
		$html   .= '<label class="rk-filters__field"><span class="rk-filters__label screen-reader-text">' . esc_html( $f['label'] ) . '</span><select name="' . esc_attr( $param ) . '" aria-label="' . esc_attr( $f['label'] ) . '"' . ( '' !== $current ? ' class="is-set"' : '' ) . '>';
		$html   .= '<option value="">' . esc_html( $f['label'] ) . ': Alle</option>';
		foreach ( $f['options'] as $slug => $name ) {
			$html .= '<option value="' . esc_attr( $slug ) . '"' . selected( $current, $slug, false ) . '>' . esc_html( $name ) . '</option>';
		}
		$html .= '</select></label>';
	}
	if ( isset( $_GET['orderby'] ) ) {
		$html .= '<input type="hidden" name="orderby" value="' . esc_attr( sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) ) . '">';
	}
	$active = $active || ! empty( $_GET['rk_spieler'] ) || ! empty( $_GET['rk_parallel'] ); // phpcs:ignore
	if ( $active ) {
		$reset = remove_query_arg( array_merge( array( 'paged', 'rk_spieler', 'rk_parallel' ), array_map( function ( $t ) { return 'filter_' . substr( $t, 3 ); }, array_keys( rk_filter_taxonomies() ) ) ) );
		$reset = preg_replace( '#/page/\d+/?#', '/', $reset );
		$html .= '<a class="rk-filters__reset rk-link-arrow" href="' . esc_url( $reset ) . '">Filter zurücksetzen</a>';
	}
	$html .= rk_filter_extra_fields();
	$html .= '<noscript><button type="submit">Filtern</button></noscript></form>';
	$html .= '<script>(function(f){if(!f)return;f.setAttribute("data-rk-on","1");var rkGo=function(){document.documentElement.classList.add("rk-loading");};f.querySelectorAll("select[data-rk-nav]").forEach(function(s){s.addEventListener("change",function(){rkGo();location.href=s.value;});});f.addEventListener("submit",rkGo);f.querySelectorAll("select:not([data-rk-nav])").forEach(function(s){s.addEventListener("change",function(){f.querySelectorAll("select:not([data-rk-nav])").forEach(function(x){x.disabled=!x.value;});var a=f.getAttribute("action")||location.pathname;f.setAttribute("action",location.pathname.replace(/\/page\/\d+\/?$/,"/"));f.submit();});});})(document.querySelector("form.rk-filters:not([data-rk-on])"));</script>';
	return $html;
}

add_filter( 'render_block_woocommerce/product-collection', function ( $content, $block ) {
	if ( is_admin() || ! ( is_shop() || is_product_taxonomy() ) ) {
		return $content;
	}
	if ( empty( $block['attrs']['query']['inherit'] ) ) {
		return $content;
	}
	return rk_filter_form() . $content;
}, 10, 2 );

/**
 * Frisch gezogen: neue Karten der letzten 24 Stunden zuerst, der Rest kommt aus der
 * täglichen Rotation (3 Karten pro Kategorie, läuft Tag für Tag durch das ganze Inventar).
 */
/* Neue Karten sofort in "Frisch gezogen": Tages Cache bei neuen Produkten leeren (27.11.2026) */
function rk_frisch_flush() {
	$day = (int) floor( current_time( 'timestamp' ) / DAY_IN_SECONDS );
	foreach ( array( 10, 15, 20, 24, 30 ) as $l ) {
		delete_transient( 'rk_frisch_' . $day . '_' . $l );
	}
}
add_action( 'woocommerce_new_product', 'rk_frisch_flush' );
add_action( 'rest_api_init', function () {
	register_rest_route( 'rookie/v1', '/frisch-flush', array(
		'methods'             => 'POST',
		'permission_callback' => function () {
			return current_user_can( 'manage_woocommerce' );
		},
		'callback'            => function () {
			rk_frisch_flush();
			return array( 'ok' => true );
		},
	) );
} );

function rk_frisch_ids( $limit = 15 ) {
	$day = (int) floor( current_time( 'timestamp' ) / DAY_IN_SECONDS );
	$key = 'rk_frisch_' . $day . '_' . $limit;
	$ids = get_transient( $key );
	if ( is_array( $ids ) && $ids ) {
		return $ids;
	}
	$base = array(
		'status'       => 'publish',
		'visibility'   => 'catalog',
		'stock_status' => 'instock',
		'return'       => 'ids',
	);
	// Pokémon Mega Sale Karten bleiben draußen, die haben ihren eigenen Banner (27.11.2026).
	$no_sale = function ( $list ) {
		return array_values( array_filter( array_map( 'intval', (array) $list ), function ( $id ) {
			return ! has_term( 'pokemon-mega-sale', 'product_cat', $id );
		} ) );
	};
	// 1. Neu in den letzten 24 Stunden.
	$ids = array_slice( $no_sale( wc_get_products( $base + array(
		'limit'        => $limit + 300,
		'orderby'      => 'date',
		'order'        => 'DESC',
		'date_created' => '>' . ( time() - DAY_IN_SECONDS ),
	) ) ), 0, $limit );
	// 2. Rotation: pro Kategorie 3 Karten, jeden Tag die nächsten 3.
	$rot = array();
	foreach ( array( 'nfl', 'nba', 'mlb', 'fussball', 'tcg' ) as $cat ) {
		$all = wc_get_products( $base + array(
			'limit'    => -1,
			'category' => array( $cat ),
			'orderby'  => 'ID',
			'order'    => 'ASC',
		) );
		$all = $no_sale( $all );
		$n   = count( $all );
		if ( ! $n ) {
			continue;
		}
		$start = ( $day * 3 ) % $n;
		for ( $k = 0; $k < min( 3, $n ); $k++ ) {
			$rot[] = (int) $all[ ( $start + $k ) % $n ];
		}
	}
	mt_srand( $day );
	shuffle( $rot );
	mt_srand();
	foreach ( $rot as $id ) {
		if ( count( $ids ) >= $limit ) {
			break;
		}
		if ( ! in_array( $id, $ids, true ) ) {
			$ids[] = $id;
		}
	}
	set_transient( $key, $ids, DAY_IN_SECONDS + HOUR_IN_SECONDS );
	return $ids;
}

// Neue Karte veröffentlicht: Auswahl von heute neu bauen.
add_action( 'woocommerce_new_product', 'rk_frisch_reset' );
add_action( 'woocommerce_update_product', 'rk_frisch_reset' );
function rk_frisch_reset() {
	$day = (int) floor( current_time( 'timestamp' ) / DAY_IN_SECONDS );
	foreach ( array( 10, 15 ) as $l ) {
		delete_transient( 'rk_frisch_' . $day . '_' . $l );
	}
}

// Täglich kurz nach Mitternacht die Startseite aus dem Cache werfen, damit die neue Rotation sichtbar wird.
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'rk_frisch_daily' ) ) {
		$tz   = wp_timezone();
		$next = new DateTime( 'tomorrow 00:05', $tz );
		wp_schedule_event( $next->getTimestamp(), 'daily', 'rk_frisch_daily' );
	}
} );
add_action( 'rk_frisch_daily', function () {
	rk_frisch_reset();
	do_action( 'litespeed_purge_url', home_url( '/' ) );
} );


/* ---------- Schlanke Produktdaten auf Übersichtsseiten (SEO / Ladezeit) ---------- */
function rk_slim_interactivity( $data ) {
	try {
		if ( is_admin() || ( function_exists( 'is_product' ) && is_product() ) ) {
			return $data;
		}
		if ( ! is_array( $data ) || empty( $data['state']['woocommerce/products']['products'] ) ) {
			return $data;
		}
		$list = $data['state']['woocommerce/products']['products'];
		if ( ! is_array( $list ) ) {
			return $data;
		}
		foreach ( $list as $id => $p ) {
			$p = json_decode( wp_json_encode( $p ), true );
			if ( ! is_array( $p ) ) {
				continue;
			}
			unset( $p['description'], $p['short_description'], $p['attributes'] );
			if ( ! empty( $p['images'] ) && is_array( $p['images'] ) ) {
				$img = reset( $p['images'] );
				$p['images'] = is_array( $img ) ? array( array_intersect_key( $img, array_flip( array( 'id', 'src', 'thumbnail', 'alt', 'name' ) ) ) ) : array();
			}
			$list[ $id ] = $p;
		}
		$data['state']['woocommerce/products']['products'] = $list;
	} catch ( \Throwable $e ) {
		return $data;
	}
	return $data;
}
add_filter( 'script_module_data_@wordpress/interactivity', 'rk_slim_interactivity', 999 );


/* ------------------------------------------------------------------
 * 80-Cent-Wühlkiste: Abschnitt auf der Startseite ({{wuehlkiste}}).
 * Zeigt Base Cards mit dem Schlagwort "wuehlkiste", täglich neu gemischt.
 * ------------------------------------------------------------------ */
function rk_wk_data() {
	$key  = 'rk_wk_' . wp_date( 'Ymd' );
	$data = get_transient( $key );
	if ( is_array( $data ) ) {
		return $data;
	}
	$ids = wc_get_products( array(
		'tag'          => array( 'wuehlkiste' ),
		'status'       => 'publish',
		'stock_status' => 'instock',
		'limit'        => -1,
		'return'       => 'ids',
	) );
	$counts = array();
	foreach ( array( 'mlb' => 'MLB', 'nba' => 'NBA', 'nfl' => 'NFL', 'tcg' => 'TCG', 'fussball' => 'Fußball' ) as $slug => $label ) {
		$c = count( wc_get_products( array(
			'tag'          => array( 'wuehlkiste' ),
			'category'     => array( $slug ),
			'status'       => 'publish',
			'stock_status' => 'instock',
			'limit'        => -1,
			'return'       => 'ids',
		) ) );
		$counts[ $slug ] = array( $label, $c );
	}
	mt_srand( (int) wp_date( 'Ymd' ) );
	shuffle( $ids );
	mt_srand();
	$data = array(
		'total'  => count( $ids ),
		'pick'   => array_slice( $ids, 0, 15 ),
		'counts' => $counts,
	);
	set_transient( $key, $data, HOUR_IN_SECONDS );
	return $data;
}

function rk_wuehlkiste_section() {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return '';
	}
	$d = rk_wk_data();
	if ( $d['total'] < 5 ) {
		return '';
	}
	$link  = get_term_link( 'wuehlkiste', 'product_tag' );
	$link  = is_wp_error( $link ) ? home_url( '/shop/' ) : $link;
	$items = '';
	foreach ( $d['pick'] as $id ) {
		$p = wc_get_product( $id );
		if ( ! $p ) {
			continue;
		}
		$img_id = $p->get_image_id();
		$img    = $img_id ? wp_get_attachment_image( $img_id, 'woocommerce_single', false, array( 'loading' => 'lazy', 'alt' => $p->get_name(), 'sizes' => '220px' ) ) : wc_placeholder_img( 'woocommerce_single' );
		$items .= '<li class="rk-car__item"><a href="' . esc_url( $p->get_permalink() ) . '">'
			. '<span class="rk-car__img">' . $img . '<span class="rk-wk__tag">0,80 €</span></span>'
			. '<span class="rk-car__name">' . esc_html( $p->get_name() ) . '</span>'
			. '<span class="rk-car__price">' . wp_kses_post( $p->get_price_html() ) . '</span>'
			. '</a></li>';
	}
	$n     = max( 1, substr_count( $items, '<li ' ) );
	$reps  = max( 2, (int) ceil( 12 / $n ) * 2 );
	$track = '';
	for ( $i = 0; $i < $reps; $i++ ) {
		$track .= $i ? str_replace( '<li class="rk-car__item">', '<li class="rk-car__item" aria-hidden="true">', $items ) : $items;
	}
	$secs  = max( 30, $n * $reps * 3 );
	$chips = '';
	foreach ( $d['counts'] as $slug => $c ) {
		$chips .= $c[1] ? '<a class="rk-wk__chip" href="' . esc_url( add_query_arg( 'product_cat', $slug, $link ) ) . '">' . esc_html( $c[0] ) . ' <b>' . (int) $c[1] . '</b></a>' : '<span class="rk-wk__chip rk-wk__chip--leer">' . esc_html( $c[0] ) . ' <b>0</b></span>';
	}
	$total = (int) $d['total'];

	$css = '<style>
.rk-main{overflow-x:clip}
.rk-wk{position:relative;isolation:isolate;padding-top:90px!important;padding-bottom:90px!important}
.rk-wk::before{content:"";position:absolute;top:0;bottom:0;left:calc(50% - 50vw);right:calc(50% - 50vw);background:var(--rk-panel,#141414);border-top:1px solid var(--rk-line,#262626);border-bottom:1px solid var(--rk-line,#262626);z-index:-1}
.rk-wk__badge{display:inline-block;background:var(--rk-red,#ff3b30);color:#fff;font-family:"Barlow Condensed",sans-serif;font-weight:800;font-size:15px;letter-spacing:.08em;text-transform:uppercase;padding:4px 10px;transform:rotate(-3deg);margin-bottom:10px}
.rk-wk__stats{display:grid;grid-template-columns:repeat(3,1fr);gap:1px;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.12);margin:8px 0 28px}
.rk-wk__stat{background:#0b0b0b;padding:18px 20px}
.rk-wk__stat b{display:block;font-family:"Barlow Condensed",sans-serif;font-weight:800;font-size:clamp(30px,4vw,46px);line-height:1;color:#fff}
.rk-wk__stat b i{font-style:normal;color:var(--rk-red,#ff3b30)}
.rk-wk__stat span{display:block;margin-top:6px;font-size:13px;opacity:.7;letter-spacing:.04em;text-transform:uppercase}
.rk-wk .rk-car__track{animation-direction:reverse}
.rk-wk .rk-car__img{position:relative}
.rk-wk__tag{position:absolute;top:8px;right:8px;background:var(--rk-red,#ff3b30);color:#fff;font-family:"Barlow Condensed",sans-serif;font-weight:800;font-size:14px;padding:3px 7px;transform:rotate(4deg);box-shadow:0 4px 10px rgba(0,0,0,.5)}
.rk-wk__foot{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:18px;margin-top:26px}
.rk-wk__chips{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.rk-wk__chips>span{font-size:13px;opacity:.7;text-transform:uppercase;letter-spacing:.06em;margin-right:4px}
.rk-wk__chip{border:1px solid rgba(255,255,255,.25);color:#fff!important;text-decoration:none;padding:8px 14px;font-family:"Barlow Condensed",sans-serif;font-weight:700;font-size:17px;letter-spacing:.04em;text-transform:uppercase;transition:border-color .2s,background .2s}
.rk-wk__chip b{color:var(--rk-red,#ff3b30);margin-left:4px}
.rk-wk__chip--leer{opacity:.35;cursor:default}.rk-wk__chip:hover{border-color:var(--rk-red,#ff3b30);background:rgba(255,59,48,.12)}
@media(max-width:700px){.rk-wk__stats{grid-template-columns:1fr}.rk-wk__stat{padding:14px 16px}.rk-wk__foot{flex-direction:column;align-items:flex-start}}
</style>';

	return $css . '<section class="rk-section rk-wk" id="wuehlkiste">'
		. '<div class="rk-section__head"><div>'
		. '<p class="rk-label">02 / Wühlkiste</p>'
		. '<span class="rk-wk__badge">Jede Karte 0,80 €</span>'
		. '<h2 class="rk-h2">Die 80-Cent-Wühlkiste<span class="rk-red">.</span></h2>'
		. '<p class="rk-section__lead">' . $total . ' Base Cards von Superstars bis Fan-Favoriten. Set komplettieren, Lieblingsteam sammeln oder einfach stöbern: Hier kostet jede Karte 0,80 €, egal wer drauf ist.</p>'
		. '</div><a class="rk-link-arrow" href="' . esc_url( $link ) . '">Ab in die Kiste <span aria-hidden="true">↗</span></a></div>'
		. '<div class="rk-wk__stats">'
		. '<div class="rk-wk__stat"><b>0,80<i>€</i></b><span>pro Karte, egal ob Star oder Rollenspieler</span></div>'
		. '<div class="rk-wk__stat"><b>70<i>€</i></b><span>ab hier Versand in DE gratis</span></div>'
		. '<div class="rk-wk__stat"><b>' . $total . '</b><span>Karten zum Durchwühlen, täglich neu gemischt</span></div>'
		. '</div>'
		. '<div class="rk-car" style="--rk-car-dur:' . (int) $secs . 's"><ul class="rk-car__track">' . $track . '</ul></div>'
		. '<div class="rk-wk__foot"><div class="rk-wk__chips"><span>Wühlen nach Sportart:</span>' . $chips . '</div>'
		. '<a class="rk-btn" href="' . esc_url( $link ) . '">Jetzt wühlen <span aria-hidden="true">↗</span></a></div>'
		. '</section>';
}

add_filter( 'render_block', function ( $content ) {
	if ( false !== strpos( $content, '{{wuehlkiste}}' ) ) {
		$content = str_replace( '{{wuehlkiste}}', rk_wuehlkiste_section(), $content );
	}
	return $content;
}, 9 );

function rk_wk_reset() {
	delete_transient( 'rk_wk_' . wp_date( 'Ymd' ) );
}
add_action( 'woocommerce_update_product', 'rk_wk_reset' );
add_action( 'woocommerce_new_product', 'rk_wk_reset' );

/* Frisch gezogen: /shop/?neu=1 zeigt nur die neuesten Karten (alles vom letzten Upload Tag, 24 Stunden bis zur neuesten Karte). */
add_action( 'pre_get_posts', function ( $q ) {
	if ( is_admin() || ! $q->is_main_query() ) return;
	if ( ! ( function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() ) ) ) return;
	if ( empty( $_GET['neu'] ) ) return;
	$newest = null;
	foreach ( wc_get_products( array( 'status' => 'publish', 'visibility' => 'catalog', 'stock_status' => 'instock', 'limit' => 400, 'orderby' => 'date', 'order' => 'DESC' ) ) as $np ) {
		if ( ! has_term( 'pokemon-mega-sale', 'product_cat', $np->get_id() ) ) {
			$newest = $np;
			break;
		}
	}
	if ( ! $newest || ! $newest->get_date_created() ) return;
	$cut = $newest->get_date_created()->getTimestamp() - DAY_IN_SECONDS;
	$q->set( 'date_query', array( array( 'column' => 'post_date_gmt', 'after' => gmdate( 'Y-m-d H:i:s', $cut ), 'inclusive' => true ) ) );
	$tq   = (array) $q->get( 'tax_query' );
	$tq[] = array( 'taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => array( 'pokemon-mega-sale' ), 'operator' => 'NOT IN' );
	$q->set( 'tax_query', $tq );
	$q->set( 'orderby', 'date' );
	$q->set( 'order', 'DESC' );
} );

/* ------------------------------------------------------------------
 * Vertrauen: eBay Bewertungsleiste (Startseite, Produktseiten)
 * und Mengenrabatt Fortschritt im Warenkorb.
 * Werte stehen in rk_ebay_stats() und werden von Hand gepflegt.
 * ------------------------------------------------------------------ */
function rk_ebay_stats() {
	return array(
		'quote'  => 100,
		'neg'    => 0,
		'seit'   => 2020,
		'profil' => 'https://www.ebay.de/fdbk/feedback_profile/rookie_business',
	);
}

function rk_ebay_css() {
	static $done = false;
	if ( $done ) {
		return '';
	}
	$done = true;
	return '<style>
.rk-eb{background:#0b0b0b;border-bottom:1px solid var(--rk-line,#262626);margin:0;padding:0}
.rk-eb__in{max-width:1340px;margin:0 auto;padding:0 var(--rk-pad,20px);display:grid;grid-template-columns:repeat(3,1fr);list-style:none;font-family:"Barlow Condensed",sans-serif;font-size:14px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:#fff;line-height:1.1}
.rk-eb__it{display:flex;align-items:center;justify-content:center;gap:8px;padding:6px 14px;margin:0;color:#fff!important;text-decoration:none;text-align:left}
.rk-eb__it+.rk-eb__it{border-left:1px solid var(--rk-line,#262626)}
.rk-eb__it b{color:var(--rk-red,#ff3b30);font-weight:800}
.rk-eb__ic{flex:none;width:20px;height:20px;display:grid;place-items:center;border:1px solid rgba(255,59,48,.55);border-radius:50%;color:var(--rk-red,#ff3b30)}
.rk-eb__ic svg{width:11px;height:11px}
a.rk-eb__it:hover{background:#141414}
a.rk-eb__it:hover .rk-eb__t{text-decoration:underline;text-underline-offset:3px}
@media(max-width:900px){.rk-eb__in{font-size:12px;padding:0}.rk-eb__it{padding:5px 8px;gap:6px}.rk-eb__ic{width:18px;height:18px}.rk-eb__ic svg{width:10px;height:10px}}
@media(max-width:640px){.rk-eb__in{grid-template-columns:1fr}.rk-eb__it{justify-content:flex-start;padding:4px 20px}.rk-eb__it+.rk-eb__it{border-left:0;border-top:1px solid var(--rk-line,#262626)}}
.rk-eb__stars{color:#ffb800;letter-spacing:2px;font-size:18px}
.rk-ebp{display:flex;align-items:center;gap:10px;margin:14px 0;padding:10px 14px;border:1px solid rgba(255,255,255,.2);font-size:14px}
.rk-ebp a{color:inherit;text-decoration:underline}
.rk-ebp .rk-eb__stars{font-size:15px}
.rk-cb{margin:0 0 22px;padding:16px 18px;border:1px solid rgba(255,255,255,.2);background:#0b0b0b;color:#fff;font-family:"Barlow Condensed",sans-serif}
.rk-cb__t{font-size:19px;letter-spacing:.03em;text-transform:uppercase;margin-bottom:10px}
.rk-cb__t b{color:var(--rk-red,#ff3b30)}
.rk-cb__bar{position:relative;height:10px;background:rgba(255,255,255,.14)}
.rk-cb__fill{position:absolute;left:0;top:0;bottom:0;background:var(--rk-red,#ff3b30);transition:width .4s}
.rk-cb__tick{position:absolute;top:-4px;width:2px;height:18px;background:rgba(255,255,255,.55)}
.rk-cb__lab{position:relative;height:18px;margin-top:8px;font-size:13px;opacity:.75;letter-spacing:.04em}
.rk-cb__lab span{position:absolute;transform:translateX(-50%);white-space:nowrap}
.rk-cb__lab span:first-child{transform:none}
@media(max-width:700px){.rk-cb__lab{font-size:11px}}
</style>';
}

function rk_ebay_bar() {
	$s = rk_ebay_stats();
	return ''; // Leiste entfernt am 26.11.2026, Inhalte stehen jetzt in der Laufschrift oben.
	return rk_ebay_css() . '<section class="rk-eb" aria-label="Warum Rookie Business"><div class="rk-eb__in">'
		. '<a class="rk-eb__it" href="' . esc_url( $s['profil'] ) . '" target="_blank" rel="noopener"><span class="rk-eb__ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 11v9H4v-9z"/><path d="M7 11l4-8a2.5 2.5 0 0 1 3 3l-1 4h5.5a2 2 0 0 1 2 2.4l-1.4 6.6a2 2 0 0 1-2 1.6H7"/></svg></span><span class="rk-eb__t"><b>' . (int) $s['quote'] . ' %</b> positive Bewertungen auf eBay</span></a>'
		. '<div class="rk-eb__it"><span class="rk-eb__ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h11v10H3z"/><path d="M14 9h4l3 3v4h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/></svg></span><span class="rk-eb__t"><b>Ab 70 €</b> versandkostenfrei in DE</span></div>'
		. '<div class="rk-eb__it"><span class="rk-eb__ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span><span class="rk-eb__t"><b>Über 6 Jahre</b> im Sammelkarten Business</span></div>'
		. '</div></section>';
}

add_filter( 'render_block', function ( $content, $block ) {
	static $done = false;
	if ( $done || empty( $block['blockName'] ) || 'core/template-part' !== $block['blockName'] || false === strpos( $content, 'rk-site-header' ) ) {
		return $content;
	}
	if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) ) {
		return $content;
	}
	$done = true;
	return $content . rk_ebay_bar();
}, 8, 2 );

add_action( 'woocommerce_single_product_summary', function () {
	$s = rk_ebay_stats();
	echo rk_ebay_css() . '<div class="rk-ebp"><span class="rk-eb__stars" aria-hidden="true">★★★★★</span><span>' . (int) $s['quote'] . ' % positive Bewertungen auf <a href="' . esc_url( $s['profil'] ) . '" target="_blank" rel="noopener">eBay</a>, Versand an einem Werktag</span></div>'; // phpcs:ignore
}, 35 );

/* Direkt unter dem Preis: Mengenrabatt (wieder seit 03.12.2026) und Gratisversand ab 70 € */
add_action( 'woocommerce_single_product_summary', function () {
	$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
	echo '<div class="rk-pv">'
		. '<div class="rk-pv__row"><span class="rk-pv__ic" aria-hidden="true">%</span><span><b>Mengenrabatt</b> 5 % ab 5 Karten, 10 % ab 10, 20 % ab 15. Wird im Warenkorb automatisch abgezogen.</span></div>'
		. '<div class="rk-pv__row"><span class="rk-pv__ic" aria-hidden="true">€</span><span><b>Ab 70 €</b> versandkostenfrei in DE, darunter nur 1,10 € pro Bestellung.</span></div>'
		. '<a class="rk-pv__more" href="' . esc_url( $shop ) . '">Mehr Karten sammeln und sparen <span aria-hidden="true">↗</span></a>'
		. '</div>'; // phpcs:ignore
}, 11 );

/* Mengenrabatt wieder an (03.12.2026): 5 % ab 5 Karten, 10 % ab 10, 20 % ab 15.
 * Berechnung macht das Plugin rookie-mengenrabatt, die Stufen kommen von hier. */
define( 'RK_MENGENRABATT_AN', true );
add_filter( 'rk_mr_tiers', function () { return array( 15 => 20, 10 => 10, 5 => 5 ); } );

/* Mengenrabatt Fortschritt im Warenkorb */
add_filter( 'render_block', function ( $content, $block ) {
	if ( ! defined( 'RK_MENGENRABATT_AN' ) ) {
		return $content;
	}
	if ( empty( $block['blockName'] ) || 'woocommerce/cart' !== $block['blockName'] ) {
		return $content;
	}
	$n   = ( function_exists( 'WC' ) && WC()->cart ) ? (int) WC()->cart->get_cart_contents_count() : 0;
	$bar = rk_ebay_css() . '<div class="rk-cb" id="rk-cb" data-n="' . $n . '"><div class="rk-cb__t" id="rk-cb-t"></div>'
		. '<div class="rk-cb__bar"><div class="rk-cb__fill" id="rk-cb-f"></div>'
		. '<i class="rk-cb__tick" style="left:33.33%"></i><i class="rk-cb__tick" style="left:66.66%"></i><i class="rk-cb__tick" style="left:calc(100% - 2px)"></i></div>'
		. '<div class="rk-cb__lab"><span style="left:0">1</span><span style="left:33.33%">5 Karten: 5 %</span><span style="left:66.66%">10 Karten: 10 %</span><span style="left:100%;transform:translateX(-100%)">15 Karten: 20 %</span></div></div>'
		. '<script>(function(){var T=[[5,5],[10,10],[15,20]];function render(n){var t=document.getElementById("rk-cb-t"),f=document.getElementById("rk-cb-f");if(!t)return;var nx=null,cur=0;for(var i=0;i<T.length;i++){if(n>=T[i][0])cur=T[i][1];else if(!nx)nx=T[i];}'
		. 'if(!nx){t.innerHTML="<b>"+cur+" % Mengenrabatt aktiv.</b> Mehr geht nicht, danke fürs Wühlen."}else{var d=nx[0]-n;t.innerHTML=(cur?"<b>"+cur+" % Rabatt aktiv.</b> ":"")+"Noch <b>"+d+" "+(d===1?"Karte":"Karten")+"</b> bis <b>"+nx[1]+" % Rabatt</b>"}'
		. 'f.style.width=Math.min(100,n/15*100)+"%"}'
		. 'var el=document.getElementById("rk-cb");render(parseInt(el.getAttribute("data-n"),10)||0);'
		. 'function sub(){if(!window.wp||!wp.data||!wp.data.select("wc/store/cart")){return setTimeout(sub,500)}var last=-1;wp.data.subscribe(function(){try{var c=wp.data.select("wc/store/cart").getCartData();var q=0;(c.items||[]).forEach(function(i){q+=i.quantity});if(q!==last){last=q;render(q)}}catch(e){}})}sub();})();</script>';
	return $bar . $content;
}, 10, 2 );

/* ------------------------------------------------------------------
 * Mengenrabatt Hinweis im ganzen Shop: kleine Pille unten links,
 * sobald Karten im Warenkorb liegen. Nicht im Warenkorb und Checkout,
 * dort gibt es den grossen Balken. Schliessbar bis sich die Menge aendert.
 * ------------------------------------------------------------------ */
add_action( 'wp_footer', function () {
	if ( ! defined( 'RK_MENGENRABATT_AN' ) || is_admin() || ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) ) ) {
		return;
	}
	$cart = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '/warenkorb/';
	?>
<style>
#rk-nd{position:fixed;left:16px;bottom:16px;z-index:9990;max-width:min(360px,calc(100vw - 32px));background:#0b0b0b;color:#fff;border:1px solid rgba(255,255,255,.25);border-left:3px solid var(--rk-red,#ff3b30);padding:10px 34px 10px 14px;font-family:"Barlow Condensed",sans-serif;font-size:16px;letter-spacing:.03em;text-transform:uppercase;line-height:1.25;box-shadow:0 6px 22px rgba(0,0,0,.35);transform:translateY(140%);opacity:0;transition:transform .35s,opacity .35s;pointer-events:none}
#rk-nd.on{transform:none;opacity:1;pointer-events:auto}
#rk-nd b{color:var(--rk-red,#ff3b30)}
#rk-nd a{color:#fff!important;text-decoration:underline;display:inline-block;margin-top:2px;font-size:14px;opacity:.85}
#rk-nd .rk-nd__bar{height:3px;background:rgba(255,255,255,.18);margin-top:7px}
#rk-nd .rk-nd__bar i{display:block;height:100%;background:var(--rk-red,#ff3b30);transition:width .4s}
#rk-nd button{position:absolute;top:2px;right:4px;background:none;border:0;color:#fff;opacity:.6;font-size:20px;line-height:1;cursor:pointer;padding:4px 6px}
@media(max-width:700px){#rk-nd{left:10px;right:10px;bottom:10px;max-width:none;font-size:15px}}
</style>
<div id="rk-nd" role="status" aria-live="polite"><button type="button" aria-label="Schließen">×</button><span id="rk-nd-t"></span><div class="rk-nd__bar"><i id="rk-nd-f"></i></div><a href="<?php echo esc_url( $cart ); ?>">Zum Warenkorb</a></div>
<script>
(function(){
var T=[[5,5],[10,10],[15,20]],el=document.getElementById('rk-nd'),tx=document.getElementById('rk-nd-t'),fl=document.getElementById('rk-nd-f'),last=-1,closed=-1,busy=false;
function show(n){
 if(n<1){el.classList.remove('on');last=n;return}
 var nx=null,cur=0;for(var i=0;i<T.length;i++){if(n>=T[i][0])cur=T[i][1];else if(!nx)nx=T[i]}
 if(!nx){tx.innerHTML='<b>'+cur+' % Mengenrabatt</b> aktiv. Mehr geht nicht.'}
 else{var d=nx[0]-n;tx.innerHTML=(cur?'<b>'+cur+' %</b> aktiv. ':'')+'Noch <b>'+d+(d===1?' Karte':' Karten')+'</b> bis <b>'+nx[1]+' % Rabatt</b>'}
 fl.style.width=Math.min(100,n/15*100)+'%';
 if(n!==last){closed=-1}
 last=n;
 if(closed!==n)el.classList.add('on');
}
function load(){
 if(busy)return;busy=true;
 fetch('/wp-json/wc/store/v1/cart',{credentials:'same-origin'}).then(function(r){return r.json()}).then(function(c){
  var q=0;(c.items||[]).forEach(function(i){q+=i.quantity});show(q);
 }).catch(function(){}).then(function(){busy=false});
}
el.querySelector('button').addEventListener('click',function(){closed=last;el.classList.remove('on')});
load();
['added_to_cart','removed_from_cart','wc-blocks_added_to_cart'].forEach(function(e){document.addEventListener(e,function(){setTimeout(load,400)});if(window.jQuery)jQuery(document.body).on(e,function(){setTimeout(load,400)})});
document.addEventListener('click',function(ev){if(ev.target.closest&&ev.target.closest('.add_to_cart_button,.single_add_to_cart_button,.wp-block-button__link,button[name=add-to-cart]')){setTimeout(load,1200);setTimeout(load,2800)}});
window.addEventListener('pageshow',function(e){if(e.persisted)load()});
})();
</script>
	<?php
}, 50 );

/* Kartensuche Startseite: roter Balken ueber die ganze Breite, graues Suchfeld */
add_action( 'wp_head', function () {
	if ( ! is_front_page() ) {
		return;
	}
	echo '<style>.rk-bigsearch{background:var(--rk-red,#ff3b30)!important;padding:26px var(--rk-pad) 28px!important;width:100%}.rk-bigsearch .rk-kicker{color:#fff!important;margin-bottom:10px}.rk-bigsearch .rk-kicker .rk-dot{background:#fff!important}.rk-bigsearch form>div{background:#d9d9d9!important;border:0!important}.rk-bigsearch form>div:focus-within{box-shadow:0 0 0 3px #0b0b0b}.rk-bigsearch input,.rk-bigsearch input:focus,.rk-bigsearch input:-webkit-autofill{background:#d9d9d9!important;color:#111!important;-webkit-text-fill-color:#111}.rk-bigsearch input::placeholder{color:#555!important}.rk-bigsearch button{background:#0b0b0b!important;color:#fff!important}.rk-bigsearch button:hover{background:#fff!important;color:#0b0b0b!important}</style>';
}, 99 );

/* ------------------------------------------------------------------
 * Echte eBay Bewertungen vor "Verpenn keinen Drop".
 * Texte stehen 1:1 so im eBay Bewertungsprofil. eBay zeigt nur
 * "Letzter Monat", darum steht das Kaufdatum aus dem Verkäufer Cockpit dabei.
 * ------------------------------------------------------------------ */
function rk_ebay_reviews_data() {
	return array(
		array( 'u' => 'anub1zz', 'd' => '08.11.2026', 'i' => 'Leonard Williams #183 Neon Green Pulsar', 't' => 'Alles perfekt! Karte im Top-Zustand, schnell versendet und super verpackt. Sehr zuverlässiger Verkäufer – jederzeit wieder.' ),
		array( 'u' => 'bball_lsa', 'd' => '15.11.2026', 'i' => 'Vince Carter #83 Raptors', 't' => 'Schneller Versand mit guter und sicherer Verpackung. Die Karte ist im top Zustand, wie beschrieben.' ),
		array( 'u' => 'redhothooligan', 'd' => '09.11.2026', 'i' => 'D\'Andre Swift #148 Pink Sparkle Chrome', 't' => 'Top Qualität, schneller Versand. Jederzeit gerne wieder...Vielen Dank !!!' ),
		array( 'u' => 'pay_pat', 'd' => '04.11.2026', 'i' => 'Mewtu 150/165 Holo Rare', 't' => 'Schöne Karte, super Kommunikation und schneller Versand: Alles TOP!' ),
		array( 'u' => 'tyhoon3010', 'd' => '20.10.2026', 'i' => 'Koraidon 047/084 Holo Rare', 't' => 'Top Zustand der Karte und schnelle Lieferung. Sehr gerne wieder.' ),
	);
}

function rk_ebay_reviews_html() {
	$s   = rk_ebay_stats();
	$out = '<style>
.rk-rv{background:#0b0b0b;border-top:1px solid rgba(255,255,255,.12);padding:70px 0 64px;color:#fff}
.rk-rv__in{width:min(1100px,calc(100% - 40px));margin:0 auto}
.rk-rv__k{font-family:var(--rk-mono,monospace);font-size:13px;letter-spacing:.1em;text-transform:uppercase;color:var(--rk-red,#ff3b30);margin:0 0 12px}
.rk-rv__h{font-family:"Barlow Condensed",sans-serif;font-weight:800;font-size:clamp(36px,6vw,64px);line-height:.95;text-transform:uppercase;margin:0 0 10px}
.rk-rv__h span{color:var(--rk-red,#ff3b30)}
.rk-rv__s{opacity:.7;font-size:15px;margin:0 0 30px}
.rk-rv__g{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px}
.rk-rv__c{border:1px solid rgba(255,255,255,.18);background:#111;padding:18px 18px 16px;display:flex;flex-direction:column;gap:12px}
.rk-rv__st{color:#ffb800;letter-spacing:2px;font-size:16px}
.rk-rv__t{font-size:15px;line-height:1.45;margin:0;flex:1}
.rk-rv__m{font-family:var(--rk-mono,monospace);font-size:12px;letter-spacing:.04em;opacity:.65;line-height:1.5;border-top:1px solid rgba(255,255,255,.12);padding-top:10px}
.rk-rv__m b{color:#fff;font-weight:600}
.rk-rv__a{display:inline-block;margin-top:26px;color:#fff!important;font-family:var(--rk-mono,monospace);font-size:13px;letter-spacing:.08em;text-transform:uppercase;text-decoration:none;border-bottom:1px solid var(--rk-red,#ff3b30);padding-bottom:3px}
</style>';
	$out .= '<section class="rk-rv" aria-label="Bewertungen von Käufern auf eBay"><div class="rk-rv__in">'
		. '<p class="rk-rv__k">Echte Käufer, echte Bewertungen</p>'
		. '<h2 class="rk-rv__h">Das sagen <span>Sammler.</span></h2>'
		. '<p class="rk-rv__s">Direkt aus unserem eBay Profil, nichts verändert. Datum ist der Kauftag.</p><div class="rk-rv__g">';
	foreach ( rk_ebay_reviews_data() as $r ) {
		$out .= '<figure class="rk-rv__c" style="margin:0"><div class="rk-rv__st" aria-label="5 von 5 Sternen">★★★★★</div>'
			. '<blockquote class="rk-rv__t" style="margin:0;padding:0;border:0">„' . esc_html( $r['t'] ) . '“</blockquote>'
			. '<figcaption class="rk-rv__m"><b>' . esc_html( $r['u'] ) . '</b> auf eBay<br>Kauf am ' . esc_html( $r['d'] ) . '<br>' . esc_html( $r['i'] ) . '</figcaption></figure>';
	}
	$out .= '</div><a class="rk-rv__a" href="' . esc_url( $s['profil'] ) . '" target="_blank" rel="noopener">Alle Bewertungen auf eBay ↗</a></div></section>';
	return $out;
}

add_filter( 'render_block', function ( $content ) {
	static $done = false;
	if ( $done || ! is_front_page() ) {
		return $content;
	}
	$needle = '<section class="rk-cta">';
	if ( false !== strpos( $content, $needle ) ) {
		$done = true;
		return str_replace( $needle, rk_ebay_reviews_html() . $needle, $content );
	}
	return $content;
}, 9 );

/* ------------------------------------------------------------------
 * 1) Spieler Suche und Parallel Filter im Shop (Titelsuche)
 * ------------------------------------------------------------------ */
function rk_parallel_options() {
	return array(
		'Rookie'               => 'Rookie Cards',
		'Rainbow Foil'         => 'Rainbow Foil',
		'Crackle Foil'         => 'Crackle Foil',
		'Diamante Foil'        => 'Diamante Foil',
		'Football Leather Foil' => 'Football Leather Foil',
		'Sandglitter'          => 'Sandglitter',
		'Pink Sparkle Chrome'  => 'Pink Sparkle Chrome',
		'Blue White Pixel'     => 'Blue White Pixel',
		'Neon Green Pulsar'    => 'Neon Green Pulsar',
		'Refractor'            => 'Refractor',
		'Reverse Holo'         => 'Reverse Holo',
		'Holo'                 => 'Holo',
		'Gold'                 => 'Gold',
		'Silver'               => 'Silver',
		'Purple'               => 'Purple',
	);
}

function rk_filter_extra_fields() {
	return '<a class="rk-filters__want" href="' . esc_url( home_url( '/suchauftrag/' ) ) . '">Karte nicht gefunden? Suchauftrag aufgeben →</a>';
}

add_action( 'wp_head', function () {
	echo '<style>.rk-filters{grid-template-columns:repeat(4,minmax(0,1fr))!important}.rk-filters .rk-filters__txt{width:100%;font-family:var(--rk-body);font-size:15px;background:var(--rk-ink);color:var(--rk-paper);border:1px solid var(--rk-line);padding:12px 14px;border-radius:0;box-sizing:border-box;height:100%}.rk-filters .rk-filters__txt:focus{outline:none;border-color:var(--rk-red)}.rk-filters .rk-filters__txt.is-set{border-color:var(--rk-red)}.rk-filters__reset,.rk-filters__want{grid-column:1/-1;justify-self:start}.rk-filters__reset{order:98}.rk-filters__want{order:99}.rk-filters__want{color:#fff!important;font-size:14px;opacity:.8;text-decoration:underline}@media(max-width:700px){.rk-filters{grid-template-columns:1fr 1fr!important}}</style>';
}, 98 );

function rk_title_like_where( $where, $q ) {
	global $wpdb;
	$t = $q->get( 'rk_title_like' );
	if ( $t && is_array( $t ) ) {
		foreach ( $t as $x ) {
			$where .= $wpdb->prepare( " AND {$wpdb->posts}.post_title LIKE %s", '%' . $wpdb->esc_like( $x ) . '%' ); // phpcs:ignore
		}
	}
	return $where;
}
add_filter( 'posts_where', 'rk_title_like_where', 10, 2 );

add_action( 'pre_get_posts', function ( $q ) {
	if ( is_admin() || ! $q->is_main_query() || ! function_exists( 'is_shop' ) || ! ( is_shop() || is_product_taxonomy() ) ) {
		return;
	}
	$terms = array();
	foreach ( array( 'rk_spieler', 'rk_parallel' ) as $k ) {
		if ( ! empty( $_GET[ $k ] ) ) { // phpcs:ignore
			$v = trim( sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) ); // phpcs:ignore
			if ( '' !== $v ) {
				$terms[] = $v;
			}
		}
	}
	if ( $terms ) {
		$q->set( 'rk_title_like', $terms );
	}
} );

/* ------------------------------------------------------------------
 * 2) Mehr Karten vom selben Spieler und Team auf der Produktseite
 * ------------------------------------------------------------------ */
function rk_rel_ids( $args, $exclude, $n ) {
	$a = array_merge( array(
		'post_type'           => 'product',
		'post_status'         => 'publish',
		'fields'              => 'ids',
		'posts_per_page'      => $n,
		'suppress_filters'    => false,
		'post__not_in'        => $exclude,
		'no_found_rows'       => true,
		'ignore_sticky_posts' => true,
		'orderby'             => 'date',
		'order'               => 'DESC',
		'meta_query'          => array( array( 'key' => '_stock_status', 'value' => 'instock' ) ), // phpcs:ignore
	), $args );
	return get_posts( $a );
}

function rk_rel_list( $ids ) {
	$o = '<ul class="rk-rel__list">';
	foreach ( $ids as $id ) {
		$p = wc_get_product( $id );
		if ( ! $p ) {
			continue;
		}
		$o .= '<li><a href="' . esc_url( get_permalink( $id ) ) . '"><span class="rk-rel__img">' . $p->get_image( 'medium' ) . '</span><span class="rk-rel__n">' . esc_html( $p->get_name() ) . '</span><span class="rk-rel__p">' . wp_kses_post( $p->get_price_html() ) . '</span></a></li>';
	}
	return $o . '</ul>';
}

add_action( 'woocommerce_after_single_product_summary', function () {
	global $product;
	if ( ! $product ) {
		return;
	}
	$pid    = $product->get_id();
	$player = trim( (string) $product->get_attribute( 'Spieler' ) );
	$teams  = wc_get_product_terms( $pid, 'pa_team', array( 'fields' => 'all' ) );
	$team   = ( $teams && ! is_wp_error( $teams ) ) ? $teams[0] : null;
	$shop   = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' );
	$seen   = array( $pid );
	$out    = '';
	if ( '' !== $player ) {
		$ids = rk_rel_ids( array( 'rk_title_like' => array( $player ) ), $seen, 6 );
		if ( $ids ) {
			$seen = array_merge( $seen, $ids );
			$out .= '<div class="rk-rel__blk"><div class="rk-rel__head"><h2>Mehr von ' . esc_html( $player ) . '</h2><a href="' . esc_url( add_query_arg( 'rk_spieler', rawurlencode( $player ), $shop ) ) . '">Alle ansehen →</a></div>' . rk_rel_list( $ids ) . '</div>';
		}
	}
	if ( $team ) {
		$ids = rk_rel_ids( array( 'tax_query' => array( array( 'taxonomy' => 'pa_team', 'field' => 'term_id', 'terms' => array( $team->term_id ) ) ) ), $seen, 6 ); // phpcs:ignore
		if ( $ids ) {
			$out .= '<div class="rk-rel__blk"><div class="rk-rel__head"><h2>Mehr aus ' . esc_html( $team->name ) . '</h2><a href="' . esc_url( add_query_arg( 'filter_team', $team->slug, $shop ) ) . '">Alle ansehen →</a></div>' . rk_rel_list( $ids ) . '</div>';
		}
	}
	if ( '' === $out ) {
		return;
	}
	echo '<style>.rk-rel{max-width:1100px;margin:50px auto 10px;padding:0 20px;clear:both}.rk-rel__blk{margin:0 0 40px}.rk-rel__head{display:flex;justify-content:space-between;align-items:baseline;gap:16px;border-bottom:1px solid rgba(255,255,255,.15);padding-bottom:10px;margin-bottom:16px}.rk-rel__head h2{font-family:"Barlow Condensed",sans-serif;font-weight:800;font-size:clamp(26px,4vw,38px);text-transform:uppercase;margin:0;line-height:1}.rk-rel__head a{color:#fff!important;font-size:13px;letter-spacing:.06em;text-transform:uppercase;text-decoration:underline;white-space:nowrap}.rk-rel__list{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:14px}.rk-rel__list a{display:flex;flex-direction:column;gap:8px;text-decoration:none;color:#fff!important;border:1px solid rgba(255,255,255,.14);background:#111;padding:10px;height:100%;box-sizing:border-box}.rk-rel__list a:hover{border-color:var(--rk-red,#ff3b30)}.rk-rel__img{display:block;position:relative;aspect-ratio:3/4;background:#0b0b0b;overflow:hidden}.rk-rel__img img{position:absolute;inset:0;width:100%!important;height:100%!important;max-height:none!important;object-fit:contain!important;aspect-ratio:auto!important;display:block}.rk-rel__n{font-size:13px;line-height:1.3;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}.rk-rel__p{font-size:14px;font-weight:600;margin-top:auto}</style><section class="rk-rel" aria-label="Weitere Karten">' . $out . '</section>'; // phpcs:ignore
}, 15 );

/* ------------------------------------------------------------------
 * 3) Suchauftrag: Formular [rk_suchauftrag], Mail an Shop und Backup
 * ------------------------------------------------------------------ */
add_shortcode( 'rk_suchauftrag', function () {
	$st = isset( $_GET['sa'] ) ? sanitize_key( wp_unslash( $_GET['sa'] ) ) : ''; // phpcs:ignore
	$pp = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
	$o  = '<style>.rk-sa{max-width:720px;margin:0 auto;padding:10px 20px 60px;color:#fff}.rk-sa label{display:block;font-family:var(--rk-mono,monospace);font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#aaa;margin:18px 0 6px}.rk-sa input[type=text],.rk-sa input[type=email],.rk-sa textarea{width:100%;box-sizing:border-box;background:#0b0b0b;color:#fff;border:1px solid rgba(255,255,255,.25);padding:13px 14px;font:15px var(--rk-body,sans-serif);border-radius:0}.rk-sa textarea{min-height:140px}.rk-sa input:focus,.rk-sa textarea:focus{outline:none;border-color:var(--rk-red,#ff3b30)}.rk-sa .rk-sa__c{display:flex;gap:10px;align-items:flex-start;font-family:var(--rk-body,sans-serif);font-size:14px;text-transform:none;letter-spacing:0;color:#ccc}.rk-sa .rk-sa__c input{margin-top:3px}.rk-sa button{margin-top:22px;background:var(--rk-red,#ff3b30);color:#fff;border:0;padding:15px 34px;font:600 14px var(--rk-mono,monospace);letter-spacing:.08em;text-transform:uppercase;cursor:pointer}.rk-sa button:hover{background:#fff;color:#0b0b0b}.rk-sa__hp{position:absolute;left:-9999px;height:0;overflow:hidden}.rk-sa__ok,.rk-sa__err{padding:16px 18px;margin:0 0 20px;border:1px solid;font-size:15px}.rk-sa__ok{border-color:#2ecc71}.rk-sa__err{border-color:var(--rk-red,#ff3b30)}</style><div class="rk-sa">';
	if ( 'ok' === $st ) {
		$o .= '<p class="rk-sa__ok">Danke! Dein Suchauftrag ist angekommen. Wir melden uns per E Mail, sobald wir die Karte haben oder wenn wir nachfragen müssen.</p>';
	} elseif ( 'fehler' === $st ) {
		$o .= '<p class="rk-sa__err">Das hat leider nicht geklappt. Bitte prüfe E Mail und Beschreibung und versuche es nochmal.</p>';
	} elseif ( 'zuviele' === $st ) {
		$o .= '<p class="rk-sa__err">Das waren gerade viele Anfragen. Bitte versuche es später nochmal.</p>';
	}
	$o .= '<p>Du suchst eine bestimmte Karte, die nicht im Shop liegt? Schreib uns, was du suchst. Wir schauen in unserem Bestand und beim nächsten Einkauf nach und melden uns bei dir. Kostenlos und unverbindlich.</p>'
		. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. '<input type="hidden" name="action" value="rk_suchauftrag"><input type="hidden" name="rk_t" value="" id="rk-sa-t">'
		. '<div class="rk-sa__hp" aria-hidden="true"><label>Webseite<input type="text" name="rk_web" tabindex="-1" autocomplete="off"></label></div>'
		. '<label for="rk-sa-w">Gesuchte Karte(n)</label><textarea id="rk-sa-w" name="wunsch" required maxlength="2000" placeholder="Spieler, Set, Jahr, Parallel oder Kartennummer. Eine Karte pro Zeile."></textarea>'
		. '<label for="rk-sa-b">Preisvorstellung (optional)</label><input type="text" id="rk-sa-b" name="budget" maxlength="80" placeholder="z. B. bis 5 € pro Karte">'
		. '<label for="rk-sa-n">Name (optional)</label><input type="text" id="rk-sa-n" name="name" maxlength="80" autocomplete="name">'
		. '<label for="rk-sa-m">Deine E Mail</label><input type="email" id="rk-sa-m" name="email" required maxlength="120" autocomplete="email">'
		. '<label class="rk-sa__c"><input type="checkbox" name="ok" value="1" required><span>Ich bin einverstanden, dass ihr mich per E Mail zu meinem Suchauftrag kontaktiert.' . ( $pp ? ' <a href="' . esc_url( $pp ) . '" style="color:#fff">Datenschutz</a>' : '' ) . '</span></label>'
		. '<button type="submit">Suchauftrag senden</button></form></div>'
		. '<script>try{document.getElementById("rk-sa-t").value="1"}catch(e){}</script>';
	return $o;
} );

function rk_suchauftrag_back( $s ) {
	wp_safe_redirect( add_query_arg( 'sa', $s, home_url( '/suchauftrag/' ) ) );
	exit;
}

function rk_suchauftrag_handle() {
	if ( ! empty( $_POST['rk_web'] ) || empty( $_POST['rk_t'] ) ) { // phpcs:ignore
		rk_suchauftrag_back( 'ok' ); // Bot: tut so als ob.
	}
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'x';
	$key = 'rk_sa_' . md5( $ip );
	$cnt = (int) get_transient( $key );
	if ( $cnt >= 5 ) {
		rk_suchauftrag_back( 'zuviele' );
	}
	set_transient( $key, $cnt + 1, HOUR_IN_SECONDS );
	$mail   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : ''; // phpcs:ignore
	$wunsch = isset( $_POST['wunsch'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wunsch'] ) ) : ''; // phpcs:ignore
	$name   = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : ''; // phpcs:ignore
	$budget = isset( $_POST['budget'] ) ? sanitize_text_field( wp_unslash( $_POST['budget'] ) ) : ''; // phpcs:ignore
	if ( ! is_email( $mail ) || strlen( $wunsch ) < 3 || empty( $_POST['ok'] ) ) { // phpcs:ignore
		rk_suchauftrag_back( 'fehler' );
	}
	$log   = get_option( 'rk_suchauftraege', array() );
	$log[] = array( 't' => current_time( 'mysql' ), 'mail' => $mail, 'name' => $name, 'wunsch' => $wunsch, 'budget' => $budget );
	update_option( 'rk_suchauftraege', array_slice( $log, -200 ), false );
	$body  = "Neuer Suchauftrag\n\nName: " . ( $name ? $name : '-' ) . "\nE Mail: " . $mail . "\nPreisvorstellung: " . ( $budget ? $budget : '-' ) . "\n\nGesucht:\n" . $wunsch . "\n";
	$to    = array_unique( array_filter( array( 'shop@rookie-business.de', get_option( 'admin_email' ) ) ) );
	wp_mail( $to, 'Suchauftrag von ' . ( $name ? $name : $mail ), $body, array( 'Reply-To: ' . $mail ) );
	rk_suchauftrag_back( 'ok' );
}
add_action( 'admin_post_nopriv_rk_suchauftrag', 'rk_suchauftrag_handle' );
add_action( 'admin_post_rk_suchauftrag', 'rk_suchauftrag_handle' );

/* ------------------------------------------------------------------
 * 4) Lieferinfo im Warenkorb und Checkout
 * ------------------------------------------------------------------ */
add_filter( 'render_block', function ( $content, $block ) {
	if ( empty( $block['blockName'] ) || ! in_array( $block['blockName'], array( 'woocommerce/cart', 'woocommerce/checkout' ), true ) ) {
		return $content;
	}
	$note = '<div class="rk-dl" style="margin:0 0 22px;padding:14px 18px;border:1px solid rgba(255,255,255,.2);background:#0b0b0b;color:#fff;font-size:15px;line-height:1.5"><b style="color:var(--rk-red,#ff3b30);font-family:var(--rk-mono,monospace);font-size:12px;letter-spacing:.08em;text-transform:uppercase;display:block;margin-bottom:4px">Lieferung</b>Versand an einem Werktag. Die Sendungsnummer bekommst du per E Mail. Zustellung in Deutschland meist in 1 bis 3 Werktagen, Versand 1,10 € pro Bestellung, ab 70 € Warenwert kostenlos.</div>';
	return $note . $content;
}, 20, 2 ); /* nach WooCommerce, sonst klaut der Hinweis das data-block-name der Kasse */

/* ------------------------------------------------------------------
 * Aufraeumen: keine doppelten "Aehnliche Produkte", Kartenbilder ganz zeigen
 * ------------------------------------------------------------------ */
add_filter( 'render_block', function ( $content, $block ) {
	if ( ! function_exists( 'is_product' ) || ! is_product() || empty( $block['blockName'] ) ) {
		return $content;
	}
	if ( 'core/heading' === $block['blockName'] && false !== strpos( $content, 'Ähnliche Produkte' ) ) {
		return '';
	}
	if ( 'woocommerce/product-collection' === $block['blockName'] && ! empty( $block['attrs']['collection'] ) && false !== strpos( (string) $block['attrs']['collection'], 'related' ) ) {
		return '';
	}
	return $content;
}, 10, 2 );

/* Warenkorb, Checkout und Mini Warenkorb: Bild in Originalformat statt 1:1 Ausschnitt */
add_filter( 'woocommerce_store_api_cart_item_images', function ( $images ) {
	foreach ( (array) $images as $k => $im ) {
		$is_arr = is_array( $im );
		$id     = (int) ( $is_arr ? ( $im['id'] ?? 0 ) : ( $im->id ?? 0 ) );
		$m      = $id ? wp_get_attachment_image_src( $id, 'medium' ) : false;
		if ( ! $m ) {
			continue;
		}
		if ( $is_arr ) {
			$images[ $k ]['thumbnail'] = $m[0];
			$images[ $k ]['src']       = $m[0];
			$images[ $k ]['srcset']    = '';
			$images[ $k ]['thumbnail_srcset'] = '';
			$images[ $k ]['thumbnail_sizes']  = '';
		} else {
			$images[ $k ]->thumbnail = $m[0];
			$images[ $k ]->src       = $m[0];
			$images[ $k ]->srcset    = '';
			$images[ $k ]->thumbnail_srcset = '';
			$images[ $k ]->thumbnail_sizes  = '';
		}
	}
	return $images;
}, 10, 1 );

add_action( 'wp_head', function () {
	echo '<style>table.wc-block-cart-items .wc-block-cart-item__image img,.wc-block-components-order-summary-item__image img,.wc-block-mini-cart__products-table .wc-block-cart-item__image img{width:72px!important;height:auto!important;max-height:none!important;object-fit:contain!important;aspect-ratio:auto!important}.wc-block-cart-item__image,.wc-block-components-order-summary-item__image{width:auto!important;height:auto!important}.wc-block-cart-items .wc-block-cart-item__image{padding-right:18px!important}table.wc-block-mini-cart-items td.wc-block-cart-item__image{padding-right:0!important}table.wc-block-mini-cart-items td.wc-block-cart-item__image img{width:46px!important}.wc-block-components-order-summary-item__image{margin-right:14px!important}</style>';
}, 99 );

// Hero: Ladenfoto ganz leicht als Hintergrund (5 %)
add_action( 'wp_head', function () {
	if ( ! is_front_page() ) {
		return;
	}
	echo '<style>.rk-hero{isolation:isolate}.rk-hero::before{content:"";position:absolute;inset:0;z-index:-1;background:url(' . esc_url( content_url( '/uploads/2026/11/rookie-laden-hero.jpg' ) ) . ') center/cover no-repeat;opacity:.05;pointer-events:none}</style>'; // phpcs:ignore
}, 30 );

// Google Search Console Bestaetigung
add_action( 'wp_head', function () {
	echo '<meta name="google-site-verification" content="II0Fqa-LIip75ZSIfGzMX49l09c1LSGRGHTq4BdsVsc" />' . "\n";
}, 1 );

/* ------------------------------------------------------------------
 * Echte Knappheit: Nur 1 Stück, Zuletzt verkauft (Startseite), Hinweis
 * ------------------------------------------------------------------ */
add_filter( 'woocommerce_get_availability', function ( $a, $product ) {
	if ( $product && $product->is_in_stock() && $product->managing_stock() ) {
		$q = (int) $product->get_stock_quantity();
		if ( 1 === $q ) {
			$a['availability'] = 'Nur 1 Stück da. Ist sie weg, ist sie weg. Kein Nachschub.';
		} elseif ( $q > 1 && $q <= 3 ) {
			$a['availability'] = 'Nur noch ' . $q . ' Stück da.';
		}
	}
	return $a;
}, 20, 2 );

function rk_sold_items( $n = 6 ) {
	$c = get_transient( 'rk_sold_pool2' );
	if ( ! is_array( $c ) ) {
		$c = rk_sold_pool();
	}
	return rk_sold_pick( $c, $n );
}

// Taeglich andere Auswahl aus dem Pool, damit es niemand nachverfolgen kann
function rk_sold_pick( $pool, $n ) {
	if ( count( $pool ) <= $n ) {
		return $pool;
	}
	mt_srand( (int) gmdate( 'Ymd' ) );
	$keys = array_keys( $pool );
	for ( $i = count( $keys ) - 1; $i > 0; $i-- ) {
		$j = mt_rand( 0, $i );
		$t = $keys[ $i ]; $keys[ $i ] = $keys[ $j ]; $keys[ $j ] = $t;
	}
	mt_srand();
	$o = array();
	foreach ( array_slice( $keys, 0, $n ) as $k ) {
		$o[] = $pool[ $k ];
	}
	return $o;
}

function rk_sold_pool() {
	$seen = array();
	// 1) Im Shop verkauft: Karten aus echten Bestellungen
	foreach ( wc_get_orders( array( 'status' => array( 'processing', 'completed', 'on-hold' ), 'limit' => 60, 'orderby' => 'date', 'order' => 'DESC' ) ) as $o ) {
		$t = $o->get_date_created() ? $o->get_date_created()->getTimestamp() : 0;
		foreach ( $o->get_items() as $it ) {
			$pid = $it->get_product_id();
			if ( $pid && ! isset( $seen[ $pid ] ) ) {
				$seen[ $pid ] = $t;
			}
		}
	}
	// 2) Auf eBay verkauft: vom eBay Abgleich oder vom Shop als verkauft markiert
	$q = get_posts( array(
		'post_type'      => 'product',
		'post_status'    => array( 'draft', 'private', 'trash' ),
		'posts_per_page' => 80,
		'fields'         => 'ids',
		'orderby'        => 'modified',
		'order'          => 'DESC',
		'meta_query'     => array( 'relation' => 'OR', array( 'key' => '_rk_ebay_off', 'compare' => 'EXISTS' ), array( 'key' => '_rk_shop_sold', 'compare' => 'EXISTS' ) ),
	) );
	foreach ( $q as $pid ) {
		if ( ! isset( $seen[ $pid ] ) ) {
			$seen[ $pid ] = (int) get_post_modified_time( 'U', true, $pid );
		}
	}
	arsort( $seen );
	$out = array();
	foreach ( $seen as $pid => $t ) {
		$p = wc_get_product( $pid );
		// Nur zeigen, was wirklich weg ist: noch kaufbare Karten nie als verkauft
		if ( ! $p || ! $p->get_image_id() || ( 'publish' === $p->get_status() && $p->is_in_stock() ) ) {
			continue;
		}
		$out[] = array( 'name' => $p->get_name(), 'img' => $p->get_image( 'medium', array( 'loading' => 'lazy', 'alt' => '' ) ) );
		if ( count( $out ) >= 40 ) {
			break;
		}
	}
	set_transient( 'rk_sold_pool2', $out, 3 * HOUR_IN_SECONDS );
	return $out;
}

// Ersatz, wenn zu wenig verkauft wurde: taeglich wechselnde Karten, die noch zu haben sind
function rk_fokus_items( $n = 6 ) {
	$key = 'rk_fokus_' . gmdate( 'Ymd' );
	$out = get_transient( $key );
	if ( is_array( $out ) ) {
		return $out;
	}
	$ids = wc_get_products( array( 'status' => 'publish', 'stock_status' => 'instock', 'limit' => -1, 'return' => 'ids' ) );
	mt_srand( (int) gmdate( 'Ymd' ) );
	shuffle( $ids );
	mt_srand();
	$out = array();
	foreach ( $ids as $id ) {
		$p = wc_get_product( $id );
		if ( ! $p || ! $p->get_image_id() ) {
			continue;
		}
		$out[] = array( 'name' => $p->get_name(), 'img' => $p->get_image( 'medium', array( 'loading' => 'lazy', 'alt' => '' ) ), 'url' => get_permalink( $id ) );
		if ( count( $out ) >= $n ) {
			break;
		}
	}
	set_transient( $key, $out, DAY_IN_SECONDS );
	return $out;
}

function rk_sold_strip_html() {
	$items = rk_sold_items( 6 );
	$fokus = count( $items ) < 4;
	if ( $fokus ) {
		$items = rk_fokus_items( 6 );
		if ( count( $items ) < 4 ) {
			return '';
		}
	}
	$o = '<style>.rk-sold{background:#0b0b0b;border-top:1px solid rgba(255,255,255,.12);padding:56px 0 50px;color:#fff}.rk-sold__in{width:min(1100px,calc(100% - 40px));margin:0 auto}.rk-sold__k{font-family:var(--rk-mono,monospace);font-size:13px;letter-spacing:.1em;text-transform:uppercase;color:var(--rk-red,#ff3b30);margin:0 0 10px}.rk-sold__h{font-family:"Barlow Condensed",sans-serif;font-weight:800;font-size:clamp(32px,5vw,54px);line-height:.95;text-transform:uppercase;margin:0 0 8px}.rk-sold__s{opacity:.7;font-size:15px;margin:0 0 24px}.rk-sold__g{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:14px}.rk-sold__g li{position:relative;border:1px solid rgba(255,255,255,.14);background:#111;padding:10px}.rk-sold__img{display:block;position:relative;aspect-ratio:3/4;overflow:hidden;background:#0b0b0b}.rk-sold__img img{position:absolute;inset:0;width:100%!important;height:100%!important;object-fit:contain!important;filter:grayscale(1) brightness(.6)}.rk-sold__tag{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%) rotate(-12deg);background:var(--rk-red,#ff3b30);color:#fff;font-family:"Barlow Condensed",sans-serif;font-weight:800;font-size:22px;letter-spacing:.08em;padding:2px 12px;text-transform:uppercase}.rk-sold__n{font-size:12px;line-height:1.3;margin-top:8px;opacity:.7;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}</style><section class="rk-sold" aria-label="Zuletzt verkauft"><div class="rk-sold__in"><p class="rk-sold__k">Weg</p><h2 class="rk-sold__h">Zuletzt verkauft<span style="color:var(--rk-red,#ff3b30)">.</span></h2><p class="rk-sold__s">Jede Karte gibt es nur einmal. Diese hier haben schon einen neuen Besitzer.</p><ul class="rk-sold__g">';
	foreach ( $items as $it ) {
		$inner = '<span class="rk-sold__img">' . $it['img'] . '<span class="rk-sold__tag">' . ( $fokus ? 'Noch da' : 'Verkauft' ) . '</span></span><div class="rk-sold__n">' . esc_html( $it['name'] ) . '</div>';
		$o .= '<li>' . ( ! empty( $it['url'] ) ? '<a href="' . esc_url( $it['url'] ) . '" style="color:inherit;text-decoration:none;display:block">' . $inner . '</a>' : $inner ) . '</li>';
	}
	if ( $fokus ) {
		$o = str_replace( array( '>Weg<', 'aria-label="Zuletzt verkauft"', 'Zuletzt verkauft<span', 'Jede Karte gibt es nur einmal. Diese hier haben schon einen neuen Besitzer.' ), array( '>Heute<', 'aria-label="Heute im Fokus"', 'Heute im Fokus<span', 'Jeden Tag andere Karten aus dem Shop. Jede gibt es nur einmal.' ), $o );
	}
	return $o . '</ul></div></section>';
}

add_filter( 'render_block', function ( $content ) {
	static $done = false;
	if ( $done || ! is_front_page() ) {
		return $content;
	}
	$needle = '<section class="rk-rv"';
	if ( false !== strpos( $content, $needle ) ) {
		$done = true;
		return str_replace( $needle, rk_sold_strip_html() . $needle, $content );
	}
	return $content;
}, 10 );

/* ------------------------------------------------------------------
 * Kassenwaechter: prueft jede Stunde, ob die Kasse fuer Gaeste sauber
 * ausgeliefert wird, und schickt eine Mail, wenn sie kaputt ist und
 * wenn sie wieder laeuft. Test von Hand als Admin: /?rk_kasse_test=1
 * ------------------------------------------------------------------ */
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'rk_kasse_check' ) ) {
		wp_schedule_event( time() + 300, 'hourly', 'rk_kasse_check' );
	}
	if ( isset( $_GET['rk_kasse_test'] ) && current_user_can( 'manage_options' ) ) {
		$r = rk_kasse_check_run( true );
		wp_die( '<h2>Kassenwächter</h2><p>' . esc_html( $r['ok'] ? 'Alles OK: ' : 'FEHLER: ' ) . esc_html( implode( ' · ', $r['info'] ) ) . '</p>', 'Kassenwächter', array( 'response' => 200 ) );
	}
} );
add_action( 'rk_kasse_check', 'rk_kasse_check_run' );

function rk_kasse_check_run( $manual = false ) {
	$info = array();
	$ok   = true;
	$ids  = function_exists( 'wc_get_products' ) ? wc_get_products( array( 'status' => 'publish', 'stock_status' => 'instock', 'limit' => 1, 'return' => 'ids', 'orderby' => 'date', 'order' => 'DESC' ) ) : array();
	if ( empty( $ids ) ) {
		return array( 'ok' => true, 'info' => array( 'kein Produkt auf Lager, Prüfung übersprungen' ) );
	}
	$args = array( 'timeout' => 25, 'redirection' => 0, 'headers' => array( 'Cache-Control' => 'no-cache' ) );
	$add  = wp_remote_get( add_query_arg( array( 'add-to-cart' => $ids[0], 'rk_check' => time() ), home_url( '/' ) ), $args );
	if ( is_wp_error( $add ) ) {
		$ok = false;
		$info[] = 'Startseite nicht erreichbar: ' . $add->get_error_message();
	} else {
		$args['cookies'] = wp_remote_retrieve_cookies( $add );
		$res  = wp_remote_get( add_query_arg( 'rk_check', time(), wc_get_checkout_url() ), $args );
		if ( is_wp_error( $res ) ) {
			$ok = false;
			$info[] = 'Kasse nicht erreichbar: ' . $res->get_error_message();
		} else {
			$code = wp_remote_retrieve_response_code( $res );
			$body = wp_remote_retrieve_body( $res );
			$info[] = 'HTTP ' . $code;
			if ( 200 !== (int) $code ) {
				$ok = false;
				$info[] = 'Kasse liefert keinen Status 200 (Weiterleitung oder Fehler)';
			}
			$tag = preg_match( '/<div[^>]*data-block-name="woocommerce\/checkout"[^>]*>/', $body, $m ) ? $m[0] : '';
			if ( '' === $tag || false === strpos( $tag, 'wp-block-woocommerce-checkout' ) ) {
				$ok = false;
				$info[] = 'Kassen-Block ohne Kennzeichen, die Kasse lädt dann nicht';
			} else {
				$info[] = 'Kassen-Block OK';
			}
			if ( false === strpos( $body, 'checkout-frontend' ) ) {
				$ok = false;
				$info[] = 'Kassen-Skript fehlt';
			} else {
				$info[] = 'Kassen-Skript OK';
			}
		}
	}
	$was = get_option( 'rk_kasse_status', 'ok' );
	$now = $ok ? 'ok' : 'kaputt';
	if ( ! $manual && $was !== $now ) {
		$to   = array( 'marweber10051986@gmail.com', get_option( 'admin_email' ) );
		$subj = $ok ? 'Rookie Business: Kasse läuft wieder' : 'ACHTUNG Rookie Business: Kasse ist kaputt';
		$text = ( $ok ? "Die Kasse auf rookie-business.de funktioniert wieder.\n\n" : "Die Kasse auf rookie-business.de funktioniert gerade nicht. Kunden können nicht bestellen.\n\n" )
			. 'Prüfung: ' . implode( ' · ', $info ) . "\n\nKasse: " . wc_get_checkout_url() . "\nGeprüft: " . wp_date( 'd.m.Y H:i' );
		wp_mail( array_unique( array_filter( $to ) ), $subj, $text );
	}
	if ( ! $manual ) {
		update_option( 'rk_kasse_status', $now, false );
	}
	update_option( 'rk_kasse_last', wp_date( 'd.m.Y H:i' ) . ' ' . $now . ': ' . implode( ' · ', $info ), false );
	return array( 'ok' => $ok, 'info' => $info );
}

/* Verpackung nach Preis: 0,80 € Karten in Penny Sleeve + Team Bag, alles andere Penny Sleeve + Toploader. Greift bei jedem Speichern. */
add_action( 'woocommerce_before_product_object_save', function ( $p ) {
	$preis = (float) $p->get_regular_price();
	if ( $preis <= 0 ) {
		return;
	}
	$tl = 'Penny Sleeve und Toploader im gepolsterten';
	$tb = 'Penny Sleeve und Team Bag im gepolsterten';
	list( $von, $nach ) = $preis <= 0.80 ? array( $tl, $tb ) : array( $tb, $tl );
	foreach ( array( 'description', 'short_description' ) as $f ) {
		$t = $p->{"get_$f"}( 'edit' );
		if ( $t && false !== strpos( $t, $von ) ) {
			$p->{"set_$f"}( str_replace( $von, $nach, $t ) );
		}
	}
} );

/* Ratgeber Checklisten: Spalte "Im Shop" live aus dem Bestand füllen.
   Im Seiteninhalt: <div class="rk-cl" data-rkcl="pa_serie-slug|kategorie-slug|jahr"> ... <td class="rk-cl-shop" data-nr="301" data-k="mendoza"></td>
   data-k = Nachname in Kleinbuchstaben ohne Sonderzeichen (leer = jede Karte mit der Nummer). */
function rk_cl_map( $serie, $kat, $jahr ) {
	$key = 'rkcl_' . md5( $serie . $kat . $jahr ) . '_' . get_option( 'rkcl_v', 1 );
	$map = get_transient( $key );
	if ( false !== $map ) {
		return $map;
	}
	$map = array();
	$ids = get_posts( array(
		'post_type'      => 'product',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'tax_query'      => array(
			array( 'taxonomy' => 'pa_serie', 'field' => 'slug', 'terms' => $serie ),
			array( 'taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => $kat ),
		),
	) );
	$teams = 'Arizona Cardinals|Atlanta Falcons|Baltimore Ravens|Buffalo Bills|Carolina Panthers|Chicago Bears|Cincinnati Bengals|Cleveland Browns|Dallas Cowboys|Denver Broncos|Detroit Lions|Green Bay Packers|Houston Texans|Indianapolis Colts|Jacksonville Jaguars|Kansas City Chiefs|Las Vegas Raiders|Los Angeles Chargers|Los Angeles Rams|Miami Dolphins|Minnesota Vikings|New England Patriots|New Orleans Saints|New York Giants|New York Jets|Philadelphia Eagles|Pittsburgh Steelers|San Francisco 49ers|Seattle Seahawks|Tampa Bay Buccaneers|Tennessee Titans|Washington Commanders|FC Bayern München|Bayer 04 Leverkusen|SV Werder Bremen|RB Leipzig|Eintracht Frankfurt|1\. FSV Mainz 05|VfB Stuttgart|FC Schalke 04|Borussia Dortmund|TSG Hoffenheim|SG Dynamo Dresden|SC Freiburg|1\. FC Köln|Eintracht Braunschweig|1\. FC Union Berlin|FC Energie Cottbus|Borussia Mönchengladbach|1\. FC Kaiserslautern|VfL Bochum 1848|Hamburger SV|SV Darmstadt 98|FC Augsburg|1\. FC Nürnberg|1\. FC Magdeburg|VfL Wolfsburg|VfL Osnabrück|FC St\. Pauli|Holstein Kiel|SpVgg Greuther Fürth|SC Paderborn 07|1\. FC Heidenheim 1846|Hannover 96|DSC Arminia Bielefeld|SV Elversberg|Karlsruher SC|Hertha BSC';
	foreach ( $ids as $id ) {
		$t = html_entity_decode( get_the_title( $id ), ENT_QUOTES );
		if ( false === strpos( $t, $jahr ) || ! preg_match( '/#(\d+)\s(.*)$/', $t, $m ) ) {
			continue;
		}
		$p = wc_get_product( $id );
		if ( ! $p || ! $p->is_in_stock() ) {
			continue;
		}
		$l = preg_replace( '/\s*' . preg_quote( $jahr, '/' ) . '\S*\s.*$/', '', $m[2] );
		$l = preg_replace( '/(?<![\pL\d])(' . $teams . ')(?![\pL\d])/u', '', $l );
		$l = preg_replace( '/\b(AFC|NFC)\b.*\bLeaders\b/', '', $l );
		$l = trim( preg_replace( '/\s+/', ' ', $l ) );
		$v = trim( (string) $p->get_attribute( 'Variante' ) );
		if ( '' === $l && '' !== $v && 'Base' !== $v ) {
			$l = $v;
		}
		$map[ (int) $m[1] ][] = array(
			'k' => preg_replace( '/[^a-z]/', '', strtolower( remove_accents( $t ) ) ),
			'u' => get_permalink( $id ),
			'l' => '' === $l ? 'Base' : $l,
			'p' => (float) $p->get_price(),
		);
	}
	set_transient( $key, $map, HOUR_IN_SECONDS );
	return $map;
}

add_filter( 'the_content', function ( $c ) {
	if ( false === strpos( $c, 'rk-cl-shop' ) || ! preg_match( '/data-rkcl="([^"|]+)\|([^"|]+)\|(\d{4})"/', $c, $m ) || ! function_exists( 'wc_get_product' ) ) {
		return $c;
	}
	do_action( 'litespeed_tag_add', 'rkcl' );
	$map   = rk_cl_map( $m[1], $m[2], $m[3] );
	$found = 0;
	$c     = preg_replace_callback( '/<td class="rk-cl-shop" data-nr="(\d+)" data-k="([a-z]*)"><\/td>/', function ( $x ) use ( $map, &$found ) {
		$items = array();
		foreach ( isset( $map[ (int) $x[1] ] ) ? $map[ (int) $x[1] ] : array() as $i ) {
			if ( '' === $x[2] || false !== strpos( $i['k'], $x[2] ) ) {
				$items[] = $i;
			}
		}
		if ( ! $items ) {
			return '<td class="rk-cl-shop"><a class="rk-cl-such" href="/suchauftrag/">Suchauftrag</a></td>';
		}
		$found++;
		usort( $items, function ( $a, $b ) {
			return $a['p'] <=> $b['p'];
		} );
		$out = array();
		foreach ( $items as $i ) {
			$out[] = '<a href="' . esc_url( $i['u'] ) . '">' . esc_html( $i['l'] ) . ' <b>' . esc_html( number_format( $i['p'], 2, ',', '.' ) . ' €' ) . '</b></a>';
		}
		return '<td class="rk-cl-shop rk-cl-da">' . implode( '', $out ) . '</td>';
	}, $c );
	return str_replace( '<span class="rk-cl-count"></span>', '<span class="rk-cl-count">' . (int) $found . '</span>', $c );
}, 20 );

/* Bestand geändert: Checklisten neu berechnen und Seitencache der Checklisten leeren */
function rk_cl_bump() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	update_option( 'rkcl_v', time(), false );
	do_action( 'litespeed_purge', 'rkcl' );
}
add_action( 'woocommerce_update_product', 'rk_cl_bump' );
add_action( 'woocommerce_new_product', 'rk_cl_bump' );
add_action( 'woocommerce_product_set_stock', 'rk_cl_bump' );
add_action( 'woocommerce_product_set_stock_status', 'rk_cl_bump' );
add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( 'product' === $post->post_type && $new !== $old ) {
		rk_cl_bump();
	}
}, 10, 3 );

/* ===== Ratgeber Layout: Titelbild, Autorenzeile, Shop Karten, Weiterlesen, Übersicht als Kacheln ===== */
define( 'RK_RG_HUB', 3107 );

function rk_rg_is_article( $id = 0 ) {
	$id = $id ? $id : get_the_ID();
	return $id && 'page' === get_post_type( $id ) && RK_RG_HUB === (int) wp_get_post_parent_id( $id ) && 'publish' === get_post_status( $id );
}
function rk_rg_is_any() {
	return is_page() && ( RK_RG_HUB === get_queried_object_id() || RK_RG_HUB === (int) wp_get_post_parent_id( get_queried_object_id() ) );
}
function rk_rg_minutes( $id ) {
	$t = wp_strip_all_tags( preg_replace( '/<(style|script|table)[^>]*>.*?<\/\1>/s', '', get_post_field( 'post_content', $id ) ) );
	return max( 2, (int) ceil( str_word_count( $t, 0, 'äöüÄÖÜß' ) / 210 ) );
}
function rk_rg_tag( $slug ) {
	if ( false !== strpos( $slug, 'checkliste' ) ) {
		return 'Checkliste';
	}
	if ( preg_match( '/kaufen|-vs-/', $slug ) ) {
		return 'Kaufberatung';
	}
	if ( preg_match( '/lagern|zustand|graden/', $slug ) ) {
		return 'Pflege und Zustand';
	}
	if ( false !== strpos( $slug, 'pokemon' ) ) {
		return 'Pokémon';
	}
	return 'Grundlagen';
}
function rk_rg_children() {
	return get_posts( array( 'post_type' => 'page', 'post_parent' => RK_RG_HUB, 'post_status' => 'publish', 'posts_per_page' => 50, 'orderby' => array( 'menu_order' => 'ASC', 'date' => 'DESC' ) ) );
}
function rk_rg_card( $p, $big = false ) {
	$img = get_the_post_thumbnail_url( $p, $big ? 'large' : 'medium_large' );
	$out = '<a class="rk-rg-card' . ( $big ? ' rk-rg-card--big' : '' ) . '" href="' . esc_url( get_permalink( $p ) ) . '">';
	if ( $img ) {
		$out .= '<span class="rk-rg-card__img"><img src="' . esc_url( $img ) . '" alt="' . esc_attr( get_the_title( $p ) ) . '" loading="lazy" decoding="async" width="1200" height="675"></span>';
	}
	$out .= '<span class="rk-rg-card__body"><span class="rk-rg-tag">' . esc_html( rk_rg_tag( $p->post_name ) ) . '</span>';
	$out .= '<span class="rk-rg-card__title">' . esc_html( get_the_title( $p ) ) . '</span>';
	if ( has_excerpt( $p ) ) {
		$out .= '<span class="rk-rg-card__txt">' . esc_html( wp_trim_words( get_the_excerpt( $p ), $big ? 40 : 22 ) ) . '</span>';
	}
	$out .= '<span class="rk-rg-card__meta">' . rk_rg_minutes( $p->ID ) . ' Min Lesezeit <i>→</i></span></span></a>';
	return $out;
}

/* Shop Karten zum Thema: [rk_karten suche="Rookie|Refractor" serie="topps-flagship" kat="nfl" n="4" sort="preis|neu|zufall" titel="..."] */
add_shortcode( 'rk_karten', function ( $a ) {
	$a = shortcode_atts( array( 'suche' => '', 'serie' => '', 'kat' => '', 'n' => 4, 'sort' => 'preis', 'min' => 0, 'titel' => '', 'link' => '', 'linktext' => 'Alle ansehen' ), $a );
	if ( ! function_exists( 'wc_get_product' ) ) {
		return '';
	}
	do_action( 'litespeed_tag_add', 'rkcl' );
	$key   = 'rkrg2_' . md5( wp_json_encode( $a ) . gmdate( 'Ymd' ) ) . '_' . get_option( 'rkcl_v', 1 );
	$items = get_transient( $key );
	if ( false === $items ) {
		global $wpdb;
		$where = array();
		foreach ( array_filter( array_map( 'trim', explode( '|', $a['suche'] ) ) ) as $s ) {
			$where[] = $wpdb->prepare( 'post_title LIKE %s', '%' . $wpdb->esc_like( $s ) . '%' );
		}
		$sql = "SELECT ID FROM {$wpdb->posts} WHERE post_type='product' AND post_status='publish'" . ( $where ? ' AND (' . implode( ' OR ', $where ) . ')' : '' ) . ' ORDER BY post_date DESC LIMIT 400';
		$items = array();
		foreach ( $wpdb->get_col( $sql ) as $id ) { // phpcs:ignore
			if ( $a['serie'] && ! has_term( $a['serie'], 'pa_serie', $id ) ) {
				continue;
			}
			if ( $a['kat'] && ! has_term( $a['kat'], 'product_cat', $id ) ) {
				continue;
			}
			$p = wc_get_product( $id );
			if ( ! $p || ! $p->is_in_stock() || (float) $p->get_price() < (float) $a['min'] || ! $p->get_image_id() ) {
				continue;
			}
			$items[] = array( 'u' => get_permalink( $id ), 'n' => html_entity_decode( get_the_title( $id ), ENT_QUOTES ), 'p' => (float) $p->get_price(), 'i' => wp_get_attachment_image_url( $p->get_image_id(), 'medium' ), 'd' => get_post_time( 'U', true, $id ) );
		}
		if ( 'preis' === $a['sort'] ) {
			usort( $items, function ( $x, $y ) { return $y['p'] <=> $x['p']; } );
		} elseif ( 'zufall' === $a['sort'] ) {
			mt_srand( crc32( $key ) );
			for ( $i = count( $items ) - 1; $i > 0; $i-- ) {
				$j = mt_rand( 0, $i );
				$t = $items[ $i ];
				$items[ $i ] = $items[ $j ];
				$items[ $j ] = $t;
			}
			mt_srand();
		}
		$items = array_slice( $items, 0, max( 1, (int) $a['n'] ) );
		set_transient( $key, $items, 6 * HOUR_IN_SECONDS );
	}
	if ( ! $items ) {
		return '';
	}
	$out = '<div class="rk-rg-karten">';
	if ( $a['titel'] ) {
		$out .= '<div class="rk-rg-karten__kopf"><span>' . esc_html( $a['titel'] ) . '</span>' . ( $a['link'] ? '<a href="' . esc_url( $a['link'] ) . '">' . esc_html( $a['linktext'] ) . ' →</a>' : '' ) . '</div>';
	}
	$out .= '<div class="rk-rg-karten__grid">';
	foreach ( $items as $i ) {
		$name = preg_replace( '/\s+20\d\d\s.*$/', '', $i['n'] );
		$out .= '<a class="rk-rg-karte" href="' . esc_url( $i['u'] ) . '"><span class="rk-rg-karte__img"><img src="' . esc_url( $i['i'] ) . '" alt="' . esc_attr( $i['n'] ) . '" loading="lazy" decoding="async"></span><span class="rk-rg-karte__name">' . esc_html( $name ) . '</span><span class="rk-rg-karte__preis">' . esc_html( number_format( $i['p'], 2, ',', '.' ) ) . ' €</span></a>';
	}
	return $out . '</div></div>';
} );

/* Übersicht: [rk_ratgeber_grid] */
add_shortcode( 'rk_ratgeber_grid', function () {
	$kids = rk_rg_children();
	if ( ! $kids ) {
		return '';
	}
	usort( $kids, function ( $x, $y ) {
		return strtotime( $y->post_date ) <=> strtotime( $x->post_date );
	} );
	$out = '<div class="rk-rg-grid">' . rk_rg_card( array_shift( $kids ), true );
	foreach ( $kids as $k ) {
		$out .= rk_rg_card( $k );
	}
	return $out . '</div>';
} );

/* Artikel: Titelbild und Autorenzeile davor, Shop Karten und Weiterlesen danach */
add_filter( 'the_content', function ( $c ) {
	static $busy = false;
	$id = get_the_ID();
	if ( $busy || is_admin() || ! is_page() || get_queried_object_id() !== $id || ! rk_rg_is_article( $id ) ) {
		return $c;
	}
	$busy = true;
	$img  = get_the_post_thumbnail( $id, 'large', array( 'class' => 'rk-rg-cover__img', 'loading' => 'eager', 'fetchpriority' => 'high', 'sizes' => '(max-width: 900px) 100vw, 900px' ) );
	$post = get_post( $id );
	$head = '<div class="rk-rg-kopf">';
	if ( $img ) {
		$head .= '<figure class="rk-rg-cover">' . $img . '<span class="rk-rg-tag">' . esc_html( rk_rg_tag( $post->post_name ) ) . '</span></figure>';
	}
	$head .= '<div class="rk-rg-autor"><img src="' . esc_url( get_theme_file_uri( 'assets/img/marcel.webp' ) ) . '" alt="Marcel Weber" width="44" height="44"><span><b>Marcel Weber</b> Sammler und Händler, seit über 6 Jahren im Kartenbusiness</span><span class="rk-rg-autor__meta">' . rk_rg_minutes( $id ) . ' Min Lesezeit · Stand ' . esc_html( get_the_modified_date( 'd.m.Y', $id ) ) . '</span></div></div>';
	$c = preg_replace( '/<p>/', '<p class="rk-rg-lead">', $c, 1 );

	$more  = array();
	$kids  = rk_rg_children();
	$ids   = wp_list_pluck( $kids, 'ID' );
	$pos   = array_search( $id, $ids, true );
	for ( $i = 1; $i <= count( $kids ) && count( $more ) < 3; $i++ ) {
		$k = $kids[ ( $pos + $i ) % count( $kids ) ];
		if ( $k->ID !== $id ) {
			$more[] = rk_rg_card( $k );
		}
	}
	$foot  = '<div class="rk-rg-fuss"><div class="rk-rg-cta"><div><b>Deine Karte ist nicht dabei?</b><span>Sag uns, was du suchst. Wir melden uns, sobald wir sie haben.</span></div><a class="rk-rg-btn" href="/suchauftrag/">Suchauftrag aufgeben</a></div>';
	$foot .= $more ? '<h2 class="rk-rg-weiter">Weiterlesen</h2><div class="rk-rg-grid rk-rg-grid--3">' . implode( '', $more ) . '</div>' : '';
	$foot .= '<p class="rk-rg-zurueck"><a href="/ratgeber/">← Alle Ratgeber</a></p></div>';
	$busy  = false;
	return $head . '<div class="rk-rg-body">' . $c . '</div>' . $foot;
}, 25 );

add_action( 'wp_head', function () {
	if ( ! rk_rg_is_any() ) {
		return;
	}
	?>
<style id="rk-ratgeber">
.rk-rg-tag{display:inline-block;font:600 12px/1 "Barlow Condensed",Impact,sans-serif;letter-spacing:.12em;text-transform:uppercase;color:#0a0a0a;background:#2ee6d6;padding:6px 9px}
.rk-rg-kopf{max-width:900px!important;margin:0 auto 34px!important}
.rk-rg-cover{position:relative;margin:0 0 18px!important;border:1px solid rgba(255,255,255,.08);overflow:hidden;background:#111}
.rk-rg-cover img{display:block;width:100%;height:auto;aspect-ratio:16/9;object-fit:cover}
.rk-rg-cover .rk-rg-tag{position:absolute;left:16px;top:16px}
.rk-rg-autor{display:flex;align-items:center;gap:12px;flex-wrap:wrap;font-size:13px;line-height:1.35;padding:12px 0;border-bottom:1px solid rgba(255,255,255,.1)}
.rk-rg-autor img{width:44px;height:44px;border-radius:50%;border:2px solid #ff3b30;object-fit:cover}
.rk-rg-autor b{display:block;font-size:14px}
.rk-rg-autor span{opacity:.85}
.rk-rg-autor__meta{margin-left:auto;opacity:.6!important;white-space:nowrap}
.rk-rg-body{counter-reset:rkh}
.rk-rg-body .rk-rg-lead{font-size:clamp(17px,2vw,20px);line-height:1.6;opacity:.95;border-left:3px solid #ff3b30;padding-left:18px;margin-bottom:34px}
.rk-rg-body h2{position:relative;margin-top:2.4em!important;padding-top:14px}
.rk-rg-body h2::before{content:"";position:absolute;left:0;top:0;width:44px;height:4px;background:#ff3b30}
.rk-rg-body ul:not([class]){list-style:none;padding-left:0}
.rk-rg-body ul:not([class]) li{position:relative;padding:10px 12px 10px 34px;margin:0 0 6px;background:#121214;border:1px solid rgba(255,255,255,.07)}
.rk-rg-body ul:not([class]) li::before{content:"";position:absolute;left:13px;top:17px;width:8px;height:8px;background:#ff3b30;transform:rotate(45deg)}
.rk-rg-body table{width:100%;border-collapse:collapse;font-size:14px;margin:14px 0 24px}
.rk-rg-body th{text-align:left;font:600 15px "Barlow Condensed",Impact,sans-serif;text-transform:uppercase;letter-spacing:.04em;padding:9px 10px;border-bottom:2px solid #ff3b30}
.rk-rg-body td{padding:9px 10px;border-bottom:1px solid rgba(255,255,255,.1)}
.rk-rg-body tbody tr:nth-child(odd) td{background:rgba(255,255,255,.025)}
.rk-rg-tipp{position:relative;margin:28px 0!important;padding:18px 20px 18px 64px;background:linear-gradient(135deg,rgba(46,230,214,.12),rgba(46,230,214,.02));border:1px solid rgba(46,230,214,.35)}
.rk-rg-tipp::before{content:"!";position:absolute;left:18px;top:16px;width:30px;height:30px;border-radius:50%;background:#2ee6d6;color:#0a0a0a;font:700 20px/30px "Barlow Condensed",Impact,sans-serif;text-align:center}
.rk-rg-tipp b{display:block;font:600 18px "Barlow Condensed",Impact,sans-serif;text-transform:uppercase;letter-spacing:.04em;margin-bottom:4px}
.rk-rg-zitat{margin:34px 0!important;padding:8px 0 8px 22px;border-left:4px solid #ff3b30;font:600 clamp(22px,3vw,30px)/1.15 "Barlow Condensed",Impact,sans-serif;text-transform:uppercase}
.rk-rg-step{display:flex;align-items:center;gap:14px}
.rk-rg-step span{flex:0 0 auto;display:inline-grid;place-items:center;width:46px;height:46px;background:#ff3b30;color:#fff;font:700 26px/1 "Barlow Condensed",Impact,sans-serif}
.rk-rg-body h2.rk-rg-step::before{display:none}
.rk-rg-skala{display:grid;grid-template-columns:repeat(6,1fr);gap:4px;margin:22px 0 30px!important}
.rk-rg-skala div{padding:12px 8px 10px;text-align:center;font:600 14px/1.1 "Barlow Condensed",Impact,sans-serif;text-transform:uppercase;letter-spacing:.03em;color:#0a0a0a}
.rk-rg-skala small{display:block;font:500 11px Manrope,Arial,sans-serif;text-transform:none;letter-spacing:0;margin-top:4px;opacity:.75}
.rk-rg-vs{display:grid;grid-template-columns:1fr auto 1fr;gap:14px;align-items:stretch;margin:26px 0 34px!important}
.rk-rg-vs__seite{background:#121214;border:1px solid rgba(255,255,255,.08);padding:16px}
.rk-rg-vs__seite h3{margin:0 0 8px!important}
.rk-rg-vs__seite ul{margin:0;padding-left:18px;font-size:14px}
.rk-rg-vs .rk-rg-karten{margin:0!important;height:100%}.rk-rg-vs .rk-rg-karten__grid{grid-template-columns:1fr 1fr}
.rk-rg-vs__mitte{display:grid;place-items:center;font:700 30px "Barlow Condensed",Impact,sans-serif;color:#ff3b30}
.rk-rg-karten{margin:30px 0 38px!important;padding:18px;background:#101012;border:1px solid rgba(255,255,255,.08)}
.rk-rg-karten__kopf{display:flex;justify-content:space-between;align-items:baseline;gap:12px;margin-bottom:14px}
.rk-rg-karten__kopf span{font:600 20px "Barlow Condensed",Impact,sans-serif;text-transform:uppercase;letter-spacing:.04em}
.rk-rg-karten__kopf a{font-size:13px;color:#ff3b30;text-decoration:none;white-space:nowrap}
.rk-rg-karten__grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}
.rk-rg-karte{display:flex;flex-direction:column;color:#fff;text-decoration:none;min-width:0}.rk-rg-vs>div{min-width:0}.rk-rg-karte__img img{max-width:100%}
.rk-rg-karte__img{display:grid;place-items:center;aspect-ratio:3/4;background:radial-gradient(circle at 50% 30%,#232327,#141416);padding:10px;overflow:hidden}
.rk-rg-karte__img img{max-height:100%;width:auto;object-fit:contain;transition:transform .25s ease}
.rk-rg-karte:hover .rk-rg-karte__img img{transform:scale(1.05) rotate(-1deg)}
.rk-rg-karte__name{font-size:12.5px;line-height:1.35;margin-top:8px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;opacity:.9}
.rk-rg-karte__preis{font:700 18px "Barlow Condensed",Impact,sans-serif;color:#ff3b30;margin-top:2px}
.rk-rg-split{display:grid;grid-template-columns:1fr 1fr;gap:22px;align-items:center;margin:30px 0!important}
.rk-rg-split img{width:100%;height:auto;display:block;border:1px solid rgba(255,255,255,.08)}
.rk-rg-fuss{max-width:1180px!important;margin:50px auto 0!important}
.rk-rg-cta{display:flex;justify-content:space-between;align-items:center;gap:18px;flex-wrap:wrap;max-width:900px;margin:0 auto 46px;padding:22px 24px;background:linear-gradient(120deg,#1a0d0c,#121214 60%);border:1px solid rgba(255,59,48,.35)}
.rk-rg-cta b{display:block;font:600 24px "Barlow Condensed",Impact,sans-serif;text-transform:uppercase}
.rk-rg-cta span{font-size:14px;opacity:.8}
.rk-rg-btn{display:inline-block;background:#ff3b30;color:#fff!important;text-decoration:none!important;font:600 16px "Barlow Condensed",Impact,sans-serif;text-transform:uppercase;letter-spacing:.06em;padding:13px 22px}
.rk-rg-btn:hover{background:#fff;color:#0a0a0a!important}
.rk-rg-weiter{max-width:1180px;margin:0 auto 18px!important}
.rk-rg-zurueck{text-align:center;margin-top:30px!important}
.rk-rg-zurueck a{color:#fff;opacity:.7}
.rk-rg-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:20px;max-width:1180px!important;margin-left:auto!important;margin-right:auto!important}
.rk-rg-card{display:flex;flex-direction:column;background:#111113;border:1px solid rgba(255,255,255,.08);color:#fff;text-decoration:none;transition:transform .2s ease,border-color .2s ease}
.rk-rg-card:hover{transform:translateY(-4px);border-color:rgba(255,59,48,.6)}
.rk-rg-card__img{display:block;overflow:hidden;aspect-ratio:16/9;background:#0d0d0f}
.rk-rg-card__img img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .35s ease}
.rk-rg-card:hover .rk-rg-card__img img{transform:scale(1.04)}
.rk-rg-card__body{display:flex;flex-direction:column;gap:9px;padding:16px 18px 18px;flex:1}
.rk-rg-card__body .rk-rg-tag{align-self:flex-start}
.rk-rg-card__title{font:600 23px/1.05 "Barlow Condensed",Impact,sans-serif;text-transform:uppercase}
.rk-rg-card__txt{font-size:14px;line-height:1.5;opacity:.75}
.rk-rg-card__meta{margin-top:auto;font-size:12px;opacity:.6;display:flex;justify-content:space-between}
.rk-rg-card__meta i{font-style:normal;color:#ff3b30;opacity:1;font-size:16px}
.rk-rg-card--big{grid-column:1/-1;flex-direction:row}
.rk-rg-card--big .rk-rg-card__img{flex:0 0 58%;aspect-ratio:16/9}
.rk-rg-card--big .rk-rg-card__body{padding:28px 30px;justify-content:center}
.rk-rg-card--big .rk-rg-card__title{font-size:clamp(28px,3.2vw,42px)}
.rk-rg-card--big .rk-rg-card__txt{font-size:15px}
.rk-rg-hub-hero{position:relative;max-width:1180px!important;margin:0 auto 34px!important;min-height:300px;display:flex;align-items:flex-end;padding:34px;background-size:cover;background-position:right center;border:1px solid rgba(255,255,255,.08)}
.rk-rg-hub-hero::before{content:"";position:absolute;inset:0;background:linear-gradient(90deg,#0a0a0a 25%,rgba(10,10,10,.55) 60%,rgba(10,10,10,.1))}
.rk-rg-hub-hero>div{position:relative;max-width:520px}
.rk-rg-hub-hero b{display:block;font:600 clamp(30px,4vw,48px)/1 "Barlow Condensed",Impact,sans-serif;text-transform:uppercase;margin:12px 0 10px}
.rk-rg-hub-hero p{margin:0;opacity:.85}
.rk-rg-themen{display:flex;flex-wrap:wrap;gap:8px;max-width:1180px!important;margin:40px auto 0!important}
.rk-rg-themen a{border:1px solid rgba(255,255,255,.15);padding:9px 14px;color:#fff;text-decoration:none;font:600 15px "Barlow Condensed",Impact,sans-serif;text-transform:uppercase;letter-spacing:.05em}
.rk-rg-themen a:hover{border-color:#ff3b30;color:#ff3b30}
@media (max-width:900px){.rk-rg-grid{grid-template-columns:1fr 1fr}.rk-rg-card--big{flex-direction:column}.rk-rg-card--big .rk-rg-card__img{flex:none}.rk-rg-karten__grid{grid-template-columns:repeat(2,1fr)}}
@media (max-width:600px){.rk-rg-grid{grid-template-columns:1fr}.rk-rg-split,.rk-rg-vs{grid-template-columns:1fr}.rk-rg-vs__mitte{padding:4px}.rk-rg-skala{grid-template-columns:repeat(3,1fr)}.rk-rg-autor__meta{margin-left:0}.rk-rg-hub-hero{padding:22px;min-height:260px}.rk-rg-tipp{padding-left:20px;padding-top:58px}}
</style>
	<?php
}, 40 );


/* Mailversand: Absender und Envelope Sender fest auf shop@rookie-business.de (Hostinger lehnt sonst ab) */
add_action( 'phpmailer_init', function ( $m ) {
	$m->Sender = 'shop@rookie-business.de';
	if ( false === strpos( (string) $m->From, '@rookie-business.de' ) ) {
		$m->From     = 'shop@rookie-business.de';
		$m->FromName = 'Rookie Business';
	}
} );
add_action( 'wp_mail_failed', function ( $e ) {
	update_option( 'rk_mail_last_error', current_time( 'mysql' ) . ' ' . $e->get_error_message(), false );
} );
/* Test: /?rk_mail_test=1 als Admin, schickt eine Testmail an die Admin Adresse */
add_action( 'template_redirect', function () {
	if ( empty( $_GET['rk_mail_test'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore
		return;
	}
	nocache_headers();
	$ok = wp_mail( get_option( 'admin_email' ), 'Rookie Business Mailtest ' . current_time( 'H:i:s' ), 'Wenn du das liest, klappt der Mailversand vom Shop.' );
	wp_die( esc_html( ( $ok ? 'MAIL OK' : 'MAIL FEHLER: ' . get_option( 'rk_mail_last_error' ) ) ), 'Mailtest', array( 'response' => 200 ) );
} );


/* Versand nach Gewicht: 12 g pro Karte inklusive Penny Sleeve und Toploader.
   Deutschland versichert: 7,69 EUR bis 5 kg. EU: 14,49 EUR bis 2 kg mit Sendungsnummer. Guenstigste Versandart steht immer oben. */
function rk_versand_gramm( $contents ) {
	$g = 0;
	foreach ( (array) $contents as $it ) {
		$g += 12 * (int) $it['quantity'];
	}
	return $g;
}
add_filter( 'woocommerce_package_rates', function ( $rates, $package ) {
	$g = rk_versand_gramm( $package['contents'] );
	foreach ( $rates as $r ) {
		if ( 'flat_rate' === $r->get_method_id() && 3 === (int) $r->get_instance_id() ) {
			$r->set_cost( 7.69 );
		}
	}
	uasort( $rates, function ( $a, $b ) {
		return (float) $a->get_cost() <=> (float) $b->get_cost();
	} );
	return $rates;
}, 20, 2 );

/* ===== Versandhelfer: zeigt bei jeder Bestellung, womit sie verschickt wird =====
   12 g pro Karte inkl. Penny Sleeve und Toploader, plus Verpackung.
   Versandarten: 1 = DE Brief 1,10, 3 = DE versichert 7,69 bis 5 kg, 2 = EU 14,49 bis 2 kg mit Sendungsnummer */
function rk_vh_info( $order ) {
	if ( ! $order instanceof WC_Order ) {
		return null;
	}
	$karten = 0;
	foreach ( $order->get_items() as $it ) {
		$karten += (int) $it->get_quantity();
	}
	$inst = 0;
	$name = '';
	$mid  = '';
	foreach ( $order->get_shipping_methods() as $m ) {
		$inst = (int) $m->get_instance_id();
		$name = $m->get_name();
		$mid  = $m->get_method_id();
		break;
	}
	$land  = $order->get_shipping_country() ? $order->get_shipping_country() : $order->get_billing_country();
	$g     = 12 * $karten;
	$porto = 'https://internetmarke.deutschepost.de/';
	$dhl   = 'https://www.dhl.de/de/privatkunden/pakete-versenden/online-frankieren.html';
	$hint  = '';
	if ( 1 === $inst || 'free_shipping' === $mid ) {
		$gb = $g + 10;
		if ( $gb <= 50 ) {
			$prod = 'Kompaktbrief';
			$hint = 'bis 50 g und 1 cm dick';
		} elseif ( $gb <= 500 ) {
			$prod = 'Großbrief';
			$hint = 'bis 500 g und 2 cm dick, sonst Maxibrief';
		} elseif ( $gb <= 1000 ) {
			$prod = 'Maxibrief';
			$hint = 'bis 1000 g und 5 cm dick';
		} else {
			$prod = 'Zu schwer für einen Brief: DHL Päckchen nehmen';
			$porto = $dhl;
		}
		$pack = 'Luftpolsterumschlag, ohne Sendungsverfolgung';
	} elseif ( 3 === $inst ) {
		$gb    = $g + 150;
		$prod  = $gb <= 5000 ? 'DHL Paket 5 kg' : 'DHL Paket 10 kg (über 5 kg, Kunde hat nur 7,69 € bezahlt)';
		$pack  = 'Karton, versichert mit Sendungsverfolgung';
		$porto = $dhl;
	} elseif ( 4 === $inst ) {
		$gb   = $g + 10;
		$prod = $gb <= 1000 ? 'Maxibrief International + Tracking' : 'Maxibrief International bis 2 kg + Tracking';
		$pack = 'Luftpolsterumschlag, Sendungsnummer an den Kunden';
		if ( $gb > 2000 ) {
			$prod  = 'Zu schwer für einen Brief: DHL Päckchen International nehmen';
			$porto = $dhl;
		}
	} elseif ( 2 === $inst ) {
		$gb    = $g + 150;
		$prod  = $gb <= 2000 ? 'DHL Päckchen International' : 'DHL Paket International (über 2 kg, Kunde hat nur 14,49 € bezahlt)';
		$pack  = 'Karton, mit Sendungsnummer';
		$porto = $dhl;
	} elseif ( in_array( $land, array( 'CH', 'GB' ), true ) ) {
		$gb    = $g + 150;
		$prod  = $gb <= 2000 ? 'DHL Päckchen International mit Zollinhaltserklärung (CN22)' : 'DHL Paket International mit Zollinhaltserklärung (über 2 kg, Kunde hat nur 19,49 € bezahlt)';
		$pack  = 'Karton, versichert mit Sendungsnummer, Zollinhaltserklärung ausfüllen';
		$porto = $dhl;
	} else {
		return array( 'prod' => 'Versandart unbekannt: ' . ( $name ? $name : 'keine' ), 'pack' => '', 'hint' => '', 'gramm' => $g, 'karten' => $karten, 'land' => $land, 'link' => $porto, 'kunde' => $name );
	}
	return array( 'prod' => $prod, 'pack' => $pack, 'hint' => $hint, 'gramm' => $gb, 'karten' => $karten, 'land' => $land, 'link' => $porto, 'kunde' => $name );
}

function rk_vh_html( $order, $mail = false ) {
	$i = rk_vh_info( $order );
	if ( ! $i ) {
		return '';
	}
	$st = $mail ? 'style="border:2px solid #ff3b30;padding:12px 14px;margin:0 0 18px;font-family:Arial,sans-serif"' : 'class="rk-vh"';
	$o  = '<div ' . $st . '>';
	$o .= '<div style="font-size:11px;text-transform:uppercase;letter-spacing:.08em;color:#888">So verschickst du diese Bestellung</div>';
	$o .= '<div style="font-size:18px;font-weight:700;margin:4px 0 6px;color:#d0021b">' . esc_html( $i['prod'] ) . '</div>';
	$o .= '<div>' . (int) $i['karten'] . ' Karten, ca. ' . (int) $i['gramm'] . ' g mit Verpackung, nach ' . esc_html( $i['land'] ) . '</div>';
	if ( $i['pack'] ) {
		$o .= '<div>' . esc_html( $i['pack'] ) . '</div>';
	}
	if ( $i['hint'] ) {
		$o .= '<div style="color:#888">Grenze: ' . esc_html( $i['hint'] ) . '</div>';
	}
	$o .= '<div style="color:#888">Kunde hat gewählt: ' . esc_html( $i['kunde'] ) . '</div>';
	$o .= '<div style="margin-top:8px"><a href="' . esc_url( $i['link'] ) . '" target="_blank" rel="noopener">Jetzt frankieren →</a></div>';
	return $o . '</div>';
}

/* Kasten in der Bestellung (klassisch und HPOS) */
add_action( 'add_meta_boxes', function () {
	$screens = array( 'shop_order' );
	if ( function_exists( 'wc_get_page_screen_id' ) ) {
		$screens[] = wc_get_page_screen_id( 'shop-order' );
	}
	foreach ( array_unique( $screens ) as $s ) {
		add_meta_box( 'rk-versandhelfer', 'Versand', function ( $post_or_order ) {
			$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
			echo rk_vh_html( $order ); // phpcs:ignore
		}, $s, 'side', 'high' );
	}
} );

/* Spalte in der Bestellübersicht */
foreach ( array( 'manage_edit-shop_order_columns', 'manage_woocommerce_page_wc-orders_columns' ) as $rk_vh_f ) {
	add_filter( $rk_vh_f, function ( $cols ) {
		$new = array();
		foreach ( $cols as $k => $v ) {
			$new[ $k ] = $v;
			if ( 'order_status' === $k ) {
				$new['rk_versand'] = 'Versand';
			}
		}
		if ( ! isset( $new['rk_versand'] ) ) {
			$new['rk_versand'] = 'Versand';
		}
		return $new;
	} );
}
$rk_vh_col = function ( $col, $o ) {
	if ( 'rk_versand' !== $col ) {
		return;
	}
	$order = $o instanceof WC_Order ? $o : wc_get_order( $o );
	$i     = rk_vh_info( $order );
	if ( $i ) {
		echo '<strong>' . esc_html( $i['prod'] ) . '</strong><br><small>' . (int) $i['karten'] . ' Karten, ' . (int) $i['gramm'] . ' g</small>';
	}
};
add_action( 'manage_shop_order_posts_custom_column', $rk_vh_col, 10, 2 );
add_action( 'manage_woocommerce_page_wc-orders_custom_column', $rk_vh_col, 10, 2 );

/* In der Mail "Neue Bestellung" an dich ganz oben */
add_action( 'woocommerce_email_order_details', function ( $order, $sent_to_admin ) {
	if ( $sent_to_admin ) {
		echo rk_vh_html( $order, true ); // phpcs:ignore
	}
}, 1, 2 );

add_action( 'admin_head', function () {
	echo '<style>.rk-vh{font-size:13px;line-height:1.5}.rk-vh a{font-weight:600}</style>';
} );

// v2.1 (26.11.2026): Gratisversand ab 70 €, Kundenkonto Link, Karten verkaufen Formular.

/* Ab 70 € Warenwert: kostenloser Brief, der 1,10 € Brief wird dann ausgeblendet. */
add_filter( 'woocommerce_package_rates', function ( $rates ) {
	$free = false;
	foreach ( $rates as $r ) {
		if ( 'free_shipping' === $r->get_method_id() ) {
			$free = true;
			break;
		}
	}
	if ( $free ) {
		foreach ( $rates as $id => $r ) {
			if ( 'flat_rate' === $r->get_method_id() && 1 === (int) $r->get_instance_id() ) {
				unset( $rates[ $id ] );
			}
		}
	}
	return $rates;
}, 50 );

/* Bewertungen als Platzhalter {{bewertungen}} auf normalen Seiten. */
add_filter( 'render_block', function ( $content ) {
	if ( false !== strpos( $content, '{{bewertungen}}' ) ) {
		$content = str_replace( '{{bewertungen}}', function_exists( 'rk_ebay_reviews_html' ) ? rk_ebay_reviews_html() : '', $content );
	}
	if ( false !== strpos( $content, '{{ankauf_form}}' ) ) {
		$content = str_replace( '{{ankauf_form}}', rk_ankauf_form(), $content );
	}
	return $content;
}, 5 );

/* ===== Karten verkaufen: Formular mit Fotos, Mail an den Shop ===== */
function rk_ankauf_form() {
	$msg = '';
	if ( isset( $_GET['ankauf'] ) ) {
		$msg = 'ok' === $_GET['ankauf']
			? '<div class="rk-ak__ok" role="status"><b>Danke, deine Anfrage ist angekommen.</b> Wir schauen uns deine Karten an und melden uns per E-Mail mit einem unverbindlichen Angebot.</div>'
			: '<div class="rk-ak__err" role="alert">' . esc_html( rk_ankauf_error_text( sanitize_key( wp_unslash( $_GET['ankauf'] ) ) ) ) . '</div>';
	}
	$action = esc_url( admin_url( 'admin-post.php' ) );
	$priv   = esc_url( get_privacy_policy_url() );
	ob_start();
	?>
<div class="rk-ak" id="formular">
<?php echo $msg; // phpcs:ignore ?>
<form class="rk-ak__form" method="post" action="<?php echo $action; // phpcs:ignore ?>" enctype="multipart/form-data">
	<input type="hidden" name="action" value="rk_ankauf">
	<?php wp_nonce_field( 'rk_ankauf', 'rk_ak_nonce' ); ?>
	<fieldset class="rk-ak__step"><legend><i>1</i>Deine Karten</legend>
		<div class="rk-ak__grid">
		<label>Was möchtest du verkaufen?
			<select name="ak_art">
				<option>Einzelne Karten</option>
				<option>Eine ganze Sammlung</option>
				<option>Graded Karten (PSA, BGS, SGC)</option>
				<option>Pokémon oder andere TCG</option>
			</select>
		</label>
		<label>Ungefähre Anzahl Karten<input type="text" name="ak_anzahl" maxlength="40" placeholder="z. B. 15"></label>
		</div>
		<label class="rk-ak__file rk-ak__drop"><span class="rk-ak__dropt"><b>Fotos hochladen *</b> Vorder und Rückseite, JPG, PNG oder WEBP, bis 20 Bilder, je max. 8 MB</span>
			<input type="file" name="ak_fotos[]" accept="image/jpeg,image/png,image/webp" multiple required>
		</label>
		<label>Infos zu den Karten (optional)
			<textarea name="ak_text" rows="3" maxlength="3000" placeholder="Spieler, Set, Nummer, Zustand, Besonderheiten."></textarea>
		</label>
		<label class="rk-ak__file">Preisliste (optional) <small>PDF, CSV, XLSX oder Bild, max. 8 MB</small>
			<input type="file" name="ak_liste" accept=".pdf,.csv,.xlsx,image/jpeg,image/png,image/webp">
		</label>
	</fieldset>
	<fieldset class="rk-ak__step"><legend><i>2</i>Dein Preis</legend>
		<div class="rk-ak__grid">
		<label>Deine Wunschpreisvorstellung *
			<input type="text" name="ak_preis" required maxlength="200" placeholder="z. B. 60 € für alles oder 5 € pro Karte">
		</label>
		<label>Bevorzugte Auszahlung
			<select name="ak_zahlung">
				<option>PayPal</option>
				<option>Überweisung</option>
			</select>
		</label>
		</div>
	</fieldset>
	<fieldset class="rk-ak__step"><legend><i>3</i>Deine Kontaktdaten</legend>
		<div class="rk-ak__grid rk-ak__grid--3">
		<label>Name *<input type="text" name="ak_name" required maxlength="80" autocomplete="name"></label>
		<label>E-Mail *<input type="email" name="ak_email" required maxlength="120" autocomplete="email"></label>
		<label>Instagram (optional)<input type="text" name="ak_insta" maxlength="60" placeholder="@deinname"></label>
		</div>
	</fieldset>
	<input type="text" name="ak_web" class="rk-ak__hp" tabindex="-1" autocomplete="off" aria-hidden="true">
	<label class="rk-ak__c"><input type="checkbox" name="ak_ok" value="1" required><span>Ich bin einverstanden, dass Rookie Business meine Angaben und Fotos nutzt, um mir ein Angebot zu machen. Die Fotos werden nur per E-Mail an uns übermittelt und nicht auf der Website gespeichert. Mehr in der <a href="<?php echo $priv; // phpcs:ignore ?>">Datenschutzerklärung</a>.</span></label>
	<button type="submit">Unverbindliches Angebot anfragen</button>
</form>
</div>
	<?php
	return ob_get_clean();
}

function rk_ankauf_error_text( $code ) {
	$t = array(
		'fehlt'   => 'Bitte gib Name, E-Mail, deine Wunschpreisvorstellung und mindestens ein Foto an und bestätige die Einwilligung.',
		'mail'    => 'Bitte gib eine gültige E-Mail Adresse an.',
		'fotos'   => 'Bitte lade nur JPG, PNG oder WEBP Bilder hoch, höchstens 20 Stück und je bis 8 MB.',
		'liste'   => 'Die Preisliste muss PDF, CSV, XLSX oder ein Bild sein und darf höchstens 8 MB groß sein.',
		'zuviel'  => 'Zu viele Anfragen in kurzer Zeit. Bitte versuch es später noch einmal.',
		'senden'  => 'Die Anfrage konnte nicht verschickt werden. Bitte schreib uns direkt an shop@rookie-business.de.',
	);
	return isset( $t[ $code ] ) ? $t[ $code ] : 'Etwas ist schiefgelaufen. Bitte versuch es noch einmal.';
}

add_action( 'admin_post_nopriv_rk_ankauf', 'rk_ankauf_handle' );
add_action( 'admin_post_rk_ankauf', 'rk_ankauf_handle' );
function rk_ankauf_handle() {
	$back = wp_get_referer() ? wp_get_referer() : home_url( '/karten-verkaufen/' );
	$back = remove_query_arg( 'ankauf', $back );
	$go   = function ( $code ) use ( $back ) {
		wp_safe_redirect( add_query_arg( 'ankauf', $code, $back ) . '#formular' );
		exit;
	};
	if ( ! isset( $_POST['rk_ak_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rk_ak_nonce'] ) ), 'rk_ankauf' ) ) {
		$go( 'fehler' );
	}
	if ( ! empty( $_POST['ak_web'] ) ) {
		$go( 'ok' ); // Honeypot: Bots bekommen ein Ok, es passiert nichts.
	}
	$ip_key = 'rk_ak_' . md5( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
	$count  = (int) get_transient( $ip_key );
	if ( $count >= 5 ) {
		$go( 'zuviel' );
	}
	$name  = sanitize_text_field( wp_unslash( $_POST['ak_name'] ?? '' ) );
	$email = sanitize_email( wp_unslash( $_POST['ak_email'] ?? '' ) );
	$preis = sanitize_text_field( wp_unslash( $_POST['ak_preis'] ?? '' ) );
	if ( '' === $name || '' === $preis || empty( $_POST['ak_ok'] ) || empty( $_FILES['ak_fotos']['name'][0] ) ) {
		$go( 'fehlt' );
	}
	if ( ! is_email( $email ) ) {
		$go( 'mail' );
	}
	$insta  = sanitize_text_field( wp_unslash( $_POST['ak_insta'] ?? '' ) );
	$art    = sanitize_text_field( wp_unslash( $_POST['ak_art'] ?? '' ) );
	$anzahl = sanitize_text_field( wp_unslash( $_POST['ak_anzahl'] ?? '' ) );
	$zahl   = sanitize_text_field( wp_unslash( $_POST['ak_zahlung'] ?? '' ) );
	$text   = sanitize_textarea_field( wp_unslash( $_POST['ak_text'] ?? '' ) );

	$max   = 8 * 1024 * 1024;
	$img   = array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' );
	$tmp   = trailingslashit( get_temp_dir() ) . 'rk-ankauf-' . wp_generate_password( 12, false );
	wp_mkdir_p( $tmp );
	$files = array();
	$f     = $_FILES['ak_fotos']; // phpcs:ignore
	$n     = count( (array) $f['name'] );
	if ( $n > 20 ) {
		$go( 'fotos' );
	}
	for ( $i = 0; $i < $n; $i++ ) {
		if ( UPLOAD_ERR_OK !== (int) $f['error'][ $i ] || (int) $f['size'][ $i ] > $max ) {
			$go( 'fotos' );
		}
		$chk = wp_check_filetype_and_ext( $f['tmp_name'][ $i ], $f['name'][ $i ], $img );
		if ( empty( $chk['ext'] ) || ! @getimagesize( $f['tmp_name'][ $i ] ) ) { // phpcs:ignore
			$go( 'fotos' );
		}
		$dest = $tmp . '/foto-' . ( $i + 1 ) . '.' . $chk['ext'];
		if ( ! move_uploaded_file( $f['tmp_name'][ $i ], $dest ) ) {
			$go( 'fotos' );
		}
		$files[] = $dest;
	}
	if ( ! empty( $_FILES['ak_liste']['name'] ) ) {
		$l     = $_FILES['ak_liste']; // phpcs:ignore
		$types = $img + array( 'pdf' => 'application/pdf', 'csv' => 'text/csv', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		$chk   = wp_check_filetype_and_ext( $l['tmp_name'], $l['name'], $types );
		if ( UPLOAD_ERR_OK !== (int) $l['error'] || (int) $l['size'] > $max || empty( $chk['ext'] ) ) {
			$go( 'liste' );
		}
		$dest = $tmp . '/preisliste.' . $chk['ext'];
		if ( move_uploaded_file( $l['tmp_name'], $dest ) ) {
			$files[] = $dest;
		}
	}
	$body  = "Neue Ankauf Anfrage über rookie-business.de\n\n";
	$body .= "Name: $name\nE-Mail: $email\nInstagram: " . ( $insta ? $insta : '-' ) . "\nArt: $art\nAnzahl: " . ( $anzahl ? $anzahl : '-' ) . "\nAuszahlung: $zahl\n\n";
	$body .= "Wunschpreis: $preis\n\n";
	$body .= "Infos zu den Karten:\n" . ( $text ? $text : '-' ) . "\n\nAnhänge: " . count( $files ) . " Dateien\n";
	$ok = wp_mail( 'shop@rookie-business.de', 'Ankauf Anfrage von ' . $name, $body, array( 'Reply-To: ' . $name . ' <' . $email . '>' ), $files );
	foreach ( $files as $p ) {
		@unlink( $p ); // phpcs:ignore
	}
	@rmdir( $tmp ); // phpcs:ignore
	if ( ! $ok ) {
		$go( 'senden' );
	}
	set_transient( $ip_key, $count + 1, HOUR_IN_SECONDS );
	wp_mail(
		$email,
		'Deine Ankauf Anfrage bei Rookie Business',
		"Hallo $name,\n\ndanke für deine Anfrage. Wir haben deine Fotos bekommen und schauen uns die Karten an. Du bekommst von uns per E-Mail ein unverbindliches Angebot. Ob du es annimmst, entscheidest du.\n\nViele Grüße\nMarcel von Rookie Business\nshop@rookie-business.de",
		array( 'Reply-To: Rookie Business <shop@rookie-business.de>' )
	);
	$go( 'ok' );
}

/* Kundenkonto: Link im Header neben dem Warenkorb. */
add_filter( 'render_block', function ( $content, $block ) {
	if ( empty( $block['blockName'] ) || 'woocommerce/mini-cart' !== $block['blockName'] || ! function_exists( 'wc_get_page_permalink' ) ) {
		return $content;
	}
	$label = is_user_logged_in() ? 'Mein Konto' : 'Anmelden';
	$icon  = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>';
	return '<a class="rk-acc" href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '" aria-label="' . esc_attr( $label ) . '">' . $icon . '<span class="rk-acc__t">' . esc_html( $label ) . '</span></a>' . $content;
}, 10, 2 );


// Produktseite: Zusätzliche Informationen und Rezensionen als eingeklappte Felder (27.11.2026).
add_filter( 'render_block', function ( $content, $block ) {
	if ( 'woocommerce/product-details' !== ( $block['blockName'] ?? '' ) || ! is_product() ) {
		return $content;
	}
	$tabs = apply_filters( 'woocommerce_product_tabs', array() );
	if ( ! $tabs ) {
		return $content;
	}
	$out = '<div class="rk-acd">';
	foreach ( $tabs as $key => $tab ) {
		if ( empty( $tab['callback'] ) || ! is_callable( $tab['callback'] ) ) {
			continue;
		}
		ob_start();
		call_user_func( $tab['callback'], $key, $tab );
		$inner = ob_get_clean();
		if ( '' === trim( wp_strip_all_tags( $inner, true ) ) && false === strpos( $inner, '<form' ) ) {
			continue;
		}
		$title = wp_strip_all_tags( apply_filters( 'woocommerce_product_' . $key . '_tab_title', $tab['title'], $key ) );
		$out  .= '<details class="rk-acd__item" id="tab-' . esc_attr( $key ) . '"><summary>' . esc_html( $title ) . '</summary><div class="rk-acd__in">' . $inner . '</div></details>';
	}
	$out .= '</div>';
	$start = strpos( $content, '<div class="woocommerce-tabs' );
	$end   = false === $start ? false : strpos( $content, '<style>.rk-rel{', $start );
	if ( false === $end && false !== $start ) {
		$end = strpos( $content, '<section class="rk-rel"', $start );
	}
	if ( false === $start ) {
		return $content;
	}
	if ( false === $end ) {
		$end = strrpos( $content, '</div>' ); // nur der äußere Block bleibt
	}
	return substr( $content, 0, $start ) . $out . substr( $content, $end );
}, 20, 2 );

// Mengenrabatt beendet (27.11.2026): alten Satz aus gespeicherten Produkttexten ausblenden.
add_filter( 'the_content', function ( $c ) {
	if ( false === strpos( $c, 'Mengenrabatt' ) || ! function_exists( 'is_product' ) || ! is_product() ) {
		return $c;
	}
	return preg_replace( '/\s*[^.<>]*Mengenrabatt[^.<>]*\./u', '', $c );
}, 30 );

// v2.2 Dunkel: neue Elemente (Konto, Karten verkaufen, Ankauf) im dunklen Look (26.11.2026).
add_action( 'wp_head', function () {
	echo '<style id="rk-dunkel">' . <<<'RK_DARK'
/* v2.2 Dunkel (26.11.2026): Konto Link, Karten verkaufen, Ankauf Formular im dunklen Look */
.rk-acc{display:inline-flex;align-items:center;gap:8px;color:var(--rk-paper,#fff)!important;text-decoration:none;font-family:var(--rk-mono);font-size:var(--rk-small,13px);letter-spacing:.08em;text-transform:uppercase}
.rk-acc svg{width:18px;height:18px}
.rk-acc:hover{color:var(--rk-red)!important}
.rk-nav a,.rk-acc,.rk-header__right a{white-space:nowrap}
.rk-nav{gap:clamp(16px,1.7vw,30px)!important}
@media(max-width:1300px){.rk-acc__t{display:none}}
.rk-sell{max-width:1180px;margin:0 auto!important;padding:0 0 60px;box-sizing:border-box;color:var(--rk-paper)}
.rk-page .wp-block-post-content>.rk-sell{max-width:1180px!important;width:100%!important}
.rk-sell p{max-width:none}
.rk-sell__hero{padding:60px 0 34px;text-align:center}
.rk-sell__hero .rk-kicker{justify-content:center}
.rk-sell__h1{font-family:var(--rk-display)!important;font-weight:800;text-transform:uppercase;font-size:clamp(44px,7vw,96px)!important;line-height:.92!important;letter-spacing:0!important;margin:16px auto 20px;max-width:14ch}
.rk-sell__lead{font-size:clamp(16px,1.4vw,19px);color:#b5b5b5;max-width:62ch;margin:0 auto 28px!important;line-height:1.6}
.rk-sell__ctas{display:flex;gap:26px;justify-content:center;align-items:center;flex-wrap:wrap}
.rk-sell__trust{list-style:none;padding:0;margin:44px 0 0;display:grid;grid-template-columns:repeat(4,1fr);gap:0;border:1px solid var(--rk-line)}
.rk-sell__trust li{padding:20px 18px;text-align:left;background:var(--rk-panel)}
.rk-sell__trust li+li{border-left:1px solid var(--rk-line)}
.rk-sell__trust b{display:block;font-family:var(--rk-display);font-size:30px;font-weight:800;text-transform:uppercase;color:var(--rk-red);line-height:1}
.rk-sell__trust span{display:block;margin-top:6px;color:#b5b5b5;font-size:14px;line-height:1.45}
.rk-sell__sec{background:var(--rk-panel);border:1px solid var(--rk-line);padding:clamp(24px,4vw,46px);margin:22px 0}
.rk-sell h2,.rk-sell .rk-h2{margin-top:10px!important;margin-bottom:0!important}
.rk-sell h3{margin-top:14px!important}
.rk-sell__p{color:#b5b5b5;font-size:16px;line-height:1.7;max-width:70ch!important}
.rk-sell__steps{list-style:none;padding:0;margin:30px 0 0;display:grid;grid-template-columns:repeat(4,1fr);gap:14px}
.rk-sell__steps li{background:var(--rk-ink);border:1px solid var(--rk-line);border-top:3px solid var(--rk-red);padding:22px 20px}
.rk-sell__steps b{display:block;font-family:var(--rk-display);font-weight:800;font-size:44px;line-height:1;color:var(--rk-red)}
.rk-sell__steps h3{font-family:var(--rk-display)!important;font-weight:800;text-transform:uppercase;font-size:22px!important;line-height:1.1!important;margin:12px 0 8px}
.rk-sell__steps p{color:#b5b5b5;font-size:14.5px;line-height:1.6;margin:0}
.rk-sell__go{margin-top:28px;display:flex;justify-content:center}
.rk-sell__two{display:grid;grid-template-columns:1fr 1fr;gap:40px}
.rk-sell__chips{list-style:none;padding:0;margin:20px 0 0;display:flex;flex-wrap:wrap;gap:8px}
.rk-sell__chips li{border:1px solid var(--rk-line);padding:8px 14px;font-family:var(--rk-mono);font-size:12px;letter-spacing:.06em;text-transform:uppercase;background:var(--rk-ink)}
.rk-sell__promise{list-style:none;padding:0;margin:16px 0 0}
.rk-sell__promise li{padding:14px 0 14px 30px;border-bottom:1px solid var(--rk-line);color:#b5b5b5;line-height:1.6;position:relative}
.rk-sell__promise li::before{content:"✓";position:absolute;left:0;top:13px;color:var(--rk-red);font-weight:800}
.rk-sell__promise b{color:var(--rk-paper)}
.rk-sell__who{display:flex;gap:32px;align-items:center}
.rk-sell__img{flex:0 0 140px!important;width:140px!important;height:140px!important}
.rk-sell__faq{margin-top:20px}
.rk-sell .rk-rv{border:1px solid var(--rk-line)!important;margin:22px 0}
.rk-ak{margin-top:22px}
.rk-ak__grid{display:grid;grid-template-columns:repeat(3,1fr);gap:4px 18px}
.rk-ak label{display:flex;flex-direction:column;gap:7px;font-family:var(--rk-mono);font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#b5b5b5;margin-bottom:14px}
.rk-ak small{text-transform:none;letter-spacing:0;font-family:var(--rk-body);color:var(--rk-muted)}
.rk-ak input[type=text],.rk-ak input[type=email],.rk-ak input[type=number],.rk-ak select,.rk-ak textarea{width:100%;box-sizing:border-box;background:var(--rk-ink)!important;color:var(--rk-paper)!important;border:1px solid #3a3a3a!important;border-radius:0!important;padding:13px 14px!important;font:15px var(--rk-body)!important;text-transform:none;letter-spacing:0}
.rk-ak textarea{min-height:130px}
.rk-ak input:focus,.rk-ak select:focus,.rk-ak textarea:focus{outline:none;border-color:var(--rk-red)!important}
.rk-ak__file input{padding:14px!important;background:var(--rk-ink)!important;border:1px dashed #4a4a4a!important;color:#b5b5b5;font:14px var(--rk-body);text-transform:none;letter-spacing:0}
.rk-ak .rk-ak__c{flex-direction:row;align-items:flex-start;gap:10px;font-family:var(--rk-body);font-size:14px;text-transform:none;letter-spacing:0;color:#b5b5b5;line-height:1.5}
.rk-ak .rk-ak__c input{margin-top:3px;width:18px;height:18px;flex:none;accent-color:var(--rk-red)}
.rk-ak button{margin-top:8px;background:var(--rk-red);color:#fff;border:0;border-radius:0;padding:17px 36px;font:500 var(--rk-small,14px) var(--rk-mono);letter-spacing:.08em;text-transform:uppercase;cursor:pointer}
.rk-ak button:hover{background:var(--rk-paper);color:var(--rk-ink)}
.rk-ak__hp{position:absolute!important;left:-9999px!important;width:1px;height:1px;opacity:0}
.rk-ak__ok,.rk-ak__err{padding:16px 18px;margin:0 0 20px;font-size:15px;line-height:1.5;border:1px solid}
.rk-ak__ok{border-color:#2ecc71;background:rgba(46,204,113,.08)}
.rk-ak__err{border-color:var(--rk-red);background:rgba(255,59,48,.08)}
@media(max-width:900px){.rk-sell__trust,.rk-sell__steps{grid-template-columns:1fr 1fr}.rk-sell__trust li:nth-child(3){border-left:0}.rk-sell__trust li:nth-child(n+3){border-top:1px solid var(--rk-line)}.rk-sell__two{grid-template-columns:1fr}.rk-ak__grid{grid-template-columns:1fr}.rk-sell__who{flex-direction:column;align-items:flex-start}}
@media(max-width:560px){.rk-sell__trust,.rk-sell__steps{grid-template-columns:1fr}.rk-sell__trust li+li{border-left:0;border-top:1px solid var(--rk-line)}}
/* Footer: Das Prinzip, Über den Shop, Häufige Fragen (26.11.2026) */
.rk-fx{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:48px;margin:48px 0 0;padding:40px 0 0;border-top:1px solid var(--rk-line)}
.rk-fx__h{font-family:var(--rk-display);font-weight:800;text-transform:uppercase;font-size:26px;line-height:1.02;margin:12px 0 14px;color:var(--rk-paper)}
.rk-fx__p{color:var(--rk-muted);font-size:13px;line-height:1.7;margin:0 0 12px}
.rk-fx .rk-list li{padding:14px 0}
.rk-fx .rk-list p{max-width:none}
.rk-fx__links{display:flex;flex-wrap:wrap;gap:8px;margin:16px 0 0}
.rk-fx__links a{border:1px solid var(--rk-line);padding:6px 10px;font-family:var(--rk-mono);font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:var(--rk-paper)!important;text-decoration:none}
.rk-fx__links a:hover{border-color:var(--rk-red);color:var(--rk-red)!important}
.rk-fx .rk-faq{margin-top:12px}
.rk-fx .rk-faq__item summary{font-size:14px}
.rk-fx .rk-faq__item p{font-size:13px}
@media(max-width:1000px){.rk-fx{grid-template-columns:1fr 1fr}.rk-fx__faq{grid-column:1/-1}}
@media(max-width:640px){.rk-fx{grid-template-columns:1fr;gap:34px}}
.rk-ticker a{color:inherit!important;text-decoration:none}
.rk-ticker a:hover{color:var(--rk-red)!important}
/* Produktseite: Hinweis unter dem Preis */
.rk-pv{margin:14px 0 20px;border:1px solid var(--rk-line);border-left:3px solid var(--rk-red);background:var(--rk-panel);padding:12px 14px;display:grid;gap:8px}
.rk-pv__row{display:flex;gap:10px;align-items:flex-start;font-size:14px;line-height:1.45;color:#cfcfcf}
.rk-pv__row b{color:var(--rk-red);font-weight:700}
.rk-pv__ic{flex:none;width:22px;height:22px;display:grid;place-items:center;border:1px solid rgba(255,59,48,.55);border-radius:50%;color:var(--rk-red);font:700 12px var(--rk-mono)}
.rk-pv__more{justify-self:start;margin-top:2px;font-family:var(--rk-mono);font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:var(--rk-paper)!important;text-decoration:none;border-bottom:1px solid var(--rk-red);padding-bottom:3px}
.rk-pv__more:hover{color:var(--rk-red)!important}
/* Produktseite: eingeklappte Felder */
.rk-acd{max-width:1340px;margin:30px auto 10px;display:grid;gap:10px}
.rk-acd__item{border:1px solid var(--rk-line);background:var(--rk-panel)}
.rk-acd__item summary{cursor:pointer;list-style:none;display:flex;justify-content:space-between;align-items:center;gap:16px;padding:16px 20px;font-family:var(--rk-mono);font-size:13px;letter-spacing:.08em;text-transform:uppercase;color:var(--rk-paper)}
.rk-acd__item summary::-webkit-details-marker{display:none}
.rk-acd__item summary::after{content:"+";color:var(--rk-red);font-size:22px;line-height:1;font-family:var(--rk-body)}
.rk-acd__item[open] summary::after{content:"−"}
.rk-acd__item summary:hover{color:var(--rk-red)}
.rk-acd__in{padding:0 20px 20px}
.rk-acd__in > h2:first-child,.rk-acd__in .woocommerce-Reviews-title{display:none}
/* Frisch gezogen Raster */
.rk-ng__chips{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 22px}
.rk-ng__chip{border:1px solid var(--rk-line);padding:7px 14px;font-family:var(--rk-mono);font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:var(--rk-paper)!important;text-decoration:none;background:var(--rk-ink)}
.rk-ng__chip:hover{border-color:var(--rk-red);color:var(--rk-red)!important}
.rk-ng__grid{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:16px}
.rk-ng__item a{display:flex;flex-direction:column;height:100%;box-sizing:border-box;padding:14px 14px 16px;background:var(--rk-panel);border:1px solid var(--rk-line);color:var(--rk-paper)!important;text-decoration:none;transition:border-color .15s,transform .15s}
.rk-ng__item a:hover{border-color:var(--rk-red);transform:translateY(-2px)}
.rk-ng__img{display:flex;align-items:center;justify-content:center;height:200px;margin:0 0 14px}
.rk-ng__img img{height:200px!important;max-height:200px!important;width:auto!important;max-width:100%!important;object-fit:contain;display:block;margin:0!important;aspect-ratio:226/300}
.rk-ng__set{font-size:12px;line-height:1.4;color:var(--rk-muted);display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;min-height:2.8em}
.rk-ng__name{margin-top:6px;font-size:14px;font-weight:600;line-height:1.3}
.rk-ng__name small{display:block;font-weight:400;font-size:12px;color:var(--rk-muted);margin-top:2px}
.rk-ng__rc{font-style:normal;font:700 10px var(--rk-mono);background:var(--rk-red);color:#fff;padding:1px 5px;margin-left:6px;vertical-align:2px}
.rk-ng__price{margin-top:auto;padding-top:10px;font-family:var(--rk-display);font-weight:800;font-size:20px;color:var(--rk-paper)}
.rk-ng__price del{opacity:.5;font-size:15px;margin-right:6px}
.rk-ng__price ins{text-decoration:none;color:var(--rk-red)}
@media(max-width:1150px){.rk-ng__grid{grid-template-columns:repeat(4,minmax(0,1fr))}}
@media(max-width:900px){.rk-ng__grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:640px){.rk-ng__grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.rk-ng__img{height:150px}.rk-ng__img img{height:150px!important;max-height:150px!important}.rk-ng__item a{padding:10px 10px 12px}}
/* Ligen: 5 dezente Kacheln (27.11.2026) */
.rk-lg{padding-top:90px!important;padding-bottom:28px!important}
.rk-lg > *{max-width:var(--wp--style--global--content-size,1180px);margin-left:auto!important;margin-right:auto!important}
.rk-lg + .rk-section{padding-top:56px!important}
.rk-lg__head{margin-bottom:18px}
.rk-lg__h{font-family:var(--rk-display)!important;font-weight:800;text-transform:uppercase;font-size:clamp(26px,3vw,36px)!important;line-height:1!important;margin:0!important}
.rk-lg__grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:14px}
.rk-lg__tile{position:relative;overflow:hidden;aspect-ratio:63/88;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;background:var(--rk-panel);border:1px solid var(--rk-line);color:var(--rk-paper)!important;text-decoration:none;transition:border-color .2s}
.rk-lg__bg{position:absolute;inset:0;width:100%!important;height:100%!important;object-fit:cover;opacity:.1;transition:opacity .25s,transform .4s;pointer-events:none;margin:0!important;max-width:none!important}
.rk-lg__name{position:relative;font-family:var(--rk-display);font-weight:800;text-transform:uppercase;font-size:clamp(24px,2.6vw,36px);line-height:1;letter-spacing:.01em}
.rk-lg__sub{position:relative;font-family:var(--rk-mono);font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--rk-muted)}
.rk-lg__tile:hover{border-color:var(--rk-red)}
.rk-lg__tile:hover .rk-lg__bg{opacity:.22;transform:scale(1.03)}
.rk-lg__tile:hover .rk-lg__name{color:var(--rk-red)}
.rk-lg__more{margin-top:14px;text-align:right}
@media(max-width:760px){.rk-lg__grid{grid-template-columns:none;grid-auto-flow:column;grid-auto-columns:38vw;overflow-x:auto;scroll-snap-type:x mandatory;padding-bottom:6px}.rk-lg__tile{scroll-snap-align:start}}
RK_DARK
	. '</style>'; // phpcs:ignore
}, 999 );

// v2.3 SEO und Speed (27.11.2026)
// Startseite: das Hero Hintergrundbild ist das LCP Element, deshalb früh laden.
add_action( 'wp_head', function () {
	if ( is_front_page() ) {
		echo '<link rel="preload" as="image" href="' . esc_url( content_url( '/uploads/2026/11/rookie-laden-hero.jpg' ) ) . '" fetchpriority="high">' . "\n"; // phpcs:ignore
	}
}, 1 );
// Kommentar und Kategorie Feeds: keine Links mehr im Kopf, Produkt Feeds per 301 aufs Produkt (Google crawlt sonst /produkt/.../feed/).
add_action( 'wp', function () {
	remove_action( 'wp_head', 'feed_links_extra', 3 );
} );
add_action( 'template_redirect', function () {
	if ( is_feed() && is_singular() ) {
		wp_safe_redirect( get_permalink( get_queried_object_id() ), 301 );
		exit;
	}
	if ( is_feed() && ( is_tax( 'product_cat' ) || is_tax( 'product_tag' ) ) ) {
		wp_safe_redirect( get_term_link( get_queried_object() ), 301 );
		exit;
	}
}, 1 );
// Kategorie Überschrift (H1): "NFL Karten" statt nur "NFL".
add_filter( 'get_the_archive_title', function ( $title ) {
	if ( is_tax( 'product_cat' ) ) {
		$name = single_term_title( '', false );
		return ( false === stripos( $name, 'karten' ) ) ? $name . ' Karten' : $name;
	}
	return $title;
}, 20 );

// Produktseite: Link zur passenden Set Checkliste im Ratgeber (interne Verlinkung).
add_action( 'woocommerce_single_product_summary', function () {
	global $product;
	if ( ! $product ) {
		return;
	}
	$id    = $product->get_id();
	$title = get_the_title( $id );
	$map   = array(
		array( 'topps-flagship-bundesliga', 'fussball', '2026-27 Topps Flagship Bundesliga', '/ratgeber/2026-27-topps-flagship-bundesliga-checkliste/', '2026-27 Topps Flagship Bundesliga Checkliste' ),
		array( 'topps-flagship', 'nfl', '2026 Topps Flagship', '/ratgeber/2026-topps-flagship-nfl-checkliste/', '2026 Topps Flagship NFL Checkliste' ),
	);
	foreach ( $map as $m ) {
		if ( false !== strpos( $title, $m[2] ) && has_term( $m[0], 'pa_serie', $id ) && has_term( $m[1], 'product_cat', $id ) ) {
			echo '<p class="rk-cl-hint" style="margin:6px 0 14px;font-size:14px;opacity:.85">Alle Karten des Sets mit Nummern: <a href="' . esc_url( home_url( $m[3] ) ) . '">' . esc_html( $m[4] ) . '</a></p>';
			return;
		}
	}
}, 13 );


/* Mengenrabatt Streifen auf der Startseite (04.12.2026): volle Breite direkt unter der roten
 * Kartensuche, Inhalt bündig mit den Abschnitten, Rabattstufen als Treppe. */
function rk_mr_promo() {
	if ( ! defined( 'RK_MENGENRABATT_AN' ) ) {
		return '';
	}
	$tiers = function_exists( 'rk_mr_tiers' ) ? rk_mr_tiers() : array( 15 => 20, 10 => 10, 5 => 5 );
	ksort( $tiers );
	$steps = '';
	$i     = 0;
	$last  = count( $tiers ) - 1;
	foreach ( $tiers as $min => $pct ) {
		$steps .= '<div class="rk-mrp__s rk-mrp__s--' . ( $i + 1 ) . '">'
			. ( $i === $last ? '<em class="rk-mrp__tag">Bester Deal</em>' : '' )
			. '<b>' . (int) $pct . '<i>%</i></b><span>ab ' . (int) $min . ' Karten</span></div>';
		$i++;
	}
	$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
	$css  = '<style>'
	. '.rk-mrp{position:relative;margin:0!important;background:#0b0b0b;border-bottom:1px solid var(--rk-line,#262626);overflow:hidden}'
	. '.rk-mrp::before{content:"";position:absolute;inset:0;background:repeating-linear-gradient(-55deg,rgba(255,255,255,.025) 0 2px,transparent 2px 18px);pointer-events:none}'
	. '.rk-mrp__in{position:relative;max-width:1340px;margin:0 auto;padding:40px var(--rk-pad,20px) 0;box-sizing:content-box;display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.35fr);gap:48px;align-items:end}'
	. '.rk-mrp__txt{padding-bottom:40px}'
	. '.rk-mrp__k{display:flex;align-items:center;gap:8px;margin:0 0 14px;font-family:var(--rk-mono);font-size:12px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:var(--rk-red,#ff3b30)}'
	. '.rk-mrp__k::before{content:"";width:7px;height:7px;background:var(--rk-red,#ff3b30)}'
	. '.rk-mrp__h{font-family:var(--rk-display)!important;font-weight:800;text-transform:uppercase;font-size:clamp(38px,4.6vw,66px)!important;line-height:.9!important;letter-spacing:-.005em;margin:0 0 14px!important;color:#fff!important}'
	. '.rk-mrp__h span{color:var(--rk-red,#ff3b30)}'
	. '.rk-mrp__p{margin:0 0 22px;font-size:15px;line-height:1.45;color:rgba(255,255,255,.72);max-width:38ch}'
	. '.rk-mrp__btn{display:inline-flex;align-items:center;gap:10px;background:#fff;color:#0b0b0b!important;text-decoration:none!important;font-family:var(--rk-mono);font-size:13px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;padding:15px 22px;border:2px solid #fff;transition:background .2s,color .2s}'
	. '.rk-mrp__btn:hover{background:var(--rk-red,#ff3b30);border-color:var(--rk-red,#ff3b30);color:#fff!important}'
	. '.rk-mrp__st{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;align-items:end}'
	. '.rk-mrp__s{position:relative;display:flex;flex-direction:column;justify-content:space-between;padding:18px 18px 16px;background:#161616;border:1px solid rgba(255,255,255,.14);border-bottom:0;color:#fff;transform-origin:bottom;animation:rkMrpUp .7s cubic-bezier(.2,.8,.2,1) both}'
	. '.rk-mrp__s--1{height:120px;animation-delay:.05s}.rk-mrp__s--2{height:168px;animation-delay:.15s}.rk-mrp__s--3{height:224px;animation-delay:.25s;background:var(--rk-red,#ff3b30);border-color:var(--rk-red,#ff3b30);overflow:hidden}'
	. '.rk-mrp__s--3::after{content:"";position:absolute;top:0;bottom:0;width:40%;left:-60%;background:linear-gradient(100deg,transparent,rgba(255,255,255,.28),transparent);animation:rkMrpShine 4.5s ease-in-out 1.2s infinite}'
	. '.rk-mrp__s b{font-family:var(--rk-display);font-weight:800;font-size:clamp(44px,5vw,76px);line-height:.85;letter-spacing:-.02em}'
	. '.rk-mrp__s b i{font-style:normal;font-size:.48em;margin-left:3px;vertical-align:top}'
	. '.rk-mrp__s span{font-family:var(--rk-mono);font-size:12px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;opacity:.8}'
	. '.rk-mrp__s--3 span{opacity:1}'
	. '.rk-mrp__tag{position:absolute;top:-1px;right:-1px;z-index:2;background:#fff;color:#0b0b0b;font-style:normal;font-family:var(--rk-mono);font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;padding:6px 10px}'
	. '@keyframes rkMrpUp{from{transform:scaleY(.35);opacity:0}to{transform:none;opacity:1}}'
	. '@keyframes rkMrpShine{0%,70%{left:-60%}100%{left:130%}}'
	. '@media(max-width:900px){.rk-mrp__in{grid-template-columns:1fr;gap:26px;padding-top:32px}.rk-mrp__txt{padding-bottom:0}.rk-mrp__s--1{height:92px}.rk-mrp__s--2{height:124px}.rk-mrp__s--3{height:160px}.rk-mrp__s{padding:12px 10px}.rk-mrp__s--3{padding-top:30px}.rk-mrp__s span{font-size:10px;letter-spacing:.06em}}'
	. '@media(max-width:480px){.rk-mrp__btn{width:100%;justify-content:center;box-sizing:border-box}.rk-mrp__st{gap:8px}.rk-mrp__tag{font-size:9px;padding:4px 6px;letter-spacing:.06em}}'
	. '@media(prefers-reduced-motion:reduce){.rk-mrp__s,.rk-mrp__s--3::after{animation:none}}'
	. '.rk-mrp + .rk-emp{padding-top:clamp(56px,7vw,90px)!important}'
	. '</style>';
	return $css . '<section class="rk-mrp" aria-labelledby="rk-mrp-h"><div class="rk-mrp__in">'
		. '<div class="rk-mrp__txt"><p class="rk-mrp__k">Mengenrabatt</p>'
		. '<h2 class="rk-mrp__h" id="rk-mrp-h">Je mehr Karten,<br><span>desto billiger.</span></h2>'
		. '<p class="rk-mrp__p">Pack dir den Warenkorb voll: Der Rabatt wird automatisch abgezogen, ganz ohne Code.</p>'
		. '<a class="rk-mrp__btn" href="' . esc_url( $shop ) . '">Jetzt Karten sammeln <span aria-hidden="true">→</span></a></div>'
		. '<div class="rk-mrp__st" role="list">' . str_replace( '<div class="rk-mrp__s ', '<div role="listitem" class="rk-mrp__s ', $steps ) . '</div>'
		. '</div></section>';
}

// Pokémon Mega Sale Banner auf der Startseite zwischen "Such dir deine Liga aus" und "Frisch gezogen" (27.11.2026).
function rk_mega_sale_banner() {
	$term = get_term_by( 'slug', 'pokemon-mega-sale', 'product_cat' );
	if ( ! $term || ! $term->count ) {
		return '';
	}
	$link  = get_term_link( $term );
	$cards = get_transient( 'rk_mega_cards' );
	if ( false === $cards ) {
		$cards = array();
		$ids   = function_exists( 'wc_get_products' ) ? wc_get_products( array( 'category' => array( 'pokemon-mega-sale' ), 'status' => 'publish', 'stock_status' => 'instock', 'limit' => 40, 'return' => 'ids', 'orderby' => 'rand' ) ) : array();
		foreach ( $ids as $id ) {
			if ( false === strpos( get_the_title( $id ), ' Holo ' ) ) {
				continue;
			}
			$src = get_the_post_thumbnail_url( $id, 'medium' );
			if ( $src ) {
				$cards[] = array( $src, get_the_title( $id ) );
			}
			if ( count( $cards ) >= 3 ) {
				break;
			}
		}
		set_transient( 'rk_mega_cards', $cards, 6 * HOUR_IN_SECONDS );
	}
	$imgs = '';
	foreach ( $cards as $i => $c ) {
		$imgs .= '<img class="rk-mega__card rk-mega__card--' . ( $i + 1 ) . '" src="' . esc_url( $c[0] ) . '" alt="' . esc_attr( $c[1] ) . '" width="300" height="419" loading="lazy">';
	}
	$css = '<style>'
	. '.rk-mega{max-width:var(--wp--style--global--content-size,1180px);margin:28px auto 0!important;padding:0 var(--wp--style--root--padding-right,20px);box-sizing:content-box}'
	. '.rk-mega__a{position:relative;isolation:isolate;overflow:hidden;display:grid;grid-template-columns:1.25fr 1fr;align-items:center;gap:20px;min-height:300px;padding:44px 48px;background:radial-gradient(120% 140% at 85% 50%,#ff4a3d 0%,#e3201b 45%,#a50d12 100%);color:#fff!important;text-decoration:none!important;box-shadow:0 20px 50px -20px rgba(215,25,31,.6)}'
	. '.rk-mega__a::before{content:"";position:absolute;inset:0;z-index:-1;background:repeating-linear-gradient(-55deg,rgba(255,255,255,.06) 0 2px,transparent 2px 22px)}'
	. '.rk-mega__a::after{content:"SALE";position:absolute;z-index:-1;right:-20px;bottom:-60px;font-family:var(--rk-display);font-weight:800;font-size:260px;line-height:1;letter-spacing:-.02em;color:rgba(0,0,0,.12)}'
	. '.rk-mega__kicker{display:inline-block;background:#111;color:#fff;font-family:var(--rk-mono);font-size:12px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;padding:6px 12px;transform:rotate(-2deg);margin-bottom:16px}'
	. '.rk-mega__h{font-family:var(--rk-display)!important;font-weight:800;text-transform:uppercase;font-size:clamp(40px,6vw,84px)!important;line-height:.88!important;letter-spacing:-.01em;margin:0 0 14px!important;color:#fff!important;text-shadow:0 4px 0 rgba(0,0,0,.18)}'
	. '.rk-mega__sub{font-family:var(--rk-display);font-weight:800;text-transform:uppercase;font-size:clamp(18px,2.1vw,26px);line-height:1.1;margin:0 0 22px;color:#fff}'
	. '.rk-mega__row{display:flex;flex-wrap:wrap;align-items:center;gap:14px 22px}'
	. '.rk-mega__price{display:flex;align-items:baseline;gap:12px;background:#fff;color:#d7191f;padding:8px 18px 6px;transform:rotate(-3deg);box-shadow:0 10px 24px rgba(0,0,0,.25)}'
	. '.rk-mega__price del{font-family:var(--rk-mono);font-size:18px;color:#111;opacity:.55}'
	. '.rk-mega__price b{font-family:var(--rk-display);font-weight:800;font-size:clamp(38px,4.4vw,56px);line-height:1}'
	. '.rk-mega__price small{font-family:var(--rk-mono);font-size:12px;color:#111;text-transform:uppercase;letter-spacing:.08em}'
	. '.rk-mega__btn{display:inline-flex;align-items:center;gap:10px;background:#111;color:#fff;font-family:var(--rk-mono);font-size:13px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;padding:15px 22px;border:2px solid #111;transition:background .2s,color .2s}'
	. '.rk-mega__a:hover .rk-mega__btn{background:#fff;color:#111}'
	. '.rk-mega__count{flex-basis:100%;font-family:var(--rk-mono);font-size:12px;letter-spacing:.08em;text-transform:uppercase;opacity:.85}'
	. '.rk-mega__fan{position:relative;height:280px}'
	. '.rk-mega__card{position:absolute;top:50%;left:50%;width:170px!important;height:auto!important;max-width:none!important;margin:0!important;border-radius:8px;box-shadow:0 18px 34px rgba(0,0,0,.45);transition:transform .35s ease}'
	. '.rk-mega__card--1{transform:translate(-125%,-50%) rotate(-13deg)}'
	. '.rk-mega__card--2{transform:translate(-50%,-56%) rotate(0deg);z-index:2}'
	. '.rk-mega__card--3{transform:translate(25%,-50%) rotate(13deg)}'
	. '.rk-mega__a:hover .rk-mega__card--1{transform:translate(-138%,-52%) rotate(-17deg)}'
	. '.rk-mega__a:hover .rk-mega__card--2{transform:translate(-50%,-62%) scale(1.04)}'
	. '.rk-mega__a:hover .rk-mega__card--3{transform:translate(38%,-52%) rotate(17deg)}'
	. '@media(max-width:900px){.rk-mega__a{grid-template-columns:1fr;padding:34px 26px 10px}.rk-mega__fan{height:230px}.rk-mega__card{width:140px!important}.rk-mega__a::after{font-size:170px}}'
	. '@media(max-width:480px){.rk-mega{padding:0 16px}.rk-mega__a{padding:28px 20px 6px}.rk-mega__fan{height:200px}.rk-mega__card{width:118px!important}}'
	. '.rk-mega + .rk-section{padding-top:56px!important}'
	. '@media(prefers-reduced-motion:reduce){.rk-mega__card{transition:none}}'
	. '</style>';
	return $css . '<section class="rk-mega" aria-label="Pokémon Mega Sale">'
		. '<a class="rk-mega__a" href="' . esc_url( $link ) . '">'
		. '<div class="rk-mega__txt">'
		. '<span class="rk-mega__kicker">Nur für kurze Zeit</span>'
		. '<h2 class="rk-mega__h">Pokémon<br>Mega Sale</h2>'
		. '<p class="rk-mega__sub">Alle Pokémon Karten nur 0,80 € pro Stück</p>'
		. '<div class="rk-mega__row">'
		. '<span class="rk-mega__price"><b>0,80 €</b><small>pro Karte</small></span>'
		. '<span class="rk-mega__btn">Zum Mega Sale <span aria-hidden="true">→</span></span>'
		. '<span class="rk-mega__count">' . (int) $term->count . ' japanische Karten · Holos, Reverse Holos und Rares · echte Scans</span>'
		. '</div></div>'
		. '<div class="rk-mega__fan" aria-hidden="true">' . $imgs . '</div>'
		. '</a></section>';
}
add_filter( 'render_block_core/html', function ( $content ) {
	if ( is_front_page() && false !== strpos( $content, 'rk-section rk-lg' ) && false === strpos( $content, 'rk-mega' ) ) {
		// Empfehlungen (03.12.2026, vorher Holy Grails) direkt vor "Such dir deine Liga aus", Mega Sale bleibt danach.
		$at = strpos( $content, 'rk-section rk-lg' );
		$at = strrpos( substr( $content, 0, $at ), '<section' );
		if ( false === $at ) {
			$at = 0;
		}
		$content = substr( $content, 0, $at ) . rk_mr_promo() . rk_grail_banner() . substr( $content, $at ) . rk_mega_sale_banner();
	}
	return $content;
}, 20 );

/* ------------------------------------------------------------------
 * Empfehlungen (03.12.2026, ersetzt Holy Grails): schlichter Abschnitt
 * vor "Such dir deine Liga aus". Alle Karten über 7 € (ohne Mega Sale),
 * teuerste zuerst, als langsam laufendes Karussell (Kacheln wie "Frisch gezogen").
 * Alle ansehen: /shop/?empfehlungen=1 (alter Link ?grails=1 geht weiter).
 * ------------------------------------------------------------------ */
define( 'RK_EMP_MIN', 7 );

function rk_emp_query_args( $limit ) {
	return array(
		'post_type'      => 'product',
		'post_status'    => 'publish',
		'posts_per_page' => $limit,
		'fields'         => 'ids',
		'no_found_rows'  => true,
		'meta_key'       => '_price',
		'orderby'        => 'meta_value_num',
		'order'          => 'DESC',
		'meta_query'     => array(
			'relation' => 'AND',
			array( 'key' => '_price', 'value' => RK_EMP_MIN, 'compare' => '>', 'type' => 'DECIMAL(10,2)' ),
			array( 'key' => '_stock_status', 'value' => 'instock' ),
		),
		'tax_query'      => array(
			array( 'taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => array( 'pokemon-mega-sale' ), 'operator' => 'NOT IN' ),
			array( 'taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => array( 'exclude-from-catalog' ), 'operator' => 'NOT IN' ),
		),
	);
}

function rk_emp_ids() {
	$ids = get_transient( 'rk_emp_ids' );
	if ( false === $ids ) {
		$ids = get_posts( rk_emp_query_args( 60 ) );
		set_transient( 'rk_emp_ids', $ids, HOUR_IN_SECONDS );
	}
	return (array) $ids;
}

function rk_grail_banner() {
	$products = array();
	foreach ( rk_emp_ids() as $id ) {
		$p = wc_get_product( $id );
		if ( $p && 'publish' === $p->get_status() && $p->is_in_stock() && (float) $p->get_price() > RK_EMP_MIN ) {
			$products[] = $p;
		}
	}
	if ( count( $products ) < 3 ) {
		return '';
	}
	$items = '';
	foreach ( $products as $i => $p ) {
		$items .= rk_ng_item( $p, $i + 1, 6 );
	}
	// Laufband: Satz so oft wiederholen, dass er breiter als der Bildschirm ist, dann einmal verdoppeln (nahtlose Schleife bei -50 %).
	$reps = max( 1, (int) ceil( 12 / count( $products ) ) );
	$half = str_repeat( $items, $reps );
	$copy = str_replace( '<li class="rk-ng__item">', '<li class="rk-ng__item" aria-hidden="true">', $half );
	$copy = str_replace( '<a href=', '<a tabindex="-1" href=', $copy );
	$secs = count( $products ) * $reps * 5;
	$link = add_query_arg( 'empfehlungen', '1', wc_get_page_permalink( 'shop' ) );
	$css  = '<style>'
	. '.rk-emp{padding-bottom:0!important}'
	. '.rk-emp + .rk-lg{padding-top:44px!important}'
	. '.rk-emp__car{position:relative;overflow:hidden;-webkit-mask-image:linear-gradient(90deg,transparent,#000 4%,#000 96%,transparent);mask-image:linear-gradient(90deg,transparent,#000 4%,#000 96%,transparent)}'
	. '.rk-emp__track{list-style:none;margin:0;padding:4px 0 8px;display:flex;gap:16px;width:max-content;animation:rkEmpRun var(--rk-emp-dur,120s) linear infinite}'
	. '.rk-emp__car:hover .rk-emp__track,.rk-emp__car:focus-within .rk-emp__track{animation-play-state:paused}'
	. '.rk-emp .rk-ng__item{flex:0 0 220px;min-width:0}'
	. '@keyframes rkEmpRun{from{transform:translateX(0)}to{transform:translateX(calc(-50% - 8px))}}'
	. '@media(max-width:640px){.rk-emp__track{gap:10px}.rk-emp .rk-ng__item{flex-basis:160px}.rk-emp + .rk-lg{padding-top:36px!important}@keyframes rkEmpRun{from{transform:translateX(0)}to{transform:translateX(calc(-50% - 5px))}}}'
	. '@media(prefers-reduced-motion:reduce){.rk-emp__track{animation:none}.rk-emp__car{overflow-x:auto}.rk-emp__track li[aria-hidden]{display:none}}'
	. '</style>';
	return $css . '<section class="rk-section rk-emp" aria-labelledby="rk-emp-h">'
		. '<div class="rk-section__head"><div>'
		. '<h2 class="rk-h2" id="rk-emp-h">Empfehlungen<span class="rk-red">.</span></h2>'
		. '<p class="rk-section__lead">Stars, Legenden, Rookies und seltene Parallels über ' . RK_EMP_MIN . '&nbsp;€. Jede Karte gibt es nur einmal.</p>'
		. '</div><a class="rk-link-arrow" href="' . esc_url( $link ) . '">Alle ' . count( $products ) . ' ansehen <span aria-hidden="true">↗</span></a></div>'
		. '<div class="rk-ng rk-emp__car" style="--rk-emp-dur:' . (int) $secs . 's"><ul class="rk-emp__track">' . $half . $copy . '</ul></div>'
		. '</section>';
}
add_action( 'woocommerce_update_product', function () { delete_transient( 'rk_emp_ids' ); } );
add_action( 'woocommerce_new_product', function () { delete_transient( 'rk_emp_ids' ); } );

function rk_emp_active() {
	return ! empty( $_GET['empfehlungen'] ) || ! empty( $_GET['grails'] );
}

/* /shop/?empfehlungen=1: alle Karten über 7 €, teuerste zuerst, mit eigener Überschrift. */
add_action( 'pre_get_posts', function ( $q ) {
	if ( is_admin() || ! $q->is_main_query() || ! rk_emp_active() ) return;
	if ( ! ( function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() ) ) ) return;
	$mq   = (array) $q->get( 'meta_query' );
	$mq[] = array( 'key' => '_price', 'value' => RK_EMP_MIN, 'compare' => '>', 'type' => 'DECIMAL(10,2)' );
	$q->set( 'meta_query', $mq );
	$tq   = (array) $q->get( 'tax_query' );
	$tq[] = array( 'taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => array( 'pokemon-mega-sale' ), 'operator' => 'NOT IN' );
	$q->set( 'tax_query', $tq );
	if ( empty( $_GET['orderby'] ) ) {
		$q->set( 'meta_key', '_price' );
		$q->set( 'orderby', 'meta_value_num' );
		$q->set( 'order', 'DESC' );
	}
}, 30 );
add_filter( 'woocommerce_page_title', function ( $t ) {
	return rk_emp_active() ? 'Empfehlungen' : $t;
} );
add_filter( 'get_the_archive_title', function ( $t ) {
	return ( rk_emp_active() && function_exists( 'is_shop' ) && is_shop() ) ? 'Empfehlungen' : $t;
}, 30 );
add_action( 'woocommerce_archive_description', function () {
	if ( ! rk_emp_active() ) return;
	echo '<p class="rk-emp-intro" style="max-width:640px;margin:6px 0 18px;font-size:16px;opacity:.85">Unsere Empfehlungen: alle Karten über ' . RK_EMP_MIN . ' €, die teuersten zuerst. Stars, Legenden, Rookies und seltene Parallels, jede ein Einzelstück mit echten Scans.</p>';
}, 5 );

/* ------------------------------------------------------------------
 * Speicher sparen (03.12.2026): beim Hochladen keine Riesen Zwischengrößen
 * mehr erzeugen. 1536er, 2048er und medium_large nutzt der Shop nicht
 * (Produktbild 600, Lightbox nimmt das Original, Raster 300).
 * Neue Kartenbilder lädt Claude mit 1200 px Breite als WebP hoch.
 * ------------------------------------------------------------------ */
add_filter( 'intermediate_image_sizes_advanced', function ( $sizes ) {
	unset( $sizes['1536x1536'], $sizes['2048x2048'], $sizes['medium_large'] );
	return $sizes;
} );

/* ------------------------------------------------------------------
 * IndexNow (03.12.2026): meldet neue und geänderte Seiten an Bing, Yandex,
 * Seznam, Naver (und damit DuckDuckGo, Ecosia, Yahoo, Qwant über Bing).
 * Der Schlüssel ist öffentlich gedacht, er liegt unter /4448553f369e8469667e75cf431dd331.txt
 * Alles einmal melden: POST /wp-json/rookie/v1/indexnow-all (nur Admin).
 * ------------------------------------------------------------------ */
define( 'RK_INDEXNOW_KEY', '4448553f369e8469667e75cf431dd331' );
add_action( 'init', function () {
	$path = trim( (string) parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
	if ( RK_INDEXNOW_KEY . '.txt' === $path ) {
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo RK_INDEXNOW_KEY;
		exit;
	}
}, 0 );
function rk_indexnow_send( $urls, $blocking = true ) {
	$urls = array_values( array_unique( array_filter( (array) $urls ) ) );
	if ( ! $urls ) return 0;
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$sent = 0;
	foreach ( array_chunk( $urls, 9000 ) as $chunk ) {
		$r = wp_remote_post( 'https://api.indexnow.org/indexnow', array(
			'timeout'  => $blocking ? 20 : 1,
			'blocking' => $blocking,
			'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'     => wp_json_encode( array( 'host' => $host, 'key' => RK_INDEXNOW_KEY, 'keyLocation' => home_url( '/' . RK_INDEXNOW_KEY . '.txt' ), 'urlList' => $chunk ) ),
		) );
		$sent = is_wp_error( $r ) ? -1 : (int) wp_remote_retrieve_response_code( $r );
	}
	return $sent;
}
/* Einzelne Seite melden, sobald sie veröffentlicht oder geändert wird (gebündelt pro Aufruf). */
$GLOBALS['rk_indexnow_queue'] = array();
add_action( 'save_post', function ( $id, $post ) {
	if ( wp_is_post_revision( $id ) || 'publish' !== $post->post_status ) return;
	if ( ! in_array( $post->post_type, array( 'product', 'page', 'post' ), true ) ) return;
	$GLOBALS['rk_indexnow_queue'][] = get_permalink( $id );
}, 20, 2 );
add_action( 'shutdown', function () {
	if ( ! empty( $GLOBALS['rk_indexnow_queue'] ) ) {
		rk_indexnow_send( $GLOBALS['rk_indexnow_queue'], false );
	}
} );
add_action( 'rest_api_init', function () {
	register_rest_route( 'rookie/v1', '/indexnow-all', array(
		'methods'             => 'POST',
		'permission_callback' => function () { return current_user_can( 'manage_options' ); },
		'callback'            => function () {
			$urls = array( home_url( '/' ) );
			$ids  = get_posts( array( 'post_type' => array( 'product', 'page' ), 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) );
			foreach ( $ids as $id ) $urls[] = get_permalink( $id );
			foreach ( get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true ) ) as $t ) $urls[] = get_term_link( $t );
			$urls = array_filter( $urls, 'is_string' );
			return array( 'urls' => count( $urls ), 'status' => rk_indexnow_send( $urls ) );
		},
	) );
} );

/* ------------------------------------------------------------------
 * Produktseite kompakt (11.12.2026)
 * Weniger Text: Chips unter dem Titel, kurze Vorteile Leiste, alle
 * Infos in Klappfeldern. Unterer Bereich hell statt schwarzer Kacheln.
 * Zurück zum alten Stand: RK_PDP_KOMPAKT auf false setzen.
 * ------------------------------------------------------------------ */
if ( ! defined( 'RK_PDP_KOMPAKT' ) ) {
	define( 'RK_PDP_KOMPAKT', true );
}

function rk_pdp_attr_rows( $product ) {
	$order = array( 'Spieler', 'Team', 'Liga', 'Set', 'Serie', 'Saison', 'Kartennummer', 'Variante', 'Kartenart', 'Rookie Card', 'Hersteller', 'Zustand' );
	$rows  = array();
	foreach ( $product->get_attributes() as $attr ) {
		if ( ! $attr->get_visible() ) {
			continue;
		}
		$label = wc_attribute_label( $attr->get_name(), $product );
		$val   = trim( (string) $product->get_attribute( $attr->get_name() ) );
		if ( '' !== $val ) {
			$rows[ $label ] = $val;
		}
	}
	uksort( $rows, function ( $a, $b ) use ( $order ) {
		$ia = array_search( $a, $order, true );
		$ib = array_search( $b, $order, true );
		$ia = false === $ia ? 99 : $ia;
		$ib = false === $ib ? 99 : $ib;
		return $ia <=> $ib;
	} );
	if ( isset( $rows['Set'], $rows['Serie'] ) && false !== stripos( $rows['Set'], $rows['Serie'] ) ) {
		unset( $rows['Serie'] );
	}
	if ( isset( $rows['Set'], $rows['Hersteller'] ) && false !== stripos( $rows['Set'], $rows['Hersteller'] ) ) {
		unset( $rows['Hersteller'] );
	}
	if ( isset( $rows['Variante'], $rows['Kartenart'] ) && false !== stripos( $rows['Variante'], $rows['Kartenart'] ) ) {
		unset( $rows['Kartenart'] );
	}
	if ( isset( $rows['Saison'], $rows['Set'] ) && false !== strpos( $rows['Set'], $rows['Saison'] ) ) {
		unset( $rows['Saison'] );
	}
	return $rows;
}

function rk_pdp_by_class( $xp, $cls, $ctx = null ) {
	return $xp->query( './/*[contains(concat(" ", normalize-space(@class), " "), " ' . $cls . ' ")]', $ctx );
}

function rk_pdp_frag( $doc, $html ) {
	$f = $doc->createDocumentFragment();
	$t = new DOMDocument();
	libxml_use_internal_errors( true );
	$t->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
	libxml_clear_errors();
	$root = null;
	foreach ( $t->childNodes as $n ) {
		if ( XML_ELEMENT_NODE === $n->nodeType ) {
			$root = $n;
			break;
		}
	}
	if ( $root ) {
		foreach ( iterator_to_array( $root->childNodes ) as $c ) {
			$f->appendChild( $doc->importNode( $c, true ) );
		}
	}
	return $f;
}

function rk_pdp_compact( $content ) {
	$product = wc_get_product( get_the_ID() );
	if ( ! $product || ! class_exists( 'DOMDocument' ) ) {
		return $content;
	}
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$ok = $doc->loadHTML( '<?xml encoding="utf-8"?><div id="rkx">' . $content . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
	libxml_clear_errors();
	if ( ! $ok ) {
		return $content;
	}
	$xp   = new DOMXPath( $doc );
	$root = $doc->getElementById( 'rkx' );
	$atc  = rk_pdp_by_class( $xp, 'wp-block-add-to-cart-form' )->item( 0 );
	if ( ! $root || ! $atc ) {
		return $content;
	}

	/* Beschreibung: Kartendetails, Zustand und Versand stehen gleich in eigenen Feldern, also raus */
	$desc_html = '';
	$more_node = null;
	$desc      = rk_pdp_by_class( $xp, 'rk-product-desc' )->item( 0 );
	if ( $desc ) {
		$more_node = rk_pdp_by_class( $xp, 'rk-more', $desc )->item( 0 );
		if ( $more_node ) {
			$more_node->parentNode->removeChild( $more_node );
		}
		$skip = false;
		foreach ( iterator_to_array( $desc->childNodes ) as $n ) {
			if ( XML_ELEMENT_NODE !== $n->nodeType ) {
				continue;
			}
			$cls = (string) $n->getAttribute( 'class' );
			if ( false !== strpos( $cls, 'rk-label' ) ) {
				continue;
			}
			$tag = strtolower( $n->nodeName );
			if ( in_array( $tag, array( 'h2', 'h3', 'h4' ), true ) ) {
				$h    = trim( $n->textContent );
				$skip = (bool) preg_match( '/^(Kartendetails|Zustand|Versand)/iu', $h );
				if ( ! $skip ) {
					$desc_html .= '<h4>' . esc_html( $h ) . '</h4>';
				}
				continue;
			}
			if ( $skip ) {
				continue;
			}
			if ( 'p' === $tag && preg_match( '/^Mehr findest du/u', trim( $n->textContent ) ) ) {
				continue;
			}
			$desc_html .= $doc->saveHTML( $n );
		}
		$desc->parentNode->removeChild( $desc );
	}

	/* Alte Kästen raus: Excerpt (doppelt), Vorteile Kasten, eBay Zeile, Ankauf Box */
	foreach ( array( 'wp-block-post-excerpt', 'rk-pv', 'rk-ebp' ) as $c ) {
		foreach ( iterator_to_array( rk_pdp_by_class( $xp, $c ) ) as $n ) {
			$n->parentNode->removeChild( $n );
		}
	}
	$ankauf = rk_pdp_by_class( $xp, 'rk-ankauf-box' )->item( 0 );
	if ( $ankauf ) {
		$ankauf->parentNode->removeChild( $ankauf );
	}

	$rows = rk_pdp_attr_rows( $product );

	/* Chips unter dem Titel */
	$chips = '';
	if ( isset( $rows['Rookie Card'] ) && 0 === stripos( $rows['Rookie Card'], 'ja' ) ) {
		$chips .= '<span class="rk-pdp__chip rk-pdp__chip--rc">Rookie</span>';
	}
	if ( ! empty( $rows['Variante'] ) && ! preg_match( '/^(base|basis)$/i', $rows['Variante'] ) ) {
		$chips .= '<span class="rk-pdp__chip rk-pdp__chip--var">' . esc_html( $rows['Variante'] ) . '</span>';
	}
	if ( ! empty( $rows['Set'] ) ) {
		$chips .= '<span class="rk-pdp__chip">' . esc_html( $rows['Set'] ) . '</span>';
	}
	if ( ! empty( $rows['Kartennummer'] ) ) {
		$chips .= '<span class="rk-pdp__chip">#' . esc_html( ltrim( $rows['Kartennummer'], '#' ) ) . '</span>';
	}
	$chips .= '<span class="rk-pdp__chip">Raw</span>';
	$price = rk_pdp_by_class( $xp, 'wp-block-woocommerce-product-price' )->item( 0 );
	if ( $price ) {
		$price->parentNode->insertBefore( rk_pdp_frag( $doc, '<div class="rk-pdp__chips">' . $chips . '</div>' ), $price->nextSibling );
	}

	/* Vorteile Leiste direkt unter dem Button */
	$tiers = apply_filters( 'rk_mr_tiers', array( 15 => 20, 10 => 10, 5 => 5 ) );
	$top   = $tiers ? max( $tiers ) : 20;
	$quote = 100;
	if ( function_exists( 'rk_ebay_stats' ) ) {
		$s     = rk_ebay_stats();
		$quote = isset( $s['quote'] ) ? (int) $s['quote'] : 100;
	}
	$perks = '<ul class="rk-pdp__perks">'
		. '<li><b>bis ' . (int) $top . ' %</b><span>Mengenrabatt</span></li>'
		. '<li><b>1,10 €</b><span>Versand DE</span></li>'
		. '<li><b>Versand</b><span>an einem Werktag</span></li>'
		. '<li><b>' . $quote . ' %</b><span>positiv auf eBay</span></li>'
		. '</ul>';

	/* Klappfelder */
	$dl = '';
	foreach ( $rows as $k => $v ) {
		$dl .= '<div><dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( $v ) . '</dd></div>';
	}
	ksort( $tiers );
	$steps = '';
	foreach ( $tiers as $min => $pct ) {
		$steps .= '<li><b>' . (int) $pct . ' %</b><span>ab ' . (int) $min . ' Karten</span></li>';
	}
	$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );

	$acc  = '<div class="rk-pdp__acc">';
	if ( $dl ) {
		$acc .= '<details class="rk-pdp__d" open><summary>Kartendetails</summary><div class="rk-pdp__in"><dl class="rk-pdp__dl">' . $dl . '</dl></div></details>';
	}
	if ( '' !== trim( wp_strip_all_tags( $desc_html ) ) ) {
		$acc .= '<details class="rk-pdp__d"><summary>Über die Karte</summary><div class="rk-pdp__in rk-pdp__txt">' . $desc_html . '</div></details>';
	}
	$acc .= '<details class="rk-pdp__d"><summary>Zustand und Scans</summary><div class="rk-pdp__in rk-pdp__txt">'
		. '<p>Ungegradet (Raw). Die Fotos sind echte Scans genau dieser Karte, Vorder und Rückseite. So prüfst du Ecken, Kanten und Zentrierung selbst.</p>'
		. '<p class="rk-pdp__note">Scanlinien oder Staub auf den Bildern kommen vom Scanner, nicht von der Karte.</p>'
		. '</div></details>';
	$acc .= '<details class="rk-pdp__d"><summary>Versand und Rabatt</summary><div class="rk-pdp__in rk-pdp__txt">'
		. '<ul class="rk-pdp__ship">'
		. '<li><span>Deutschland, Brief</span><b>1,10 €</b></li>'
		. '<li><span>Deutschland, versichert</span><b>7,69 €</b></li>'
		. '<li><span>EU, versichert</span><b>14,49 €</b></li>'
		. '<li><span>Ab 70 € in Deutschland</span><b>gratis</b></li>'
		. '</ul>'
		. '<p>Penny Sleeve, Team Bag oder Toploader im gepolsterten Umschlag, Versand an einem Werktag.</p>'
		. ( $steps ? '<ul class="rk-pdp__tiers">' . $steps . '</ul><p class="rk-pdp__note">Rabatt wird im Warenkorb automatisch abgezogen. <a href="' . esc_url( $shop ) . '">Mehr Karten ansehen</a></p>' : '' )
		. '</div></details>';
	$acc .= '<details class="rk-pdp__d"><summary>Du hast die Karte auch?</summary><div class="rk-pdp__in rk-pdp__txt">'
		. '<p>Wir kaufen Sportkarten an, auch einzeln. Schick uns deine Karte mit Wunschpreis und du bekommst schnell ein faires Angebot.</p>'
		. '<p class="rk-pdp__links"><a class="rk-pdp__btn" href="' . esc_url( home_url( '/karten-verkaufen/' ) ) . '">Karte verkaufen</a><a href="' . esc_url( home_url( '/ratgeber/sammelkarten-wert-herausfinden/' ) ) . '">Was ist meine Karte wert?</a></p>'
		. '</div></details>';
	$acc .= '</div>';

	$after = $perks . $acc;
	if ( $more_node ) {
		$after .= $doc->saveHTML( $more_node );
	}
	$atc->parentNode->insertBefore( rk_pdp_frag( $doc, $after ), $atc->nextSibling );

	$first = null;
	foreach ( $root->childNodes as $n ) {
		if ( XML_ELEMENT_NODE === $n->nodeType ) {
			$first = $n;
			break;
		}
	}
	if ( $first ) {
		$first->setAttribute( 'class', trim( $first->getAttribute( 'class' ) . ' rk-pdp' ) );
	}
	$out = '';
	foreach ( $root->childNodes as $n ) {
		$out .= $doc->saveHTML( $n );
	}
	return $out;
}

add_filter( 'render_block', function ( $content, $block ) {
	if ( ! RK_PDP_KOMPAKT || 'core/column' !== ( $block['blockName'] ?? '' ) || ! function_exists( 'is_product' ) || ! is_product() ) {
		return $content;
	}
	if ( false === strpos( $content, 'wp-block-post-title' ) || false === strpos( $content, 'wp-block-add-to-cart-form' ) || false !== strpos( $content, 'rk-pdp__acc' ) ) {
		return $content;
	}
	$new = rk_pdp_compact( $content );
	if ( '' === trim( $new ) || false === strpos( $new, 'single_add_to_cart_button' ) || false === strpos( $new, 'rk-pdp__acc' ) ) {
		return $content;
	}
	return $new;
}, 50, 2 );

/* Zusätzliche Informationen unten fallen weg, die Daten stehen oben in Kartendetails */
add_filter( 'woocommerce_product_tabs', function ( $tabs ) {
	if ( RK_PDP_KOMPAKT ) {
		unset( $tabs['additional_information'] );
	}
	return $tabs;
}, 99 );

add_filter( 'render_block', function ( $content, $block ) {
	if ( RK_PDP_KOMPAKT && function_exists( 'is_product' ) && is_product() && 'woocommerce/related-products' === ( $block['blockName'] ?? '' ) ) {
		return '';
	}
	return $content;
}, 10, 2 );

add_action( 'wp_head', function () {
	if ( ! RK_PDP_KOMPAKT || ! function_exists( 'is_product' ) || ! is_product() ) {
		return;
	}
	echo '<style id="rk-pdp">' . <<<'RK_PDP'
.rk-pdp{--pdp-ink:#111;--pdp-mute:#6b6b6b;--pdp-line:#e7e7e7;--pdp-soft:#f6f6f4;--pdp-red:var(--rk-red,#e10600)}
.rk-pdp .wp-block-post-title{font-size:clamp(24px,2.4vw,32px)!important;line-height:1.08!important;margin-bottom:10px!important}
.rk-pdp .wp-block-woocommerce-product-price,.rk-pdp .wp-block-woocommerce-product-price *{font-size:40px!important;font-weight:800!important;line-height:1.05!important;margin:0!important;color:var(--pdp-red)!important}
.rk-pdp__chips{display:flex;flex-wrap:wrap;gap:6px;margin:12px 0 18px}
.rk-pdp__chip{font-size:12px;line-height:1;padding:7px 10px;border:1px solid var(--pdp-line);border-radius:999px;color:#333;background:#fff;letter-spacing:.02em}
.rk-pdp__chip--rc{background:var(--pdp-red);border-color:var(--pdp-red);color:#fff;font-weight:700;text-transform:uppercase;letter-spacing:.06em}
.rk-pdp__chip--var{background:var(--pdp-ink);border-color:var(--pdp-ink);color:#fff}
.rk-pdp .wp-block-add-to-cart-form{margin:0!important}
.rk-pdp .stock{display:inline-flex;align-items:center;gap:8px;font-size:13px!important;color:#2f7d32!important;margin:0 0 10px!important}
.rk-pdp .stock::before{content:"";width:8px;height:8px;border-radius:50%;background:#2fb344;box-shadow:0 0 0 3px rgba(47,179,68,.18)}
.rk-pdp form.cart{display:flex;gap:10px;align-items:stretch;margin:0!important}
.rk-pdp form.cart .quantity:has(input[type=hidden]){display:none!important}
.rk-pdp .single_add_to_cart_button{flex:1;min-height:56px;border-radius:6px!important;font-weight:800!important;font-size:16px!important;letter-spacing:.04em;text-transform:uppercase;background:var(--pdp-red)!important;border-color:var(--pdp-red)!important;color:#fff!important;transition:transform .15s,background .15s,box-shadow .15s}
.rk-pdp .single_add_to_cart_button:hover{background:#b80500!important;border-color:#b80500!important;transform:translateY(-1px);box-shadow:0 8px 20px rgba(225,6,0,.25)}
.rk-pdp__perks{list-style:none;margin:14px 0 22px;padding:0;display:grid;grid-template-columns:repeat(4,1fr);border:1px solid var(--pdp-line);border-radius:8px;overflow:hidden}
.rk-pdp__perks li{padding:10px 8px;text-align:center;display:flex;flex-direction:column;gap:2px}
.rk-pdp__perks li+li{border-left:1px solid var(--pdp-line)}
.rk-pdp__perks b{font-size:15px;color:var(--pdp-ink);line-height:1.1}
.rk-pdp__perks li:first-child b{color:var(--pdp-red)}
.rk-pdp__perks span{font-size:11px;color:var(--pdp-mute);line-height:1.2}
.rk-pdp__acc{border-top:1px solid var(--pdp-line);margin:0 0 18px}
.rk-pdp__d{border-bottom:1px solid var(--pdp-line)}
.rk-pdp__d summary{list-style:none;cursor:pointer;display:flex;justify-content:space-between;align-items:center;padding:15px 2px;font-size:14px;font-weight:700;letter-spacing:.03em;text-transform:uppercase;color:var(--pdp-ink)}
.rk-pdp__d summary::-webkit-details-marker{display:none}
.rk-pdp__d summary::after{content:"";width:9px;height:9px;border-right:2px solid currentColor;border-bottom:2px solid currentColor;transform:rotate(45deg);transition:transform .2s;margin-right:4px}
.rk-pdp__d[open] summary::after{transform:rotate(-135deg)}
.rk-pdp__d summary:hover{color:var(--pdp-red)}
.rk-pdp__in{padding:0 2px 16px;animation:rkpdp .2s ease}
@keyframes rkpdp{from{opacity:0;transform:translateY(-4px)}to{opacity:1;transform:none}}
.rk-pdp__dl{display:grid;grid-template-columns:1fr 1fr;gap:1px;margin:0;background:var(--pdp-line);border:1px solid var(--pdp-line);border-radius:6px;overflow:hidden}
.rk-pdp__dl div{background:#fff;padding:9px 12px}
.rk-pdp__dl dt{font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--pdp-mute);margin:0}
.rk-pdp__dl dd{margin:2px 0 0;font-size:14px;font-weight:600;color:var(--pdp-ink)}
.rk-pdp__txt{font-size:14px;line-height:1.6;color:#333}
.rk-pdp__txt p{margin:0 0 10px}
.rk-pdp__txt h4{font-size:13px;text-transform:uppercase;letter-spacing:.05em;margin:14px 0 6px}
.rk-pdp__note{font-size:13px;color:var(--pdp-mute)}
.rk-pdp__ship{list-style:none;margin:0 0 12px;padding:0}
.rk-pdp__ship li{display:flex;justify-content:space-between;padding:7px 0;border-bottom:1px dashed var(--pdp-line)}
.rk-pdp__ship b{color:var(--pdp-ink)}
.rk-pdp__tiers{list-style:none;margin:6px 0 8px;padding:0;display:grid;grid-template-columns:repeat(3,1fr);gap:8px}
.rk-pdp__tiers li{background:var(--pdp-soft);border-radius:6px;padding:10px;text-align:center}
.rk-pdp__tiers li:last-child{background:var(--pdp-red);color:#fff}
.rk-pdp__tiers b{display:block;font-size:20px;line-height:1}
.rk-pdp__tiers span{font-size:12px;opacity:.8}
.rk-pdp__links{display:flex;flex-wrap:wrap;gap:16px;align-items:center}
.rk-pdp__btn{background:var(--pdp-ink);color:#fff!important;text-decoration:none!important;padding:10px 16px;border-radius:6px;font-weight:700;font-size:13px}
.rk-pdp__btn:hover{background:var(--pdp-red)}
.rk-pdp .rk-more{border-top:0!important;padding-top:0!important;margin:0 0 14px!important;gap:6px!important}
.rk-pdp .rk-more__title{font-size:11px!important;color:var(--pdp-mute)!important}
.rk-pdp .rk-more a{border:1px solid var(--pdp-line)!important;border-radius:999px;color:#333!important;padding:6px 12px!important;font-size:12px!important;background:#fff}
.rk-pdp .rk-more a:hover{border-color:var(--pdp-red)!important;color:var(--pdp-red)!important}
.rk-pdp .wp-block-woocommerce-product-meta{font-size:12px;color:var(--pdp-mute)}
/* Unterer Bereich hell */
section.rk-rel{max-width:1180px;margin:56px auto 20px}
section.rk-rel .rk-rel__head{border-bottom:0;padding-bottom:0;margin-bottom:14px}
section.rk-rel .rk-rel__head h2{font-size:clamp(22px,2.6vw,30px);color:#111;position:relative;padding-left:14px}
section.rk-rel .rk-rel__head h2::before{content:"";position:absolute;left:0;top:10%;bottom:10%;width:4px;background:var(--rk-red,#e10600);border-radius:2px}
section.rk-rel .rk-rel__head a{color:#111!important;text-decoration:none;font-size:12px;font-weight:700;border-bottom:2px solid var(--rk-red,#e10600);padding-bottom:2px}
section.rk-rel .rk-rel__list{grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:16px}
section.rk-rel .rk-rel__list a{background:#fff;color:#111!important;border:1px solid #ececec;border-radius:10px;padding:10px;transition:transform .18s,box-shadow .18s,border-color .18s}
section.rk-rel .rk-rel__list a:hover{transform:translateY(-3px);box-shadow:0 10px 24px rgba(0,0,0,.08);border-color:#ddd}
section.rk-rel .rk-rel__img{background:#f6f6f4;border-radius:6px}
section.rk-rel .rk-rel__n{font-size:12.5px;color:#444}
section.rk-rel .rk-rel__p{font-size:15px;font-weight:800;color:#111}
.rk-acd__item{background:#fff!important;border-color:#e7e7e7!important;border-radius:8px}
.rk-acd__item summary{color:#111!important}
@media(max-width:760px){
.rk-pdp__perks{grid-template-columns:1fr 1fr}
.rk-pdp__perks li:nth-child(3){border-left:0}
.rk-pdp__perks li:nth-child(n+3){border-top:1px solid var(--pdp-line)}
.rk-pdp__dl{grid-template-columns:1fr}
section.rk-rel .rk-rel__list{grid-template-columns:none;grid-auto-flow:column;grid-auto-columns:42vw;overflow-x:auto;scroll-snap-type:x mandatory;padding-bottom:6px}
section.rk-rel .rk-rel__list li{scroll-snap-align:start}
}
RK_PDP
	. '</style>'; // phpcs:ignore
}, 1000 );

/* Warenkorb Button in Kartenrastern (11.12.2026): weiß mit rotem Rand, Schrift und Wagen rot,
 * eckig mit leicht runden Ecken, bündig mit dem Titel; beim Drüberfahren rot gefüllt. */
add_action( 'wp_head', function () {
	echo '<style id="rk-kt-btn">'
		. '.rk-kt-buy{display:flex!important;flex-direction:column!important;align-items:stretch!important;justify-content:flex-start!important;gap:8px!important;flex-wrap:nowrap!important;padding:0!important;margin-left:0!important;margin-right:0!important}'
		. '.rk-kt-buy>*{width:100%!important;max-width:none!important}'
		. '.rk-kt-buy .wp-block-woocommerce-product-button{margin:0!important;padding:0!important;display:block!important}'
		. '.rk-kt-buy .wp-block-button__link,.rk-kt-buy .wc-block-components-product-button__button{width:100%!important;justify-content:center!important;min-height:40px!important}'
		. '.rk-kt-buy .wp-block-button__link,.rk-kt-buy .wc-block-components-product-button__button{background:#fff!important;color:#d40000!important;border:2px solid #d40000!important;border-radius:6px!important;box-shadow:none!important;font-weight:700!important;margin:0!important;box-sizing:border-box;transition:background .15s,color .15s}'
		. '.rk-kt-buy .wp-block-button__link:hover,.rk-kt-buy .wc-block-components-product-button__button:hover,.rk-kt-buy .wp-block-button__link:focus-visible,.rk-kt-buy .wc-block-components-product-button__button:focus-visible{background:#d40000!important;color:#fff!important;border-color:#d40000!important}'
		. '</style>'; // phpcs:ignore
}, 1001 );

/* Shop, Kategorien und Suche: 5 Karten pro Reihe (11.12.2026) */
add_action( 'wp_head', function () {
	if ( function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() || is_search() ) ) {
		echo '<style id="rk-load">html.rk-loading ul.wc-block-product-template{opacity:.35;transition:opacity .15s;pointer-events:none}html.rk-loading body::after{content:"";position:fixed;left:0;top:0;height:3px;width:100%;background:linear-gradient(90deg,transparent,#d40000,transparent);background-size:50% 100%;animation:rkld 1s linear infinite;z-index:99999}@keyframes rkld{from{background-position:-50% 0}to{background-position:150% 0}}</style>'; // phpcs:ignore
	}
}, 1003 );
add_action( 'wp_head', function () {
	if ( ! function_exists( 'is_shop' ) || ! ( is_shop() || is_product_taxonomy() || is_search() ) ) {
		return;
	}
	$w = 'calc((100% - 4 * 16px) / 5)';
	echo '<style id="rk-grid5">'
		. 'ul.wc-block-product-template.is-flex-container{gap:28px 16px!important}'
		. 'ul.wc-block-product-template.is-flex-container>li{width:' . $w . '!important;max-width:' . $w . '!important;flex:0 0 ' . $w . '!important;margin:0!important}'
		. 'ul.wc-block-product-template .wp-block-post-title{font-size:14px!important;line-height:1.3!important}'
		. 'ul.wc-block-product-template.is-flex-container>li{display:flex!important;flex-direction:column!important}'
		. 'ul.wc-block-product-template.is-flex-container>li>.wp-block-group:has(.rk-kt-buy){flex:1 1 auto;display:flex!important;flex-direction:column!important}'
		. 'ul.wc-block-product-template .rk-kt-buy{margin-top:auto!important}'
		. '@media(max-width:1100px){ul.wc-block-product-template.is-flex-container>li{width:calc((100% - 48px)/4)!important;max-width:calc((100% - 48px)/4)!important;flex-basis:calc((100% - 48px)/4)!important}}'
		. '@media(max-width:860px){ul.wc-block-product-template.is-flex-container>li{width:calc((100% - 32px)/3)!important;max-width:calc((100% - 32px)/3)!important;flex-basis:calc((100% - 32px)/3)!important}}'
		. '@media(max-width:600px){ul.wc-block-product-template.is-flex-container{gap:20px 12px!important}ul.wc-block-product-template.is-flex-container>li{width:calc((100% - 12px)/2)!important;max-width:calc((100% - 12px)/2)!important;flex-basis:calc((100% - 12px)/2)!important}}'
		. '</style>'; // phpcs:ignore
}, 1002 );

/* ------------------------------------------------------------------
 * Startseite neu (11.12.2026), Aufbau wie das Kiosko Demo "Purple":
 * Hero, aktuelle Rabatte, Neu eingetroffen, Ligen, Angebote,
 * Warum Rookie Business, Bewertungen (echt von eBay), Über den Shop,
 * Ratgeber, FAQ, Service Leiste. Shortcode [rk_home].
 * ------------------------------------------------------------------ */
function rk_home_products( $args ) {
	$q = wp_parse_args( $args, array(
		'post_type'      => 'product',
		'post_status'    => 'publish',
		'posts_per_page' => 12,
		'no_found_rows'  => true,
		'fields'         => 'ids',
		'meta_query'     => array( array( 'key' => '_stock_status', 'value' => 'instock' ), array( 'key' => '_thumbnail_id', 'compare' => 'EXISTS' ) ),
	) );
	return get_posts( $q );
}

function rk_home_card( $id, $badge = '' ) {
	$p = wc_get_product( $id );
	if ( ! $p ) {
		return '';
	}
	$img   = get_the_post_thumbnail( $id, 'medium', array( 'loading' => 'lazy', 'decoding' => 'async', 'class' => 'rk-h-card__img', 'alt' => esc_attr( $p->get_name() ) ) );
	$price = $p->get_price_html();
	if ( ! $badge && $p->is_on_sale() && $p->get_regular_price() > 0 ) {
		$badge = '−' . round( 100 - ( (float) $p->get_sale_price() / (float) $p->get_regular_price() * 100 ) ) . ' %';
	}
	return '<li class="rk-h-card"><a href="' . esc_url( get_permalink( $id ) ) . '">'
		. '<span class="rk-h-card__pic">' . $img . ( $badge ? '<span class="rk-h-card__badge">' . esc_html( $badge ) . '</span>' : '' ) . '</span>'
		. '<span class="rk-h-card__t">' . esc_html( $p->get_name() ) . '</span>'
		. '<span class="rk-h-card__p">' . wp_kses_post( $price ) . '</span></a></li>';
}

function rk_home_row( $title, $ids, $link, $link_txt, $sub = '' ) {
	if ( ! $ids ) {
		return '';
	}
	$cards = '';
	foreach ( $ids as $id ) {
		$cards .= rk_home_card( $id );
	}
	return '<section class="rk-h-sec"><div class="rk-h-wrap"><div class="rk-h-row__head"><div><h2 class="rk-h-h2">' . esc_html( $title ) . '</h2>' . ( $sub ? '<p class="rk-h-sub">' . esc_html( $sub ) . '</p>' : '' ) . '</div>'
		. '<div class="rk-h-row__nav"><a class="rk-h-more" href="' . esc_url( $link ) . '">' . esc_html( $link_txt ) . '</a><button type="button" class="rk-h-arrow" data-dir="-1" aria-label="Zurück">‹</button><button type="button" class="rk-h-arrow" data-dir="1" aria-label="Weiter">›</button></div></div>'
		. '<ul class="rk-h-track">' . $cards . '</ul></div></section>';
}

/* Echte eBay Bewertungen, einmal am Tag geholt (GetFeedback über den eBay Abgleich Token) */
function rk_home_feedback() {
	$c = get_transient( 'rk_home_fb2' );
	if ( false !== $c ) {
		return $c;
	}
	$out  = array( 'score' => 0, 'items' => array() );
	$seen = array();
	if ( function_exists( 'rk_eg_trading' ) ) {
		$x = rk_eg_trading( 'GetFeedback', '<FeedbackType>FeedbackReceivedAsSeller</FeedbackType><DetailLevel>ReturnAll</DetailLevel><Pagination><EntriesPerPage>40</EntriesPerPage><PageNumber>1</PageNumber></Pagination>' );
		if ( ! is_wp_error( $x ) && isset( $x->Ack ) && in_array( (string) $x->Ack, array( 'Success', 'Warning' ), true ) ) {
			$out['score'] = (int) $x->FeedbackScore;
			if ( isset( $x->FeedbackDetailArray->FeedbackDetail ) ) {
				foreach ( $x->FeedbackDetailArray->FeedbackDetail as $f ) {
					$txt = trim( (string) $f->CommentText );
					$key = mb_strtolower( preg_replace( '/\W+/u', '', $txt ) );
					if ( 'Positive' !== (string) $f->CommentType || mb_strlen( $txt ) < 18 || isset( $seen[ $key ] ) ) {
						continue;
					}
					$seen[ $key ] = 1;
					$u = (string) $f->CommentingUser;
					$u = mb_strlen( $u ) > 2 ? mb_substr( $u, 0, 1 ) . '***' . mb_substr( $u, -1 ) : '***';
					$out['items'][] = array( 'txt' => $txt, 'user' => $u, 'date' => substr( (string) $f->CommentTime, 0, 10 ), 'item' => (string) $f->ItemTitle );
					if ( count( $out['items'] ) >= 8 ) {
						break;
					}
				}
			}
		}
	}
	set_transient( 'rk_home_fb2', $out, $out['items'] ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
	return $out;
}

function rk_home_ico( $k ) {
	$i = array(
		'scan'  => '<path d="M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M20 17v2a1 1 0 0 1-1 1h-2M7 20H5a1 1 0 0 1-1-1v-2"/><rect x="8" y="7" width="8" height="10" rx="1"/>',
		'truck' => '<path d="M3 6h11v9H3zM14 9h4l3 3v3h-7z"/><circle cx="7" cy="17" r="1.6"/><circle cx="17" cy="17" r="1.6"/>',
		'tag'   => '<path d="M3 12V4h8l9 9-8 8z"/><circle cx="7.5" cy="8.5" r="1.3"/>',
		'box'   => '<path d="M4 8l8-4 8 4v8l-8 4-8-4z"/><path d="M4 8l8 4 8-4M12 12v8"/>',
		'star'  => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
		'heart' => '<path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/>',
		'shield'=> '<path d="M12 3l8 3v6c0 4.5-3.4 8-8 9-4.6-1-8-4.5-8-9V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/>',
		'back'  => '<path d="M9 7L4 12l5 5"/><path d="M4 12h11a5 5 0 0 1 0 10h-2"/>',
	);
	return '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . ( $i[ $k ] ?? '' ) . '</svg>';
}

add_shortcode( 'rk_home', function () {
	if ( ! function_exists( 'wc_get_product' ) ) {
		return '';
	}
	$nl = shortcode_exists( 'rookie_newsletter' ) ? do_shortcode( '[rookie_newsletter]' ) : '';
	$cache = get_transient( 'rk_home_html_v5' );
	if ( false !== $cache ) {
		return str_replace( '%%RK_NL%%', $nl, $cache );
	}
	$shop  = wc_get_page_permalink( 'shop' );
	$tiers = apply_filters( 'rk_mr_tiers', array( 15 => 20, 10 => 10, 5 => 5 ) );
	ksort( $tiers );
	$count = (int) wp_count_posts( 'product' )->publish;

	/* Hero: drei der wertvollsten Karten im Fächer */
	$hero = array_slice( array_values( array_filter( rk_home_products( array( 'posts_per_page' => 8, 'orderby' => 'meta_value_num', 'meta_key' => '_price', 'order' => 'DESC' ) ), function ( $id ) {
		return ! preg_match( '/Raging Bills/i', get_the_title( $id ) );
	} ) ), 0, 3 );
	$fan  = '';
	foreach ( $hero as $i => $id ) {
		$fan .= '<a class="rk-h-fan__c rk-h-fan__c--' . $i . '" href="' . esc_url( get_permalink( $id ) ) . '">' . get_the_post_thumbnail( $id, 'woocommerce_single', array( 'loading' => 0 === $i ? 'eager' : 'lazy', 'fetchpriority' => 0 === $i ? 'high' : 'auto', 'alt' => esc_attr( get_the_title( $id ) ) ) ) . '</a>';
	}

	$o  = '<div class="rk-h">';
	$o .= '<section class="rk-h-hero"><div class="rk-h-wrap rk-h-hero__in"><div class="rk-h-hero__txt">'
		. '<p class="rk-h-kick">Sports Trading Card Singles</p>'
		. '<h1 class="rk-h-h1">Sportkarten und Pokémon Karten einzeln kaufen</h1>'
		. '<p class="rk-h-lead">Über ' . number_format_i18n( floor( $count / 100 ) * 100 ) . ' Einzelkarten aus NFL, NBA, Fußball, MLB und Pokémon. Jede Karte echt gescannt, Versand ab 1,10 € und an einem Werktag.</p>'
		. '<div class="rk-h-btns"><a class="rk-h-btn rk-h-btn--red" href="#neu">Neu eingetroffen</a><a class="rk-h-btn rk-h-btn--ghost" href="' . esc_url( $shop ) . '">Alle Karten</a></div>'
		. '<ul class="rk-h-hero__facts"><li><b>100 %</b> positive eBay Bewertungen</li><li><b>bis 20 %</b> Mengenrabatt</li><li><b>Versand</b> an einem Werktag</li></ul>'
		. '</div><div class="rk-h-fan">' . $fan . '</div></div></section>';

	/* Aktuelle Rabatte */
	$steps = '';
	foreach ( $tiers as $min => $pct ) {
		$steps .= '<li><b>' . (int) $pct . ' %</b><span>ab ' . (int) $min . ' Karten</span></li>';
	}
	$sale_cat = get_term_by( 'slug', 'pokemon-mega-sale', 'product_cat' );
	$o .= '<section class="rk-h-sec rk-h-deals"><div class="rk-h-wrap"><h2 class="rk-h-h2">Aktuelle Rabatte</h2><div class="rk-h-deals__grid">'
		. '<div class="rk-h-deal rk-h-deal--main"><p class="rk-h-deal__k">Mengenrabatt</p><p class="rk-h-deal__h">Je mehr Karten, desto günstiger</p><ul class="rk-h-steps">' . $steps . '</ul><p class="rk-h-deal__s">Wird im Warenkorb automatisch abgezogen, kein Code nötig.</p></div>'
		. '<a class="rk-h-deal" href="#newsletter"><p class="rk-h-deal__k">Newsletter</p><p class="rk-h-deal__big">15 %</p><p class="rk-h-deal__s">auf deine erste Bestellung, dein persönlicher Code kommt per Mail.</p></a>'
		. '<a class="rk-h-deal" href="' . esc_url( home_url( '/versandarten/' ) ) . '"><p class="rk-h-deal__k">Versand</p><p class="rk-h-deal__big">0 €</p><p class="rk-h-deal__s">ab 70 € in Deutschland, darunter nur 1,10 € pro Bestellung.</p></a>'
		. ( $sale_cat && $sale_cat->count ? '<a class="rk-h-deal rk-h-deal--dark" href="' . esc_url( get_term_link( $sale_cat ) ) . '"><p class="rk-h-deal__k">Sale</p><p class="rk-h-deal__h">' . esc_html( $sale_cat->name ) . '</p><p class="rk-h-deal__s">' . (int) $sale_cat->count . ' Karten reduziert. Jetzt stöbern →</p></a>' : '' )
		. '</div></div></section>';

	/* Neu eingetroffen */
	$neu = '';
	foreach ( rk_home_products( array( 'posts_per_page' => 10, 'orderby' => 'date', 'order' => 'DESC' ) ) as $id ) {
		$neu .= rk_home_card( $id );
	}
	$o .= '<section class="rk-h-sec" id="neu"><div class="rk-h-wrap"><div class="rk-h-row__head"><div><h2 class="rk-h-h2">Neu eingetroffen</h2><p class="rk-h-sub">Frisch gescannt und sofort versandbereit.</p></div><div class="rk-h-row__nav"><a class="rk-h-more" href="' . esc_url( add_query_arg( 'orderby', 'date', $shop ) ) . '">Alle neuen Karten</a></div></div><ul class="rk-h-grid">' . $neu . '</ul></div></section>';

	/* Ligen */
	$ligen = array( 'nfl' => array( 'NFL', 'Football' ), 'nba' => array( 'NBA', 'Basketball' ), 'fussball' => array( 'Fußball', 'Bundesliga' ), 'mlb' => array( 'MLB', 'Baseball' ), 'pokemon' => array( 'Pokémon', 'TCG Singles' ) );
	$tiles = '';
	foreach ( $ligen as $slug => $l ) {
		$t = get_term_by( 'slug', $slug, 'product_cat' );
		if ( ! $t || ! $t->count ) {
			continue;
		}
		$ids = rk_home_products( array( 'posts_per_page' => 1, 'orderby' => 'meta_value_num', 'meta_key' => '_price', 'order' => 'DESC', 'tax_query' => array( array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => $t->term_id ) ) ) );
		$img = $ids ? get_the_post_thumbnail( $ids[0], 'woocommerce_single', array( 'loading' => 'lazy', 'alt' => esc_attr( $l[0] . ' Karten' ) ) ) : '';
		$tiles .= '<a class="rk-h-liga" href="' . esc_url( get_term_link( $t ) ) . '"><span class="rk-h-liga__img">' . $img . '</span><span class="rk-h-liga__txt"><b>' . esc_html( $l[0] ) . '</b><span>' . esc_html( $l[1] ) . ' · ' . (int) $t->count . ' Karten</span></span></a>';
	}
	$o .= '<section class="rk-h-sec rk-h-ligen"><div class="rk-h-wrap"><h2 class="rk-h-h2">Such dir deine Liga aus</h2><div class="rk-h-ligen__grid">' . $tiles . '</div></div></section>';

	/* Angebote */
	$sale_ids = array_slice( array_values( array_filter( wc_get_product_ids_on_sale(), function ( $id ) {
		return 'instock' === get_post_meta( $id, '_stock_status', true ) && has_post_thumbnail( $id );
	} ) ), 0, 14 );
	if ( count( $sale_ids ) < 6 && $sale_cat ) {
		$sale_ids = array_unique( array_merge( $sale_ids, rk_home_products( array( 'posts_per_page' => 14, 'orderby' => 'rand', 'tax_query' => array( array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => $sale_cat->term_id ) ) ) ) ) );
	}
	$o .= rk_home_row( 'Angebote, die gerade laufen', array_slice( $sale_ids, 0, 14 ), $sale_cat ? get_term_link( $sale_cat ) : $shop, 'Alle Angebote', 'Reduzierte Karten, solange der Vorrat reicht.' );

	/* Warum Rookie Business */
	$usp = array(
		array( 'scan', 'Echte Scans statt Stockfotos', 'Du siehst Vorder und Rückseite genau der Karte, die du bekommst. Ecken, Kanten und Zentrierung prüfst du selbst.' ),
		array( 'truck', 'Versand ab 1,10 €', 'Ein Preis pro Bestellung, egal wie viele Karten. Ab 70 € kostenlos, Versand an einem Werktag.' ),
		array( 'tag', 'Mengenrabatt bis 20 %', 'Ab 5 Karten 5 %, ab 10 Karten 10 %, ab 15 Karten 20 %. Automatisch im Warenkorb.' ),
		array( 'box', 'Sicher verpackt', 'Penny Sleeve, Team Bag oder Toploader im gepolsterten Umschlag. So kommt jede Karte an, wie sie losging.' ),
		array( 'star', '100 % positiv auf eBay', 'Seit ' . (int) ( rk_ebay_stats()['seit'] ?? 2020 ) . ' verkaufen wir Karten auf eBay, ohne eine einzige negative Bewertung.' ),
		array( 'heart', 'Vom Sammler, nicht vom Konzern', 'Rookie Business ist ein kleiner Shop aus Brilon. Fragen beantwortet der, der die Karten auch scannt.' ),
	);
	$u = '';
	foreach ( $usp as $x ) {
		$u .= '<li><span class="rk-h-usp__ic">' . rk_home_ico( $x[0] ) . '</span><b>' . esc_html( $x[1] ) . '</b><span>' . esc_html( $x[2] ) . '</span></li>';
	}
	$o .= '<section class="rk-h-dark"><div class="rk-h-wrap"><p class="rk-h-kick rk-h-kick--light">Warum hier kaufen</p><h2 class="rk-h-h2 rk-h-h2--light">Darum lohnt sich Rookie Business</h2><ul class="rk-h-usp">' . $u . '</ul>'
		. '<a class="rk-h-btn rk-h-btn--red" href="' . esc_url( $shop ) . '">Jetzt Karten entdecken</a></div></section>';

	/* Bewertungen */
	$fb    = rk_home_feedback();
	$stats = rk_ebay_stats();
	$rev   = '';
	foreach ( array_slice( $fb['items'], 0, 6 ) as $r ) {
		$rev .= '<li class="rk-h-rev"><span class="rk-h-stars" aria-label="5 von 5 Sternen">★★★★★</span><p>„' . esc_html( wp_trim_words( $r['txt'], 30 ) ) . '“</p><span class="rk-h-rev__who">' . esc_html( $r['user'] ) . ' · eBay Käufer' . ( $r['date'] ? ' · ' . esc_html( date_i18n( 'd.m.Y', strtotime( $r['date'] ) ) ) : '' ) . '</span></li>';
	}
	$o .= '<section class="rk-h-sec rk-h-reviews"><div class="rk-h-wrap"><div class="rk-h-reviews__head"><div><p class="rk-h-kick">Bewertungen</p><h2 class="rk-h-h2">Das sagen unsere Käufer</h2></div>'
		. '<div class="rk-h-score"><span class="rk-h-stars">★★★★★</span><b>' . (int) $stats['quote'] . ' % positiv</b><span>' . ( $fb['score'] ? number_format_i18n( $fb['score'] ) . ' Bewertungen auf eBay' : 'auf eBay' ) . '</span></div></div>'
		. ( $rev ? '<ul class="rk-h-revs">' . $rev . '</ul>' : '' )
		. '<p class="rk-h-reviews__foot">Alle Bewertungen sind echt und öffentlich: <a href="' . esc_url( $stats['profil'] ) . '" target="_blank" rel="noopener">Bewertungsprofil auf eBay ansehen</a></p></div></section>';

	/* Über den Shop, SEO Text */
	$o .= '<section class="rk-h-sec rk-h-about"><div class="rk-h-wrap rk-h-about__in"><div class="rk-h-about__img"><img src="' . esc_url( get_theme_file_uri( 'assets/img/marcel.webp' ) ) . '" alt="Marcel Weber von Rookie Business" width="200" height="200" loading="lazy"></div><div>'
		. '<p class="rk-h-kick">Über den Shop</p><h2 class="rk-h-h2">Dein Trading Card Shop für Einzelkarten</h2>'
		. '<p>Rookie Business ist ein Online Shop für Sportkarten und Pokémon Karten. Hinter dem Shop steht Marcel, selbst Sammler und seit Jahren im Kartenbusiness. Statt ganze Boxen zu kaufen, findest du hier genau die Karte, die dir in der Sammlung fehlt.</p>'
		. '<p>Im Sortiment sind Football Karten der NFL, Basketball Karten der NBA, Fußball Sammelkarten aus Bundesliga und Champions League, Baseball Karten der MLB und Pokémon Karten. Du findest <a href="' . esc_url( home_url( '/ratgeber/was-ist-eine-rookie-card/' ) ) . '">Rookie Cards</a>, <a href="' . esc_url( home_url( '/ratgeber/parallels-refractors-numbered-karten/' ) ) . '">Refractors, Parallels und nummerierte Karten</a> sowie Inserts aus Topps Chrome, Topps Flagship, Panini Prizm, Mosaic, Donruss und Select.</p>'
		. '<p>Jede Karte wird einzeln gescannt und mit Vorder und Rückseite gezeigt, damit du den Zustand selbst beurteilen kannst. Bezahlt wird sicher über PayPal, verschickt wird schnell und gut geschützt.</p>'
		. '</div></div></section>';

	/* Newsletter */
	if ( shortcode_exists( 'rookie_newsletter' ) ) {
		$o .= '<section class="rk-h-nl" id="newsletter"><div class="rk-h-wrap rk-h-nl__in"><div><p class="rk-h-kick">Newsletter</p><h2 class="rk-h-h2">15 % auf deine erste Bestellung</h2><p>Neue Karten, Angebote und Ratgeber direkt ins Postfach. Abmelden geht jederzeit.</p></div><div>%%RK_NL%%</div></div></section>';
	}

	/* FAQ */
	$faq = array(
		array( 'Wie viel kostet der Versand?', 'In Deutschland 1,10 € pro Bestellung im gepolsterten Umschlag, egal wie viele Karten. Versichert mit Sendungsnummer kostet es 7,69 €, in die EU 14,49 €. Ab 70 € Warenwert ist der Versand in Deutschland kostenlos.' ),
		array( 'Wie schnell wird meine Bestellung verschickt?', 'Wir verschicken an einem Werktag.' ),
		array( 'Wie funktioniert der Mengenrabatt?', 'Ab 5 Karten gibt es 5 %, ab 10 Karten 10 % und ab 15 Karten 20 % Rabatt. Der Rabatt wird im Warenkorb automatisch abgezogen und ist nicht mit dem Newsletter Gutschein kombinierbar.' ),
		array( 'Sind die Bilder echte Fotos der Karten?', 'Ja. Jede Karte wird einzeln gescannt, du siehst Vorder und Rückseite genau der Karte, die du bekommst. Scanlinien oder Staub auf den Bildern kommen vom Scanner, nicht von der Karte.' ),
		array( 'Wie werden die Karten verpackt?', 'Jede Karte kommt je nach Karte in Penny Sleeve, Team Bag oder Toploader im gepolsterten Umschlag.' ),
		array( 'Wie kann ich bezahlen?', 'Über PayPal, mit Debit und Kreditkarte, Apple Pay oder Google Pay. Die Zahlung läuft sicher über PayPal.' ),
		array( 'Kauft ihr auch Karten an?', 'Ja, wir kaufen Sportkarten und Pokémon Karten an, auch einzelne Karten. Schick uns Fotos und deinen Wunschpreis über die Seite Karten verkaufen.' ),
	);
	$f  = '';
	$ld = array();
	foreach ( $faq as $q ) {
		$f   .= '<details class="rk-h-faq__i"><summary>' . esc_html( $q[0] ) . '</summary><p>' . esc_html( $q[1] ) . '</p></details>';
		$ld[] = array( '@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $q[1] ) );
	}
	$o .= '<section class="rk-h-sec rk-h-faq"><div class="rk-h-wrap rk-h-faq__in"><div><p class="rk-h-kick">FAQ</p><h2 class="rk-h-h2">Häufige Fragen</h2><p>Noch was offen? Schreib uns an <a href="mailto:shop@rookie-business.de">shop@rookie-business.de</a>.</p></div><div>' . $f . '</div></div>'
		. '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $ld ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script></section>';

	/* Service Leiste */
	$svc = array( array( 'truck', 'Schneller Versand', 'an einem Werktag' ), array( 'box', 'Sicher verpackt', 'Sleeve, Team Bag oder Toploader' ), array( 'shield', 'Sicher bezahlen', 'über PayPal' ), array( 'back', '14 Tage Widerruf', 'ganz unkompliziert' ) );
	$s   = '';
	foreach ( $svc as $x ) {
		$s .= '<li><span class="rk-h-svc__ic">' . rk_home_ico( $x[0] ) . '</span><span><b>' . esc_html( $x[1] ) . '</b>' . esc_html( $x[2] ) . '</span></li>';
	}
	$o .= '<section class="rk-h-svc"><div class="rk-h-wrap"><ul>' . $s . '</ul></div></section>';

	$o .= '</div><script>document.querySelectorAll(".rk-h-sec").forEach(function(s){var t=s.querySelector(".rk-h-track");if(!t)return;s.querySelectorAll(".rk-h-arrow").forEach(function(b){b.addEventListener("click",function(){t.scrollBy({left:(+b.dataset.dir)*t.clientWidth*0.85,behavior:"smooth"});});});});</script>';

	set_transient( 'rk_home_html_v5', $o, 30 * MINUTE_IN_SECONDS );
	return str_replace( '%%RK_NL%%', $nl, $o );
} );

add_action( 'wp_head', function () {
	if ( ! is_front_page() ) {
		return;
	}
	echo '<style id="rk-home">' . <<<'RKH'
.rk-h{--h-red:#d40000;--h-ink:#111;--h-mute:#666;--h-line:#e8e8e8;--h-soft:#f5f3ef;font-family:Roboto,system-ui,sans-serif;color:var(--h-ink)}
.rk-h a{color:inherit}
.rk-h-wrap{max-width:1200px;margin:0 auto;padding:0 24px;box-sizing:border-box}
.rk-h-sec{padding:72px 0 0}
.rk-h-h1,.rk-h-h2{font-family:Oswald,sans-serif;font-weight:500;letter-spacing:.01em;margin:0;color:var(--h-ink)}
.rk-h-h1{font-size:clamp(36px,5vw,62px);line-height:1.02;text-transform:uppercase}
.rk-h-h2{font-size:clamp(24px,2.6vw,34px);line-height:1.1}
.rk-h-h2--light{color:#fff}
.rk-h-kick{font-size:12px!important;letter-spacing:.14em;text-transform:uppercase;color:var(--h-red)!important;font-weight:700;margin:0 0 10px!important}
.rk-h-kick--light{color:#ff6b6b!important}
.rk-h-sub{margin:6px 0 0;color:var(--h-mute);font-size:15px}
.rk-h-center{text-align:center}
.rk-h-btns{display:flex;gap:12px;flex-wrap:wrap;margin:26px 0 0}
.rk-h-btn{display:inline-flex;align-items:center;justify-content:center;padding:14px 22px;border-radius:6px;font-weight:700;font-size:14px;letter-spacing:.04em;text-transform:uppercase;text-decoration:none!important;transition:transform .15s,background .15s,color .15s;border:2px solid transparent}
.rk-h-btn--red{background:var(--h-red);color:#fff!important}
.rk-h-btn--red:hover{background:#a80000;transform:translateY(-1px)}
.rk-h-btn--ghost{border-color:var(--h-ink);color:var(--h-ink)!important;background:#fff}
.rk-h-btn--ghost:hover{background:var(--h-ink);color:#fff!important}
.rk-h-more{font-size:13px;font-weight:700;text-decoration:none!important;border-bottom:2px solid var(--h-red);padding-bottom:2px;white-space:nowrap}
/* Hero */
.rk-h-hero{background:linear-gradient(120deg,#f5f3ef 0%,#f5f3ef 55%,#ece7df 100%);overflow:hidden}
.rk-h-hero__in{display:grid;grid-template-columns:1.1fr 1fr;gap:40px;align-items:center;min-height:520px;padding-top:56px;padding-bottom:56px}
.rk-h-lead{font-size:18px;line-height:1.55;color:#333;max-width:520px;margin:18px 0 0}
.rk-h-hero__facts{list-style:none;padding:0;margin:30px 0 0;display:flex;gap:26px;flex-wrap:wrap;font-size:13px;color:var(--h-mute)}
.rk-h-hero__facts b{display:block;font-family:Oswald,sans-serif;font-size:22px;color:var(--h-ink);font-weight:500}
.rk-h-fan{position:relative;height:440px}
.rk-h-fan__c{position:absolute;top:50%;left:50%;width:52%;transition:transform .3s;filter:drop-shadow(0 18px 30px rgba(0,0,0,.22))}
.rk-h-fan__c img{width:100%;height:auto;display:block;border-radius:6px}
.rk-h-fan__c--0{transform:translate(-50%,-50%) rotate(0);z-index:3}
.rk-h-fan__c--1{transform:translate(-105%,-46%) rotate(-11deg);z-index:2}
.rk-h-fan__c--2{transform:translate(5%,-46%) rotate(11deg);z-index:1}
.rk-h-fan:hover .rk-h-fan__c--1{transform:translate(-115%,-48%) rotate(-14deg)}
.rk-h-fan:hover .rk-h-fan__c--2{transform:translate(15%,-48%) rotate(14deg)}
/* Rabatte */
.rk-h-deals__grid{display:grid;grid-template-columns:1.6fr 1fr 1fr 1fr;gap:16px;margin-top:22px}
.rk-h-deal{display:block;background:var(--h-soft);border-radius:12px;padding:22px;text-decoration:none!important;transition:transform .18s,box-shadow .18s}
a.rk-h-deal:hover{transform:translateY(-3px);box-shadow:0 12px 28px rgba(0,0,0,.08)}
.rk-h-deal p{margin:0}
.rk-h-deal__k{font-size:11px;letter-spacing:.14em;text-transform:uppercase;font-weight:700;color:var(--h-red)}
.rk-h-deal__h{font-family:Oswald,sans-serif;font-size:22px;margin:8px 0 14px!important;line-height:1.15}
.rk-h-deal__big{font-family:Oswald,sans-serif;font-size:54px;line-height:1;margin:10px 0 10px!important}
.rk-h-deal__s{font-size:13px;color:var(--h-mute);line-height:1.45}
.rk-h-deal--main{background:#fff;border:2px solid var(--h-ink)}
.rk-h-deal--dark{background:var(--h-ink);color:#fff}.rk-h-deal--dark .rk-h-deal__h{color:#fff!important}
.rk-h-deal--dark .rk-h-deal__s{color:#bbb}
.rk-h-steps{list-style:none;padding:0;margin:0 0 12px;display:grid;grid-template-columns:repeat(3,1fr);gap:8px}
.rk-h-steps li{background:var(--h-soft);border-radius:8px;padding:12px 8px;text-align:center}
.rk-h-steps li:last-child{background:var(--h-red);color:#fff}
.rk-h-steps b{display:block;font-family:Oswald,sans-serif;font-size:26px;line-height:1;font-weight:500}
.rk-h-steps span{font-size:12px;opacity:.85}
/* Karten Reihen */
.rk-h-row__head{display:flex;justify-content:space-between;align-items:flex-end;gap:20px;margin-bottom:22px}
.rk-h-row__nav{display:flex;align-items:center;gap:8px}
.rk-h-row__nav .rk-h-more{margin-right:10px}
.rk-h-arrow{width:38px;height:38px;border-radius:50%;border:1px solid var(--h-line);background:#fff;font-size:22px;line-height:1;cursor:pointer;color:var(--h-ink);transition:all .15s}
.rk-h-arrow:hover{border-color:var(--h-red);color:var(--h-red)}
.rk-h-track{list-style:none;margin:0;padding:0 0 8px;display:grid;grid-auto-flow:column;grid-auto-columns:calc((100% - 4*16px)/5);gap:16px;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none}
.rk-h-track::-webkit-scrollbar{display:none}
.rk-h-card{scroll-snap-align:start}
.rk-h-grid{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(5,1fr);gap:28px 16px}
.rk-h-card a{display:flex;flex-direction:column;height:100%;text-decoration:none!important}
.rk-h-card__pic{position:relative;display:flex;align-items:center;justify-content:center;background:var(--h-soft);border-radius:10px;aspect-ratio:1/1;padding:14px;box-sizing:border-box;transition:background .2s}
.rk-h-card__pic img{max-width:100%;max-height:100%;width:auto;height:auto;object-fit:contain;filter:drop-shadow(0 6px 10px rgba(0,0,0,.15));transition:transform .25s}
.rk-h-card a:hover .rk-h-card__pic img{transform:scale(1.05) rotate(-1deg)}
.rk-h-card__badge{position:absolute;top:10px;left:10px;background:var(--h-red);color:#fff;font-size:11px;font-weight:700;padding:4px 8px;border-radius:4px}
.rk-h-card__t{font-size:13px;line-height:1.35;margin:10px 0 4px;color:#222;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.rk-h-card__p{font-weight:800;color:var(--h-red);font-size:15px;margin-top:auto}
.rk-h-card__p del{color:#999;font-weight:400;margin-right:4px}
.rk-h-card__p ins{text-decoration:none}
/* Ligen */
.rk-h-ligen__grid{display:grid;grid-template-columns:repeat(5,1fr);gap:16px;margin-top:22px}
.rk-h-liga{position:relative;display:grid;grid-template-rows:1fr auto;border-radius:12px;overflow:hidden;background:var(--h-ink);color:#fff!important;text-decoration:none!important;aspect-ratio:3/4}
.rk-h-liga__img{position:relative;min-height:0;background:radial-gradient(circle at 50% 35%,#3a3a3a,#111 70%)}
.rk-h-liga__img img{position:absolute;left:50%;top:50%;height:82%!important;width:auto!important;max-width:86%;object-fit:contain;transform:translate(-50%,-50%) rotate(-4deg);transition:transform .3s;filter:drop-shadow(0 10px 18px rgba(0,0,0,.5))}
.rk-h-liga:hover .rk-h-liga__img img{transform:translate(-50%,-50%) rotate(0) scale(1.06)}
.rk-h-liga__txt{padding:14px 16px;border-top:3px solid var(--h-red)}
.rk-h-liga__txt b{display:block;font-family:Oswald,sans-serif;font-size:24px;font-weight:500;line-height:1;color:#fff}
.rk-h-liga__txt span{font-size:12px;color:#bbb}
/* Warum */
.rk-h-dark{background:#1a0d0d;background:linear-gradient(135deg,#140808,#2a0b0b);color:#fff;padding:80px 0;margin-top:80px}
.rk-h-usp{list-style:none;padding:0;margin:34px 0 34px;display:grid;grid-template-columns:repeat(3,1fr);gap:26px 34px}
.rk-h-usp li{display:grid;grid-template-columns:46px 1fr;gap:4px 14px;align-items:start}
.rk-h-usp__ic{grid-row:span 2;width:46px;height:46px;border-radius:12px;background:rgba(212,0,0,.18);color:#ff5a5a;display:grid;place-items:center}
.rk-h-usp__ic svg{width:24px;height:24px}
.rk-h-usp b{font-size:16px}
.rk-h-usp span{font-size:14px;line-height:1.5;color:#c9bcbc}
/* Bewertungen */
.rk-h-reviews__head{display:flex;justify-content:space-between;align-items:flex-end;gap:20px;flex-wrap:wrap}
.rk-h-score{display:flex;flex-direction:column;align-items:flex-end;gap:2px}
.rk-h-score b{font-family:Oswald,sans-serif;font-size:28px;font-weight:500}
.rk-h-score span:last-child{font-size:13px;color:var(--h-mute)}
.rk-h-stars{color:#ffb400;letter-spacing:2px;font-size:16px}
.rk-h-revs{list-style:none;padding:0;margin:24px 0 0;display:grid;grid-template-columns:repeat(3,1fr);gap:16px}
.rk-h-rev{background:var(--h-soft);border-radius:12px;padding:20px;display:flex;flex-direction:column;gap:10px}
.rk-h-rev p{margin:0;font-size:15px;line-height:1.5}
.rk-h-rev__who{font-size:12px;color:var(--h-mute);margin-top:auto}
.rk-h-reviews__foot{font-size:13px;color:var(--h-mute);margin:18px 0 0}
/* Über */
.rk-h-about__in{display:grid;grid-template-columns:200px 1fr;gap:44px;align-items:start;background:var(--h-soft);border-radius:16px;padding:44px}
.rk-h-about__img img{width:200px;height:200px;border-radius:50%;object-fit:cover;border:5px solid #fff;box-shadow:0 10px 24px rgba(0,0,0,.1)}
.rk-h-about p{font-size:15px;line-height:1.7;color:#333;margin:12px 0 0}
.rk-h-about a{color:var(--h-red);text-decoration:underline}
/* Ratgeber */
.rk-h-posts{display:grid;grid-template-columns:repeat(3,1fr);gap:16px}
.rk-h-post{text-decoration:none!important;display:flex;flex-direction:column;gap:10px;background:#fff;border:1px solid var(--h-line);border-radius:12px;padding:22px;transition:border-color .18s,box-shadow .18s,transform .18s}
.rk-h-post:hover{border-color:var(--h-red);box-shadow:0 12px 28px rgba(0,0,0,.07);transform:translateY(-2px)}
.rk-h-post__meta{display:flex;align-items:center;gap:10px;font-size:12px;color:var(--h-mute)}
.rk-h-post__tag{background:#fbeeee;color:var(--h-red);font-weight:700;font-size:11px;letter-spacing:.06em;text-transform:uppercase;padding:4px 9px;border-radius:999px}
.rk-h-post b{font-family:Oswald,sans-serif;font-size:20px;font-weight:500;line-height:1.2;color:var(--h-ink)}
.rk-h-post__ex{font-size:14px;line-height:1.55;color:#555}
.rk-h-post__go{margin-top:auto;font-size:13px;font-weight:700;color:var(--h-red)}
/* Newsletter */
.rk-h-nl{background:#fbeeee;padding:64px 0;margin-top:80px}
.rk-h-nl__in{display:grid;grid-template-columns:1fr 1fr;gap:40px;align-items:center}
.rk-h-nl p{color:#444}
.rk-h-nl .rk-nl__label{display:none}
.rk-h-nl .rk-nl__row{display:flex;gap:0;margin:0 0 12px;border:2px solid var(--h-ink);border-radius:8px;overflow:hidden;background:#fff}
.rk-h-nl .rk-nl__email{flex:1;border:0!important;padding:15px 16px!important;font:15px Roboto,sans-serif!important;background:#fff!important;color:var(--h-ink)!important;outline:none;min-width:0}
.rk-h-nl .rk-nl__btn{border:0!important;background:var(--h-red)!important;color:#fff!important;padding:0 22px!important;font:700 14px Roboto,sans-serif!important;letter-spacing:.04em;text-transform:uppercase;cursor:pointer;border-radius:0!important}
.rk-h-nl .rk-nl__btn:hover{background:#a80000!important}
.rk-h-nl .rk-nl__hp{position:absolute!important;left:-9999px!important;width:1px;height:1px;opacity:0}
.rk-h-nl .rk-nl__consent{display:flex;gap:8px;align-items:flex-start;font-size:12px;line-height:1.5;color:#555}
.rk-h-nl .rk-nl__consent input{margin-top:2px;accent-color:var(--h-red)}
.rk-h-nl .rk-nl__consent a{color:inherit}
/* FAQ */
.rk-h-faq__in{display:grid;grid-template-columns:1fr 1.6fr;gap:50px;align-items:start}
.rk-h-faq__in>div>p{color:var(--h-mute);font-size:14px}
.rk-h-faq__in a{color:var(--h-red)}
.rk-h-faq__i{border-bottom:1px solid var(--h-line)}
.rk-h-faq__i summary{list-style:none;cursor:pointer;padding:18px 30px 18px 0;font-weight:700;font-size:16px;position:relative}
.rk-h-faq__i summary::-webkit-details-marker{display:none}
.rk-h-faq__i summary::after{content:"+";position:absolute;right:4px;top:50%;transform:translateY(-50%);font-size:24px;font-weight:300;color:var(--h-red)}
.rk-h-faq__i[open] summary::after{content:"−"}
.rk-h-faq__i p{margin:0 0 18px;font-size:15px;line-height:1.6;color:#444}
/* Service */
.rk-h-svc{background:var(--h-soft);margin-top:80px;padding:30px 0}
.rk-h-svc ul{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(4,1fr);gap:20px}
.rk-h-svc li{display:flex;align-items:center;gap:12px;font-size:13px;color:var(--h-mute)}
.rk-h-svc b{display:block;color:var(--h-ink);font-size:14px}
.rk-h-svc__ic{width:40px;height:40px;border-radius:50%;background:#fff;display:grid;place-items:center;color:var(--h-red);flex:none}
.rk-h-svc__ic svg{width:20px;height:20px}
@media(max-width:1000px){
.rk-h-grid{grid-template-columns:repeat(3,1fr)}
.rk-h-hero__in{grid-template-columns:1fr;min-height:0}
.rk-h-fan{height:330px}
.rk-h-deals__grid{grid-template-columns:1fr 1fr}
.rk-h-track{grid-auto-columns:calc((100% - 2*16px)/3)}
.rk-h-ligen__grid{grid-template-columns:repeat(3,1fr)}
.rk-h-usp,.rk-h-revs,.rk-h-posts{grid-template-columns:1fr 1fr}
.rk-h-faq__in,.rk-h-nl__in{grid-template-columns:1fr;gap:20px}
.rk-h-svc ul{grid-template-columns:1fr 1fr}
}
@media(max-width:640px){
.rk-h-grid{grid-template-columns:1fr 1fr}
.rk-h-sec{padding-top:52px}
.rk-h-deals__grid,.rk-h-usp,.rk-h-revs,.rk-h-posts{grid-template-columns:1fr}
.rk-h-track{grid-auto-columns:46%}
.rk-h-ligen__grid{grid-template-columns:1fr 1fr}
.rk-h-about__in{grid-template-columns:1fr;padding:26px}
.rk-h-about__img img{width:120px;height:120px}
.rk-h-row__nav .rk-h-arrow{display:none}
.rk-h-fan{height:280px}
}
RKH
	. '</style>'; // phpcs:ignore
}, 1004 );

/* Footer: Zahlungsarten mit Symbolen (Bilder aus dem PayPal Payments Plugin) */
function rk_footer_pay() {
	$b   = plugins_url( 'woocommerce-paypal-payments/modules/' );
	$ico = array(
		'PayPal'      => $b . 'ppcp-wc-gateway/assets/images/paypal.svg',
		'Visa'        => $b . 'ppcp-wc-gateway/assets/images/visa.svg',
		'Mastercard'  => $b . 'ppcp-wc-gateway/assets/images/mastercard.svg',
		'American Express' => $b . 'ppcp-wc-gateway/assets/images/amex.svg',
		'Apple Pay'   => $b . 'ppcp-applepay/assets/images/applepay.svg',
		'Google Pay'  => $b . 'ppcp-googlepay/assets/images/googlepay.svg',
	);
	$o = '<div class="rk-pay"><span class="rk-pay__t">Sicher bezahlen mit</span><ul>';
	foreach ( $ico as $n => $u ) {
		$o .= '<li title="' . esc_attr( $n ) . '"><img src="' . esc_url( $u ) . '" alt="' . esc_attr( $n ) . '" width="46" height="30" loading="lazy"></li>';
	}
	return $o . '</ul><a class="rk-pay__more" href="' . esc_url( home_url( '/bezahlmoeglichkeiten/' ) ) . '">Alle Zahlungsarten</a></div>';
}
add_shortcode( 'rk_footer_pay', 'rk_footer_pay' );
add_action( 'wp_head', function () {
	echo '<style id="rk-pay">.rk-pay{display:flex;align-items:center;gap:14px;flex-wrap:wrap;border-top:1px solid rgba(255,255,255,.15);margin-top:34px;padding-top:22px}.rk-pay__t{font-size:12px;letter-spacing:.12em;text-transform:uppercase;opacity:.7}.rk-pay ul{list-style:none;margin:0;padding:0;display:flex;gap:8px;flex-wrap:wrap}.rk-pay li{background:#fff;border-radius:6px;width:58px;height:38px;display:grid;place-items:center;padding:4px 6px;box-sizing:border-box}.rk-pay img{max-width:100%;max-height:26px;width:auto;height:auto;display:block}.rk-pay__more{font-size:12px;opacity:.75;margin-left:auto}</style>'; // phpcs:ignore
}, 1005 );

/* Karten verkaufen neu (11.12.2026): hell, klar, 3 Schritte */
add_action( 'wp_head', function () {
	if ( ! is_page( 'karten-verkaufen' ) ) {
		return;
	}
	echo '<style id="rk-sv">' . <<<'RKSV'
body.page .wp-block-post-title:has(+ * .rk-sv),body.page main .wp-block-post-title{display:none!important}
.rk-sv{width:100vw;max-width:100vw!important;margin-left:calc(50% - 50vw)!important;margin-right:calc(50% - 50vw)!important}
.rk-sv{--s-red:#d40000;--s-ink:#111;--s-mute:#666;--s-line:#e5e5e5;--s-soft:#f5f3ef;font-family:Roboto,system-ui,sans-serif;color:var(--s-ink)}
.rk-sv__wrap{max-width:1100px;margin:0 auto;padding:0 24px;box-sizing:border-box}
.rk-sv__sec{padding:64px 0 0}
.rk-sv__h1,.rk-sv__h2{font-family:Oswald,sans-serif;font-weight:500;margin:0;color:var(--s-ink)}
.rk-sv__h1{font-size:clamp(34px,4.6vw,56px);line-height:1.04;text-transform:uppercase}
.rk-sv__h2{font-size:clamp(24px,2.6vw,32px);line-height:1.1;margin-bottom:18px}
.rk-sv__kick{font-size:12px;letter-spacing:.14em;text-transform:uppercase;color:var(--s-red);font-weight:700;margin:0 0 10px}
.rk-sv__hero{background:var(--s-soft);padding:56px 0}
.rk-sv__hero-in{display:grid;grid-template-columns:1.3fr 1fr;gap:40px;align-items:center}
.rk-sv__lead{font-size:18px;line-height:1.55;color:#333;margin:16px 0 0;max-width:560px}
.rk-sv__btns{display:flex;gap:18px;align-items:center;flex-wrap:wrap;margin-top:26px}
.rk-sv__btn{background:var(--s-red);color:#fff!important;text-decoration:none!important;padding:15px 24px;border-radius:6px;font-weight:700;font-size:14px;letter-spacing:.04em;text-transform:uppercase;transition:background .15s,transform .15s}
.rk-sv__btn:hover{background:#a80000;transform:translateY(-1px)}
.rk-sv__link{font-weight:700;font-size:14px;color:var(--s-ink)!important;text-decoration:none!important;border-bottom:2px solid var(--s-red)}
.rk-sv__facts{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:1fr 1fr;gap:12px}
.rk-sv__facts li{background:#fff;border-radius:12px;padding:18px}
.rk-sv__facts b{display:block;font-family:Oswald,sans-serif;font-size:26px;font-weight:500;color:var(--s-red)}
.rk-sv__facts span{font-size:13px;color:var(--s-mute)}
.rk-sv__steps{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(3,1fr);gap:18px;counter-reset:none}
.rk-sv__steps li{border:1px solid var(--s-line);border-radius:12px;padding:24px;display:flex;flex-direction:column;gap:8px}
.rk-sv__steps i{font-style:normal;width:40px;height:40px;border-radius:50%;background:var(--s-red);color:#fff;display:grid;place-items:center;font-family:Oswald,sans-serif;font-size:20px}
.rk-sv__steps b{font-size:17px}
.rk-sv__steps span{font-size:14px;line-height:1.55;color:var(--s-mute)}
.rk-sv__two{display:grid;grid-template-columns:1fr 1fr;gap:44px}
.rk-sv__chips{list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:8px}
.rk-sv__chips li{border:1px solid var(--s-line);border-radius:999px;padding:8px 14px;font-size:13px;background:#fff}
.rk-sv__note{font-size:14px;color:var(--s-mute);margin:16px 0 0}
.rk-sv__why ul{list-style:none;margin:0;padding:0}
.rk-sv__why li{padding:12px 0 12px 30px;border-bottom:1px solid var(--s-line);position:relative;font-size:15px;line-height:1.5;color:#333}
.rk-sv__why li::before{content:"✓";position:absolute;left:0;top:11px;color:var(--s-red);font-weight:800}
.rk-sv__form-wrap{background:#fff;border:1px solid var(--s-line);border-radius:16px;padding:36px;box-shadow:0 20px 50px rgba(0,0,0,.06)}
.rk-sv__form-head p{color:var(--s-mute);margin:-8px 0 10px;font-size:14px}
.rk-sv .rk-ak{margin-top:10px}
.rk-sv .rk-ak__step{border:0;margin:0 0 22px;padding:22px 0 0;border-top:1px solid var(--s-line)}
.rk-sv .rk-ak__step legend{display:flex;align-items:center;gap:10px;font-family:Oswald,sans-serif;font-size:20px;padding:0 0 12px;color:var(--s-ink)}
.rk-sv .rk-ak__step legend i{font-style:normal;width:30px;height:30px;border-radius:50%;background:var(--s-ink);color:#fff;display:grid;place-items:center;font-size:15px}
.rk-sv .rk-ak__grid{display:grid;grid-template-columns:1fr 1fr;gap:4px 18px}
.rk-sv .rk-ak__grid--3{grid-template-columns:repeat(3,1fr)}
.rk-sv .rk-ak label{display:flex;flex-direction:column;gap:6px;font-family:Roboto,sans-serif!important;font-size:13px!important;font-weight:600;letter-spacing:0!important;text-transform:none!important;color:#333!important;margin-bottom:14px}
.rk-sv .rk-ak small{color:var(--s-mute)!important;font-weight:400}
.rk-sv .rk-ak input[type=text],.rk-sv .rk-ak input[type=email],.rk-sv .rk-ak select,.rk-sv .rk-ak textarea{width:100%;box-sizing:border-box;background:#fff!important;color:var(--s-ink)!important;border:1px solid #d6d6d6!important;border-radius:8px!important;padding:12px 14px!important;font:15px Roboto,sans-serif!important}
.rk-sv .rk-ak textarea{min-height:90px}
.rk-sv .rk-ak input:focus,.rk-sv .rk-ak select:focus,.rk-sv .rk-ak textarea:focus{outline:none;border-color:var(--s-red)!important;box-shadow:0 0 0 3px rgba(212,0,0,.12)}
.rk-sv .rk-ak__file input{background:#fff!important;border:1px dashed #c9c9c9!important;border-radius:8px;color:#555!important;padding:12px!important;font:14px Roboto,sans-serif!important}
.rk-sv .rk-ak__drop{background:var(--s-soft);border:2px dashed #d9d2c7;border-radius:12px;padding:22px;text-align:center;transition:border-color .15s,background .15s}
.rk-sv .rk-ak__drop:hover{border-color:var(--s-red);background:#fff6f6}
.rk-sv .rk-ak__dropt{font-weight:400;color:var(--s-mute);font-size:13px}
.rk-sv .rk-ak__dropt b{display:block;font-size:16px;color:var(--s-ink);margin-bottom:4px}
.rk-sv .rk-ak__drop input{border:0!important;background:transparent!important;text-align:center}
.rk-sv .rk-ak .rk-ak__c{flex-direction:row!important;align-items:flex-start;gap:10px;font-weight:400!important;color:#555!important;line-height:1.5}
.rk-sv .rk-ak .rk-ak__c input{margin-top:3px;width:18px;height:18px;flex:none;accent-color:var(--s-red)}
.rk-sv .rk-ak button{width:100%;margin-top:6px;background:var(--s-red)!important;color:#fff!important;border:0;border-radius:8px!important;padding:17px 24px;font:700 15px Roboto,sans-serif!important;letter-spacing:.04em;text-transform:uppercase;cursor:pointer;transition:background .15s}
.rk-sv .rk-ak button:hover{background:#a80000!important}
.rk-sv .rk-ak__ok,.rk-sv .rk-ak__err{border-radius:10px;color:var(--s-ink)}
.rk-sv__faq details{border-bottom:1px solid var(--s-line)}
.rk-sv__faq summary{list-style:none;cursor:pointer;padding:16px 30px 16px 0;font-weight:700;position:relative}
.rk-sv__faq summary::-webkit-details-marker{display:none}
.rk-sv__faq summary::after{content:"+";position:absolute;right:4px;top:50%;transform:translateY(-50%);font-size:22px;color:var(--s-red)}
.rk-sv__faq details[open] summary::after{content:"−"}
.rk-sv__faq p{margin:0 0 16px;color:#444;line-height:1.6}
.rk-sv__faq{padding-bottom:70px}
@media(max-width:900px){.rk-sv__hero-in,.rk-sv__two{grid-template-columns:1fr}.rk-sv__steps{grid-template-columns:1fr}.rk-sv .rk-ak__grid,.rk-sv .rk-ak__grid--3{grid-template-columns:1fr}.rk-sv__form-wrap{padding:22px}}
RKSV
	. '</style><script>document.addEventListener("change",function(e){var i=e.target;if(i.matches&&i.matches(".rk-ak__drop input[type=file]")){var t=i.closest(".rk-ak__drop").querySelector(".rk-ak__dropt b");if(t)t.textContent=i.files.length?i.files.length+" Foto"+(i.files.length>1?"s":"")+" ausgewählt":"Fotos hochladen *";}});</script>'; // phpcs:ignore
}, 1006 );

/* Shop Seite: kurzer Ratgeber Text zu Einzelkarten unter dem Raster (11.12.2026) */
add_filter( 'render_block_woocommerce/product-collection', function ( $content, $block ) {
	if ( is_admin() || ! function_exists( 'is_shop' ) || ! is_shop() || is_paged() || empty( $block['attrs']['query']['inherit'] ) ) {
		return $content;
	}
	$rg  = home_url( '/ratgeber/' );
	$box = '<section class="rk-shoptxt"><h2>Einzelkarten kaufen: so findest du die richtige Karte</h2><div class="rk-shoptxt__grid">'
		. '<div><b>Gezielt suchen</b><p>Tipp Spieler, Set oder Kartennummer in die Suche, zum Beispiel „Jeanty Mosaic“ oder „#302“. Links grenzt du mit Sportart, Mannschaft, Position, Kartenart und Preis weiter ein.</p></div>'
		. '<div><b>Base, Parallel oder Insert?</b><p>Base ist die Grundversion einer Karte. Parallels zeigen dasselbe Motiv in anderer Farbe oder als Refractor und sind oft nummeriert, etwa /99. Inserts sind eigene Serien mit eigenem Design. <a href="' . esc_url( $rg . 'parallels-refractors-numbered-karten/' ) . '">Mehr dazu</a></p></div>'
		. '<div><b>Rookie Cards erkennen</b><p>Eine Rookie Card stammt aus dem ersten Jahr eines Spielers und trägt meist das RC Logo. Bei uns steht „Rookie“ direkt im Titel. <a href="' . esc_url( $rg . 'was-ist-eine-rookie-card/' ) . '">Was ist eine Rookie Card?</a></p></div>'
		. '<div><b>Zustand selbst prüfen</b><p>Auf den Scans siehst du Ecken, Kanten, Oberfläche und Zentrierung. Willst du eine Karte graden lassen, lohnt der genaue Blick auf die Rückseite. <a href="' . esc_url( $rg . 'kartenzustand-near-mint-bis-played/' ) . '">Zustand erklärt</a></p></div>'
		. '</div></section>';
	return $content . $box;
}, 20, 2 );
add_action( 'wp_head', function () {
	if ( ! function_exists( 'is_shop' ) || ! is_shop() ) {
		return;
	}
	echo '<style id="rk-shoptxt">.rk-shoptxt{margin:56px 0 10px;padding:32px;background:#f5f3ef;border-radius:14px}.rk-shoptxt h2{font-family:Oswald,sans-serif;font-weight:500;font-size:24px;margin:0 0 18px}.rk-shoptxt__grid{display:grid;grid-template-columns:repeat(4,1fr);gap:24px}.rk-shoptxt b{display:block;font-size:15px;margin-bottom:6px}.rk-shoptxt p{font-size:14px;line-height:1.6;color:#444;margin:0}.rk-shoptxt a{color:#d40000}@media(max-width:900px){.rk-shoptxt__grid{grid-template-columns:1fr 1fr}}@media(max-width:600px){.rk-shoptxt{padding:22px}.rk-shoptxt__grid{grid-template-columns:1fr}}</style>'; // phpcs:ignore
}, 1007 );

/* Kartenraster: Karte im Warenkorb, Button bleibt rot gefüllt mit Haken (11.12.2026) */
add_action( 'wp_footer', function () {
	if ( ! function_exists( 'is_shop' ) || ! ( is_shop() || is_product_taxonomy() || is_search() || is_front_page() ) ) {
		return;
	}
	echo '<style id="rk-incart">.rk-kt-buy .rk-in-cart{background:#d40000!important;color:#fff!important;border-color:#d40000!important}.rk-kt-buy .rk-in-cart::before{-webkit-mask-image:none!important;mask-image:none!important;background:none!important;content:"✓"!important;width:auto!important;flex:none!important;font-weight:800}</style>'
		. '<script>(function(){function mark(){document.querySelectorAll(".rk-kt-buy .wc-block-components-product-button__button").forEach(function(b){b.classList.toggle("rk-in-cart",/im Warenkorb/i.test(b.textContent));});}mark();new MutationObserver(mark).observe(document.body,{subtree:true,childList:true,characterData:true});})();</script>'; // phpcs:ignore
}, 50 );

/* ------------------------------------------------------------------
 * Ratgeber neu (11.12.2026): hell und übersichtlich, Stock Fotos
 * (Unsplash, Fotograf in der Bildunterschrift), Inhaltsverzeichnis,
 * Lesezeit, ein zweites Foto in der Mitte. Übersicht als Karten.
 * ------------------------------------------------------------------ */
function rk_rg_stock( $slug ) {
	$m = array(
		'2026-27-topps-flagship-bundesliga-checkliste' => array( 10229, 10223 ),
		'sammelkarten-wert-herausfinden'               => array( 10230, 10225 ),
		'2026-topps-flagship-nfl-checkliste'           => array( 10231, 10227 ),
		'japanische-pokemon-karten-sammeln'            => array( 10232, 10224 ),
		'was-ist-eine-rookie-card'                     => array( 10233, 10217 ),
		'parallels-refractors-numbered-karten'         => array( 10234, 10228 ),
		'karten-graden-lassen-psa-bgs-sgc'             => array( 10235, 10226 ),
		'sammelkarten-richtig-lagern'                  => array( 10236, 10222 ),
		'kartenzustand-near-mint-bis-played'           => array( 10237, 10225 ),
		'topps-chrome-vs-panini-prizm'                 => array( 10238, 10217 ),
		'nfl-rookie-cards-kaufen'                      => array( 10239, 10223 ),
		'ratgeber'                                     => array( 10224, 0 ),
	);
	return $m[ $slug ] ?? array( 10217, 0 );
}

function rk_rg_fig( $att, $cls, $eager = false ) {
	if ( ! $att || ! wp_attachment_is_image( $att ) ) {
		return '';
	}
	$img = wp_get_attachment_image( $att, 'large', false, array( 'loading' => $eager ? 'eager' : 'lazy', 'fetchpriority' => $eager ? 'high' : 'auto', 'sizes' => '(max-width: 900px) 100vw, 900px' ) );
	$cap = wp_get_attachment_caption( $att );
	return '<figure class="' . esc_attr( $cls ) . '">' . $img . ( $cap ? '<figcaption>' . esc_html( $cap ) . '</figcaption>' : '' ) . '</figure>';
}

add_filter( 'the_content', function ( $c ) {
	$id = get_the_ID();
	if ( is_admin() || ! is_page() || get_queried_object_id() !== $id || ! function_exists( 'rk_rg_is_article' ) || ! rk_rg_is_article( $id ) || false === strpos( $c, 'rk-rg-body' ) ) {
		return $c;
	}
	$post  = get_post( $id );
	$stock = rk_rg_stock( $post->post_name );
	$min   = rk_rg_minutes( $id );

	/* Kopf: Thema, Titel, Autor, Lesezeit, Foto */
	$kopf = '<header class="rk-rg2-head"><a class="rk-rg2-back" href="' . esc_url( home_url( '/ratgeber/' ) ) . '">← Ratgeber</a><span class="rk-rg2-tag">' . esc_html( rk_rg_tag( $post->post_name ) ) . '</span>'
		. '<h1 class="rk-rg2-h1">' . esc_html( get_the_title( $id ) ) . '</h1>'
		. '<div class="rk-rg2-meta"><img src="' . esc_url( get_theme_file_uri( 'assets/img/marcel.webp' ) ) . '" alt="Marcel Weber" width="36" height="36"><span><b>Marcel Weber</b> · ' . (int) $min . ' Min Lesezeit · Stand ' . esc_html( get_the_modified_date( 'd.m.Y', $id ) ) . '</span></div>'
		. '</header>';
	$c = preg_replace( '#<div class="rk-rg-kopf">.*?</div></div>#s', $kopf, $c, 1, $n );
	if ( ! $n ) {
		$c = $kopf . $c;
	}

	/* Inhaltsverzeichnis aus den Zwischenüberschriften, Anker setzen */
	$toc = array();
	$c   = preg_replace_callback( '#<h2([^>]*)>(.*?)</h2>#s', function ( $m ) use ( &$toc ) {
		if ( false !== strpos( $m[1], 'rk-rg-weiter' ) ) {
			return $m[0];
		}
		$t     = wp_strip_all_tags( $m[2] );
		$a     = 'k-' . sanitize_title( $t );
		$toc[] = array( $a, $t );
		return '<h2 id="' . esc_attr( $a ) . '"' . $m[1] . '>' . $m[2] . '</h2>';
	}, $c );
	if ( count( $toc ) >= 3 ) {
		$li = '';
		foreach ( $toc as $i => $x ) {
			$li .= '<li><a href="#' . esc_attr( $x[0] ) . '"><i>' . ( $i + 1 ) . '</i>' . esc_html( $x[1] ) . '</a></li>';
		}
		$box = '<nav class="rk-rg2-toc" aria-label="Inhalt"><b>Inhalt</b><ol>' . $li . '</ol></nav>';
		$c   = preg_replace( '#(<div class="rk-rg-body">.*?</p>)#s', '$1' . $box, $c, 1 );
		/* zweites Foto vor der mittleren Überschrift */
		{
			$mid   = $toc[ (int) floor( count( $toc ) / 2 ) ][0];
			$strip = rk_rg_strip( $post->post_name );
			$block = $strip ? $strip : ( $stock[1] ? rk_rg_fig( $stock[1], 'rk-rg2-mid' ) : '' );
			$c     = str_replace( '<h2 id="' . $mid . '"', $block . '<h2 id="' . $mid . '"', $c );
		}
	}
	return $c;
}, 30 );

/* Übersicht /ratgeber/: Karten mit Foto, Thema, Lesezeit und Kurztext */
add_action( 'init', function () {
	remove_shortcode( 'rk_ratgeber_grid' );
	add_shortcode( 'rk_ratgeber_grid', function () {
		$kids = function_exists( 'rk_rg_children' ) ? rk_rg_children() : array();
		if ( ! $kids ) {
			return '';
		}
		usort( $kids, function ( $x, $y ) {
			return strtotime( $y->post_date ) <=> strtotime( $x->post_date );
		} );
		$out = '<div class="rk-rg2-grid">';
		foreach ( $kids as $k ) {
			$st  = rk_rg_stock( $k->post_name );
			$ex  = has_excerpt( $k ) ? get_the_excerpt( $k ) : wp_strip_all_tags( get_post_field( 'post_content', $k ) );
			$out .= '<a class="rk-rg2-card" href="' . esc_url( get_permalink( $k ) ) . '"><span class="rk-rg2-card__img"></span><span class="rk-rg2-card__b"><span class="rk-rg2-card__m"><span class="rk-rg2-tag">' . esc_html( rk_rg_tag( $k->post_name ) ) . '</span>' . (int) rk_rg_minutes( $k->ID ) . ' Min</span><b>' . esc_html( get_the_title( $k ) ) . '</b><span class="rk-rg2-card__ex">' . esc_html( wp_trim_words( preg_replace( '/\s+/', ' ', $ex ), 24 ) ) . '</span></span></a>';
		}
		return $out . '</div>';
	} );
}, 20 );

add_action( 'wp_head', function () {
	if ( ! function_exists( 'rk_rg_is_any' ) || ! rk_rg_is_any() ) {
		return;
	}
	echo '<style id="rk-rg2">' . <<<'RKRG'
body main>.wp-block-group:first-child:has(.wp-block-post-featured-image){display:none!important}
.rk-rg-cover,.wp-block-post-featured-image{display:none!important}
.rk-rg2-head,.rk-rg-body,.rk-rg-fuss,.rk-rg2-grid{font-family:Roboto,system-ui,sans-serif;color:#1a1a1a}
.rk-rg2-head{max-width:860px;margin:30px auto 10px}
.rk-rg2-back{font-size:13px;font-weight:700;color:#d40000!important;text-decoration:none!important;margin-right:14px}
.rk-rg2-tag{display:inline-block;background:#fbeeee;color:#d40000;font:700 11px/1 Roboto,sans-serif;letter-spacing:.08em;text-transform:uppercase;padding:6px 10px;border-radius:999px}
.rk-rg2-h1{font-family:Oswald,sans-serif!important;font-weight:500!important;font-size:clamp(30px,4.2vw,48px)!important;line-height:1.08!important;margin:16px 0 14px!important;color:#111!important;text-transform:none!important}
.rk-rg2-meta{display:flex;align-items:center;gap:10px;font-size:13px;color:#666}
.rk-rg2-meta img{width:36px;height:36px;border-radius:50%;object-fit:cover}
.rk-rg2-meta b{color:#111}
.rk-rg2-hero,.rk-rg2-mid{margin:24px 0 8px!important}
.rk-rg2-hero img,.rk-rg2-mid img{width:100%;height:auto;aspect-ratio:16/8;object-fit:cover;border-radius:14px;display:block}
.rk-rg2-mid img{aspect-ratio:16/7}
.rk-rg2-hero figcaption,.rk-rg2-mid figcaption{font-size:11px;color:#999;margin-top:6px;text-align:right}
.rk-rg-body{max-width:740px!important;margin:0 auto!important;font-size:17px;line-height:1.75}
.rk-rg-body .rk-rg-lead{font-size:19px!important;line-height:1.6;color:#222;border-left:4px solid #d40000!important;padding:4px 0 4px 18px!important;margin:24px 0 26px!important;opacity:1!important}
.rk-rg-body h2{font-family:Oswald,sans-serif!important;font-weight:500!important;font-size:clamp(23px,2.6vw,30px)!important;line-height:1.2!important;color:#111!important;margin:44px 0 12px!important;padding:0!important;text-transform:none!important;scroll-margin-top:90px}
.rk-rg-body h2::before,.rk-rg-body h2::after{display:none!important;content:none!important}
.rk-rg-body h3{font-size:19px!important;margin:28px 0 8px!important;color:#111!important}
.rk-rg-body p,.rk-rg-body li{color:#333!important}
.rk-rg-body a{color:#d40000}
.rk-rg-body ul{list-style:none;padding:0;margin:14px 0 20px}
.rk-rg-body ul li{position:relative;padding:8px 0 8px 30px;border-bottom:1px solid #eee}
.rk-rg-body ul li::before{content:"✓";position:absolute;left:4px;top:8px;color:#d40000;font-weight:800}
.rk-rg-body .rk-rg-zitat{background:#f5f3ef!important;border:0!important;border-radius:12px;padding:20px 24px!important;font-size:18px;font-weight:500;color:#111!important;margin:24px 0!important}
.rk-rg2-toc{background:#f5f3ef;border-radius:14px;padding:20px 24px;margin:0 0 30px}
.rk-rg2-toc b{display:block;font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:#d40000;margin-bottom:8px}
.rk-rg2-toc ol{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:1fr 1fr;gap:4px 20px}
.rk-rg2-toc a{display:flex;gap:10px;align-items:baseline;color:#222!important;text-decoration:none!important;font-size:15px;padding:5px 0}
.rk-rg2-toc a:hover{color:#d40000!important}
.rk-rg2-toc i{font-style:normal;font-weight:700;color:#d40000;font-size:13px;min-width:16px}
.rk-rg-body table{width:100%;border-collapse:collapse;font-size:15px;margin:18px 0}
.rk-rg-body th,.rk-rg-body td{border-bottom:1px solid #eee!important;padding:10px 8px!important;text-align:left;color:#222!important;background:#fff!important}
.rk-rg-body th{background:#f5f3ef!important;font-weight:700}
.rk-rg-karten,.rk-rg-cta{background:#fff!important;border:1px solid #e8e8e8!important;border-radius:14px!important;color:#111!important}
.rk-rg-karten *,.rk-rg-cta *{color:inherit}
.rk-rg-fuss{max-width:1000px!important;margin:50px auto 60px!important}
.rk-rg-cta{display:flex;justify-content:space-between;align-items:center;gap:20px;padding:22px 26px!important;background:#f5f3ef!important;border:0!important}
.rk-rg-cta span{display:block;color:#555!important;font-size:14px}
.rk-rg-btn{background:#d40000!important;color:#fff!important;border-radius:8px;padding:12px 18px;font-weight:700;text-decoration:none!important;white-space:nowrap}
.rk-rg-weiter{font-family:Oswald,sans-serif!important;font-weight:500!important;font-size:26px!important;color:#111!important;margin:44px 0 16px!important}
.rk-rg-fuss .rk-rg-grid{display:grid!important;grid-template-columns:repeat(3,1fr)!important;gap:16px!important}
.rk-rg-fuss .rk-rg-card{background:#fff!important;border:1px solid #e8e8e8!important;border-radius:12px;overflow:hidden;color:#111!important;text-decoration:none!important}
.rk-rg-fuss .rk-rg-card__img{display:none!important}
.rk-rg-fuss .rk-rg-card__body{padding:18px!important;display:flex;flex-direction:column;gap:8px}
.rk-rg-fuss .rk-rg-card__title{font-family:Oswald,sans-serif;font-size:19px;line-height:1.2;color:#111!important}
.rk-rg-fuss .rk-rg-card__txt{font-size:14px;color:#555!important}
.rk-rg-fuss .rk-rg-tag{background:#fbeeee!important;color:#d40000!important;font:700 11px/1 Roboto,sans-serif!important;padding:5px 9px!important;border-radius:999px;align-self:flex-start}
.rk-rg-zurueck a{color:#d40000!important;font-weight:700}
.rk-rg2-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:20px;margin:20px 0 40px;width:min(1120px,92vw);max-width:none!important;margin-left:auto!important;margin-right:auto!important}
.rk-rg2-card{display:flex;flex-direction:column;background:#fff;border:1px solid #e8e8e8;border-radius:14px;overflow:hidden;text-decoration:none!important;color:#111!important;transition:transform .18s,box-shadow .18s,border-color .18s}
.rk-rg2-card:hover{transform:translateY(-3px);box-shadow:0 14px 30px rgba(0,0,0,.08);border-color:#d40000}
.rk-rg2-card__img img{width:100%;height:auto;aspect-ratio:16/9;object-fit:cover;display:block}
.rk-rg2-card__b{padding:18px;display:flex;flex-direction:column;gap:8px;flex:1}
.rk-rg2-card__m{display:flex;align-items:center;gap:10px;font-size:12px;color:#777}
.rk-rg2-card b{font-family:Oswald,sans-serif;font-weight:500;font-size:20px;line-height:1.2}
.rk-rg2-card__ex{font-size:14px;line-height:1.55;color:#555}
@media(max-width:900px){.rk-rg2-grid,.rk-rg-fuss .rk-rg-grid{grid-template-columns:1fr 1fr!important}.rk-rg2-toc ol{grid-template-columns:1fr}.rk-rg2-head{padding:0 18px}}
@media(max-width:600px){.rk-rg2-grid,.rk-rg-fuss .rk-rg-grid{grid-template-columns:1fr!important}.rk-rg-cta{flex-direction:column;align-items:flex-start}}
RKRG
	. '</style>'; // phpcs:ignore
}, 1010 );

/* Footer: Ratgeber Artikel unter Shop */
add_shortcode( 'rk_footer_ratgeber', function () {
	if ( ! function_exists( 'rk_rg_children' ) ) {
		return '';
	}
	$kids = rk_rg_children();
	usort( $kids, function ( $x, $y ) {
		return strtotime( $y->post_date ) <=> strtotime( $x->post_date );
	} );
	$o = '';
	foreach ( array_slice( $kids, 0, 6 ) as $k ) {
		$t  = preg_replace( '/[:?].*$/u', '', get_the_title( $k ) );
		$o .= '<a href="' . esc_url( get_permalink( $k ) ) . '">' . esc_html( $t ) . '</a><br>';
	}
	return $o . '<a href="' . esc_url( home_url( '/ratgeber/' ) ) . '"><b>Alle Ratgeber →</b></a>';
} );

/* Eigene Karten aus dem Sortiment für den Ratgeber (Cache 6 Std.) */
function rk_rg_own( $slug, $n = 5 ) {
	$cfg = array(
		'2026-27-topps-flagship-bundesliga-checkliste' => array( 'fussball', '' ),
		'2026-topps-flagship-nfl-checkliste'           => array( 'nfl', '' ),
		'japanische-pokemon-karten-sammeln'            => array( 'pokemon', '' ),
		'was-ist-eine-rookie-card'                     => array( '', 'RC' ),
		'nfl-rookie-cards-kaufen'                      => array( 'nfl', 'RC' ),
		'parallels-refractors-numbered-karten'         => array( '', '/' ),
		'topps-chrome-vs-panini-prizm'                 => array( '', 'Prizm|Chrome' ),
	);
	$c   = $cfg[ $slug ] ?? array( '', '' );
	$key = 'rk_rg_own3_' . md5( $slug . $n );
	$ids = get_transient( $key );
	if ( false === $ids ) {
		$ids = array();
		foreach ( array( $c, array( $c[0], '' ), array( '', '' ) ) as $t ) {
			$args = array( 'posts_per_page' => 80, 'orderby' => 'meta_value_num', 'meta_key' => '_price', 'order' => 'DESC' );
			if ( $t[0] ) {
				$args['tax_query'] = array( array( 'taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => $t[0], 'include_children' => true ) );
			}
			$found = rk_home_products( $args );
			if ( $t[1] ) {
				$words = explode( '|', $t[1] );
				$found = array_values( array_filter( $found, function ( $id ) use ( $words ) {
					$ti = get_the_title( $id );
					foreach ( $words as $w ) {
						if ( false !== stripos( $ti, $w ) ) {
							return true;
						}
					}
					return false;
				} ) );
			}
			$found = array_values( array_filter( $found, function ( $id ) {
				return false === stripos( get_the_title( $id ), 'Raging Bills' );
			} ) );
			if ( count( $found ) >= $n ) {
				$ids = $found;
				break;
			}
		}
		$pool = array_slice( $ids, 0, $n * 3 );
		mt_srand( crc32( $slug ) );
		shuffle( $pool );
		mt_srand();
		$ids = array_slice( $pool, 0, $n );
		set_transient( $key, $ids, 6 * HOUR_IN_SECONDS );
	}
	return $ids;
}

function rk_rg_fan( $slug, $n = 3 ) {
	$ids = rk_rg_own( $slug, 5 );
	if ( count( $ids ) < $n ) {
		return '';
	}
	$o = '<span class="rk-rg2-fan rk-rg2-fan--' . (int) $n . '" aria-hidden="true">';
	foreach ( array_slice( $ids, 0, $n ) as $id ) {
		$o .= get_the_post_thumbnail( $id, 'medium', array( 'loading' => 2 === $n ? 'lazy' : 'eager', 'alt' => '', 'sizes' => '140px' ) );
	}
	return $o . '</span>';
}

function rk_rg_hero( $slug, $att ) {
	$fig = rk_rg_fig( $att, 'rk-rg2-hero', true );
	return $fig;
}

function rk_rg_strip( $slug ) {
	$ids = rk_rg_own( $slug, 5 );
	if ( count( $ids ) < 4 ) {
		return '';
	}
	$link = home_url( '/shop/' );
	foreach ( array( 'bundesliga' => 'fussball', 'nfl' => 'nfl', 'pokemon' => 'pokemon' ) as $k => $cat ) {
		if ( false !== strpos( $slug, $k ) ) {
			$t = get_term_by( 'slug', $cat, 'product_cat' );
			if ( $t ) {
				$link = get_term_link( $t );
			}
		}
	}
	$o = '<aside class="rk-rg2-strip"><div class="rk-rg2-strip__k"><span>Aus unserem Sortiment</span><a href="' . esc_url( $link ) . '">Alle Karten →</a></div><div class="rk-rg2-strip__g">';
	foreach ( $ids as $id ) {
		$p = wc_get_product( $id );
		if ( ! $p ) {
			continue;
		}
		$name = preg_replace( '/\s+20\d\d\s.*$/', '', $p->get_name() );
		$o   .= '<a href="' . esc_url( get_permalink( $id ) ) . '">' . get_the_post_thumbnail( $id, 'medium', array( 'loading' => 'lazy', 'sizes' => '180px', 'alt' => esc_attr( $p->get_name() ) ) ) . '<b>' . esc_html( $name ) . '</b><i>' . esc_html( number_format( (float) $p->get_price(), 2, ',', '.' ) ) . ' €</i></a>';
	}
	return $o . '</div><p>Jede Karte echt gescannt, Vorder und Rückseite. Was du siehst, bekommst du.</p></aside>';
}

add_action( 'wp_head', function () {
	if ( ! function_exists( 'rk_rg_is_any' ) || ! rk_rg_is_any() ) {
		return;
	}
	echo '<style id="rk-rg3">' . <<<'RKRG3'
.rk-rg-hub-hero{width:min(1120px,92vw)!important;max-width:none!important;margin-left:auto!important;margin-right:auto!important;border-radius:14px;overflow:hidden;box-sizing:border-box}
.rk-rg-hub-hero b,.rk-rg-hub-hero h1,.rk-rg-hub-hero h2{color:#fff!important;opacity:1!important}
.rk-rg-hub-hero p{color:rgba(255,255,255,.9)!important;opacity:1!important}
.rk-rg-themen{width:min(1120px,92vw)!important;max-width:none!important;margin-left:auto!important;margin-right:auto!important}
.rk-rg-themen a{border-color:#ddd!important;color:#111!important;border-radius:999px;background:#fff}
.rk-rg-themen a:hover{border-color:#d40000!important;color:#d40000!important}
.rk-rg-body ul li{background:transparent!important;border:0!important;border-bottom:1px solid #eee!important;color:#333!important;margin:0!important;box-shadow:none!important}
.rk-rg-body ul li *{color:inherit}
.rk-rg-body ul li b,.rk-rg-body ul li strong{color:#111!important}
.rk-rg-body ul li a{color:#d40000!important}
.rk-rg-body ol li{color:#333!important;background:transparent!important}
.rk-rg-body .rk-cl-fakten>*,.rk-rg-body .rk-cl-cta,.rk-rg-body .rk-cl>div:not(.rk-cl-scroll):not(.rk-cl-nav){background:#f5f3ef!important;color:#222!important;border-color:#eee!important}
.rk-rg-body .rk-cl-fakten *,.rk-rg-body .rk-cl-cta *:not(a),.rk-rg-body .rk-cl-count,.rk-rg-body .rk-cl b{color:#111!important}
.rk-rg-body input{background:#fff!important;color:#111!important;border:1px solid #ddd!important;border-radius:8px}
.rk-rg-body .rk-cl-nav{display:flex;flex-wrap:wrap;gap:8px;background:transparent!important}
.rk-rg-body .rk-cl-nav a{background:#f5f3ef!important;color:#111!important;border:0!important;border-radius:999px;padding:7px 12px!important;text-decoration:none!important;font-size:14px}
.rk-rg-body .rk-cl-nav a:hover{background:#d40000!important;color:#fff!important}
.rk-rg-body .rk-cl-shop a{color:#d40000!important;font-weight:700}
.rk-rg-btn{background:#d40000!important;color:#fff!important}
.rk-rg-body .rk-cl-cta a{background:none!important;color:#d40000!important;font-weight:700;text-decoration:underline!important}
.rk-rg2-hero{position:relative}
.rk-rg2-fan{position:absolute;right:4%;bottom:9%;display:flex;align-items:flex-end;pointer-events:none}
.rk-rg2-fan img,.rk-rg2-strip__g img{contain-intrinsic-size:none!important}
.rk-rg2-fan img{width:clamp(70px,11vw,140px)!important;height:auto!important;aspect-ratio:5/7!important;object-fit:cover!important;border-radius:6px!important;max-width:none!important;box-shadow:0 12px 28px rgba(0,0,0,.45);background:#fff}
.rk-rg2-fan img+img{margin-left:-26px}
.rk-rg2-fan img:nth-child(1){transform:rotate(-9deg) translateY(10px)}
.rk-rg2-fan img:nth-child(2){transform:translateY(-6px);position:relative;z-index:2}
.rk-rg2-fan img:nth-child(3){transform:rotate(9deg) translateY(10px)}
.rk-rg2-card__img{position:relative;display:block}
.rk-rg2-fan--2{right:12px;bottom:10px}
.rk-rg2-fan--2 img{width:60px!important;box-shadow:0 8px 18px rgba(0,0,0,.45)}
.rk-rg2-fan--2 img+img{margin-left:-14px}
.rk-rg2-fan--2 img:nth-child(1){transform:rotate(-8deg)}
.rk-rg2-fan--2 img:nth-child(2){transform:rotate(7deg) translateY(-4px)}
.rk-rg2-strip{background:#f5f3ef;border-radius:14px;padding:20px 22px;margin:34px 0 10px}
.rk-rg2-strip__k{display:flex;justify-content:space-between;align-items:baseline;margin-bottom:14px}
.rk-rg2-strip__k span{font:500 22px/1.1 Oswald,sans-serif;color:#111}
.rk-rg2-strip__k a{color:#d40000!important;font-weight:700;font-size:14px;text-decoration:none!important}
.rk-rg2-strip__g{display:grid;grid-template-columns:repeat(5,1fr);gap:12px}
.rk-rg2-strip__g a{display:flex;flex-direction:column;gap:6px;text-decoration:none!important;background:#fff;border-radius:10px;padding:8px;border:1px solid #eee;transition:border-color .15s,transform .15s}
.rk-rg2-strip__g a:hover{border-color:#d40000;transform:translateY(-2px)}
.rk-rg2-strip__g img{width:100%!important;height:auto!important;aspect-ratio:5/7;object-fit:contain;border-radius:4px}
.rk-rg2-strip__g b{font-size:12px!important;line-height:1.3;color:#222!important;font-weight:500;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.rk-rg2-strip__g i{font-style:normal;color:#d40000!important;font-weight:700;font-size:14px}
.rk-rg2-strip p{margin:12px 0 0!important;font-size:13px!important;color:#666!important}
@media(max-width:700px){.rk-rg2-strip__g{grid-template-columns:repeat(3,1fr)}.rk-rg2-strip__g a:nth-child(n+4){display:none}}
.rk-rg-hub-hero{background:none!important;border:0!important;min-height:0!important;padding:10px 0 6px!important;border-radius:0}
.rk-rg-hub-hero::before{display:none!important}
.rk-rg-hub-hero>div{max-width:760px!important}
.rk-rg-hub-hero b,.rk-rg-hub-hero h1,.rk-rg-hub-hero h2{color:#111!important;font-family:Oswald,sans-serif!important;font-weight:500!important;font-size:clamp(40px,6vw,72px)!important;line-height:1!important;text-transform:none!important;margin:14px 0 14px!important}
.rk-rg-hub-hero p{color:#555!important;font-size:18px!important;line-height:1.6}
.rk-rg-hub-hero span,.rk-rg-hub-hero small,.rk-rg-hub-hero i{color:#d40000!important;background:#fbeeee!important}
.rk-rg2-card__img{display:none!important}
.rk-rg2-card__b{padding:24px!important;gap:12px!important}
.rk-rg2-card b{font-size:26px!important;line-height:1.15!important}
.rk-rg2-card{border-top:4px solid #d40000!important}
.rk-rg2-h1{font-size:clamp(40px,6vw,68px)!important;line-height:1.02!important;margin:18px 0 18px!important}
.rk-rg2-head{margin-bottom:30px!important;padding-bottom:24px;border-bottom:1px solid #eee}
RKRG3
	. '</style>'; // phpcs:ignore
}, 1020 );
