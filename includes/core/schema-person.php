<?php
/**
 * SEO Magic core module: Schema Person.
 *
 * Person schema normalization and cleanup.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'smg_fix_person_schema' ) ) {
	function smg_fix_person_schema( $schema ) {

		$fix_person_node = function ( array $node ) {

			// ... (the code for @language, jobTitle, and birthName remains the same) ...
			// 1) Deduplicate jobTitle... (existing code)
			if ( isset( $node['jobTitle'] ) ) {
				if ( is_array( $node['jobTitle'] ) ) {
					$titles = array_values( array_filter( array_map( 'trim', $node['jobTitle'] ) ) );
					if ( ! empty( $titles ) ) {
						$node['jobTitle'] = $titles[0];
						$extras           = array_slice( $titles, 1 );
						if ( ! empty( $extras ) ) {
							$has_occ = isset( $node['hasOccupation'] ) && is_array( $node['hasOccupation'] ) ? $node['hasOccupation'] : [];
							foreach ( $extras as $extra ) {
								$has_occ[] = [
									'@type' => 'Occupation',
									'name'  => $extra,
								];
							}
							$node['hasOccupation'] = $has_occ;
						}
					} else {
						unset( $node['jobTitle'] );
					}
				} else {
					$node['jobTitle'] = trim( (string) $node['jobTitle'] );
				}
			}

			// 2) birthName -> alternateName... (existing code)
			if ( isset( $node['birthName'] ) ) {
				$alts = [];
				if ( isset( $node['alternateName'] ) ) {
					$alts = is_array( $node['alternateName'] ) ? $node['alternateName'] : [ $node['alternateName'] ];
				}
				$birth = $node['birthName'];
				if ( is_array( $birth ) ) {
					foreach ( $birth as $bn ) {
						$bn = trim( (string) $bn );
						if ( '' !== $bn ) {
							$alts[] = $bn; }
					}
				} else {
					$bn = trim( (string) $birth );
					if ( '' !== $bn ) {
						$alts[] = $bn; }
				}
				$alts = array_values( array_unique( array_filter( $alts, 'strlen' ) ) );
				if ( ! empty( $alts ) ) {
					$node['alternateName'] = ( 1 === count( $alts ) ) ? $alts[0] : $alts;
				}
				unset( $node['birthName'] );
			}

			// 3) Unify and clean up works (knownFor, notableWork, subjectOf)
			$collect = [];
			if ( isset( $node['knownFor'] ) ) {
				$collect = array_merge( $collect, (array) $node['knownFor'] );
				unset( $node['knownFor'] );
			}
			if ( isset( $node['notableWork'] ) ) {
				$collect = array_merge( $collect, (array) $node['notableWork'] );
				unset( $node['notableWork'] );
			}
			if ( isset( $node['subjectOf'] ) ) { // Also collect subjectOf
				$collect = array_merge( $collect, (array) $node['subjectOf'] );
				unset( $node['subjectOf'] );
			}

			if ( ! empty( $collect ) ) {
				$subject_of         = [];
				$allowed_work_types = [ 'Article', 'Movie', 'TVSeries', 'CreativeWork', 'Book' ]; // Types that Google DOES understand

				foreach ( $collect as $obra ) {
					if ( is_array( $obra ) ) {
						$type = ! empty( $obra['@type'] ) ? $obra['@type'] : 'CreativeWork';

						// If the type is not one of the allowed ones (e.g., MusicVideo), force it to CreativeWork
						if ( ! in_array( $type, $allowed_work_types, true ) ) {
							$type = 'CreativeWork';
						}

						$item = [ '@type' => $type ];
						if ( ! empty( $obra['name'] ) ) {
							$item['name'] = (string) $obra['name']; }
						if ( ! empty( $obra['url'] ) ) {
							$item['url'] = esc_url_raw( $obra['url'] ); }
						if ( ! empty( $obra['sameAs'] ) ) {
							$item['sameAs'] = esc_url_raw( $obra['sameAs'] ); }
						$subject_of[] = $item;
					} else {
						$title = trim( (string) $obra );
						if ( '' !== $title ) {
							$subject_of[] = [
								'@type' => 'CreativeWork',
								'name'  => $title,
							];
						}
					}
				}
				if ( ! empty( $subject_of ) ) {
					$node['subjectOf'] = $subject_of; } // Save everything in subjectOf
			}

			// 4) Eliminate the 'award' property
			if ( isset( $node['award'] ) ) {
				unset( $node['award'] );
			}

			return $node;
		};

		// ... (the rest of the $normalize function remains the same) ...
		$normalize = function ( $any ) use ( $fix_person_node, &$normalize ) {
			if ( is_array( $any ) && isset( $any['@type'] ) ) {
				$type      = $any['@type'];
				$is_person = ( is_string( $type ) && 'Person' === $type )
						  || ( is_array( $type ) && in_array( 'Person', $type, true ) );
				if ( $is_person ) {
					return $fix_person_node( $any );
				}
			}
			if ( is_array( $any ) && isset( $any['@graph'] ) && is_array( $any['@graph'] ) ) {
				$graph = [];
				foreach ( $any['@graph'] as $piece ) {
					$graph[] = is_array( $piece ) ? $normalize( $piece ) : $piece;
				}
				$any['@graph'] = $graph;
				return $any;
			}
			return $any;
		};

		return $normalize( $schema );
	}
}


