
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
		. '<li><b>1 Werktag</b><span>bis zum Versand</span></li>'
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
		. '<p>Penny Sleeve und Toploader im gepolsterten Umschlag, raus innerhalb von 1 Werktag.</p>'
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
