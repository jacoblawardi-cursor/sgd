<?php
/**
 * SGD User HP, Overdue Deadline Penalty, Manager KO Alert & Boss Counter-Attack Engine
 *
 * - Every user starts with 100 / 100 HP.
 * - If an assigned user fails to submit/finish a task before its deadline, their HP drops
 *   (scaled by Quest Rank) and a 16-bit Project Boss Counter-Attack animation is queued for them.
 * - If a user's HP reaches 0 or less, their project Manager (and Director/Admin) is alerted
 *   with a persistent banner and one-click Revive / Heal action.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Create tables for tracking deadline HP penalties and Manager KO alerts.
 */
function sgd_install_user_hp_tables() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();

    $table_penalties = $wpdb->prefix . 'sgd_hp_penalties';
    $sql_penalties = "CREATE TABLE IF NOT EXISTS `$table_penalties` (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        task_id BIGINT UNSIGNED NOT NULL,
        project_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        damage INT NOT NULL DEFAULT 20,
        hp_before INT NOT NULL DEFAULT 100,
        hp_after INT NOT NULL DEFAULT 80,
        reason VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY uniq_user_task (user_id, task_id),
        KEY user_idx (user_id),
        KEY task_idx (task_id)
    ) $charset_collate;";
    $wpdb->query( $sql_penalties );

    $table_alerts = $wpdb->prefix . 'sgd_manager_alerts';
    $sql_alerts = "CREATE TABLE IF NOT EXISTS `$table_alerts` (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        manager_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        project_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        task_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        alert_type VARCHAR(40) NOT NULL DEFAULT 'user_hp_zero',
        title VARCHAR(255) NOT NULL,
        message TEXT NOT NULL,
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY mgr_read_idx (manager_id, is_read),
        KEY user_idx (user_id)
    ) $charset_collate;";
    $wpdb->query( $sql_alerts );
}

/**
 * Damage dealt by a Project Boss when a task misses its deadline, scaled by Quest Rank.
 */
function sgd_get_deadline_penalty_damage( $quest_level = 'F' ) {
    $rank = function_exists( 'sgd_normalize_quest_rank' )
        ? sgd_normalize_quest_rank( $quest_level )
        : strtoupper( trim( (string) $quest_level ) );

    $map = [
        'F' => 15,
        'E' => 20,
        'D' => 25,
        'C' => 35,
        'B' => 45,
        'A' => 60,
        'S' => 75,
    ];
    return (int) ( $map[ $rank ] ?? 20 );
}

/**
 * Return current & max HP for any WordPress user (every user has 100/100 HP by default).
 */
function sgd_get_user_hp_data( $user_id = null ) {
    if ( ! $user_id ) {
        $user_id = get_current_user_id();
    }
    $user_id = (int) $user_id;
    if ( $user_id <= 0 ) {
        return [
            'hp'      => 100,
            'max_hp'  => 100,
            'percent' => 100,
            'status'  => 'healthy',
            'is_ko'   => false,
        ];
    }

    $max_hp_raw = get_user_meta( $user_id, 'sgd_user_max_hp', true );
    $max_hp     = ( $max_hp_raw !== '' && (int) $max_hp_raw > 0 ) ? (int) $max_hp_raw : 100;

    $hp_raw = get_user_meta( $user_id, 'sgd_user_hp', true );
    if ( $hp_raw === '' || $hp_raw === false ) {
        $hp = $max_hp;
        update_user_meta( $user_id, 'sgd_user_hp', $hp );
        update_user_meta( $user_id, 'sgd_user_max_hp', $max_hp );
    } else {
        $hp = (int) $hp_raw;
    }

    $clamped_hp = max( 0, min( $max_hp, $hp ) );
    $pct        = $max_hp > 0 ? (int) round( ( $clamped_hp / $max_hp ) * 100 ) : 0;
    $is_ko      = ( $hp <= 0 );

    if ( $is_ko ) {
        $status = 'ko';
    } elseif ( $pct <= 25 ) {
        $status = 'critical';
    } elseif ( $pct <= 60 ) {
        $status = 'warning';
    } else {
        $status = 'healthy';
    }

    return [
        'hp'      => $clamped_hp,
        'raw_hp'  => $hp,
        'max_hp'  => $max_hp,
        'percent' => $pct,
        'status'  => $status,
        'is_ko'   => $is_ko,
    ];
}

/**
 * Restore/heal a user's HP (pass null to revive to full max_hp).
 */
function sgd_heal_user_hp( $user_id, $amount = null ) {
    $user_id = (int) $user_id;
    if ( $user_id <= 0 ) {
        return null;
    }
    $data   = sgd_get_user_hp_data( $user_id );
    $max_hp = $data['max_hp'];
    $new_hp = ( $amount === null )
        ? $max_hp
        : min( $max_hp, max( 0, $data['hp'] + (int) $amount ) );

    update_user_meta( $user_id, 'sgd_user_hp', $new_hp );
    return sgd_get_user_hp_data( $user_id );
}

