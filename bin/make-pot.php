<?php
/**
 * Generate languages/advercio-editorial-tools.pot from PHP sources.
 *
 * Dependency-free alternative to `wp i18n make-pot` (which you may use
 * instead). Extracts the WordPress gettext functions for this plugin's text
 * domain using PHP's tokenizer.
 *
 *     php bin/make-pot.php
 *
 * @package Advercio\EditorialTools
 */

// phpcs:ignoreFile -- Development tool, not shipped.

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

const AET_DOMAIN = 'advercio-editorial-tools';

$root = dirname( __DIR__ );

// Function => positions of [singular, plural, context] arguments (null = absent).
$functions = array(
	'__'         => array( 0, null, null ),
	'_e'         => array( 0, null, null ),
	'esc_html__' => array( 0, null, null ),
	'esc_html_e' => array( 0, null, null ),
	'esc_attr__' => array( 0, null, null ),
	'esc_attr_e' => array( 0, null, null ),
	'_x'         => array( 0, null, 1 ),
	'_ex'        => array( 0, null, 1 ),
	'esc_html_x' => array( 0, null, 1 ),
	'esc_attr_x' => array( 0, null, 1 ),
	'_n'         => array( 0, 1, null ),
	'_nx'        => array( 0, 1, 3 ),
	'_n_noop'    => array( 0, 1, null ),
	'_nx_noop'   => array( 0, 1, 2 ),
);

$files = array();
$iter  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $iter as $file ) {
	$path = $file->getPathname();
	$rel  = ltrim( substr( $path, strlen( $root ) ), '/' );
	if ( ! str_ends_with( $rel, '.php' ) || preg_match( '#^(vendor|tests|bin|build|dist|node_modules)/#', $rel ) ) {
		continue;
	}
	$files[] = $rel;
}
sort( $files );

$entries = array();
$header  = array();

foreach ( $files as $rel ) {
	$tokens = token_get_all( (string) file_get_contents( $root . '/' . $rel ) );
	$count  = count( $tokens );

	for ( $i = 0; $i < $count; $i++ ) {
		$tok = $tokens[ $i ];

		// Plugin header fields are translatable too.
		if ( 'advercio-editorial-tools.php' === $rel && is_array( $tok ) && T_COMMENT === $tok[0] || ( is_array( $tok ) && T_DOC_COMMENT === $tok[0] && 'advercio-editorial-tools.php' === $rel && ! $header ) ) {
			foreach ( array( 'Plugin Name', 'Description', 'Author' ) as $field ) {
				if ( preg_match( '/^\s*\*?\s*' . preg_quote( $field, '/' ) . ':\s*(.+)$/m', $tok[1], $m ) ) {
					$header[ $field ] = trim( $m[1] );
				}
			}
		}

		if ( ! is_array( $tok ) || T_STRING !== $tok[0] || ! isset( $functions[ $tok[1] ] ) ) {
			continue;
		}
		// Skip method calls / definitions.
		$prev = $i - 1;
		while ( $prev >= 0 && is_array( $tokens[ $prev ] ) && T_WHITESPACE === $tokens[ $prev ][0] ) {
			--$prev;
		}
		if ( $prev >= 0 && is_array( $tokens[ $prev ] ) && in_array( $tokens[ $prev ][0], array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION ), true ) ) {
			continue;
		}

		$line = $tok[2];
		$j    = $i + 1;
		while ( $j < $count && is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
			++$j;
		}
		if ( '(' !== $tokens[ $j ] ) {
			continue;
		}

		// Collect top-level arguments; record a value only for plain string literals.
		$args  = array();
		$depth = 0;
		$cur   = array();
		for ( ++$j; $j < $count; $j++ ) {
			$t = $tokens[ $j ];
			if ( in_array( $t, array( '(', '[', '{' ), true ) ) {
				++$depth;
			} elseif ( in_array( $t, array( ')', ']', '}' ), true ) ) {
				if ( 0 === $depth ) {
					$args[] = $cur;
					break;
				}
				--$depth;
			} elseif ( ',' === $t && 0 === $depth ) {
				$args[] = $cur;
				$cur    = array();
				continue;
			}
			if ( ! ( is_array( $t ) && in_array( $t[0], array( T_WHITESPACE, T_COMMENT ), true ) ) ) {
				$cur[] = $t;
			}
		}

		$literal = static function ( $arg ) {
			if ( ! is_array( $arg ) || 1 !== count( $arg ) || ! is_array( $arg[0] ) || T_CONSTANT_ENCAPSED_STRING !== $arg[0][0] ) {
				return null;
			}
			$raw = $arg[0][1];
			return "'" === $raw[0] ? str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), substr( $raw, 1, -1 ) ) : stripcslashes( substr( $raw, 1, -1 ) );
		};

		[ $s, $p, $c ] = $functions[ $tok[1] ];
		$domain_pos    = max( array_filter( array( $s, $p, $c ), static fn( $v ) => null !== $v ) ) + 1;
		if ( AET_DOMAIN !== $literal( $args[ $domain_pos ] ?? null ) ) {
			continue;
		}
		$singular = $literal( $args[ $s ] ?? null );
		if ( null === $singular || '' === $singular ) {
			continue;
		}
		$plural  = null !== $p ? $literal( $args[ $p ] ?? null ) : null;
		$context = null !== $c ? $literal( $args[ $c ] ?? null ) : null;

		// Translator comment on a preceding line.
		$comment = '';
		for ( $k = $i - 1; $k >= max( 0, $i - 12 ); $k-- ) {
			if ( is_array( $tokens[ $k ] ) && in_array( $tokens[ $k ][0], array( T_COMMENT, T_DOC_COMMENT ), true ) && preg_match( '/translators:\s*(.+?)\s*(\*\/)?$/is', $tokens[ $k ][1], $m ) ) {
				$comment = trim( preg_replace( '/\s+/', ' ', $m[1] ) );
				break;
			}
		}

		$key = ( $context ?? '' ) . "\x04" . $singular;
		if ( ! isset( $entries[ $key ] ) ) {
			$entries[ $key ] = array(
				'singular' => $singular,
				'plural'   => $plural,
				'context'  => $context,
				'refs'     => array(),
				'comments' => array(),
			);
		}
		$entries[ $key ]['refs'][] = $rel . ':' . $line;
		if ( '' !== $comment ) {
			$entries[ $key ]['comments'][ $comment ] = true;
		}
	}
}

