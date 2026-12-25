<?php
/**
 * WP Notices.
 *
 * Copyright (c) 2018 Alessandro Tesoro
 *
 * WP Notices. is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 *
 * WP Notices. is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * @author     Alessandro Tesoro
 * @version    1.0.3
 * @copyright  (c) 2018 Alessandro Tesoro
 * @license    http://www.gnu.org/licenses/gpl-3.0.txt GNU LESSER GENERAL PUBLIC LICENSE
 * @package    wp-notices
 */

namespace TDP;

// Make sure this file is only run from within WordPress.
defined( 'ABSPATH' ) or die();

/**
 * An helper library to create persistent and dismissible WordPress admin notices.
 */
final class WP_Notice {

	/**
	 * The class instance.
	 *
	 * @var object
	 */
	private static $instance;

	/**
	 * The current version of the library.
	 *
	 * @var string
	 */
	public $version = '1.0.4';

	/**
	 * List of registered notices.
	 *
	 * @var array
	 */
	private $notices;

	/**
	 * Get things started.
	 *
	 * @return void
	 */
	public static function instance() {

		if ( ! isset( self::$instance ) && ! ( self::$instance instanceof WP_Notice ) ) {
			self::$instance = new WP_Notice();
			self::$instance->init();
		}

		return self::$instance;

	}

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	private function init() {
		add_action( 'admin_notices', array( self::$instance, 'display' ) );
		add_action( 'admin_print_scripts', array( self::$instance, 'load_script' ) );
		add_action( 'wp_ajax_' . self::$instance->get_action(), array( self::$instance, 'dismiss_notice_ajax' ) );
	}

	/**
	 * Prefix for this copy's script handle and AJAX action, from its namespace, so a
	 * copy bundled by another plugin (prefixed by php-scoper or not) can't take them over.
	 *
	 * @return string 'tdp' unprefixed, 'wpum_tdp' for WPUM\TDP.
	 */
	private function get_prefix() {
		return strtolower( str_replace( '\\', '_', __NAMESPACE__ ) );
	}

	/**
	 * AJAX action, also the nonce action, that dismisses a notice.
	 *
	 * @return string
	 */
	public function get_action() {
		return self::$instance->get_prefix() . '_dismiss_notice';
	}

	/**
	 * Load script to dismiss notices.
	 *
	 * @return void
	 */
	public function load_script() {
		$handle = str_replace( '_', '-', self::$instance->get_prefix() ) . '-notices';
		wp_register_script( $handle, trailingslashit( plugin_dir_url( __FILE__ ) ) . 'assets/js/main.js', array( 'jquery' ), self::$instance->version, true );
		wp_enqueue_script( $handle );
	}

	/**
	 * Display all the notices.
	 *
	 * @return void
	 */
	public function display() {

		if ( is_null( self::$instance->notices ) || empty( self::$instance->notices ) ) {
			return;
		}

		$action = self::$instance->get_action();
		$nonce  = wp_create_nonce( $action );

		foreach ( self::$instance->notices as $id => $notice ) {

			$id = self::$instance->get_id( $id );

			// Check if the notice was dismissed.
			if ( self::$instance->is_dismissed( $id ) ) {
				continue;
			}

			if ( ! empty( $notice['cap'] ) && ! current_user_can( $notice['cap'] ) ) {
					continue;
			}

			$class = array(
				'notice',
				'notice-' . $notice['type'],
				$notice['dismissible'] ? 'is-dismissible' : false,
				$notice['class'],
			);

			printf(
				'<div id="%3$s" class="%1$s" data-tdp-action="%4$s" data-tdp-nonce="%5$s"><p>%2$s</p></div>',
				trim( implode( ' ', $class ) ),
				$notice['content'],
				"tdp-$id",
				esc_attr( $action ),
				esc_attr( $nonce )
			);

		}

	}

	/**
	 * Get the id of the notice.
	 *
	 * @param string $id
	 * @return void
	 */
	public function get_id( $id ) {
		return sanitize_key( $id );
	}

	/**
	 * List of currently available notice types.
	 *
	 * @return void
	 */
	public function get_types() {
		$types = array(
			'error',
			'warning',
			'success',
			'info',
		);
		return apply_filters( 'tdp_notice_types', $types );
	}

