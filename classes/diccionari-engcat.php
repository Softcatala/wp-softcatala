<?php
/**
 * @package Softcatalà
 **/

use Softcatala\Content\LletraIndex;

/**
 * Client for the English-Catalan dictionary
 */
class SC_Diccionari_engcat {

	private $rest_client;

	private $path = "/diccionari-angles-catala";

	const STATS_TRANSIENT = 'SC_diccionari_engcat_sessions';

	/**
	 * Catalan entries that share their name with one of our tools. Google
	 * sends searches for the tool to the dictionary entry, so these are kept
	 * out of the index and the sitemap.
	 */
	const NOINDEX_WORDS = array(
		'cat' => array( 'corrector', 'traductor' ),
	);

	public static function is_noindex( $paraula, $llengua ) {
		$words = isset( self::NOINDEX_WORDS[ $llengua ] ) ? self::NOINDEX_WORDS[ $llengua ] : array();

		return in_array( mb_strtolower( $paraula ), $words, true );
	}

	public static function init() {
		new SC_Diccionari_engcat();
	}

	public function __construct( $client = null ) {
		if ( null != $client ) {
			$this->rest_client = $client;
		} else {
			$this->rest_client = new SC_RestClient();
		}
	}

	
	public function get_paraula( $paraula, $llengua ) {
		$paraula = strtolower( $paraula );

		$url_api = get_option( 'api_diccionari_engcat' );
		$url     = $url_api . '/search/' . $paraula;

		$result = $this->rest_client->get( $url, true );

		if ( $result['error'] ) {
			return $this->return500();
		}

		if ( 200 == $result['code'] && isset($result['result'])) {

			$api_result   = json_decode( $result['result'] );
			return $this->build_results( $api_result, $paraula, $llengua );
		}

		return $this->return404( $paraula );
	}

	/**
	 * Get word with automatic language detection
	 * Fetches the word from API and detects the best language based on lemma distribution
	 * Returns minimal response object with only detected_language and canonical_lemma for redirect
	 * 
	 * @param string $paraula The word to search for
	 * @return SC_Diccionari_EngCatResult Response object with detected_language set
	 */
	public function get_paraula_with_language_detection( $paraula ) {
		$paraula = strtolower( $paraula );

		$url_api = get_option( 'api_diccionari_engcat' );
		$url     = $url_api . '/search/' . $paraula;
		
		$result = $this->rest_client->get( $url, true );

		if ( $result['error'] ) {
			return $this->return500();
		}

		if ( 200 == $result['code'] && isset($result['result'])) {

			$api_result   = json_decode( $result['result'] );
			return $this->build_results_for_redirect( $api_result, $paraula );
		}

		return $this->return404( $paraula );
	}

	public function get_corpus( $paraula, $direction ) {

		$paraula = strtolower( $paraula );

		$url_api = get_option( 'api_cerca_corpus' );
		
		if($direction == "cat-eng")
			$url     = $url_api . '/search/?target=' . urlencode($paraula);
		else
			$url     = $url_api . '/search/?source=' . urlencode($paraula);


		$result = $this->rest_client->get( $url, true );

		if ( 200 == $result['code'] && isset($result['result'])) {

			return $api_result   = json_decode( $result['result'] );
			
		}

		return;
	}

