<?php
/**
 * SGD Guild & Department Management Engine (Director Only)
 *
 * - Only Director (tier === 'direktur', including Administrator) can create, edit, delete guilds,
 *   choose guild icons, and assign or remove guild members.
 * - Syncs member assignments with each user's `sgd_faction` user meta so Leaderboard & Profile
 *   automatically display the Director's custom guilds, icons, descriptions, and member rosters.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Create the wp_sgd_guilds table if it does not yet exist.
 */
function sgd_install_guilds_table() {
    global $wpdb;
    $table           = $wpdb->prefix . 'sgd_guilds';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE IF NOT EXISTS `$table` (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        title VARCHAR(150) NOT NULL,
        description VARCHAR(300) NOT NULL DEFAULT '',
        icon VARCHAR(32) NOT NULL DEFAULT '🛡️',
        member_ids TEXT DEFAULT NULL,
        created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY title_idx (title)
    ) $charset_collate;";
    $wpdb->query( $sql );
}

/**
 * Director-only RBAC check for Guild management.
 * Strictly blocks Manager and Teknisi roles.
 */
function sgd_user_can_manage_guilds( $user_id = 0 ) {
    if ( ! $user_id ) {
        $user_id = get_current_user_id();
    }
    $user_id = (int) $user_id;
    if ( $user_id <= 0 ) {
        return false;
    }
    if ( function_exists( 'sgd_get_user_role_tier' ) ) {
        return sgd_get_user_role_tier( $user_id ) === 'direktur';
    }
    return user_can( $user_id, 'administrator' );
}

/**
 * Curated icon choices for Guilds / Departments.
 */
function sgd_get_guild_icon_options() {
    return [
        '🛡️' => 'Shield / Command',
        '👑' => 'Leadership / Direksi',
        '🏗️' => 'Konstruksi / Proyek',
        '🔧' => 'Teknisi / Lapangan',
        '💼' => 'Manajemen / PMO',
        '💰' => 'Finance / Treasury',
        '🧾' => 'Pajak / Legal',
        '📦' => 'Logistik / Procurement',
        '📐' => 'Engineering / Desain',
        '💻' => 'IT / Digital',
        '📋' => 'Admin / HRGA',
        '⚡' => 'MEP / Operasional',
        '🎯' => 'Sales / Marketing',
        '🌿' => 'SGD Core',
        '🦁' => 'Vanguard',
        '🔮' => 'Strategy',
    ];
}

/**
 * Sanitize chosen guild icon against allowed whitelist.
 */
function sgd_sanitize_guild_icon( $icon ) {
    $icon    = trim( (string) $icon );
    $allowed = array_keys( sgd_get_guild_icon_options() );
    if ( in_array( $icon, $allowed, true ) ) {
        return $icon;
    }
    return '🛡️';
}

/**
 * Parse comma-separated member_ids string into unique positive integer array.
 */
function sgd_parse_guild_member_ids( $raw ) {
    if ( is_array( $raw ) ) {
        $ids = array_map( 'intval', $raw );
    } else {
        $ids = array_map( 'intval', explode( ',', (string) $raw ) );
    }
    $ids = array_values( array_unique( array_filter( $ids, function( $v ) {
        return $v > 0;
    } ) ) );
    return $ids;
}

/**
 * Fetch all guilds ordered by newest/title, with hydrated member_id_list array.
 */
function sgd_get_guilds() {
    global $wpdb;
    $table = $wpdb->prefix . 'sgd_guilds';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
        sgd_install_guilds_table();
        return [];
    }
    $rows = (array) $wpdb->get_results( "SELECT * FROM `$table` ORDER BY id DESC" );
    foreach ( $rows as $row ) {
        $row->member_id_list = sgd_parse_guild_member_ids( $row->member_ids ?? '' );
    }
    return $rows;
}

/**
 * Return count of custom guilds for nav badge.
 */
