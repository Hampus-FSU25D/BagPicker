<?php
$shop_url = bagpicker_store_page_url('shop');
$account_url = bagpicker_store_page_url('myaccount');
$cart_url = bagpicker_store_page_url('cart');
?>
<footer class="site-footer">
	<div class="site-footer__main">
		<div class="site-footer__brand">
			<a class="site-wordmark" href="<?php echo esc_url(home_url('/')); ?>" rel="home">
				<img src="<?php echo esc_url(bagpicker_asset_url('assets/images/brand/logo.svg')); ?>" alt="BagPicker" width="2172" height="724">
			</a>
			<p>Golfutrustning för din nästa runda.</p>
			<p>Utbildningsbutik med simulerade priser, lagersaldon och köp.</p>
		</div>
		<?php if ($shop_url) : ?>
			<nav class="site-footer__links" aria-labelledby="footer-shop">
				<h2 id="footer-shop">Sortiment</h2>
				<ul>
					<li><a href="<?php echo esc_url($shop_url); ?>">Hela butiken</a></li>
					<li><a href="<?php echo esc_url(home_url('/#categories')); ?>">Handla efter kategori</a></li>
				</ul>
			</nav>
		<?php endif; ?>
		<?php if ($account_url || $cart_url) : ?>
			<nav class="site-footer__links" aria-labelledby="footer-customer">
				<h2 id="footer-customer">Konto och köp</h2>
				<ul>
					<?php if ($account_url) : ?>
						<li><a href="<?php echo esc_url($account_url); ?>">Mitt konto</a></li>
					<?php endif; ?>
					<?php if ($cart_url) : ?>
						<li><a href="<?php echo esc_url($cart_url); ?>">Varukorg</a></li>
					<?php endif; ?>
				</ul>
			</nav>
		<?php endif; ?>
	</div>
	<div class="site-footer__bottom">
		<span>&copy; <?php echo esc_html(wp_date('Y')); ?> BagPicker</span>
		<a href="<?php echo esc_url(bagpicker_cookie_page_url()); ?>" data-cookie-settings>Cookieinställningar</a>
		<a href="<?php echo esc_url(bagpicker_cookie_page_url()); ?>">Cookies och integritet</a>
		<a href="#top" class="back-to-top">Till sidans början</a>
	</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
