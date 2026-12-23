<?php
/**
 * SGD User HP, Daily Unfinished Task Penalty (Scaled by Quest Rank), Manager KO Alert & Boss Counter-Attack Engine
 *
 * - Every user starts with 100 / 100 HP.
 * - For every day an assigned task remains unfinished (past its deadline, or past its scheduled/assigned day
 *   when no deadline is set), each assigned user loses HP scaled by the task's Quest Rank (F -> S):
 *     Rank F: -5 HP/day   | Rank E: -10 HP/day | Rank D: -15 HP/day | Rank C: -20 HP/day
 *     Rank B: -30 HP/day  | Rank A: -40 HP/day | Rank S: -50 HP/day
 * - Penalty repeats EVERY calendar day until the user finishes/submits the task (Submitted / Selesai / Batal / work_verified).
 * - Each daily hit queues a 16-bit Project Boss Counter-Attack animation for the affected user.
 * - If a user's HP reaches 0 or less, their project Manager (and Director/Admin) is alerted
 *   with a persistent banner and one-click Revive / Heal action.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Create & migrate tables for tracking daily HP penalties and Manager KO alerts.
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
        penalty_date DATE NOT NULL,
        quest_level VARCHAR(10) NOT NULL DEFAULT 'F',
        damage INT NOT NULL DEFAULT 10,
        hp_before INT NOT NULL DEFAULT 100,
        hp_after INT NOT NULL DEFAULT 90,
        reason VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY uniq_user_task_day (user_id, task_id, penalty_date),
        KEY user_idx (user_id),
        KEY task_idx (task_id),
        KEY date_idx (penalty_date)
    ) $charset_collate;";
    $wpdb->query( $sql_penalties );

    // Safe, idempotent migration for installations created before daily penalty tracking existed
    $has_pdate_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_penalties` LIKE 'penalty_date'" );
    if ( empty( $has_pdate_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_penalties` ADD COLUMN `penalty_date` DATE DEFAULT NULL AFTER `project_id`" );
        $wpdb->query( "UPDATE `$table_penalties` SET `penalty_date` = DATE(`created_at`) WHERE `penalty_date` IS NULL" );
        $wpdb->query( "ALTER TABLE `$table_penalties` MODIFY COLUMN `penalty_date` DATE NOT NULL" );
    }

    $has_ql_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_penalties` LIKE 'quest_level'" );
    if ( empty( $has_ql_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_penalties` ADD COLUMN `quest_level` VARCHAR(10) NOT NULL DEFAULT 'F' AFTER `penalty_date`" );
    }

    // Upgrade old single-hit unique index (user_id, task_id) -> daily unique index (user_id, task_id, penalty_date)
    $old_uniq = $wpdb->get_results( "SHOW INDEX FROM `$table_penalties` WHERE Key_name = 'uniq_user_task'" );
    if ( ! empty( $old_uniq ) ) {
        $wpdb->query( "ALTER TABLE `$table_penalties` DROP INDEX `uniq_user_task`" );
    }
    $new_uniq = $wpdb->get_results( "SHOW INDEX FROM `$table_penalties` WHERE Key_name = 'uniq_user_task_day'" );
    if ( empty( $new_uniq ) ) {
        $wpdb->query( "ALTER TABLE `$table_penalties` ADD UNIQUE KEY `uniq_user_task_day` (`user_id`, `task_id`, `penalty_date`)" );
    }
    $date_idx = $wpdb->get_results( "SHOW INDEX FROM `$table_penalties` WHERE Key_name = 'date_idx'" );
    if ( empty( $date_idx ) ) {
        $wpdb->query( "ALTER TABLE `$table_penalties` ADD KEY `date_idx` (`penalty_date`)" );
    }

    // Record rollout date once so ancient pre-existing seeded tasks don't retroactively drain weeks of HP on day 0
    if ( ! get_option( 'sgd_daily_hp_penalty_since' ) ) {
        update_option( 'sgd_daily_hp_penalty_since', current_time( 'Y-m-d' ) );
    }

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
 * Daily HP damage map per Quest Rank (F -> S) for each day an assigned task remains unfinished.
 * Higher quest ranks (especially A and S) deal substantially heavier daily HP reduction.
 */
