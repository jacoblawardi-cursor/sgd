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
 * Create the wp_sgd_todo_list table if it does not yet exist and ensure schema migrations.
 */
function sgd_install_todo_list_table() {
    global $wpdb;
    $table           = $wpdb->prefix . 'sgd_todo_list';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE IF NOT EXISTS `$table` (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        title VARCHAR(255) NOT NULL,
        project_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        guild_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        assigned_to BIGINT UNSIGNED NOT NULL DEFAULT 0,
        reward INT NOT NULL DEFAULT 200,
        deadline DATE DEFAULT NULL,
        is_urgent TINYINT(1) NOT NULL DEFAULT 0,
        min_level INT UNSIGNED NOT NULL DEFAULT 1,
        completed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        completed_at DATETIME DEFAULT NULL,
        proof_photo_url TEXT DEFAULT NULL,
        proof_before_url TEXT DEFAULT NULL,
        completion_comment TEXT DEFAULT NULL,
        verified_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        verified_at DATETIME DEFAULT NULL,
        verification_notes TEXT DEFAULT NULL,
        prerequisite_todo_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        prerequisite_rule VARCHAR(40) DEFAULT NULL,
        prerequisite_conditions_json TEXT DEFAULT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'open',
        help_status VARCHAR(20) NOT NULL DEFAULT 'none',
        help_requested_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        help_notes TEXT DEFAULT NULL,
        help_requested_at DATETIME DEFAULT NULL,
        blocker_category VARCHAR(60) DEFAULT NULL,
        blocker_impact TEXT DEFAULT NULL,
        blocker_pic BIGINT UNSIGNED NOT NULL DEFAULT 0,
        blocked_at DATETIME DEFAULT NULL,
        created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY status_idx (status),
        KEY assigned_idx (assigned_to),
        KEY help_idx (help_status),
        KEY deadline_idx (deadline),
        KEY project_idx (project_id),
        KEY guild_idx (guild_id),
        KEY urgent_idx (is_urgent)
    ) $charset_collate;";
    $wpdb->query( $sql );
    sgd_ensure_todo_list_schema();
}

/**
 * Idempotent migration: ensure `deadline`, `project_id`, `guild_id`, `is_urgent`, `min_level`, `completed_by`, `completed_at` exist.
 */
function sgd_ensure_todo_list_schema() {
    static $checked = false;
    if ( $checked ) {
        return;
    }
    $checked = true;

    global $wpdb;
    $table = $wpdb->prefix . 'sgd_todo_list';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
        return;
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'deadline'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN deadline DATE DEFAULT NULL AFTER reward, ADD KEY deadline_idx (deadline)" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'project_id'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN project_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER title, ADD KEY project_idx (project_id)" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'guild_id'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN guild_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER project_id, ADD KEY guild_idx (guild_id)" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'is_urgent'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN is_urgent TINYINT(1) NOT NULL DEFAULT 0 AFTER deadline, ADD KEY urgent_idx (is_urgent)" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'min_level'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN min_level INT UNSIGNED NOT NULL DEFAULT 1 AFTER is_urgent" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'completed_by'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN completed_by BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER min_level" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'completed_at'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN completed_at DATETIME DEFAULT NULL AFTER completed_by" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'proof_photo_url'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN proof_photo_url TEXT DEFAULT NULL AFTER completed_at" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'completion_comment'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN completion_comment TEXT DEFAULT NULL AFTER proof_photo_url" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'verified_by'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN verified_by BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER completion_comment" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'verified_at'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN verified_at DATETIME DEFAULT NULL AFTER verified_by" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'verification_notes'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN verification_notes TEXT DEFAULT NULL AFTER verified_at" );
    }
    // Ensure status column can hold 'pending_verification' (20 chars) cleanly
    $st_col = $wpdb->get_row( "SHOW COLUMNS FROM `$table` LIKE 'status'" );
    if ( $st_col && stripos( (string) ( $st_col->Type ?? '' ), 'varchar(20)' ) !== false ) {
        $wpdb->query( "ALTER TABLE `$table` MODIFY COLUMN status VARCHAR(30) NOT NULL DEFAULT 'open'" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'blocker_category'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN blocker_category VARCHAR(60) DEFAULT NULL AFTER help_requested_at" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'blocker_impact'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN blocker_impact TEXT DEFAULT NULL AFTER blocker_category" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'blocker_pic'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN blocker_pic BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER blocker_impact" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'blocked_at'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN blocked_at DATETIME DEFAULT NULL AFTER blocker_pic" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'proof_before_url'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN proof_before_url TEXT DEFAULT NULL AFTER proof_photo_url" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'prerequisite_todo_id'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN prerequisite_todo_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER verification_notes" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'prerequisite_rule'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN prerequisite_rule VARCHAR(40) DEFAULT NULL AFTER prerequisite_todo_id" );
    }
    if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'prerequisite_conditions_json'" ) ) {
        $wpdb->query( "ALTER TABLE `$table` ADD COLUMN prerequisite_conditions_json TEXT DEFAULT NULL AFTER prerequisite_rule" );
    }
}

/**
 * Convert numeric min_level <-> Quest Rank letter (F..S) used in Figma Simple Project screens.
 */
function sgd_todo_level_to_rank_letter( $min_level ) {
    $lv = max( 1, (int) $min_level );
    if ( $lv >= 20 ) return 'S';
    if ( $lv >= 15 ) return 'A';
    if ( $lv >= 10 ) return 'B';
    if ( $lv >= 8 )  return 'C';
    if ( $lv >= 6 )  return 'D';
    if ( $lv >= 4 )  return 'E';
    return 'F';
}

function sgd_todo_rank_letter_to_level( $rank ) {
    $map = [ 'F' => 1, 'E' => 4, 'D' => 6, 'C' => 8, 'B' => 10, 'A' => 15, 'S' => 20 ];
    $key = strtoupper( trim( (string) $rank ) );
    return $map[ $key ] ?? 1;
}

/**
 * Parse normalized multi-condition prerequisite rules for a To Do item (Figma 61:3680 / 61:3719 / 61:3755).
 * Falls back cleanly to single prerequisite_todo_id + prerequisite_rule when JSON is empty.
 */
