<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function scwp_get_next_lender_username() {
	global $wpdb;

	$last_username = $wpdb->get_var(
		"SELECT MAX(CAST(user_login AS UNSIGNED))
		FROM {$wpdb->users}
		WHERE user_login REGEXP '^[0-9]+$'"
	);

	return (string) ( (int) $last_username + 1 );
}

function scwp_redirect_lender_form( $status ) {
	$url = add_query_arg(
		array(
			'page' => 'add_lender',
			'scwp_lender_status' => $status,
		),
		admin_url( 'edit.php?post_type=shared_item' )
	);
	wp_safe_redirect( $url );
	exit;
}

function scwp_process_add_lender() {
	if ( ! current_user_can( 'lend_shared_item' ) ) {
		wp_die( esc_html__( 'You are not allowed to add a member.', 'sharing-club' ), '', array( 'response' => 403 ) );
	}

	check_admin_referer( 'scwp_add_lender' );

	$email = isset( $_POST['email'] ) && is_string( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	$first_name = isset( $_POST['first_name'] ) && is_string( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
	$last_name = isset( $_POST['last_name'] ) && is_string( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
	$kids = isset( $_POST['kids'] ) && is_string( $_POST['kids'] ) ? sanitize_text_field( wp_unslash( $_POST['kids'] ) ) : '';
	$phone = isset( $_POST['phone'] ) && is_string( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';

	if ( ! is_email( $email ) || '' === $first_name || '' === $last_name || '' === $phone || ( '1' !== $kids && '2+' !== $kids ) ) {
		scwp_redirect_lender_form( 'invalid' );
	}

	$user_id = wp_insert_user(
		array(
			'user_login' => scwp_get_next_lender_username(),
			'user_pass' => wp_generate_password( 24, true, true ),
			'user_email' => $email,
			'first_name' => $first_name,
			'last_name' => $last_name,
			'role' => 'subscriber',
		)
	);

	if ( is_wp_error( $user_id ) ) {
		scwp_redirect_lender_form( 'create_error' );
	}

	$member_fields = array(
		'kids' => $kids,
		'phone' => $phone,
		'date_added' => current_time( 'd-m-Y' ),
		'date_ended' => '',
	);
	$meta_failed = false;
	foreach ( $member_fields as $field_name => $field_value ) {
		update_user_meta( $user_id, $field_name, $field_value );
		if ( (string) get_user_meta( $user_id, $field_name, true ) !== (string) $field_value ) {
			$meta_failed = true;
		}
	}

	scwp_redirect_lender_form( $meta_failed ? 'created_meta_error' : 'created' );
}
add_action( 'admin_post_scwp_add_lender', 'scwp_process_add_lender' );

function scwp_redirect_members_page( $status, $user_id = 0 ) {
	$args = array(
		'page' => 'members',
		'scwp_member_status' => $status,
	);
	if ( $user_id ) {
		$args['user_id'] = $user_id;
	}

	wp_safe_redirect( add_query_arg( $args, admin_url( 'edit.php?post_type=shared_item' ) ) );
	exit;
}

function scwp_normalize_lender_date( $date, $allow_empty = false ) {
	if ( $allow_empty && '' === $date ) {
		return '';
	}

	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $matches ) || ! checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] ) ) {
		return false;
	}

	return $matches[3] . '-' . $matches[2] . '-' . $matches[1];
}

function scwp_get_stored_lender_date( $user_id, $field_name ) {
	$value = get_user_meta( $user_id, $field_name, true );
	if ( ! is_scalar( $value ) || '' === (string) $value ) {
		return '';
	}
	$value = (string) $value;

	if ( ! preg_match( '/^(\d{2})-(\d{2})-(\d{4})$/', $value, $matches ) || ! checkdate( (int) $matches[2], (int) $matches[1], (int) $matches[3] ) ) {
		return '';
	}

	return $value;
}

