<?php
if ( ! defined( 'ABSPATH' ) || !is_user_logged_in()) exit; // Exit if accessed directly

global $wpdb;
$table_name = $wpdb->comments; // do not forget about tables prefix

$message = '';
$notice = '';

// this is default $item which will be used for new records
$default = array(
    'comment_ID' => 0,
    'comment_post_ID' => '',
    'user_id' => '',
    'comment_content'=>'',
    'comment_karma'=>'',
    'comment_date' => current_time('Y-m-d'),
    'comment_date_gmt' => $_COOKIE['scwp_return_date'] ?? (new DateTime('+4 weeks'))->format('Y-m-d'),
    'comment_type' => 'lending',
    'comment_agent'=>'',
);

function scwp_sanitize_date($date){
    return preg_replace("([^0-9-])", "", $date);
}
function scwp_prepare_date($date, $time = '00:00:00'){
    return $date . ' ' . $time;
}

function scwp_generate_lending_member_select($selected_user_id) {
    $users = get_users(array(
        'orderby' => 'user_nicename',
        'order' => 'ASC',
    ));
    $today = current_time('Y-m-d');

    echo '<select name="user_id">';
    echo '<option value=""></option>';
    foreach ($users as $user) {
        if (in_array('administrator', $user->roles, true)) {
            continue;
        }

        $date_ended = scwp_get_lender_date_input($user->ID, 'date_ended');
        if ($date_ended !== '' && $date_ended < $today) {
            continue;
        }

        $kids = get_user_meta($user->ID, 'kids', true);
        $member_label = $user->user_nicename . ' - ' . $user->display_name;
        if (is_scalar($kids) && '' !== (string) $kids) {
            $member_label .= ' - ' . (string) $kids;
        }

        echo '<option value="' . esc_attr($user->ID) . '"',
            selected($selected_user_id, $user->ID, false),
            '>', esc_html($member_label), '</option>';
    }
    echo '</select>';
}

// here we are verifying does this request is post back and have correct nonce
if (wp_verify_nonce(@$_REQUEST['nonce'], basename(__FILE__))) {
    // combine our default item with request params
    $item = shortcode_atts($default, $_REQUEST);
    
    // sanitize
    $item['comment_ID']         = intval($item['comment_ID']);
    $item['comment_post_ID']    = intval($item['comment_post_ID']);
    $item['user_id']            = intval($item['user_id']);
    $item['comment_karma']      = sanitize_text_field($item['comment_karma']);
    $item['comment_content']    = sanitize_text_field($item['comment_content']);
    $item['comment_agent']      = sanitize_text_field($item['comment_agent']);

    // validate data, and if all ok save item to database
    // if id is zero insert otherwise update
    $item_valid = scwp_validate_lending($item);
    if ($item_valid === true) {
        $comment_date = scwp_sanitize_date($item['comment_date']);
        $comment_time = '00:00:00';
        if ($item['comment_ID'] !== 0) {
            $existing_comment_date = $wpdb->get_var($wpdb->prepare(
                "SELECT comment_date FROM {$table_name} WHERE comment_ID = %d",
                $item['comment_ID']
            ));
            if (!empty($existing_comment_date)) {
                $comment_time = substr($existing_comment_date, 11, 8);
            }
        } elseif ($comment_date === current_time('Y-m-d')) {
            $comment_time = current_time('H:i:s');
        }
        $item['comment_date']       = scwp_prepare_date($comment_date, $comment_time);
        $item['comment_date_gmt']   = scwp_prepare_date(scwp_sanitize_date($item['comment_date_gmt']));
        if ($item['comment_ID'] == 0) {
            $item['comment_approved'] = 'lent';
            $result = $wpdb->insert($table_name, $item);
            if ($result!==false) {
                $message = __('Item was successfully saved', 'sharing-club');
            } else {
                $notice = __('There was an error while saving item', 'sharing-club');
            }
            // Clear the object so the user can immediately add another one with the same data
            $item['comment_post_ID'] = '';
        } else {
            $result = $wpdb->update($table_name, $item, array('comment_ID' => $item['comment_ID']));
            if ($result!==false) {
                $message = __('Item was successfully updated', 'sharing-club');
            } else {
                $notice = __('There was an error while updating item', 'sharing-club');
            }
        }
    } else {
        // if $item_valid not true it contains error message(s)
        $notice = $item_valid;
    }
    // reverse the dates back
    $item['comment_date'] = $_REQUEST['comment_date'];
    $item['comment_date_gmt'] = $_REQUEST['comment_date_gmt'];
}
else {
    // if this is not post back we load item to edit or give new one to create
    $item = $default;
    if (isset($_REQUEST['ID'])) {
        // escape the date_format string with %%
        $id = intval($_REQUEST['ID']);
        $item = $wpdb->get_row($wpdb->prepare("SELECT comment_ID, user_id, comment_post_ID, comment_date, DATE_FORMAT(comment_date_gmt, '%%Y-%%m-%%d') AS comment_date_gmt, comment_karma, comment_content, comment_agent FROM ".$wpdb->comments." WHERE comment_ID = %s", $id), ARRAY_A);
        if (!$item) {
            $item = $default;
            $notice = __('Item not found', 'sharing-club');
        }
        if (!empty($item['comment_date'])) {
            $item['comment_date'] = substr($item['comment_date'], 0, 10);
        }
    }
}

