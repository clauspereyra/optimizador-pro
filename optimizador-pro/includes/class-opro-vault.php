<?php
/**
 * Copias externas: cifrado y transporte (GitHub privado o almacenamiento compatible con S3).
 *
 * Esta clase NO usa WordPress: el restaurador independiente lleva una copia exacta adentro.
 *
 * @package OptimizadorPro
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors, WordPress.Security.EscapeOutput.ExceptionNotEscaped, WordPress.PHP.DiscouragedPHPFunctions -- Tiene que funcionar sin WordPress; los mensajes se escapan al mostrarlos.

if ( ! defined( 'ABSPATH' ) && ! defined( 'OPRO_RESTAURADOR' ) ) {
	exit;
}

/**
 * Formato de cada pieza: "OPROBK1\n", sal (16), y bloques [ nonce 12 | etiqueta 16 | datos ] de hasta 1 MB, AES-256-GCM.
 * Cada bloque está atado a su copia, archivo, pieza y posición: no se pueden mezclar, cortar ni reemplazar sin que se note.
 */
class OPRO_Vault {

	const MAGIC = "OPROBK1\n";
	const FRAME = 1048576;
	const PIECE = 16777216; // 16 MB por pieza: entra en el tiempo y la memoria de un hosting compartido.
	const ROUNDS = 210000;

	/**
	 * Destino.
	 *
	 * @var array
	 */
	private $c;

	/**
	 * Certificados propios (WordPress trae los suyos).
	 *
	 * @var string
	 */
	public $ca = '';

	/**
	 * Constructor.
	 *
	 * @param array $c [ type => github|s3, … ].
	 */
	public function __construct( $c ) {
		$this->c = $c;
	}

	/* ---------------------------------------------------------------- Cifrado */

	/**
	 * Lo que falta en el servidor para usar las copias externas.
	 *
	 * @return string
	 */
	public static function missing() {
		$m = array();
		foreach ( array( 'curl_init' => 'cURL', 'openssl_encrypt' => 'OpenSSL', 'hash_pbkdf2' => 'Hash' ) as $f => $n ) {
			if ( ! function_exists( $f ) ) {
				$m[] = $n;
			}
		}
		if ( ! $m && ! in_array( 'aes-256-gcm', array_map( 'strtolower', openssl_get_cipher_methods() ), true ) ) {
			$m[] = 'AES-256-GCM';
		}
		return implode( ', ', $m );
	}

	/**
	 * Clave de cifrado a partir de la clave de recuperación (lento a propósito: frena los intentos por fuerza bruta).
	 *
	 * @param string $pass Clave de recuperación.
	 * @param string $salt Sal (16 bytes).
	 * @return string 32 bytes.
	 */
	public static function key( $pass, $salt ) {
		return hash_pbkdf2( 'sha256', self::tidy( $pass ), $salt, self::ROUNDS, 32, true );
	}

