<?php

namespace BP3D\Base;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Viewer posts have no front-end page, so their REST data is for editors only (the block editor reads it).
 */
class ViewerRestController extends \WP_REST_Posts_Controller
{
    /**
     * @param \WP_REST_Request $request
     * @return true|\WP_Error
     */
    public function get_items_permissions_check($request)
    {
        return $this->canRead() ?: parent::get_items_permissions_check($request);
    }

    /**
     * @param \WP_REST_Request $request
     * @return true|\WP_Error
     */
    public function get_item_permissions_check($request)
    {
        return $this->canRead() ?: parent::get_item_permissions_check($request);
    }

    /** A WP_Error for anyone who cannot edit posts, false otherwise (the core checks then run). */
    private function canRead()
    {
        if (current_user_can('edit_posts')) {
            return false;
        }

        return new \WP_Error(
            'rest_forbidden',
            __('Sorry, you are not allowed to view 3D viewers.', '3d-viewer'),
            ['status' => rest_authorization_required_code()]
        );
    }
}