function sgd_get_daily_hp_penalty_map() {
    return [
        'F' => 5,
        'E' => 10,
        'D' => 15,
        'C' => 20,
        'B' => 30,
        'A' => 40,
        'S' => 50,
    ];
}

/**
 * Damage dealt by a Project Boss per day when an assigned task is not worked on / not finished,
 * scaled by Quest Rank (F = -5 HP/day up to S = -50 HP/day).
 */
function sgd_get_deadline_penalty_damage( $quest_level = 'F' ) {
    $rank = function_exists( 'sgd_normalize_quest_rank' )
        ? sgd_normalize_quest_rank( $quest_level )
        : strtoupper( trim( (string) $quest_level ) );

    $map = sgd_get_daily_hp_penalty_map();
    return (int) ( $map[ $rank ] ?? 10 );
}

/**
 * Determine the first calendar date (YYYY-MM-DD) an unfinished task begins incurring daily HP penalties,
 * or null if the task is finished/verified/cancelled or not yet past its due date.
 *
 * Rules:
 * - Tasks in 'Submitted', 'Selesai', or 'Batal', or with work_verified = 1, never incur HP penalties.
 * - If a deadline is set: incurs daily penalty once deadline < now, starting on DATE(deadline).
 * - Else if scheduled_date is set: incurs daily penalty once scheduled_date < today, starting the day after scheduled_date.
 * - Else: incurs daily penalty once DATE(created_at) < today, starting the day after created_at.
 */
function sgd_get_task_first_penalty_date( $task, $now_ts = null ) {
    if ( ! $task || ! is_object( $task ) ) {
        return null;
    }

    $col = (string) ( $task->column_name ?? '' );
    if ( in_array( $col, [ 'Submitted', 'Selesai', 'Batal' ], true ) ) {
        return null;
    }
    if ( ! empty( $task->work_verified ) ) {
        return null;
    }

    if ( $now_ts === null ) {
        $now_ts = current_time( 'timestamp' );
    }
    $today = date( 'Y-m-d', $now_ts );

    $dl_raw = trim( (string) ( $task->deadline ?? '' ) );
    if ( $dl_raw !== '' && $dl_raw !== '0000-00-00 00:00:00' ) {
        $dl_ts = strtotime( $dl_raw );
        if ( $dl_ts !== false && $dl_ts < $now_ts ) {
            return date( 'Y-m-d', $dl_ts );
        }
        // Has an active future deadline — user still has time to finish it
        return null;
    }

    $sched_raw = trim( (string) ( $task->scheduled_date ?? '' ) );
    if ( $sched_raw !== '' && $sched_raw !== '0000-00-00' ) {
        $sched_ymd = substr( $sched_raw, 0, 10 );
        if ( $sched_ymd < $today ) {
            return date( 'Y-m-d', strtotime( $sched_ymd . ' +1 day' ) );
        }
        return null;
    }

    $created_raw = trim( (string) ( $task->created_at ?? '' ) );
    if ( $created_raw !== '' && $created_raw !== '0000-00-00 00:00:00' ) {
        $created_ymd = substr( $created_raw, 0, 10 );
        if ( $created_ymd < $today ) {
            return date( 'Y-m-d', strtotime( $created_ymd . ' +1 day' ) );
        }
    }

    return null;
}

/**
 * Helper for UI views: return rank daily HP penalty rate and whether this task is actively draining HP daily.
 */
