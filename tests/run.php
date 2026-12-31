<?php
/**
 * Tests of sending a memory in, without WordPress: the few functions of its the
 * form uses are stood in for below. Run with: php tests/run.php
 */

error_reporting( E_ALL );
set_error_handler(
	function ( $no, $text, $file, $line ) {
		if ( ! ( error_reporting() & $no ) ) {
			return false; // Hushed with @.
		}
		throw new ErrorException( $text, 0, $no, $file, $line );
	}
);

$root = sys_get_temp_dir() . '/fmem-' . getmypid();
foreach ( array( 'file', 'image', 'media' ) as $name ) {
	@mkdir( "$root/wp-admin/includes", 0777, true );
	file_put_contents( "$root/wp-admin/includes/$name.php", '<?php' );
}
define( 'ABSPATH', "$root/" );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'FMEM_POST_TYPE', 'family_memory' );
define( 'FMEM_TAXONOMY', 'family_member' );

class WP_Term {}
class WP_Error {}
class Sent extends Exception {}

$wp = array();
function start() {
	global $wp;
	$wp                         = array( 'meta' => array(), 'transients' => array(), 'refuse' => array(), 'kept' => array(), 'photo' => 100, 'thumbnail' => 0, 'mail' => '' );
	$GLOBALS['fmem_form_state'] = array( 'errors' => array(), 'values' => array() );
	$_GET                       = array( 'fmem_post' => '1' );
	$_FILES                     = array();
}

