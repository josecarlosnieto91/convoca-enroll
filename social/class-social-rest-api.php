<?php

/**
 * Convoca Enroll
 *
 * @package    Convoca\Enroll
 * @subpackage Social
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 */

/**
 * REST API endpoints for social OAuth flows.
 *
 * @package Convoca\Enroll\Social
 */

namespace Convoca\Enroll\Social;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register OAuth and social management REST routes.
 */
class Social_Rest_API {

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		// ── OAuth Start ──
		register_rest_route(
			'convoca/v1',
			'/social/auth/meta',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'auth_meta_start' ),
				'permission_callback' => array( $this, 'can_manage_social' ),
			)
		);
		register_rest_route(
			'convoca/v1',
			'/social/auth/google',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'auth_google_start' ),
				'permission_callback' => array( $this, 'can_manage_social' ),
			)
		);

		// ── OAuth Callbacks ──
		register_rest_route(
			'convoca/v1',
			'/social/callback/meta',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'callback_meta' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'convoca/v1',
			'/social/callback/google',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'callback_google' ),
				'permission_callback' => '__return_true',
			)
		);

		// ── Account Management ──
		register_rest_route(
			'convoca/v1',
			'/social/accounts',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_accounts' ),
				'permission_callback' => array( $this, 'can_manage_social' ),
			)
		);
		register_rest_route(
			'convoca/v1',
			'/social/accounts/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'delete_account' ),
				'permission_callback' => array( $this, 'can_manage_social' ),
			)
		);
	}

	public function can_manage_social(): bool {
		return current_user_can( 'convoca_manage_social' ) || current_user_can( 'manage_options' );
	}

	// ─── META OAUTH ─────────────────────────────────

	public function auth_meta_start( \WP_REST_Request $request ): void {
		$app_id = defined( 'CONVOCA_META_APP_ID' ) ? CONVOCA_META_APP_ID : '';
		if ( ! $app_id ) {
			wp_redirect( admin_url( 'admin.php?page=convoca-media-accounts&convoca_error=meta_no_app' ) );
			exit;
		}

		// El `state` va **por usuario**: uno global permite que el `state` de una persona sirva para
		// completar el OAuth de otra, porque todas comparten el mismo transient (enroll#182).
		$state = wp_generate_password( 32, false );
		set_transient( 'convoca_oauth_state_meta_' . get_current_user_id(), $state, 600 );

		$redirect_uri = rawurlencode( rest_url( 'convoca/v1/social/callback/meta' ) );
		$url          = "https://www.facebook.com/v22.0/dialog/oauth?client_id={$app_id}&redirect_uri={$redirect_uri}&state={$state}&scope=pages_manage_posts,pages_read_engagement,instagram_basic,instagram_content_publish";
		wp_redirect( $url );
		exit;
	}

	public function callback_meta( \WP_REST_Request $request ): void {
		$code  = $request->get_param( 'code' );
		$state = $request->get_param( 'state' );
		$error = $request->get_param( 'error' );

		if ( $error || ! $code ) {
			wp_redirect( admin_url( 'admin.php?page=convoca-media-accounts&convoca_error=oauth_denied' ) );
			exit;
		}

		// Validate state (CSRF), contra el del usuario que empezó el flujo y en tiempo constante.
		$clave_state = 'convoca_oauth_state_meta_' . get_current_user_id();
		$saved       = (string) get_transient( $clave_state );
		if ( '' === $saved || ! hash_equals( $saved, (string) $state ) ) {
			wp_redirect( admin_url( 'admin.php?page=convoca-media-accounts&convoca_error=csrf' ) );
			exit;
		}
		delete_transient( $clave_state );

		$app_id     = defined( 'CONVOCA_META_APP_ID' ) ? CONVOCA_META_APP_ID : '';
		$app_secret = defined( 'CONVOCA_META_APP_SECRET' ) ? CONVOCA_META_APP_SECRET : '';
		if ( ! $app_id || ! $app_secret ) {
			wp_redirect( admin_url( 'admin.php?page=convoca-media-accounts&convoca_error=meta_no_app' ) );
			exit;
		}

		// Step 1: Exchange code for short-lived token.
		// Por POST y en el cuerpo: con el secreto en la query acaba en los logs de cualquier proxy por
		// el que pase la petición (enroll#182).
		$resp = wp_remote_post(
			'https://graph.facebook.com/v22.0/oauth/access_token',
			array(
				'timeout' => 15,
				'body'    => array(
					'client_id'     => $app_id,
					'client_secret' => $app_secret,
					'redirect_uri'  => rest_url( 'convoca/v1/social/callback/meta' ),
					// Sin `rawurlencode`: al ir en el cuerpo, `wp_remote_post` ya lo codifica. Codificarlo
					// dos veces manda un `code` que Meta rechaza.
					'code'          => (string) $code,
				),
			)
		);
		if ( is_wp_error( $resp ) ) {
			wp_redirect( admin_url( 'admin.php?page=convoca-media-accounts&convoca_error=token_failed' ) );
			exit;
		}
		$body        = json_decode( wp_remote_retrieve_body( $resp ), true );
		$short_token = $body['access_token'] ?? '';
		if ( ! $short_token ) {
			wp_redirect( admin_url( 'admin.php?page=convoca-media-accounts&convoca_error=token_failed' ) );
			exit;
		}

		// Step 2: Exchange for long-lived token.
		$long_resp = wp_remote_post(
			'https://graph.facebook.com/v22.0/oauth/access_token',
			array(
				'timeout' => 15,
				'body'    => array(
					'grant_type'        => 'fb_exchange_token',
					'client_id'         => $app_id,
					'client_secret'     => $app_secret,
					'fb_exchange_token' => $short_token,
				),
			)
		);
		$long_body  = json_decode( wp_remote_retrieve_body( $long_resp ), true );
		$long_token = $long_body['access_token'] ?? $short_token;
		$expires_in = $long_body['expires_in'] ?? 5184000; // ~60 days

		// Step 3: Get user Pages.
		$pages_resp = wp_remote_get(
			'https://graph.facebook.com/v22.0/me/accounts',
			array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bearer ' . $long_token ),
			)
		);
		$pages_body = json_decode( wp_remote_retrieve_body( $pages_resp ), true );
		$pages      = $pages_body['data'] ?? array();

		$connected = 0;
		$failed    = false;
		foreach ( $pages as $page ) {
			$page_token = $page['access_token'] ?? '';
			$page_id    = $page['id'] ?? '';
			$page_name  = $page['name'] ?? 'Facebook Page';
			if ( ! $page_id || ! $page_token ) {
				continue;
			}

			if ( Social_OAuth::store_token( 'facebook', $page_id, $page_name, $page_token, $long_token, $expires_in ) <= 0 ) {
				$failed = true;
				continue;
			}
			++$connected;

			// Check for linked Instagram account.
			$ig_url  = "https://graph.facebook.com/v22.0/{$page_id}?fields=instagram_business_account&access_token={$page_token}";
			$ig_resp = wp_remote_get( $ig_url, array( 'timeout' => 15 ) );
			$ig_body = json_decode( wp_remote_retrieve_body( $ig_resp ), true );
			if ( ! empty( $ig_body['instagram_business_account']['id'] ) ) {
				$ig_id   = $ig_body['instagram_business_account']['id'];
				$ig_name = $ig_body['instagram_business_account']['username'] ?? 'Instagram';
				if ( Social_OAuth::store_token( 'instagram', $ig_id, $ig_name, $page_token, $long_token, $expires_in ) <= 0 ) {
					$failed = true;
				}
			}
		}

		$msg = $failed ? 'save_failed' : ( $connected > 0 ? 'connected' : 'no_pages' );
		wp_redirect( admin_url( "admin.php?page=convoca-media-accounts&convoca_success={$msg}" ) );
		exit;
	}

	// ─── GOOGLE OAUTH ───────────────────────────────

	public function auth_google_start( \WP_REST_Request $request ): void {
		$client_id = defined( 'CONVOCA_GOOGLE_CLIENT_ID' ) ? CONVOCA_GOOGLE_CLIENT_ID : '';
		if ( ! $client_id ) {
			wp_redirect( admin_url( 'admin.php?page=convoca-media-accounts&convoca_error=google_no_app' ) );
			exit;
		}

		$state = wp_generate_password( 32, false );
		set_transient( 'convoca_oauth_state_google', $state, 600 );

		$redirect_uri = rawurlencode( rest_url( 'convoca/v1/social/callback/google' ) );
		$url          = "https://accounts.google.com/o/oauth2/v2/auth?client_id={$client_id}&redirect_uri={$redirect_uri}&response_type=code&scope=https://www.googleapis.com/auth/business.manage&access_type=offline&prompt=consent&state={$state}";
		wp_redirect( $url );
		exit;
	}

	public function callback_google( \WP_REST_Request $request ): void {
		$code  = $request->get_param( 'code' );
		$state = $request->get_param( 'state' );
		$error = $request->get_param( 'error' );

		if ( $error || ! $code ) {
			wp_redirect( admin_url( 'admin.php?page=convoca-media-accounts&convoca_error=oauth_denied' ) );
			exit;
		}

		$saved = get_transient( 'convoca_oauth_state_google' );
		if ( ! $saved || $saved !== $state ) {
			wp_redirect( admin_url( 'admin.php?page=convoca-media-accounts&convoca_error=csrf' ) );
			exit;
		}
		delete_transient( 'convoca_oauth_state_google' );

		$client_id     = defined( 'CONVOCA_GOOGLE_CLIENT_ID' ) ? CONVOCA_GOOGLE_CLIENT_ID : '';
		$client_secret = defined( 'CONVOCA_GOOGLE_CLIENT_SECRET' ) ? CONVOCA_GOOGLE_CLIENT_SECRET : '';
		if ( ! $client_id || ! $client_secret ) {
			wp_redirect( admin_url( 'admin.php?page=convoca-media-accounts&convoca_error=google_no_app' ) );
			exit;
		}

		// Exchange code for tokens.
		$resp = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 15,
				'body'    => array(
					'code'          => $code,
					'client_id'     => $client_id,
					'client_secret' => $client_secret,
					'redirect_uri'  => rest_url( 'convoca/v1/social/callback/google' ),
					'grant_type'    => 'authorization_code',
				),
			)
		);
		if ( is_wp_error( $resp ) ) {
			wp_redirect( admin_url( 'admin.php?page=convoca-media-accounts&convoca_error=token_failed' ) );
			exit;
		}
		$body          = json_decode( wp_remote_retrieve_body( $resp ), true );
		$access_token  = $body['access_token'] ?? '';
		$refresh_token = $body['refresh_token'] ?? '';
		$expires_in    = $body['expires_in'] ?? 3600;

		if ( ! $access_token ) {
			wp_redirect( admin_url( 'admin.php?page=convoca-media-accounts&convoca_error=token_failed' ) );
			exit;
		}

		// Get account name.
		$info_resp    = wp_remote_get(
			'https://www.googleapis.com/oauth2/v2/userinfo',
			array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => "Bearer {$access_token}" ),
			)
		);
		$info_body    = json_decode( wp_remote_retrieve_body( $info_resp ), true );
		$account_name = $info_body['email'] ?? 'Google Account';

		// Sin el `name` de la ubicación no se puede publicar: se resuelve ahora, con el token recién
		// obtenido, y se guarda en la cuenta (issue #92).
		$ubicacion    = Social_OAuth::resolver_ubicacion_google( $access_token );
		$account_name = '' !== $ubicacion['title'] ? $ubicacion['title'] : $account_name;

		$guardado = Social_OAuth::store_token(
			'google',
			$info_body['id'] ?? 'google_1',
			$account_name,
			$access_token,
			$refresh_token,
			$expires_in,
			$ubicacion['name']
		);

		$destino = 0 >= $guardado
			? 'admin.php?page=convoca-media-accounts&convoca_error=save_failed'
			: ( '' === $ubicacion['name']
				? 'admin.php?page=convoca-media-accounts&convoca_error=google_sin_ubicacion'
				: 'admin.php?page=convoca-media-accounts&convoca_success=connected' );

		wp_redirect( admin_url( $destino ) );
		exit;
	}

	// ─── ACCOUNT MANAGEMENT ─────────────────────────

	public function list_accounts(): \WP_REST_Response {
		return new \WP_REST_Response( Social_OAuth::get_accounts(), 200 );
	}

	public function delete_account( \WP_REST_Request $request ): \WP_REST_Response {
		global $wpdb;
		$id = (int) $request->get_param( 'id' );
		$wpdb->delete( $wpdb->prefix . 'convoca_social_accounts', array( 'id' => $id ) );
		return new \WP_REST_Response( array( 'success' => true ), 200 );
	}
}
