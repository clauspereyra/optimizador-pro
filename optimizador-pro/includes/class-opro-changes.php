<?php
/**
 * Historial de cambios automáticos con opción de deshacer.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OPRO_Changes {

	const OPTION  = 'opro_changes';
	const MISSING = '__opro_missing__';
	const MAX     = 50;

	/**
	 * Cantidad de valores no restaurados en el último "deshacer" (porque cambiaron después).
	 *
	 * @var int
	 */
	public static $skipped = 0;

	/**
	 * Compara dos valores guardados.
	 *
	 * @param mixed $a Valor A.
	 * @param mixed $b Valor B.
	 * @return bool
	 */
	private static function same( $a, $b ) {
		if ( ( is_scalar( $a ) || null === $a ) && ( is_scalar( $b ) || null === $b ) ) {
			if ( is_bool( $a ) || is_bool( $b ) ) {
				return (bool) $a === (bool) $b;
			}
			return (string) $a === (string) $b;
		}
		return $a == $b; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
	}

	/**
	 * Historial (más reciente primero).
	 *
	 * @return array
	 */
	public static function all() {
		$v = get_option( self::OPTION, array() );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Valor actual de una opción, o marcador si no existe.
	 *
	 * @param string $name Opción.
	 * @return mixed
	 */
	public static function snapshot_option( $name ) {
		$sentinel = new stdClass();
		$v        = get_option( $name, $sentinel );
		return ( $v === $sentinel ) ? self::MISSING : $v;
	}

	/**
	 * Registra un cambio.
	 *
	 * @param string $label Descripción para el usuario.
	 * @param string $type  options|lscache|postmeta|poststatus|media_rename.
	 * @param array  $data  Valores anteriores.
	 * @param array  $after Resumen de lo que se cambió (para mostrar).
	 * @return string Id del cambio.
	 */
	public static function record( $label, $type, $data, $after = array() ) {
		$all = self::all();
		$id  = substr( md5( uniqid( '', true ) ), 0, 12 );
		array_unshift(
			$all,
			array(
				'id'     => $id,
				'time'   => time(),
				'label'  => $label,
				'type'   => $type,
				'data'   => $data,
				'after'  => $after,
				'undone' => false,
				'user'   => get_current_user_id(),
			)
		);
		update_option( self::OPTION, array_slice( $all, 0, self::MAX ), false );
		return $id;
	}

	/**
	 * Cambios de seguridad: piden permisos de seguridad para deshacerse y no entran en "Deshacer todo lo de hoy" (v2.9.1).
	 */
	const SECURITY_TYPES = array( 'quarantine', 'corerepair', 'cron', 'hardening', 'pagecache_switch' );

	/**
	 * Deshace un cambio.
	 *
	 * @param string $id Id del cambio.
	 * @return true|WP_Error
	 */
	public static function undo( $id ) {
		$all = self::all();
		foreach ( $all as $i => $c ) {
			if ( $c['id'] !== $id ) {
				continue;
			}
			if ( ! empty( $c['undone'] ) ) {
				return new WP_Error( 'opro_undo', __( 'Ese cambio ya se deshizo.', 'optimizador-pro' ) );
			}
			// v2.9.1: deshacer un cambio de seguridad pide el mismo permiso que hacerlo (y respeta DISALLOW_FILE_MODS).
			// Antes cualquier administrador podía devolver un archivo de la cuarentena o un archivo del núcleo modificado.
			if ( in_array( $c['type'], self::SECURITY_TYPES, true ) && ! OPRO_Admin::can_security() ) {
				return new WP_Error( 'opro_undo', __( 'Deshacer este cambio de seguridad pide el permiso de instalar plugins (en multisitio, de superadministrador). Si wp-config.php tiene DISALLOW_FILE_MODS, no se puede deshacer desde el panel.', 'optimizador-pro' ) );
			}
			self::$skipped = 0;
			$ok            = self::restore( $c['type'], $c['data'] );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
			$all[ $i ]['undone']    = true;
			$all[ $i ]['undone_at'] = time();
			update_option( self::OPTION, $all, false );
			if ( class_exists( 'OPRO_Cache' ) && ! has_action( 'shutdown', array( 'OPRO_Cache', 'purge_all' ) ) ) {
				add_action( 'shutdown', array( 'OPRO_Cache', 'purge_all' ) ); // v2.7: una sola vez al final, aunque se deshagan muchos cambios.
			}
			return true;
		}
		return new WP_Error( 'opro_undo', __( 'Cambio no encontrado.', 'optimizador-pro' ) );
	}

	/**
	 * Restaura valores anteriores.
	 *
	 * @param string $type Tipo.
	 * @param array  $data Datos.
	 * @return true|WP_Error
	 */
	private static function restore( $type, $data ) {
		switch ( $type ) {
			case 'options':
				// Filas: [ option, old, new ]. Solo se restaura si nadie cambió la opción después.
				foreach ( (array) $data as $row ) {
					if ( ! is_array( $row ) || ! isset( $row['option'] ) || ! array_key_exists( 'new', $row ) ) {
						continue;
					}
					$cur = self::snapshot_option( $row['option'] );
					if ( ! self::same( $cur, $row['new'] ) ) {
						self::$skipped++;
						continue;
					}
					if ( self::MISSING === $row['old'] ) {
						delete_option( $row['option'] );
					} else {
						update_option( $row['option'], $row['old'] );
					}
				}
				OPRO_Autofix::after_change();
				return true;

			case 'optkeys':
				// Filas: [ option, key, old, new ] dentro de una opción tipo array.
				foreach ( (array) $data as $row ) {
					$opt = get_option( $row['option'], array() );
					$opt = is_array( $opt ) ? $opt : array();
					if ( ! array_key_exists( $row['key'], $opt ) || ! self::same( $opt[ $row['key'] ], $row['new'] ) ) {
						self::$skipped++;
						continue;
					}
					if ( self::MISSING === $row['old'] ) {
						unset( $opt[ $row['key'] ] );
					} else {
						$opt[ $row['key'] ] = $row['old'];
					}
					update_option( $row['option'], $opt );
				}
				OPRO_Autofix::after_change();
				return true;

			case 'opro_settings':
				$all = OPRO_Settings::all();
				foreach ( (array) $data['opt'] as $k => $v ) {
					$all['opt'][ $k ] = (bool) $v;
				}
				foreach ( (array) $data['fields'] as $k => $pair ) {
					if ( isset( $all[ $k ] ) && self::same( $all[ $k ], $pair[1] ) ) {
						$all[ $k ] = $pair[0];
					} else {
						self::$skipped++;
					}
				}
				OPRO_Settings::save( $all );
				OPRO_Autofix::after_change();
				return true;

			case 'lscache':
				$restore = array();
				foreach ( (array) $data['old'] as $k => $v ) {
					$cur = get_option( 'litespeed.conf.' . $k, null );
					if ( isset( $data['new'][ $k ] ) && ! self::same( $cur, $data['new'][ $k ] ) ) {
						self::$skipped++;
						continue;
					}
					$restore[ $k ] = $v;
				}
				if ( $restore ) {
					$r = OPRO_Autofix::lscache_update( $restore );
					if ( is_wp_error( $r ) ) {
						// LiteSpeed desactivado o sin API: restaurar las opciones directamente.
						foreach ( $restore as $k => $v ) {
							update_option( 'litespeed.conf.' . $k, $v );
						}
					}
				}
				OPRO_Autofix::after_change();
				return true;

			case 'postmeta':
				foreach ( (array) $data as $row ) {
					if ( empty( $row['post_id'] ) ) {
						if ( empty( $row['option'] ) ) {
							continue;
						}
						$opt = get_option( $row['option'], array() );
						$opt = is_array( $opt ) ? $opt : array();
						if ( isset( $row['new'] ) && ( ! isset( $opt[ $row['key'] ] ) || ! self::same( $opt[ $row['key'] ], $row['new'] ) ) ) {
							self::$skipped++;
							continue;
						}
						if ( self::MISSING === $row['old'] ) {
							unset( $opt[ $row['key'] ] );
						} else {
							$opt[ $row['key'] ] = $row['old'];
						}
						update_option( $row['option'], $opt );
					} else {
						if ( isset( $row['new'] ) && ! self::same( get_post_meta( (int) $row['post_id'], $row['key'], true ), $row['new'] ) ) {
							self::$skipped++;
							continue;
						}
						if ( self::MISSING === $row['old'] ) {
							delete_post_meta( (int) $row['post_id'], $row['key'] );
						} else {
							update_post_meta( (int) $row['post_id'], $row['key'], $row['old'] );
						}
						clean_post_cache( (int) $row['post_id'] );
					}
					if ( ! empty( $row['field'] ) ) {
						OPRO_Pages::unmark_applied( (int) $row['post_id'], $row['field'] );
					}
				}
				OPRO_Autofix::after_change();
				return true;

			case 'poststatus':
				if ( ! current_user_can( 'unfiltered_html' ) ) {
					return new WP_Error( 'opro_undo', __( 'Hace falta el permiso unfiltered_html (el mismo que pide WPCode) para cambiar snippets.', 'optimizador-pro' ) );
				}
				foreach ( (array) $data as $row ) {
					$p = get_post( (int) $row['post_id'] );
					if ( ! $p || ( isset( $row['new'] ) && $p->post_status !== $row['new'] ) ) {
						self::$skipped++;
						continue;
					}
					wp_update_post(
						array(
							'ID'          => (int) $row['post_id'],
							'post_status' => sanitize_key( $row['old'] ),
						)
					);
				}
				OPRO_Autofix::refresh_snippet_caches();
				OPRO_Autofix::after_change();
				return true;

			case 'snippets':
				if ( ! current_user_can( 'unfiltered_html' ) ) {
					return new WP_Error( 'opro_undo', __( 'Hace falta el permiso unfiltered_html para cambiar código.', 'optimizador-pro' ) );
				}
				self::$skipped += OPRO_Snippets::restore_rows( isset( $data['rows'] ) ? $data['rows'] : array() );
				if ( ! empty( $data['posts'] ) ) {
					return self::restore( 'poststatus', $data['posts'] );
				}
				return true;

			case 'hardening':
				return OPRO_Hardening::set( $data['key'], (bool) $data['enable'], false );

			case 'quarantine':
				return OPRO_Security::restore( $data['id'] );

			case 'pagecache_switch':
				return OPRO_PageCache::undo_switch( $data );

			case 'corerepair':
				return OPRO_Security::undo_repair( $data );

			case 'cron':
				return OPRO_Security::restore_cron( isset( $data['events'] ) ? $data['events'] : array() );

			case 'media_rename':
				// v2.8: nombres de imágenes (archivos, direcciones en el sitio y textos). Si es grande, se deshace por partes.
				$r = OPRO_Media_Rename::undo_batch( isset( $data['batch'] ) ? $data['batch'] : '', 60 );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				self::$skipped += (int) $r['skipped'];
				return true;
		}
		return new WP_Error( 'opro_undo', __( 'Tipo de cambio desconocido.', 'optimizador-pro' ) );
	}
}
