<?php
/**
 * Integración con la API de PageSpeed Insights.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OPRO_PageSpeed {

	const OPTION = 'opro_psi';

	/**
	 * Resultados guardados.
	 *
	 * @return array
	 */
	public static function saved() {
		$v = get_option( self::OPTION, array() );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Ejecuta PageSpeed para una estrategia.
	 *
	 * @param string $strategy mobile|desktop.
	 * @param string $url      URL a analizar.
	 * @return array|WP_Error
	 */
	public static function run( $strategy, $url = '' ) {
		$strategy = ( 'desktop' === $strategy ) ? 'desktop' : 'mobile';
		$url      = $url ? $url : home_url( '/' );
		$query    = array(
			'url'      => $url,
			'strategy' => $strategy,
			'locale'   => 'es',
		);
		$endpoint = add_query_arg( array_map( 'rawurlencode', $query ), 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed' );
		foreach ( array( 'performance', 'accessibility', 'best-practices', 'seo' ) as $cat ) {
			$endpoint .= '&category=' . $cat;
		}
		$key = OPRO_Settings::get( 'psi_key' );
		if ( $key ) {
			$endpoint .= '&key=' . rawurlencode( $key );
		}

		$res = wp_remote_get( $endpoint, array( 'timeout' => 90 ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $body ) ) {
			$msg = ( is_array( $body ) && isset( $body['error']['message'] ) ) ? $body['error']['message'] : 'HTTP ' . $code;
			if ( 429 === $code ) {
				$msg = __( 'Google no deja medir sin clave (el cupo compartido se agota enseguida). Cargá una clave de API gratuita en Ajustes: la misma sirve para todos tus sitios.', 'optimizador-pro' );
			}
			return new WP_Error( 'opro_psi', $msg );
		}

		$lh     = isset( $body['lighthouseResult'] ) ? $body['lighthouseResult'] : array();
		$audits = isset( $lh['audits'] ) && is_array( $lh['audits'] ) ? $lh['audits'] : array();

		$scores = array();
		foreach ( array( 'performance', 'accessibility', 'best-practices', 'seo' ) as $cat ) {
			$scores[ $cat ] = isset( $lh['categories'][ $cat ]['score'] ) ? (int) round( $lh['categories'][ $cat ]['score'] * 100 ) : null;
		}

		$lab = array();
		foreach ( array(
			'first-contentful-paint'   => 'FCP',
			'largest-contentful-paint' => 'LCP',
			'total-blocking-time'      => 'TBT',
			'cumulative-layout-shift'  => 'CLS',
			'speed-index'              => 'Speed Index',
			'server-response-time'     => 'TTFB',
		) as $id => $label ) {
			if ( isset( $audits[ $id ] ) ) {
				$lab[] = array(
					'label' => $label,
					'value' => isset( $audits[ $id ]['displayValue'] ) ? $audits[ $id ]['displayValue'] : '',
					'score' => isset( $audits[ $id ]['score'] ) ? (float) $audits[ $id ]['score'] : null,
				);
			}
		}

		$field = array();
		$le    = isset( $body['loadingExperience']['metrics'] ) ? $body['loadingExperience']['metrics'] : array();
		foreach ( array(
			'LARGEST_CONTENTFUL_PAINT_MS'   => 'LCP',
			'INTERACTION_TO_NEXT_PAINT'     => 'INP',
			'CUMULATIVE_LAYOUT_SHIFT_SCORE' => 'CLS',
		) as $id => $label ) {
			if ( isset( $le[ $id ] ) ) {
				$p = isset( $le[ $id ]['percentile'] ) ? $le[ $id ]['percentile'] : null;
				if ( 'CLS' === $label && null !== $p ) {
					$p = number_format( $p / 100, 2 );
				} elseif ( null !== $p ) {
					$p = ( $p >= 1000 ) ? number_format( $p / 1000, 1 ) . ' s' : $p . ' ms';
				}
				$field[] = array(
					'label'    => $label,
					'value'    => (string) $p,
					'category' => isset( $le[ $id ]['category'] ) ? $le[ $id ]['category'] : '',
				);
			}
		}

		$opps = array();
		foreach ( $audits as $id => $audit ) {
			$always = in_array( $id, array( 'largest-contentful-paint-element', 'lcp-lazy-loaded', 'third-party-summary' ), true );
			if ( ! $always && ( ! isset( $audit['score'] ) || null === $audit['score'] || $audit['score'] >= 0.9 ) ) {
				continue;
			}
			if ( $always && isset( $audit['score'] ) && null !== $audit['score'] && $audit['score'] >= 0.9 ) {
				continue;
			}
			$type = isset( $audit['details']['type'] ) ? $audit['details']['type'] : '';
			$save = 0;
			if ( isset( $audit['metricSavings'] ) && is_array( $audit['metricSavings'] ) ) {
				$save = (float) ( isset( $audit['metricSavings']['LCP'] ) ? $audit['metricSavings']['LCP'] : 0 ) + (float) ( isset( $audit['metricSavings']['FCP'] ) ? $audit['metricSavings']['FCP'] : 0 ) + (float) ( isset( $audit['metricSavings']['TBT'] ) ? $audit['metricSavings']['TBT'] : 0 );
			} elseif ( isset( $audit['details']['overallSavingsMs'] ) ) {
				$save = (float) $audit['details']['overallSavingsMs'];
			}
			if ( 'opportunity' !== $type && $save <= 0 && ! in_array( $id, array( 'largest-contentful-paint-element', 'lcp-lazy-loaded', 'render-blocking-resources', 'unused-javascript', 'unused-css-rules', 'third-party-summary', 'dom-size', 'font-display', 'unsized-images' ), true ) ) {
				continue;
			}
			$opps[] = array(
				'id'      => $id,
				'title'   => isset( $audit['title'] ) ? wp_strip_all_tags( $audit['title'] ) : $id,
				'display' => isset( $audit['displayValue'] ) ? wp_strip_all_tags( $audit['displayValue'] ) : '',
				'save'    => $save,
			);
		}
		usort(
			$opps,
			function ( $a, $b ) {
				return $b['save'] <=> $a['save'];
			}
		);

		$lcp_el = '';
		if ( isset( $audits['largest-contentful-paint-element']['details']['items'] ) ) {
			$items = $audits['largest-contentful-paint-element']['details']['items'];
			foreach ( $items as $item ) {
				if ( isset( $item['node']['snippet'] ) ) {
					$lcp_el = $item['node']['snippet'];
					break;
				}
				if ( isset( $item['items'][0]['node']['snippet'] ) ) {
					$lcp_el = $item['items'][0]['node']['snippet'];
					break;
				}
			}
		}

		$why = OPRO_Why::facts( $lh, $url );
		if ( '' === $lcp_el && ! empty( $why['lcp'] ) ) {
			$lcp_el = $why['lcp'][0]; // Desde Lighthouse 13 viene en otra auditoría.
		}
		$result = array(
			'time'    => time(),
			'url'     => $url,
			'scores'  => $scores,
			'lab'     => $lab,
			'field'   => $field,
			'overall' => isset( $body['loadingExperience']['overall_category'] ) ? $body['loadingExperience']['overall_category'] : '',
			'opps'    => array_slice( $opps, 0, 10 ),
			'lcp_el'  => mb_substr( (string) $lcp_el, 0, 400 ),
			'why'     => $why,
		);
		$before = OPRO_Why::results( $url );
		if ( isset( $before[ $strategy ]['scores']['performance'] ) ) {
			$result['prev'] = (int) $before[ $strategy ]['scores']['performance'];
		}
		if ( ! OPRO_Why::is_home( $url ) ) {
			OPRO_Why::keep( $url, $strategy, $result );
			return $result;
		}

		$saved              = self::saved();
		$saved[ $strategy ] = $result;
		update_option( self::OPTION, $saved, false );

		return $result;
	}
}