$esc = static fn( string $s ): string => '"' . str_replace( array( '\\', '"', "\n", "\t" ), array( '\\\\', '\\"', '\\n', '\\t' ), $s ) . '"';

$out  = "# Copyright (C) " . gmdate( 'Y' ) . " Advercio\n";
$out .= "# This file is distributed under the GPL-2.0-or-later.\n";
$out .= "msgid \"\"\nmsgstr \"\"\n";
$out .= "\"Project-Id-Version: Advercio Editorial Tools\\n\"\n";
$out .= "\"MIME-Version: 1.0\\n\"\n";
$out .= "\"Content-Type: text/plain; charset=UTF-8\\n\"\n";
$out .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";
$out .= "\"Language-Team: LANGUAGE <LL@li.org>\\n\"\n";
$out .= "\"X-Domain: " . AET_DOMAIN . "\\n\"\n\n";

foreach ( $header as $field => $value ) {
	$key = "\x04" . $value;
	if ( ! isset( $entries[ $key ] ) ) {
		$out .= "#. {$field} of the plugin\n#: advercio-editorial-tools.php\nmsgid " . $esc( $value ) . "\nmsgstr \"\"\n\n";
	}
}

foreach ( $entries as $e ) {
	foreach ( array_keys( $e['comments'] ) as $comment ) {
		$out .= "#. translators: {$comment}\n";
	}
	$out .= '#: ' . implode( ' ', array_slice( $e['refs'], 0, 8 ) ) . "\n";
	if ( preg_match( '/%(\d+\$)?[sdf]/', $e['singular'] ) ) {
		$out .= "#, php-format\n";
	}
	if ( null !== $e['context'] ) {
		$out .= 'msgctxt ' . $esc( $e['context'] ) . "\n";
	}
	$out .= 'msgid ' . $esc( $e['singular'] ) . "\n";
	if ( null !== $e['plural'] ) {
		$out .= 'msgid_plural ' . $esc( $e['plural'] ) . "\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n\n";
	} else {
		$out .= "msgstr \"\"\n\n";
	}
}

if ( ! is_dir( $root . '/languages' ) ) {
	mkdir( $root . '/languages' );
}
file_put_contents( $root . '/languages/' . AET_DOMAIN . '.pot', $out );
fwrite( STDOUT, count( $entries ) . ' strings from ' . count( $files ) . " files written to languages/" . AET_DOMAIN . ".pot\n" );
