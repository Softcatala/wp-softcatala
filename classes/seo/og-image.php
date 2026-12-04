<?php
/**
 * On-demand Open Graph image generator for dictionary entries.
 *
 * @package Softcatalà
 */

namespace Softcatala\Seo;

/**
 * Renders and caches the Open Graph image of an English-Catalan dictionary entry.
 *
 * Images are generated lazily the first time a word is requested (for example by
 * a social crawler) and cached on disk, so the full dictionary is never rendered
 * up front. When GD is unavailable the endpoint serves a generic fallback image.
 */
class OgImage {

	const WIDTH  = 1200;
	const HEIGHT = 630;

	/**
	 * Seconds a generated image stays fresh. Long on purpose: entries rarely change.
	 */
	const CACHE_TTL = 2592000;

	/**
	 * Brand red (--color-red-700).
	 */
	const BACKGROUND = array( 196, 52, 52 );

	/**
	 * Whether the GD extension can render text.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return function_exists( 'imagecreatetruecolor' )
			&& function_exists( 'imagettftext' )
			&& function_exists( 'imagepng' );
	}

	/**
	 * Public URL of the Open Graph image for a word.
	 *
	 * @param string $llengua Search direction: 'eng' or 'cat'.
	 * @param string $paraula The searched word.
	 *
	 * @return string
	 */
	public static function url( $llengua, $paraula ) {
		return home_url(
			'/diccionari-angles-catala/' . rawurlencode( $llengua )
			. '/paraula/' . rawurlencode( $paraula ) . '/opengraph-image.png'
		);
	}

	/**
	 * Sends the image for a word, generating and caching it on first request.
	 *
	 * @param string $llengua     Search direction: 'eng' or 'cat'.
	 * @param string $paraula     The searched word.
	 * @param string $translations Translations of the word, joined for display.
	 *
	 * @return void
	 */
	public static function serve( $llengua, $paraula, $translations = '' ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		if ( ! self::is_available() ) {
			self::serve_fallback();
			return;
		}

		$path = self::cache_path( $llengua, $paraula, $translations );

		if ( ! file_exists( $path ) ) {
			self::generate( $path, $llengua, $paraula, $translations );
		}

		if ( ! is_readable( $path ) ) {
			self::serve_fallback();
			return;
		}

		self::send_headers();
		readfile( $path );
	}

	/**
	 * Absolute path of the cached image for a word.
	 *
	 * The translations are part of the key, so a re-translated entry gets a new file.
	 *
	 * @param string $llengua       Search direction: 'eng' or 'cat'.
	 * @param string $paraula       The searched word.
	 * @param string $translations  Translations of the word, joined for display.
	 *
	 * @return string
	 */
	private static function cache_path( $llengua, $paraula, $translations ) {
		$uploads = wp_upload_dir();
		$dir     = trailingslashit( $uploads['basedir'] ) . 'og-diccionari-engcat';
		$key     = md5( $llengua . '|' . $paraula . '|' . $translations );

		return $dir . '/' . $key . '.png';
	}

	/**
	 * Renders the PNG for a word and writes it to disk.
	 *
	 * @param string $path        Destination path.
	 * @param string $llengua     Search direction: 'eng' or 'cat'.
	 * @param string $paraula     The searched word.
	 * @param string $translations Translations of the word, joined for display.
	 *
	 * @return void
	 */
	private static function generate( $path, $llengua, $paraula, $translations ) {
		$dir = dirname( $path );

		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return;
		}

		$image = imagecreatetruecolor( self::WIDTH, self::HEIGHT );

		if ( ! $image ) {
			return;
		}

		$background = imagecolorallocate( $image, self::BACKGROUND[0], self::BACKGROUND[1], self::BACKGROUND[2] );
		imagefilledrectangle( $image, 0, 0, self::WIDTH, self::HEIGHT, $background );

		$white   = imagecolorallocate( $image, 255, 255, 255 );
		$bold    = self::font( 'ExtraBold/OpenSans-ExtraBold.ttf' );
		$regular = self::font( 'Regular/OpenSans-Regular.ttf' );

		$direction = ( 'eng' === $llengua ) ? 'anglès-català' : 'català-anglès';

		self::draw_text( $image, 'Diccionari ' . $direction, $regular, 28, 70, 120, $white );
		self::draw_text( $image, self::truncate( $paraula, 40 ), $bold, 110, 70, 330, $white );

		if ( '' !== $translations ) {
			self::draw_text( $image, self::truncate( $translations, 48 ), $regular, 54, 70, 430, $white );
		}

		self::draw_text( $image, 'softcatala.org', $regular, 26, 70, self::HEIGHT - 50, $white );

		imagepng( $image, $path );
		imagedestroy( $image );
	}

	/**
	 * Draws a line of text, shrinking the font until it fits the canvas width.
	 *
	 * @param resource|\GdImage $image    GD image resource.
	 * @param string            $text     Text to draw.
	 * @param string            $font     Absolute path to a TTF font.
	 * @param int               $max_size Font size to start from.
	 * @param int               $left     Left margin.
	 * @param int               $baseline Baseline Y position.
	 * @param int               $color    Allocated GD color.
	 *
	 * @return void
	 */
	private static function draw_text( $image, $text, $font, $max_size, $left, $baseline, $color ) {
		$size = self::fit_font_size( $text, $font, self::WIDTH - ( $left * 2 ), $max_size );
		imagettftext( $image, $size, 0, $left, $baseline, $color, $font, $text );
	}

	/**
	 * Largest font size (down to half the requested one) that fits the width.
	 *
	 * @param string $text      Text to measure.
	 * @param string $font      Absolute path to a TTF font.
	 * @param int    $max_width Available width in pixels.
	 * @param int    $max_size  Font size to start from.
	 *
	 * @return int
	 */
	private static function fit_font_size( $text, $font, $max_width, $max_size ) {
		$min_size = max( 12, (int) ( $max_size / 2 ) );

		for ( $size = $max_size; $size > $min_size; $size-- ) {
			$box = imagettfbbox( $size, 0, $font, $text );

			if ( false === $box ) {
				return $size;
			}

			if ( abs( $box[2] - $box[0] ) <= $max_width ) {
				return $size;
			}
		}

		return $min_size;
	}

	/**
	 * Absolute path to a font shipped with the theme.
	 *
	 * @param string $relative Path under static/fonts.
	 *
	 * @return string
	 */
	private static function font( $relative ) {
		return get_template_directory() . '/static/fonts/' . $relative;
	}

	/**
	 * Shortens a text so it stays readable on the canvas.
	 *
	 * @param string $text Text to shorten.
	 * @param int    $max  Maximum number of characters.
	 *
	 * @return string
	 */
	private static function truncate( $text, $max ) {
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}

		return mb_substr( $text, 0, $max - 1 ) . '…';
	}

	/**
	 * Sends the caching headers for the image response.
	 *
	 * @return void
	 */
	private static function send_headers() {
		if ( headers_sent() ) {
			return;
		}

		header( 'Content-Type: image/png' );
		header( 'Cache-Control: public, max-age=' . self::CACHE_TTL . ', immutable' );
		header( 'Expires: ' . gmdate( 'D, d M Y H:i:s', time() + self::CACHE_TTL ) . ' GMT' );
	}

	/**
	 * Serves a generic image when generation is not possible.
	 *
	 * @return void
	 */
	private static function serve_fallback() {
		$fallback = get_template_directory() . '/static/images/softcatala-logotip.png';

		if ( ! is_readable( $fallback ) ) {
			status_header( 404 );
			return;
		}

		self::send_headers();
		readfile( $fallback );
	}
}
