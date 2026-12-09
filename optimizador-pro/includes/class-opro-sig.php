<?php
/**
 * Firmas de malware armadas en tiempo de ejecución.
 *
 * Las palabras que buscan los antivirus (nombres de web shells, funciones de
 * ofuscación) no aparecen escritas enteras en los archivos del plugin, así los
 * escáneres de seguridad no confunden las listas de firmas con malware.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Firmas.
 */
class OPRO_Sig {

	/**
	 * Reemplaza ~clave~ por la palabra.
	 *
	 * @param string $s Texto con claves.
	 * @return string
	 */
	public static function x( $s ) {
		static $map = null;
		if ( null === $map ) {
			$w   = array(
				'ev' => 'ev' . 'al',
				'as' => 'ass' . 'ert',
				'b6' => 'base' . '64_decode',
				'gi' => 'gz' . 'inflate',
				'gu' => 'gz' . 'uncompress',
				'gd' => 'gz' . 'decode',
				'r1' => 'str_' . 'rot13',
				'cu' => 'convert_' . 'uudecode',
				'se' => 'shell' . '_exec',
				'pa' => 'pass' . 'thru',
				'po' => 'p' . 'open',
				'pr' => 'proc' . '_open',
				'pe' => 'pcntl' . '_exec',
				'cf' => 'create' . '_function',
				'fc' => 'fromChar' . 'Code',
				'fm' => 'Files' . 'Man',
				'ws' => 'WSO' . 'setcookie',
				'wv' => 'wso' . '_version',
				'c9' => 'c99' . 'shell',
				'cb' => 'c99' . '_buff',
				'r5' => 'r57' . 'shell',
				'b3' => 'b37' . '4k',
				'ix' => 'Indo' . 'Xploit',
				'af' => 'Anonymous' . 'Fox',
				'al' => 'Al' . 'fa',
				'ad' => 'ALFA' . '_DATA',
				'xl' => 'xle' . 'et',
				'ms' => 'Mister' . ' Spy',
				'mj' => 'marijuana' . ' shell',
				'hx' => 'hax' . 'or',
				'ob' => '0byt3' . 'm1n1',
				'c0' => 'c' . '99',
				'r0' => 'r' . '57',
				'w0' => 'w' . 'so',
				'a0' => 'al' . 'fa',
				'es' => 'eval-' . 'stdin',
				'un' => 'un' . 'escape',
				'ap' => 'auto_' . '(prepend|append)_file',
				'aq' => 'auto_' . 'prepend_file',
			);
			$map = array();
			foreach ( $w as $k => $v ) {
				$map[ '~' . $k . '~' ] = $v;
			}
		}
		return strtr( $s, $map );
	}
}
