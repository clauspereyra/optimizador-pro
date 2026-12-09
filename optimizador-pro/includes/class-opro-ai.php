<?php
/**
 * IA con Claude (API de Anthropic) para tareas que no se pueden hacer con reglas (v2.1.3).
 * Por ahora: escribir el texto alternativo de las imágenes mirando cada una.
 * Usa la clave de API de la persona (se guarda cifrada); se paga por uso en Anthropic.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * IA.
 */
class OPRO_AI {

	const OPTION  = 'opro_ai';
	const MODEL   = 'claude-haiku-4-5';
	const API_URL = 'https://api.anthropic.com/v1/messages'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider -- Clave propia del usuario; el cliente de IA de WordPress 7.0 no está en todos los sitios.

	/**
	 * Configuración.
	 *
	 * @return array
	 */
	public static function config() {
		$c = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'key'   => '',  // Cifrada.
				'model' => self::MODEL,
			),
			is_array( $c ) ? $c : array()
		);
	}

	/**
	 * ¿Hay clave?
	 *
	 * @return bool
	 */
	public static function ready() {
		return '' !== self::key();
	}

	/**
	 * Clave descifrada.
	 *
	 * @return string
	 */
	private static function key() {
		$c = self::config();
		return '' === $c['key'] ? '' : (string) OPRO_Tracking::decrypt( $c['key'] );
	}

	/**
	 * Guarda la clave y el modelo.
	 *
	 * @param string $key   Clave ('' = no cambia; 'borrar' = la quita).
	 * @param string $model Modelo.
	 */
	public static function save( $key, $model ) {
		$c = self::config();
		$key = trim( (string) $key );
		if ( 'borrar' === strtolower( $key ) ) {
			$c['key'] = '';
		} elseif ( '' !== $key && false === strpos( $key, '•' ) ) {
			$c['key'] = OPRO_Tracking::encrypt( preg_replace( '/[^A-Za-z0-9_\-]/', '', $key ) );
		}
		$model      = preg_replace( '/[^a-z0-9.\-]/', '', strtolower( (string) $model ) );
		$c['model'] = $model ? $model : self::MODEL;
		update_option( self::OPTION, $c, false );
	}

	/**
	 * Llamada a la API de mensajes.
	 *
	 * @param array $content Bloques de contenido del mensaje.
	 * @param int   $max     Tokens de salida.
	 * @return string|WP_Error Texto.
	 */
	public static function ask( $content, $max = 200 ) {
		$key = self::key();
		if ( '' === $key ) {
			return new WP_Error( 'opro_ai', __( 'Falta la clave de API de Anthropic (Ajustes → Inteligencia artificial).', 'optimizador-pro' ) );
		}
		$c = self::config();
		$r = wp_remote_post(
			self::API_URL,
			array(
				'timeout' => 45,
				'headers' => array(
					'x-api-key'         => $key,
					'anthropic-version' => '2023-06-01',
					'content-type'      => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'      => $c['model'],
						'max_tokens' => $max,
						'messages'   => array(
							array(
								'role'    => 'user',
								'content' => $content,
							),
						),
					)
				),
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$d    = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( 200 !== $code ) {
			$msg = isset( $d['error']['message'] ) ? (string) $d['error']['message'] : 'HTTP ' . $code;
			if ( 401 === $code ) {
				$msg = __( 'La clave de API no es válida.', 'optimizador-pro' );
			} elseif ( 429 === $code ) {
				$msg = __( 'Anthropic pidió esperar (demasiados pedidos seguidos). Volvé a intentar en un minuto.', 'optimizador-pro' );
			} elseif ( 400 === $code && false !== stripos( $msg, 'credit' ) ) {
				$msg = __( 'La cuenta de Anthropic no tiene saldo: cargá crédito en console.anthropic.com.', 'optimizador-pro' );
			}
			return new WP_Error( 'opro_ai', $msg );
		}
		$text = '';
		foreach ( (array) ( $d['content'] ?? array() ) as $b ) {
			if ( isset( $b['type'], $b['text'] ) && 'text' === $b['type'] ) {
				$text .= $b['text'];
			}
		}
		return trim( $text );
	}

	/**
	 * Prueba la clave.
	 *
	 * @return true|WP_Error
	 */
	public static function test() {
		$r = self::ask(
			array(
				array(
					'type' => 'text',
					'text' => 'Respondé solo: OK',
				),
			),
			10
		);
		return is_wp_error( $r ) ? $r : true;
	}

	/**
	 * Archivo de la imagen a mandar (un tamaño mediano: alcanza para describirla y sale más barato).
	 *
	 * @param int $id Adjunto.
	 * @return array|null [ path, mime ]
	 */
	public static function image_file( $id ) {
		$mime = (string) get_post_mime_type( $id );
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), true ) ) {
			return null;
		}
		$full = get_attached_file( $id );
		if ( ! $full || ! file_exists( $full ) ) {
			return null;
		}
		$meta = wp_get_attachment_metadata( $id );
		foreach ( array( 'medium_large', 'large', 'medium' ) as $size ) {
			if ( ! empty( $meta['sizes'][ $size ]['file'] ) ) {
				$p = path_join( dirname( $full ), $meta['sizes'][ $size ]['file'] );
				if ( file_exists( $p ) ) {
					return array( $p, ! empty( $meta['sizes'][ $size ]['mime-type'] ) ? $meta['sizes'][ $size ]['mime-type'] : $mime );
				}
			}
		}
		return filesize( $full ) < 4 * MB_IN_BYTES ? array( $full, $mime ) : null;
	}

	/**
	 * Texto alternativo para una imagen.
	 *
	 * @param int $id Adjunto.
	 * @return string|WP_Error
	 */
	public static function alt_for( $id ) {
		$f = self::image_file( $id );
		if ( ! $f ) {
			return new WP_Error( 'opro_ai', __( 'Formato o tamaño no compatible.', 'optimizador-pro' ) );
		}
		$data   = base64_encode( (string) file_get_contents( $f[0] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Imagen para la API.
		$sch    = OPRO_Settings::get( 'schema' );
		$biz    = is_array( $sch ) && ! empty( $sch['name'] ) ? $sch['name'] : get_bloginfo( 'name' );
		$parent = (int) wp_get_post_parent_id( $id );
		$ctx    = trim( get_the_title( $id ) . ( $parent ? ' · ' . get_the_title( $parent ) : '' ) );
		$prompt = sprintf(
			/* translators: 1: business, 2: context */
			__( 'Escribí el texto alternativo (atributo alt) de esta imagen para el sitio web de "%1$s", en español rioplatense neutro. Describí en una sola frase, de hasta 120 caracteres, lo que se ve y que sea útil para alguien que no puede ver la imagen y para Google. Sin comillas, sin "imagen de" ni "foto de", sin inventar nombres de personas. Si la imagen tiene un texto importante (un logo o un título), incluilo. Contexto del archivo: %2$s. Respondé solo con el texto alternativo.', 'optimizador-pro' ),
			$biz,
			'' !== $ctx ? $ctx : '—'
		);
		$r = self::ask(
			array(
				array(
					'type'   => 'image',
					'source' => array(
						'type'       => 'base64',
						'media_type' => $f[1],
						'data'       => $data,
					),
				),
				array(
					'type' => 'text',
					'text' => $prompt,
				),
			),
			120
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$alt = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $r ) ), " \t\n\"'«»." );
		return '' === $alt ? new WP_Error( 'opro_ai', __( 'Respuesta vacía.', 'optimizador-pro' ) ) : mb_substr( $alt, 0, 150 );
	}

	/**
	 * Completa los textos alternativos que faltan (por tandas, con registro para deshacer).
	 *
	 * @param int $budget Segundos disponibles.
	 * @return array|WP_Error [ done, failed, left, sample ]
	 */
	public static function fill_alts( $budget = 140 ) {
		global $wpdb;
		$until = microtime( true ) + $budget;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids  = $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt' WHERE p.post_type = 'attachment' AND p.post_mime_type IN ('image/jpeg','image/png','image/gif','image/webp') AND ( m.meta_value IS NULL OR m.meta_value = '' ) ORDER BY p.ID DESC LIMIT 300" );
		$skip = get_option( 'opro_ai_skip', array() );
		$skip = is_array( $skip ) ? $skip : array();
		$rows = array();
		$fail = 0;
		$sample = array();
		foreach ( (array) $ids as $id ) {
			$id = (int) $id;
			if ( isset( $skip[ $id ] ) ) {
				continue;
			}
			if ( microtime( true ) > $until ) {
				break;
			}
			$alt = self::alt_for( $id );
			if ( is_wp_error( $alt ) ) {
				if ( 'opro_ai' === $alt->get_error_code() && preg_match( '/clave|saldo|esperar|crédito/i', $alt->get_error_message() ) ) {
					if ( ! $rows ) {
						return $alt; // Error de cuenta: no tiene sentido seguir.
					}
					break;
				}
				$skip[ $id ] = 1; // No se reintenta siempre la misma imagen.
				$fail++;
				continue;
			}
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
			$rows[] = array(
				'post_id' => $id,
				'key'     => '_wp_attachment_image_alt',
				'old'     => OPRO_Changes::MISSING,
				'new'     => $alt,
			);
			if ( count( $sample ) < 3 ) {
				$sample[] = $alt;
			}
		}
		update_option( 'opro_ai_skip', $skip, false );
		if ( $rows ) {
			/* translators: %d: n */
			OPRO_Changes::record( sprintf( __( 'Textos alternativos escritos con IA: %d imágenes', 'optimizador-pro' ), count( $rows ) ), 'postmeta', $rows, $sample );
			if ( class_exists( 'OPRO_Cache' ) ) {
				OPRO_Cache::purge_all();
			}
		}
		return array(
			'done'   => count( $rows ),
			'failed' => $fail,
			'left'   => OPRO_Assist::missing_alt_count(),
			'sample' => $sample,
		);
	}
}
