<?php
/**
 * Add-ons listed on the dashboard's Extensions screen.
 *
 * Display data only: each add-on is a separate plugin sold and installed from bplugins.com.
 */

if (!defined('ABSPATH')) {
	exit;
}

return array(
	'extensions' => array(
		array(
			'id' => 'wc-3d-model-viewer-pro',
			'name' => '3D Product Configurator for WooCommerce',
			'homepage_url' => 'https://bplugins.com/products/woocommerce-3d-model-viewer/',
			'icon_url' => BP3D_DIR . 'public/images/logo/wc-3d-model-viewer.png',
			'included_in_pro' => true,
			'short_description' => 'Customize a 3D model per WooCommerce product variation.',
		),
		array(
			'id' => 'cloud-storage-for-bplugins',
			'name' => 'Cloud Storage',
			// No icon_url: the card shows its built-in mark.
			'homepage_url' => 'https://bplugins.com/docs/3d-viewer/models-and-loading/#cloud-storage',
			'included_in_pro' => true,
			'short_description' => 'Pick 3D models from Amazon S3, Cloudflare R2, Bunny.net, Google Drive or Dropbox.',
		),
	),
);