/**
 * Notify a user's manager(s) when their HP reaches 0 or below.
 */
function sgd_notify_manager_user_ko( $user_id, $project = null, $task = null, $hp_after = 0 ) {
    global $wpdb;
    $user_id = (int) $user_id;
    $u = get_user_by( 'id', $user_id );
    if ( ! $u ) {
        return;
    }

    $table_alerts = $wpdb->prefix . 'sgd_manager_alerts';
    $project_id   = $project ? (int) ( $project->id ?? 0 ) : 0;
    $task_id      = $task ? (int) ( $task->id ?? 0 ) : 0;
    $project_name = $project ? (string) ( $project->name ?? 'Proyek' ) : 'Tugas Operasional';
    $task_title   = $task ? (string) ( $task->title ?? 'Tugas Terlambat' ) : 'Deadline Terlewat';

    // Determine target manager(s): assigned project manager first, then team manager, then all managers/directors
    $manager_ids = [];
    if ( $project && ! empty( $project->manager_id ) ) {
        $manager_ids[] = (int) $project->manager_id;
    }
    if ( empty( $manager_ids ) && $task && ! empty( $task->team_id ) && function_exists( 'sgd_get_quest_team' ) ) {
        $team = sgd_get_quest_team( (int) $task->team_id );
        if ( $team && ! empty( $team->manager_id ) ) {
            $manager_ids[] = (int) $team->manager_id;
        }
    }
    if ( empty( $manager_ids ) && function_exists( 'sgd_get_users_by_role_tier' ) ) {
        foreach ( sgd_get_users_by_role_tier( 'manager' ) as $mu ) {
            $manager_ids[] = (int) $mu->ID;
        }
    }
    // Also notify Directors/Admins if no manager was found
    if ( empty( $manager_ids ) ) {
        foreach ( get_users( [ 'role__in' => [ 'direktur', 'administrator' ] ] ) as $du ) {
            $manager_ids[] = (int) $du->ID;
        }
    }
    $manager_ids = array_values( array_unique( array_filter( $manager_ids ) ) );

    $title   = "💀 {$u->display_name} mencapai 0 HP (KO)!";
    $message = "{$u->display_name} kehabisan HP (0/100 HP) akibat melewati deadline tugas \"{$task_title}\" pada {$project_name}. Mohon tindak lanjuti atau pulihkan HP anggota ini.";
    $now     = current_time( 'mysql' );

    foreach ( $manager_ids as $mid ) {
        if ( $mid === $user_id ) {
            continue;
        }
        // Avoid duplicate unread alert for the same (manager, user, task)
        $exists = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `$table_alerts` WHERE manager_id = %d AND user_id = %d AND task_id = %d AND is_read = 0",
            $mid, $user_id, $task_id
        ) );
        if ( $exists > 0 ) {
            continue;
        }
        $wpdb->insert( $table_alerts, [
            'manager_id' => $mid,
            'user_id'    => $user_id,
            'project_id' => $project_id,
            'task_id'    => $task_id,
            'alert_type' => 'user_hp_zero',
            'title'      => $title,
            'message'    => $message,
            'is_read'    => 0,
            'created_at' => $now,
        ] );

        // Best-effort email notification to Manager on non-localhost environments
        $host_chk = strtolower( (string) ( $_SERVER['HTTP_HOST'] ?? '' ) );
        $is_local = ( $host_chk === '' || strpos( $host_chk, 'localhost' ) !== false || strpos( $host_chk, '127.0.0.1' ) !== false );
        $mgr_u = get_user_by( 'id', $mid );
        if ( ! $is_local && $mgr_u && ! empty( $mgr_u->user_email ) ) {
            @wp_mail(
                $mgr_u->user_email,
                '[SGD Portal] ' . $title,
                $message . "\n\nBuka Portal SGD untuk memulihkan HP atau meninjau tugas: " . home_url( '/?sgd_page=project-manager' )
            );
        }
    }
}

/**
 * Fetch unread Manager KO alerts for the current user (Managers see alerts addressed to them;
 * Directors/Admins see all unread KO alerts across projects).
 */
