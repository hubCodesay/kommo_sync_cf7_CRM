<?php
/**
 * Plugin Name: CF7  Kommo Sync
 * Description: Send Contact Form 7 submissions to Kommo CRM (create/update Contact + Lead + Note). Token & subdomain configurable in admin.
 * Version: 1.0.0
 * Author: Generated
 * Text Domain: cf7-kommo-sync
 *
 * Single-file plugin. Uses WP HTTP API only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default option key
 */
define( 'CF7_KOMMO_OPTION_KEY', 'cf7_kommo_options' );
define( 'CF7_KOMMO_LOG_PREFIX', '[CF7->Kommo]' );

/**
 * Ensure CF7 does not autop form markup.
 */
add_filter( 'wpcf7_autop_or_not', '__return_false' );

/**
 * Register admin menu and settings.
 */
add_action( 'admin_menu', 'cf7_kommo_admin_menu' );
function cf7_kommo_admin_menu() {
	add_options_page(
		'CF7  Kommo Sync',
		'CF7  Kommo Sync',
		'manage_options',
		'cf7-kommo-sync',
		'cf7_kommo_settings_page'
	);
	add_action( 'admin_init', 'cf7_kommo_register_settings' );
}

/**
 * Register options (single array).
 */
function cf7_kommo_register_settings() {
	register_setting( 'cf7_kommo_options_group', CF7_KOMMO_OPTION_KEY, 'cf7_kommo_sanitize_options' );
}

/**
 * Sanitize options on save.
 */
function cf7_kommo_sanitize_options( $in ) {
	$out = array();

	$out['subdomain']   = isset( $in['subdomain'] ) ? sanitize_text_field( $in['subdomain'] ) : '';
	// token stored raw (masked in UI), never logged
	$out['token']       = isset( $in['token'] ) ? trim( $in['token'] ) : '';
	$out['cf7_form_id'] = isset( $in['cf7_form_id'] ) ? intval( $in['cf7_form_id'] ) : 0;
	$out['pipeline_id'] = isset( $in['pipeline_id'] ) ? intval( $in['pipeline_id'] ) : 0;
	$out['status_id']   = isset( $in['status_id'] ) ? intval( $in['status_id'] ) : 0;

	// Accept tokens of arbitrary length (no silent clearing). If token is empty
	// after save, admin will see Token status as not set.

	return $out;
}

/**
 * Admin page markup and handling (save + test connection).
 */