function sgd_get_task_daily_penalty_info( $task, $user_id = 0 ) {
    global $wpdb;
    $rank      = function_exists( 'sgd_normalize_quest_rank' )
        ? sgd_normalize_quest_rank( $task->quest_level ?? 'F' )
        : strtoupper( trim( (string) ( $task->quest_level ?? 'F' ) ) );
    $daily_dmg = sgd_get_deadline_penalty_damage( $rank );
    $first_dt  = sgd_get_task_first_penalty_date( $task );
    $is_active = ( $first_dt !== null );
    $days_hit  = 0;

    if ( $task && ! empty( $task->id ) ) {
        $table_penalties = $wpdb->prefix . 'sgd_hp_penalties';
        if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_penalties'" ) === $table_penalties ) {
            if ( $user_id > 0 ) {
                $days_hit = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT COUNT(*) FROM `$table_penalties` WHERE task_id = %d AND user_id = %d",
                    (int) $task->id, (int) $user_id
                ) );
            } else {
                $days_hit = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT COUNT(DISTINCT penalty_date) FROM `$table_penalties` WHERE task_id = %d",
                    (int) $task->id
                ) );
            }
        }
    }

    return [
        'rank'               => $rank,
        'daily_damage'       => $daily_dmg,
        'is_draining_daily'  => $is_active,
        'first_penalty_date' => $first_dt,
        'days_penalized'     => $days_hit,
    ];
}

/**
 * Fetch prioritized unfinished tasks assigned to a user for Low-HP / Critical-HP / KO warning reminders.
 * Sorts currently draining tasks first (highest daily Rank damage S -> F first), followed by soonest
 * deadlines and active tasks the user should finish quickly to stop or prevent further HP loss.
 */
