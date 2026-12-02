<?php

/**
 * Bazaarvoice Ratings & Reviews (with AI review recap) on single wine pages.
 *
 * Product IDs come from the Bazaarvoice "Woodbridge R&R Key Metrics" export
 * (instance: woodbridge). Only the SKUs listed in woodbridge_bv_product_ids()
 * get the module; every other wine page is left untouched and the BV script
 * is not loaded on it.
 *
 * Deployment settings are filterable so they can be changed without editing
 * this file:
 *   woodbridge_bv_client       default 'woodbridge'
 *   woodbridge_bv_site         default 'main_site'  (BV deployment zone)
 *   woodbridge_bv_environment  default 'staging' (use 'production' when going live)
 *   woodbridge_bv_locale       default 'en_US'
 */

/**
 * Bazaarvoice Product IDs that should show reviews, keyed by a normalized
 * wine name (lowercase, hyphenated, without the "Woodbridge" prefix).
 */
function woodbridge_bv_product_ids()
{
	$ids = [
		'Woodbridge-Buttery-Chardonnay',
		'Woodbridge-Cabernet-Sauvignon',
		'Woodbridge-Chardonnay',
		'Woodbridge-Lightly-Oaked-Chardonnay',
		'Woodbridge-Merlot',
		'Woodbridge-Moscato',
		'Woodbridge-Pinot-Grigio',
		'Woodbridge-Pinot-Noir',
		'Woodbridge-Red-Blend',
		'Woodbridge-Riesling',
		'Woodbridge-Sauvignon-Blanc',
	];

	$map = [];
	foreach ($ids as $id) {
		$map[strtolower(substr($id, strlen('Woodbridge-')))] = $id;
	}

	return $map;
}

/**
 * Normalize a wine name: "Woodbridge Pinot Grigio" -> "pinot-grigio".
 */
function woodbridge_bv_normalize($name)
{
	$key = sanitize_title(wp_strip_all_tags((string) $name));
	return preg_replace('/^woodbridge-/', '', $key);
}

/**
 * Bazaarvoice Product ID for a wine post, or '' if the wine is not included.
 * Tries the ACF title, the post title, then the slug.
 */
function woodbridge_bv_product_id($post_id = null)
{
	$post_id = $post_id ?: get_the_ID();
	if (!$post_id || get_post_type($post_id) !== 'wine') {
		return '';
	}

	$map        = woodbridge_bv_product_ids();
	$candidates = [
		function_exists('get_field') ? get_field('field_wine_title', $post_id) : '',
		get_the_title($post_id),
		get_post_field('post_name', $post_id),
	];

	foreach ($candidates as $candidate) {
		$key = woodbridge_bv_normalize($candidate);
		if ($key !== '' && isset($map[$key])) {
			return $map[$key];
		}
	}

	return '';
}

/**
 * Load bv.js (head, async) only on included wine pages.
 */
function woodbridge_bv_script()
{
	if (!is_singular('wine') || !woodbridge_bv_product_id()) {
		return;
	}

	$src = sprintf(
		'https://apps.bazaarvoice.com/deployments/%s/%s/%s/%s/bv.js',
		rawurlencode(apply_filters('woodbridge_bv_client', 'woodbridge')),
		rawurlencode(apply_filters('woodbridge_bv_site', 'main_site')),
		rawurlencode(apply_filters('woodbridge_bv_environment', 'staging')),
		rawurlencode(apply_filters('woodbridge_bv_locale', 'en_US'))
	);

	echo '<script src="' . esc_url($src) . '" async></script>' . "\n";
}
add_action('wp_head', 'woodbridge_bv_script', 20);
