<footer class="site-footer">
	<div class="site-footer__main">
		<div class="site-footer__brand">
			<a class="site-wordmark" href="<?php echo esc_url(home_url('/')); ?>">BagPicker</a>
			<p>Golfutrustning för din nästa runda.</p>
		</div>
		<div class="site-footer__links">
			<p class="eyebrow">Utforska</p>
			<a href="<?php echo esc_url(function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/')); ?>">Butik</a>
			<?php if (function_exists('wc_get_cart_url')) : ?>
				<a href="<?php echo esc_url(wc_get_cart_url()); ?>">Varukorg</a>
			<?php endif; ?>
		</div>
	</div>
	<div class="site-footer__bottom">
		<span>&copy; <?php echo esc_html(wp_date('Y')); ?> BagPicker</span>
		<a href="#top" class="back-to-top">Till sidans början</a>
	</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
