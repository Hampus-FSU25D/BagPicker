<?php
get_header();

$shop_url = bagpicker_store_page_url('shop');
$quick_build_url = bagpicker_quick_build_url();
$categories = get_terms(array(
	'taxonomy' => 'product_cat',
	'hide_empty' => true,
	'exclude' => (int) get_option('default_product_cat'),
	'orderby' => 'term_id',
));
$categories = is_wp_error($categories) ? array() : $categories;
$product_ids = bagpicker_home_product_ids($categories);
?>

<main id="main" class="site-main home-storefront">
	<section class="hero" aria-labelledby="home-heading">
		<h1 id="home-heading">
			<img src="<?php echo esc_url(bagpicker_asset_url('assets/images/brand/hero.svg')); ?>" alt="BagPicker – Hitta utrustning för nästa runda." width="982" height="724" fetchpriority="high">
		</h1>
		<div class="hero__actions">
			<?php if ($quick_build_url) : ?>
				<a class="button button--primary" href="<?php echo esc_url($quick_build_url); ?>">Starta Quick Build</a>
			<?php endif; ?>
			<?php if ($shop_url) : ?>
				<a class="button <?php echo $quick_build_url ? 'button--hero-secondary' : 'button--primary'; ?>" href="<?php echo esc_url($shop_url); ?>">Besök butiken</a>
			<?php endif; ?>
		</div>
	</section>

	<div class="home-sections">
		<section class="section category-section" id="categories" aria-labelledby="category-heading">
			<div class="section-heading">
				<h2 id="category-heading">Handla efter kategori</h2>
			</div>
			<?php if ($categories) : ?>
				<ul class="category-list">
					<?php foreach ($categories as $category) : ?>
						<?php
						$category_url = get_term_link($category);
						if (is_wp_error($category_url)) {
							continue;
						}
						$thumbnail = (int) get_term_meta($category->term_id, 'thumbnail_id', true);
						?>
						<li>
							<a class="category-link" href="<?php echo esc_url($category_url); ?>">
								<?php
								if ($thumbnail) {
									echo wp_get_attachment_image($thumbnail, 'thumbnail', false, array('alt' => '', 'loading' => 'lazy'));
								}
								?>
								<span><?php echo esc_html($category->name); ?></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p class="empty-note">Inga kategorier finns tillgängliga just nu.</p>
			<?php endif; ?>
		</section>

		<section class="section home-products" aria-labelledby="product-heading">
			<div class="section-heading section-heading--row">
				<h2 id="product-heading">Utvalt ur sortimentet</h2>
				<?php if ($shop_url) : ?>
					<a class="text-link" href="<?php echo esc_url($shop_url); ?>">Se hela sortimentet</a>
				<?php endif; ?>
			</div>
			<?php if ($product_ids) : ?>
				<p class="home-product-note">Bilderna är illustrativa och kan visa en annan modell.</p>
				<?php echo do_shortcode('[products ids="' . implode(',', $product_ids) . '" orderby="post__in" columns="4"]'); ?>
			<?php else : ?>
				<p class="empty-note">Inga produkter finns tillgängliga just nu.</p>
			<?php endif; ?>
		</section>

		<section class="section home-concept" aria-labelledby="concept-heading">
			<div class="section-heading">
				<h2 id="concept-heading">Golfutrustning för din bag</h2>
			</div>
			<div>
				<p>BagPicker hjälper dig att hitta golfklubbor och golfbagar som passar det du söker. Jämför modeller och se mått och egenskaper som loft, skaftflex och fattning där uppgifterna finns.</p>
				<p class="home-disclosure">BagPicker är en utbildningsbutik. Priser, lagersaldon och köp är simulerade.</p>
			</div>
		</section>
	</div>
</main>

<?php get_footer(); ?>