	/**
	 * Default settings for each notice.
	 *
	 * @return void
	 */
	private function default_args() {
		$args = array(
			'scope'       => 'global',
			'dismissible' => true,
			'cap'         => 'manage_options',
			'class'       => '',
		);
		return apply_filters( 'tdp_default_args', $args );
	}

	/**
	 * Register a notice.
	 *
	 * @param string $id
	 * @param string $type
	 * @param string $content
	 * @param array  $args
	 * @return void
	 */
	public function register_notice( $id, $type, $content, $args = array() ) {
		if ( is_null( self::$instance->notices ) ) {
			self::$instance->notices = array();
		}

		$id      = self::$instance->get_id( $id );
		$type    = in_array( $t = sanitize_text_field( $type ), self::$instance->get_types() ) ? $t : 'updated';
		$content = wp_kses_post( $content );
		$args    = wp_parse_args( $args, self::$instance->default_args() );

		$notice = array(
			'type'    => $type,
			'content' => $content,
		);

		$notice                         = array_merge( $notice, $args );
		self::$instance->notices[ $id ] = $notice;

		return true;
	}

	/**
	 * Dismiss a notice via ajax.
	 *
	 * @return void
	 */
	public function dismiss_notice_ajax() {
		if ( false === check_ajax_referer( self::$instance->get_action(), 'nonce', false ) ) {
			wp_die( '0' );
		}

		$posted_id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		if ( empty( $posted_id ) || 0 !== strpos( $posted_id, 'tdp-' ) ) {
			wp_die( '0' );
		}

		$id     = self::$instance->get_id( substr( $posted_id, strlen( 'tdp-' ) ) );
		$notice = self::$instance->get_notice( $id );
		if ( is_array( $notice ) && empty( $notice['dismissible'] ) ) {
			wp_die( '0' );
		}

		if ( ! current_user_can( self::$instance->get_dismiss_cap( $id ) ) ) {
			wp_die( '0' );
		}

		// Only a user who can manage options dismisses a notice for everyone. Anyone
		// else who may see it dismisses it for themselves.
		$scope = current_user_can( 'manage_options' ) ? null : 'user';

		wp_die( self::$instance->dismiss_notice( $id, $scope ) ? '1' : '0' );

	}

	/**
	 * Capability needed to dismiss a notice: the notice's own, or 'read' if it has none
	 * or isn't registered on the admin-ajax request. Users without manage_options only
	 * dismiss for themselves (see dismiss_notice_ajax()).
	 *
	 * @param string $id the id of the notice.
	 * @return string
	 */
	public function get_dismiss_cap( $id ) {
		$notice = self::$instance->get_notice( $id );

		return ( is_array( $notice ) && ! empty( $notice['cap'] ) ) ? $notice['cap'] : 'read';
	}

	/**
	 * Scope of a notice: 'user' or 'global'. A notice that isn't registered on this
	 * request counts as global.
	 *
	 * @param string $id the id of the notice.
	 * @return string
	 */
	private function get_scope( $id ) {
		$notice = self::$instance->get_notice( $id );

		return ( is_array( $notice ) && isset( $notice['scope'] ) && 'user' === $notice['scope'] ) ? 'user' : 'global';
	}

	/**
	 * Dismiss notice into the database.
	 *
	 * @param string      $id    the id of the notice.
	 * @param string|null $scope 'user' or 'global', or null for the notice's own scope.
	 * @return bool
	 */
	public function dismiss_notice( $id, $scope = null ) {
		$id = self::$instance->get_id( $id );
		if ( self::$instance->is_dismissed( $id ) ) {
			return false;
		}
		if ( null === $scope ) {
			$scope = self::$instance->get_scope( $id );
		}
		return 'user' === $scope ? self::$instance->dismiss_user( $id ) : self::$instance->dismiss_global( $id );
	}

	/**
	 * Dismiss notice for an user.
	 *
	 * @param string $id the notice id.
	 * @return void
	 */
	private function dismiss_user( $id ) {
		$dismissed = self::$instance->dismissed_user();
		if ( in_array( $id, $dismissed ) ) {
			return false;
		}
		array_push( $dismissed, $id );
		return update_user_meta( get_current_user_id(), 'tdp_dismissed_notices', $dismissed );
	}