function sgd_get_user_urgent_hp_tasks( $user_id = 0, $limit = 5, $now_ts = null ) {
    global $wpdb;
    if ( ! $user_id ) {
        $user_id = get_current_user_id();
    }
    $user_id = (int) $user_id;
    if ( $user_id <= 0 ) {
        return [
            'tasks'             => [],
            'total_unfinished'  => 0,
            'draining_count'    => 0,
            'total_daily_drain' => 0,
        ];
    }

    $table_tasks    = $wpdb->prefix . 'sgd_quest_tasks';
    $table_teams    = $wpdb->prefix . 'sgd_quest_teams';
    $table_projects = $wpdb->prefix . 'sgd_projects';

    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_tasks'" ) !== $table_tasks ) {
        return [
            'tasks'             => [],
            'total_unfinished'  => 0,
            'draining_count'    => 0,
            'total_daily_drain' => 0,
        ];
    }

    $has_projects = ( $wpdb->get_var( "SHOW TABLES LIKE '$table_projects'" ) === $table_projects );
    $has_teams    = ( $wpdb->get_var( "SHOW TABLES LIKE '$table_teams'" ) === $table_teams );

    if ( $has_projects && $has_teams ) {
        $rows = $wpdb->get_results(
            "SELECT t.*, tm.name AS team_name, p.id AS project_id, p.name AS project_name
             FROM `$table_tasks` t
             LEFT JOIN `$table_teams` tm ON t.team_id = tm.id
             LEFT JOIN `$table_projects` p ON p.team_id = t.team_id
             WHERE t.column_name NOT IN ('Submitted', 'Selesai', 'Batal')
               AND (t.work_verified IS NULL OR t.work_verified = 0)
               AND t.assigned_members IS NOT NULL
               AND t.assigned_members != ''
             ORDER BY t.id DESC
             LIMIT 150"
        );
    } elseif ( $has_teams ) {
        $rows = $wpdb->get_results(
            "SELECT t.*, tm.name AS team_name
             FROM `$table_tasks` t
             LEFT JOIN `$table_teams` tm ON t.team_id = tm.id
             WHERE t.column_name NOT IN ('Submitted', 'Selesai', 'Batal')
               AND (t.work_verified IS NULL OR t.work_verified = 0)
               AND t.assigned_members IS NOT NULL
               AND t.assigned_members != ''
             ORDER BY t.id DESC
             LIMIT 150"
        );
    } else {
        $rows = $wpdb->get_results(
            "SELECT * FROM `$table_tasks`
             WHERE column_name NOT IN ('Submitted', 'Selesai', 'Batal')
               AND (work_verified IS NULL OR work_verified = 0)
               AND assigned_members IS NOT NULL
               AND assigned_members != ''
             ORDER BY id DESC
             LIMIT 150"
        );
    }

    if ( $now_ts === null ) {
        $now_ts = current_time( 'timestamp' );
    }
    $today = date( 'Y-m-d', $now_ts );

    $mine              = [];
    $draining_count    = 0;
    $total_daily_drain = 0;

    foreach ( (array) $rows as $tk ) {
        $assigned_ids = array_values( array_unique( array_filter( array_map( 'intval', explode( ',', (string) ( $tk->assigned_members ?? '' ) ) ) ) ) );
        if ( ! in_array( $user_id, $assigned_ids, true ) ) {
            continue;
        }

        $rank      = function_exists( 'sgd_normalize_quest_rank' )
            ? sgd_normalize_quest_rank( $tk->quest_level ?? 'F' )
            : strtoupper( trim( (string) ( $tk->quest_level ?? 'F' ) ) );
        $daily_dmg = sgd_get_deadline_penalty_damage( $rank );
        $first_dt  = sgd_get_task_first_penalty_date( $tk, $now_ts );
        $draining  = ( $first_dt !== null );

        $dl_raw  = trim( (string) ( $tk->deadline ?? '' ) );
        $has_dl  = ( $dl_raw !== '' && $dl_raw !== '0000-00-00 00:00:00' );
        $dl_ts   = $has_dl ? strtotime( $dl_raw ) : null;
        $sched   = trim( (string) ( $tk->scheduled_date ?? '' ) );
        $has_sch = ( $sched !== '' && $sched !== '0000-00-00' );

        if ( $draining ) {
            $draining_count++;
            $total_daily_drain += $daily_dmg;
            $status_label = 'Sedang kurangi HP (-' . $daily_dmg . '/hari)';
            $urgency_tier = 1; // Highest priority: stop active HP bleeding
            $due_sort     = $dl_ts ?: ( strtotime( $first_dt ) ?: $now_ts );
        } elseif ( $has_dl && $dl_ts !== false && ( $dl_ts - $now_ts ) <= 86400 * 2 ) {
            $hours_left = max( 1, (int) ceil( ( $dl_ts - $now_ts ) / 3600 ) );
            $status_label = ( $hours_left <= 24 )
                ? 'Tenggat ' . $hours_left . ' jam lagi'
                : 'Tenggat ' . date( 'd M H:i', $dl_ts );
            $urgency_tier = 2; // Due very soon
            $due_sort     = $dl_ts;
        } elseif ( $has_sch && substr( $sched, 0, 10 ) <= $today ) {
            $status_label = 'Jadwal hari ini';
            $urgency_tier = 3; // Scheduled today
            $due_sort     = strtotime( $sched ) ?: $now_ts;
        } else {
            $status_label = $has_dl && $dl_ts ? 'Tenggat ' . date( 'd M', $dl_ts ) : 'Belum selesai';
            $urgency_tier = 4;
            $due_sort     = $dl_ts ?: PHP_INT_MAX;
        }

        $proj_id = (int) ( $tk->project_id ?? 0 );
        $team_id = (int) ( $tk->team_id ?? 0 );
        if ( $proj_id > 0 && function_exists( 'add_query_arg' ) ) {
            $action_url = add_query_arg( [ 'sgd_page' => 'project-manager', 'project_id' => $proj_id ], home_url( '/' ) );
        } elseif ( $team_id > 0 && function_exists( 'add_query_arg' ) ) {
            $action_url = add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $team_id, 'open_task' => (int) $tk->id ], home_url( '/' ) );
        } else {
            $action_url = function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( 'daily' ) : home_url( '/?sgd_page=daily' );
        }

        $mine[] = [
            'id'             => (int) $tk->id,
            'title'          => (string) ( $tk->title ?? 'Tugas' ),
            'column_name'    => (string) ( $tk->column_name ?? 'To do list' ),
            'context_name'   => (string) ( ! empty( $tk->project_name ) ? $tk->project_name : ( $tk->team_name ?? 'Operasional' ) ),
            'quest_rank'     => $rank,
            'daily_damage'   => $daily_dmg,
            'is_draining'    => $draining,
            'urgency_tier'   => $urgency_tier,
            'due_sort'       => $due_sort,
            'status_label'   => $status_label,
            'deadline'       => $has_dl ? $dl_raw : '',
            'action_url'     => $action_url,
        ];
    }

    // Sort: 1) Active draining first, 2) Higher daily Rank damage (S -> F) first, 3) Soonest deadline
    usort( $mine, function( $a, $b ) {
        if ( $a['urgency_tier'] !== $b['urgency_tier'] ) {
            return $a['urgency_tier'] <=> $b['urgency_tier'];
        }
        if ( $a['daily_damage'] !== $b['daily_damage'] ) {
            return $b['daily_damage'] <=> $a['daily_damage'];
        }
        return $a['due_sort'] <=> $b['due_sort'];
    } );

    $total_unfinished = count( $mine );
    $limit            = max( 1, (int) $limit );

    return [
        'tasks'             => array_slice( $mine, 0, $limit ),
        'total_unfinished'  => $total_unfinished,
        'draining_count'    => $draining_count,
        'total_daily_drain' => $total_daily_drain,
    ];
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
function sgd_notify_manager_user_ko( $user_id, $project = null, $task = null, $hp_after = 0, $days_unfinished = 1, $quest_rank = 'F', $daily_damage = 0 ) {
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
    $task_title   = $task ? (string) ( $task->title ?? 'Tugas Belum Selesai' ) : 'Tugas Belum Selesai';
    $rank_clean   = function_exists( 'sgd_normalize_quest_rank' )
        ? sgd_normalize_quest_rank( $quest_rank ?: ( $task->quest_level ?? 'F' ) )
        : strtoupper( trim( (string) ( $quest_rank ?: 'F' ) ) );
    $dmg_per_day  = $daily_damage > 0 ? (int) $daily_damage : sgd_get_deadline_penalty_damage( $rank_clean );
    $days_cnt     = max( 1, (int) $days_unfinished );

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
    $message = "{$u->display_name} kehabisan HP (0/100 HP) karena tugas Rank {$rank_clean} \"{$task_title}\" pada {$project_name} belum diselesaikan selama {$days_cnt} hari (-{$dmg_per_day} HP/hari). Mohon tindak lanjuti atau pulihkan HP anggota ini.";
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
 * If multiple tasks strike the same user in one daily sweep, combines total HP drop cleanly.
 */
function sgd_queue_boss_attack_animation( $recipient_user_id, $project, $task, $damage, $hp_before, $hp_after, $max_hp = 100, $is_preview = false, $extra = [] ) {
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

    $quest_rank = $task && function_exists( 'sgd_normalize_quest_rank' )
        ? sgd_normalize_quest_rank( $task->quest_level ?? 'F' )
        : strtoupper( trim( (string) ( $extra['quest_rank'] ?? ( $task->quest_level ?? 'D' ) ) ) );

    $daily_damage       = max( 1, (int) ( $extra['daily_damage'] ?? sgd_get_deadline_penalty_damage( $quest_rank ) ) );
    $days_charged       = max( 1, (int) ( $extra['days_charged'] ?? 1 ) );
    $total_days_overdue = max( $days_charged, (int) ( $extra['total_days_overdue'] ?? $days_charged ) );

    $boss_attacks = [
        'iron_golem'     => 'IRON CRUSHER SLAM',
        'shadow_titan'   => 'DEADLINE ECLIPSE STRIKE',
        'flame_wyrm'     => 'OVERDUE INFERNO BREATH',
        'mecha_knight'   => 'PENALTY LASER CLEAVE',
        'sky_titan'      => 'SKY TITAN JUDGEMENT',
        'mecha_crane'    => 'OVERDUE CRANE CRUSH',
        'citadel_dragon' => 'S-RANK CRIMSON FLARE',
    ];
    $boss_tech = $boss_attacks[ $boss_style ] ?? 'DAILY PENALTY STRIKE';

    $combined_before = max( 0, (int) $hp_before );
    $combined_after  = max( 0, (int) $hp_after );
    $combined_dmg    = max( 1, (int) $damage );
    $task_count      = 1;

    // Combine with an already-queued non-preview attack from the same sweep so HP before/after stays accurate
    // and the highest-rank / highest-daily-damage task remains the featured headline.
    $keep_existing_headline = false;
    if ( ! $is_preview ) {
        $existing = get_user_meta( $recipient_user_id, 'sgd_pending_boss_attack', true );
        if ( is_array( $existing ) && empty( $existing['is_preview'] ) && ! empty( $existing['queued_at'] ) && ( time() - (int) $existing['queued_at'] ) < 300 ) {
            $combined_before = max( $combined_before, (int) ( $existing['hp_before'] ?? $combined_before ) );
            $combined_dmg    = (int) ( $existing['damage'] ?? 0 ) + $combined_dmg;
            $task_count      = (int) ( $existing['task_count'] ?? 1 ) + 1;
            if ( (int) ( $existing['daily_damage'] ?? 0 ) > $daily_damage ) {
                $keep_existing_headline = true;
            }
        }
    }

    if ( $keep_existing_headline ) {
        $payload               = $existing;
        $payload['damage']     = $combined_dmg;
        $payload['hp_before']  = $combined_before;
        $payload['hp_after']   = $combined_after;
        $payload['is_ko']      = ( $combined_after <= 0 );
        $payload['task_count'] = $task_count;
        $payload['queued_at']  = time();
        update_user_meta( $recipient_user_id, 'sgd_pending_boss_attack', $payload );
        return;
    }

    $payload = [
        'project_id'         => $proj_id,
        'project_name'       => $proj_name,
        'boss_style'         => $boss_style,
        'boss_name'          => $boss_name,
        'boss_tech'          => $boss_tech,
        'task_id'            => $task ? (int) ( $task->id ?? 0 ) : 0,
        'task_title'         => $task ? (string) ( $task->title ?? 'Tugas Belum Selesai' ) : 'Tugas Belum Selesai',
        'quest_rank'         => $quest_rank,
        'daily_damage'       => $daily_damage,
        'days_charged'       => $days_charged,
        'total_days_overdue' => $total_days_overdue,
        'task_count'         => $task_count,
        'deadline'           => $task ? (string) ( $task->deadline ?? '' ) : '',
        'damage'             => $combined_dmg,
        'hp_before'          => $combined_before,
        'hp_after'           => $combined_after,
        'max_hp'             => max( 1, (int) $max_hp ),
        'is_ko'              => ( $combined_after <= 0 ),
        'is_preview'         => (bool) $is_preview,
        'hero'               => [
            'user_id'   => $recipient_user_id,
            'name'      => $u ? $u->display_name : 'Teknisi',
            'rpg_class' => $rpg_class,
            'avatar'    => function_exists( 'sgd_get_user_avatar' ) ? sgd_get_user_avatar( $recipient_user_id ) : '⚔️',
            'level'     => (int) ( $xp_info['level'] ?? 1 ),
        ],
        'queued_at'          => time(),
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
 * Apply daily HP penalty(ies) to a specific user for an unfinished task.
 * Charges once per calendar day (YYYY-MM-DD) for every day the task remains unfinished,
 * scaled by Quest Rank (F = -5 HP/day .. S = -50 HP/day).
 *
 * Returns array with penalty summary or null if no new daily penalties apply today.
 */
function sgd_apply_deadline_hp_penalty( $user_id, $task, $project = null, $now_ts = null ) {
    global $wpdb;
    $user_id = (int) $user_id;
    $task_id = $task ? (int) ( $task->id ?? 0 ) : 0;
    if ( $user_id <= 0 || $task_id <= 0 ) {
        return null;
    }

    if ( $now_ts === null ) {
        $now_ts = current_time( 'timestamp' );
    }
    $today = date( 'Y-m-d', $now_ts );

    $first_penalty_date = sgd_get_task_first_penalty_date( $task, $now_ts );
    if ( $first_penalty_date === null || $first_penalty_date > $today ) {
        return null;
    }

    $table_penalties = $wpdb->prefix . 'sgd_hp_penalties';
    $last_pen_date   = $wpdb->get_var( $wpdb->prepare(
        "SELECT MAX(penalty_date) FROM `$table_penalties` WHERE user_id = %d AND task_id = %d",
        $user_id, $task_id
    ) );

    if ( ! empty( $last_pen_date ) ) {
        $start_date = date( 'Y-m-d', strtotime( $last_pen_date . ' +1 day' ) );
    } else {
        $start_date    = $first_penalty_date;
        $enabled_since = (string) get_option( 'sgd_daily_hp_penalty_since', '' );
        $task_created  = substr( (string) ( $task->created_at ?? '' ), 0, 10 );
        // For pre-existing tasks created before daily penalties were enabled, start from rollout date
        if ( $enabled_since !== '' && $task_created !== '' && $task_created < $enabled_since && $start_date < $enabled_since ) {
            $start_date = $enabled_since;
        }
    }

    if ( $start_date > $today ) {
        // Already penalized for today
        return null;
    }

    // Build list of calendar dates to charge (cap at 14 days catch-up in a single sweep for safety)
    $dates_to_charge = [];
    $cursor_ts       = strtotime( $start_date );
    $today_ts        = strtotime( $today );
    if ( $cursor_ts === false || $today_ts === false ) {
        return null;
    }
    $max_catchup_days = 14;
    $total_span_days  = (int) floor( ( $today_ts - $cursor_ts ) / 86400 ) + 1;
    if ( $total_span_days > $max_catchup_days ) {
        $cursor_ts = strtotime( '-' . ( $max_catchup_days - 1 ) . ' days', $today_ts );
    }
    while ( $cursor_ts <= $today_ts ) {
        $dates_to_charge[] = date( 'Y-m-d', $cursor_ts );
        $cursor_ts         = strtotime( '+1 day', $cursor_ts );
    }

    if ( empty( $dates_to_charge ) ) {
        return null;
    }

    $prior_days = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM `$table_penalties` WHERE user_id = %d AND task_id = %d",
        $user_id, $task_id
    ) );

    $quest_rank = function_exists( 'sgd_normalize_quest_rank' )
        ? sgd_normalize_quest_rank( $task->quest_level ?? 'F' )
        : strtoupper( trim( (string) ( $task->quest_level ?? 'F' ) ) );
    $daily_dmg  = sgd_get_deadline_penalty_damage( $quest_rank );
    $project_id = $project ? (int) ( $project->id ?? 0 ) : 0;
    $now_mysql  = date( 'Y-m-d H:i:s', $now_ts );

    $hp_data    = sgd_get_user_hp_data( $user_id );
    $initial_hp = (int) $hp_data['hp'];
    $max_hp     = (int) $hp_data['max_hp'];
    $running_hp = $initial_hp;

    $total_dmg_applied = 0;
    $days_charged_now  = 0;

    foreach ( $dates_to_charge as $p_date ) {
        // Explicit duplicate guard for this (user_id, task_id, penalty_date)
        $exists_day = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `$table_penalties` WHERE user_id = %d AND task_id = %d AND penalty_date = %s",
            $user_id, $task_id, $p_date
        ) );
        if ( $exists_day > 0 ) {
            continue;
        }

        $hp_before  = $running_hp;
        $hp_after   = max( 0, $hp_before - $daily_dmg );
        $day_number = $prior_days + $days_charged_now + 1;
        $task_short = function_exists( 'wp_html_excerpt' )
            ? wp_html_excerpt( (string) ( $task->title ?? '' ), 140, '…' )
            : substr( (string) ( $task->title ?? '' ), 0, 140 );

        $inserted = $wpdb->insert( $table_penalties, [
            'user_id'      => $user_id,
            'task_id'      => $task_id,
            'project_id'   => $project_id,
            'penalty_date' => $p_date,
            'quest_level'  => $quest_rank,
            'damage'       => $daily_dmg,
            'hp_before'    => $hp_before,
            'hp_after'     => $hp_after,
            'reason'       => "Hari ke-{$day_number} belum selesai (Rank {$quest_rank}, -{$daily_dmg} HP/hari): {$task_short}",
            'created_at'   => $now_mysql,
        ] );

        if ( $inserted !== false ) {
            $running_hp         = $hp_after;
            $total_dmg_applied += $daily_dmg;
            $days_charged_now  += 1;
            update_user_meta( $user_id, 'sgd_user_hp', $running_hp );
        }
    }

    if ( $days_charged_now <= 0 ) {
        return null;
    }

    $total_days_overdue = $prior_days + $days_charged_now;

    // Queue 16-bit Boss Attacking User Avatar animation for this user
    sgd_queue_boss_attack_animation(
        $user_id,
        $project,
        $task,
        $total_dmg_applied,
        $initial_hp,
        $running_hp,
        $max_hp,
        false,
        [
            'quest_rank'         => $quest_rank,
            'daily_damage'       => $daily_dmg,
            'days_charged'       => $days_charged_now,
            'total_days_overdue' => $total_days_overdue,
        ]
    );

    // If HP reached 0 or less, notify the user's Manager!
    if ( $running_hp <= 0 ) {
        sgd_notify_manager_user_ko( $user_id, $project, $task, $running_hp, $total_days_overdue, $quest_rank, $daily_dmg );
    }

    return [
        'user_id'            => $user_id,
        'task_id'            => $task_id,
        'quest_rank'         => $quest_rank,
        'daily_damage'       => $daily_dmg,
        'days_charged'       => $days_charged_now,
        'total_days_overdue' => $total_days_overdue,
        'damage'             => $total_dmg_applied,
        'hp_before'          => $initial_hp,
        'hp_after'           => $running_hp,
        'is_ko'              => ( $running_hp <= 0 ),
    ];
}