	private function build_results( $result, $paraula, $llengua ) {

		if ( isset( $result->results) && count($result->results) > 0  ) {

			$all_results = array_values( $result->results );

			$valid_indexes = [];
			foreach ($all_results as $i => $entry) {
				if (!empty($entry->lemmas) && count($entry->lemmas) > 0) {
					$valid_indexes[] = $i;
				}
			}
			if (count($valid_indexes) === 1) {

				$result_index = $valid_indexes[0];
				if ($result_index === 0) {
					$llengua = 'eng';
					$corpus_direction = 'eng-cat';
				} else {
					$llengua = 'cat';
					$corpus_direction = 'cat-eng';
				}

			} else {

				if ($llengua === 'eng') {
					$result_index = 0;
					$corpus_direction = 'eng-cat';
				} else {
					$result_index = 1;
					$corpus_direction = 'cat-eng';
				}
			}


			$titol_str = ($llengua == 'cat') ? 'català-anglès' : 'anglès-català';

			$translations = isset( $all_results[ $result_index ] )
				? self::extract_translations( $all_results[ $result_index ] )
				: array();
			$seo = self::build_seo( $paraula, $llengua, $translations );

			$title         = $seo['title'];
			$description   = $seo['description'];
			$content_title = 'Diccionari '.$titol_str.': «' . $paraula . '»';

			$html = '<div class="diccionari-resultat">Resultats de la cerca per a «<strong>' . $paraula . '</strong>»';

			$canonical_lemma = isset($result->canonicalLemma) ? $result->canonicalLemma : $paraula;
			$canonical = home_url() . '/diccionari-angles-catala/'.$llengua.'/paraula/' . $canonical_lemma . '/';

			$corpus_direction = ( $llengua === 'eng' ) ? 'eng-cat' : 'cat-eng';

			$final_results = array();

			if ( isset( $all_results[ $result_index ] ) ) {

				$single_entry = $all_results[ $result_index ];

				$single_entry->llengua = $llengua;

				if ( count( $single_entry->lemmas ) > 0 ) {
					$single_entry->corpus = $this->get_corpus( $paraula, $corpus_direction );
				}

				if ( count($valid_indexes) === 2 ) {
					$other_lang = ($llengua === 'eng') ? 'cat' : 'eng';
					$other_direction_label = ($other_lang === 'cat') ? 'català → anglès' : 'anglès → català';
					$single_entry->other_direction_url = home_url() . '/diccionari-angles-catala/' . $other_lang . '/paraula/' . $paraula . '/';
					$single_entry->other_direction_label = $other_direction_label;
					$single_entry->word_searched = $paraula;
					
					// Get count from the other result index
					$other_index = ($result_index === 0) ? 1 : 0;
					if (isset($all_results[$other_index]) && isset($all_results[$other_index]->lemmas)) {
						$single_entry->other_direction_count = count($all_results[$other_index]->lemmas);
					} else {
						$single_entry->other_direction_count = 0;
					}
				}

				$final_results = $single_entry;
			}

			$result->results = $final_results;

			$content = Timber::fetch( 'ajax/diccionari-engcat-resultat.twig', array(
				'results' => $result->results,
			) );

			$html = Timber::fetch( 'components/result-box.twig', array(
				'title'   => 'Resultats de la cerca per a «<strong>' . $paraula . '</strong>»',
				'content' => $content,
			) );

			$response = new SC_Diccionari_EngCatResult( 200, $html, $canonical_lemma, $canonical, $title, $content_title, $result );
			$response->description  = $description;
			$response->translations = $translations;

			return $response;
		}

	}

	/**
	 * Build minimal response for language detection and redirect
	 *
	 * Detects the best language without fetching corpus or rendering templates
	 * 
	 * @param object $result API result object
	 * @param string $paraula The word being searched
	 * @return SC_Diccionari_EngCatResult Minimal response with detected_language
	 */
	private function build_results_for_redirect( $result, $paraula ) {

		if ( isset( $result->results) && count($result->results) > 0  ) {

		$all_results = array_values( $result->results );

		$valid_indexes = [];
		foreach ($all_results as $i => $entry) {
			if (!empty($entry->lemmas) && count($entry->lemmas) > 0) {
				$valid_indexes[] = $i;
			}
		}

		$detected_language = $this->detect_language( $all_results, $valid_indexes, '' );

		// Get canonical lemma
		$canonical_lemma = isset($result->canonicalLemma) ? $result->canonicalLemma : $paraula;

		// Return minimal response with only detected_language and canonical_lemma
		return new SC_Diccionari_EngCatResult( 200, '', $canonical_lemma, '', '', '', $detected_language );
		}

		return $this->return404( $paraula );
	}

	/* Llistat per llestres */

		
	public function get_lletra( $lletra, $llengua ) {
	
		$lletra = strtolower( $lletra );
		
		$url_api = get_option( 'api_diccionari_engcat' );
		$url     = $url_api . 'index/'.$llengua.'-' . $lletra;

		$result = $this->rest_client->get( $url, true );

		if ( $result['error'] ) {
			return $this->return500();
		}

		if ( 200 == $result['code'] && isset($result['result'])) {
			
			$api_result   = json_decode( $result['result'] );
			return $this->build_index( $lletra, $llengua, $api_result->words );
		}
			
		return $this->notFound( $lletra );
	}


	public function get_stats() {

		$stats = get_transient( self::STATS_TRANSIENT );

		if ( false === $stats ) {

			$stats = $this->get_uncached_stats();

			if ( false !== $stats ) {
				set_transient( self::STATS_TRANSIENT, $stats, DAY_IN_SECONDS );
			}
		}

		return $stats;
	}


	private function get_uncached_stats() {
		$url_api = get_option( 'api_diccionari_engcat' );
		$url     = $url_api . '/stats/';

		$result = $this->rest_client->get( $url, true );

		if ( $result['error'] ) {
			return false;
		}

		if ( 200 == $result['code'] && isset($result['result'])) {
			return json_decode( $result['result'] );
		}

		return false;
	}

