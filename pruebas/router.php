<?php
// Servidor de prueba: lo que no es un archivo lo atiende WordPress, como con enlaces permanentes.
$p = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$f = $_SERVER['DOCUMENT_ROOT'] . rawurldecode( $p );
if ( is_dir( $f ) && is_file( rtrim( $f, '/' ) . '/index.php' ) && '/' !== $p ) {
	$_SERVER['SCRIPT_NAME'] = rtrim( $p, '/' ) . '/index.php';
	$_SERVER['PHP_SELF']    = $_SERVER['SCRIPT_NAME'];
	chdir( $f );
	require rtrim( $f, '/' ) . '/index.php';
	return true;
}
if ( '/' !== $p && is_file( $f ) ) {
	return false;
}
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['PHP_SELF']        = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . '/index.php';
chdir( $_SERVER['DOCUMENT_ROOT'] );
require $_SERVER['DOCUMENT_ROOT'] . '/index.php';