function sgd_parse_todo_prerequisite_conditions( $item ) {
    $pid      = is_object( $item ) ? (int) ( $item->prerequisite_todo_id ?? 0 ) : (int) ( $item['prerequisite_todo_id'] ?? 0 );
    $rule     = is_object( $item ) ? (string) ( $item->prerequisite_rule ?? '' ) : (string) ( $item['prerequisite_rule'] ?? '' );
    $raw_json = is_object( $item ) ? (string) ( $item->prerequisite_conditions_json ?? '' ) : (string) ( $item['prerequisite_conditions_json'] ?? '' );

    $logic = 'and';
    $type  = 'done_required';
    if ( $rule !== '' ) {
        if ( strpos( $rule, ':' ) !== false ) {
            list( $p_logic, $p_type ) = explode( ':', $rule, 2 );
            if ( in_array( strtolower( $p_logic ), [ 'and', 'or' ], true ) ) {
                $logic = strtolower( $p_logic );
            }
            if ( $p_type !== '' ) {
                $type = sanitize_key( $p_type );
            }
        } else {
            $type = sanitize_key( $rule );
        }
    }

    $valid_types = [ 'done_required', 'verified_required', 'material_ready', 'authorization', 'schedule_ready' ];
    if ( ! in_array( $type, $valid_types, true ) ) {
        $type = 'done_required';
    }

    $conds = [];
    if ( $raw_json !== '' ) {
        $decoded = json_decode( $raw_json, true );
        if ( is_array( $decoded ) ) {
            foreach ( $decoded as $c ) {
                if ( ! is_array( $c ) ) {
                    continue;
                }
                $c_type = sanitize_key( $c['type'] ?? 'done_required' );
                if ( ! in_array( $c_type, $valid_types, true ) ) {
                    $c_type = 'done_required';
                }
                $c_ref = max( 0, (int) ( $c['ref_todo_id'] ?? 0 ) );
                if ( in_array( $c_type, [ 'done_required', 'verified_required' ], true ) && $c_ref <= 0 ) {
                    continue;
                }
                $conds[] = [
                    'type'        => $c_type,
                    'ref_todo_id' => in_array( $c_type, [ 'done_required', 'verified_required' ], true ) ? $c_ref : 0,
                    'pic'         => sanitize_text_field( (string) ( $c['pic'] ?? '' ) ),
                    'note'        => sanitize_text_field( (string) ( $c['note'] ?? '' ) ),
                    'met'         => ! empty( $c['met'] ),
                ];
            }
        }
    }

    if ( empty( $conds ) && $pid > 0 ) {
        $conds[] = [
            'type'        => in_array( $type, [ 'done_required', 'verified_required' ], true ) ? $type : 'done_required',
            'ref_todo_id' => $pid,
            'pic'         => '',
            'note'        => '',
            'met'         => false,
        ];
    }

    return [
        'logic'      => $logic,
        'rule_type'  => ! empty( $conds ) ? $conds[0]['type'] : $type,
        'conditions' => $conds,
    ];
}

/**
 * Evaluate whether a To Do item is gated by unfinished prerequisite conditions (Figma Prasyarat tugas & Tiga kondisi).
 * Note: Per Figma 61:3755, technician UI only receives human-readable reason & PIC, not internal rule graph jargon.
 */
function sgd_get_todo_prerequisite_lock( $item ) {
    $parsed = sgd_parse_todo_prerequisite_conditions( $item );
    $logic  = $parsed['logic'];
    $type   = $parsed['rule_type'];
    $conds  = $parsed['conditions'];

    if ( empty( $conds ) ) {
        return [
            'locked'       => false,
            'prereq_title' => '',
            'reason'       => '',
            'logic'        => $logic,
            'rule_type'    => $type,
            'conditions'   => [],
        ];
    }

    global $wpdb;
    $table   = $wpdb->prefix . 'sgd_todo_list';
    $ref_ids = [];
    foreach ( $conds as $c ) {
        if ( ! empty( $c['ref_todo_id'] ) ) {
            $ref_ids[] = (int) $c['ref_todo_id'];
        }
    }
    $refs_by_id = [];
    if ( ! empty( $ref_ids ) ) {
        $in_sql = implode( ',', array_map( 'intval', array_unique( $ref_ids ) ) );
        $rows   = (array) $wpdb->get_results( "SELECT id, title, status, verified_at, assigned_to FROM `$table` WHERE id IN ($in_sql)" );
        foreach ( $rows as $r ) {
            $refs_by_id[ (int) $r->id ] = $r;
        }
    }

    $ext_defaults = [
        'material_ready' => 'Material / peralatan siap',
        'authorization'  => 'Otorisasi disetujui',
        'schedule_ready' => 'Waktu / jadwal terpenuhi',
    ];

    $evaluated    = [];
    $unmet_labels = [];
    $all_titles   = [];
    $met_count    = 0;

    foreach ( $conds as $c ) {
        $c_type = $c['type'];
        $c_ref  = (int) $c['ref_todo_id'];
        $is_met = false;
        $label  = '';
        $pic    = trim( (string) $c['pic'] );

        if ( in_array( $c_type, [ 'done_required', 'verified_required' ], true ) ) {
            if ( ! isset( $refs_by_id[ $c_ref ] ) ) {
                // Referenced task was deleted -> treat condition as met so task isn't orphaned
                $is_met = true;
                $label  = '#' . $c_ref;
            } else {
                $pre    = $refs_by_id[ $c_ref ];
                $label  = (string) $pre->title;
                if ( $c_type === 'verified_required' ) {
                    $is_met = ( $pre->status === 'closed' );
                } else {
                    $is_met = in_array( $pre->status, [ 'closed', 'pending_verification' ], true );
                }
                if ( $pic === '' && ! empty( $pre->assigned_to ) ) {
                    $u_pre = get_user_by( 'id', (int) $pre->assigned_to );
                    if ( $u_pre ) {
                        $pic = $u_pre->display_name;
                    }
                }
            }
        } else {
            $is_met = ! empty( $c['met'] );
            $label  = $c['note'] !== '' ? $c['note'] : ( $ext_defaults[ $c_type ] ?? 'Syarat eksternal' );
        }

        if ( $label !== '' ) {
            $all_titles[] = $label;
        }
        if ( $is_met ) {
            $met_count++;
        } else {
            $unmet_labels[] = $label . ( $pic !== '' ? ' (PIC ' . $pic . ')' : '' );
        }

        $c['is_met']    = $is_met;
        $c['ref_title'] = $label;
        $c['pic_label'] = $pic;
        $evaluated[]    = $c;
    }

    $total_c   = count( $evaluated );
    $is_locked = ( $logic === 'or' ) ? ( $met_count === 0 ) : ( $met_count < $total_c );

    if ( ! $is_locked ) {
        return [
            'locked'       => false,
            'prereq_title' => implode( ', ', $all_titles ),
            'reason'       => '',
            'logic'        => $logic,
            'rule_type'    => $type,
            'conditions'   => $evaluated,
        ];
    }

    return [
        'locked'       => true,
        'prereq_title' => implode( ', ', $all_titles ),
        'reason'       => 'Menunggu prasyarat: ' . implode( '; ', $unmet_labels ),
        'logic'        => $logic,
        'rule_type'    => $type,
        'conditions'   => $evaluated,
    ];
}

/**
 * Return all guild IDs that $user_id belongs to (as member, leader, or matching sgd_faction).
 */