function cf7_kommo_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Insufficient permissions' );
	}

	$options = get_option( CF7_KOMMO_OPTION_KEY, array() );

	$subdomain   = isset( $options['subdomain'] ) ? $options['subdomain'] : '';
	$token       = isset( $options['token'] ) ? $options['token'] : '';
	$cf7_form_id = isset( $options['cf7_form_id'] ) ? $options['cf7_form_id'] : '';
	$pipeline_id = isset( $options['pipeline_id'] ) ? $options['pipeline_id'] : '';
	$status_id   = isset( $options['status_id'] ) ? $options['status_id'] : '';

	$last_result = get_option( 'cf7_kommo_last_result', '' );
	$last_error  = get_option( 'cf7_kommo_last_error', '' );

	// Handle Test Connection POST
	if ( isset( $_POST['cf7_kommo_action'] ) && $_POST['cf7_kommo_action'] === 'test_connection' ) {
		check_admin_referer( 'cf7_kommo_nonce' );
		// refresh options in case saved earlier in this request
		$options = get_option( CF7_KOMMO_OPTION_KEY, array() );
		$res     = cf7_kommo_test_connection( $options );
		if ( is_wp_error( $res ) ) {
			$last_error = '[' . current_time( 'mysql' ) . '] ' . $res->get_error_message();
			update_option( 'cf7_kommo_last_error', $last_error );
			cf7_kommo_log( 'Test connection failed: ' . $res->get_error_message() );
			echo '<div class="notice notice-error"><p>Test connection failed: ' . esc_html( $res->get_error_message() ) . '</p></div>';
		} else {
			$last_result = '[' . current_time( 'mysql' ) . '] OK: ' . esc_html( $res );
			update_option( 'cf7_kommo_last_result', $last_result );
			cf7_kommo_log( 'Test connection success' );
			echo '<div class="notice notice-success"><p>Test connection successful.</p></div>';
		}
	}

	?>
	<div class="wrap">
		<h1>CF7  Kommo Sync</h1>

		<form method="post" action="options.php">
			<?php
			settings_fields( 'cf7_kommo_options_group' );
			do_settings_sections( 'cf7_kommo_options_group' );
			?>
			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><label for="cf7_kommo_subdomain">Kommo subdomain</label></th>
						<td><input name="<?php echo esc_attr( CF7_KOMMO_OPTION_KEY ); ?>[subdomain]" type="text" id="cf7_kommo_subdomain" value="<?php echo esc_attr( $subdomain ); ?>" class="regular-text" placeholder="miatel" /></td>
					</tr>

					<tr>
						<th scope="row"><label for="cf7_kommo_token">Kommo token</label></th>
						<td><input name="<?php echo esc_attr( CF7_KOMMO_OPTION_KEY ); ?>[token]" type="password" id="cf7_kommo_token" value="<?php echo esc_attr( $token ); ?>" class="regular-text" placeholder="LONG_LIVED_TOKEN_HERE" />
						<p class="description">Long-lived token (Bearer). Will be stored in options table. Not logged.</p></td>
					</tr>

					<tr>
						<th scope="row"><label for="cf7_kommo_cf7_form_id">CF7 form ID (optional)</label></th>
						<td><input name="<?php echo esc_attr( CF7_KOMMO_OPTION_KEY ); ?>[cf7_form_id]" type="number" id="cf7_kommo_cf7_form_id" value="<?php echo esc_attr( $cf7_form_id ); ?>" class="small-text" /></td>
					</tr>

					<tr>
						<th scope="row"><label for="cf7_kommo_pipeline_id">Pipeline ID (optional)</label></th>
						<td><input name="<?php echo esc_attr( CF7_KOMMO_OPTION_KEY ); ?>[pipeline_id]" type="number" id="cf7_kommo_pipeline_id" value="<?php echo esc_attr( $pipeline_id ); ?>" class="small-text" />
						<p class="description">If empty, lead will be created without pipeline/status.</p></td>
					</tr>

					<tr>
						<th scope="row"><label for="cf7_kommo_status_id">Status ID (optional)</label></th>
						<td><input name="<?php echo esc_attr( CF7_KOMMO_OPTION_KEY ); ?>[status_id]" type="number" id="cf7_kommo_status_id" value="<?php echo esc_attr( $status_id ); ?>" class="small-text" />
						</td>
					</tr>

					<tr>
						<th scope="row">Token status</th>
						<td><?php echo $token ? '<span style="color:green;font-weight:600">Token set</span>' : '<span style="color:red;font-weight:600">Token not set</span>'; ?></td>
					</tr>

					<tr>
						<th scope="row">Last send result</th>
						<td><code><?php echo esc_html( $last_result ); ?></code></td>
					</tr>

					<tr>
						<th scope="row">Last error</th>
						<td><code><?php echo esc_html( $last_error ); ?></code></td>
					</tr>
				</tbody>
			</table>

			<?php submit_button(); ?>
		</form>

		<hr />

		<form method="post">
			<?php wp_nonce_field( 'cf7_kommo_nonce' ); ?>
			<input type="hidden" name="cf7_kommo_action" value="test_connection" />
			<?php submit_button( 'Test connection', 'secondary' ); ?>
		</form>
	</div>
	<?php
}

/**
 * Test connection helper.
 */