function sgd_get_guilds_count() {
    global $wpdb;
    $table = $wpdb->prefix . 'sgd_guilds';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
        return 0;
    }
    return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table`" );
}

/**
 * Sync guild membership changes with other guilds (single primary guild per user)
 * and update each affected user's `sgd_faction` user meta.
 */
function sgd_sync_guild_members( $guild_id, $guild_title, $new_member_ids, $old_member_ids = [], $old_title = '' ) {
    global $wpdb;
    $table          = $wpdb->prefix . 'sgd_guilds';
    $guild_id       = (int) $guild_id;
    $new_member_ids = sgd_parse_guild_member_ids( $new_member_ids );
    $old_member_ids = sgd_parse_guild_member_ids( $old_member_ids );

    // Remove newly assigned members from any OTHER guild so each user belongs cleanly to one guild
    if ( ! empty( $new_member_ids ) ) {
        $other_guilds = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, member_ids FROM `$table` WHERE id != %d", $guild_id ) );
        foreach ( $other_guilds as $og ) {
            $og_ids = sgd_parse_guild_member_ids( $og->member_ids ?? '' );
            $diff   = array_values( array_diff( $og_ids, $new_member_ids ) );
            if ( count( $diff ) !== count( $og_ids ) ) {
                $wpdb->update(
                    $table,
                    [ 'member_ids' => implode( ',', $diff ), 'updated_at' => current_time( 'mysql' ) ],
                    [ 'id' => (int) $og->id ]
                );
            }
        }
    }

    // Update sgd_faction meta for all current members of this guild
    foreach ( $new_member_ids as $uid ) {
        update_user_meta( $uid, 'sgd_faction', $guild_title );
    }

    // Clear sgd_faction meta for members removed from this guild (if it still matches this guild's title)
    $removed = array_diff( $old_member_ids, $new_member_ids );
    $match_titles = array_filter( array_unique( [ $guild_title, $old_title ] ) );
    foreach ( $removed as $uid ) {
        $cur_fac = (string) get_user_meta( $uid, 'sgd_faction', true );
        if ( in_array( $cur_fac, $match_titles, true ) ) {
            delete_user_meta( $uid, 'sgd_faction' );
        }
    }
}

/**
 * Handle Director-only Guild POST actions with strict server-side RBAC + CSRF nonce verification.
 */
function sgd_handle_guild_actions() {
    if ( ! isset( $_POST['sgd_action'] ) ) {
        return;
    }

    $action        = sanitize_text_field( $_POST['sgd_action'] );
    $guild_actions = [
        'sgd_guild_save',
        'sgd_guild_delete',
        'sgd_guild_add_member',
        'sgd_guild_remove_member',
    ];
    if ( ! in_array( $action, $guild_actions, true ) ) {
        return;
    }

    $guild_url = function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( 'guild' ) : home_url( '/?sgd_page=guild' );

    if ( ! is_user_logged_in() ) {
        if ( function_exists( 'sgd_set_flash' ) ) {
            sgd_set_flash( 'error', '⚠️ Silakan masuk terlebih dahulu.' );
        }
        wp_safe_redirect( function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( 'login' ) : home_url( '/' ) );
        exit;
    }

    // Verify CSRF nonce
    $nonce = sanitize_text_field( $_POST['sgd_guild_nonce'] ?? '' );
    if ( ! wp_verify_nonce( $nonce, 'sgd_guild_action' ) ) {
        if ( function_exists( 'sgd_set_flash' ) ) {
            sgd_set_flash( 'error', '⛔ Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.' );
        }
        wp_safe_redirect( $guild_url );
        exit;
    }

    $current_user_id = get_current_user_id();
    if ( ! sgd_user_can_manage_guilds( $current_user_id ) ) {
        if ( function_exists( 'sgd_set_flash' ) ) {
            sgd_set_flash( 'error', '⛔ Akses Ditolak: Hanya Direktur yang dapat mengelola Guild.' );
        }
        wp_safe_redirect( function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( 'home' ) : home_url( '/' ) );
        exit;
    }

    global $wpdb;
    $table = $wpdb->prefix . 'sgd_guilds';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
        sgd_install_guilds_table();
    }
    $now = current_time( 'mysql' );

    // 1. Create or Edit Guild
    if ( $action === 'sgd_guild_save' ) {
        $guild_id    = (int) ( $_POST['guild_id'] ?? 0 );
        $title       = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
        $description = sanitize_text_field( wp_unslash( $_POST['description'] ?? '' ) );
        $icon        = sgd_sanitize_guild_icon( wp_unslash( $_POST['icon'] ?? '🛡️' ) );
        $raw_members = isset( $_POST['member_ids'] ) && is_array( $_POST['member_ids'] ) ? $_POST['member_ids'] : [];

        // Validate member IDs exist as real WP users
        $valid_members = [];
        foreach ( sgd_parse_guild_member_ids( $raw_members ) as $uid ) {
            if ( get_user_by( 'id', $uid ) ) {
                $valid_members[] = $uid;
            }
        }
        $members_csv = implode( ',', $valid_members );

        if ( $title === '' ) {
            sgd_set_flash( 'error', '⚠️ Judul Guild (Title) wajib diisi!' );
            wp_safe_redirect( $guild_url );
            exit;
        }

        if ( $guild_id > 0 ) {
            $existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $guild_id ) );
            if ( ! $existing ) {
                sgd_set_flash( 'error', '⚠️ Guild tidak ditemukan.' );
                wp_safe_redirect( $guild_url );
                exit;
            }
            $old_members = sgd_parse_guild_member_ids( $existing->member_ids ?? '' );
            $wpdb->update( $table, [
                'title'       => $title,
                'description' => $description,
                'icon'        => $icon,
                'member_ids'  => $members_csv,
                'updated_at'  => $now,
            ], [ 'id' => $guild_id ] );

            sgd_sync_guild_members( $guild_id, $title, $valid_members, $old_members, (string) $existing->title );
            sgd_set_flash( 'celebration', "{$icon} Guild \"{$title}\" berhasil diperbarui!" );
        } else {
            $wpdb->insert( $table, [
                'title'       => $title,
                'description' => $description,
                'icon'        => $icon,
                'member_ids'  => $members_csv,
                'created_by'  => $current_user_id,
                'created_at'  => $now,
                'updated_at'  => $now,
            ] );
            $new_id = (int) $wpdb->insert_id;
            if ( $new_id > 0 ) {
                sgd_sync_guild_members( $new_id, $title, $valid_members );
            }
            sgd_set_flash( 'celebration', "{$icon} Guild baru \"{$title}\" berhasil dibuat!" );
        }

        wp_safe_redirect( $guild_url );
        exit;
    }

    // 2. Delete Guild
    if ( $action === 'sgd_guild_delete' ) {
        $guild_id = (int) ( $_POST['guild_id'] ?? 0 );
        $existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $guild_id ) );
        if ( $existing ) {
            $old_members = sgd_parse_guild_member_ids( $existing->member_ids ?? '' );
            $wpdb->delete( $table, [ 'id' => $guild_id ] );
            // Clear sgd_faction for members whose faction matched deleted guild
            foreach ( $old_members as $uid ) {
                if ( (string) get_user_meta( $uid, 'sgd_faction', true ) === (string) $existing->title ) {
                    delete_user_meta( $uid, 'sgd_faction' );
                }
            }
            sgd_set_flash( 'success', "🗑️ Guild \"{$existing->title}\" telah dihapus." );
        }
        wp_safe_redirect( $guild_url );
        exit;
    }

    // 3. Quick Assign Member to Guild
    if ( $action === 'sgd_guild_add_member' ) {
        $guild_id = (int) ( $_POST['guild_id'] ?? 0 );
        $uid      = (int) ( $_POST['member_id'] ?? 0 );
        $existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $guild_id ) );
        $user_obj = $uid > 0 ? get_user_by( 'id', $uid ) : null;
        if ( $existing && $user_obj ) {
            $cur = sgd_parse_guild_member_ids( $existing->member_ids ?? '' );
            if ( ! in_array( $uid, $cur, true ) ) {
                $next = array_merge( $cur, [ $uid ] );
                $wpdb->update( $table, [
                    'member_ids' => implode( ',', $next ),
                    'updated_at' => $now,
                ], [ 'id' => $guild_id ] );
                sgd_sync_guild_members( $guild_id, (string) $existing->title, $next, $cur );
                sgd_set_flash( 'success', "✅ {$user_obj->display_name} ditambahkan ke Guild \"{$existing->title}\"." );
            }
        }
        wp_safe_redirect( $guild_url );
        exit;
    }

    // 4. Quick Remove Member from Guild
    if ( $action === 'sgd_guild_remove_member' ) {
        $guild_id = (int) ( $_POST['guild_id'] ?? 0 );
        $uid      = (int) ( $_POST['member_id'] ?? 0 );
        $existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $guild_id ) );
        if ( $existing && $uid > 0 ) {
            $cur  = sgd_parse_guild_member_ids( $existing->member_ids ?? '' );
            $next = array_values( array_diff( $cur, [ $uid ] ) );
            $wpdb->update( $table, [
                'member_ids' => implode( ',', $next ),
                'updated_at' => $now,
            ], [ 'id' => $guild_id ] );
            sgd_sync_guild_members( $guild_id, (string) $existing->title, $next, $cur );
            $u_obj = get_user_by( 'id', $uid );
            $u_lbl = $u_obj ? $u_obj->display_name : 'Anggota';
            sgd_set_flash( 'success', "➖ {$u_lbl} dikeluarkan dari Guild \"{$existing->title}\"." );
        }
        wp_safe_redirect( $guild_url );
        exit;
    }
}