function sgd_get_unread_manager_alerts( $user_id = 0 ) {
    global $wpdb;
    if ( ! $user_id ) {
        $user_id = get_current_user_id();
    }
    $user_id = (int) $user_id;
    if ( $user_id <= 0 ) {
        return [];
    }

    $table_alerts = $wpdb->prefix . 'sgd_manager_alerts';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_alerts'" ) !== $table_alerts ) {
        return [];
    }

    $tier = function_exists( 'sgd_get_user_role_tier' ) ? sgd_get_user_role_tier( $user_id ) : 'teknisi';
    if ( $tier === 'teknisi' ) {
        return [];
    }

    if ( $tier === 'direktur' || user_can( $user_id, 'administrator' ) ) {
        $rows = $wpdb->get_results(
            "SELECT * FROM `$table_alerts` WHERE is_read = 0 GROUP BY user_id, task_id ORDER BY id DESC LIMIT 10"
        );
    } else {
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM `$table_alerts` WHERE manager_id = %d AND is_read = 0 ORDER BY id DESC LIMIT 10",
            $user_id
        ) );
    }

    foreach ( (array) $rows as $r ) {
        $tu = get_user_by( 'id', (int) $r->user_id );
        $r->target_name   = $tu ? $tu->display_name : 'Anggota';
        $r->target_avatar = function_exists( 'sgd_get_user_avatar' ) ? sgd_get_user_avatar( (int) $r->user_id ) : '⚔️';
        $r->target_hp     = sgd_get_user_hp_data( (int) $r->user_id );
    }
    return (array) $rows;
}

/**
 * Queue the 16-Bit Project Boss Attacking User Avatar animation overlay for a user.
 */
function sgd_queue_boss_attack_animation( $recipient_user_id, $project, $task, $damage, $hp_before, $hp_after, $max_hp = 100, $is_preview = false ) {
    $recipient_user_id = (int) $recipient_user_id;
    if ( $recipient_user_id <= 0 ) {
        return;
    }

    $u         = get_user_by( 'id', $recipient_user_id );
    $rpg_class = function_exists( 'sgd_get_user_rpg_class' ) ? sgd_get_user_rpg_class( $recipient_user_id ) : 'warrior';
    $xp_info   = function_exists( 'sgd_get_user_xp_data' ) ? sgd_get_user_xp_data( $recipient_user_id ) : [ 'level' => 1 ];

    $boss_style = $project ? (string) ( $project->boss_style ?? 'iron_golem' ) : 'iron_golem';
    $boss_name  = $project ? (string) ( $project->boss_meta['name'] ?? 'Boss Proyek' ) : 'Boss Deadline';
    $proj_name  = $project ? (string) ( $project->name ?? 'Proyek SGD' ) : 'Operasional SGD';
    $proj_id    = $project ? (int) ( $project->id ?? 0 ) : 0;

    $boss_attacks = [
        'iron_golem'   => 'IRON CRUSHER SLAM',
        'shadow_titan' => 'DEADLINE ECLIPSE STRIKE',
        'flame_wyrm'   => 'OVERDUE INFERNO BREATH',
        'mecha_knight' => 'PENALTY LASER CLEAVE',
    ];
    $boss_tech = $boss_attacks[ $boss_style ] ?? 'BOSS PENALTY STRIKE';

    $payload = [
        'project_id'       => $proj_id,
        'project_name'     => $proj_name,
        'boss_style'       => $boss_style,
        'boss_name'        => $boss_name,
        'boss_tech'        => $boss_tech,
        'task_id'          => $task ? (int) ( $task->id ?? 0 ) : 0,
        'task_title'       => $task ? (string) ( $task->title ?? 'Tugas Terlambat' ) : 'Tugas Terlambat',
        'quest_rank'       => $task && function_exists( 'sgd_normalize_quest_rank' ) ? sgd_normalize_quest_rank( $task->quest_level ?? 'F' ) : 'D',
        'deadline'         => $task ? (string) ( $task->deadline ?? '' ) : '',
        'damage'           => max( 1, (int) $damage ),
        'hp_before'        => max( 0, (int) $hp_before ),
        'hp_after'         => max( 0, (int) $hp_after ),
        'max_hp'           => max( 1, (int) $max_hp ),
        'is_ko'            => ( (int) $hp_after <= 0 ),
        'is_preview'       => (bool) $is_preview,
        'hero'             => [
            'user_id'   => $recipient_user_id,
            'name'      => $u ? $u->display_name : 'Teknisi',
            'rpg_class' => $rpg_class,
            'avatar'    => function_exists( 'sgd_get_user_avatar' ) ? sgd_get_user_avatar( $recipient_user_id ) : '⚔️',
            'level'     => (int) ( $xp_info['level'] ?? 1 ),
        ],
        'queued_at'        => time(),
    ];

    update_user_meta( $recipient_user_id, 'sgd_pending_boss_attack', $payload );
}

/**
 * Pop queued Boss Attack animation for display in footer.php.
 */