function cf7_kommo_test_connection( $options ) {
	$subdomain = isset( $options['subdomain'] ) ? $options['subdomain'] : '';
	$token     = isset( $options['token'] ) ? $options['token'] : '';

	if ( empty( $subdomain ) || empty( $token ) ) {
		return new WP_Error( 'missing', 'Subdomain or token not set' );
	}

	$res = cf7_kommo_request( 'GET', '/api/v4/account', null, $subdomain, $token );

	if ( is_wp_error( $res ) ) {
		return $res;
	}

	// Success if we got a decoded response
	return 'OK';
}

/**
 * Kommo API request wrapper.
 * returns decoded JSON on success, WP_Error on failure.
 */
function cf7_kommo_request( $method, $path, $body = null, $opt_subdomain = '', $opt_token = '' ) {
	$options   = get_option( CF7_KOMMO_OPTION_KEY, array() );
	$subdomain = $opt_subdomain ? $opt_subdomain : ( isset( $options['subdomain'] ) ? $options['subdomain'] : '' );
	$token     = $opt_token ? $opt_token : ( isset( $options['token'] ) ? $options['token'] : '' );

	if ( empty( $subdomain ) || empty( $token ) ) {
		$msg = 'Kommo subdomain or token is not configured';
		cf7_kommo_log( $msg );
		return new WP_Error( 'missing_credentials', $msg );
	}

	// Build candidate base URLs. Accept either a full host (contains a dot) or try
	// common Kommo domains (.amocrm.com then .kommo.com) as fallback.
	$subdomain = rtrim( $subdomain, '.' );
	$candidates = array();

	if ( strpos( $subdomain, '.' ) !== false ) {
		// If user provided a full host (example.com or sub.example.com), allow it.
		if ( 0 === strpos( $subdomain, 'http' ) ) {
			$candidates[] = rtrim( $subdomain, '/' );
		} else {
			$candidates[] = 'https://' . $subdomain;
		}
	} else {
		// Try the common Amocrm domain first, then kommo.com as fallback.
		$candidates[] = sprintf( 'https://%s.amocrm.com', $subdomain );
		$candidates[] = sprintf( 'https://%s.kommo.com', $subdomain );
	}

	$args = array(
		'method'    => strtoupper( $method ),
		'timeout'   => 15,
		'headers'   => array(
			'Authorization' => 'Bearer ' . $token,
			'Content-Type'  => 'application/json',
			'Accept'        => 'application/json',
		),
		'sslverify' => true,
	);

	if ( ! empty( $body ) ) {
		$args['body'] = wp_json_encode( $body );
	}

	$last_error = null;
	$response = null;
	$code = 0;
	$raw = '';

	// Try each candidate base until we succeed or exhaust options.
	foreach ( $candidates as $base ) {
		$url = untrailingslashit( $base ) . $path;
		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			cf7_kommo_log( 'HTTP error: ' . $response->get_error_message() );
			$last_error = $response;
			continue;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );

		// If authorization failed on this host, try next candidate.
		if ( in_array( $code, array( 401, 403 ), true ) ) {
			cf7_kommo_log( sprintf( 'Authorization failed (%d) for host %s', $code, $base ) );
			$last_error = new WP_Error( 'auth', 'Authorization failed (' . $code . ')', array( 'code' => $code ) );
			continue;
		}

		// If we got client or server error, treat as final for this candidate but try others for resilience.
		if ( $code >= 400 ) {
			$body_preview = wp_trim_words( wp_strip_all_tags( $raw ), 50, '...' );
			cf7_kommo_log( sprintf( 'Request %s %s -> %d : %s', strtoupper( $method ), $path, $code, $body_preview ) );
			$last_error = new WP_Error( 'http_error', 'HTTP error: ' . $raw, array( 'code' => $code ) );
			continue;
		}

		// Success for this candidate; break and decode below.
		break;
	}

	if ( is_wp_error( $last_error ) && ( ! $response || is_wp_error( $response ) ) ) {
		return $last_error;
	}

	// Sensitive: never log Authorization token; but log code and truncated body (without token).
	$log_msg = sprintf( 'Request %s %s -> %d', strtoupper( $method ), $path, $code );
	if ( $code >= 400 ) {
		$body_preview = wp_trim_words( wp_strip_all_tags( $raw ), 50, '...' );
		cf7_kommo_log( $log_msg . ' : ' . $body_preview );
	}

	if ( in_array( $code, array( 401, 403 ), true ) ) {
		update_option( 'cf7_kommo_last_error', '[' . current_time( 'mysql' ) . '] Authorization error (' . $code . ')' );
		return new WP_Error( 'auth', 'Authorization failed (' . $code . ')', array( 'code' => $code ) );
	}

	if ( $code >= 400 && $code < 500 ) {
		// return body for debugging (but do not include token)
		update_option( 'cf7_kommo_last_error', '[' . current_time( 'mysql' ) . '] Client error: ' . $raw );
		return new WP_Error( 'client_error', 'Client error: ' . $raw, array( 'code' => $code ) );
	}

	if ( $code >= 500 ) {
		update_option( 'cf7_kommo_last_error', '[' . current_time( 'mysql' ) . '] Server error: ' . $code );
		return new WP_Error( 'server_error', 'Server error: ' . $code );
	}

	$decoded = null;
	if ( ! empty( $raw ) ) {
		$decoded = json_decode( $raw, true );
		if ( null === $decoded && json_last_error() !== JSON_ERROR_NONE ) {
			// if not JSON, return raw
			return $raw;
		}
	}

	return $decoded;
}