function sgd_get_user_guild_ids( $user_id = 0 ) {
    $user_id = (int) ( $user_id ?: get_current_user_id() );
    if ( $user_id <= 0 || ! function_exists( 'sgd_get_guilds' ) ) {
        return [];
    }
    $guilds  = sgd_get_guilds();
    $faction = function_exists( 'get_user_meta' ) ? trim( (string) get_user_meta( $user_id, 'sgd_faction', true ) ) : '';
    $matched = [];
    foreach ( $guilds as $g ) {
        $m_ids  = (array) ( $g->member_id_list ?? [] );
        $ldr_id = (int) ( $g->leader_id ?? 0 );
        if ( in_array( $user_id, $m_ids, true ) || $ldr_id === $user_id || ( $faction !== '' && strcasecmp( $faction, (string) $g->title ) === 0 ) ) {
            $matched[] = (int) $g->id;
        }
    }
    return array_values( array_unique( $matched ) );
}

/**
 * Check whether $user_id satisfies a To Do item's optional guild_id limit.
 */
function sgd_user_matches_todo_guild( $guild_id, $user_id = 0 ) {
    $guild_id = (int) $guild_id;
    if ( $guild_id <= 0 ) {
        return true;
    }
    $user_id = (int) ( $user_id ?: get_current_user_id() );
    if ( $user_id <= 0 ) {
        return false;
    }
    return in_array( $guild_id, sgd_get_user_guild_ids( $user_id ), true );
}

/**
 * Resolve a user's current Hero Level (defaults to 1).
 */
function sgd_get_todo_user_level( $user_id = 0 ) {
    $user_id = (int) ( $user_id ?: get_current_user_id() );
    if ( $user_id <= 0 ) {
        return 1;
    }
    if ( function_exists( 'sgd_get_user_xp_data' ) ) {
        $xp = sgd_get_user_xp_data( $user_id );
        return max( 1, (int) ( $xp['level'] ?? 1 ) );
    }
    return 1;
}

/**
 * Check whether $user_id is eligible to finish an Urgent Quest To Do item.
 * Urgent quests can be read and finished by anyone meeting both min_level and optional guild_id limit.
 */
function sgd_user_can_finish_urgent_todo( $item, $user_id = 0 ) {
    $user_id = (int) ( $user_id ?: get_current_user_id() );
    if ( $user_id <= 0 || ! $item ) {
        return false;
    }
    $is_urgent = is_object( $item ) ? ! empty( $item->is_urgent ) : ! empty( $item['is_urgent'] );
    $status    = is_object( $item ) ? (string) ( $item->status ?? 'open' ) : (string) ( $item['status'] ?? 'open' );
    $min_level = max( 1, is_object( $item ) ? (int) ( $item->min_level ?? 1 ) : (int) ( $item['min_level'] ?? 1 ) );
    $guild_id  = max( 0, is_object( $item ) ? (int) ( $item->guild_id ?? 0 ) : (int) ( $item['guild_id'] ?? 0 ) );

    if ( ! $is_urgent || ! in_array( $status, [ 'open', 'needs_revision' ], true ) ) {
        return false;
    }
    if ( ! sgd_user_matches_todo_guild( $guild_id, $user_id ) ) {
        return false;
    }
    return sgd_get_todo_user_level( $user_id ) >= $min_level;
}

/**
 * Check whether $user_id is eligible to finish any open/needs_revision To Do item (regular or urgent) with photo proof.
 */
function sgd_user_can_finish_todo( $item, $user_id = 0 ) {
    $user_id = (int) ( $user_id ?: get_current_user_id() );
    if ( $user_id <= 0 || ! $item ) {
        return false;
    }
    $status = is_object( $item ) ? (string) ( $item->status ?? 'open' ) : (string) ( $item['status'] ?? 'open' );
    if ( ! in_array( $status, [ 'open', 'needs_revision' ], true ) ) {
        return false;
    }
    $is_urgent = is_object( $item ) ? ! empty( $item->is_urgent ) : ! empty( $item['is_urgent'] );
    if ( $is_urgent ) {
        return sgd_user_can_finish_urgent_todo( $item, $user_id );
    }
    if ( sgd_user_can_manage_todo_list( $user_id ) ) {
        return true;
    }
    $assigned_to = is_object( $item ) ? (int) ( $item->assigned_to ?? 0 ) : (int) ( $item['assigned_to'] ?? 0 );
    if ( $assigned_to === $user_id ) {
        return true;
    }
    if ( $assigned_to === 0 ) {
        $guild_id = max( 0, is_object( $item ) ? (int) ( $item->guild_id ?? 0 ) : (int) ( $item['guild_id'] ?? 0 ) );
        return sgd_user_matches_todo_guild( $guild_id, $user_id );
    }
    return false;
}

/**
 * Format a MySQL completion timestamp in Indonesian (e.g. "Kam, 24 Des 2026 · 17:35").
 */
function sgd_format_todo_completed_at( $mysql_dt ) {
    $raw = trim( (string) $mysql_dt );
    if ( $raw === '' || $raw === '0000-00-00 00:00:00' ) {
        return '';
    }
    $ts = strtotime( $raw );
    if ( ! $ts ) {
        return '';
    }
    $hari_id  = [ 'Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab' ];
    $bulan_id = [ 1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des' ];
    return $hari_id[ (int) date( 'w', $ts ) ] . ', ' . date( 'j', $ts ) . ' ' . $bulan_id[ (int) date( 'n', $ts ) ] . ' ' . date( 'Y', $ts ) . ' · ' . date( 'H:i', $ts );
}

/**
 * Validate and normalize a YYYY-MM-DD deadline string (or return null).
 */
function sgd_sanitize_todo_deadline( $raw ) {
    $raw = trim( (string) $raw );
    if ( $raw === '' || $raw === '0000-00-00' ) {
        return null;
    }
    if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m ) ) {
        return null;
    }
    if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
        return null;
    }
    return $raw;
}

/**
 * Build display metadata for a To Do deadline (formatted date, semantic tone, and short tag).
 */
