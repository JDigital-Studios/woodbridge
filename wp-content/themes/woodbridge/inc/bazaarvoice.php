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
 *   woodbridge_bv_environment  default 'production' ('staging' for BV test data)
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
		rawurlencode(apply_filters('woodbridge_bv_environment', 'production')),
		rawurlencode(apply_filters('woodbridge_bv_locale', 'en_US'))
	);

	echo '<script src="' . esc_url($src) . '" async></script>' . "\n";
}
add_action('wp_head', 'woodbridge_bv_script', 20);

/**
 * Product schema.org JSON-LD for wines that show Bazaarvoice reviews.
 *
 * Per Bazaarvoice's schema.org guidance, Product is the top-level type, its @id is
 * the plain page URL (it must match the @id on the aggregateRating that bv.js injects),
 * and aggregateRating / review are deliberately NOT emitted here: Bazaarvoice injects
 * them client-side when the rating_summary and reviews containers are on the page.
 * Mirrors the Meiomi theme's inc/seo/product-schema.php.
 */
function woodbridge_bv_product_schema()
{
	if (!is_singular('wine')) {
		return;
	}

	$post_id = get_queried_object_id();
	$bv_id   = woodbridge_bv_product_id($post_id);
	if (!$bv_id) {
		return;
	}

	$title = function_exists('get_field') ? get_field('field_wine_title', $post_id) : '';
	$title = trim(html_entity_decode(wp_strip_all_tags((string) ($title ?: get_the_title($post_id))), ENT_QUOTES, 'UTF-8'));
	if (stripos($title, 'woodbridge') !== 0) {
		$title = 'Woodbridge ' . $title;
	}

	$schema = [
		'@context' => 'https://schema.org',
		'@type'    => 'Product',
		'@id'      => get_permalink($post_id),
		'name'     => $title,
		'url'      => get_permalink($post_id),
		'brand'    => ['@type' => 'Brand', 'name' => 'Woodbridge by Robert Mondavi'],
		'sku'      => $bv_id,
		'mpn'      => $bv_id,
	];

	if (function_exists('get_field')) {
		$image_id = get_field('field_wine_bottle_image', $post_id);
		$image    = $image_id ? wp_get_attachment_image_url($image_id, 'full') : '';
		if ($image) {
			$schema['image'] = $image;
		}

		$description = trim(html_entity_decode(wp_strip_all_tags((string) get_field('field_wine_description', $post_id)), ENT_QUOTES, 'UTF-8'));
		if ($description !== '') {
			$schema['description'] = $description;
		}

		$upc = preg_replace('/\D/', '', (string) get_field('field_wine_upc', $post_id));
		if (strlen($upc) === 12) {
			$schema['gtin12'] = $upc;
		}
	}

	echo '<script type="application/ld+json" class="woodbridge-product-schema">'
		. wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
		. '</script>' . "\n";
}
add_action('wp_head', 'woodbridge_bv_product_schema', 1);
