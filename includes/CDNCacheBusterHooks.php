<?php

use MediaWiki\MediaWikiServices;

class CDNCacheBusterHooks {
	/**
	 * Add a content-version query string to file URLs so CDN caches naturally
	 * miss after same-name file reuploads.
	 *
	 * @param string|false|null $url
	 * @param File|false|null $file
	 * @return string|false|null
	 */
	private static function appendFileVersionToUrl( $url, $file ) {
		if ( !$url || !$file || !$file->exists() ) {
			return $url;
		}

		$version = $file->getSha1() ?: $file->getTimestamp();
		if ( !$version ) {
			return $url;
		}

		return wfAppendQuery( $url, [ 'v' => $version ] );
	}

	public static function onImageBeforeProduceHTML(
		$unused,
		&$title,
		&$file,
		&$frameParams,
		&$handlerParams,
		&$time,
		&$res,
		$parser,
		&$query,
		&$widthOption
	) {
		// The final src/href attributes are produced later and versioned in
		// ThumbnailBeforeProduceHTML and LinkerMakeMediaLinkFile.
		return true;
	}

	public static function onThumbnailBeforeProduceHTML( $thumbnail, &$attribs, &$linkAttribs ) {
		$file = $thumbnail->getFile();

		if ( isset( $attribs['src'] ) ) {
			$attribs['src'] = self::appendFileVersionToUrl( $attribs['src'], $file );
		}

		if ( isset( $attribs['srcset'] ) ) {
			$srcset = array_map(
				static function ( $entry ) use ( $file ) {
					$parts = preg_split( '/\s+/', trim( $entry ), 2 );
					$parts[0] = self::appendFileVersionToUrl( $parts[0], $file );
					return implode( ' ', $parts );
				},
				explode( ',', $attribs['srcset'] )
			);
			$attribs['srcset'] = implode( ', ', $srcset );
		}

		if ( isset( $linkAttribs['href'] ) ) {
			$linkAttribs['href'] = self::appendFileVersionToUrl( $linkAttribs['href'], $file );
		}

		return true;
	}

	public static function onLinkerMakeMediaLinkFile( $title, $file, &$html, &$attribs, &$ret ) {
		if ( isset( $attribs['href'] ) ) {
			$attribs['href'] = self::appendFileVersionToUrl( $attribs['href'], $file );
		}

		return true;
	}

	public static function onParserFirstCallInit( $parser ) {
		$parser->setFunctionHook(
			'filepath',
			[ self::class, 'filepath' ],
			Parser::SFH_NO_HASH
		);

		return true;
	}

	public static function filepath( $parser, $name = '', $argA = '', $argB = '' ) {
		$file = MediaWikiServices::getInstance()->getRepoGroup()->findFile( $name );

		if ( $argA == 'nowiki' ) {
			$isNowiki = true;
			$parsedWidthParam = $parser->parseWidthParam( $argB );
		} else {
			$parsedWidthParam = $parser->parseWidthParam( $argA );
			$isNowiki = ( $argB == 'nowiki' );
		}

		if ( !$file ) {
			return '';
		}

		$url = $file->getFullUrl();

		if ( count( $parsedWidthParam ) ) {
			$mto = $file->transform( $parsedWidthParam );
			if ( $mto && !$mto->isError() ) {
				$urlUtils = MediaWikiServices::getInstance()->getUrlUtils();
				$url = $urlUtils->expand( $mto->getUrl(), PROTO_RELATIVE ) ?? false;
			}
		}

		$url = self::appendFileVersionToUrl( $url, $file );

		if ( $isNowiki ) {
			return [ $url, 'nowiki' => true ];
		}

		return $url;
	}
}
