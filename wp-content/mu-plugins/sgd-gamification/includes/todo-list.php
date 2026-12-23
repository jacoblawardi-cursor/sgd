<?php
/**
 * SGD Simple To Do List Engine
 *
 * Lightweight list view companion to Kanban:
 * - Director, Manager, and Administrator can add, edit, toggle Open/Closed, delete, and resolve Help Beacons.
 * - Teknisi (and Employees) can view items and trigger the "Ask for Help" (Help Beacon) status with an optional note.
 * - Fields: Title, Assigned To, Reward, Status (open / closed), Help Beacon (none / requested / dispatched / resolved).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Create the wp_sgd_todo_list table if it does not yet exist.
 */
function sgd_install_todo_list_table() {
    global $wpdb;
    $table           = $wpdb->prefix . 'sgd_todo_list';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE IF NOT EXISTS `$table` (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        title VARCHAR(255) NOT NULL,
        assigned_to BIGINT UNSIGNED NOT NULL DEFAULT 0,
        reward INT NOT NULL DEFAULT 200,
        status VARCHAR(20) NOT NULL DEFAULT 'open',
        help_status VARCHAR(20) NOT NULL DEFAULT 'none',
        help_requested_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        help_notes TEXT DEFAULT NULL,
        help_requested_at DATETIME DEFAULT NULL,
        created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY status_idx (status),
        KEY assigned_idx (assigned_to),
        KEY help_idx (help_status)
    ) $charset_collate;";
    $wpdb->query( $sql );
}

/**
 * Check whether a user can add, edit, delete, and resolve help beacons on the To Do List.
 * Allowed: Administrator, Direktur, and Manager.
 */
function sgd_user_can_manage_todo_list( $user_id = 0 ) {
    if ( ! $user_id ) {
        $user_id = get_current_user_id();
    }
    $user_id = (int) $user_id;
    if ( $user_id <= 0 ) {
        return false;
    }
    if ( user_can( $user_id, 'administrator' ) ) {
        return true;
    }
    if ( function_exists( 'sgd_get_user_role_tier' ) ) {
        $tier = sgd_get_user_role_tier( $user_id );
        return in_array( $tier, [ 'direktur', 'manager' ], true );
    }
    return false;
}

/**
 * Fetch To Do List items with optional filters.
 */
function sgd_get_todo_list_items( $args = [] ) {
    global $wpdb;
    $table = $wpdb->prefix . 'sgd_todo_list';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
        sgd_install_todo_list_table();
    }

    $where  = [ '1=1' ];
    $params = [];

    $status = sanitize_text_field( $args['status'] ?? '' );
    if ( in_array( $status, [ 'open', 'closed' ], true ) ) {
        $where[]  = 'status = %s';
        $params[] = $status;
    }

    $assigned_for = (int) ( $args['assigned_for'] ?? 0 );
    if ( $assigned_for > 0 ) {
        $where[]  = '(assigned_to = 0 OR assigned_to = %d)';
        $params[] = $assigned_for;
    }

    $where_sql = implode( ' AND ', $where );
    $sql       = "SELECT * FROM `$table` WHERE $where_sql ORDER BY (help_status = 'requested') DESC, (status = 'open') DESC, id DESC";

    if ( ! empty( $params ) ) {
        $sql = $wpdb->prepare( $sql, $params );
    }

    return (array) $wpdb->get_results( $sql );
}

/**
 * Return quick badge counts (open items & active help beacons) for the navigation tab.
 */
function sgd_get_todo_list_counts() {
    global $wpdb;
    $table = $wpdb->prefix . 'sgd_todo_list';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
        return [ 'open' => 0, 'sos' => 0 ];
    }
    $open = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table` WHERE status = 'open'" );
    $sos  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table` WHERE status = 'open' AND help_status = 'requested'" );
    return [ 'open' => $open, 'sos' => $sos ];
}

/**
 * Handle To Do List POST form actions with server-side RBAC + CSRF nonce verification.
 */