	private function build_index($lletra, $llengua, $paraules) {
		
		$llengua_str = ( $llengua === 'cat' ) ? 'català' : 'anglès';
		$titol_str   = ( $llengua === 'cat' ) ? 'català-anglès' : 'anglès-català';

		$url_prefix = '/diccionari-angles-catala/' . $llengua . '/paraula';
		$words      = array_map( function( $word ) use ( $url_prefix ) {
			return [
				'text' => $word,
				'url'  => $url_prefix . '/' . $word . '/',
			];
		}, $paraules );

		$index = new LletraIndex( $lletra, '/diccionari-angles-catala/' . $llengua . '/lletra', $words );

		$result_count  = count( $words );
		$box_title     = 'Paraules o expressions en ' . $llengua_str . ' que comencen per <strong>' . strtoupper( $lletra ) . '</strong> (' . $result_count . ')';

		$html = Timber::fetch( 'ajax/lletra.twig', [
			'index' => $index,
			'title' => $box_title,
		] );

		$canonical    = home_url() . '/diccionari-angles-catala/' . $llengua . '/lletra/' . strtoupper( $lletra ) . '/';
		$title        = 'Lletra ' . $lletra . ' - Diccionari ' . $titol_str . ' | Softcatalà';
		$content_title = 'Diccionari ' . $titol_str . ': «' . $lletra . '»';

		return new SC_Diccionari_EngCatResult( 200, $html, $lletra, $canonical, $title, $content_title );
	}
	
	private function return404( $paraula, $suggestions = array() ) {
		throw_error( '404', 'No Results For This Search' );

		$html = Timber::fetch( 'components/result-box.twig', array(
			'content' => 'No hem trobat cap resultat de cerca.',
		) );

		return new SC_Diccionari_EngCatResult( 404, $html, '', '', 'Diccionari anglès-català - Softcatalà', 'Diccionari anglès-català - Softcatalà' );
			
	}

	private function return500() {
		throw_error( '500', 'Error connecting to API server' );
		return new SC_Diccionari_EngCatResult( 500, "S'ha produït un error en contactar amb el servidor. Proveu una altra vegada." );
	}

	/**
	 * Detects the best language based on lemmas in results
	 * 
	 * Rules:
	 * - If only 1 valid lemma entry: use that entry's language
	 * - If multiple entries but all same language: use that language
	 * - If multiple languages: use the one with more total lemmas
	 * 
	 * @param array $all_results All result entries from API
	 * @param array $valid_indexes Indexes of entries with valid lemmas
	 * @param string $default_lingua Default language to fall back to
	 * 
	 * @return string The detected language ('eng' or 'cat')
	 */
	private function detect_language( $all_results, $valid_indexes, $default_lingua ) {
		$lemma_counts = array( 'eng' => 0, 'cat' => 0 );

		foreach ( $valid_indexes as $i ) {
			$language = ( $i === 0 ) ? 'eng' : 'cat';
			$lemma_counts[ $language ] += count( $all_results[ $i ]->lemmas );
		}

		// Return the language with more lemmas
		return ( $lemma_counts['eng'] >= $lemma_counts['cat'] ) ? 'eng' : 'cat';
	}

	/**
	 * Builds the search-oriented title and meta description of a word entry.
	 *
	 * The description lists the most relevant translations that fit in a search
	 * result snippet, and appends how many more are available.
	 *
	 * @param string $paraula      The searched word.
	 * @param string $llengua      Search direction: 'eng' (English to Catalan) or 'cat'.
	 * @param array  $translations Translations of the word, most relevant first.
	 *
	 * @return array{title:string,description:string}
	 */
	public static function build_seo( $paraula, $llengua, $translations = array() ) {
		$target = ( 'eng' === $llengua ) ? 'català' : 'anglès';
		$phrase = ( 'eng' === $llengua ) ? 'al ' . $target : "a l'" . $target;

		$title   = $paraula . ' en ' . $target . ' – traducció i exemples | Softcatalà';
		$prefix  = 'Traducció de ' . $paraula . ' ' . $phrase;
		$suffix  = '. Pronúncia, exemples d\'ús i expressions.';

		if ( empty( $translations ) ) {
			return array(
				'title'       => $title,
				'description' => $prefix . $suffix,
			);
		}

		return array(
			'title'       => $title,
			'description' => self::compose_description( $prefix, $translations, $suffix ),
		);
	}

	/**
	 * Number of translations shown in a meta description.
	 */
	const SEO_MAX_TRANSLATIONS = 4;

	/**
	 * Soft cap for the meta description length, in characters.
	 */
	const SEO_MAX_LENGTH = 155;

