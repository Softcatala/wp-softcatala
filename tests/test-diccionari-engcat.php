<?php
/**
 * Dictionary entries that share their name with one of our tools are kept
 * out of the index, so searches for the tool land on the tool.
 *
 * @package Softcatala
 */

require_once( 'sc_tests.php' );

/**
 * Class DiccionariEngcatTest
 */
class DiccionariEngcatTest extends SCTests {

	function test_tool_names_are_noindex_in_catalan() {
		$this->assertTrue( SC_Diccionari_engcat::is_noindex( 'corrector', 'cat' ) );
		$this->assertTrue( SC_Diccionari_engcat::is_noindex( 'Traductor', 'cat' ) );
	}

	function test_other_entries_stay_indexed() {
		$this->assertFalse( SC_Diccionari_engcat::is_noindex( 'corrector', 'eng' ) );
		$this->assertFalse( SC_Diccionari_engcat::is_noindex( 'correcció', 'cat' ) );
	}

	function test_seo_for_english_to_catalan() {
		$seo = SC_Diccionari_engcat::build_seo( 'hello', 'eng', array( 'hola' ) );

		$this->assertSame( 'hello en català – traducció i exemples | Softcatalà', $seo['title'] );
		$this->assertSame(
			'Traducció de hello al català: hola. Pronúncia, exemples d\'ús i expressions.',
			$seo['description']
		);
	}

	function test_seo_for_catalan_to_english() {
		$seo = SC_Diccionari_engcat::build_seo( 'hola', 'cat', array( 'hello' ) );

		$this->assertSame( 'hola en anglès – traducció i exemples | Softcatalà', $seo['title'] );
		$this->assertSame(
			'Traducció de hola a l\'anglès: hello. Pronúncia, exemples d\'ús i expressions.',
			$seo['description']
		);
	}

	function test_seo_without_translation() {
		$seo = SC_Diccionari_engcat::build_seo( 'zzz', 'eng' );

		$this->assertSame(
			'Traducció de zzz al català. Pronúncia, exemples d\'ús i expressions.',
			$seo['description']
		);
	}

	function test_seo_lists_several_translations_and_remainder() {
		$seo = SC_Diccionari_engcat::build_seo(
			'house',
			'eng',
			array( 'casa', 'habitatge', 'domicili', 'refugi', 'llar', 'immoble' )
		);

		$this->assertSame(
			'Traducció de house al català: casa, habitatge, domicili, refugi i 2 més. Pronúncia, exemples d\'ús i expressions.',
			$seo['description']
		);
	}

	function test_seo_drops_translations_that_do_not_fit() {
		$long = str_repeat( 'a', 100 );
		$seo  = SC_Diccionari_engcat::build_seo( 'x', 'eng', array( $long, $long . 'b', $long . 'c' ) );

		$this->assertSame(
			'Traducció de x al català: ' . $long . ' i 2 més. Pronúncia, exemples d\'ús i expressions.',
			$seo['description']
		);
	}

	function test_extract_translations_reads_nested_entry() {
		$entry = (object) array(
			'lemmas' => array(
				(object) array(
					'subLemmaList' => array(
						(object) array(
							'translationsSets' => array(
								(object) array(
									'translatedWords' => array(
										(object) array( 'text' => 'hola' ),
										(object) array( 'text' => 'ei' ),
										(object) array( 'text' => 'Hola' ),
									),
								),
							),
						),
					),
				),
			),
		);

		$this->assertSame( array( 'hola', 'ei' ), SC_Diccionari_engcat::extract_translations( $entry ) );
	}

	function test_extract_translations_returns_empty_without_lemmas() {
		$this->assertSame( array(), SC_Diccionari_engcat::extract_translations( (object) array( 'lemmas' => array() ) ) );
	}

	function test_og_image_url_points_to_the_entry_endpoint() {
		$url = \Softcatala\Seo\OgImage::url( 'eng', 'hello' );

		$this->assertStringContainsString( '/diccionari-angles-catala/eng/paraula/hello/opengraph-image.png', $url );
	}
}