// WordPress's, as far as the form goes.
function add_action() {}
function add_shortcode() {}
function __( $s ) { return $s; }
function _n( $one, $many, $n ) { return 1 === $n ? $one : $many; }
function esc_html__( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( $s ); }
function esc_url( $s ) { return $s; }
function wpautop( $s ) { return "<p>$s</p>"; }
function absint( $n ) { return abs( (int) $n ); }
function wp_unslash( $s ) { return $s; }
function wp_slash( $s ) { return $s; }
function wp_kses( $s ) { return strip_tags( $s ); }
function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); }
function sanitize_email( $s ) { return $s; }
function is_email( $s ) { return false !== strpos( $s, '@' ); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function size_format( $n ) { return "$n B"; }
function wp_max_upload_size() { return 8000000; }
function wp_check_filetype_and_ext() { return array( 'type' => 'image/jpeg' ); }
function get_queried_object_id() { return 0; }
function is_singular() { return false; }
function home_url( $p ) { return "https://example.org$p"; }
function get_bloginfo() { return 'Memories'; }
function admin_url( $p ) { return $p; }
function get_term() { return null; }
function get_current_user_id() { return 0; }
function shortcode_atts( $a ) { return $a; }
function fmem_enqueue_styles() {}
function fmem_review_url() { return 'review'; }
function fmem_get_settings() { return array( 'thank_you' => 'Thank you so much.', 'notify_email' => 'owner@example.org' ); }
function fmem_get_meta( $id, $key ) { return get_post_meta( $id, "_fmem_$key", true ); }
function get_post_field() { return 'story'; }
function get_the_title() { return 'title'; }
function wp_trim_words( $s ) { return $s; }
function wp_specialchars_decode( $s ) { return $s; }
function wp_get_object_terms() { return array(); }
function wp_insert_post() { return 7; }
function set_post_thumbnail( $post, $id ) { $GLOBALS['wp']['thumbnail'] = $id; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['wp']['meta'][ $id ][ $key ] = $value; }
function get_post_meta( $id, $key ) { return $GLOBALS['wp']['meta'][ $id ][ $key ] ?? ''; }
function get_transient( $key ) { return $GLOBALS['wp']['transients'][ $key ] ?? false; }
function set_transient( $key, $value ) { $GLOBALS['wp']['transients'][ $key ] = $value; }
function add_query_arg( $key, $value, $url = '' ) {
	return is_array( $key )
		? $value . ( strpos( $value, '?' ) ? '&' : '?' ) . http_build_query( $key )
		: $url . ( strpos( $url, '?' ) ? '&' : '?' ) . "$key=$value";
}
function remove_query_arg() { return 'https://example.org/'; }
function do_action( $what, $id ) { fmem_email_new_memory( $id ); }
function wp_mail( $to, $subject, $text ) { $GLOBALS['wp']['mail'] = $text; }
function wp_safe_redirect( $url ) { throw new Sent( $url ); }
function media_handle_upload( $key ) {
	global $wp;
	if ( in_array( $_FILES[ $key ]['name'], $wp['refuse'], true ) ) {
		return new WP_Error();
	}
	$wp['kept'][ $_FILES[ $key ]['name'] ] = file_get_contents( $_FILES[ $key ]['tmp_name'] );
	return ++$wp['photo'];
}

require dirname( __DIR__ ) . '/family-memories/includes/submission.php';
require dirname( __DIR__ ) . '/family-memories/includes/emails.php';

$failed = 0;
$passed = 0;
function check( $what, $ok ) {
	global $failed, $passed;
	$ok ? ++$passed : ++$failed;
	if ( ! $ok ) {
		echo "FAIL $what\n";
	}
}

// ------------------------------------------------------------------ photos
/** A TIFF block as phones write one: turned on its side, when, and where it was taken. */
function phone_exif( $order ) {
	$n     = $order === 'II' ? array( 'v', 'V' ) : array( 'n', 'N' );
	$entry = function ( $tag, $type, $count, $value ) use ( $n ) {
		return pack( $n[0] . 2, $tag, $type ) . pack( $n[1], $count ) . ( 3 === $type ? pack( $n[0], $value ) . "\0\0" : pack( $n[1], $value ) );
	};
	$when  = "2019:07:21 14:05:09\0";
	$place = pack( $n[1] . 6, 51, 1, 30, 1, 2659, 100 );
	// Header 8, main list at 8 (3 entries: 42 long), Exif's at 50 (30), GPS's at 80 (42), then the values.
	return $order . pack( $n[0], 42 ) . pack( $n[1], 8 )
		. pack( $n[0], 3 ) . $entry( 0x0112, 3, 1, 6 ) . $entry( 0x8769, 4, 1, 50 ) . $entry( 0x8825, 4, 1, 80 ) . pack( $n[1], 0 )
		. pack( $n[0], 2 ) . $entry( 0x9003, 2, 20, 122 ) . $entry( 0x9004, 2, 20, 122 ) . pack( $n[1], 0 )
		. pack( $n[0], 3 ) . $entry( 0x0001, 2, 2, 'II' === $order ? ord( 'N' ) : ord( 'N' ) << 24 ) . $entry( 0x0002, 5, 3, 142 ) . $entry( 0x0004, 5, 3, 142 ) . pack( $n[1], 0 )
		. $when . $place;
}
function picture() {
	$im = imagecreatetruecolor( 40, 30 );
	for ( $x = 0; $x < 40; $x++ ) {
		for ( $y = 0; $y < 30; $y++ ) {
			imagesetpixel( $im, $x, $y, imagecolorallocate( $im, $x * 6, $y * 8, 128 ) );
		}
	}
	return $im;
}
function drawn( $how ) {
	ob_start();
	$how( picture() );
	return ob_get_clean();
}
function colours( $bytes ) {
	$im  = imagecreatefromstring( $bytes );
	$all = array( imagesx( $im ), imagesy( $im ) );
	for ( $x = 0; $x < imagesx( $im ); $x++ ) {
		for ( $y = 0; $y < imagesy( $im ); $y++ ) {
			$all[] = imagecolorat( $im, $x, $y );
		}
	}
	return $all;
}
function chunk( $type, $data ) { return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', crc32( $type . $data ) ); }
function riff( $type, $data ) { return $type . pack( 'V', strlen( $data ) ) . $data . ( strlen( $data ) % 2 ? "\0" : '' ); }

$xmp  = 'http://ns.adobe.com/xap/1.0/' . "\0" . '<x exif:GPSLatitude="51,30.4N"/>';
$jpeg = drawn( 'imagejpeg' );
$with = array();
foreach ( array( 'II', 'MM' ) as $order ) {
	$app1             = "Exif\0\0" . phone_exif( $order );
	$with[ $order ]   = substr( $jpeg, 0, 2 ) . "\xFF\xE1" . pack( 'n', strlen( $app1 ) + 2 ) . $app1
		. "\xFF\xE1" . pack( 'n', strlen( $xmp ) + 2 ) . $xmp . substr( $jpeg, 2 ) . "\xFF\xD8 a second picture GPSLatitude";
}
$png  = drawn( 'imagepng' );
$png  = substr( $png, 0, 33 ) . chunk( 'eXIf', phone_exif( 'MM' ) ) . chunk( 'iTXt', "XML:com.adobe.xmp\0\0\0\0\0$xmp" ) . substr( $png, 33 );
$webp = drawn( function ( $im ) { imagewebp( $im, null, 90 ); } );
$body = substr( $webp, 12 );
$body = riff( 'VP8X', "\x0C\0\0\0" . substr( pack( 'V', 39 ), 0, 3 ) . substr( pack( 'V', 29 ), 0, 3 ) ) . $body . riff( 'EXIF', phone_exif( 'II' ) ) . riff( 'XMP ', $xmp );
$webp = 'RIFF' . pack( 'V', strlen( $body ) + 4 ) . 'WEBP' . $body;

function read_exif( $jpeg ) {
	$file = tempnam( sys_get_temp_dir(), 'fmem' );
	file_put_contents( $file, $jpeg );
	$exif = @exif_read_data( $file );
	unlink( $file );
	return $exif;
}

/** Send one memory in with these photos (name => bytes); gives where the visitor is taken, or '' if the form comes back. */
function send( $photos = array() ) {
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_SERVER['REMOTE_ADDR']    = '203.0.113.9';
	$_POST                     = array( 'fmem_action' => 'share_memory', 'fmem_ts' => (string) ( time() - 60 ), 'fmem_name' => 'Ann', 'fmem_title' => 'A day out', 'fmem_story' => 'We got lost.' );
	$list                      = array();
	foreach ( $photos as $name => $bytes ) {
		$file = tempnam( sys_get_temp_dir(), 'fmem' );
		file_put_contents( $file, $bytes );
		$list[] = array( 'name' => $name, 'type' => 'image/jpeg', 'tmp_name' => $file, 'error' => 0, 'size' => strlen( $bytes ) );
	}
	try {
		if ( $list ) {
			fmem_save_and_thank( $list );
		} else {
			fmem_handle_submission();
		}
	} catch ( Sent $sent ) {
		return $sent->getMessage();
	}
	return '';
}
/** What follows once a memory's saved. A file made here isn't one PHP received, so the form's own check of that would refuse it. */
function fmem_save_and_thank( $list ) {
	$lost = fmem_save_uploaded_photos( 7, $list );
	do_action( 'fmem_memory_submitted', 7 );
	wp_safe_redirect( function_exists( 'fmem_done_url' ) ? fmem_done_url( $lost ) : 'https://example.org/?memory_shared=1' );
}

// What WordPress is given to keep doesn't say where it was taken, and is the same picture, the right way up.
start();
send( array( 'a.jpg' => $with['II'], 'b.jpg' => $with['MM'], 'c.png' => $png, 'd.webp' => $webp, 'e.jpg' => $jpeg ) );
check( 'the phone photo made here has a place, so the test means something', isset( read_exif( $with['II'] )['GPSLatitude'], read_exif( $with['MM'] )['GPSLatitude'] ) );
foreach ( array( 'a.jpg', 'b.jpg' ) as $name ) {
	$kept = $wp['kept'][ $name ];
	$exif = read_exif( $kept );
	check( "$name: no place", ! isset( $exif['GPSLatitude'] ) && false === strpos( $kept, 'GPSLatitude' ) );
	check( "$name: still turned the right way", 6 === ( $exif['Orientation'] ?? 0 ) );
	check( "$name: still says when", '2019:07:21 14:05:09' === ( $exif['DateTimeOriginal'] ?? '' ) && '2019:07:21 14:05:09' === ( $exif['DateTimeDigitized'] ?? '' ) );
	check( "$name: the same picture", colours( $kept ) === colours( $jpeg ) );
}
foreach ( array( 'c.png' => $png, 'd.webp' => $webp ) as $name => $was ) {
	$place = pack( strpos( $name, 'png' ) ? 'N6' : 'V6', 51, 1, 30, 1, 2659, 100 );
	check( "$name: had a place", false !== strpos( $was, $place ) );
	check( "$name: no place", false === strpos( $wp['kept'][ $name ], $place ) && false === strpos( $wp['kept'][ $name ], 'GPSLatitude' ) );
	check( "$name: the same picture", colours( $wp['kept'][ $name ] ) === colours( $was ) );
}
check( 'a photo with nothing in it is left exactly as it was', $wp['kept']['e.jpg'] === $jpeg );

// Files cut short or odd are left for WordPress to judge, never lost or a crash.
start();
$odd = array( 'cut.jpg' => substr( $with['II'], 0, 90 ), 'cut2.jpg' => substr( $with['II'], 0, -200 ), 'cut.png' => substr( $png, 0, 60 ), 'cut.webp' => substr( $webp, 0, 50 ), 'empty.jpg' => '' );
send( $odd );
check( 'odd files get through', count( $wp['kept'] ) === count( $odd ) );

// A photo that couldn't be kept: the visitor's told, and so is the owner.
start();
$wp['refuse'] = array( 'two.jpg' );
$to           = send( array( 'one.jpg' => $jpeg, 'two.jpg' => $jpeg ) );
parse_str( (string) parse_url( $to, PHP_URL_QUERY ), $_GET );
$page = fmem_form_shortcode( array() );
check( 'the thanks page says a photo is missing', false !== strpos( $page, 'photo' ) );
check( 'the email says a photo is missing', false !== strpos( $wp['mail'], 'couldn’t be saved' ) );
check( 'the other photo is kept', array( 101 ) === get_post_meta( 7, '_fmem_photo_ids' ) );
start();
$to = send( array( 'one.jpg' => $jpeg ) );
parse_str( (string) parse_url( $to, PHP_URL_QUERY ), $_GET );
$page = fmem_form_shortcode( array() );
check( 'nothing said when none is', false === strpos( $page, 'photo' ) && false === strpos( $wp['mail'], 'couldn’t be saved' ) );

// A family at one house, on one connection, all sharing after a funeral.
start();
$through = 0;
for ( $i = 0; $i < 40; $i++ ) {
	$GLOBALS['fmem_form_state'] = array( 'errors' => array(), 'values' => array() );
	$_GET                       = array( 'fmem_post' => '1' );
	$through                   += '' !== send();
}
check( "forty memories in an hour from one house get through (it was $through)", 40 === $through );
for ( $i = 0; $i < 100; $i++ ) {
	$GLOBALS['fmem_form_state'] = array( 'errors' => array(), 'values' => array() );
	$_GET                       = array( 'fmem_post' => '1' );
	$through                   += '' !== send();
}
check( "there's still a limit ($through)", $through < 140 );

echo "$passed passed, $failed failed\n";
exit( $failed ? 1 : 0 );
