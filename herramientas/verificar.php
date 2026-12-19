<?php
/**
 * Verifica que optimizador-pro/ esté firmado y que nada haya cambiado después de firmar (v2.9.1).
 * Lo corre GitHub antes de publicar una versión: si falla, no se publica.
 *
 * Uso: php herramientas/verificar.php optimizador-pro
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}
$dir  = rtrim( str_replace( '\\', '/', isset( $argv[1] ) ? $argv[1] : 'optimizador-pro' ), '/' ) . '/';
$fail = function ( $m ) {
	fwrite( STDERR, "::error::Firma: $m\n" );
	exit( 1 );
};
if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
	$fail( 'PHP sin sodium' );
}
$upd = (string) file_get_contents( $dir . 'includes/class-opro-updater.php' );
if ( ! preg_match( "/const PUBKEY = '([A-Za-z0-9+\/=]+)'/", $upd, $m ) ) {
	$fail( 'no se encontró la clave pública en class-opro-updater.php' );
}
$pk   = base64_decode( $m[1], true );
$json = is_file( $dir . 'firma.json' ) ? (string) file_get_contents( $dir . 'firma.json' ) : '';
$sig  = is_file( $dir . 'firma.sig' ) ? base64_decode( trim( (string) file_get_contents( $dir . 'firma.sig' ) ), true ) : false;
if ( '' === $json || false === $sig ) {
	$fail( 'falta firma.json o firma.sig: corré herramientas/firmar.php antes de publicar' );
}
if ( ! sodium_crypto_sign_verify_detached( $sig, $json, $pk ) ) {
	$fail( 'la firma no corresponde a la clave pública del plugin' );
}
$d = json_decode( $json, true );
preg_match( '/^\s*\*\s*Version:\s*([0-9][0-9a-z.\-]*)/mi', (string) file_get_contents( $dir . 'optimizador-pro.php' ), $v );
if ( empty( $d['version'] ) || ! isset( $v[1] ) || $d['version'] !== $v[1] ) {
	$fail( 'la versión firmada no coincide con la del plugin' );
}
$seen = array();
$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	if ( $f->isDir() ) {
		continue;
	}
	$rel = str_replace( '\\', '/', substr( $f->getPathname(), strlen( $dir ) ) );
	if ( 'firma.json' === $rel || 'firma.sig' === $rel ) {
		continue;
	}
	if ( ! isset( $d['files'][ $rel ] ) ) {
		$fail( "archivo sin firmar: $rel (volvé a firmar)" );
	}
	if ( hash_file( 'sha256', $f->getPathname() ) !== $d['files'][ $rel ] ) {
		$fail( "archivo cambiado después de firmar: $rel (volvé a firmar)" );
	}
	$seen[ $rel ] = 1;
}
foreach ( array_keys( $d['files'] ) as $rel ) {
	if ( ! isset( $seen[ $rel ] ) ) {
		$fail( "falta el archivo $rel" );
	}
}
echo 'Firma correcta: versión ' . $d['version'] . ', ' . count( $seen ) . " archivos.\n";