	/**
	 * Clave tal como se compara: sin espacios ni guiones, en mayúsculas.
	 *
	 * @param string $pass Clave escrita.
	 * @return string
	 */
	public static function tidy( $pass ) {
		return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $pass ) );
	}

	/**
	 * Clave de recuperación nueva: 6 grupos de 5, sin letras que se confunden (unos 148 bits).
	 *
	 * @return string
	 */
	public static function new_pass() {
		$abc = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
		$out = '';
		for ( $i = 0; $i < 30; $i++ ) {
			$out .= ( $i && 0 === $i % 5 ? '-' : '' ) . $abc[ random_int( 0, strlen( $abc ) - 1 ) ];
		}
		return $out;
	}

	/**
	 * Datos atados a cada bloque.
	 *
	 * @param string $name  Archivo.
	 * @param int    $piece Pieza.
	 * @param int    $n     Bloque.
	 * @return string
	 */
	private static function aad( $name, $piece, $n ) {
		return $name . '|' . (int) $piece . '|' . (int) $n;
	}

	/**
	 * Cifra una pieza de un archivo.
	 *
	 * @param string $src   Archivo.
	 * @param int    $piece Pieza (desde 0).
	 * @param string $dest  Destino.
	 * @param string $key   Clave.
	 * @param string $salt  Sal.
	 * @return string SHA-256 de la pieza cifrada.
	 * @throws Exception Si falla.
	 */
	public static function seal( $src, $piece, $dest, $key, $salt ) {
		$in  = fopen( $src, 'rb' );
		$out = fopen( $dest, 'wb' );
		if ( ! $in || ! $out || 0 !== fseek( $in, $piece * self::PIECE ) ) {
			throw new Exception( 'No se pudo leer o escribir una pieza de la copia.' );
		}
		fwrite( $out, self::MAGIC . $salt );
		$left = self::PIECE;
		$n    = 0;
		$name = basename( $src );
		while ( $left > 0 ) {
			$buf = self::read( $in, min( self::FRAME, $left ) );
			if ( '' === $buf ) {
				break;
			}
			$left -= strlen( $buf );
			$iv    = random_bytes( 12 );
			$tag   = '';
			$ct    = openssl_encrypt( $buf, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, self::aad( $name, $piece, $n ), 16 );
			$block = $iv . $tag . $ct;
			if ( false === $ct || fwrite( $out, $block ) !== strlen( $block ) ) {
				throw new Exception( 'No se pudo cifrar la copia (¿disco lleno?).' );
			}
			$n++;
		}
		fclose( $in );
		fclose( $out );
		return hash_file( 'sha256', $dest );
	}

	/**
	 * Descifra una pieza y la agrega al final de un archivo.
	 *
	 * @param string $src   Pieza cifrada.
	 * @param string $name  Nombre original.
	 * @param int    $piece Pieza.
	 * @param string $dest  Archivo que se va armando.
	 * @param string $pass  Clave de recuperación.
	 * @throws Exception Si la clave es incorrecta o la pieza fue alterada.
	 */
	public static function open( $src, $name, $piece, $dest, $pass ) {
		static $keys = array();
		$in          = fopen( $src, 'rb' );
		$head        = $in ? self::read( $in, strlen( self::MAGIC ) + 16 ) : '';
		if ( self::MAGIC !== substr( $head, 0, strlen( self::MAGIC ) ) ) {
			throw new Exception( 'El archivo no es una copia de Optimizador Pro.' );
		}
		$salt = substr( $head, strlen( self::MAGIC ) );
		$k    = md5( $salt . $pass );
		if ( ! isset( $keys[ $k ] ) ) {
			$keys[ $k ] = self::key( $pass, $salt );
		}
		$at  = $piece * self::PIECE;
		$out = fopen( $dest, 'cb' );
		if ( ! $out || ! ftruncate( $out, $at ) || 0 !== fseek( $out, $at ) ) {
			throw new Exception( 'No se pudo escribir en el hosting (permisos o disco lleno).' );
		}
		for ( $n = 0; ; $n++ ) {
			$b = self::read( $in, self::FRAME + 28 );
			if ( '' === $b ) {
				break;
			}
			$pt = strlen( $b ) > 28 ? openssl_decrypt( substr( $b, 28 ), 'aes-256-gcm', $keys[ $k ], OPENSSL_RAW_DATA, substr( $b, 0, 12 ), substr( $b, 12, 16 ), self::aad( $name, $piece, $n ) ) : false;
			if ( false === $pt ) {
				throw new Exception( 'No se pudo abrir la copia: la clave de recuperación no es la correcta o el archivo fue alterado.' );
			}
			if ( fwrite( $out, $pt ) !== strlen( $pt ) ) {
				throw new Exception( 'Se llenó el disco del hosting.' );
			}
		}
		fclose( $in );
		fclose( $out );
	}

	/**
	 * Lee justo N bytes (o lo que quede).
	 *
	 * @param resource $h Archivo.
	 * @param int      $n Bytes.
	 * @return string
	 */
	private static function read( $h, $n ) {
		$b = '';
		while ( strlen( $b ) < $n && ! feof( $h ) ) {
			$x = fread( $h, $n - strlen( $b ) );
			if ( false === $x || '' === $x ) {
				break;
			}
			$b .= $x;
		}
		return $b;
	}

	/**
	 * Índice de la copia, firmado con la clave de recuperación.
	 *
	 * @param array  $m    Datos.
	 * @param string $key  Clave.
	 * @param string $salt Sal.
	 * @return string JSON.
	 */
	public static function manifest( $m, $key, $salt ) {
		$body = json_encode( $m, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return json_encode(
			array(
				'opro' => 1,
				'salt' => bin2hex( $salt ),
				'mac'  => hash_hmac( 'sha256', $body, $key ),
				'body' => $body,
			)
		);
	}

	/**
	 * Lee y verifica un índice.
	 *
	 * @param string $json Texto.
	 * @param string $pass Clave de recuperación.
	 * @return array
	 * @throws Exception Si no coincide.
	 */
	public static function read_manifest( $json, $pass ) {
		$j = json_decode( (string) $json, true );
		if ( ! is_array( $j ) || empty( $j['body'] ) || ! is_string( $j['body'] ) || ! preg_match( '/^[0-9a-f]{32}$/', (string) ( $j['salt'] ?? '' ) ) ) {
			throw new Exception( 'El índice de la copia está dañado.' );
		}
		if ( ! hash_equals( hash_hmac( 'sha256', $j['body'], self::key( $pass, hex2bin( $j['salt'] ) ) ), (string) ( $j['mac'] ?? '' ) ) ) {
			throw new Exception( 'La clave de recuperación no es la de esta copia (o la copia fue alterada).' );
		}
		return json_decode( $j['body'], true );
	}

	/* ---------------------------------------------------------------- Destinos */

	/**
	 * Prueba la conexión.
	 *
	 * @throws Exception Con el motivo.
	 */
	public function test() {
		if ( 'github' === $this->c['type'] ) {
			$r = $this->gh( 'GET', '' );
			if ( 200 !== $r['code'] ) {
				throw new Exception( 401 === $r['code'] ? 'GitHub no reconoce ese token (vencido o mal copiado).' : 'GitHub no encuentra el repositorio, o el token no tiene permiso para verlo.' );
			}
			$j = json_decode( $r['body'], true );
			if ( empty( $j['private'] ) ) {
				throw new Exception( 'Ese repositorio es PÚBLICO. Las copias solo se guardan en repositorios privados: cambialo en GitHub y volvé a probar.' );
			}
			if ( empty( $j['permissions']['push'] ) ) {
				throw new Exception( 'El token solo puede leer. En GitHub dale permiso "Contents: Read and write".' );
			}
			return;
		}
		$n = $this->c['prefix'] . 'prueba-' . bin2hex( random_bytes( 4 ) ) . '.txt';
		$r = $this->s3( 'PUT', $n, array(), 'ok' );
		if ( 200 !== $r['code'] ) {
			throw new Exception( 'El almacenamiento rechazó la prueba: ' . self::s3_error( $r ) );
		}
		$g = $this->s3( 'GET', $n );
		$this->s3( 'DELETE', $n );
		if ( 'ok' !== $g['body'] ) {
			throw new Exception( 'Se pudo escribir pero no leer: la clave necesita permiso de lectura para poder restaurar.' );
		}
	}

	/**
	 * Escribe o reemplaza un archivo de texto en el repositorio (instrucciones y restaurador).
	 *
	 * @param string $path Ruta.
	 * @param string $txt  Contenido.
	 * @throws Exception Si falla.
	 */
	public function put_text( $path, $txt ) {
		if ( 'github' !== $this->c['type'] ) {
			$r = $this->s3( 'PUT', $this->c['prefix'] . $path, array(), $txt );
			if ( 200 !== $r['code'] ) {
				throw new Exception( self::s3_error( $r ) );
			}
			return;
		}
		$o = $this->gh( 'GET', '/contents/' . $path );
		$j = 200 === $o['code'] ? json_decode( $o['body'], true ) : array();
		if ( ! empty( $j['sha'] ) && sha1( 'blob ' . strlen( $txt ) . "\0" . $txt ) === $j['sha'] ) {
			return; // Igual.
		}
		$in = array(
			'message' => 'Optimizador Pro: ' . $path,
			'content' => base64_encode( $txt ),
		);
		if ( ! empty( $j['sha'] ) ) {
			$in['sha'] = $j['sha'];
		}
		$r = $this->gh( 'PUT', '/contents/' . $path, $in );
		if ( ! in_array( $r['code'], array( 200, 201 ), true ) ) {
			throw new Exception( 'GitHub no aceptó el archivo ' . $path . ' (' . $r['code'] . ').' );
		}
	}

	/**
	 * Abre una copia nueva.
	 *
	 * @param string $id Copia.
	 * @return string Referencia para subir las piezas.
	 * @throws Exception Si falla.
	 */
	public function begin( $id ) {
		if ( 'github' !== $this->c['type'] ) {
			return $id;
		}
		$r = $this->gh(
			'POST',
			'/releases',
			array(
				'tag_name' => $this->c['prefix_tag'] . $id,
				'name'     => $this->c['prefix_tag'] . $id,
				'body'     => 'Copia en curso.',
				'draft'    => true,
			)
		);
		$j = json_decode( $r['body'], true );
		if ( 201 !== $r['code'] || empty( $j['id'] ) ) {
			throw new Exception( 'GitHub no dejó crear la copia (' . $r['code'] . ').' );
		}
		return (string) $j['id'];
	}

	/**
	 * Sube un archivo.
	 *
	 * @param string $ref  Referencia.
	 * @param string $name Nombre.
	 * @param string $file Ruta local.
	 * @throws Exception Si falla.
	 */
	public function upload( $ref, $name, $file ) {
		if ( 'github' !== $this->c['type'] ) {
			$r = $this->s3( 'PUT', $this->c['prefix'] . $ref . '/' . $name, array(), null, $file );
			if ( 200 !== $r['code'] ) {
				throw new Exception( self::s3_error( $r ) );
			}
			return;
		}
		$url = $this->c['uploads'] . '/repos/' . $this->c['repo'] . '/releases/' . $ref . '/assets?name=' . rawurlencode( $name );
		$h   = array_merge( $this->gh_headers(), array( 'Content-Type: application/octet-stream' ) );
		$r   = $this->http( 'POST', $url, $h, null, $file );
		if ( 422 === $r['code'] ) { // Quedó de un intento cortado: se borra y se vuelve a subir.
			foreach ( $this->assets( $ref ) as $n => $a ) {
				if ( $n === $name ) {
					$this->gh( 'DELETE', '/releases/assets/' . $a['id'] );
				}
			}
			$r = $this->http( 'POST', $url, $h, null, $file );
		}
		if ( 201 !== $r['code'] ) {
			throw new Exception( 'GitHub no aceptó una parte de la copia (' . $r['code'] . ').' );
		}
	}

	/**
	 * Cierra la copia: recién acá figura como completa.
	 *
	 * @param string $ref  Referencia.
	 * @param string $text Descripción.
	 * @throws Exception Si falla.
	 */
	public function commit( $ref, $text ) {
		if ( 'github' !== $this->c['type'] ) {
			return;
		}
		$r = $this->gh(
			'PATCH',
			'/releases/' . $ref,
			array(
				'draft' => false,
				'body'  => $text,
			)
		);
		if ( 200 !== $r['code'] ) {
			throw new Exception( 'GitHub no dejó cerrar la copia (' . $r['code'] . ').' );
		}
	}

	/**
	 * Copias completas en el destino, la más nueva primero.
	 *
	 * @return array[] [ id, ref ]
	 * @throws Exception Si falla.
	 */
	public function backups() {
		$out = array();
		if ( 'github' === $this->c['type'] ) {
			$tag = $this->c['prefix_tag'];
			for ( $p = 1; $p < 11; $p++ ) {
				$r = $this->gh( 'GET', '/releases?per_page=100&page=' . $p );
				$j = json_decode( $r['body'], true );
				if ( 200 !== $r['code'] || ! is_array( $j ) ) {
					throw new Exception( 'GitHub no devolvió la lista de copias (' . $r['code'] . ').' );
				}
				foreach ( $j as $x ) {
					if ( empty( $x['draft'] ) && 0 === strpos( $x['tag_name'], $tag ) ) {
						$out[ substr( $x['tag_name'], strlen( $tag ) ) ] = (string) $x['id'];
					}
				}
				if ( count( $j ) < 100 ) {
					break;
				}
			}
		} else {
			foreach ( $this->s3_list( $this->c['prefix'] ) as $k ) {
				$rel = substr( $k, strlen( $this->c['prefix'] ) );
				if ( preg_match( '#^([^/]+)/indice\.json$#', $rel, $m ) ) { // El índice se sube al final: sin índice, no está completa.
					$out[ $m[1] ] = $m[1];
				}
			}
		}
		krsort( $out, SORT_STRING );
		$l = array();
		foreach ( $out as $id => $ref ) {
			if ( preg_match( '/^\d{8}-\d{6}-(db|full)-[a-z0-9]+$/', $id ) ) {
				$l[] = array(
					'id'  => $id,
					'ref' => $ref,
				);
			}
		}
		return $l;
	}

	/**
	 * Descarga un archivo de una copia.
	 *
	 * @param string $ref  Referencia.
	 * @param string $name Nombre.
	 * @param string $dest Destino.
	 * @throws Exception Si falla.
	 */
	public function download( $ref, $name, $dest ) {
		if ( 'github' === $this->c['type'] ) {
			static $cache = array();
			if ( ! isset( $cache[ $ref ] ) ) {
				$cache[ $ref ] = $this->assets( $ref );
			}
			if ( empty( $cache[ $ref ][ $name ] ) ) {
				throw new Exception( 'Falta una parte de la copia: ' . $name );
			}
			$h = $this->gh_headers( 'application/octet-stream' );
			$r = $this->http( 'GET', $this->c['api'] . '/repos/' . $this->c['repo'] . '/releases/assets/' . $cache[ $ref ][ $name ]['id'], $h, null, '', $dest );
			if ( in_array( $r['code'], array( 301, 302, 307 ), true ) && ! empty( $r['headers']['location'] ) ) {
				$r = $this->http( 'GET', $r['headers']['location'], array(), null, '', $dest ); // Sin el token: es otro servidor.
			}
		} else {
			$r = $this->s3( 'GET', $this->c['prefix'] . $ref . '/' . $name, array(), null, '', $dest );
		}
		if ( 200 !== $r['code'] ) {
			throw new Exception( 'No se pudo bajar ' . $name . ' (' . $r['code'] . ').' );
		}
	}

	/**
	 * Borra una copia vieja.
	 *
	 * @param string $id  Copia.
	 * @param string $ref Referencia.
	 * @return bool
	 */
	public function delete( $id, $ref ) {
		if ( 'github' === $this->c['type'] ) {
			$r = $this->gh( 'DELETE', '/releases/' . $ref );
			$this->gh( 'DELETE', '/git/refs/tags/' . $this->c['prefix_tag'] . $id );
			return 204 === $r['code'];
		}
		$ok = true;
		foreach ( $this->s3_list( $this->c['prefix'] . $ref . '/' ) as $k ) {
			$r  = $this->s3( 'DELETE', $k );
			$ok = $ok && in_array( $r['code'], array( 200, 204 ), true );
		}
		return $ok;
	}

	/* ---------------------------------------------------------------- GitHub */

	/**
	 * Encabezados.
	 *
	 * @param string $accept Formato.
	 * @return string[]
	 */
	private function gh_headers( $accept = 'application/vnd.github+json' ) {
		return array( 'Authorization: Bearer ' . $this->c['token'], 'Accept: ' . $accept, 'X-GitHub-Api-Version: 2022-11-28' );
	}

	/**
	 * Pedido a la API.
	 *
	 * @param string     $m    Método.
	 * @param string     $path Ruta dentro del repositorio.
	 * @param array|null $in   Datos.
	 * @return array
	 */
	private function gh( $m, $path, $in = null ) {
		return $this->http( $m, $this->c['api'] . '/repos/' . $this->c['repo'] . $path, array_merge( $this->gh_headers(), array( 'Content-Type: application/json' ) ), null === $in ? null : json_encode( $in ) );
	}

	/**
	 * Archivos de una Release.
	 *
	 * @param string $ref Id.
	 * @return array nombre => [ id, size ]
	 */
	private function assets( $ref ) {
		$out = array();
		for ( $p = 1; $p < 12; $p++ ) {
			$r = $this->gh( 'GET', '/releases/' . $ref . '/assets?per_page=100&page=' . $p );
			$j = json_decode( $r['body'], true );
			if ( 200 !== $r['code'] || ! is_array( $j ) ) {
				break;
			}
			foreach ( $j as $a ) {
				$out[ $a['name'] ] = $a;
			}
			if ( count( $j ) < 100 ) {
				break;
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------- S3 */

	/**
	 * Lista de claves con un prefijo.
	 *
	 * @param string $prefix Prefijo.
	 * @return string[]
	 * @throws Exception Si falla.
	 */
	private function s3_list( $prefix ) {
		$out  = array();
		$next = '';
		do {
			$q = array(
				'list-type' => '2',
				'prefix'    => $prefix,
			);
			if ( '' !== $next ) {
				$q['continuation-token'] = $next;
			}
			$r = $this->s3( 'GET', '', $q );
			if ( 200 !== $r['code'] ) {
				throw new Exception( self::s3_error( $r ) );
			}
			preg_match_all( '#<Key>([^<]*)</Key>#', $r['body'], $m );
			foreach ( $m[1] as $k ) {
				$out[] = html_entity_decode( $k, ENT_QUOTES | ENT_XML1, 'UTF-8' );
			}
			$next = preg_match( '#<NextContinuationToken>([^<]*)<#', $r['body'], $n ) ? html_entity_decode( $n[1], ENT_QUOTES | ENT_XML1, 'UTF-8' ) : '';
		} while ( '' !== $next );
		return $out;
	}

	/**
	 * Pedido firmado (AWS Signature V4, dirección con el bucket en la ruta).
	 *
	 * @param string      $m    Método.
	 * @param string      $key  Objeto.
	 * @param array       $q    Parámetros.
	 * @param string|null $body Texto.
	 * @param string      $file Archivo a subir.
	 * @param string      $dest Archivo a guardar.
	 * @return array
	 */
	private function s3( $m, $key, $q = array(), $body = null, $file = '', $dest = '' ) {
		$u    = parse_url( rtrim( $this->c['endpoint'], '/' ) );
		$host = $u['host'] . ( isset( $u['port'] ) ? ':' . $u['port'] : '' );
		$path = '/' . rawurlencode( $this->c['bucket'] ) . ( '' === $key ? '' : '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $key ) ) ) );
		ksort( $q );
		$qs = array();
		foreach ( $q as $k => $v ) {
			$qs[] = rawurlencode( $k ) . '=' . rawurlencode( $v );
		}
		$qs   = implode( '&', $qs );
		$hash = '' !== $file ? hash_file( 'sha256', $file ) : hash( 'sha256', (string) $body );
		$t    = gmdate( 'Ymd\THis\Z' );
		$d    = substr( $t, 0, 8 );
		$can  = "$m\n$path\n$qs\nhost:$host\nx-amz-content-sha256:$hash\nx-amz-date:$t\n\nhost;x-amz-content-sha256;x-amz-date\n$hash";
		$sc   = $d . '/' . $this->c['region'] . '/s3/aws4_request';
		$k    = 'AWS4' . $this->c['secret'];
		foreach ( array( $d, $this->c['region'], 's3', 'aws4_request' ) as $x ) {
			$k = hash_hmac( 'sha256', $x, $k, true );
		}
		$sig = hash_hmac( 'sha256', "AWS4-HMAC-SHA256\n$t\n$sc\n" . hash( 'sha256', $can ), $k );
		$h   = array(
			'x-amz-content-sha256: ' . $hash,
			'x-amz-date: ' . $t,
			'Authorization: AWS4-HMAC-SHA256 Credential=' . $this->c['key'] . '/' . $sc . ', SignedHeaders=host;x-amz-content-sha256;x-amz-date, Signature=' . $sig,
			'Content-Type: application/octet-stream',
		);
		return $this->http( $m, $u['scheme'] . '://' . $host . $path . ( '' !== $qs ? '?' . $qs : '' ), $h, $body, $file, $dest );
	}

	/**
	 * Error de S3 en castellano.
	 *
	 * @param array $r Respuesta.
	 * @return string
	 */
	private static function s3_error( $r ) {
		$c = preg_match( '#<Code>([A-Za-z0-9]+)</Code>#', (string) $r['body'], $m ) ? $m[1] : (string) $r['code'];
		$t = array(
			'NoSuchBucket'          => 'no existe ese bucket',
			'AccessDenied'          => 'la clave no tiene permiso sobre ese bucket',
			'InvalidAccessKeyId'    => 'el identificador de la clave no existe',
			'SignatureDoesNotMatch' => 'la clave secreta o la región no son correctas',
			'RequestTimeTooSkewed'  => 'la hora del servidor está mal',
		);
		return isset( $t[ $c ] ) ? $t[ $c ] : 'error ' . $c;
	}

	/* ---------------------------------------------------------------- HTTP */

	/**
	 * Pedido HTTP. No sigue redirecciones (para no mandar el token a otro servidor).
	 *
	 * @param string      $m    Método.
	 * @param string      $url  Dirección.
	 * @param string[]    $h    Encabezados.
	 * @param string|null $body Texto.
	 * @param string      $file Archivo a subir.
	 * @param string      $dest Archivo a guardar.
	 * @return array [ code, body, headers ]
	 * @throws Exception Si no hay conexión.
	 */
	public function http( $m, $url, $h = array(), $body = null, $file = '', $dest = '' ) {
		$heads = array();
		$ch    = curl_init( $url );
		$opt   = array(
			CURLOPT_CUSTOMREQUEST  => $m,
			CURLOPT_USERAGENT      => 'Optimizador-Pro-Copias',
			CURLOPT_CONNECTTIMEOUT => 15,
			CURLOPT_TIMEOUT        => 110,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_HEADERFUNCTION => function ( $c, $l ) use ( &$heads ) {
				$p = explode( ':', $l, 2 );
				if ( 2 === count( $p ) ) {
					$heads[ strtolower( trim( $p[0] ) ) ] = trim( $p[1] );
				}
				return strlen( $l );
			},
		);
		if ( '' !== $this->ca && is_file( $this->ca ) ) {
			$opt[ CURLOPT_CAINFO ] = $this->ca;
		}
		$in  = null;
		$out = null;
		if ( '' !== $file ) {
			$in                         = fopen( $file, 'rb' );
			$opt[ CURLOPT_UPLOAD ]      = true;
			$opt[ CURLOPT_INFILE ]      = $in;
			$opt[ CURLOPT_INFILESIZE ]  = filesize( $file );
			$h[]                        = 'Expect:';
		} elseif ( null !== $body ) {
			$opt[ CURLOPT_POSTFIELDS ] = $body;
		}
		if ( '' !== $dest ) {
			$out                   = fopen( $dest, 'wb' );
			$opt[ CURLOPT_FILE ]   = $out;
		} else {
			$opt[ CURLOPT_RETURNTRANSFER ] = true;
		}
		$opt[ CURLOPT_HTTPHEADER ] = $h;
		curl_setopt_array( $ch, $opt );
		$b    = curl_exec( $ch );
		$err  = curl_error( $ch );
		$code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
		unset( $ch );
		foreach ( array( $in, $out ) as $x ) {
			if ( $x ) {
				fclose( $x );
			}
		}
		if ( false === $b ) {
			throw new Exception( 'No hubo conexión con el servicio de copias: ' . $err );
		}
		return array(
			'code'    => $code,
			'body'    => is_string( $b ) ? $b : '',
			'headers' => $heads,
		);
	}
}