/**
 * Scan all unfinished assigned tasks (past deadline, or past scheduled/assigned day if no deadline)
 * and apply daily Quest-Rank-scaled HP penalties to every assigned user.
 * Safe & idempotent (unique per user_id + task_id + penalty_date).
 * Throttled to run at most once every 20s unless $force = true (e.g., from daily WP-Cron).
 */
function sgd_process_overdue_task_penalties( $force = false, $now_ts = null ) {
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

    if ( $now_ts === null ) {
        $now_ts = current_time( 'timestamp' );
    }
    $now   = date( 'Y-m-d H:i:s', $now_ts );
    $today = date( 'Y-m-d', $now_ts );

    // Select unfinished, unverified tasks that are either:
    // 1. Past their explicit deadline, OR
    // 2. Have no deadline and are past their scheduled_date, OR
    // 3. Have neither deadline nor scheduled_date and were created before today.
    $candidate_tasks = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM `$table_tasks`
         WHERE column_name NOT IN ('Submitted', 'Selesai', 'Batal')
           AND (work_verified IS NULL OR work_verified = 0)
           AND assigned_members IS NOT NULL
           AND assigned_members != ''
           AND (
               (deadline IS NOT NULL AND deadline != '0000-00-00 00:00:00' AND deadline < %s)
               OR (
                   (deadline IS NULL OR deadline = '0000-00-00 00:00:00')
                   AND scheduled_date IS NOT NULL
                   AND scheduled_date != '0000-00-00'
                   AND scheduled_date < %s
               )
               OR (
                   (deadline IS NULL OR deadline = '0000-00-00 00:00:00')
                   AND (scheduled_date IS NULL OR scheduled_date = '0000-00-00')
                   AND DATE(created_at) < %s
               )
           )
         ORDER BY FIELD(UPPER(quest_level), 'S', 'A', 'B', 'C', 'D', 'E', 'F') ASC, deadline ASC, id ASC
         LIMIT 100",
        $now, $today, $today
    ) );

    if ( empty( $candidate_tasks ) ) {
        return [];
    }

    $applied = [];
    foreach ( $candidate_tasks as $task ) {
        $assigned_ids = array_values( array_unique( array_filter( array_map( 'intval', explode( ',', (string) ( $task->assigned_members ?? '' ) ) ) ) ) );
        if ( empty( $assigned_ids ) ) {
            continue;
        }
        $project = ( ! empty( $task->team_id ) && function_exists( 'sgd_get_project_by_team_id' ) )
            ? sgd_get_project_by_team_id( (int) $task->team_id, false )
            : null;

        foreach ( $assigned_ids as $uid ) {
            $res = sgd_apply_deadline_hp_penalty( $uid, $task, $project, $now_ts );
            if ( $res ) {
                $applied[] = $res;
            }
        }
    }

    return $applied;
}
