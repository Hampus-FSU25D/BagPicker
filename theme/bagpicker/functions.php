<?php
/** BagPicker theme setup. */

if (!defined('ABSPATH')) {
	exit;
}

function bagpicker_setup() {
	add_theme_support('title-tag');
	add_theme_support('post-thumbnails');
	add_theme_support('woocommerce');
	register_nav_menus(array(
		'primary' => 'Huvudmeny',
	));
}
add_action('after_setup_theme', 'bagpicker_setup');

function bagpicker_primary_menu_fallback($args = array()) {
	$shop_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/');
	return '<ul class="menu"><li><a href="' . esc_url(home_url('/#build-options')) . '">Bygg din bag</a></li><li><a href="' . esc_url($shop_url) . '">Butik</a></li></ul>';
}

function bagpicker_enqueue_styles() {
	$style_path = get_stylesheet_directory() . '/style.css';
	$version = file_exists($style_path) ? (string) filemtime($style_path) : '1.0.0';
	wp_enqueue_style('bagpicker-style', get_stylesheet_uri(), array(), $version);
}
add_action('wp_enqueue_scripts', 'bagpicker_enqueue_styles');
