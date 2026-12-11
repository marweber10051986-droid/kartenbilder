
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
	$cache = get_transient( 'rk_home_html_v3' );
	if ( false !== $cache ) {
		return str_replace( '%%RK_NL%%', $nl, $cache );
	}
	$shop  = wc_get_page_permalink( 'shop' );
	$tiers = apply_filters( 'rk_mr_tiers', array( 15 => 20, 10 => 10, 5 => 5 ) );
	ksort( $tiers );
	$count = (int) wp_count_posts( 'product' )->publish;

	/* Hero: drei der wertvollsten Karten im Fächer */
	$hero = rk_home_products( array( 'posts_per_page' => 3, 'orderby' => 'meta_value_num', 'meta_key' => '_price', 'order' => 'DESC' ) );
	$fan  = '';
	foreach ( $hero as $i => $id ) {
		$fan .= '<a class="rk-h-fan__c rk-h-fan__c--' . $i . '" href="' . esc_url( get_permalink( $id ) ) . '">' . get_the_post_thumbnail( $id, 'woocommerce_single', array( 'loading' => 0 === $i ? 'eager' : 'lazy', 'fetchpriority' => 0 === $i ? 'high' : 'auto', 'alt' => esc_attr( get_the_title( $id ) ) ) ) . '</a>';
	}

	$o  = '<div class="rk-h">';
	$o .= '<section class="rk-h-hero"><div class="rk-h-wrap rk-h-hero__in"><div class="rk-h-hero__txt">'
		. '<p class="rk-h-kick">Sports Trading Card Singles</p>'
		. '<h1 class="rk-h-h1">Sportkarten und Pokémon Karten einzeln kaufen</h1>'
		. '<p class="rk-h-lead">Über ' . number_format_i18n( floor( $count / 100 ) * 100 ) . ' Einzelkarten aus NFL, NBA, Fußball, MLB und Pokémon. Jede Karte echt gescannt, Versand ab 1,10 €, raus in 1 Werktag.</p>'
		. '<div class="rk-h-btns"><a class="rk-h-btn rk-h-btn--red" href="#neu">Neu eingetroffen</a><a class="rk-h-btn rk-h-btn--ghost" href="' . esc_url( $shop ) . '">Alle Karten</a></div>'
		. '<ul class="rk-h-hero__facts"><li><b>100 %</b> positive eBay Bewertungen</li><li><b>bis 20 %</b> Mengenrabatt</li><li><b>1 Werktag</b> bis zum Versand</li></ul>'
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
	$o .= '<div id="neu"></div>' . rk_home_row( 'Neu eingetroffen', rk_home_products( array( 'posts_per_page' => 14, 'orderby' => 'date', 'order' => 'DESC' ) ), add_query_arg( 'orderby', 'date', $shop ), 'Alle neuen Karten', 'Frisch gescannt und sofort versandbereit.' );

	/* Ligen */
	$ligen = array( 'nfl' => array( 'NFL', 'Football' ), 'nba' => array( 'NBA', 'Basketball' ), 'fussball' => array( 'Fußball', 'Bundesliga und Champions League' ), 'mlb' => array( 'MLB', 'Baseball' ), 'pokemon' => array( 'Pokémon', 'TCG Singles' ) );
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
		array( 'truck', 'Versand ab 1,10 €', 'Ein Preis pro Bestellung, egal wie viele Karten. Ab 70 € kostenlos, raus innerhalb von 1 Werktag.' ),
		array( 'tag', 'Mengenrabatt bis 20 %', 'Ab 5 Karten 5 %, ab 10 Karten 10 %, ab 15 Karten 20 %. Automatisch im Warenkorb.' ),
		array( 'box', 'Sicher verpackt', 'Penny Sleeve und Toploader im gepolsterten Umschlag. So kommt jede Karte an, wie sie losging.' ),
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
		. '<p>Rookie Business ist ein Online Shop für Sportkarten und Pokémon Karten aus Brilon im Sauerland. Hinter dem Shop steht Marcel, selbst Sammler und seit Jahren im Kartenbusiness. Statt ganze Boxen zu kaufen, findest du hier genau die Karte, die dir in der Sammlung fehlt.</p>'
		. '<p>Im Sortiment sind Football Karten der NFL, Basketball Karten der NBA, Fußball Sammelkarten aus Bundesliga und Champions League, Baseball Karten der MLB und Pokémon Karten. Du findest <a href="' . esc_url( home_url( '/ratgeber/was-ist-eine-rookie-card/' ) ) . '">Rookie Cards</a>, <a href="' . esc_url( home_url( '/ratgeber/parallels-refractors-numbered-karten/' ) ) . '">Refractors, Parallels und nummerierte Karten</a> sowie Inserts aus Topps Chrome, Topps Flagship, Panini Prizm, Mosaic, Donruss und Select.</p>'
		. '<p>Jede Karte wird einzeln gescannt und mit Vorder und Rückseite gezeigt, damit du den Zustand selbst beurteilen kannst. Bezahlt wird sicher über PayPal, verschickt wird schnell und gut geschützt.</p>'
		. '</div></div></section>';

	/* Ratgeber */
	if ( function_exists( 'rk_rg_children' ) ) {
		$kids = rk_rg_children();
		usort( $kids, function ( $a, $b ) {
			return strtotime( $b->post_date ) <=> strtotime( $a->post_date );
		} );
		$rg = '';
		foreach ( array_slice( $kids, 0, 3 ) as $k ) {
			$img = get_the_post_thumbnail( $k, 'medium_large', array( 'loading' => 'lazy', 'alt' => esc_attr( get_the_title( $k ) ) ) );
			$rg .= '<a class="rk-h-post" href="' . esc_url( get_permalink( $k ) ) . '"><span class="rk-h-post__img">' . $img . '</span><span class="rk-h-post__d">' . esc_html( get_the_modified_date( 'd.m.Y', $k ) ) . '</span><b>' . esc_html( get_the_title( $k ) ) . '</b></a>';
		}
		if ( $rg ) {
			$o .= '<section class="rk-h-sec"><div class="rk-h-wrap"><p class="rk-h-kick rk-h-center">Ratgeber</p><h2 class="rk-h-h2 rk-h-center">Wissen für Sammler</h2><div class="rk-h-posts">' . $rg . '</div><p class="rk-h-center"><a class="rk-h-more" href="' . esc_url( home_url( '/ratgeber/' ) ) . '">Alle Ratgeber</a></p></div></section>';
		}
	}

	/* Newsletter */
	if ( shortcode_exists( 'rookie_newsletter' ) ) {
		$o .= '<section class="rk-h-nl" id="newsletter"><div class="rk-h-wrap rk-h-nl__in"><div><p class="rk-h-kick">Newsletter</p><h2 class="rk-h-h2">15 % auf deine erste Bestellung</h2><p>Neue Karten, Angebote und Ratgeber direkt ins Postfach. Abmelden geht jederzeit.</p></div><div>%%RK_NL%%</div></div></section>';
	}

	/* FAQ */
	$faq = array(
		array( 'Wie viel kostet der Versand?', 'In Deutschland 1,10 € pro Bestellung im gepolsterten Umschlag, egal wie viele Karten. Versichert mit Sendungsnummer kostet es 7,69 €, in die EU 14,49 €. Ab 70 € Warenwert ist der Versand in Deutschland kostenlos.' ),
		array( 'Wie schnell wird meine Bestellung verschickt?', 'Bestellungen gehen innerhalb von 1 Werktag raus.' ),
		array( 'Wie funktioniert der Mengenrabatt?', 'Ab 5 Karten gibt es 5 %, ab 10 Karten 10 % und ab 15 Karten 20 % Rabatt. Der Rabatt wird im Warenkorb automatisch abgezogen und ist nicht mit dem Newsletter Gutschein kombinierbar.' ),
		array( 'Sind die Bilder echte Fotos der Karten?', 'Ja. Jede Karte wird einzeln gescannt, du siehst Vorder und Rückseite genau der Karte, die du bekommst. Scanlinien oder Staub auf den Bildern kommen vom Scanner, nicht von der Karte.' ),
		array( 'Wie werden die Karten verpackt?', 'Jede Karte kommt in Penny Sleeve und Toploader im gepolsterten Umschlag. Karten aus der 80 Cent Wühlkiste kommen in Penny Sleeve und Team Bag.' ),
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
	$svc = array( array( 'truck', 'Schneller Versand', 'raus in 1 Werktag' ), array( 'box', 'Sicher verpackt', 'Sleeve und Toploader' ), array( 'shield', 'Sicher bezahlen', 'über PayPal' ), array( 'back', '14 Tage Widerruf', 'ganz unkompliziert' ) );
	$s   = '';
	foreach ( $svc as $x ) {
		$s .= '<li><span class="rk-h-svc__ic">' . rk_home_ico( $x[0] ) . '</span><span><b>' . esc_html( $x[1] ) . '</b>' . esc_html( $x[2] ) . '</span></li>';
	}
	$o .= '<section class="rk-h-svc"><div class="rk-h-wrap"><ul>' . $s . '</ul></div></section>';

	$o .= '</div><script>document.querySelectorAll(".rk-h-sec").forEach(function(s){var t=s.querySelector(".rk-h-track");if(!t)return;s.querySelectorAll(".rk-h-arrow").forEach(function(b){b.addEventListener("click",function(){t.scrollBy({left:(+b.dataset.dir)*t.clientWidth*0.85,behavior:"smooth"});});});});</script>';

	set_transient( 'rk_home_html_v3', $o, 30 * MINUTE_IN_SECONDS );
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
.rk-h-posts{display:grid;grid-template-columns:repeat(3,1fr);gap:22px;margin:28px 0 22px}
.rk-h-post{text-decoration:none!important;display:flex;flex-direction:column;gap:6px}
.rk-h-post__img{display:block;border-radius:10px;overflow:hidden;aspect-ratio:16/10;background:var(--h-soft)}
.rk-h-post__img img{width:100%;height:100%;object-fit:cover;transition:transform .3s}
.rk-h-post:hover .rk-h-post__img img{transform:scale(1.04)}
.rk-h-post__d{font-size:12px;color:var(--h-mute);margin-top:6px}
.rk-h-post b{font-family:Oswald,sans-serif;font-size:20px;font-weight:500;line-height:1.2}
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