	/**
	 * Dismiss a global notice.
	 *
	 * @param string $id the id of the notice.
	 * @return void
	 */
	private function dismiss_global( $id ) {
		$dismissed = self::$instance->dismissed_global();
		if ( in_array( $id, $dismissed ) ) {
			return false;
		}
		array_push( $dismissed, $id );
		return update_option( 'tdp_dismissed_notices', $dismissed );
	}

	/**
	 * Restore a notice previously dismissed.
	 *
	 * @param string $id the id of the notice.
	 * @return void
	 */
	public function restore_notice( $id ) {
		$id = self::$instance->get_id( $id );

		if ( 'user' === self::$instance->get_scope( $id ) ) {
			return self::$instance->restore_user( $id );
		}

		$restored = self::$instance->restore_global( $id );

		// Users without manage_options dismiss a global notice for themselves only, so
		// bring it back for each of them too.
		$user_ids = get_users(
			array(
				'meta_key' => 'tdp_dismissed_notices',
				'fields'   => 'ID',
			)
		);
		foreach ( $user_ids as $user_id ) {
			$restored = self::$instance->restore_user( $id, (int) $user_id ) || $restored;
		}

		return $restored;
	}

	/**
	 * Restore a notice for the current user.
	 *
	 * @param string $id      the id of the notice.
	 * @param int    $user_id the user, or 0 for the current user.
	 * @return bool
	 */
	private function restore_user( $id, $user_id = 0 ) {
		$user_id = $user_id ? $user_id : get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}

		$id        = self::$instance->get_id( $id );
		$dismissed = self::$instance->dismissed_user( $user_id );

		if ( ! in_array( $id, $dismissed ) ) {
			return false;
		}

		$flip = array_flip( $dismissed );
		$key  = $flip[ $id ];
		unset( $dismissed[ $key ] );

		return (bool) update_user_meta( $user_id, 'tdp_dismissed_notices', array_values( $dismissed ) );
	}

	/**
	 * Restore a globally dismissed notice.
	 *
	 * @param string $id
	 * @return void
	 */
	private function restore_global( $id ) {
		$id        = self::$instance->get_id( $id );
		$notice    = self::$instance->get_notice( $id );
		$dismissed = self::$instance->dismissed_global();

		if ( ! in_array( $id, $dismissed ) ) {
			return false;
		}

		$flip = array_flip( $dismissed );
		$key  = $flip[ $id ];

		unset( $dismissed[ $key ] );
		return update_option( 'tdp_dismissed_notices', $dismissed );
	}

	/**
	 * Get list of dismissed notices.
	 *
	 * @return array
	 */
	public function dismissed_notices() {
		$user   = self::$instance->dismissed_user();
		$global = self::$instance->dismissed_global();

		return array_merge( $user, $global );
	}

	/**
	 * Get a list of dismissed notices for a user.
	 *
	 * @param int $user_id the user, or 0 for the current user.
	 * @return array Empty when there is no user.
	 */
	private function dismissed_user( $user_id = 0 ) {
		$user_id = $user_id ? $user_id : get_current_user_id();
		if ( ! $user_id ) {
			return array();
		}

		$dismissed = get_user_meta( $user_id, 'tdp_dismissed_notices', true );

		return is_array( $dismissed ) ? $dismissed : array();
	}

	/**
	 * Return a list of globally dismissed notices.
	 *
	 * @return array
	 */
	private function dismissed_global() {
		$dismissed = get_option( 'tdp_dismissed_notices', array() );

		return is_array( $dismissed ) ? $dismissed : array();
	}

	/**
	 * Check if a notice is dismissed.
	 *
	 * @param string $id
	 * @return boolean
	 */
	public function is_dismissed( $id ) {
		$dismissed = self::$instance->dismissed_notices();
		if ( ! in_array( self::$instance->get_id( $id ), $dismissed ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Retrieve currently registered notices.
	 *
	 * @return mixed
	 */
	public function get_notices() {
		return self::$instance->notices;
	}

	/**
	 * Get a registered notice.
	 *
	 * @param string $id the id of the notice.
	 * @return void
	 */
	public function get_notice( $id ) {
		$id = self::$instance->get_id( $id );
		if ( ! is_array( self::$instance->notices ) || ! array_key_exists( $id, self::$instance->notices ) ) {
			return false;
		}
		return self::$instance->notices[ $id ];
	}

}
