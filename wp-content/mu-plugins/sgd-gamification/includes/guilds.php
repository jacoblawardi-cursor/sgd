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
        leader_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        member_ids TEXT DEFAULT NULL,
        created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY title_idx (title),
        KEY leader_idx (leader_id)
    ) $charset_collate;";
    $wpdb->query( $sql );
    sgd_ensure_guilds_schema();
}

/**
 * Idempotent migration: ensure `leader_id` column exists on existing wp_sgd_guilds tables.
 */
function sgd_ensure_guilds_schema() {
    static $checked = false;
    if ( $checked ) {
        return;
    }
    $checked = true;

    global $wpdb;
    $table = $wpdb->prefix . 'sgd_guilds';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
        return;
    }
    $col = $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'leader_id'" );
    if ( ! $col ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN leader_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER icon, ADD KEY leader_idx (leader_id)" );
    }
}

/**
 * Director-only RBAC check for Guild CRUD & Leader assignment.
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
 * Fetch guilds where the given user is assigned as Guild Leader.
 */
function sgd_get_guilds_led_by_user( $user_id = 0 ) {
    $user_id = (int) ( $user_id ?: get_current_user_id() );
    if ( $user_id <= 0 ) {
        return [];
    }
    $all = sgd_get_guilds();
    $led = [];
    foreach ( $all as $g ) {
        if ( (int) ( $g->leader_id ?? 0 ) === $user_id ) {
            $led[] = $g;
        }
    }
    return $led;
}

/**
 * Return true if the user is currently assigned as Guild Leader of at least one guild.
 */
function sgd_user_is_guild_leader( $user_id = 0 ) {
    return count( sgd_get_guilds_led_by_user( $user_id ) ) > 0;
}

/**
 * Return true if the user can open the Guild page (Director or an assigned Guild Leader).
 */
function sgd_user_can_access_guild_page( $user_id = 0 ) {
    $user_id = (int) ( $user_id ?: get_current_user_id() );
    if ( $user_id <= 0 ) {
        return false;
    }
    return sgd_user_can_manage_guilds( $user_id ) || sgd_user_is_guild_leader( $user_id );
}

/**
 * Check whether $user_id can assign a custom title to members of $guild (Guild Leader of $guild or Director).
 */
