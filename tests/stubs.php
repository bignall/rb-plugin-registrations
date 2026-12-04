<?php
/**
 * Minimal WordPress classes for tests.
 *
 * @package RBPluginRegistrations
 */

// phpcs:disable

class WP_Error {
	public function __construct( public string $code = '', public string $message = '', public array $data = array() ) {}
	public function get_error_code(): string { return $this->code; }
	public function get_error_data(): array { return $this->data; }
}

class WP_REST_Request {
	public function __construct( private $json = null ) {}
	public function get_json_params() { return $this->json; }
}

class WP_REST_Response {
	public function __construct( public $data = null, public int $status = 200 ) {}
	public function get_status(): int { return $this->status; }
}

/** A FluentCRM contact. */
class FakeContact {
	public array $doubleOptins = array();
	public array $tags = array();
	public string $email = 'rosa@example.com';
	public function __construct( public string $status = 'subscribed', public string $first_name = '', public string $last_name = '', array $tags = array() ) {
		foreach ( $tags as $title ) { $this->tags[] = (object) array( 'title' => $title ); }
	}
	public function updateStatus( string $status ): self { $this->status = $status; return $this; }
	public function sendDoubleOptinEmail(): bool { $this->doubleOptins[] = $this->status; return true; }
}

/** FluentCrmApi('contacts'). */
class FakeContacts {
	public array $saved = array();
	public function __construct( public ?FakeContact $existing = null ) {}
	public function getContact( $email ) { return $this->existing ?? false; }
	public function createOrUpdate( array $data ) {
		$this->saved[] = $data;
		$contact = $this->existing ?? new FakeContact( $data['status'] ?? 'subscribed' );
		return $contact;
	}
}