	/**
	 * Joins the translations that fit in a meta description, plus a remainder.
	 *
	 * At least one translation is always kept, even if the word is long.
	 *
	 * @param string $prefix       Text before the list, ending without a colon.
	 * @param array  $translations Translations of the word, most relevant first.
	 * @param string $suffix       Text after the list.
	 *
	 * @return string
	 */
	private static function compose_description( $prefix, $translations, $suffix ) {
		$shown = array();

		foreach ( $translations as $translation ) {
			if ( count( $shown ) >= self::SEO_MAX_TRANSLATIONS ) {
				break;
			}

			$candidate = array_merge( $shown, array( $translation ) );
			$remaining = count( $translations ) - count( $candidate );
			$tail      = ( $remaining > 0 ) ? ' i ' . $remaining . ' més' : '';
			$text      = $prefix . ': ' . implode( ', ', $candidate ) . $tail . $suffix;

			if ( ! empty( $shown ) && mb_strlen( $text ) > self::SEO_MAX_LENGTH ) {
				break;
			}

			$shown = $candidate;
		}

		$remaining = count( $translations ) - count( $shown );
		$tail      = ( $remaining > 0 ) ? ' i ' . $remaining . ' més' : '';

		return $prefix . ': ' . implode( ', ', $shown ) . $tail . $suffix;
	}

	/**
	 * Returns the translations found in a dictionary entry, most relevant first.
	 *
	 * Duplicates are removed and the list is capped so a pathological entry
	 * cannot grow it without bound.
	 *
	 * @param object $entry Entry with a `lemmas` list from the dictionary API.
	 *
	 * @return array
	 */
	public static function extract_translations( $entry ) {
		if ( empty( $entry->lemmas ) || ! is_array( $entry->lemmas ) ) {
			return array();
		}

		$translations = array();

		foreach ( $entry->lemmas as $lemma ) {
			foreach ( self::sub_lemma_translations( $lemma ) as $text ) {
				$key = mb_strtolower( $text );

				if ( isset( $translations[ $key ] ) ) {
					continue;
				}

				$translations[ $key ] = $text;

				if ( count( $translations ) >= 100 ) {
					return array_values( $translations );
				}
			}
		}

		return array_values( $translations );
	}

	/**
	 * Returns the translation texts of a single lemma.
	 *
	 * @param object $lemma Lemma from the dictionary API.
	 *
	 * @return array
	 */
	private static function sub_lemma_translations( $lemma ) {
		$lemma = (array) $lemma;
		$texts = array();

		if ( empty( $lemma['subLemmaList'] ) || ! is_array( $lemma['subLemmaList'] ) ) {
			return $texts;
		}

		foreach ( $lemma['subLemmaList'] as $sub_lemma ) {
			$sub_lemma = (array) $sub_lemma;

			if ( empty( $sub_lemma['translationsSets'] ) || ! is_array( $sub_lemma['translationsSets'] ) ) {
				continue;
			}

			foreach ( $sub_lemma['translationsSets'] as $set ) {
				$texts = array_merge( $texts, self::translation_set_words( $set ) );
			}
		}

		return $texts;
	}

	/**
	 * Returns the translation texts of a single translations set.
	 *
	 * @param object $set Translations set from the dictionary API.
	 *
	 * @return array
	 */
	private static function translation_set_words( $set ) {
		$set   = (array) $set;
		$texts = array();

		if ( empty( $set['translatedWords'] ) || ! is_array( $set['translatedWords'] ) ) {
			return $texts;
		}

		foreach ( $set['translatedWords'] as $word ) {
			$text = isset( $word->text ) ? trim( $word->text ) : '';

			if ( '' !== $text ) {
				$texts[] = $text;
			}
		}

		return $texts;
	}

	/**
	 * Fetches the translations of a word without rendering the entry.
	 *
	 * Used by the Open Graph image endpoint, which only needs the translations.
	 *
	 * @param string $paraula The searched word.
	 * @param string $llengua Search direction: 'eng' or 'cat'.
	 *
	 * @return array
	 */
	public function get_translations( $paraula, $llengua ) {
		$paraula = strtolower( $paraula );

		$url_api = get_option( 'api_diccionari_engcat' );
		$result  = $this->rest_client->get( $url_api . '/search/' . $paraula, true );

		if ( ! empty( $result['error'] ) || 200 != $result['code'] || ! isset( $result['result'] ) ) {
			return array();
		}

		$api_result = json_decode( $result['result'] );

		if ( ! isset( $api_result->results ) ) {
			return array();
		}

		$all_results = array_values( $api_result->results );
		$index       = ( 'eng' === $llengua ) ? 0 : 1;

		if ( ! isset( $all_results[ $index ] ) ) {
			$index = 0;
		}

		return isset( $all_results[ $index ] ) ? self::extract_translations( $all_results[ $index ] ) : array();
	}

	
}