/**
 * Logging helper  writes to error_log with prefix, never include token.
 */
function cf7_kommo_log( $message ) {
	if ( is_array( $message ) || is_object( $message ) ) {
		$message = print_r( $message, true );
	}
	@error_log( CF7_KOMMO_LOG_PREFIX . ' ' . $message );
}

/**
 * Normalize phone: strip spaces, parentheses, dashes; retain leading + if present.
 */
function cf7_kommo_normalize_phone( $phone ) {
	if ( empty( $phone ) ) {
		return '';
	}
	$phone = trim( $phone );
	$has_plus = strpos( $phone, '+' ) === 0;
	// keep digits only
	$digits = preg_replace( '/[^0-9]/', '', $phone );
	if ( $has_plus && $digits ) {
		return '+' . $digits;
	}
	return $digits;
}

/**
 * Find contact by phone (returns contact array or null)
 */
function cf7_kommo_find_contact_by_phone( $phone ) {
	if ( empty( $phone ) ) {
		return null;
	}
	$norm = cf7_kommo_normalize_phone( $phone );
	if ( empty( $norm ) ) {
		return null;
	}

	// search by query - Kommo will search across phones/emails/names
	$res = cf7_kommo_request( 'GET', '/api/v4/contacts?query=' . rawurlencode( $norm ) );
	if ( is_wp_error( $res ) ) {
		return null;
	}

	if ( empty( $res['_embedded']['contacts'] ) ) {
		return null;
	}

	foreach ( $res['_embedded']['contacts'] as $contact ) {
		// try to match phone in contact's custom_fields_values
		if ( ! empty( $contact['custom_fields_values'] ) ) {
			foreach ( $contact['custom_fields_values'] as $cf ) {
				// PHONE fields often have 'field_code' => 'PHONE'
				if ( isset( $cf['field_code'] ) && strtoupper( $cf['field_code'] ) === 'PHONE' ) {
					if ( ! empty( $cf['values'] ) ) {
						foreach ( $cf['values'] as $val ) {
							$val_norm = cf7_kommo_normalize_phone( $val['value'] ?? '' );
							if ( $val_norm && ( $val_norm === $norm || ( $norm && strpos( $val_norm, $norm ) !== false ) ) ) {
								return $contact;
							}
						}
					}
				}
			}
		}
		// fallback: match by query may already be accurate - use first contact
		return $contact;
	}

	return null;
}

/**
 * Find contact by email (returns contact array or null)
 */
