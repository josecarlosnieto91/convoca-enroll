<?php

/**
 * Convoca Enroll
 *
 * @package    Convoca\Enroll
 * @subpackage Admin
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
 * Admin list table: Inscripciones.
 *
 * v2: added DNI, Teléfono, WhatsApp (wa.me) columns,
 *     row actions with WhatsApp link.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Inscriptions_List extends \WP_List_Table {

	/**
	 * Cache for member IDs linked to inscriptions on current page.
	 *
	 * Cache de socios por email.
	 *
	 * @var array<string, int>
	 */
	private $member_cache = array();

	/**
	 * Documentos ya buscados en esta petición, por «usuario:actividad».
	 *
	 * El listado pinta una fila por inscripción y podía haber varias de la misma persona en la misma
	 * actividad: sin esta caché, cada fila repetía la búsqueda (enroll#177).
	 *
	 * @var array<string, int>
	 */
	private static array $documentos = array();

	/** Default WhatsApp message template for inscriptions. */
	private const WA_MSG = 'Hola {nombre}, te escribimos desde Convoca sobre tu inscripción. ';

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'inscripcion',
				'plural'   => 'inscripciones',
				'ajax'     => false,
				'screen'   => 'conv-inscripciones',
			)
		);
	}

	public function get_columns(): array {
		return array(
			'cb'             => __( '<input type="checkbox" />', 'convoca-enroll' ),
			'nombre'         => 'Nombre',
			'email'          => 'Email',
			'dni'            => 'DNI',
			'telefono'       => 'Teléfono',
			'whatsapp'       => 'WhatsApp',
			'actividad'      => 'Actividad',
			'estado'         => 'Estado',
			'asistencia'     => 'Asistencia',
			'doc_voluntario' => 'Doc. Voluntario',
			'pagado'         => 'Pagado',
			'es_socio'       => 'Socio/a',
			'fecha'          => 'Fecha',
		);
	}

	public function get_sortable_columns(): array {
		return array(
			'nombre' => array( 'title', false ),
			'fecha'  => array( 'date', true ),
		);
	}

	public function get_bulk_actions(): array {
		return array(
			'confirmar_plazas' => __( 'Confirmar plazas', 'convoca-enroll' ),
		);
	}

	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}

		$estado_filter    = wp_unslash( $_GET['estado_filter'] ?? '' );
		$actividad_filter = (int) ( $_GET['actividad_filter'] ?? 0 );

		// Estado filter.
		echo '<select name="estado_filter">';
		echo '<option value="">' . esc_html__( '— Estado —', 'convoca-enroll' ) . '</option>';
		foreach ( CPT_Inscripcion::labels() as $key => $label ) {
			$sel = selected( $estado_filter, $key, false );
			echo "<option value='" . esc_attr( $key ) . "' " . selected( $estado_filter, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';

		// Actividad filter.
		$acts_args   = array(
			'post_type'      => 'actividad',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
		);
		$allowed_ids = CPT_Actividad::get_allowed_activities_ids();
		if ( null !== $allowed_ids ) {
			$acts_args['post__in'] = $allowed_ids;
		}
		$acts = get_posts( $acts_args );

		echo '<select name="actividad_filter">';
		echo '<option value="">' . esc_html__( '— Actividad —', 'convoca-enroll' ) . '</option>';
		foreach ( $acts as $a ) {
			$sel = selected( $actividad_filter, $a->ID, false );
			echo "<option value='" . esc_attr( (string) $a->ID ) . "' " . selected( $actividad_filter, $a->ID, false ) . '>' . esc_html( $a->post_title ) . '</option>';
		}
		echo '</select>';

		// Doc Voluntario filter.
		$doc_filter = wp_unslash( $_GET['doc_filter'] ?? '' );
		echo '<select name="doc_filter">';
		echo '<option value="">' . esc_html__( '— Doc. Voluntario —', 'convoca-enroll' ) . '</option>';
		echo '<option value="pendiente" ' . selected( $doc_filter, 'pendiente', false ) . '>' . esc_html__( 'Pendiente', 'convoca-enroll' ) . '</option>';
		echo '<option value="firmado" ' . selected( $doc_filter, 'firmado', false ) . '>' . esc_html__( 'Firmado', 'convoca-enroll' ) . '</option>';
		echo '</select>';

		submit_button( 'Filtrar', 'secondary', 'filter_action', false );
	}

	public function prepare_items(): void {
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );

		$args = array(
			'post_type'      => 'inscripcion',
			'posts_per_page' => 20,
			'paged'          => $this->get_pagenum(),
			'post_status'    => array( 'publish', 'pending', 'draft', 'private', 'future' ),
			'meta_query'     => array(),
		);

		// Filter by monitor if not admin.
		$allowed_ids = CPT_Actividad::get_allowed_activities_ids();
		if ( null !== $allowed_ids ) {
			$args['meta_query'] = array_merge(
				array( 'relation' => 'AND' ),
				$args['meta_query'],
				array(
					array(
						'key'     => CPT_Inscripcion::META_PREFIX . 'actividad_id',
						'value'   => $allowed_ids,
						'compare' => 'IN',
					),
				)
			);
		}

		// Search.
		$search = wp_unslash( $_GET['s'] ?? '' );
		if ( $search ) {
			$search       = sanitize_text_field( $search );
			$clean_search = strtoupper( str_replace( array( ' ', '-' ), '', $search ) );
			$args['s']    = $search;
			$search_mq    = array(
				'relation' => 'OR',
			);

			// Use exact match for email (contains @) to use index more efficiently.
			if ( is_email( $search ) ) {
				$search_mq[] = array(
					'key'     => CPT_Inscripcion::META_PREFIX . 'email',
					'value'   => $search,
					'compare' => '=',
				);
			} else {
				$search_mq[] = array(
					'key'     => CPT_Inscripcion::META_PREFIX . 'email',
					'value'   => $search,
					'compare' => 'LIKE',
				);
			}

			// Use exact match for DNI (contains numbers, no @).
			if ( preg_match( '/^\d{7,8}[A-Z]$/i', $clean_search ) ) {
				$search_mq[] = array(
					'key'     => CPT_Inscripcion::META_PREFIX . 'dni',
					'value'   => $clean_search,
					'compare' => '=',
				);
			} else {
				$search_mq[] = array(
					'key'     => CPT_Inscripcion::META_PREFIX . 'dni',
					'value'   => $search,
					'compare' => 'LIKE',
				);
				$search_mq[] = array(
					'key'     => CPT_Inscripcion::META_PREFIX . 'dni',
					'value'   => $clean_search,
					'compare' => 'LIKE',
				);
			}

			$search_mq[]        = array(
				'key'     => CPT_Inscripcion::META_PREFIX . 'nombre',
				'value'   => $search,
				'compare' => 'LIKE',
			);
			$search_mq[]        = array(
				'key'     => CPT_Inscripcion::META_PREFIX . 'telefono',
				'value'   => $search,
				'compare' => 'LIKE',
			);
			$args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $args['meta_query'], array( $search_mq ) );
		}

		// Filters.
		$meta_query = array();
		if ( ! empty( $_GET['estado_filter'] ) ) {
			$meta_query[] = array(
				'key'   => CPT_Inscripcion::META_PREFIX . 'estado',
				'value' => sanitize_text_field( $_GET['estado_filter'] ),
			);
		}
		if ( ! empty( $_GET['actividad_filter'] ) ) {
			$meta_query[] = array(
				'key'   => CPT_Inscripcion::META_PREFIX . 'actividad_id',
				'value' => (int) $_GET['actividad_filter'],
			);
		}
		if ( ! empty( $_GET['doc_filter'] ) ) {
			if ( $_GET['doc_filter'] === 'pendiente' ) {
				$meta_query[] = array(
					'key'     => CPT_Inscripcion::META_PREFIX . 'documento_compromiso_id',
					'compare' => 'NOT EXISTS',
				);
			} elseif ( $_GET['doc_filter'] === 'firmado' ) {
				$meta_query[] = array(
					'key'     => CPT_Inscripcion::META_PREFIX . 'documento_compromiso_id',
					'compare' => 'EXISTS',
				);
			}
		}
		if ( $meta_query ) {
			$args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $args['meta_query'], $meta_query );
		}

		// Sorting.
		$orderby         = sanitize_text_field( wp_unslash( $_GET['orderby'] ?? 'date' ) );
		$order           = sanitize_text_field( wp_unslash( $_GET['order'] ?? 'DESC' ) );
		$args['orderby'] = $orderby;
		$args['order']   = $order;

		$query       = new \WP_Query( $args );
		$this->items = (array) $query->posts;

		$this->pre_fetch_members( $this->items );

		$this->set_pagination_args(
			array(
				'total_items' => $query->found_posts,
				'per_page'    => 20,
			)
		);
	}

	/**
	 * Pre-fetches members by email for all items on the current page to avoid N+1 queries.
	 *
	 * @param array<string, mixed> $items
	 */
	private function pre_fetch_members( array $items ): void {
		if ( empty( $items ) ) {
			return;
		}

		$emails = array();
		foreach ( $items as $item ) {
			$email = CPT_Inscripcion::get_meta( $item->ID, 'email' );
			if ( $email ) {
				$emails[] = $email;
			}
		}

		if ( empty( $emails ) ) {
			return;
		}

		$members = get_posts(
			array(
				'post_type'      => 'miembro',
				'meta_query'     => array(
					array(
						'key'     => '_convoca_email',
						'value'   => array_unique( $emails ),
						'compare' => 'IN',
					),
				),
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		foreach ( $members as $member_id ) {
			$email = get_post_meta( $member_id, '_convoca_email', true );
			if ( $email ) {
				$this->member_cache[ $email ] = $member_id;
			}
		}
	}

	/* ── Column renderers ──────────────────────── */

	/**
	 * Render row checkbox.
	 *
	 * @param \WP_Post $item Row item.
	 */
	public function column_cb( $item ): string {
		return '<input type="checkbox" name="ids[]" value="' . $item->ID . '">';
	}

	public function column_nombre( mixed $item ): string {
		$nombre = CPT_Inscripcion::get_meta( $item->ID, 'nombre' ) ?: $item->post_title;
		$url    = admin_url( 'admin.php?page=convoca-enroll&inscripcion_id=' . $item->ID );
		$link   = '<a href="' . esc_url( $url ) . '"><strong>' . esc_html( $nombre ) . '</strong></a>';

		// Row actions.
		$actions = array(
			'view' => '<a href="' . esc_url( $url ) . '">' . __( 'Ver detalle', 'convoca-enroll' ) . '</a>',
		);

		// Add link to member card if associated with a member.
		$member_id = get_post_meta( $item->ID, CPT_Inscripcion::META_PREFIX . 'member_id', true );
		if ( ! $member_id ) {
			$email = CPT_Inscripcion::get_meta( $item->ID, 'email' );
			if ( $email && isset( $this->member_cache[ $email ] ) ) {
				$member_id = $this->member_cache[ $email ];
			}
		}

		if ( $member_id ) {
			$actions['card'] = '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=convoca_pdf_card&member_id=' . $member_id ), 'convoca_pdf_card_' . $member_id ) ) . '" target="_blank">🪪 ' . esc_html__( 'Tarjeta Socio', 'convoca-enroll' ) . '</a>';
		}

		return $link . $this->row_actions( $actions );
	}

	public function column_asistencia( mixed $item ): string {
		$status = CPT_Inscripcion::asistencia( $item->ID );
		if ( 'si' === $status ) {
			return '<span class="convoca-badge convoca-badge--success">' . esc_html__( 'Asistió', 'convoca-enroll' ) . '</span>';
		}
		if ( 'no' === $status ) {
			return '<span class="convoca-badge convoca-badge--error">' . esc_html__( 'No asistió', 'convoca-enroll' ) . '</span>';
		}
		return '<span class="convoca-badge convoca-badge--info">' . esc_html__( 'Sin registrar', 'convoca-enroll' ) . '</span>';
	}

	public function column_doc_voluntario( mixed $item ): string {
		$doc_id = CPT_Inscripcion::get_meta( $item->ID, 'documento_compromiso_id' );
		$email  = CPT_Inscripcion::get_meta( $item->ID, 'email' );
		$act_id = CPT_Inscripcion::get_meta( $item->ID, 'actividad_id' );
		$user   = get_user_by( 'email', $email );

		// Si no hay meta vinculada, se busca el documento por usuario y actividad. **Sin escribir**: pintar
		// una fila no puede guardar nada — un GET que hace `update_post_meta` por cada fila deja el
		// listado con efectos secundarios y el vínculo lo pone quien crea el documento (enroll#177).
		if ( ! $doc_id && $user && $act_id ) {
			$pareja = $user->ID . ':' . $act_id;

			if ( ! isset( self::$documentos[ $pareja ] ) ) {
				$existing = get_posts(
					array(
						'post_type'      => 'convoca_documento',
						'meta_query'     => array(
							'relation' => 'AND',
							array(
								'key'   => '_convoca_usuario_id',
								'value' => $user->ID,
							),
							array(
								'key'   => '_convoca_actividad_id',
								'value' => $act_id,
							),
						),
						'posts_per_page' => 1,
						'fields'         => 'ids',
					)
				);

				self::$documentos[ $pareja ] = empty( $existing ) ? 0 : (int) $existing[0];
			}

			$doc_id = self::$documentos[ $pareja ];
		}

		if ( $doc_id ) {
			$url = get_post_meta( $doc_id, '_convoca_documento_url', true );
			if ( $url ) {
				return '<a href="' . esc_url( $url ) . '" target="_blank" class="button button-small">' . esc_html__( '✅ Firmado', 'convoca-enroll' ) . '</a>';
			}
			return '✅ Firmado';
		}

		// Determinar si es voluntario y si requería doc.
		$meta_act  = CPT_Actividad::get_meta( (int) $act_id );
		$fecha_fin = $meta_act['fecha_fin'] ?? '';

		$is_voluntario = false;

		if ( $user ) {
			if ( in_array( 'voluntario_aprobado', (array) $user->roles, true ) || get_user_meta( $user->ID, '_convoca_es_voluntario', true ) ) {
				$is_voluntario = true;
			}
		}

		if ( $is_voluntario && ! empty( $fecha_fin ) ) {
			return '<span style="color:#e53e3e;font-weight:bold;">' . esc_html__( '⏳ Pendiente', 'convoca-enroll' ) . '</span>';
		}

		return '<span style="color:#999">' . esc_html__( '❌ N/A', 'convoca-enroll' ) . '</span>';
	}

	public function column_email( mixed $item ): string {
		$email = CPT_Inscripcion::get_meta( $item->ID, 'email' );
		if ( ! $email ) {
			return '—';
		}
		return '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>';
	}

	public function column_dni( mixed $item ): string {
		return esc_html( CPT_Inscripcion::get_meta( $item->ID, 'dni' ) ?: '—' );
	}

	public function column_telefono( mixed $item ): string {
		$tel = CPT_Inscripcion::get_meta( $item->ID, 'telefono' );
		if ( ! $tel ) {
			return '—';
		}
		return '<a href="tel:' . esc_attr( $tel ) . '">' . esc_html( $tel ) . '</a>';
	}

	public function column_whatsapp( mixed $item ): string {
		$has_wa = CPT_Inscripcion::get_meta( $item->ID, 'whatsapp' );
		if ( $has_wa === 'no' ) {
			return '<span style="color:#999">' . esc_html__( 'No', 'convoca-enroll' ) . '</span>';
		}

		$wa_url = $this->build_whatsapp_link( $item->ID );
		if ( $wa_url ) {
			return '<a href="' . esc_url( $wa_url ) . '" target="_blank" rel="noopener" '
				. 'style="color:#25D366;font-weight:600" title="Abrir chat en WhatsApp">📱 Enviar</a>';
		}

		return $has_wa === 'si' ? '✅' : '—';
	}

	public function column_actividad( mixed $item ): string {
		$act_id = CPT_Inscripcion::get_meta( $item->ID, 'actividad_id' );
		return esc_html( get_the_title( (int) $act_id ) );
	}

	public function column_estado( mixed $item ): string {
		$estado = CPT_Inscripcion::get_meta( $item->ID, 'estado' );
		return CPT_Inscripcion::badge( $estado );
	}

	public function column_pagado( mixed $item ): string {
		return CPT_Inscripcion::get_meta( $item->ID, 'pagado' ) === '1' ? '✅' : '<span style="color:#999">—</span>';
	}

	public function column_es_socio( mixed $item ): string {
		return CPT_Inscripcion::get_meta( $item->ID, 'es_socio' ) === '1' ? '✅' : '—';
	}

	public function column_fecha( mixed $item ): string {
		$fecha = get_the_date( 'd/m/Y H:i', $item );

		return false === $fecha ? '' : (string) $fecha;
	}

	/**
	 * Documentación del método.
	 *
	 * @param array<string, mixed> $item
	 */
	protected function column_default( $item, $column_name ): string {
		return '';
	}

	/* ── Helper: build WhatsApp link ───────────── */

	private function build_whatsapp_link( int $post_id ): ?string {
		$phone  = CPT_Inscripcion::get_meta( $post_id, 'telefono' );
		$has_wa = CPT_Inscripcion::get_meta( $post_id, 'whatsapp' );

		if ( ! $phone || $has_wa === 'no' ) {
			return null;
		}

		// Normalize: remove spaces/dashes/parens, add 34 prefix if needed.
		$clean = preg_replace( '/[\s\-\(\)]+/', '', $phone );
		if ( ! str_starts_with( $clean, '+' ) && ! str_starts_with( $clean, '34' ) ) {
			$clean = '34' . $clean;
		}
		$clean = ltrim( $clean, '+' );

		$nombre = CPT_Inscripcion::get_meta( $post_id, 'nombre' );
		$msg    = str_replace( '{nombre}', $nombre, self::WA_MSG );

		return 'https://wa.me/' . $clean . '?text=' . rawurlencode( $msg );
	}
}
