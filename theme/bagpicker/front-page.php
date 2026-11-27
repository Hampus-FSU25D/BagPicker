<?php
get_header();

$shop_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/');
$uncategorized = get_term_by('slug', 'uncategorized', 'product_cat');
$excluded_category_ids = $uncategorized ? array(absint($uncategorized->term_id)) : array();
$categories = function_exists('get_terms')
	? get_terms(array(
		'taxonomy' => 'product_cat',
		'hide_empty' => true,
		'exclude' => $excluded_category_ids,
		'number' => 7,
	))
	: array();
$products = function_exists('wc_get_products')
	? wc_get_products(array('status' => 'publish', 'featured' => true, 'limit' => 3))
	: array();
$showing_featured = !empty($products);

if (empty($products) && function_exists('wc_get_products')) {
	$products = wc_get_products(array(
		'status' => 'publish',
		'limit' => 3,
		'orderby' => 'date',
		'order' => 'DESC',
	));
}
?>

<main id="main" class="site-main">
	<section class="hero">
		<div class="hero__copy">
			<p class="eyebrow">Golfutrustning för din bag</p>
			<h1>Hitta rätt golfutrustning</h1>
			<p class="hero__lead">Utforska verkliga golfmodeller med källstödda specifikationer. Priser och lagersaldo är simulerade för den här utbildningsbutiken.</p>
			<a class="button button--primary" href="<?php echo esc_url($shop_url); ?>">Besök butiken</a>
		</div>
		<div class="hero__note">
			<span class="hero__mark" aria-hidden="true">BP</span>
			<p>En butik för golfutrustning. Verktyg för att bygga din bag kommer senare.</p>
		</div>
	</section>

	<section class="section build-section" id="build-options" aria-labelledby="build-heading">
		<div class="section-heading">
			<p class="eyebrow">Välj hur du vill börja</p>
			<h2 id="build-heading">Tre sätt att komma igång</h2>
		</div>
		<div class="path-grid">
			<article class="path-card path-card--upcoming">
				<p class="path-card__label">Kommer senare</p>
				<h3>Quick Build</h3>
				<p>En snabbare väg till en sammansatt golfbag. Funktionen är inte tillgänglig ännu.</p>
				<span class="path-card__status">Under utveckling</span>
			</article>
			<article class="path-card path-card--dark">
				<p class="path-card__label">Kommer senare</p>
				<h3>Custom Build</h3>
				<p>Bygg din bag klubb för klubb när verktyget är klart.</p>
				<span class="path-card__status">Under utveckling</span>
			</article>
			<article class="path-card path-card--shop">
				<p class="path-card__label">Handla direkt</p>
				<h3>Butik &amp; utrustning</h3>
				<p>Se publicerade produkter med simulerade demo-priser och lagersaldon.</p>
				<a class="text-link" href="<?php echo esc_url($shop_url); ?>">Utforska butiken</a>
			</article>
		</div>
	</section>

	<section class="section category-section" aria-labelledby="category-heading">
		<div class="section-heading section-heading--row">
			<div>
				<p class="eyebrow">Hitta rätt avdelning</p>
				<h2 id="category-heading">Handla efter kategori</h2>
			</div>
			<a class="text-link" href="<?php echo esc_url($shop_url); ?>">Hela butiken</a>
		</div>
		<?php if (!is_wp_error($categories) && !empty($categories)) : ?>
			<ul class="category-list">
				<?php foreach ($categories as $category) : ?>
					<?php $category_url = get_term_link($category); ?>
					<?php if (!is_wp_error($category_url)) : ?>
						<li>
							<a class="category-link" href="<?php echo esc_url($category_url); ?>">
								<span><?php echo esc_html($category->name); ?></span>
								<span class="category-count"><?php echo esc_html(number_format_i18n($category->count)); ?></span>
							</a>
						</li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p class="empty-note">Kategorier visas här när produkter har publicerats i butiken.</p>
		<?php endif; ?>
	</section>

	<section class="section product-section" aria-labelledby="product-heading">
		<div class="section-heading section-heading--row">
			<div>
				<p class="eyebrow"><?php echo $showing_featured ? 'Utvalt ur sortimentet' : 'Från WooCommerce-butiken'; ?></p>
				<h2 id="product-heading"><?php echo $showing_featured ? 'Utvalda produkter' : 'I butiken just nu'; ?></h2>
			</div>
			<a class="text-link" href="<?php echo esc_url($shop_url); ?>">Se alla produkter</a>
		</div>
		<?php if (!empty($products)) : ?>
			<div class="product-grid">
				<?php foreach ($products as $product) : ?>
					<article class="product-card">
						<a class="product-card__image" href="<?php echo esc_url($product->get_permalink()); ?>">
							<?php echo wp_kses_post($product->get_image('woocommerce_thumbnail')); ?>
						</a>
						<div class="product-card__body">
							<h3><a href="<?php echo esc_url($product->get_permalink()); ?>"><?php echo esc_html($product->get_name()); ?></a></h3>
							<p class="product-card__price"><?php echo wp_kses_post($product->get_price_html()); ?></p>
							<a class="button button--secondary" href="<?php echo esc_url($product->get_permalink()); ?>">Visa produkt</a>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		<?php else : ?>
			<p class="empty-note">Inga produkter är publicerade ännu. De visas här när sortimentet är redo.</p>
		<?php endif; ?>
	</section>

	<section class="shop-note" aria-labelledby="shop-note-heading">
		<div>
			<p class="eyebrow">Börja med butiken</p>
			<h2 id="shop-note-heading">Se demo-pris och simulerat lager på varje produkt.</h2>
		</div>
		<a class="button button--light" href="<?php echo esc_url($shop_url); ?>">Till butiken</a>
	</section>
</main>

<?php get_footer(); ?>