function sgd_handle_todo_list_actions() {
    if ( ! isset( $_POST['sgd_action'] ) ) {
        return;
    }

    $action = sanitize_text_field( $_POST['sgd_action'] );
    $todo_actions = [
        'sgd_todo_save',
        'sgd_todo_delete',
        'sgd_todo_toggle_status',
        'sgd_todo_ask_help',
        'sgd_todo_update_help',
    ];
    if ( ! in_array( $action, $todo_actions, true ) ) {
        return;
    }

    $todo_url = function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( 'todo-list' ) : home_url( '/?sgd_page=todo-list' );

    if ( ! is_user_logged_in() ) {
        if ( function_exists( 'sgd_set_flash' ) ) {
            sgd_set_flash( 'error', '⚠️ Silakan masuk terlebih dahulu.' );
        }
        wp_safe_redirect( function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( 'login' ) : home_url( '/' ) );
        exit;
    }

    // Verify CSRF nonce
    $nonce = sanitize_text_field( $_POST['sgd_todo_nonce'] ?? '' );
    if ( ! wp_verify_nonce( $nonce, 'sgd_todo_list_action' ) ) {
        if ( function_exists( 'sgd_set_flash' ) ) {
            sgd_set_flash( 'error', '⛔ Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.' );
        }
        wp_safe_redirect( $todo_url );
        exit;
    }

    global $wpdb;
    $table           = $wpdb->prefix . 'sgd_todo_list';
    $current_user_id = get_current_user_id();
    $can_manage      = sgd_user_can_manage_todo_list( $current_user_id );
    $now             = current_time( 'mysql' );

    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
        sgd_install_todo_list_table();
    }

    // 1. Add or Edit To Do Item (Director, Manager, Admin only)
    if ( $action === 'sgd_todo_save' ) {
        if ( ! $can_manage ) {
            sgd_set_flash( 'error', '⛔ Akses Ditolak: Hanya Direktur atau Manager yang dapat menambah atau mengubah To Do List.' );
            wp_safe_redirect( $todo_url );
            exit;
        }

        $item_id     = (int) ( $_POST['todo_id'] ?? 0 );
        $title       = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
        $assigned_to = max( 0, (int) ( $_POST['assigned_to'] ?? 0 ) );
        $reward      = max( 0, (int) ( $_POST['reward'] ?? 200 ) );
        $status_raw  = strtolower( sanitize_text_field( $_POST['status'] ?? 'open' ) );
        $status      = ( $status_raw === 'closed' || $status_raw === 'close' ) ? 'closed' : 'open';

        if ( $title === '' ) {
            sgd_set_flash( 'error', '⚠️ Judul tugas (Title) wajib diisi!' );
            wp_safe_redirect( $todo_url );
            exit;
        }

        if ( $assigned_to > 0 && ! get_user_by( 'id', $assigned_to ) ) {
            $assigned_to = 0;
        }

        if ( $item_id > 0 ) {
            $existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $item_id ) );
            if ( ! $existing ) {
                sgd_set_flash( 'error', '⚠️ Item To Do tidak ditemukan.' );
                wp_safe_redirect( $todo_url );
                exit;
            }
            $update_data = [
                'title'       => $title,
                'assigned_to' => $assigned_to,
                'reward'      => $reward,
                'status'      => $status,
                'updated_at'  => $now,
            ];
            if ( $status === 'closed' && $existing->help_status === 'requested' ) {
                $update_data['help_status'] = 'resolved';
            }
            $wpdb->update( $table, $update_data, [ 'id' => $item_id ] );
            sgd_set_flash( 'celebration', "✅ To Do \"{$title}\" berhasil diperbarui!" );
        } else {
            $wpdb->insert( $table, [
                'title'       => $title,
                'assigned_to' => $assigned_to,
                'reward'      => $reward,
                'status'      => $status,
                'help_status' => 'none',
                'created_by'  => $current_user_id,
                'created_at'  => $now,
                'updated_at'  => $now,
            ] );
            sgd_set_flash( 'celebration', "✅ To Do baru \"{$title}\" berhasil ditambahkan!" );
        }

        wp_safe_redirect( $todo_url );
        exit;
    }

    // 2. Quick Toggle Open / Closed (Director, Manager, Admin only)
    if ( $action === 'sgd_todo_toggle_status' ) {
        if ( ! $can_manage ) {
            sgd_set_flash( 'error', '⛔ Hanya Direktur atau Manager yang dapat mengubah status To Do.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        $item_id = (int) ( $_POST['todo_id'] ?? 0 );
        $item    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $item_id ) );
        if ( $item ) {
            $next_status = ( $item->status === 'open' ) ? 'closed' : 'open';
            $patch       = [ 'status' => $next_status, 'updated_at' => $now ];
            if ( $next_status === 'closed' && $item->help_status === 'requested' ) {
                $patch['help_status'] = 'resolved';
            }
            $wpdb->update( $table, $patch, [ 'id' => $item_id ] );
            $lbl = ( $next_status === 'closed' ) ? 'CLOSED' : 'OPEN';
            sgd_set_flash( 'success', "🔄 Status \"{$item->title}\" diubah menjadi {$lbl}." );
        }
        wp_safe_redirect( $todo_url );
        exit;
    }

    // 3. Delete To Do Item (Director, Manager, Admin only)
    if ( $action === 'sgd_todo_delete' ) {
        if ( ! $can_manage ) {
            sgd_set_flash( 'error', '⛔ Hanya Direktur atau Manager yang dapat menghapus item To Do.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        $item_id = (int) ( $_POST['todo_id'] ?? 0 );
        $item    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $item_id ) );
        if ( $item ) {
            $wpdb->delete( $table, [ 'id' => $item_id ] );
            sgd_set_flash( 'success', "🗑️ To Do \"{$item->title}\" telah dihapus." );
        }
        wp_safe_redirect( $todo_url );
        exit;
    }

    // 4. Teknisi (or assigned member) Ask for Help -> Activates Help Beacon
    if ( $action === 'sgd_todo_ask_help' ) {
        $item_id    = (int) ( $_POST['todo_id'] ?? 0 );
        $help_notes = sanitize_textarea_field( wp_unslash( $_POST['help_notes'] ?? '' ) );
        $item       = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $item_id ) );

        if ( ! $item ) {
            sgd_set_flash( 'error', '⚠️ Item To Do tidak ditemukan.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        if ( $item->status !== 'open' ) {
            sgd_set_flash( 'error', '⚠️ Tugas ini sudah berstatus CLOSED.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        if ( ! $can_manage && (int) $item->assigned_to > 0 && (int) $item->assigned_to !== (int) $current_user_id ) {
            sgd_set_flash( 'error', '⛔ Anda hanya dapat mengirim Help Beacon pada tugas yang ditugaskan kepada Anda atau All Heroes.' );
            wp_safe_redirect( $todo_url );
            exit;
        }

        $wpdb->update( $table, [
            'help_status'       => 'requested',
            'help_requested_by' => $current_user_id,
            'help_notes'        => $help_notes ?: 'Membutuhkan bantuan segera pada tugas ini.',
            'help_requested_at' => $now,
            'updated_at'        => $now,
        ], [ 'id' => $item_id ] );

        sgd_set_flash( 'celebration', "🚨 Help Beacon diaktifkan untuk \"{$item->title}\"! Manager & Direktur akan segera menindaklanjuti." );
        wp_safe_redirect( $todo_url );
        exit;
    }

    // 5. Director / Manager Update Help Beacon Status (Dispatched / Resolved / None)
    if ( $action === 'sgd_todo_update_help' ) {
        if ( ! $can_manage ) {
            sgd_set_flash( 'error', '⛔ Hanya Direktur atau Manager yang dapat mengubah status Help Beacon.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        $item_id  = (int) ( $_POST['todo_id'] ?? 0 );
        $new_help = sanitize_text_field( $_POST['help_status'] ?? 'dispatched' );
        if ( ! in_array( $new_help, [ 'none', 'requested', 'dispatched', 'resolved' ], true ) ) {
            $new_help = 'dispatched';
        }
        $item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $item_id ) );
        if ( $item ) {
            $patch = [ 'help_status' => $new_help, 'updated_at' => $now ];
            if ( $new_help === 'none' ) {
                $patch['help_notes'] = null;
            }
            $wpdb->update( $table, $patch, [ 'id' => $item_id ] );
            $labels = [
                'dispatched' => '🛡️ Help Dispatched',
                'resolved'   => '✅ Resolved',
                'none'       => 'None',
                'requested'  => '🚨 SOS Active',
            ];
            sgd_set_flash( 'success', "Help Beacon untuk \"{$item->title}\" diperbarui ke: " . ( $labels[ $new_help ] ?? $new_help ) );
        }
        wp_safe_redirect( $todo_url );
        exit;
    }
}