function sgd_pop_boss_attack_animation( $user_id ) {
    $user_id = (int) $user_id;
    if ( $user_id <= 0 ) {
        return null;
    }
    $data = get_user_meta( $user_id, 'sgd_pending_boss_attack', true );
    if ( empty( $data ) || ! is_array( $data ) ) {
        return null;
    }
    delete_user_meta( $user_id, 'sgd_pending_boss_attack' );
    if ( ! empty( $data['queued_at'] ) && ( time() - (int) $data['queued_at'] ) > 86400 ) {
        return null;
    }
    return $data;
}

/**
 * Apply an HP penalty to a specific user for a missed task deadline.
 * Returns array with penalty details or null if already penalized.
 */
function sgd_apply_deadline_hp_penalty( $user_id, $task, $project = null ) {
    global $wpdb;
    $user_id = (int) $user_id;
    $task_id = $task ? (int) ( $task->id ?? 0 ) : 0;
    if ( $user_id <= 0 || $task_id <= 0 ) {
        return null;
    }

    $table_penalties = $wpdb->prefix . 'sgd_hp_penalties';
    $already = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM `$table_penalties` WHERE user_id = %d AND task_id = %d",
        $user_id, $task_id
    ) );
    if ( $already > 0 ) {
        return null;
    }

    $hp_data   = sgd_get_user_hp_data( $user_id );
    $hp_before = $hp_data['hp'];
    $max_hp    = $hp_data['max_hp'];
    $damage    = sgd_get_deadline_penalty_damage( $task->quest_level ?? 'F' );
    $hp_after  = max( 0, $hp_before - $damage );

    update_user_meta( $user_id, 'sgd_user_hp', $hp_after );

    $project_id = $project ? (int) ( $project->id ?? 0 ) : 0;
    $wpdb->insert( $table_penalties, [
        'user_id'    => $user_id,
        'task_id'    => $task_id,
        'project_id' => $project_id,
        'damage'     => $damage,
        'hp_before'  => $hp_before,
        'hp_after'   => $hp_after,
        'reason'     => 'Deadline terlewat: ' . wp_html_excerpt( (string) ( $task->title ?? '' ), 180, '…' ),
        'created_at' => current_time( 'mysql' ),
    ] );

    // Queue 16-bit Boss Attacking User Avatar animation for this user
    sgd_queue_boss_attack_animation( $user_id, $project, $task, $damage, $hp_before, $hp_after, $max_hp, false );

    // If HP reached 0 or less, notify the user's Manager!
    if ( $hp_after <= 0 ) {
        sgd_notify_manager_user_ko( $user_id, $project, $task, $hp_after );
    }

    return [
        'user_id'   => $user_id,
        'task_id'   => $task_id,
        'damage'    => $damage,
        'hp_before' => $hp_before,
        'hp_after'  => $hp_after,
        'is_ko'     => ( $hp_after <= 0 ),
    ];
}

/**
 * Scan overdue tasks and apply HP penalties to any assigned users who failed to submit/finish before deadline.
 * Safe & idempotent (unique per user_id + task_id). Throttled to run at most once every 20s unless $force = true.
 */
function sgd_process_overdue_task_penalties( $force = false ) {
    global $wpdb;

    if ( ! $force ) {
        $last_run = (int) get_transient( 'sgd_overdue_hp_last_scan' );
        if ( $last_run > 0 && ( time() - $last_run ) < 20 ) {
            return [];
        }
        set_transient( 'sgd_overdue_hp_last_scan', time(), 60 );
    }

    $table_tasks     = $wpdb->prefix . 'sgd_quest_tasks';
    $table_penalties = $wpdb->prefix . 'sgd_hp_penalties';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_tasks'" ) !== $table_tasks ) {
        return [];
    }
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_penalties'" ) !== $table_penalties ) {
        sgd_install_user_hp_tables();
    }

    $now = current_time( 'mysql' );
    $overdue_tasks = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM `$table_tasks`
         WHERE column_name NOT IN ('Submitted', 'Selesai', 'Batal')
           AND deadline IS NOT NULL
           AND deadline != '0000-00-00 00:00:00'
           AND deadline < %s
         ORDER BY deadline ASC
         LIMIT 50",
        $now
    ) );

    if ( empty( $overdue_tasks ) ) {
        return [];
    }

    $applied = [];
    foreach ( $overdue_tasks as $task ) {
        $assigned_ids = array_values( array_unique( array_filter( array_map( 'intval', explode( ',', (string) ( $task->assigned_members ?? '' ) ) ) ) ) );
        if ( empty( $assigned_ids ) ) {
            continue;
        }
        $project = ( ! empty( $task->team_id ) && function_exists( 'sgd_get_project_by_team_id' ) )
            ? sgd_get_project_by_team_id( (int) $task->team_id, false )
            : null;

        foreach ( $assigned_ids as $uid ) {
            $res = sgd_apply_deadline_hp_penalty( $uid, $task, $project );
            if ( $res ) {
                $applied[] = $res;
            }
        }
    }

    return $applied;
}
