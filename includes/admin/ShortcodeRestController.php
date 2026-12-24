<?php
namespace APB\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * REST controller for the ShortCode (apb) post type.
 *
 * The block editor needs the post type in the REST API, but the posts are block settings, not
 * content: only users who can edit posts may list or read them. Visitors still see a shortcode's
 * posts, because [apb id=…] renders on the server and its posts come from the apb/v1 route.
 *
 * @package APB\Admin
 */
class ShortcodeRestController extends \WP_REST_Posts_Controller {
	/**
	 * Refuses anyone who can't edit posts.
	 *
	 * @return true|\WP_Error
	 */
	private function canEdit() {
		if ( current_user_can( 'edit_posts' ) ) {
			return true;
		}

		return new \WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to view shortcodes.', 'advanced-post-block' ),
			[ 'status' => rest_authorization_required_code() ]
		);
	}

	/**
	 * Checks if a given request has access to read the shortcodes.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		$check = $this->canEdit();

		return true === $check ? parent::get_items_permissions_check( $request ) : $check;
	}

	/**
	 * Checks if a given request has access to read a shortcode.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return bool|\WP_Error
	 */
	public function get_item_permissions_check( $request ) {
		$check = $this->canEdit();

		return true === $check ? parent::get_item_permissions_check( $request ) : $check;
	}
}