function cf7_kommo_find_contact_by_email( $email ) {
	if ( empty( $email ) ) {
		return null;
	}
	$email = trim( strtolower( $email ) );

	$res = cf7_kommo_request( 'GET', '/api/v4/contacts?query=' . rawurlencode( $email ) );
	if ( is_wp_error( $res ) ) {
		return null;
	}

	if ( empty( $res['_embedded']['contacts'] ) ) {
		return null;
	}

	foreach ( $res['_embedded']['contacts'] as $contact ) {
		if ( ! empty( $contact['custom_fields_values'] ) ) {
			foreach ( $contact['custom_fields_values'] as $cf ) {
				if ( isset( $cf['field_code'] ) && strtoupper( $cf['field_code'] ) === 'EMAIL' ) {
					if ( ! empty( $cf['values'] ) ) {
						foreach ( $cf['values'] as $val ) {
							if ( isset( $val['value'] ) && strtolower( $val['value'] ) === $email ) {
								return $contact;
							}
						}
					}
				}
			}
		}
		// fallback: return first contact
		return $contact;
	}

	return null;
}

/**
 * Create contact. Returns contact array or WP_Error.
 */
function cf7_kommo_create_contact( $name = '', $phone = '', $email = '' ) {
	$body = array();

	$item = array(
		'name' => $name ? $name : ( $email ? $email : 'Contact' ),
	);

	$custom = array();

	if ( ! empty( $phone ) ) {
		$custom[] = array(
			'field_code' => 'PHONE',
			'values'     => array(
				array( 'value' => $phone ),
			),
		);
	}

	if ( ! empty( $email ) ) {
		$custom[] = array(
			'field_code' => 'EMAIL',
			'values'     => array(
				array( 'value' => $email ),
			),
		);
	}

	if ( ! empty( $custom ) ) {
		$item['custom_fields_values'] = $custom;
	}

	$body[] = $item;

	$res = cf7_kommo_request( 'POST', '/api/v4/contacts', $body );

	if ( is_wp_error( $res ) ) {
		return $res;
	}

	// API returns _embedded.contacts
	if ( ! empty( $res['_embedded']['contacts'][0] ) ) {
		return $res['_embedded']['contacts'][0];
	}

	return new WP_Error( 'create_failed', 'Contact creation failed', $res );
}

/**
 * Update contact - accepts id and associative fields (name, phone, email). Returns contact array or WP_Error.
 */
function cf7_kommo_update_contact( $contact_id, $name = '', $phone = '', $email = '' ) {
	if ( empty( $contact_id ) ) {
		return new WP_Error( 'missing_id', 'Contact ID required' );
	}

	$item = array( 'id' => intval( $contact_id ) );

	if ( ! empty( $name ) ) {
		$item['name'] = $name;
	}

	$custom = array();

	if ( ! empty( $phone ) ) {
		$custom[] = array(
			'field_code' => 'PHONE',
			'values'     => array(
				array( 'value' => $phone ),
			),
		);
	}

	if ( ! empty( $email ) ) {
		$custom[] = array(
			'field_code' => 'EMAIL',
			'values'     => array(
				array( 'value' => $email ),
			),
		);
	}

	if ( ! empty( $custom ) ) {
		$item['custom_fields_values'] = $custom;
	}

	$body = array( $item );

	$res = cf7_kommo_request( 'PATCH', '/api/v4/contacts', $body );

	if ( is_wp_error( $res ) ) {
		return $res;
	}

	// Return updated contact if present
	if ( ! empty( $res['_embedded']['contacts'][0] ) ) {
		return $res['_embedded']['contacts'][0];
	}

	return $res;
}

/**
 * Create lead and link to contact. Returns lead array or WP_Error.
 * pipeline_id/status_id optional.
 */
