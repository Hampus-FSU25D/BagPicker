<?php

defined('ABSPATH') || exit;

add_action('init', static function () {
	if (get_option('bagpicker_cookie_page')) {
		return;
	}
	$page = get_page_by_path('cookies-och-integritet');
	$id = $page ? $page->ID : wp_insert_post(array(
		'post_type' => 'page',
		'post_status' => 'publish',
		'post_name' => 'cookies-och-integritet',
		'post_title' => 'Cookies och integritet',
		'comment_status' => 'closed',
		'post_content' => <<<'HTML'
<p>BagPicker är en utbildningsbutik. Priser, lager och köp är simulerade. Ingen betalning tas ut och ingen vara skickas. Använd fiktiva kontakt- och leveransuppgifter när du provar kassan.</p>
<h2>Nödvändiga cookies</h2>
<p>WooCommerce använder <code>woocommerce_cart_hash</code>, <code>woocommerce_items_in_cart</code> och <code>wp_woocommerce_session_*</code> för att komma ihåg varukorgen under besöket. WordPress använder <code>wordpress_logged_in_*</code> vid inloggning och <code>wordpress_test_cookie</code> för att kontrollera att inloggningen kan använda cookies. Quick Build använder <code>bagpicker_qb</code> för att knyta formulär och förslag till din webbläsare under besöket. <code>bagpicker_statistics</code> sparar ditt statistikval i sex månader.</p>
<h2>Frivillig statistik</h2>
<p>När Google Analytics 4 är konfigurerat laddar BagPicker det via Google Tag Manager efter att du har godkänt statistik. Vi mäter sid- och produktvisningar, varukorg, kassa, simulerade köp och hur Quick Build används. Analytics använder <code>_ga</code> och <code>_ga_*</code> för att skilja mellan besökare och besök. BagPicker skickar inga kontaktuppgifter från kassan eller spelaruppgifter från Quick Build till Analytics. BagPicker använder inga annonstaggar.</p>
<p>Du kan ändra ditt val under <strong>Cookieinställningar</strong> i sidfoten. Om du väljer att neka stoppas statistiken och Analytics-cookies tas bort från webbläsaren. När statistik är godkänd sparar webbläsaren även tekniska markörer för att undvika att samma förslag, tillägg eller köp räknas flera gånger.</p>
<h2>Uppgifter i butiken</h2>
<p>WooCommerce sparar en simulerad order med uppgifterna som använts i kassan. BagPickers interna aktivitetslogg används för att granska rekommendationer och administrativa ändringar. Loggen är separat från Google Analytics.</p>
<p><strong>Kompletteras före publicering:</strong> Kontaktuppgifter till ansvarig för utbildningsbutiken och uppgifter om hur länge demobeställningar och analysdata sparas.</p>
HTML,
	), true);
	if ($id && !is_wp_error($id)) {
		add_option('bagpicker_cookie_page', $id);
	}
});

function bagpicker_cookie_page_url() {
	$id = (int) get_option('bagpicker_cookie_page');
	return $id && get_post_status($id) === 'publish' ? get_permalink($id) : '';
}

function bagpicker_render_cookie_banner() {
	if (!function_exists('bagpicker_statistics_allowed')) {
		return;
	}
	?>
	<section id="bagpicker-cookie-settings" class="cookie-banner" aria-labelledby="cookie-banner-title" hidden>
		<div class="cookie-banner__content">
			<div>
				<h2 id="cookie-banner-title" tabindex="-1">Cookies i BagPicker</h2>
				<p>Nödvändiga cookies håller varukorg och inloggning igång. Om du godkänner statistik använder vi Google Analytics för att förstå hur butiken används.</p>
				<a href="<?php echo esc_url(bagpicker_cookie_page_url()); ?>">Cookies och integritet</a>
			</div>
			<div class="cookie-banner__actions">
				<button type="button" data-statistics="granted">Godkänn statistik</button>
				<button type="button" data-statistics="denied">Neka statistik</button>
			</div>
		</div>
	</section>
	<?php
}
