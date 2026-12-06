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

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Email_Queue_List extends \WP_List_Table {

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'email',
				'plural'   => 'emails',
				'ajax'     => false,
				'screen'   => 'conv-email-queue',

			)
		);
	}

	public function get_columns(): array {
		return array(
			'cb'         => __( '<input type="checkbox">', 'convoca-enroll' ),
			'recipient'  => __( 'Destinatario', 'convoca-enroll' ),
			'subject'    => __( 'Asunto', 'convoca-enroll' ),
			'status'     => __( 'Estado', 'convoca-enroll' ),
			'retries'    => __( 'Reintentos', 'convoca-enroll' ),
			'created_at' => __( 'Creado', 'convoca-enroll' ),
			'actions'    => __( 'Acciones', 'convoca-enroll' ),
		);
	}

	/**
	 * Render row checkbox.
	 *
	 * @param object{id: int|string} $item Fila de la consulta.
	 */
	protected function column_cb( $item ): string {
		return sprintf( '<input type="checkbox" name="email_ids[]" value="%d">', $item->id );
	}

	protected function column_recipient( mixed $item ): string {
		return esc_html( $item->recipient );
	}

	protected function column_subject( mixed $item ): string {
		return esc_html( $item->subject );
	}

	protected function column_status( mixed $item ): string {
		$badges = array(
			'pending' => 'convoca-badge--warning',
			'sent'    => 'convoca-badge--success',
			'failed'  => 'convoca-badge--error',
			'sending' => 'convoca-badge--info',
		);
		$labels = array(
			'pending' => '⏳ Pendiente',
			'sent'    => '✅ Enviado',
			'failed'  => '❌ Fallido',
			'sending' => '📤 Enviando',
		);
		// Un estado que no está en el mapa se imprimía **tal cual**, y ese texto viene de la fila de la
		// cola: cualquier valor inesperado acababa en el HTML del panel sin pasar por `esc_html`
		// (enroll#183).
		$estado = (string) ( $item->status ?? '' );
		$clase  = $badges[ $estado ] ?? 'convoca-badge--info';
		$texto  = $labels[ $estado ] ?? $estado;

		return '<span class="convoca-badge ' . esc_attr( $clase ) . '">' . esc_html( $texto ) . '</span>';
	}

	protected function column_retries( mixed $item ): string {
		return (string) (int) ( $item->retries ?? 0 );
	}

	protected function column_created_at( mixed $item ): string {
		return esc_html( (string) wp_date( 'd/m/Y H:i', (int) strtotime( (string) $item->created_at ) ) );
	}

	protected function column_actions( mixed $item ): string {
		if ( $item->status === 'failed' || $item->status === 'pending' ) {
			return '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=convoca_enroll_retry_email&id=' . $item->id ), 'convoca_enroll_retry_' . $item->id ) ) . '" class="convoca-btn convoca-btn-outline" style="padding:2px 8px;font-size:11px;">↻ Reenviar</a>';
		}
		return '—';
	}

	public function get_bulk_actions(): array {
		return array(
			'retry'  => __( 'Reenviar seleccionados', 'convoca-enroll' ),
			'delete' => __( 'Eliminar seleccionados', 'convoca-enroll' ),
		);
	}

	public function prepare_items(): void {
		global $wpdb;
		$table                 = Email_Queue::get_table_name();
		$per_page              = 25;
		$page                  = $this->get_pagenum();
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$this->process_bulk_action();

		// La base lleva un marcador (`%d = 1`) y no un literal: `wpdb::prepare()` EXIGE al
		// menos un marcador en la consulta, y sin filtros el fragmento fijo no aportaba
		// ninguno, asi que WordPress avisaba -- «El argumento de la consulta wpdb::prepare()
		// debe tener un marcador de posicion» -- en CADA carga de la pantalla. Parametrizando
		// tambien la base, la consulta siempre lleva marcador y siempre se prepara.
		$where         = array( '%d = 1' );
		$args          = array( 1 );
		$filter_status = sanitize_text_field( $_GET['filter_status'] ?? '' );
		$search        = sanitize_text_field( $_GET['s'] ?? '' );

		if ( $filter_status ) {
			$where[] = 'status = %s';
			$args[]  = $filter_status; }
		if ( $search ) {
			$where[] = '(recipient LIKE %s OR subject LIKE %s)';
			$args[]  = '%' . $wpdb->esc_like( $search ) . '%';
			$args[]  = '%' . $wpdb->esc_like( $search ) . '%'; }

		$where_clause = implode( ' AND ', $where );
		$total        = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE $where_clause", $args ) );
		$offset       = ( $page - 1 ) * $per_page;
		$this->items  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE $where_clause ORDER BY created_at DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per_page, $offset ) ) ) );
		$this->set_pagination_args(
			array(
				'total_items' => (int) $total,
				'per_page'    => $per_page,
			)
		);
	}

	public function process_bulk_action(): void {
		global $wpdb;
		$table = Email_Queue::get_table_name();
		$ids   = isset( $_POST['email_ids'] ) ? array_map( 'absint', $_POST['email_ids'] ) : ( isset( $_GET['email_ids'] ) ? array_map( 'absint', $_GET['email_ids'] ) : array() );

		if ( $this->current_action() === 'retry' && $ids ) {
			check_admin_referer( 'bulk-emails' );
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$wpdb->query( $wpdb->prepare( "UPDATE $table SET status = 'pending', retries = 0, next_retry_at = NULL WHERE id IN ($placeholders)", $ids ) );
		}
		if ( $this->current_action() === 'delete' && $ids ) {
			check_admin_referer( 'bulk-emails' );
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE id IN ($placeholders)", $ids ) );
		}
	}

	public function extra_tablenav( $which ): void {
		if ( $which !== 'top' ) {
			return;
		}
		$filter_status = $_GET['filter_status'] ?? '';
		global $wpdb;
		$table   = Email_Queue::get_table_name();
		$counts  = $wpdb->get_results( "SELECT status, COUNT(*) as c FROM $table GROUP BY status" );
		$summary = array();
		foreach ( $counts as $r ) {
			$summary[ $r->status ] = $r->c;
		}

		echo '<div class="alignleft actions" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">';
		echo '<div style="display:flex;gap:10px;">';
		foreach ( array(
			'pending' => '⏳ Pendiente',
			'sent'    => '✅ Enviado',
			'failed'  => '❌ Fallido',
		) as $s => $l ) {
			$cnt = (int) ( $summary[ $s ] ?? 0 );
			echo '<span style="font-size:12px;padding:4px 10px;border-radius:20px;background:#f0f0f1;">' . esc_html( $l ) . ': <strong>' . (int) $cnt . '</strong></span>';
		}
		echo '</div>';
		echo '<select name="filter_status"><option value="">' . esc_html__( 'Todos', 'convoca-enroll' ) . '</option>';
		foreach ( array(
			'pending' => 'Pendiente',
			'sent'    => 'Enviado',
			'failed'  => 'Fallido',
		) as $s => $l ) {
			echo '<option value="' . esc_attr( $s ) . '" ' . selected( $filter_status, $s, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select>';
		submit_button( __( 'Filtrar', 'convoca-enroll' ), 'convoca-btn convoca-btn-outline', 'filter_action', false );
		echo '</div>';
	}
}
