<?php
/**
 * WordPress admin screens: Social Plan → Start, People, Notifications,
 * Settings, Claude & data.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MSP_Admin {

	const PAGE = 'msp';

	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		foreach ( array( 'save_person', 'remove_person', 'resend_login', 'save_notifications', 'save_settings', 'test_email', 'test_whatsapp', 'send_now', 'import_bundle' ) as $a ) {
			add_action( 'admin_post_msp_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
		add_filter( 'plugin_action_links_' . plugin_basename( MSP_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">Set up</a>', '<a href="' . esc_url( MSP_App::url() ) . '">Open the plan</a>' );
		return $links;
	}

	public static function menu() {
		add_menu_page( 'Social Plan', 'Social Plan', MSP_Roles::TEAM_CAP, self::PAGE, array( __CLASS__, 'render' ), 'dashicons-calendar-alt', 3 );
	}

	private static function url( $tab = '', $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE, 'tab' => $tab ), $args ), admin_url( 'admin.php' ) );
	}

	private static function done( $tab, $msg, $type = 'success' ) {
		wp_safe_redirect( self::url( $tab, array( 'msp_msg' => rawurlencode( $msg ), 'msp_type' => $type ) ) );
		exit;
	}

	private static function check( $action, $cap = 'manage_options' ) {
		if ( ! current_user_can( $cap ) ) {
			wp_die( 'You are not allowed to do this.', 403 );
		}
		check_admin_referer( 'msp_' . $action );
	}

	// ------------------------------------------------------------------ render

	public static function render() {
		$tabs = array(
			''              => 'Start',
			'people'        => 'People',
			'notifications' => 'Notifications',
			'settings'      => 'Settings',
			'data'          => 'Claude & data',
		);
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = '';
		}
		echo '<div class="wrap msp-admin"><h1 style="display:flex;align-items:center;gap:12px">Social Plan <a class="page-title-action" href="' . esc_url( MSP_App::url() ) . '" target="_blank" rel="noopener">Open the plan ↗</a></h1>';
		if ( isset( $_GET['msp_msg'] ) ) { // phpcs:ignore
			$type = isset( $_GET['msp_type'] ) && 'error' === $_GET['msp_type'] ? 'error' : 'success'; // phpcs:ignore
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( wp_unslash( $_GET['msp_msg'] ) ) . '</p></div>'; // phpcs:ignore
		}
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $label ) {
			echo '<a class="nav-tab' . ( $k === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $k ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav><div style="max-width:960px;margin-top:18px">';
		echo '<style>.msp-admin .card{max-width:none;padding:16px 20px;margin:0 0 16px}.msp-admin table.form-table th{width:220px}.msp-admin code{font-size:12px}.msp-ok{color:#1a7f37}.msp-bad{color:#b32d2e}</style>';
		switch ( $tab ) {
			case 'people':
				self::tab_people();
				break;
			case 'notifications':
				self::tab_notifications();
				break;
			case 'settings':
				self::tab_settings();
				break;
			case 'data':
				self::tab_data();
				break;
			default:
				self::tab_start();
		}
		echo '</div></div>';
	}

	private static function form_open( $action ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="msp_' . esc_attr( $action ) . '">';
		wp_nonce_field( 'msp_' . $action );
	}

	// ------------------------------------------------------------------ Start

	private static function tab_start() {
		$o       = MSP_Options::all();
		$clients = MSP_Store::clients();
		$people  = count( get_users( array( 'role' => MSP_Roles::CLIENT_ROLE, 'fields' => 'ID' ) ) );
		$team    = count( get_users( array( 'capability' => MSP_Roles::TEAM_CAP, 'fields' => 'ID' ) ) );
		$smtp    = has_action( 'phpmailer_init' ) || defined( 'WPMS_ON' ) || class_exists( 'WPMailSMTP\\Core' ) || class_exists( 'FluentMail\\App\\App' ) || class_exists( 'PostmanOptions' );
		$checks  = array(
			array( (bool) get_option( 'permalink_structure' ) || $o['app_on_front'], 'Pretty links are on', 'Settings → Permalinks: choose "Post name" so the plan opens at ' . MSP_App::url() . '.' ),
			array( is_ssl(), 'The site uses HTTPS', 'Turn on SSL for this domain in Hostinger (hPanel → Security → SSL).' ),
			array( count( $clients ) > 0, count( $clients ) . ' client(s) in the plan', 'Open the plan and add a client, load the sample, or ask Claude to run /setup-client.' ),
			array( $team > 0, $team . ' team member(s)', 'Add your team under People.' ),
			array( $people > 0, $people . ' client login(s)', 'Add a login for each client contact under People.' ),
			array( $smtp, 'Email goes out through SMTP', 'Install "WP Mail SMTP" and connect your Hostinger mailbox so emails don\'t land in spam.' ),
			array( 'none' !== $o['wa_provider'], 'WhatsApp is connected', 'Optional: connect WhatsApp under Notifications.' ),
			array( ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ), 'Updates are sent on a schedule (WP-Cron)', 'If you disable WP-Cron, add a Hostinger cron job that opens ' . site_url( 'wp-cron.php' ) . ' every 5 minutes.' ),
		);
		echo '<div class="card"><h2>Your plan lives at</h2><p style="font-size:16px"><a href="' . esc_url( MSP_App::url() ) . '" target="_blank" rel="noopener"><b>' . esc_html( MSP_App::url() ) . '</b></a></p><p>Your team and your clients log in there with their own accounts. The team sees every client; each client sees only their own plans, and only posts you have sent for approval.</p></div>';
		echo '<div class="card"><h2>Setup checklist</h2><table class="widefat striped"><tbody>';
		foreach ( $checks as $c ) {
			echo '<tr><td style="width:28px">' . ( $c[0] ? '<span class="msp-ok dashicons dashicons-yes-alt"></span>' : '<span class="msp-bad dashicons dashicons-warning"></span>' ) . '</td><td><b>' . esc_html( $c[1] ) . '</b>' . ( $c[0] ? '' : '<br><span class="description">' . esc_html( $c[2] ) . '</span>' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		echo '<div class="card"><h2>How the month works</h2><ol>'
			. '<li><b>Plan:</b> Claude plans the month (or your team adds posts on the page). Posts start as drafts: clients can\'t see them.</li>'
			. '<li><b>Send:</b> press <i>Send for approval</i>. The client gets one email/WhatsApp: "18 posts ready for review".</li>'
			. '<li><b>Review:</b> the client approves or asks for changes. Your team gets one digest and sees it in the Requests inbox.</li>'
			. '<li><b>Revise:</b> fix the posts (or ask Claude to run /revise) and mark requests resolved. The client hears "changes made".</li>'
			. '<li><b>Export & schedule:</b> Export approved → Planoly / Meta Business Suite / Buffer, auto-post off. Mark scheduled: the client is told when each post goes live.</li>'
			. '</ol></div>';
	}

	// ------------------------------------------------------------------ People

	private static function tab_people() {
		$clients = MSP_Store::clients();
		$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore
		$edit    = $edit_id ? get_userdata( $edit_id ) : null;

		$team_users   = get_users( array( 'capability' => MSP_Roles::TEAM_CAP ) );
		$client_users = get_users( array( 'role' => MSP_Roles::CLIENT_ROLE ) );

		echo '<div class="card"><h2>Team</h2><p class="description">Everyone here sees all clients and can edit plans. Administrators and Editors are included automatically.</p>';
		self::people_table( $team_users, $clients, 'team' );
		echo '</div><div class="card"><h2>Client logins</h2><p class="description">Each person sees only the clients ticked for them, and only posts that were sent for approval.</p>';
		self::people_table( $client_users, $clients, 'client' );
		echo '</div>';

		$is_client = $edit && in_array( MSP_Roles::CLIENT_ROLE, (array) $edit->roles, true );
		$linked    = $edit ? MSP_Roles::client_ids( $edit->ID ) : array();
		echo '<div class="card" id="person"><h2>' . ( $edit ? 'Edit ' . esc_html( MSP_Roles::display_name( $edit->ID ) ) : 'Add a person' ) . '</h2>';
		self::form_open( 'save_person' );
		if ( $edit ) {
			echo '<input type="hidden" name="user_id" value="' . (int) $edit->ID . '">';
		}
		$val = function ( $k ) use ( $edit ) {
			if ( ! $edit ) {
				return '';
			}
			switch ( $k ) {
				case 'name':
					return MSP_Roles::display_name( $edit->ID );
				case 'email':
					return $edit->user_email;
				default:
					return (string) get_user_meta( $edit->ID, $k, true );
			}
		};
		echo '<table class="form-table"><tbody>';
		echo '<tr><th><label for="msp-name">Name</label></th><td><input class="regular-text" id="msp-name" name="name" required value="' . esc_attr( $val( 'name' ) ) . '"></td></tr>';
		echo '<tr><th><label for="msp-email">Email</label></th><td><input class="regular-text" type="email" id="msp-email" name="email" required value="' . esc_attr( $val( 'email' ) ) . '"' . ( $edit ? ' readonly' : '' ) . '>' . ( $edit ? '' : '<p class="description">They get an email to set their password.</p>' ) . '</td></tr>';
		echo '<tr><th><label for="msp-wa">WhatsApp number</label></th><td><input class="regular-text" id="msp-wa" name="whatsapp" placeholder="+91 98xxxxxxxx" value="' . esc_attr( $val( 'msp_whatsapp' ) ) . '"><p class="description">Optional. Used only when WhatsApp is connected under Notifications.</p></td></tr>';
		if ( ! $edit || $is_client || ! MSP_Roles::is_team( $edit->ID ) ) {
			echo '<tr><th>Role</th><td><label><input type="radio" name="role" value="client"' . checked( ! $edit || $is_client, true, false ) . '> Client</label> &nbsp; <label><input type="radio" name="role" value="team"' . checked( $edit && ! $is_client, true, false ) . '> Team member</label></td></tr>';
		} else {
			$names = wp_roles()->role_names;
			echo '<tr><th>Role</th><td>Team (' . esc_html( implode( ', ', array_map( function ( $r ) use ( $names ) { return isset( $names[ $r ] ) ? translate_user_role( $names[ $r ] ) : $r; }, (array) $edit->roles ) ) ) . ')<input type="hidden" name="role" value="keep"></td></tr>';
		}
		echo '<tr><th>Clients they can see</th><td>';
		if ( ! $clients ) {
			echo '<span class="description">No clients yet. Add one on the plan page first.</span>';
		}
		foreach ( $clients as $id => $c ) {
			echo '<label style="display:block;margin:2px 0"><input type="checkbox" name="clients[]" value="' . esc_attr( $id ) . '"' . checked( in_array( $id, $linked, true ), true, false ) . '> ' . esc_html( isset( $c['name'] ) ? $c['name'] : $id ) . ' <span class="description">' . esc_html( isset( $c['handle'] ) ? $c['handle'] : '' ) . '</span></label>';
		}
		echo '<p class="description">For clients only. Team members see every client.</p></td></tr>';
		$ne = $edit ? get_user_meta( $edit->ID, 'msp_notify_email', true ) : '';
		$nw = $edit ? get_user_meta( $edit->ID, 'msp_notify_whatsapp', true ) : '';
		$nt = $edit ? get_user_meta( $edit->ID, 'msp_notify', true ) : '';
		echo '<tr><th>Send updates</th><td><label><input type="checkbox" name="notify_email" value="1"' . checked( '0' !== (string) $ne, true, false ) . '> by email</label> &nbsp; <label><input type="checkbox" name="notify_whatsapp" value="1"' . checked( '0' !== (string) $nw, true, false ) . '> by WhatsApp</label>'
			. '<br><label><input type="checkbox" name="notify_team" value="1"' . checked( '0' !== (string) $nt, true, false ) . '> Team members: send me client activity (approvals, change requests)</label></td></tr>';
		echo '</tbody></table>';
		submit_button( $edit ? 'Save' : 'Add person and send login email' );
		echo '</form></div>';
	}

	private static function people_table( array $users, array $clients, $kind ) {
		if ( ! $users ) {
			echo '<p><i>Nobody yet.</i></p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>Name</th><th>Email</th><th>WhatsApp</th>' . ( 'client' === $kind ? '<th>Clients</th>' : '' ) . '<th>Updates</th><th></th></tr></thead><tbody>';
		foreach ( $users as $u ) {
			$names = array();
			foreach ( MSP_Roles::client_ids( $u->ID ) as $cid ) {
				$names[] = isset( $clients[ $cid ]['name'] ) ? $clients[ $cid ]['name'] : $cid;
			}
			$up = array();
			if ( '0' !== (string) get_user_meta( $u->ID, 'msp_notify_email', true ) ) {
				$up[] = 'email';
			}
			if ( get_user_meta( $u->ID, 'msp_whatsapp', true ) && '0' !== (string) get_user_meta( $u->ID, 'msp_notify_whatsapp', true ) ) {
				$up[] = 'WhatsApp';
			}
			if ( 'team' === $kind && '0' === (string) get_user_meta( $u->ID, 'msp_notify', true ) ) {
				$up = array( 'off' );
			}
			echo '<tr><td><b>' . esc_html( MSP_Roles::display_name( $u->ID ) ) . '</b></td><td>' . esc_html( $u->user_email ) . '</td><td>' . esc_html( (string) get_user_meta( $u->ID, 'msp_whatsapp', true ) ) . '</td>'
				. ( 'client' === $kind ? '<td>' . esc_html( $names ? implode( ', ', $names ) : '—' ) . '</td>' : '' )
				. '<td>' . esc_html( $up ? implode( ', ', $up ) : 'none' ) . '</td><td style="white-space:nowrap">'
				. '<a class="button button-small" href="' . esc_url( self::url( 'people', array( 'edit' => $u->ID ) ) . '#person' ) . '">Edit</a> ';
			if ( current_user_can( 'manage_options' ) ) {
				echo '<a class="button button-small" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=msp_resend_login&user_id=' . $u->ID ), 'msp_resend_login' ) ) . '">Resend login</a> ';
				if ( $u->ID !== get_current_user_id() && ! user_can( $u->ID, 'manage_options' ) ) {
					echo '<a class="button button-small button-link-delete" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=msp_remove_person&user_id=' . $u->ID ), 'msp_remove_person' ) ) . '" onclick="return confirm(\'Remove this person\\\'s access to the Social Plan? Their WordPress account is kept but can no longer open the plan.\')">Remove access</a>';
				}
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	public static function handle_save_person() {
		self::check( 'save_person', 'manage_options' );
		$p       = wp_unslash( $_POST ); // phpcs:ignore
		$name    = sanitize_text_field( isset( $p['name'] ) ? $p['name'] : '' );
		$email   = sanitize_email( isset( $p['email'] ) ? $p['email'] : '' );
		$role    = isset( $p['role'] ) ? sanitize_key( $p['role'] ) : 'client';
		$uid     = isset( $p['user_id'] ) ? absint( $p['user_id'] ) : 0;
		$valid   = array_keys( MSP_Store::clients() );
		$clients = array_values( array_intersect( isset( $p['clients'] ) ? array_map( 'sanitize_key', (array) $p['clients'] ) : array(), $valid ) );
		$wa      = preg_replace( '/[^\d+]/', '', isset( $p['whatsapp'] ) ? (string) $p['whatsapp'] : '' );
		if ( '' === $name ) {
			self::done( 'people', 'Please enter a name.', 'error' );
		}
		$new = false;
		if ( ! $uid ) {
			if ( ! is_email( $email ) ) {
				self::done( 'people', 'Please enter a valid email address.', 'error' );
			}
			$existing = get_user_by( 'email', $email );
			if ( $existing ) {
				$uid = $existing->ID;
			} else {
				$login = sanitize_user( current( explode( '@', $email ) ), true );
				$base  = $login ? $login : 'user';
				$i     = 1;
				while ( username_exists( $login ) ) {
					$login = $base . ( ++$i );
				}
				$parts = explode( ' ', $name, 2 );
				$uid   = wp_insert_user(
					array(
						'user_login'   => $login,
						'user_email'   => $email,
						'user_pass'    => wp_generate_password( 24 ),
						'display_name' => $name,
						'first_name'   => $parts[0],
						'last_name'    => isset( $parts[1] ) ? $parts[1] : '',
						'role'         => 'team' === $role ? MSP_Roles::TEAM_ROLE : MSP_Roles::CLIENT_ROLE,
					)
				);
				if ( is_wp_error( $uid ) ) {
					self::done( 'people', $uid->get_error_message(), 'error' );
				}
				$new = true;
			}
		}
		$user = get_userdata( $uid );
		if ( ! $user ) {
			self::done( 'people', 'That person no longer exists.', 'error' );
		}
		if ( ! $new ) {
			$parts = explode( ' ', $name, 2 );
			wp_update_user( array( 'ID' => $uid, 'display_name' => $name, 'first_name' => $parts[0], 'last_name' => isset( $parts[1] ) ? $parts[1] : '' ) );
			if ( ! user_can( $uid, 'manage_options' ) && ! user_can( $uid, 'edit_others_posts' ) ) {
				if ( 'team' === $role ) {
					$user->remove_role( MSP_Roles::CLIENT_ROLE );
					$user->add_role( MSP_Roles::TEAM_ROLE );
				} elseif ( 'client' === $role ) {
					$user->remove_role( MSP_Roles::TEAM_ROLE );
					$user->add_role( MSP_Roles::CLIENT_ROLE );
				}
			}
		}
		MSP_Roles::set_client_ids( $uid, $clients );
		update_user_meta( $uid, 'msp_whatsapp', $wa );
		update_user_meta( $uid, 'msp_notify_email', empty( $p['notify_email'] ) ? '0' : '1' );
		update_user_meta( $uid, 'msp_notify_whatsapp', empty( $p['notify_whatsapp'] ) ? '0' : '1' );
		update_user_meta( $uid, 'msp_notify', empty( $p['notify_team'] ) ? '0' : '1' );
		if ( $new ) {
			wp_new_user_notification( $uid, null, 'user' );
			self::done( 'people', sprintf( '%s was added and has been emailed a link to set their password. They log in at %s.', $name, MSP_App::url() ) );
		}
		self::done( 'people', 'Saved.' );
	}

	public static function handle_remove_person() {
		self::check( 'remove_person', 'manage_options' );
		$uid  = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0; // phpcs:ignore
		$user = $uid ? get_userdata( $uid ) : null;
		if ( ! $user || user_can( $uid, 'manage_options' ) || get_current_user_id() === $uid ) {
			self::done( 'people', 'That person can\'t be removed here.', 'error' );
		}
		$user->remove_role( MSP_Roles::CLIENT_ROLE );
		$user->remove_role( MSP_Roles::TEAM_ROLE );
		if ( ! $user->roles ) {
			$user->add_role( 'subscriber' );
		}
		delete_user_meta( $uid, 'msp_client_ids' );
		self::done( 'people', 'Access removed.' );
	}

	public static function handle_resend_login() {
		self::check( 'resend_login', 'manage_options' );
		$uid = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0; // phpcs:ignore
		if ( ! get_userdata( $uid ) ) {
			self::done( 'people', 'That person no longer exists.', 'error' );
		}
		wp_new_user_notification( $uid, null, 'user' );
		self::done( 'people', 'A new set-password email is on its way.' );
	}

	// ------------------------------------------------------------------ Notifications

	private static function tab_notifications() {
		$o = MSP_Options::all();
		self::form_open( 'save_notifications' );
		echo '<div class="card"><h2>Email</h2><table class="form-table"><tbody>';
		echo '<tr><th>Send email updates</th><td><label><input type="checkbox" name="email_enabled" value="1"' . checked( $o['email_enabled'], 1, false ) . '> On</label></td></tr>';
		echo '<tr><th><label for="efn">From name</label></th><td><input class="regular-text" id="efn" name="email_from_name" value="' . esc_attr( $o['email_from_name'] ) . '"></td></tr>';
		echo '<tr><th><label for="ef">From address</label></th><td><input class="regular-text" type="email" id="ef" name="email_from" value="' . esc_attr( $o['email_from'] ) . '" placeholder="hello@finomes.com"><p class="description">Use a mailbox on your own domain (create it in Hostinger → Emails). Leave empty to use the site default.</p></td></tr>';
		echo '<tr><th><label for="ti">Team inbox</label></th><td><input class="regular-text" type="email" id="ti" name="team_inbox" value="' . esc_attr( $o['team_inbox'] ) . '"><p class="description">Optional shared address that also gets client activity.</p></td></tr>';
		echo '<tr><th><label for="dm">Collect updates for</label></th><td><input type="number" min="0" max="60" id="dm" name="digest_minutes" value="' . esc_attr( $o['digest_minutes'] ) . '" style="width:70px"> minutes <p class="description">Changes made within this window go out as one message, so "Send for approval" on 18 posts sends one email, not 18.</p></td></tr>';
		echo '</tbody></table></div>';

		$p = $o['wa_provider'];
		echo '<div class="card"><h2>WhatsApp</h2><p>WhatsApp only allows business messages from <b>pre-approved templates</b>. Create this template in your provider (category <i>Utility</i>, language English) and wait for approval:</p>';
		echo '<pre style="background:#f6f7f7;padding:12px;white-space:pre-wrap">Hi {{1}}, there\'s an update on {{2}}\'s Instagram plan: {{3}}. Open your plan here: {{4}}</pre>';
		echo '<p class="description">{{1}} = their name, {{2}} = brand, {{3}} = e.g. "12 posts ready for review, 2 posts updated as you asked", {{4}} = the plan link.</p>';
		echo '<table class="form-table"><tbody>';
		echo '<tr><th>Provider</th><td><select name="wa_provider" id="wa_provider">';
		foreach ( array( 'none' => 'Off', 'meta' => 'Meta WhatsApp Cloud API (direct)', 'interakt' => 'Interakt', 'aisensy' => 'AiSensy' ) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $p, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th><label for="wcc">Default country code</label></th><td>+<input id="wcc" name="wa_country_code" value="' . esc_attr( $o['wa_country_code'] ) . '" style="width:60px"> <span class="description">Added to 10-digit numbers.</span></td></tr>';
		echo '<tr><th><label for="wt">Template name</label></th><td><input class="regular-text" id="wt" name="wa_template" value="' . esc_attr( $o['wa_template'] ) . '"> <label for="wl">Language</label> <input id="wl" name="wa_language" value="' . esc_attr( $o['wa_language'] ) . '" style="width:70px"></td></tr>';
		echo '<tr class="wa-meta"><th><label for="wpi">Meta: Phone number ID</label></th><td><input class="regular-text" id="wpi" name="wa_meta_phone_id" value="' . esc_attr( $o['wa_meta_phone_id'] ) . '"><p class="description">Meta Business → WhatsApp Manager → API setup.</p></td></tr>';
		echo '<tr class="wa-meta"><th><label for="wmt">Meta: Access token</label></th><td>' . self::secret_field( 'wa_meta_token', $o ) . '<p class="description">A permanent System User token with whatsapp_business_messaging.</p></td></tr>';
		echo '<tr class="wa-interakt"><th><label for="wik">Interakt: API key</label></th><td>' . self::secret_field( 'wa_interakt_key', $o ) . '<p class="description">Interakt → Settings → Developer Setting.</p></td></tr>';
		echo '<tr class="wa-aisensy"><th><label for="wak">AiSensy: API key</label></th><td>' . self::secret_field( 'wa_aisensy_key', $o ) . '</td></tr>';
		echo '<tr class="wa-aisensy"><th><label for="wac">AiSensy: Campaign name</label></th><td><input class="regular-text" id="wac" name="wa_aisensy_campaign" value="' . esc_attr( $o['wa_aisensy_campaign'] ) . '"><p class="description">Create an API campaign on the approved template; its name goes here.</p></td></tr>';
		echo '</tbody></table></div>';
		echo '<script>(function(){var s=document.getElementById("wa_provider");function u(){["meta","interakt","aisensy"].forEach(function(k){document.querySelectorAll(".wa-"+k).forEach(function(r){r.style.display=s.value===k?"":"none"})})}s.addEventListener("change",u);u()})();</script>';
		submit_button( 'Save notification settings' );
		echo '</form>';

		echo '<div class="card"><h2>Test</h2><div style="display:flex;gap:24px;flex-wrap:wrap">';
		self::form_open( 'test_email' );
		echo '<p>Send a sample update email to <b>' . esc_html( wp_get_current_user()->user_email ) . '</b></p>';
		submit_button( 'Send test email', 'secondary', 'submit', false );
		echo '</form>';
		self::form_open( 'test_whatsapp' );
		echo '<p><label>Send a sample WhatsApp to <input name="phone" placeholder="+91 98…" required></label></p>';
		submit_button( 'Send test WhatsApp', 'secondary', 'submit', false );
		echo '</form>';
		self::form_open( 'send_now' );
		echo '<p>Send waiting updates now instead of after the collection window.</p>';
		submit_button( 'Send pending updates now', 'secondary', 'submit', false );
		echo '</form></div></div>';

		$log = get_option( MSP_Notify::LOG_KEY, array() );
		echo '<div class="card"><h2>Recent deliveries</h2>';
		if ( ! $log ) {
			echo '<p><i>Nothing sent yet.</i></p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>When (UTC)</th><th>Channel</th><th>To</th><th>Result</th></tr></thead><tbody>';
			foreach ( $log as $l ) {
				echo '<tr><td>' . esc_html( str_replace( array( 'T', '+00:00' ), array( ' ', '' ), $l['time'] ) ) . '</td><td>' . esc_html( $l['channel'] ) . '</td><td>' . esc_html( $l['to'] ) . '</td><td>' . ( $l['ok'] ? '<span class="msp-ok">Sent</span>' : '<span class="msp-bad">Failed</span>' ) . ' <span class="description">' . esc_html( $l['info'] ) . '</span></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	private static function secret_field( $key, array $o ) {
		$has = '' !== (string) $o[ $key ];
		$id  = array( 'wa_meta_token' => 'wmt', 'wa_interakt_key' => 'wik', 'wa_aisensy_key' => 'wak' );
		return '<input class="regular-text" type="password" autocomplete="new-password" id="' . esc_attr( $id[ $key ] ) . '" name="' . esc_attr( $key ) . '" value="" placeholder="' . ( $has ? 'Saved (ends ' . esc_attr( substr( (string) $o[ $key ], -4 ) ) . '). Leave empty to keep.' : '' ) . '">';
	}

	public static function handle_save_notifications() {
		self::check( 'save_notifications' );
		$p = wp_unslash( $_POST ); // phpcs:ignore
		$v = array(
			'email_enabled'       => empty( $p['email_enabled'] ) ? 0 : 1,
			'email_from_name'     => sanitize_text_field( $p['email_from_name'] ),
			'email_from'          => sanitize_email( $p['email_from'] ),
			'team_inbox'          => sanitize_email( $p['team_inbox'] ),
			'digest_minutes'      => max( 0, min( 60, (int) $p['digest_minutes'] ) ),
			'wa_provider'         => in_array( $p['wa_provider'], array( 'none', 'meta', 'interakt', 'aisensy' ), true ) ? $p['wa_provider'] : 'none',
			'wa_country_code'     => preg_replace( '/\D+/', '', $p['wa_country_code'] ),
			'wa_template'         => sanitize_text_field( $p['wa_template'] ),
			'wa_language'         => sanitize_text_field( $p['wa_language'] ),
			'wa_meta_phone_id'    => preg_replace( '/\D+/', '', $p['wa_meta_phone_id'] ),
			'wa_aisensy_campaign' => sanitize_text_field( $p['wa_aisensy_campaign'] ),
		);
		foreach ( MSP_Options::SECRETS as $k ) {
			$new = isset( $p[ $k ] ) ? trim( (string) $p[ $k ] ) : '';
			if ( '' !== $new ) {
				$v[ $k ] = $new;
			}
		}
		MSP_Options::update( $v );
		self::done( 'notifications', 'Notification settings saved.' );
	}

	private static function sample_events() {
		$clients = MSP_Store::clients();
		$first   = $clients ? key( $clients ) : 'sample';
		$plan    = $first . '--' . gmdate( 'Y-m', strtotime( 'first day of next month' ) );
		return array(
			array( $clients ? reset( $clients ) : array( 'name' => 'Sample Brand' ) ),
			array(
				array( 'type' => 'sent', 'post_id' => 'a', 'plan_id' => $plan, 'title' => 'A quiet first light', 'detail' => 'Planned for Fri 1 Jan.', 'actor_name' => '' ),
				array( 'type' => 'sent', 'post_id' => 'b', 'plan_id' => $plan, 'title' => '5 rituals for a slower January', 'detail' => 'Planned for Sun 3 Jan.', 'actor_name' => '' ),
				array( 'type' => 'revised', 'post_id' => 'c', 'plan_id' => $plan, 'title' => 'Til & Gud launch', 'detail' => 'Warmer caption and the price on slide 1, as you asked.', 'actor_name' => '' ),
			),
		);
	}

	public static function handle_test_email() {
		self::check( 'test_email', MSP_Roles::TEAM_CAP );
		list( $c, $events ) = self::sample_events();
		$c    = $c[0];
		$user = wp_get_current_user();
		$ok   = MSP_Notify::send_mail( $user->user_email, '[Test] ' . ( isset( $c['name'] ) ? $c['name'] : '' ) . ': plan update', MSP_Notify::email_html( MSP_Roles::display_name( $user->ID ), $c, $events, 'client' ) );
		MSP_Notify::log( 'email', $user->user_email, $ok, $ok ? 'Test email' : 'wp_mail() failed' );
		self::done( 'notifications', $ok ? 'Test email sent to ' . $user->user_email . '. Check spam too.' : 'The site could not send email. Set up WP Mail SMTP with your Hostinger mailbox.', $ok ? 'success' : 'error' );
	}

	public static function handle_test_whatsapp() {
		self::check( 'test_whatsapp', MSP_Roles::TEAM_CAP );
		$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : ''; // phpcs:ignore
		list( $c, $events ) = self::sample_events();
		$params = MSP_Notify::whatsapp_params( MSP_Roles::display_name(), $c[0], $events, 'client' );
		$r      = MSP_Notify::send_whatsapp( $phone, $params );
		if ( null === $r ) {
			self::done( 'notifications', 'WhatsApp is off. Choose a provider and save first.', 'error' );
		}
		MSP_Notify::log( 'whatsapp', $phone, $r['ok'], $r['info'] );
		self::done( 'notifications', ( $r['ok'] ? 'Sent. ' : 'Not sent. ' ) . $r['info'], $r['ok'] ? 'success' : 'error' );
	}

	public static function handle_send_now() {
		self::check( 'send_now', MSP_Roles::TEAM_CAP );
		wp_clear_scheduled_hook( MSP_Notify::CRON_HOOK );
		MSP_Notify::flush();
		self::done( 'notifications', 'Pending updates sent (see Recent deliveries).' );
	}

	// ------------------------------------------------------------------ Settings

	private static function tab_settings() {
		$o = MSP_Options::all();
		self::form_open( 'save_settings' );
		echo '<div class="card"><table class="form-table"><tbody>';
		echo '<tr><th><label for="an">Agency name</label></th><td><input class="regular-text" id="an" name="agency_name" value="' . esc_attr( $o['agency_name'] ) . '"><p class="description">Shown on the login page, emails and the browser tab.</p></td></tr>';
		echo '<tr><th><label for="slug">Plan address</label></th><td><code>' . esc_html( home_url( '/' ) ) . '</code><input id="slug" name="app_slug" value="' . esc_attr( $o['app_slug'] ) . '" style="width:140px"><code>/</code></td></tr>';
		echo '<tr><th>Use as the home page</th><td><label><input type="checkbox" name="app_on_front" value="1"' . checked( $o['app_on_front'], 1, false ) . '> Open the plan at ' . esc_html( home_url( '/' ) ) . '</label><p class="description">Tick this when this WordPress site exists only for the plan (e.g. installed on plan.finomes.com).</p></td></tr>';
		echo '<tr><th>Branded login page</th><td><label><input type="checkbox" name="brand_login" value="1"' . checked( $o['brand_login'], 1, false ) . '> Finomes colours and name on the WordPress login page</label></td></tr>';
		echo '<tr><th><label for="mu">Largest upload</label></th><td><input type="number" min="1" max="500" id="mu" name="max_upload_mb" value="' . esc_attr( $o['max_upload_mb'] ) . '" style="width:80px"> MB <p class="description">Your hosting\'s limit is ' . esc_html( size_format( wp_max_upload_size() ) ) . '. Raise it in Hostinger → PHP configuration (upload_max_filesize, post_max_size) for reel clips.</p></td></tr>';
		echo '</tbody></table></div>';
		submit_button( 'Save settings' );
		echo '</form>';
	}

	public static function handle_save_settings() {
		self::check( 'save_settings' );
		$p = wp_unslash( $_POST ); // phpcs:ignore
		MSP_Options::update(
			array(
				'agency_name'   => sanitize_text_field( $p['agency_name'] ),
				'app_slug'      => sanitize_title( $p['app_slug'] ) ? sanitize_title( $p['app_slug'] ) : 'plan',
				'app_on_front'  => empty( $p['app_on_front'] ) ? 0 : 1,
				'brand_login'   => empty( $p['brand_login'] ) ? 0 : 1,
				'max_upload_mb' => max( 1, min( 500, (int) $p['max_upload_mb'] ) ),
			)
		);
		MSP_App::add_rewrite();
		flush_rewrite_rules();
		self::done( 'settings', 'Settings saved. The plan opens at ' . MSP_App::url() );
	}

	// ------------------------------------------------------------------ Claude & data

	private static function tab_data() {
		$user = wp_get_current_user();
		echo '<div class="card"><h2>Connect Claude</h2><p>Claude\'s commands (/plan-month, /revise, /export…) read and write the plan through this site\'s API using a WordPress <b>Application Password</b>.</p><ol>'
			. '<li>Go to <a href="' . esc_url( admin_url( 'profile.php#application-passwords-section' ) ) . '">Users → Profile → Application Passwords</a>, name it "Claude", click <i>Add</i> and copy the password.</li>'
			. '<li>In the Claude Code session, give it: site <code>' . esc_html( home_url( '/' ) ) . '</code>, username <code>' . esc_html( $user->user_login ) . '</code>, and that password (Claude will ask for it securely).</li>'
			. '<li>Revoke it from the same screen any time.</li></ol>'
			. '<p class="description">API base: <code>' . esc_html( rest_url( MSP_Rest::NS ) ) . '</code></p></div>';
		echo '<div class="card"><h2>Move data from the claude.ai page</h2><p>On the old page: Settings → <i>Download backup (.json)</i>. Then import it here. Matching clients, plans and posts are replaced; others are kept.</p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="msp_import_bundle">';
		wp_nonce_field( 'msp_import_bundle' );
		echo '<input type="file" name="bundle" accept="application/json,.json" required> ';
		submit_button( 'Import backup', 'secondary', 'submit', false );
		echo '</form><p class="description">You can also download a backup from the plan page (Settings → Download backup) at any time.</p></div>';
	}

	public static function handle_import_bundle() {
		self::check( 'import_bundle' );
		if ( empty( $_FILES['bundle']['tmp_name'] ) ) { // phpcs:ignore
			self::done( 'data', 'Choose a backup file.', 'error' );
		}
		$raw = file_get_contents( $_FILES['bundle']['tmp_name'] ); // phpcs:ignore
		$b   = json_decode( (string) $raw, true );
		if ( ! is_array( $b ) || ! isset( $b['clients'], $b['plans'] ) ) {
			self::done( 'data', 'That file is not a Social Plan backup.', 'error' );
		}
		$writes = array();
		if ( ! empty( $b['settings'] ) && is_array( $b['settings'] ) ) {
			$writes[] = array( 'settings/app', $b['settings'] );
		}
		foreach ( (array) $b['clients'] as $c ) {
			if ( is_array( $c ) && ! empty( $c['id'] ) ) {
				$writes[] = array( 'clients/' . $c['id'], $c );
			}
		}
		foreach ( (array) $b['plans'] as $pl ) {
			if ( ! is_array( $pl ) || empty( $pl['clientId'] ) || empty( $pl['month'] ) ) {
				continue;
			}
			$pid   = ! empty( $pl['id'] ) ? $pl['id'] : $pl['clientId'] . '--' . $pl['month'];
			$posts = isset( $pl['posts'] ) && is_array( $pl['posts'] ) ? $pl['posts'] : array();
			unset( $pl['posts'] );
			$pl['id'] = $pid;
			$writes[] = array( 'plans/' . $pid, $pl );
			foreach ( $posts as $post ) {
				if ( is_array( $post ) && ! empty( $post['id'] ) ) {
					$writes[] = array( 'plans/' . $pid . '/posts/' . $post['id'], $post );
				}
			}
		}
		$batch = array();
		foreach ( $writes as $w ) {
			$row     = MSP_Store::row( $w[0] );
			$batch[] = array( 'op' => 'set', 'path' => $w[0], 'data' => $w[1], 'if_version' => $row ? (int) $row['version'] : 0 );
		}
		$r = MSP_Store::batch( $batch, get_current_user_id() );
		if ( is_wp_error( $r ) ) {
			self::done( 'data', 'Import stopped: ' . $r->get_error_message(), 'error' );
		}
		self::done( 'data', sprintf( 'Imported %d documents (%d clients, %d plans).', count( $r ), count( (array) $b['clients'] ), count( (array) $b['plans'] ) ) );
	}
}
