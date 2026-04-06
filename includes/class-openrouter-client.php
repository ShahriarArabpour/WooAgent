<?php
/**
 * OpenRouter client for draft generation.
 *
 * @package WooProductDraftCopilot
 */

namespace Shahriar\WooAgent;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenRouter_Client {
	/**
	 * OpenRouter endpoint.
	 */
	const ENDPOINT = 'https://openrouter.ai/api/v1/chat/completions';

	/**
	 * API key.
	 *
	 * @var string
	 */
	protected $api_key;

	/**
	 * Model slug.
	 *
	 * @var string
	 */
	protected $model;

	/**
	 * Request timeout.
	 *
	 * @var int
	 */
	protected $timeout;

	/**
	 * Constructor.
	 *
	 * @param array<string,mixed> $settings Plugin settings.
	 */
	public function __construct( array $settings ) {
		$this->api_key = isset( $settings['api_key'] ) ? (string) $settings['api_key'] : '';
		$this->model   = isset( $settings['model'] ) ? (string) $settings['model'] : '';
		$this->timeout = isset( $settings['request_timeout'] ) ? max( 15, (int) $settings['request_timeout'] ) : 45;
	}

	/**
	 * Generate a structured preview.
	 *
	 * @param array<string,mixed> $session Draft session input.
	 * @return array<string,mixed>|WP_Error
	 */
	public function generate_preview( array $session ) {
		if ( '' === trim( $this->api_key ) ) {
			return new WP_Error( 'wooagent_missing_api_key', __( 'OpenRouter API key is missing.', 'woo-agent' ) );
		}

		if ( '' === trim( $this->model ) ) {
			return new WP_Error( 'wooagent_missing_model', __( 'OpenRouter model name is missing.', 'woo-agent' ) );
		}

		$messages = $this->build_messages( $session );
		if ( is_wp_error( $messages ) ) {
			return $messages;
		}

		$payload = array(
			'model'           => $this->model,
			'messages'        => $messages,
			'temperature'     => 0.3,
			'response_format' => array(
				'type'        => 'json_schema',
				'json_schema' => array(
					'name'   => 'woo_agent_draft_preview',
					'strict' => true,
					'schema' => $this->get_response_schema(),
				),
			),
			'plugins'         => array(
				array(
					'id' => 'response-healing',
				),
			),
		);

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => $this->timeout,
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->api_key,
					'Content-Type'  => 'application/json',
					'HTTP-Referer'  => home_url( '/' ),
					'X-Title'       => 'WooAgent AI',
				),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'wooagent_openrouter_request_failed', $response->get_error_message() );
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body        = (string) wp_remote_retrieve_body( $response );
		$data        = json_decode( $body, true );

		if ( $status_code < 200 || $status_code >= 300 ) {
			$message = __( 'OpenRouter request failed.', 'woo-agent' );

			if ( is_array( $data ) && isset( $data['error']['message'] ) && is_string( $data['error']['message'] ) ) {
				$message = $data['error']['message'];
			}

			return new WP_Error( 'wooagent_openrouter_bad_response', $message );
		}

		$content = $this->extract_content_string( $data );
		if ( '' === $content ) {
			return new WP_Error( 'wooagent_openrouter_empty_content', __( 'OpenRouter returned an empty response.', 'woo-agent' ) );
		}

		$parsed = json_decode( $content, true );
		if ( ! is_array( $parsed ) ) {
			return new WP_Error( 'wooagent_openrouter_invalid_json', __( 'The AI response could not be parsed as structured JSON.', 'woo-agent' ) );
		}

		return $this->normalize_preview( $parsed );
	}

	/**
	 * Build the chat messages payload.
	 *
	 * @param array<string,mixed> $session Draft session input.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	protected function build_messages( array $session ) {
		$content = array(
			array(
				'type' => 'text',
				'text' => $this->build_prompt_text( $session ),
			),
		);

		$image_ids = isset( $session['image_ids'] ) && is_array( $session['image_ids'] ) ? $session['image_ids'] : array();

		foreach ( $image_ids as $index => $image_id ) {
			$image_payload = $this->build_image_payload( (int) $image_id );

			if ( is_wp_error( $image_payload ) ) {
				return $image_payload;
			}

			$content[] = array(
				'type'      => 'text',
				'text'      => sprintf(
					/* translators: %d: image number in current request */
					__( 'Image %d is attached below. Use the same image number in image_alt_texts.', 'woo-agent' ),
					$index + 1
				),
			);
			$content[] = $image_payload;
		}

		return array(
			array(
				'role'    => 'system',
				'content' => 'You are a WooCommerce product draft assistant. Return only valid JSON that matches the requested schema. Do not invent hard facts that are not visible or provided.',
			),
			array(
				'role'    => 'user',
				'content' => $content,
			),
		);
	}

	/**
	 * Build the prompt text.
	 *
	 * @param array<string,mixed> $session Draft session input.
	 * @return string
	 */
	protected function build_prompt_text( array $session ) {
		$category_hint = isset( $session['category_hint'] ) ? (string) $session['category_hint'] : '';
		$brand         = isset( $session['brand'] ) ? (string) $session['brand'] : '';
		$merchant_note = isset( $session['merchant_note'] ) ? (string) $session['merchant_note'] : '';
		$image_count   = isset( $session['image_ids'] ) && is_array( $session['image_ids'] ) ? count( $session['image_ids'] ) : 0;

		return implode(
			"\n\n",
			array(
				'Create a WooCommerce draft preview for a simple product.',
				'Output requirements:',
				'- title: concise and descriptive',
				'- short_description: 1 to 2 short paragraphs',
				'- long_description: 2 to 4 short sections or paragraphs in plain text',
				'- tags: 4 to 8 useful tags',
				'- category_suggestions: 1 to 3 category ideas',
				'- image_alt_texts: one item for each image, using image_index starting at 1',
				'- merchant_review_notes: short cautionary notes for anything uncertain',
				'Do not set price, stock, shipping, or compliance claims.',
				'Product context:',
				'Category hint: ' . ( $category_hint ? $category_hint : 'Not provided' ),
				'Brand hint: ' . ( $brand ? $brand : 'Not provided' ),
				'Merchant note: ' . ( $merchant_note ? $merchant_note : 'Not provided' ),
				'Image count: ' . (string) $image_count,
			)
		);
	}

	/**
	 * Build image payload for the API request.
	 *
	 * @param int $image_id Attachment ID.
	 * @return array<string,mixed>|WP_Error
	 */
	protected function build_image_payload( $image_id ) {
		$file_path = get_attached_file( $image_id );

		if ( ! $file_path || ! file_exists( $file_path ) ) {
			return new WP_Error( 'wooagent_image_missing', __( 'One of the selected images could not be loaded from the media library.', 'woo-agent' ) );
		}

		$mime_type = get_post_mime_type( $image_id );
		if ( ! $mime_type || 0 !== strpos( $mime_type, 'image/' ) ) {
			return new WP_Error( 'wooagent_invalid_image_type', __( 'One of the selected files is not a supported image.', 'woo-agent' ) );
		}

		$file_contents = file_get_contents( $file_path );
		if ( false === $file_contents ) {
			return new WP_Error( 'wooagent_image_read_failed', __( 'One of the selected images could not be read for the OpenRouter request.', 'woo-agent' ) );
		}

		return array(
			'type'      => 'image_url',
			'image_url' => array(
				'url' => 'data:' . $mime_type . ';base64,' . base64_encode( $file_contents ),
			),
		);
	}

	/**
	 * Extract the assistant content from the API response.
	 *
	 * @param array<string,mixed> $data Decoded API response.
	 * @return string
	 */
	protected function extract_content_string( array $data ) {
		if ( ! isset( $data['choices'][0]['message']['content'] ) ) {
			return '';
		}

		$content = $data['choices'][0]['message']['content'];

		if ( is_string( $content ) ) {
			return trim( $content );
		}

		if ( is_array( $content ) ) {
			$parts = array();

			foreach ( $content as $chunk ) {
				if ( is_array( $chunk ) && isset( $chunk['text'] ) && is_string( $chunk['text'] ) ) {
					$parts[] = $chunk['text'];
				}
			}

			return trim( implode( '', $parts ) );
		}

		return '';
	}

	/**
	 * Normalize preview output.
	 *
	 * @param array<string,mixed> $parsed Parsed JSON data.
	 * @return array<string,mixed>
	 */
	protected function normalize_preview( array $parsed ) {
		$alt_texts = array();

		if ( isset( $parsed['image_alt_texts'] ) && is_array( $parsed['image_alt_texts'] ) ) {
			foreach ( $parsed['image_alt_texts'] as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}

				$alt_texts[] = array(
					'image_index' => isset( $item['image_index'] ) ? absint( $item['image_index'] ) : 0,
					'alt_text'    => isset( $item['alt_text'] ) ? sanitize_text_field( (string) $item['alt_text'] ) : '',
				);
			}
		}

		return array(
			'title'                => isset( $parsed['title'] ) ? sanitize_text_field( (string) $parsed['title'] ) : '',
			'short_description'    => isset( $parsed['short_description'] ) ? sanitize_textarea_field( (string) $parsed['short_description'] ) : '',
			'long_description'     => isset( $parsed['long_description'] ) ? sanitize_textarea_field( (string) $parsed['long_description'] ) : '',
			'tags'                 => $this->normalize_string_array( $parsed, 'tags' ),
			'category_suggestions' => $this->normalize_string_array( $parsed, 'category_suggestions' ),
			'image_alt_texts'      => $alt_texts,
			'merchant_review_notes' => $this->normalize_string_array( $parsed, 'merchant_review_notes' ),
		);
	}

	/**
	 * Normalize string arrays.
	 *
	 * @param array<string,mixed> $data Parsed response data.
	 * @param string              $key Target key.
	 * @return array<int,string>
	 */
	protected function normalize_string_array( array $data, $key ) {
		$items = array();

		if ( ! isset( $data[ $key ] ) || ! is_array( $data[ $key ] ) ) {
			return $items;
		}

		foreach ( $data[ $key ] as $item ) {
			if ( ! is_string( $item ) ) {
				continue;
			}

			$clean_item = sanitize_text_field( $item );

			if ( '' !== $clean_item ) {
				$items[] = $clean_item;
			}
		}

		return $items;
	}

	/**
	 * JSON schema for structured output.
	 *
	 * @return array<string,mixed>
	 */
	protected function get_response_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'title'                => array(
					'type' => 'string',
				),
				'short_description'    => array(
					'type' => 'string',
				),
				'long_description'     => array(
					'type' => 'string',
				),
				'tags'                 => array(
					'type'  => 'array',
					'items' => array(
						'type' => 'string',
					),
				),
				'category_suggestions' => array(
					'type'  => 'array',
					'items' => array(
						'type' => 'string',
					),
				),
				'image_alt_texts'      => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'image_index' => array(
								'type' => 'integer',
							),
							'alt_text'    => array(
								'type' => 'string',
							),
						),
						'required'             => array( 'image_index', 'alt_text' ),
					),
				),
				'merchant_review_notes' => array(
					'type'  => 'array',
					'items' => array(
						'type' => 'string',
					),
				),
			),
			'required'             => array(
				'title',
				'short_description',
				'long_description',
				'tags',
				'category_suggestions',
				'image_alt_texts',
				'merchant_review_notes',
			),
		);
	}
}