function sgd_user_can_assign_guild_member_title( $guild, $user_id = 0 ) {
    $user_id = (int) ( $user_id ?: get_current_user_id() );
    if ( $user_id <= 0 || ! $guild ) {
        return false;
    }
    if ( sgd_user_can_manage_guilds( $user_id ) ) {
        return true;
    }
    $leader_id = is_object( $guild ) ? (int) ( $guild->leader_id ?? 0 ) : (int) ( $guild['leader_id'] ?? 0 );
    return $leader_id > 0 && $leader_id === $user_id;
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
    sgd_ensure_guilds_schema();
    $rows = (array) $wpdb->get_results( "SELECT * FROM `$table` ORDER BY id DESC" );
    foreach ( $rows as $row ) {
        $row->member_id_list = sgd_parse_guild_member_ids( $row->member_ids ?? '' );
        $row->leader_id      = (int) ( $row->leader_id ?? 0 );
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
        $other_guilds = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, leader_id, member_ids FROM `$table` WHERE id != %d", $guild_id ) );
        foreach ( $other_guilds as $og ) {
            $og_ids   = sgd_parse_guild_member_ids( $og->member_ids ?? '' );
            $diff     = array_values( array_diff( $og_ids, $new_member_ids ) );
            $og_ldr   = (int) ( $og->leader_id ?? 0 );
            $next_ldr = ( $og_ldr > 0 && in_array( $og_ldr, $new_member_ids, true ) ) ? 0 : $og_ldr;
            if ( count( $diff ) !== count( $og_ids ) || $next_ldr !== $og_ldr ) {
                $wpdb->update(
                    $table,
                    [
                        'member_ids' => implode( ',', $diff ),
                        'leader_id'  => $next_ldr,
                        'updated_at' => current_time( 'mysql' ),
                    ],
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
        'sgd_guild_set_leader',
        'sgd_guild_assign_member_title',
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
    $is_director     = sgd_user_can_manage_guilds( $current_user_id );

    global $wpdb;
    $table = $wpdb->prefix . 'sgd_guilds';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
        sgd_install_guilds_table();
    } else {
        sgd_ensure_guilds_schema();
    }
    $now = current_time( 'mysql' );

    // Action allowed for Guild Leader of that specific guild (or Director): Assign Custom Title to Member
    if ( $action === 'sgd_guild_assign_member_title' ) {
        $guild_id     = (int) ( $_POST['guild_id'] ?? 0 );
        $member_id    = (int) ( $_POST['member_id'] ?? 0 );
        $custom_title = trim( sanitize_text_field( wp_unslash( $_POST['custom_title'] ?? '' ) ) );
        $custom_title = function_exists( 'mb_substr' ) ? mb_substr( $custom_title, 0, 40 ) : substr( $custom_title, 0, 40 );

        $guild = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $guild_id ) );
        if ( ! $guild ) {
            sgd_set_flash( 'error', '⚠️ Guild tidak ditemukan.' );
            wp_safe_redirect( $guild_url );
            exit;
        }
        if ( ! sgd_user_can_assign_guild_member_title( $guild, $current_user_id ) ) {
            sgd_set_flash( 'error', '⛔ Akses Ditolak: Hanya Guild Leader dari Guild ini (atau Direktur) yang dapat memberikan Custom Title.' );
            wp_safe_redirect( $guild_url );
            exit;
        }

        $member_ids = sgd_parse_guild_member_ids( $guild->member_ids ?? '' );
        if ( $member_id <= 0 || ! in_array( $member_id, $member_ids, true ) || ! get_user_by( 'id', $member_id ) ) {
            sgd_set_flash( 'error', '⚠️ User tersebut bukan anggota Guild ini.' );
            wp_safe_redirect( $guild_url );
            exit;
        }
        if ( $custom_title === '' ) {
            sgd_set_flash( 'error', '⚠️ Custom Title tidak boleh kosong.' );
            wp_safe_redirect( $guild_url );
            exit;
        }

        update_user_meta( $member_id, 'sgd_hero_title', $custom_title );
        $unlocked = get_user_meta( $member_id, 'sgd_unlocked_titles', true );
        if ( ! is_array( $unlocked ) ) {
            $unlocked = [];
        }
        if ( ! in_array( $custom_title, $unlocked, true ) ) {
            $unlocked[] = $custom_title;
            update_user_meta( $member_id, 'sgd_unlocked_titles', $unlocked );
        }

        $target_u = get_user_by( 'id', $member_id );
        sgd_set_flash( 'celebration', "👑 Custom Title \"{$custom_title}\" berhasil diberikan kepada {$target_u->display_name}!" );
        wp_safe_redirect( $guild_url );
        exit;
    }

    // All remaining actions (Create / Edit / Delete Guild, Assign Leader, Assign / Remove Members) are Director-only
    if ( ! $is_director ) {
        if ( function_exists( 'sgd_set_flash' ) ) {
            sgd_set_flash( 'error', '⛔ Akses Ditolak: Hanya Direktur yang dapat mengelola struktur Guild.' );
        }
        wp_safe_redirect( function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( 'home' ) : home_url( '/' ) );
        exit;
    }

    // 1. Create or Edit Guild (with Guild Leader)
    if ( $action === 'sgd_guild_save' ) {
        $guild_id    = (int) ( $_POST['guild_id'] ?? 0 );
        $title       = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
        $description = sanitize_text_field( wp_unslash( $_POST['description'] ?? '' ) );
        $icon        = sgd_sanitize_guild_icon( wp_unslash( $_POST['icon'] ?? '🛡️' ) );
        $leader_id   = max( 0, (int) ( $_POST['leader_id'] ?? 0 ) );
        $raw_members = isset( $_POST['member_ids'] ) && is_array( $_POST['member_ids'] ) ? $_POST['member_ids'] : [];

        if ( $leader_id > 0 && ! get_user_by( 'id', $leader_id ) ) {
            $leader_id = 0;
        }

        // Validate member IDs exist as real WP users (and auto-include assigned Guild Leader)
        $valid_members = [];
        foreach ( sgd_parse_guild_member_ids( $raw_members ) as $uid ) {
            if ( get_user_by( 'id', $uid ) ) {
                $valid_members[] = $uid;
            }
        }
        if ( $leader_id > 0 && ! in_array( $leader_id, $valid_members, true ) ) {
            array_unshift( $valid_members, $leader_id );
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
                'leader_id'   => $leader_id,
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
                'leader_id'   => $leader_id,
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

    // 2. Quick Assign / Change Guild Leader (Director Only)
    if ( $action === 'sgd_guild_set_leader' ) {
        $guild_id  = (int) ( $_POST['guild_id'] ?? 0 );
        $leader_id = max( 0, (int) ( $_POST['leader_id'] ?? 0 ) );
        $existing  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $guild_id ) );
        if ( $existing ) {
            if ( $leader_id > 0 && ! get_user_by( 'id', $leader_id ) ) {
                $leader_id = 0;
            }
            $cur  = sgd_parse_guild_member_ids( $existing->member_ids ?? '' );
            $next = $cur;
            if ( $leader_id > 0 && ! in_array( $leader_id, $next, true ) ) {
                array_unshift( $next, $leader_id );
            }
            $wpdb->update( $table, [
                'leader_id'  => $leader_id,
                'member_ids' => implode( ',', $next ),
                'updated_at' => $now,
            ], [ 'id' => $guild_id ] );
            sgd_sync_guild_members( $guild_id, (string) $existing->title, $next, $cur );
            if ( $leader_id > 0 ) {
                $lu = get_user_by( 'id', $leader_id );
                sgd_set_flash( 'celebration', "👑 {$lu->display_name} ditunjuk sebagai Guild Leader untuk \"{$existing->title}\"!" );
            } else {
                sgd_set_flash( 'success', "Guild Leader untuk \"{$existing->title}\" dikosongkan." );
            }
        }
        wp_safe_redirect( $guild_url );
        exit;
    }

    // 3. Delete Guild
    if ( $action === 'sgd_guild_delete' ) {
        $guild_id = (int) ( $_POST['guild_id'] ?? 0 );
        $existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $guild_id ) );
        if ( $existing ) {
            $old_members = sgd_parse_guild_member_ids( $existing->member_ids ?? '' );
            $wpdb->delete( $table, [ 'id' => $guild_id ] );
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

    // 4. Quick Assign Member to Guild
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

    // 5. Quick Remove Member from Guild
    if ( $action === 'sgd_guild_remove_member' ) {
        $guild_id = (int) ( $_POST['guild_id'] ?? 0 );
        $uid      = (int) ( $_POST['member_id'] ?? 0 );
        $existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $guild_id ) );
        if ( $existing && $uid > 0 ) {
            $cur      = sgd_parse_guild_member_ids( $existing->member_ids ?? '' );
            $next     = array_values( array_diff( $cur, [ $uid ] ) );
            $next_ldr = ( (int) ( $existing->leader_id ?? 0 ) === $uid ) ? 0 : (int) ( $existing->leader_id ?? 0 );
            $wpdb->update( $table, [
                'member_ids' => implode( ',', $next ),
                'leader_id'  => $next_ldr,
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
