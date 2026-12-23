<?php
/**
 * Photos forget where they were taken.
 *
 * A phone writes the place into every photo, often to a few metres: someone's
 * home. The site would hand it to anyone who saved the picture. It's taken out
 * before WordPress has the file. What's kept is which way up the photo goes and
 * when it was taken; the picture itself isn't touched or made again.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Take the place out of the photo in this file. A file that can't be followed is left as it is. */
function fmem_forget_place( $path ) {
	$was = @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( ! is_string( $was ) ) {
		return;
	}
	if ( "\xFF\xD8" === substr( $was, 0, 2 ) ) {
		$now = fmem_forget_in_jpeg( $was );
	} elseif ( "\x89PNG\r\n\x1A\n" === substr( $was, 0, 8 ) ) {
		$now = fmem_forget_in_png( $was );
	} elseif ( 'RIFF' === substr( $was, 0, 4 ) && 'WEBP' === substr( $was, 8, 4 ) ) {
		$now = fmem_forget_in_webp( $was );
	} else {
		return;
	}
	if ( null !== $now && $now !== $was ) {
		file_put_contents( $path, $now ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}

function fmem_forget_in_jpeg( $was ) {
	$now  = substr( $was, 0, 2 );
	$size = strlen( $was );
	$at   = 2;
	while ( $at + 4 <= $size ) {
		if ( "\xFF" !== $was[ $at ] ) {
			return null;
		}
		$marker = ord( $was[ $at + 1 ] );
		if ( 0xFF === $marker ) { // Padding.
			++$at;
			continue;
		}
		if ( 0xD9 === $marker ) {
			return $now . "\xFF\xD9";
		}
		$length = unpack( 'n', $was, $at + 2 )[1];
		if ( $length < 2 || $at + 2 + $length > $size ) {
			return null;
		}
		$data = substr( $was, $at + 4, $length - 2 );
		if ( 0xE1 === $marker ) { // Exif or XMP: only the Exif's few harmless lines are kept.
			$exif = "Exif\0\0" === substr( $data, 0, 6 ) ? fmem_harmless_exif( substr( $data, 6 ) ) : '';
			$data = '' === $exif ? null : "Exif\0\0" . $exif;
		} elseif ( 0xED === $marker || ( 0xE2 === $marker && "MPF\0" === substr( $data, 0, 4 ) ) ) {
			$data = null; // Captions and places typed in, and the list of pictures that follow this one.
		}
		if ( null !== $data ) {
			$now .= "\xFF" . chr( $marker ) . pack( 'n', strlen( $data ) + 2 ) . $data;
		}
		$at += 2 + $length;
		if ( 0xDA === $marker ) { // The picture itself, up to the next marker that isn't part of it.
			$end = $at;
			do {
				$end = strpos( $was, "\xFF", $end );
				if ( false === $end || $end + 1 >= $size ) {
					return null;
				}
				$next = ord( $was[ $end + 1 ] );
				$part = 0 === $next || ( $next >= 0xD0 && $next <= 0xD7 );
				$end += $part ? 2 : 0;
			} while ( $part );
			$now .= substr( $was, $at, $end - $at );
			$at   = $end;
		}
	}
	// "\xFF\xD9" are the last two bytes of most photos.
	return "\xFF\xD9" === substr( $was, $at, 2 ) ? $now . "\xFF\xD9" : null;
}

function fmem_forget_in_png( $was ) {
	$now  = substr( $was, 0, 8 );
	$size = strlen( $was );
	$at   = 8;
	while ( $at + 12 <= $size ) {
		$length = unpack( 'N', $was, $at )[1];
		$type   = substr( $was, $at + 4, 4 );
		if ( $at + 12 + $length > $size ) {
			return null;
		}
		if ( ! in_array( $type, array( 'eXIf', 'iTXt', 'tEXt', 'zTXt' ), true ) ) {
			$now .= substr( $was, $at, 12 + $length );
		}
		$at += 12 + $length;
		if ( 'IEND' === $type ) {
			return $now;
		}
	}
	return null;
}

function fmem_forget_in_webp( $was ) {
	$parts = '';
	$size  = min( strlen( $was ), 8 + unpack( 'V', $was, 4 )[1] );
	$exif  = '';
	$flags = null;
	$at    = 12;
	while ( $at + 8 <= $size ) {
		$type   = substr( $was, $at, 4 );
		$length = unpack( 'V', $was, $at + 4 )[1];
		if ( $at + 8 + $length > $size ) {
			return null;
		}
		$whole = 8 + $length + $length % 2;
		if ( 'EXIF' === $type ) {
			$data = substr( $was, $at + 8, $length );
			$exif = fmem_harmless_exif( "Exif\0\0" === substr( $data, 0, 6 ) ? substr( $data, 6 ) : $data );
		} elseif ( 'XMP ' !== $type ) {
			if ( 'VP8X' === $type && $length > 0 ) {
				$flags = strlen( $parts ) + 8;
			}
			$parts .= substr( $was, $at, $whole );
		}
		$at += $whole;
	}
	if ( null !== $flags ) { // Bit 3 says there's Exif, bit 2 XMP.
		$parts[ $flags ] = chr( ( ord( $parts[ $flags ] ) & ~0x0C ) | ( '' !== $exif ? 0x08 : 0 ) );
	}
	if ( '' !== $exif ) {
		$parts .= 'EXIF' . pack( 'V', strlen( $exif ) ) . $exif . ( strlen( $exif ) % 2 ? "\0" : '' );
	}
	return 'RIFF' . pack( 'V', strlen( $parts ) + 4 ) . 'WEBP' . $parts;
}

/**
 * A new, small Exif block with only which way up the photo goes and when it
 * was taken, from a phone's own. '' if it says neither.
 */
function fmem_harmless_exif( $tiff ) {
	$order = substr( $tiff, 0, 2 );
	if ( strlen( $tiff ) < 8 || ( 'II' !== $order && 'MM' !== $order ) ) {
		return '';
	}
	$two  = 'II' === $order ? 'v' : 'n';
	$four = 'II' === $order ? 'V' : 'N';
	// One list of the block: tag => array( where its value is, how many ).
	$read = function ( $at ) use ( $tiff, $two, $four ) {
		$list = array();
		if ( $at < 8 || $at + 2 > strlen( $tiff ) ) {
			return $list;
		}
		$count = unpack( $two, $tiff, $at )[1];
		for ( $i = 0, $at += 2; $i < $count && $at + 12 <= strlen( $tiff ); ++$i, $at += 12 ) {
			$list[ unpack( $two, $tiff, $at )[1] ] = array( $at + 8, unpack( $four, $tiff, $at + 4 )[1] );
		}
		return $list;
	};
	$main = $read( unpack( $four, $tiff, 4 )[1] );
	$more = isset( $main[0x8769] ) ? $read( unpack( $four, $tiff, $main[0x8769][0] )[1] ) : array();

	$turned = isset( $main[0x0112] ) ? unpack( $two, $tiff, $main[0x0112][0] )[1] : 0;
	$turned = $turned >= 1 && $turned <= 8 ? $turned : 0;
	$when   = array();
	foreach ( array( 0x9003, 0x9004 ) as $tag ) { // Taken, and made digital, which is the one WordPress reads.
		if ( isset( $more[ $tag ] ) && 20 === $more[ $tag ][1] ) {
			$text = substr( $tiff, unpack( $four, $tiff, $more[ $tag ][0] )[1], 19 );
			if ( preg_match( '/^\d{4}:\d\d:\d\d \d\d:\d\d:\d\d$/', $text ) ) {
				$when[ $tag ] = $text . "\0";
			}
		}
	}
	if ( ! $turned && ! $when ) {
		return '';
	}
	$lines = ( $turned ? 1 : 0 ) + ( $when ? 1 : 0 );
	$next  = 8 + 2 + 12 * $lines + 4;
	$new   = 'II' . pack( 'vVv', 42, 8, $lines );
	$new  .= $turned ? pack( 'vvVvv', 0x0112, 3, 1, $turned, 0 ) : '';
	$new  .= $when ? pack( 'vvVV', 0x8769, 4, 1, $next ) : '';
	$new  .= pack( 'V', 0 );
	if ( $when ) {
		$text = $next + 2 + 12 * count( $when ) + 4;
		$new .= pack( 'v', count( $when ) );
		foreach ( array_keys( $when ) as $i => $tag ) {
			$new .= pack( 'vvVV', $tag, 2, 20, $text + 20 * $i );
		}
		$new .= pack( 'V', 0 ) . implode( '', $when );
	}
	return $new;
}
