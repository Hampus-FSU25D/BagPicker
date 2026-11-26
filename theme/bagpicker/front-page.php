<?php get_header(); ?>

<main class="site-main">
	<section class="home-intro">
		<p>Golfutrustning, samlad på ett ställe</p>
		<h1>Bygg en bag som passar ditt spel.</h1>
		<p>BagPicker hjälper dig att hitta ny golfutrustning utifrån budget, handicap och dina önskemål.</p>
		<?php if (function_exists('wc_get_page_permalink')) : ?>
			<a class="button-link" href="<?php echo esc_url(wc_get_page_permalink('shop')); ?>">Besök butiken</a>
		<?php endif; ?>
		<p>Quick Build och Custom Build är kommande funktioner.</p>
	</section>
</main>

<?php get_footer(); ?>
