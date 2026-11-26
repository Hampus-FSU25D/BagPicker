<?php
/** BagPicker theme setup. */

if (!defined('ABSPATH')) {
	exit;
}

function bagpicker_setup() {
	add_theme_support('title-tag');
	add_theme_support('post-thumbnails');
	add_theme_support('woocommerce');
}
add_action('after_setup_theme', 'bagpicker_setup');

function bagpicker_enqueue_styles() {
	wp_enqueue_style('bagpicker-style', get_stylesheet_uri(), array(), '1.0.0');
}
add_action('wp_enqueue_scripts', 'bagpicker_enqueue_styles');
