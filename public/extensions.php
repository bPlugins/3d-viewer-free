<?php
/**
 * Add-ons listed on the dashboard's Extensions screen.
 *
 * Display data only: each add-on is a separate plugin sold and installed from bplugins.com.
 */

defined('ABSPATH') || exit;

return array(
	'extensions' => array(
		array(
			'id' => 'wc-3d-model-viewer-pro',
			'name' => '3D Product Configurator for WooCommerce',
			'homepage_url' => 'https://bplugins.com/products/woocommerce-3d-model-viewer',
			'icon_url' => BP3D_DIR . 'public/images/logo/wc-3d-model-viewer.png',
			'short_description' => 'Customize a 3D model per WooCommerce product variation.',
		),
	),
);
