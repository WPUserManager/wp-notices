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
		add_action( 'wp_ajax_tdp_dismiss_notice', array( self::$instance, 'dismiss_notice_ajax' ) );
	}

	/**
	 * Load script to dismiss notices.
	 *
	 * @return void
	 */
	public function load_script() {
		wp_register_script( 'tdp', trailingslashit( plugin_dir_url( __FILE__ ) ) . 'assets/js/main.js', array( 'jquery' ), self::$instance->version, true );
		wp_localize_script( 'tdp', 'tdpNotices', array( 'nonce' => wp_create_nonce( 'tdp_dismiss_notice' ) ) );
		wp_enqueue_script( 'tdp' );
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

			printf( '<div id="%3$s" class="%1$s"><p>%2$s</p></div>', trim( implode( ' ', $class ) ), $notice['content'], "tdp-$id" );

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
		if ( false === check_ajax_referer( 'tdp_dismiss_notice', 'nonce', false ) ) {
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

		wp_die( self::$instance->dismiss_notice( $id ) ? '1' : '0' );

	}

	/**
	 * Capability needed to dismiss a notice. A registered notice needs its own cap, or
	 * only 'read' if it has none, since it is then shown to every user. A notice that
	 * isn't registered on the admin-ajax request needs manage_options, so register a
	 * notice on admin_init, which runs there too, if users without that cap dismiss it.
	 *
	 * @param string $id the id of the notice.
	 * @return string
	 */
	public function get_dismiss_cap( $id ) {
		$notice = self::$instance->get_notice( $id );

		if ( ! is_array( $notice ) ) {
			return 'manage_options';
		}

		return ! empty( $notice['cap'] ) ? $notice['cap'] : 'read';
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
	 * @param string $id
	 * @return void
	 */
	public function dismiss_notice( $id ) {
		$id = self::$instance->get_id( $id );
		if ( self::$instance->is_dismissed( $id ) ) {
			return false;
		}
		return 'user' === self::$instance->get_scope( $id ) ? self::$instance->dismiss_user( $id ) : self::$instance->dismiss_global( $id );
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
		return 'user' === self::$instance->get_scope( $id ) ? self::$instance->restore_user( $id ) : self::$instance->restore_global( $id );
	}

	/**
	 * Restore a notice for the current user.
	 *
	 * @param string $id the id of the notice.
	 * @return void
	 */
	private function restore_user( $id ) {
		$id        = self::$instance->get_id( $id );
		$notice    = self::$instance->get_notice( $id );
		$dismissed = self::$instance->dismissed_user();

		if ( ! in_array( $id, $dismissed ) ) {
			return false;
		}

		$flip = array_flip( $dismissed );
		$key  = $flip[ $id ];
		unset( $dismissed[ $key ] );

		return update_user_meta( get_current_user_id(), 'tdp_dismissed_notices', $dismissed );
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
	 * Get a list of dismissed notices for the current user.
	 *
	 * @return void
	 */
	private function dismissed_user() {
		$dismissed = get_user_meta( get_current_user_id(), 'tdp_dismissed_notices', true );
		if ( '' === $dismissed ) {
			$dismissed = array();
		}
		return $dismissed;
	}

	/**
	 * Return a list of globally dismissed notices.
	 *
	 * @return array
	 */
	private function dismissed_global() {
		return get_option( 'tdp_dismissed_notices', array() );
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