function cf7_kommo_create_lead_with_contact( $contact_id, $lead_name = '', $pipeline_id = 0, $status_id = 0 ) {
	if ( empty( $lead_name ) ) {
		$lead_name = 'Lead from website';
	}

	$item = array(
		'name' => $lead_name,
	);

	if ( intval( $pipeline_id ) ) {
		$item['pipeline_id'] = intval( $pipeline_id );
	}
	if ( intval( $status_id ) ) {
		$item['status_id'] = intval( $status_id );
	}

	// link contact
	if ( $contact_id ) {
		$item['_embedded'] = array( 'contacts' => array( array( 'id' => intval( $contact_id ) ) ) );
	}

	$body = array( $item );
	$res  = cf7_kommo_request( 'POST', '/api/v4/leads', $body );

	if ( is_wp_error( $res ) ) {
		return $res;
	}
	if ( ! empty( $res['_embedded']['leads'][0] ) ) {
		return $res['_embedded']['leads'][0];
	}

	return new WP_Error( 'lead_create_failed', 'Lead creation failed', $res );
}

/**
 * Add note to lead.
 */
function cf7_kommo_add_note_to_lead( $lead_id, $text ) {
	if ( empty( $lead_id ) || empty( $text ) ) {
		return new WP_Error( 'missing', 'Lead ID or text missing' );
	}

	$note = array(
		array(
			'element_id'   => intval( $lead_id ),
			'element_type' => 'lead',
			'note_type'    => 'common',
			'text'         => $text,
		),
	);

	$res = cf7_kommo_request( 'POST', '/api/v4/leads/notes', $note );

	if ( is_wp_error( $res ) ) {
		return $res;
	}

	return $res;
}

/**
 * Primary CF7 hook: on mail sent
 */