function sgd_get_todo_deadline_meta( $deadline, $status = 'open', $today_ymd = '' ) {
    $clean = sgd_sanitize_todo_deadline( $deadline );
    if ( ! $clean ) {
        return [
            'raw'       => '',
            'formatted' => '',
            'tone'      => 'none',
            'tag'       => '',
            'is_overdue'=> false,
        ];
    }

    if ( $today_ymd === '' ) {
        $today_ymd = function_exists( 'current_time' ) ? current_time( 'Y-m-d' ) : date( 'Y-m-d' );
    }

    $dl_ts    = strtotime( $clean . ' 00:00:00' );
    $today_ts = strtotime( $today_ymd . ' 00:00:00' );
    $diff     = (int) round( ( $dl_ts - $today_ts ) / 86400 );
    $hari_id  = [ 'Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab' ];
    $bulan_id = [ 1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des' ];
    $fmt      = $hari_id[ (int) date( 'w', $dl_ts ) ] . ', ' . date( 'j', $dl_ts ) . ' ' . $bulan_id[ (int) date( 'n', $dl_ts ) ] . ' ' . date( 'Y', $dl_ts );

    if ( $status === 'closed' ) {
        return [
            'raw'       => $clean,
            'formatted' => $fmt,
            'tone'      => 'done',
            'tag'       => '',
            'is_overdue'=> false,
        ];
    }

    if ( $diff < 0 ) {
        return [
            'raw'       => $clean,
            'formatted' => $fmt,
            'tone'      => 'overdue',
            'tag'       => 'Terlambat',
            'is_overdue'=> true,
        ];
    }
    if ( $diff === 0 ) {
        return [
            'raw'       => $clean,
            'formatted' => $fmt,
            'tone'      => 'soon',
            'tag'       => 'Hari Ini',
            'is_overdue'=> false,
        ];
    }
    if ( $diff <= 2 ) {
        return [
            'raw'       => $clean,
            'formatted' => $fmt,
            'tone'      => 'soon',
            'tag'       => ( $diff === 1 ) ? 'Besok' : '2 Hari Lagi',
            'is_overdue'=> false,
        ];
    }

    return [
        'raw'       => $clean,
        'formatted' => $fmt,
        'tone'      => 'upcoming',
        'tag'       => '',
        'is_overdue'=> false,
    ];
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
    } else {
        sgd_ensure_todo_list_schema();
    }

    $where  = [ '1=1' ];
    $params = [];

    $status = sanitize_text_field( $args['status'] ?? '' );
    if ( in_array( $status, [ 'open', 'needs_revision', 'blocked', 'pending_verification', 'closed' ], true ) ) {
        $where[]  = 'status = %s';
        $params[] = $status;
    }

    $assigned_exact = (int) ( $args['assigned_exact'] ?? 0 );
    $assigned_for   = (int) ( $args['assigned_for'] ?? 0 );
    if ( $assigned_exact > 0 ) {
        $where[]  = 'assigned_to = %d';
        $params[] = $assigned_exact;
    } elseif ( $assigned_for > 0 ) {
        // Respect optional guild_id limit while keeping direct assignments & matching-guild urgent/all-heroes items visible
        $user_gids = sgd_get_user_guild_ids( $assigned_for );
        if ( ! empty( $user_gids ) ) {
            $gid_csv  = implode( ',', array_map( 'intval', $user_gids ) );
            $where[]  = "(assigned_to = %d OR ((assigned_to = 0 OR is_urgent = 1) AND (guild_id = 0 OR guild_id IN ($gid_csv))))";
            $params[] = $assigned_for;
        } else {
            $where[]  = '(assigned_to = %d OR ((assigned_to = 0 OR is_urgent = 1) AND guild_id = 0))';
            $params[] = $assigned_for;
        }
    }

    $where_sql = implode( ' AND ', $where );
    $sql       = "SELECT * FROM `$table` WHERE $where_sql ORDER BY (status IN ('open', 'needs_revision', 'blocked')) DESC, (status = 'pending_verification') DESC, (status = 'blocked') DESC, (status = 'needs_revision') DESC, (is_urgent = 1) DESC, (help_status = 'requested') DESC, (deadline IS NULL) ASC, deadline ASC, id DESC";

    if ( ! empty( $params ) ) {
        $sql = $wpdb->prepare( $sql, $params );
    }

    return (array) $wpdb->get_results( $sql );
}

/**
 * Return quick badge counts (open items, pending verification & active help beacons) for the navigation tab.
 */
function sgd_get_todo_list_counts() {
    global $wpdb;
    $table = $wpdb->prefix . 'sgd_todo_list';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
        return [ 'open' => 0, 'pending' => 0, 'sos' => 0 ];
    }
    sgd_ensure_todo_list_schema();
    $open    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table` WHERE status IN ('open', 'needs_revision', 'blocked')" );
    $pending = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table` WHERE status = 'pending_verification'" );
    $sos     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table` WHERE status = 'blocked' OR (status IN ('open', 'needs_revision') AND help_status = 'requested')" );

    // Include submitted Daily Tasks (wp_sgd_tasks) waiting for supervisor verification so To Do List badge matches
    $table_tasks = $wpdb->prefix . 'sgd_tasks';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_tasks'" ) === $table_tasks ) {
        $pending += (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table_tasks` WHERE type = 'daily' AND status IN ('submitted', 'pending_verification')" );
    }

    return [ 'open' => $open, 'pending' => $pending, 'sos' => $sos ];
}

/**
 * Return open & overdue counts for tasks assigned to a specific user (respecting optional Guild limit).
 */