function scwp_get_lender_date_input( $user_id, $field_name ) {
	$date = scwp_get_stored_lender_date( $user_id, $field_name );
	if ( '' === $date ) {
		return '';
	}

	return substr( $date, 6, 4 ) . '-' . substr( $date, 3, 2 ) . '-' . substr( $date, 0, 2 );
}

function scwp_get_lender_date_display( $user_id, $field_name ) {
	return scwp_get_stored_lender_date( $user_id, $field_name );
}

function scwp_normalize_lender_kids( $value ) {
	if ( ! is_scalar( $value ) ) {
		return '';
	}

	$value = trim( (string) $value );
	return ( '1' === $value || '2+' === $value ) ? $value : '';
}

function scwp_is_member_user( $user ) {
	return $user instanceof WP_User
		&& ( in_array( 'subscriber', $user->roles, true ) || in_array( 'contributor', $user->roles, true ) )
		&& ! in_array( 'administrator', $user->roles, true );
}

function scwp_process_update_lender() {
	if ( ! current_user_can( 'lend_shared_item' ) ) {
		wp_die( esc_html__( 'You are not allowed to edit a member.', 'sharing-club' ), '', array( 'response' => 403 ) );
	}

	check_admin_referer( 'scwp_update_lender' );

	$user_id = isset( $_POST['user_id'] ) && is_scalar( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
	$user = get_userdata( $user_id );
	if ( ! scwp_is_member_user( $user ) ) {
		wp_die( esc_html__( 'Member not found.', 'sharing-club' ), '', array( 'response' => 404 ) );
	}

	$email = isset( $_POST['email'] ) && is_string( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	$first_name = isset( $_POST['first_name'] ) && is_string( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
	$last_name = isset( $_POST['last_name'] ) && is_string( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
	$kids = isset( $_POST['kids'] ) && is_string( $_POST['kids'] ) ? sanitize_text_field( wp_unslash( $_POST['kids'] ) ) : '';
	$phone = isset( $_POST['phone'] ) && is_string( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
	$date_added_input = isset( $_POST['date_added'] ) && is_string( $_POST['date_added'] ) ? sanitize_text_field( wp_unslash( $_POST['date_added'] ) ) : '';
	$date_ended_input = isset( $_POST['date_ended'] ) && is_string( $_POST['date_ended'] ) ? sanitize_text_field( wp_unslash( $_POST['date_ended'] ) ) : '';
	$date_added = scwp_normalize_lender_date( $date_added_input );
	$date_ended = scwp_normalize_lender_date( $date_ended_input, true );

	if ( ! is_email( $email ) || '' === $first_name || '' === $last_name || '' === $phone || ( '1' !== $kids && '2+' !== $kids ) || false === $date_added || false === $date_ended ) {
		scwp_redirect_members_page( 'invalid', $user_id );
	}

	$updated_user_id = wp_update_user(
		array(
			'ID' => $user_id,
			'user_email' => $email,
			'first_name' => $first_name,
			'last_name' => $last_name,
		)
	);
	if ( is_wp_error( $updated_user_id ) ) {
		scwp_redirect_members_page( 'update_error', $user_id );
	}

	$member_fields = array(
		'kids' => $kids,
		'phone' => $phone,
		'date_added' => $date_added,
		'date_ended' => $date_ended,
	);
	$meta_failed = false;
	foreach ( $member_fields as $field_name => $field_value ) {
		update_user_meta( $user_id, $field_name, $field_value );
		if ( (string) get_user_meta( $user_id, $field_name, true ) !== (string) $field_value ) {
			$meta_failed = true;
		}
	}

	scwp_redirect_members_page( $meta_failed ? 'updated_meta_error' : 'updated', $user_id );
}
add_action( 'admin_post_scwp_update_lender', 'scwp_process_update_lender' );

function scwp_render_lender_form( $user = null ) {
	$is_editing = $user instanceof WP_User;
	if ( ! current_user_can( 'lend_shared_item' ) ) {
		wp_die( esc_html__( 'You are not allowed to manage members.', 'sharing-club' ), '', array( 'response' => 403 ) );
	}

	$status_param = $is_editing ? 'scwp_member_status' : 'scwp_lender_status';
	$status = isset( $_GET[ $status_param ] ) && is_string( $_GET[ $status_param ] ) ? sanitize_key( wp_unslash( $_GET[ $status_param ] ) ) : '';
	$notices = array(
		'created' => array( 'success', __( 'Member added successfully.', 'sharing-club' ) ),
		'created_meta_error' => array( 'error', __( 'The member was created, but some member details could not be saved.', 'sharing-club' ) ),
		'create_error' => array( 'error', __( 'The member could not be created. The e-mail address may already be in use.', 'sharing-club' ) ),
		'invalid' => array( 'error', __( 'Please enter a valid e-mail address, first name, last name, phone number, and number of children.', 'sharing-club' ) ),
		'updated' => array( 'success', __( 'Member details updated.', 'sharing-club' ) ),
		'updated_meta_error' => array( 'error', __( 'The member was updated, but some custom fields could not be saved.', 'sharing-club' ) ),
		'update_error' => array( 'error', __( 'The member details could not be updated. Check that the e-mail address is not already in use.', 'sharing-club' ) ),
	);
	$kids = $is_editing ? scwp_normalize_lender_kids( get_user_meta( $user->ID, 'kids', true ) ) : '1';
	$phone = $is_editing ? get_user_meta( $user->ID, 'phone', true ) : '';
	$phone = is_scalar( $phone ) ? (string) $phone : '';
	?>
	<div class="wrap">
		<h1><?php echo $is_editing ? esc_html__( 'Edit member', 'sharing-club' ) : esc_html__( 'Add member', 'sharing-club' ); ?> <a class="page-title-action" href="<?php echo esc_url( admin_url( 'edit.php?post_type=shared_item&page=members' ) ); ?>"><?php esc_html_e( 'Back to members', 'sharing-club' ); ?></a></h1>
		<?php if ( isset( $notices[ $status ] ) ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notices[ $status ][0] ); ?> is-dismissible">
				<p><?php echo esc_html( $notices[ $status ][1] ); ?></p>
			</div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo $is_editing ? 'scwp_update_lender' : 'scwp_add_lender'; ?>">
			<?php wp_nonce_field( $is_editing ? 'scwp_update_lender' : 'scwp_add_lender' ); ?>
			<?php if ( $is_editing ) : ?>
				<input type="hidden" name="user_id" value="<?php echo esc_attr( $user->ID ); ?>">
			<?php endif; ?>
			<table class="form-table">
				<tr>
					<th scope="row"><label for="scwp_lender_username"><?php esc_html_e( 'Member ID', 'sharing-club' ); ?></label></th>
					<td><?php echo esc_html( $is_editing ? $user->user_login : scwp_get_next_lender_username() ); ?></td>
				</tr>
				<tr>
					<th scope="row"><label for="scwp_lender_email"><?php esc_html_e( 'E-mail', 'sharing-club' ); ?>*</label></th>
					<td><input type="email" id="scwp_lender_email" name="email" class="regular-text" value="<?php echo $is_editing ? esc_attr( $user->user_email ) : ''; ?>" required></td>
				</tr>
				<tr>
					<th scope="row"><label for="scwp_lender_first_name"><?php esc_html_e( 'First name', 'sharing-club' ); ?>*</label></th>
					<td><input type="text" id="scwp_lender_first_name" name="first_name" class="regular-text" value="<?php echo $is_editing ? esc_attr( $user->first_name ) : ''; ?>" required></td>
				</tr>
				<tr>
					<th scope="row"><label for="scwp_lender_last_name"><?php esc_html_e( 'Last name', 'sharing-club' ); ?>*</label></th>
					<td><input type="text" id="scwp_lender_last_name" name="last_name" class="regular-text" value="<?php echo $is_editing ? esc_attr( $user->last_name ) : ''; ?>" required></td>
				</tr>
				<tr>
					<th scope="row"><label for="scwp_lender_phone"><?php esc_html_e( 'Phone number', 'sharing-club' ); ?>*</label></th>
					<td><input type="tel" id="scwp_lender_phone" name="phone" class="regular-text" value="<?php echo esc_attr( $phone ); ?>" required></td>
				</tr>
				<tr>
					<th scope="row"><label for="scwp_lender_kids"><?php esc_html_e( 'Number of children', 'sharing-club' ); ?>*</label></th>
					<td>
						<fieldset id="scwp_lender_kids">
							<label><input type="radio" name="kids" value="1" required <?php checked( (string) $kids, '1' ); ?>> <?php esc_html_e( '1', 'sharing-club' ); ?></label><br>
							<label><input type="radio" name="kids" value="2+" required <?php checked( (string) $kids, '2+' ); ?>> <?php esc_html_e( '2 or more', 'sharing-club' ); ?></label>
						</fieldset>
					</td>
				</tr>
				<?php if ( $is_editing ) : ?>
					<tr>
						<th scope="row"><label for="scwp_lender_date_added"><?php esc_html_e( 'Member since', 'sharing-club' ); ?>*</label></th>
						<td><input type="date" id="scwp_lender_date_added" name="date_added" value="<?php echo esc_attr( scwp_get_lender_date_input( $user->ID, 'date_added' ) ); ?>" required></td>
					</tr>
					<tr>
						<th scope="row"><label for="scwp_lender_date_ended"><?php esc_html_e( 'Membership ended', 'sharing-club' ); ?></label></th>
						<td><input type="date" id="scwp_lender_date_ended" name="date_ended" value="<?php echo esc_attr( scwp_get_lender_date_input( $user->ID, 'date_ended' ) ); ?>"></td>
					</tr>
				<?php endif; ?>
			</table>
			<?php submit_button( $is_editing ? __( 'Update member', 'sharing-club' ) : __( 'Add member', 'sharing-club' ) ); ?>
		</form>
	</div>
	<?php
}

function scwp_display_lender_form() {
	scwp_render_lender_form();
}

function scwp_display_members_page() {
	if ( ! current_user_can( 'lend_shared_item' ) ) {
		wp_die( esc_html__( 'You are not allowed to manage members.', 'sharing-club' ), '', array( 'response' => 403 ) );
	}

	$user_id = isset( $_GET['user_id'] ) && is_scalar( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0;
	if ( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! scwp_is_member_user( $user ) ) {
			wp_die( esc_html__( 'Member not found.', 'sharing-club' ), '', array( 'response' => 404 ) );
		}
		scwp_render_lender_form( $user );
		return;
	}

	$status = isset( $_GET['scwp_member_status'] ) && is_string( $_GET['scwp_member_status'] ) ? sanitize_key( wp_unslash( $_GET['scwp_member_status'] ) ) : '';
	$notices = array(
		'invalid' => array( 'error', __( 'Please check the member details and dates.', 'sharing-club' ) ),
	);
	$show_ended = isset( $_GET['show_ended'] ) && is_scalar( $_GET['show_ended'] ) && '1' === (string) $_GET['show_ended'];
	$current_page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
	$query = new WP_User_Query(
		array(
			'role__not_in' => array( 'administrator' ),
			'orderby' => 'user_login',
			'order' => 'ASC',
			'number' => -1,
		)
	);
	$all_members = $query->get_results();
	$members = array();
	$today = current_time( 'Y-m-d' );
	foreach ( $all_members as $member ) {
		$date_ended = scwp_get_lender_date_input( $member->ID, 'date_ended' );
		if ( ! $show_ended && '' !== $date_ended && $date_ended < $today ) {
			continue;
		}
		$members[] = $member;
	}
	$total_pages = (int) ceil( count( $members ) / 50 );
	$members = array_slice( $members, ( $current_page - 1 ) * 50, 50 );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Members', 'sharing-club' ); ?> <a class="page-title-action" href="<?php echo esc_url( admin_url( 'edit.php?post_type=shared_item&page=add_lender' ) ); ?>"><?php esc_html_e( 'Add member', 'sharing-club' ); ?></a></h1>
		<?php if ( isset( $notices[ $status ] ) ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notices[ $status ][0] ); ?> is-dismissible">
				<p><?php echo esc_html( $notices[ $status ][1] ); ?></p>
			</div>
		<?php endif; ?>
		<div class="tablenav top">
			<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">
				<input type="hidden" name="post_type" value="shared_item">
				<input type="hidden" name="page" value="members">
				<div class="alignleft actions">
					<select name="show_ended">
						<option value="0" <?php selected( $show_ended ? '1' : '0', '0' ); ?>><?php esc_html_e( 'Current members', 'sharing-club' ); ?></option>
						<option value="1" <?php selected( $show_ended ? '1' : '0', '1' ); ?>><?php esc_html_e( 'All members, including ended memberships', 'sharing-club' ); ?></option>
					</select>
					<?php submit_button( __( 'Filter', 'sharing-club' ), 'button', 'filter_action', false ); ?>
				</div>
			</form>
			<br class="clear">
		</div>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Member ID', 'sharing-club' ); ?></th>
					<th><?php esc_html_e( 'Name', 'sharing-club' ); ?></th>
					<th><?php esc_html_e( 'Number of children', 'sharing-club' ); ?></th>
					<th><?php esc_html_e( 'Member since', 'sharing-club' ); ?></th>
					<th><?php esc_html_e( 'Membership ended', 'sharing-club' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $members ) ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'No members found.', 'sharing-club' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $members as $member ) : ?>
						<?php
						$member_name = trim( $member->first_name . ' ' . $member->last_name );
						$member_name = '' !== $member_name ? $member_name : $member->display_name;
						$kids = get_user_meta( $member->ID, 'kids', true );
						$kids = is_scalar( $kids ) ? trim( (string) $kids ) : '';
						$kids_label = '1' === $kids ? __( '1', 'sharing-club' ) : ( '2+' === $kids ? __( '2 or more', 'sharing-club' ) : $kids );
						$date_added = scwp_get_lender_date_display( $member->ID, 'date_added' );
						$date_ended = scwp_get_lender_date_display( $member->ID, 'date_ended' );
						$edit_url = add_query_arg(
							array(
								'post_type' => 'shared_item',
								'page' => 'members',
								'user_id' => $member->ID,
							),
							admin_url( 'edit.php' )
						);
						?>
						<tr>
							<td><a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $member->user_login ); ?></a></td>
							<td><a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $member_name ); ?></a></td>
							<td><?php echo esc_html( $kids_label ); ?></td>
							<td><?php echo esc_html( '' !== $date_added ? $date_added : '-' ); ?></td>
							<td><?php echo esc_html( '' !== $date_ended ? $date_ended : '-' ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php if ( $total_pages > 1 ) : ?>
			<div class="tablenav">
				<div class="tablenav-pages">
					<?php
					$pagination_base = admin_url( 'edit.php?post_type=shared_item&page=members' );
					if ( $show_ended ) {
						$pagination_base = add_query_arg( 'show_ended', '1', $pagination_base );
					}
					echo wp_kses_post(
						paginate_links(
							array(
								'base' => add_query_arg( 'paged', '%#%', $pagination_base ),
								'format' => '',
								'current' => $current_page,
								'total' => $total_pages,
							)
						)
					);
					?>
				</div>
			</div>
		<?php endif; ?>
	</div>
	<?php
}
