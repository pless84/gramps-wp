<?php
/**
 * A photo or document attached to a person, as the person refers to it.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Model;

defined( 'ABSPATH' ) || exit;

final class Media {

	/** Types a browser may show inline; anything else is only offered as a download. */
	public const INLINE_TYPES = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' );

	/**
	 * @param int[] $rect The part of the image that shows this person, in percent:
	 *                    [left, top, right, bottom]; empty for the whole image.
	 */
	public function __construct(
		public string $handle,
		public string $gramps_id = '',
		public string $mime = '',
		public string $description = '',
		public array $rect = array(),
		public bool $private = false,
		/**
		 * Who may see it, set by the privacy filter: '' anyone, otherwise letters for what the
		 * viewer must be allowed: 'l' people who may be living, 'p' private records.
		 */
		public string $audience = '',
	) {}

	/** A raster image the browser can show (not SVG, PDF, ...). */
	public function is_image(): bool {
		return in_array( strtolower( $this->mime ), self::INLINE_TYPES, true );
	}

	/** Whether only part of the image shows this person. */
	public function is_cropped(): bool {
		return 4 === count( $this->rect ) && array( 0, 0, 100, 100 ) !== $this->rect;
	}
}