function sgd_get_user_assigned_todo_counts( $user_id = 0 ) {
    $user_id = (int) ( $user_id ?: get_current_user_id() );
    if ( $user_id <= 0 ) {
        return [ 'open' => 0, 'overdue' => 0, 'total' => 0 ];
    }
    $items   = sgd_get_todo_list_items( [ 'assigned_for' => $user_id ] );
    $today   = current_time( 'Y-m-d' );
    $open    = 0;
    $overdue = 0;
    foreach ( $items as $it ) {
        if ( in_array( $it->status, [ 'open', 'needs_revision', 'blocked' ], true ) ) {
            $open++;
            if ( $it->status !== 'blocked' && ! empty( $it->deadline ) && $it->deadline !== '0000-00-00' && $it->deadline < $today ) {
                $overdue++;
            }
        }
    }

    // Include directly-assigned open Daily Tasks (wp_sgd_tasks) so the Tugas badge reflects daily duties too
    global $wpdb;
    $table_tasks = $wpdb->prefix . 'sgd_tasks';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_tasks'" ) === $table_tasks ) {
        $open_daily = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `$table_tasks` WHERE type = 'daily' AND assigned_to = %d AND status IN ('open', 'in_progress', 'needs_revision') AND (scheduled_date IS NULL OR scheduled_date = '0000-00-00' OR scheduled_date <= %s)",
            $user_id,
            $today
        ) );
        $open += $open_daily;
    }

    return [ 'open' => $open, 'overdue' => $overdue, 'total' => count( $items ) ];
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
        'sgd_todo_report_blocker',
        'sgd_todo_confirm_blocked',
        'sgd_todo_unblock',
        'sgd_todo_blocker_update',
        'sgd_todo_update_help',
        'sgd_todo_complete',
        'sgd_todo_complete_urgent',
        'sgd_todo_verify',
        'sgd_todo_request_revision',
    ];
    if ( ! in_array( $action, $todo_actions, true ) ) {
        return;
    }

    $return_page = sanitize_text_field( $_POST['return_page'] ?? 'todo-list' );
    if ( ! in_array( $return_page, [ 'todo-list', 'task', 'pmo', 'verifikasi' ], true ) ) {
        $return_page = 'todo-list';
    }
    $return_pid = max( 0, (int) ( $_POST['return_project_id'] ?? 0 ) );
    if ( $return_page === 'pmo' && $return_pid > 0 ) {
        $todo_url = add_query_arg( [ 'sgd_page' => 'pmo', 'project_id' => $return_pid ], home_url( '/' ) );
    } else {
        $todo_url = function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( $return_page ) : home_url( '/?sgd_page=' . $return_page );
    }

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
    } else {
        sgd_ensure_todo_list_schema();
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
        $project_id  = max( 0, (int) ( $_POST['project_id'] ?? 0 ) );
        $guild_id    = max( 0, (int) ( $_POST['guild_id'] ?? 0 ) );
        $is_urgent   = ! empty( $_POST['is_urgent'] ) ? 1 : 0;
        $min_level   = $is_urgent ? max( 1, min( 60, (int) ( $_POST['min_level'] ?? 1 ) ) ) : 1;
        $assigned_to = $is_urgent ? 0 : max( 0, (int) ( $_POST['assigned_to'] ?? 0 ) );
        $reward      = max( 0, (int) ( $_POST['reward'] ?? 200 ) );
        $deadline    = sgd_sanitize_todo_deadline( $_POST['deadline'] ?? '' );
        $status_raw  = strtolower( sanitize_text_field( $_POST['status'] ?? 'open' ) );
        $status      = ( $status_raw === 'closed' || $status_raw === 'close' ) ? 'closed' : 'open';
        $prereq_id   = max( 0, (int) ( $_POST['prerequisite_todo_id'] ?? 0 ) );
        if ( $item_id > 0 && $prereq_id === $item_id ) {
            $prereq_id = 0;
        }
        $prereq_rule = $prereq_id > 0 ? sanitize_key( $_POST['prerequisite_rule'] ?? 'done_required' ) : null;

        if ( $title === '' ) {
            sgd_set_flash( 'error', '⚠️ Judul tugas (Title) wajib diisi!' );
            wp_safe_redirect( $todo_url );
            exit;
        }

        if ( function_exists( 'sgd_validate_registered_project' ) ) {
            $proj_val = sgd_validate_registered_project( $project_id );
            if ( empty( $proj_val['ok'] ) ) {
                sgd_set_flash( 'error', $proj_val['error'] );
                wp_safe_redirect( $todo_url );
                exit;
            }
        } elseif ( $project_id <= 0 || ( function_exists( 'sgd_get_project' ) && ! sgd_get_project( $project_id, false ) ) ) {
            sgd_set_flash( 'error', '⚠️ Wajib mendaftarkan & memilih proyek terlebih dahulu sebelum membuat tugas.' );
            wp_safe_redirect( $todo_url );
            exit;
        }

        if ( $guild_id > 0 && function_exists( 'sgd_get_guilds' ) ) {
            $valid_guild = false;
            foreach ( sgd_get_guilds() as $g ) {
                if ( (int) $g->id === $guild_id ) {
                    $valid_guild = true;
                    break;
                }
            }
            if ( ! $valid_guild ) {
                $guild_id = 0;
            }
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
                'project_id'  => $project_id,
                'guild_id'    => $guild_id,
                'assigned_to' => $assigned_to,
                'reward'      => $reward,
                'deadline'    => $deadline,
                'is_urgent'   => $is_urgent,
                'min_level'   => $min_level,
                'status'               => $status,
                'prerequisite_todo_id' => $prereq_id,
                'prerequisite_rule'    => $prereq_rule,
                'updated_at'           => $now,
            ];
            if ( $status === 'closed' && $existing->help_status === 'requested' ) {
                $update_data['help_status'] = 'resolved';
            }
            $wpdb->update( $table, $update_data, [ 'id' => $item_id ] );
            $tag_lbl = $is_urgent ? " ⚡ Urgent Quest (Min. Lv.{$min_level})" : '';
            sgd_set_flash( 'celebration', "✅ To Do \"{$title}\"{$tag_lbl} berhasil diperbarui!" );
        } else {
            $wpdb->insert( $table, [
                'title'                => $title,
                'project_id'           => $project_id,
                'guild_id'             => $guild_id,
                'assigned_to'          => $assigned_to,
                'reward'               => $reward,
                'deadline'             => $deadline,
                'is_urgent'            => $is_urgent,
                'min_level'            => $min_level,
                'status'               => $status,
                'help_status'          => 'none',
                'prerequisite_todo_id' => $prereq_id,
                'prerequisite_rule'    => $prereq_rule,
                'created_by'           => $current_user_id,
                'created_at'           => $now,
                'updated_at'           => $now,
            ] );
            $tag_lbl = $is_urgent ? " ⚡ Urgent Quest (Min. Lv.{$min_level})" : '';
            sgd_set_flash( 'celebration', "✅ To Do baru \"{$title}\"{$tag_lbl} berhasil ditambahkan!" );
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
        if ( ! in_array( $item->status, [ 'open', 'needs_revision' ], true ) ) {
            sgd_set_flash( 'error', '⚠️ Tugas ini sudah dikirim atau berstatus CLOSED.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        if ( ! $can_manage ) {
            $guild_ok = sgd_user_matches_todo_guild( $item->guild_id ?? 0, $current_user_id );
            $asgn_ok  = ( ! empty( $item->is_urgent ) || (int) $item->assigned_to === 0 || (int) $item->assigned_to === (int) $current_user_id );
            if ( ! $asgn_ok || ( (int) $item->assigned_to !== (int) $current_user_id && ! $guild_ok ) ) {
                sgd_set_flash( 'error', '⛔ Anda hanya dapat mengirim Help Beacon pada tugas yang ditugaskan kepada Anda atau Guild Anda.' );
                wp_safe_redirect( $todo_url );
                exit;
            }
        }
        if ( trim( $help_notes ) === '' ) {
            sgd_set_flash( 'error', '⚠️ Mohon isi alasan mengapa Anda membutuhkan bantuan terlebih dahulu.' );
            wp_safe_redirect( $todo_url );
            exit;
        }

        $wpdb->update( $table, [
            'help_status'       => 'requested',
            'help_requested_by' => $current_user_id,
            'help_notes'        => trim( $help_notes ),
            'help_requested_at' => $now,
            'updated_at'        => $now,
        ], [ 'id' => $item_id ] );

        sgd_set_flash( 'celebration', "🚨 Help Beacon diaktifkan untuk \"{$item->title}\"! Manager & Direktur akan segera menindaklanjuti." );
        wp_safe_redirect( $todo_url );
        exit;
    }

    // 4B. Teknisi Laporkan Kendala (Figma 61:1325 — Terblokir setelah supervisor menilai & mengonfirmasi)
    if ( $action === 'sgd_todo_report_blocker' ) {
        $item_id  = (int) ( $_POST['todo_id'] ?? 0 );
        $cat      = sanitize_text_field( wp_unslash( $_POST['blocker_category'] ?? 'Material/alat' ) );
        $reason   = sanitize_textarea_field( wp_unslash( $_POST['blocker_reason'] ?? '' ) );
        $impact   = sanitize_textarea_field( wp_unslash( $_POST['blocker_impact'] ?? '' ) );
        $allowed_cats = [ 'Material/alat', 'Vendor', 'Akses', 'Persetujuan', 'Keselamatan', 'Lainnya' ];
        if ( ! in_array( $cat, $allowed_cats, true ) ) {
            $cat = 'Lainnya';
        }
        $item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $item_id ) );
        if ( ! $item ) {
            sgd_set_flash( 'error', '⚠️ Tugas tidak ditemukan.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        if ( ! in_array( $item->status, [ 'open', 'needs_revision', 'blocked' ], true ) ) {
            sgd_set_flash( 'error', '⚠️ Kendala hanya dapat dilaporkan pada tugas yang masih aktif.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        if ( trim( $reason ) === '' ) {
            sgd_set_flash( 'error', '⚠️ Mohon isi alasan faktual kendala terlebih dahulu.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        if ( ! $can_manage ) {
            $guild_ok = sgd_user_matches_todo_guild( $item->guild_id ?? 0, $current_user_id );
            $asgn_ok  = ( ! empty( $item->is_urgent ) || (int) $item->assigned_to === 0 || (int) $item->assigned_to === (int) $current_user_id );
            if ( ! $asgn_ok || ( (int) $item->assigned_to !== (int) $current_user_id && ! $guild_ok ) ) {
                sgd_set_flash( 'error', '⛔ Anda hanya dapat melaporkan kendala pada tugas yang ditugaskan kepada Anda.' );
                wp_safe_redirect( $todo_url );
                exit;
            }
        }

        $wpdb->update( $table, [
            'help_status'       => 'requested',
            'help_requested_by' => $current_user_id,
            'help_notes'        => trim( $reason ),
            'help_requested_at' => $now,
            'blocker_category'  => $cat,
            'blocker_impact'    => trim( $impact ) !== '' ? trim( $impact ) : null,
            'updated_at'        => $now,
        ], [ 'id' => $item_id ] );

        sgd_set_flash( 'celebration', "⚑ Kendala ({$cat}) untuk \"{$item->title}\" berhasil dilaporkan. Status menjadi Terblokir setelah supervisor menilai dan mengonfirmasi." );
        wp_safe_redirect( $todo_url );
        exit;
    }

    // 4C. Supervisor / Manager / Director Confirm Task as Blocked (Figma 61:1407 — Tugas Terblokir)
    if ( $action === 'sgd_todo_confirm_blocked' ) {
        if ( ! $can_manage ) {
            sgd_set_flash( 'error', '⛔ Hanya Supervisor, Manager, atau Direktur yang dapat mengonfirmasi status Terblokir.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        $item_id = (int) ( $_POST['todo_id'] ?? 0 );
        $item    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $item_id ) );
        if ( ! $item ) {
            sgd_set_flash( 'error', '⚠️ Tugas tidak ditemukan.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        if ( ! in_array( $item->status, [ 'open', 'needs_revision', 'blocked' ], true ) ) {
            sgd_set_flash( 'error', '⚠️ Tugas ini sudah selesai atau menunggu verifikasi.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        $cat = sanitize_text_field( wp_unslash( $_POST['blocker_category'] ?? ( $item->blocker_category ?: 'Kendala lapangan' ) ) );
        $note = sanitize_textarea_field( wp_unslash( $_POST['help_notes'] ?? '' ) );
        $patch = [
            'status'           => 'blocked',
            'help_status'      => 'dispatched',
            'blocker_category' => $cat !== '' ? $cat : 'Kendala lapangan',
            'blocker_pic'      => $current_user_id,
            'blocked_at'       => $now,
            'updated_at'       => $now,
        ];
        if ( trim( $note ) !== '' ) {
            $patch['help_notes'] = trim( $note );
        }
        $wpdb->update( $table, $patch, [ 'id' => $item_id ] );

        sgd_set_flash( 'success', "⛔ Tugas \"{$item->title}\" dikonfirmasi berstatus TERBLOKIR. Anda tercatat sebagai penanggung jawab tindak lanjut." );
        wp_safe_redirect( $todo_url );
        exit;
    }

    // 4D. Supervisor / Manager / Director Unblock Task (Resume back to Open)
    if ( $action === 'sgd_todo_unblock' ) {
        if ( ! $can_manage ) {
            sgd_set_flash( 'error', '⛔ Hanya Supervisor, Manager, atau Direktur yang dapat membuka blokir tugas.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        $item_id = (int) ( $_POST['todo_id'] ?? 0 );
        $item    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $item_id ) );
        if ( $item && $item->status === 'blocked' ) {
            $wpdb->update( $table, [
                'status'      => 'open',
                'help_status' => 'resolved',
                'updated_at'  => $now,
            ], [ 'id' => $item_id ] );
            sgd_set_flash( 'celebration', "✅ Blokir untuk \"{$item->title}\" telah dibuka! Tugas kembali Aktif dan siap dilanjutkan teknisi." );
        }
        wp_safe_redirect( $todo_url );
        exit;
    }

    // 4E. Technician / Supervisor Send Short Blocker Update (Figma 61:1407 — Pembaruan untuk koordinator)
    if ( $action === 'sgd_todo_blocker_update' ) {
        $item_id = (int) ( $_POST['todo_id'] ?? 0 );
        $msg     = sanitize_textarea_field( wp_unslash( $_POST['update_message'] ?? '' ) );
        $item    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $item_id ) );
        if ( ! $item || $item->status !== 'blocked' ) {
            sgd_set_flash( 'error', '⚠️ Tugas terblokir tidak ditemukan.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        if ( trim( $msg ) === '' ) {
            sgd_set_flash( 'error', '⚠️ Tulis pembaruan singkat sebelum mengirim.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        $u_obj = wp_get_current_user();
        $u_lbl = ( $u_obj && $u_obj->display_name ) ? $u_obj->display_name : 'Tim';
        $ts_lbl = date_i18n( 'd M · H.i', current_time( 'timestamp' ) );
        $prev_notes = trim( (string) ( $item->help_notes ?? '' ) );
        $new_notes  = $prev_notes !== ''
            ? $prev_notes . "\n[" . $ts_lbl . ' · ' . $u_lbl . '] ' . trim( $msg )
            : '[' . $ts_lbl . ' · ' . $u_lbl . '] ' . trim( $msg );

        $wpdb->update( $table, [
            'help_notes' => $new_notes,
            'updated_at' => $now,
        ], [ 'id' => $item_id ] );

        sgd_set_flash( 'success', "💬 Pembaruan kendala untuk \"{$item->title}\" terkirim ke koordinator." );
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

    // 6. Finish Task (Regular or Urgent Quest) with Required Photo Proof & Optional Comment
    // Teknisi submissions enter 'pending_verification' until approved by Manager / Direktur / Admin.
    if ( $action === 'sgd_todo_complete' || $action === 'sgd_todo_complete_urgent' ) {
        $item_id = (int) ( $_POST['todo_id'] ?? 0 );
        $item    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $item_id ) );

        if ( ! $item ) {
            sgd_set_flash( 'error', '⚠️ Tugas tidak ditemukan.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        if ( ! in_array( $item->status, [ 'open', 'needs_revision' ], true ) ) {
            sgd_set_flash( 'error', '⚠️ Tugas ini sudah disubmit atau diselesaikan sebelumnya.' );
            wp_safe_redirect( $todo_url );
            exit;
        }

        // Enforce prerequisite task gate (Figma Prasyarat tugas)
        $prereq_lock = sgd_get_todo_prerequisite_lock( $item );
        if ( ! empty( $prereq_lock['locked'] ) && ! $can_manage ) {
            sgd_set_flash( 'error', '🔒 ' . $prereq_lock['reason'] );
            wp_safe_redirect( $todo_url );
            exit;
        }

        $is_urgent_item = ! empty( $item->is_urgent );
        if ( $is_urgent_item ) {
            $req_guild_id = max( 0, (int) ( $item->guild_id ?? 0 ) );
            if ( $req_guild_id > 0 && ! sgd_user_matches_todo_guild( $req_guild_id, $current_user_id ) ) {
                sgd_set_flash( 'error', "🔒 Urgent Quest \"{$item->title}\" dibatasi khusus untuk anggota Guild yang ditentukan." );
                wp_safe_redirect( $todo_url );
                exit;
            }
            $min_level  = max( 1, (int) ( $item->min_level ?? 1 ) );
            $user_level = sgd_get_todo_user_level( $current_user_id );
            if ( $user_level < $min_level ) {
                sgd_set_flash( 'error', "🔒 Level Anda (Lv.{$user_level}) belum memenuhi syarat minimum (Min. Lv.{$min_level}) untuk menyelesaikan Urgent Quest \"{$item->title}\"." );
                wp_safe_redirect( $todo_url );
                exit;
            }
        } elseif ( ! sgd_user_can_finish_todo( $item, $current_user_id ) ) {
            sgd_set_flash( 'error', '⛔ Anda hanya dapat menyelesaikan tugas yang ditugaskan kepada Anda atau Guild Anda.' );
            wp_safe_redirect( $todo_url );
            exit;
        }

        // Optional completion comment (photo proof alone is enough)
        $completion_comment = trim( sanitize_textarea_field( wp_unslash( $_POST['completion_comment'] ?? '' ) ) );

        // Require photo proof upload
        if ( empty( $_FILES['proof_photo'] ) || empty( $_FILES['proof_photo']['name'] ) ) {
            sgd_set_flash( 'error', '⚠️ Foto bukti penyelesaian wajib diunggah sebelum menyelesaikan tugas.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        $upload_err = (int) ( $_FILES['proof_photo']['error'] ?? UPLOAD_ERR_NO_FILE );
        if ( $upload_err !== UPLOAD_ERR_OK ) {
            sgd_set_flash( 'error', '⚠️ Gagal mengunggah foto bukti (kode error: ' . $upload_err . '). Pastikan ukuran foto tidak terlalu besar.' );
            wp_safe_redirect( $todo_url );
            exit;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $allowed_mimes = [
            'jpg|jpeg|jpe' => 'image/jpeg',
            'png'          => 'image/png',
            'gif'          => 'image/gif',
            'webp'         => 'image/webp',
            'heic'         => 'image/heic',
            'heif'         => 'image/heif',
        ];
        $uploaded = wp_handle_upload( $_FILES['proof_photo'], [
            'test_form' => false,
            'mimes'     => $allowed_mimes,
        ] );

        if ( ! $uploaded || isset( $uploaded['error'] ) || empty( $uploaded['url'] ) ) {
            $err_detail = isset( $uploaded['error'] ) ? (string) $uploaded['error'] : 'Format file harus berupa gambar (JPG, PNG, WEBP, GIF).';
            sgd_set_flash( 'error', '⚠️ Upload foto bukti gagal: ' . $err_detail );
            wp_safe_redirect( $todo_url );
            exit;
        }

        $proof_photo_url  = esc_url_raw( $uploaded['url'] );
        $proof_before_url = ! empty( $item->proof_before_url ) ? esc_url_raw( $item->proof_before_url ) : null;
        if ( ! empty( $_FILES['proof_before'] ) && ! empty( $_FILES['proof_before']['name'] ) && (int) ( $_FILES['proof_before']['error'] ?? UPLOAD_ERR_NO_FILE ) === UPLOAD_ERR_OK ) {
            $up_before = wp_handle_upload( $_FILES['proof_before'], [
                'test_form' => false,
                'mimes'     => $allowed_mimes,
            ] );
            if ( $up_before && empty( $up_before['error'] ) && ! empty( $up_before['url'] ) ) {
                $proof_before_url = esc_url_raw( $up_before['url'] );
            }
        }
        $is_direct_verify = $can_manage;

        if ( ! $is_direct_verify ) {
            // Teknisi submission -> Pending Verification (rewards held until verified by Manager / Direktur)
            $updated = $wpdb->query( $wpdb->prepare(
                "UPDATE `$table`
                 SET status = 'pending_verification',
                     completed_by = %d,
                     completed_at = %s,
                     proof_photo_url = %s,
                     proof_before_url = %s,
                     completion_comment = %s,
                     verification_notes = NULL,
                     help_status = CASE WHEN help_status = 'requested' THEN 'resolved' ELSE help_status END,
                     updated_at = %s
                 WHERE id = %d AND status IN ('open', 'needs_revision')",
                $current_user_id,
                $now,
                $proof_photo_url,
                $proof_before_url,
                $completion_comment,
                $now,
                $item_id
            ) );

            if ( $updated > 0 ) {
                $wheel_note = '';
                $today_str  = current_time( 'Y-m-d' );
                if ( get_user_meta( $current_user_id, 'sgd_last_wheel_spin', true ) !== $today_str
                    && function_exists( 'sgd_get_user_wheel_eligibility' ) ) {
                    $we = sgd_get_user_wheel_eligibility( $current_user_id );
                    if ( ! empty( $we['unlocked'] ) ) {
                        $wheel_note = ' 🎰 Bonus Harian (Spin Wheel) kini terbuka!';
                    }
                }
                sgd_set_flash( 'celebration', "📤 Bukti untuk \"{$item->title}\" berhasil dikirim! Menunggu verifikasi Manager/Direktur sebelum dinyatakan selesai & reward diberikan.{$wheel_note}" );
            } else {
                sgd_set_flash( 'error', '⚠️ Tugas ini baru saja dikirim atau diselesaikan oleh anggota lain.' );
            }

            wp_safe_redirect( $todo_url );
            exit;
        }

        // Manager / Direktur / Admin direct completion & verification
        $updated = $wpdb->query( $wpdb->prepare(
            "UPDATE `$table`
             SET status = 'closed',
                 completed_by = %d,
                 completed_at = %s,
                 proof_photo_url = %s,
                 proof_before_url = %s,
                 completion_comment = %s,
                 verified_by = %d,
                 verified_at = %s,
                 verification_notes = NULL,
                 help_status = CASE WHEN help_status = 'requested' THEN 'resolved' ELSE help_status END,
                 updated_at = %s
             WHERE id = %d AND status IN ('open', 'needs_revision')",
            $current_user_id,
            $now,
            $proof_photo_url,
            $proof_before_url,
            $completion_comment,
            $current_user_id,
            $now,
            $now,
            $item_id
        ) );

        if ( $updated > 0 ) {
            $reward_diamonds = max( 0, (int) ( $item->reward ?? 0 ) );
            if ( $reward_diamonds > 0 && function_exists( 'sgd_add_diamonds' ) ) {
                sgd_add_diamonds( $current_user_id, $reward_diamonds );
            }
            $reward_xp = max( 50, $reward_diamonds );
            if ( function_exists( 'sgd_add_xp' ) ) {
                sgd_add_xp( $current_user_id, $reward_xp );
            }
            if ( function_exists( 'sgd_record_user_daily_completion' ) ) {
                sgd_record_user_daily_completion( $current_user_id );
            }
            $wheel_note = '';
            $today_str  = current_time( 'Y-m-d' );
            if ( get_user_meta( $current_user_id, 'sgd_last_wheel_spin', true ) !== $today_str
                && function_exists( 'sgd_get_user_wheel_eligibility' ) ) {
                $we = sgd_get_user_wheel_eligibility( $current_user_id );
                if ( ! empty( $we['unlocked'] ) ) {
                    $wheel_note = ' 🎰 Bonus Harian (Spin Wheel) kini terbuka!';
                }
            }
            $proof_suffix = $completion_comment !== '' ? 'dengan bukti foto & komentar' : 'dengan bukti foto';
            if ( $is_urgent_item ) {
                sgd_set_flash( 'celebration', "⚡ Urgent Quest \"{$item->title}\" berhasil diselesaikan {$proof_suffix}! Anda memperoleh +{$reward_diamonds} 💎 & +{$reward_xp} XP!{$wheel_note}" );
            } else {
                sgd_set_flash( 'celebration', "✅ Tugas \"{$item->title}\" berhasil diselesaikan {$proof_suffix}! Anda memperoleh +{$reward_diamonds} 💎 & +{$reward_xp} XP!{$wheel_note}" );
            }
        } else {
            sgd_set_flash( 'error', '⚠️ Tugas ini baru saja diselesaikan oleh anggota lain.' );
        }

        wp_safe_redirect( $todo_url );
        exit;
    }

    // 7. Director / Manager Verify & Approve Submitted To Do Task (Release Rewards & Close)
    if ( $action === 'sgd_todo_verify' ) {
        if ( ! $can_manage ) {
            sgd_set_flash( 'error', '⛔ Hanya Direktur atau Manager yang dapat memverifikasi tugas.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        $item_id = (int) ( $_POST['todo_id'] ?? 0 );
        $item    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $item_id ) );
        if ( ! $item ) {
            sgd_set_flash( 'error', '⚠️ Tugas tidak ditemukan.' );
            wp_safe_redirect( $todo_url );
            exit;
        }

        $updated = $wpdb->query( $wpdb->prepare(
            "UPDATE `$table`
             SET status = 'closed',
                 verified_by = %d,
                 verified_at = %s,
                 verification_notes = NULL,
                 updated_at = %s
             WHERE id = %d AND status = 'pending_verification'",
            $current_user_id,
            $now,
            $now,
            $item_id
        ) );

        if ( $updated > 0 ) {
            $worker_id       = (int) ( $item->completed_by ?: $item->assigned_to );
            $reward_diamonds = max( 0, (int) ( $item->reward ?? 0 ) );
            $reward_xp       = max( 50, $reward_diamonds );
            if ( $worker_id > 0 ) {
                if ( $reward_diamonds > 0 && function_exists( 'sgd_add_diamonds' ) ) {
                    sgd_add_diamonds( $worker_id, $reward_diamonds );
                }
                if ( function_exists( 'sgd_add_xp' ) ) {
                    sgd_add_xp( $worker_id, $reward_xp );
                }
                if ( function_exists( 'sgd_record_user_daily_completion' ) ) {
                    sgd_record_user_daily_completion( $worker_id );
                }
            }
            $worker_u    = $worker_id > 0 ? get_user_by( 'id', $worker_id ) : null;
            $worker_name = $worker_u ? $worker_u->display_name : 'Teknisi';
            sgd_set_flash( 'celebration', "✅ Tugas \"{$item->title}\" diverifikasi & selesai! +{$reward_diamonds} 💎 & +{$reward_xp} XP diberikan kepada {$worker_name}." );
        } else {
            sgd_set_flash( 'error', '⚠️ Tugas ini sudah diverifikasi sebelumnya.' );
        }

        wp_safe_redirect( $todo_url );
        exit;
    }

    // 8. Director / Manager Request Revision on Submitted To Do Task
    if ( $action === 'sgd_todo_request_revision' ) {
        if ( ! $can_manage ) {
            sgd_set_flash( 'error', '⛔ Hanya Direktur atau Manager yang dapat meminta revisi tugas.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        $item_id   = (int) ( $_POST['todo_id'] ?? 0 );
        $rev_notes = trim( sanitize_textarea_field( wp_unslash( $_POST['revision_notes'] ?? '' ) ) );
        $item      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $item_id ) );

        if ( ! $item ) {
            sgd_set_flash( 'error', '⚠️ Tugas tidak ditemukan.' );
            wp_safe_redirect( $todo_url );
            exit;
        }
        if ( $rev_notes === '' ) {
            sgd_set_flash( 'error', '⚠️ Mohon isi catatan revisi agar Teknisi mengetahui hal yang perlu diperbaiki.' );
            wp_safe_redirect( $todo_url );
            exit;
        }

        if ( function_exists( 'sgd_ensure_daily_quest_schema' ) ) {
            sgd_ensure_daily_quest_schema();
        }
        $wpdb->query( $wpdb->prepare(
            "UPDATE `$table`
             SET status = 'needs_revision',
                 verified_by = %d,
                 verified_at = %s,
                 verification_notes = %s,
                 revision_count = COALESCE(revision_count, 0) + 1,
                 updated_at = %s
             WHERE id = %d",
            $current_user_id,
            $now,
            $rev_notes,
            $now,
            $item_id
        ) );

        sgd_set_flash( 'success', "↩️ Permintaan revisi dikirim untuk \"{$item->title}\". Tugas dikembalikan ke Teknisi." );
        wp_safe_redirect( $todo_url );
        exit;
    }
}