?>
<div class="wrap">
    <div id="icon-users" class="icon32"><br/></div>
    <h2><?php _e('Lending form', 'sharing-club')?> <a class="add-new-h2" href="<?php echo get_admin_url(get_current_blog_id(), 'edit.php?post_type=shared_item&page=display_lending_table');?>"><?php _e('Back to list', 'sharing-club')?></a>
    </h2>

    <?php if (!empty($notice)): ?>
    <div id="notice" class="error"><p><?php echo $notice ?></p></div>
    <?php endif;?>
    <?php if (!empty($message)): ?>
    <div id="message" class="updated"><p><?php echo esc_html($message) ?></p></div>
    <?php endif;?>

    <style>
        .scwp-lending-form-layout { display: grid; grid-template-columns: minmax(0, 3fr) minmax(260px, 1.2fr); gap: 20px; align-items: start; }
        .scwp-panel { min-width: 0; border: 1px solid #c3c4c7; background: #fff; }
        .scwp-panel > h2 { margin: 0; padding: 12px; border-bottom: 1px solid #c3c4c7; font-size: 14px; }
        .scwp-panel-body { padding: 12px; }
        .scwp-current-lendings.has-items .scwp-panel-body { padding: 0; }
        .scwp-current-lendings.has-items .widefat { border: 0; }
        .scwp-panel .form-table { margin-top: 0; }
        .scwp-lending-form-submit { padding: 0 12px 12px; }
        .scwp-current-lendings .widefat.striped tbody tr.is-expired td { color: #b32d2e; }
        @media screen and (max-width: 782px) {
            .scwp-lending-form-layout { grid-template-columns: 1fr; }
        }
    </style>
    <form id="form" method="POST" enctype="multipart/form-data">
        <input type="hidden" name="nonce" value="<?php echo wp_create_nonce(basename(__FILE__))?>"/>
        <?php /* NOTICE: here we storing id to determine will be item added or updated */ ?>
        <input type="hidden" name="comment_ID" value="<?php echo esc_attr($item['comment_ID']) ?>"/>

        <div class="scwp-lending-form-layout">
            <div class="scwp-panel scwp-lending-form-fields">
                <h2><?php esc_html_e('Lending data', 'sharing-club'); ?></h2>
                <div class="scwp-panel-body">
                    <?php scwp_render_lending_form_fields($item); ?>
                </div>
                <div class="scwp-lending-form-submit">
                    <input type="submit" value="<?php _e('Save', 'sharing-club')?>" id="submit" class="button-primary" name="submit">
                </div>
            </div>
            <aside class="scwp-panel scwp-current-lendings" aria-live="polite">
                <h2><?php esc_html_e('Currently lent items', 'sharing-club'); ?></h2>
                <div class="scwp-panel-body">
                    <p id="scwp-current-lendings-empty"
                       data-select-message="<?php esc_attr_e('Select a member to see their currently lent items.', 'sharing-club'); ?>"
                       data-none-message="<?php esc_attr_e('This member has no currently lent items.', 'sharing-club'); ?>">
                        <?php esc_html_e('Select a member to see their currently lent items.', 'sharing-club'); ?>
                    </p>
                    <table id="scwp-current-lendings-table" class="widefat striped" style="display: none;">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Object', 'sharing-club'); ?></th>
                                <th><?php esc_html_e('Return date', 'sharing-club'); ?></th>
                            </tr>
                        </thead>
                        <tbody id="scwp-current-lendings-list"></tbody>
                    </table>
                </div>
            </aside>
        </div>
    </form>
</div>

<?php
    function scwp_render_lending_form_fields($item) {
        global $wpdb;
        $lent_items_by_member = array();
        $today = current_time('Y-m-d');
        $lent_items = $wpdb->get_results("
            SELECT l.user_id, p.post_title,
                   DATE_FORMAT(l.comment_date_gmt, '%d-%m-%Y') AS return_date,
                   DATE(l.comment_date_gmt) AS return_date_iso
            FROM {$wpdb->comments} l
            INNER JOIN {$wpdb->posts} p ON p.ID = l.comment_post_ID
            WHERE l.comment_type = 'lending'
              AND l.comment_approved = 'lent'
              AND l.user_id > 0
              AND p.post_type = 'shared_item'
              AND p.post_status = 'publish'
            ORDER BY p.post_title ASC
        ");
        foreach ($lent_items as $lent_item) {
            $user_id = (string) intval($lent_item->user_id);
            if (!isset($lent_items_by_member[$user_id])) {
                $lent_items_by_member[$user_id] = array();
            }
            $lent_items_by_member[$user_id][] = array(
                'title' => $lent_item->post_title,
                'return_date' => $lent_item->return_date,
                'expired' => !empty($lent_item->return_date_iso) && $lent_item->return_date_iso < $today,
            );
        }
    ?>

<table cellspacing="2" cellpadding="5" style="width: 100%;" class="form-table">
    <tbody>
    <tr class="form-field">
        <th valign="top" scope="row">
            <label for="user_ID"><?php _e('User', 'sharing-club')?></label>
        </th>
        <td>
            <?php scwp_generate_lending_member_select(intval($item['user_id'])); ?>
        </td>
    </tr>
    <tr class="form-field">
        <th valign="top" scope="row">
            <label for="object_autocomplete"><?php _e('Object', 'sharing-club')?></label>
        </th>
        <td>
            <?php
            $object_options = array();
            $object_titles_query = "
                SELECT p.ID, p.post_title,
                       CASE WHEN l.comment_approved = 'lent' THEN 1 ELSE 0 END AS is_lent
                FROM {$wpdb->posts} p
                LEFT JOIN {$wpdb->comments} l
                    ON p.ID = l.comment_post_ID
                   AND l.comment_approved = 'lent'
                WHERE p.post_type = 'shared_item'
                  AND p.post_status = 'publish'
                ORDER BY p.post_title ASC
            ";

            $object_id = intval($item['comment_post_ID']);
            $object_title = '';

            $objects = $wpdb->get_results($object_titles_query);
            foreach ($objects as $object) {
                $object_options[] = array(
                    'id' => intval($object->ID),
                    'title' => $object->post_title,
                    // Mark as lent if it's not the current object being edited
                    'lent' => !empty($object->is_lent) && intval($object->ID) !== $object_id,
                );
                if (intval($object->ID) === $object_id) {
                    $object_title = $object->post_title;
                }
            }
            ?>
            <input type="hidden" name="comment_post_ID" id="comment_post_ID" value="<?php echo esc_attr($object_id) ?>" />
            <style>
                .scwp-object-autocomplete { position: relative; }
                .scwp-object-autocomplete input[type="text"] { box-sizing: border-box; width: 100%; }
                .scwp-object-results { box-sizing: border-box; display: none; position: absolute; top: 100%; left: 0; z-index: 1000; width: 100%; max-height: 220px; overflow: auto; border: 1px solid #ccd0d4; background: #fff; box-shadow: 0 2px 8px rgba(0, 0, 0, .15); }
                .scwp-object-result { box-sizing: border-box; min-height: 44px; padding: 12px 10px; border-bottom: 1px solid #eee; cursor: pointer; }
                .scwp-object-result:not(.is-disabled):hover { background: #f0f6fc; }
                .scwp-object-result.is-disabled { color: #777; background: #f3f3f3; cursor: not-allowed; }
            </style>
            <div class="scwp-object-autocomplete">
                <input type="text" id="object_autocomplete" name="object_autocomplete" value="<?php echo esc_attr($object_title) ?>" autocomplete="off" />
                <div id="object_autocomplete_results" class="scwp-object-results"></div>
            </div>
            <script type="application/json" id="scwp-object-options"><?php echo wp_json_encode($object_options, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?></script>
            <script type="application/json" id="scwp-member-lent-items"><?php echo wp_json_encode($lent_items_by_member, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?></script>
        </td>
    </tr>
    <tr class="form-field">
        <th valign="top" scope="row">
            <label for="name"><?php _e('Lending date', 'sharing-club')?></label>
        </th>
        <td>
            <input id="comment_date" name="comment_date" type="date" value="<?php echo esc_attr(substr($item['comment_date'], 0, 10))?>" size="20" required />
        </td>
    </tr>
    <tr class="form-field">
        <th valign="top" scope="row">
            <label for="name"><?php _e('Return date', 'sharing-club')?></label>
        </th>
        <td>
            <input id="comment_date_gmt" name="comment_date_gmt" type="date" value="<?php echo esc_attr($item['comment_date_gmt'])?>" size="20" required />
        </td>
    </tr>
    <?php if (!empty($item['comment_ID'])): ?>
    <tr class="form-field">
        <th valign="top" scope="row">
            <label for="comment_content"><?php _e('Reviews', 'sharing-club')?></label>
        </th>
        <td>
            <textarea id="comment_content" name="comment_content" style="width: 95%"><?php echo stripslashes(esc_html($item['comment_content']))?></textarea>
        </td>
    </tr>
    <tr class="form-field">
        <th valign="top" scope="row">
            <label for="comment_agent"><?php _e('Admin notes', 'sharing-club')?></label>
        </th>
        <td>
            <input id="comment_agent" name="comment_agent" type="text" style="width: 95%" value="<?php echo stripslashes(esc_html($item['comment_agent']))?>"/>
        </td>
    </tr>
    <tr class="form-field">
        <th valign="top" scope="row">
            <label for="comment_karma"><?php _e('Rating', 'sharing-club')?></label>
        </th>
        <td>
            <input id="comment_karma" name="comment_karma" type="text" style="width: 10%" value="<?php echo esc_attr($item['comment_karma'])?>" size="50" />
        </td>
    </tr>
    <?php endif; ?>
        
    </tbody>
</table>
<?php
}