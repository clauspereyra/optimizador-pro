<?php
/**
 * Firma una versión de Optimizador Pro (v2.9.1).
 *
 * Uso: php herramientas/firmar.php optimizador-pro "ruta/a/clave-firma-optimizador-pro-NO-COMPARTIR.txt"
 *
 * Escribe optimizador-pro/firma.json (cada archivo con su SHA-256) y optimizador-pro/firma.sig
 * (la firma Ed25519 de firma.json). Hay que correrlo DESPUÉS del último cambio y ANTES de subir la versión:
 * si se toca cualquier archivo después, los sitios rechazan la actualización.
 * La clave privada nunca va al repositorio.
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}
if ( $argc < 3 ) {
	fwrite( STDERR, "Uso: php firmar.php <carpeta-del-plugin> <archivo-de-clave>\n" );
	exit( 1 );
}
$dir = rtrim( str_replace( '\\', '/', $argv[1] ), '/' ) . '/';
$key = (string) file_get_contents( $argv[2] );
if ( ! preg_match( '/Clave privada:\s*([A-Za-z0-9+\/=]{80,})/', $key, $m ) ) {
	fwrite( STDERR, "No se encontró la clave privada en el archivo.\n" );
	exit( 1 );
}
$sk = base64_decode( $m[1], true );
if ( false === $sk || SODIUM_CRYPTO_SIGN_SECRETKEYBYTES !== strlen( $sk ) ) {
	fwrite( STDERR, "La clave privada no es válida.\n" );
	exit( 1 );
}
$main = (string) file_get_contents( $dir . 'optimizador-pro.php' );
preg_match( '/^\s*\*\s*Version:\s*([0-9][0-9a-z.\-]*)/mi', $main, $v );
$files = array();
$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	if ( $f->isDir() ) {
		continue;
	}
	$rel = str_replace( '\\', '/', substr( $f->getPathname(), strlen( $dir ) ) );
	if ( 'firma.json' === $rel || 'firma.sig' === $rel || preg_match( '#(^|/)(\.DS_Store|\.git.*)$#', $rel ) ) {
		continue;
	}
	$files[ $rel ] = hash_file( 'sha256', $f->getPathname() );
}
ksort( $files, SORT_STRING );
$json = json_encode(
	array(
		'plugin'  => 'optimizador-pro',
		'version' => isset( $v[1] ) ? $v[1] : '',
		'files'   => $files,
	),
	JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
) . "\n";
file_put_contents( $dir . 'firma.json', $json );
file_put_contents( $dir . 'firma.sig', base64_encode( sodium_crypto_sign_detached( $json, $sk ) ) . "\n" );
$pk = base64_encode( sodium_crypto_sign_publickey_from_secretkey( $sk ) );
echo 'Firmada la versión ' . ( isset( $v[1] ) ? $v[1] : '?' ) . ': ' . count( $files ) . " archivos.\nClave pública: " . $pk . "\n";