add_action( 'wpcf7_mail_sent', 'cf7_kommo_on_mail_sent' );
function cf7_kommo_on_mail_sent( $contact_form ) {
	// keep failure silent for visitors; log for admin
	try {
		$options = get_option( CF7_KOMMO_OPTION_KEY, array() );
		$config_form_id = isset( $options['cf7_form_id'] ) ? intval( $options['cf7_form_id'] ) : 0;

		$form_id = method_exists( $contact_form, 'id' ) ? intval( $contact_form->id() ) : 0;

		// If configured to only run for a specific CF7 form, enforce it
		if ( $config_form_id && $config_form_id !== $form_id ) {
			return;
		}

		$submission = WPCF7_Submission::get_instance();
		if ( ! $submission ) {
			cf7_kommo_log( 'No WPCF7_Submission instance' );
			return;
		}

		$posted = $submission->get_posted_data();
		if ( empty( $posted ) || ! is_array( $posted ) ) {
			cf7_kommo_log( 'No posted data' );
			return;
		}

		// Map expected fields (with fallback for message field names)
		$name  = isset( $posted['your-name'] ) ? trim( $posted['your-name'] ) : '';
		$email = isset( $posted['your-email'] ) ? trim( $posted['your-email'] ) : '';
		$phone = isset( $posted['your-phone'] ) ? trim( $posted['your-phone'] ) : '';

		// message may be named differently in CF7; check common keys first
		$message = '';
		$candidate_keys = array( 'your-message', 'message', 'msg', 'comment', 'comments', 'textarea', 'your-message-2', 'message-1' );
		foreach ( $candidate_keys as $k ) {
			if ( isset( $posted[ $k ] ) && is_string( $posted[ $k ] ) && trim( $posted[ $k ] ) !== '' ) {
				$message = trim( $posted[ $k ] );
				break;
			}
		}

		// If still empty, assemble message from any other posted fields (exclude name/email/phone/UTM and CF7 meta)
		if ( $message === '' ) {
			$skip = array( 'your-name', 'your-email', 'your-phone', 'utm_source', 'utm_medium', 'utm_campaign', '_wpcf7', '_wpcf7_version', '_wpcf7_locale', '_wpcf7_unit_tag', '_wpcf7_container_post', '_wpcf7_is_ajax_request' );
			$parts = array();
			foreach ( $posted as $k => $v ) {
				if ( in_array( $k, $skip, true ) ) {
					continue;
				}
				if ( is_array( $v ) ) {
					continue;
				}
				$val = trim( $v );
				if ( $val === '' ) {
					continue;
				}
				$parts[] = $k . ': ' . $val;
			}
			if ( ! empty( $parts ) ) {
				$message = implode( "\n", $parts );
			} else {
				// log keys for diagnosis (not values)
				cf7_kommo_log( 'No message field found; posted keys: ' . wp_json_encode( array_keys( $posted ) ) );
			}
		}

		// UTM support optional
		$utm_source   = isset( $posted['utm_source'] ) ? trim( $posted['utm_source'] ) : '';
		$utm_medium   = isset( $posted['utm_medium'] ) ? trim( $posted['utm_medium'] ) : '';
		$utm_campaign = isset( $posted['utm_campaign'] ) ? trim( $posted['utm_campaign'] ) : '';

		// page url from CF7 submission meta
		$page_url = $submission->get_meta( 'url' );
		if ( empty( $page_url ) ) {
			$page_url = ( isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '' );
		}

		// Normalize phone
		$norm_phone = cf7_kommo_normalize_phone( $phone );

		// Find existing contact
		$contact = null;
		if ( ! empty( $norm_phone ) ) {
			$contact = cf7_kommo_find_contact_by_phone( $norm_phone );
		}
		if ( ! $contact && ! empty( $email ) ) {
			$contact = cf7_kommo_find_contact_by_email( $email );
		}

		// If found - update missing fields; otherwise create contact
		if ( $contact ) {
			$contact_id = isset( $contact['id'] ) ? intval( $contact['id'] ) : 0;
			$needs_update = false;
			// check existing phones/emails, if missing add them
			$has_email = false;
			$has_phone = false;
			if ( ! empty( $contact['custom_fields_values'] ) ) {
				foreach ( $contact['custom_fields_values'] as $cfv ) {
					if ( isset( $cfv['field_code'] ) && strtoupper( $cfv['field_code'] ) === 'EMAIL' ) {
						if ( ! empty( $cfv['values'] ) ) {
							foreach ( $cfv['values'] as $v ) {
								if ( isset( $v['value'] ) && strtolower( $v['value'] ) === strtolower( $email ) ) {
									$has_email = true;
								}
							}
						}
					}
					if ( isset( $cfv['field_code'] ) && strtoupper( $cfv['field_code'] ) === 'PHONE' ) {
						if ( ! empty( $cfv['values'] ) ) {
							foreach ( $cfv['values'] as $v ) {
								$val_norm = cf7_kommo_normalize_phone( $v['value'] ?? '' );
								if ( $val_norm && $norm_phone && $val_norm === $norm_phone ) {
									$has_phone = true;
								}
							}
						}
					}
				}
			}
			if ( ! $has_email && ! empty( $email ) ) {
				$needs_update = true;
			}
			if ( ! $has_phone && ! empty( $norm_phone ) ) {
				$needs_update = true;
			}
			if ( $needs_update ) {
				$update_res = cf7_kommo_update_contact( $contact_id, $name, $norm_phone, $email );
				if ( is_wp_error( $update_res ) ) {
					cf7_kommo_log( 'Contact update failed: ' . $update_res->get_error_message() );
				} else {
					cf7_kommo_log( 'Contact updated: ' . ( isset( $update_res['id'] ) ? $update_res['id'] : 'unknown' ) );
					$contact = $update_res;
				}
			}
		} else {
			$create_res = cf7_kommo_create_contact( $name, $norm_phone, $email );
			if ( is_wp_error( $create_res ) ) {
				cf7_kommo_log( 'Contact creation failed: ' . $create_res->get_error_message() );
				update_option( 'cf7_kommo_last_error', '[' . current_time( 'mysql' ) . '] Contact creation failed: ' . $create_res->get_error_message() );
				return;
			}
			$contact = $create_res;
			cf7_kommo_log( 'Contact created: ' . ( isset( $contact['id'] ) ? $contact['id'] : 'unknown' ) );
		}

		$contact_id = isset( $contact['id'] ) ? intval( $contact['id'] ) : 0;

		// Prepare lead title and source meta
		$site_host = parse_url( home_url(), PHP_URL_HOST );
		$lead_name = sprintf( 'Website: %s | Form: CF7 | %s', $site_host, $page_url ? $page_url : 'no-page' );

		$pipeline_id = isset( $options['pipeline_id'] ) ? intval( $options['pipeline_id'] ) : 0;
		$status_id   = isset( $options['status_id'] ) ? intval( $options['status_id'] ) : 0;

		$lead_res = cf7_kommo_create_lead_with_contact( $contact_id, $lead_name, $pipeline_id, $status_id );
		if ( is_wp_error( $lead_res ) ) {
			cf7_kommo_log( 'Lead creation failed: ' . $lead_res->get_error_message() );
			update_option( 'cf7_kommo_last_error', '[' . current_time( 'mysql' ) . '] Lead creation failed: ' . $lead_res->get_error_message() );
			return;
		}
		$lead_id = isset( $lead_res['id'] ) ? intval( $lead_res['id'] ) : 0;
		cf7_kommo_log( 'Lead created: ' . $lead_id );

		// Compose note: include message, UTM, page URL and source tag
		$note_parts = array();
		if ( ! empty( $message ) ) {
			$note_parts[] = "Message:\n" . wp_strip_all_tags( $message );
		}
		$utm_line = array();
		if ( $utm_source ) {
			$utm_line[] = 'utm_source=' . $utm_source;
		}
		if ( $utm_medium ) {
			$utm_line[] = 'utm_medium=' . $utm_medium;
		}
		if ( $utm_campaign ) {
			$utm_line[] = 'utm_campaign=' . $utm_campaign;
		}
		if ( $utm_line ) {
			$note_parts[] = 'UTM: ' . implode( ', ', $utm_line );
		}
		if ( $page_url ) {
			$note_parts[] = 'Page: ' . $page_url;
		}
		$note_parts[] = 'Source: Website: ' . $site_host . ' | Form: CF7';
		$note_text = implode( "\n\n", $note_parts );

		$note_res = cf7_kommo_add_note_to_lead( $lead_id, $note_text );
		if ( is_wp_error( $note_res ) ) {
			cf7_kommo_log( 'Note creation failed: ' . $note_res->get_error_message() );
			update_option( 'cf7_kommo_last_error', '[' . current_time( 'mysql' ) . '] Note creation failed: ' . $note_res->get_error_message() );
		} else {
			cf7_kommo_log( 'Note added to lead: ' . $lead_id );
		}

		// success - record last send
		$success_msg = '[' . current_time( 'mysql' ) . '] Sent: contact_id=' . $contact_id . ' lead_id=' . $lead_id;
		update_option( 'cf7_kommo_last_result', $success_msg );
		update_option( 'cf7_kommo_last_error', '' );
	} catch ( Exception $e ) {
		cf7_kommo_log( 'Exception in mail_sent handler: ' . $e->getMessage() );
	}
}

/**
 * Helper: untrailingslashit (used earlier)
 */
if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( $string ) {
		return rtrim( $string, '/\\' );
	}
}

/**
 * Activation: ensure options exist
 */
register_activation_hook( __FILE__, 'cf7_kommo_activate' );
function cf7_kommo_activate() {
	$defaults = array(
		'subdomain'   => '',
		'token'       => '',
		'cf7_form_id' => 0,
		'pipeline_id' => 0,
		'status_id'   => 0,
	);
	add_option( CF7_KOMMO_OPTION_KEY, $defaults );
	add_option( 'cf7_kommo_last_result', '' );
	add_option( 'cf7_kommo_last_error', '' );
}

/**
 * Deactivation cleanup (do not delete options to avoid data loss).
 */
register_deactivation_hook( __FILE__, 'cf7_kommo_deactivate' );
function cf7_kommo_deactivate() {
	// noop
}

