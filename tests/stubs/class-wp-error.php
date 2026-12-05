<?php
/**
 * Minimal WP_Error used only by isolated unit tests (WordPress is not loaded).
 *
 * @package Advercio\EditorialTools\Tests
 */

// phpcs:ignoreFile -- Test double mirroring a core class name.

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		/** @var array<string,string[]> */
		public $errors = array();
		/** @var array<string,mixed> */
		public $error_data = array();

		public function __construct( $code = '', $message = '', $data = '' ) {
			if ( '' !== $code ) {
				$this->errors[ $code ][] = $message;
				if ( '' !== $data ) {
					$this->error_data[ $code ] = $data;
				}
			}
		}

		public function get_error_code() {
			$codes = array_keys( $this->errors );
			return $codes[0] ?? '';
		}

		public function get_error_message() {
			$code = $this->get_error_code();
			return $this->errors[ $code ][0] ?? '';
		}

		public function get_error_data() {
			return $this->error_data[ $this->get_error_code() ] ?? null;
		}
	}
}
