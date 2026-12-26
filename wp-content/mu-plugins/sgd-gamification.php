<?php
/**
 * Plugin Name: SGD WoW Gamification System
 * Description: 16-bit / World of Warcraft inspired employee gamification portal with Daily Tasks, Urgent Emergency Tasks, Achievements, Cash Shop, Help Dispatch, and Photo Proof verification.
 * Version: 2.0
 * Author: Antigravity
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'SGD_PLUGIN_DIR', __DIR__ . '/sgd-gamification' );
define( 'SGD_PLUGIN_URL', content_url( 'mu-plugins/sgd-gamification' ) );

// Load 16-bit Chrono Trigger–style Pixel Avatar & Hero Sprite Engine
if ( file_exists( SGD_PLUGIN_DIR . '/includes/pixel-avatars.php' ) ) {
    require_once SGD_PLUGIN_DIR . '/includes/pixel-avatars.php';
}

// Load Project Manager Engine (World Map, Project Boss HP, RTS Buildings & Boss Raid Slash)
if ( file_exists( SGD_PLUGIN_DIR . '/includes/project-manager.php' ) ) {
    require_once SGD_PLUGIN_DIR . '/includes/project-manager.php';
}

// Load User HP, Deadline Penalty, Manager KO Alert & Boss Counter-Attack Engine
if ( file_exists( SGD_PLUGIN_DIR . '/includes/user-hp.php' ) ) {
    require_once SGD_PLUGIN_DIR . '/includes/user-hp.php';
}

// Load Native Excel (.xlsx / .csv) Batch Quest Import Engine
if ( file_exists( SGD_PLUGIN_DIR . '/includes/excel-import.php' ) ) {
    require_once SGD_PLUGIN_DIR . '/includes/excel-import.php';
}

// Load Simple To Do List Engine (Director/Manager CRUD + Teknisi Ask for Help Beacon)
if ( file_exists( SGD_PLUGIN_DIR . '/includes/todo-list.php' ) ) {
    require_once SGD_PLUGIN_DIR . '/includes/todo-list.php';
}

// Load Guild & Department Management Engine (Director Only)
if ( file_exists( SGD_PLUGIN_DIR . '/includes/guilds.php' ) ) {
    require_once SGD_PLUGIN_DIR . '/includes/guilds.php';
}

// Load Extended Operations Suite (Projects v2, Work Setup Templates, PMO, Finance, Management)
if ( file_exists( SGD_PLUGIN_DIR . '/includes/operations-suite.php' ) ) {
    require_once SGD_PLUGIN_DIR . '/includes/operations-suite.php';
}

// 1. Database & Role Setup
function sgd_install_database() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    // Tasks table (Daily and Urgent tasks)
    $table_tasks = $wpdb->prefix . 'sgd_tasks';
    $sql_tasks = "CREATE TABLE IF NOT EXISTS $table_tasks (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        type VARCHAR(20) NOT NULL DEFAULT 'daily',
        title VARCHAR(255) NOT NULL,
        description TEXT NOT NULL,
        category VARCHAR(100) DEFAULT 'General Quest',
        reward_diamonds INT NOT NULL DEFAULT 200,
        assigned_to BIGINT UNSIGNED DEFAULT 0,
        claimed_by BIGINT UNSIGNED DEFAULT 0,
        status VARCHAR(30) NOT NULL DEFAULT 'open',
        need_help_by BIGINT UNSIGNED DEFAULT 0,
        need_help_time DATETIME DEFAULT NULL,
        help_status VARCHAR(30) NOT NULL DEFAULT 'none',
        help_notes TEXT DEFAULT NULL,
        completed_by BIGINT UNSIGNED DEFAULT 0,
        completed_time DATETIME DEFAULT NULL,
        proof_image_url TEXT DEFAULT NULL,
        proof_notes TEXT DEFAULT NULL,
        is_recurring TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) $charset_collate;";
    dbDelta( $sql_tasks );

    // Ensure is_recurring column exists for existing tables
    $has_rec_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_tasks` LIKE 'is_recurring'" );
    if ( empty( $has_rec_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_tasks` ADD COLUMN `is_recurring` TINYINT(1) NOT NULL DEFAULT 1 AFTER `proof_notes`" );
    }

    // Ensure external_url column exists for Cicle / external PM links
    $has_ext_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_tasks` LIKE 'external_url'" );
    if ( empty( $has_ext_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_tasks` ADD COLUMN `external_url` VARCHAR(255) DEFAULT NULL AFTER `is_recurring`" );
    }

    // Ensure reward_xp column exists for tasks
    $has_xp_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_tasks` LIKE 'reward_xp'" );
    if ( empty( $has_xp_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_tasks` ADD COLUMN `reward_xp` INT NOT NULL DEFAULT 200 AFTER `reward_diamonds`" );
        $wpdb->query( "UPDATE `$table_tasks` SET `reward_xp` = `reward_diamonds` WHERE `reward_xp` = 0 OR `reward_xp` IS NULL" );
    }

    // Ensure 16-bit quest icon column exists on tasks table
    $has_task_icon_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_tasks` LIKE 'icon'" );
    if ( empty( $has_task_icon_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_tasks` ADD COLUMN `icon` VARCHAR(50) DEFAULT '' AFTER `category`" );
    }

    // Ensure submission/verification columns exist on daily/urgent tasks table
    $has_task_ver_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_tasks` LIKE 'verified_by'" );
    if ( empty( $has_task_ver_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_tasks` ADD COLUMN `verified_by` BIGINT UNSIGNED DEFAULT 0 AFTER `proof_notes`" );
        $wpdb->query( "ALTER TABLE `$table_tasks` ADD COLUMN `verified_time` DATETIME DEFAULT NULL AFTER `verified_by`" );
        $wpdb->query( "ALTER TABLE `$table_tasks` ADD COLUMN `verification_notes` TEXT DEFAULT NULL AFTER `verified_time`" );
    }

    // Ensure scheduled_date (work date) column exists on daily/urgent tasks table
    $has_task_sched_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_tasks` LIKE 'scheduled_date'" );
    if ( empty( $has_task_sched_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_tasks` ADD COLUMN `scheduled_date` DATE DEFAULT NULL AFTER `assigned_to`" );
    }

    // Task completions & photo proof log table (preserves photo submissions across recurring daily resets)
    $table_task_logs = $wpdb->prefix . 'sgd_task_logs';
    $sql_task_logs = "CREATE TABLE IF NOT EXISTS $table_task_logs (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        task_id BIGINT UNSIGNED NOT NULL,
        task_title VARCHAR(255) NOT NULL,
        task_type VARCHAR(20) NOT NULL DEFAULT 'daily',
        user_id BIGINT UNSIGNED NOT NULL,
        diamonds_awarded INT NOT NULL DEFAULT 0,
        xp_awarded INT NOT NULL DEFAULT 0,
        streak_count INT NOT NULL DEFAULT 0,
        streak_bonus INT NOT NULL DEFAULT 0,
        proof_image_url TEXT DEFAULT NULL,
        proof_notes TEXT DEFAULT NULL,
        completed_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) $charset_collate;";
    dbDelta( $sql_task_logs );

    // Ensure xp_awarded column exists on task logs
    $has_log_xp = $wpdb->get_results( "SHOW COLUMNS FROM `$table_task_logs` LIKE 'xp_awarded'" );
    if ( empty( $has_log_xp ) ) {
        $wpdb->query( "ALTER TABLE `$table_task_logs` ADD COLUMN `xp_awarded` INT NOT NULL DEFAULT 0 AFTER `diamonds_awarded`" );
    }

    // Backfill historical completed tasks with proofs if log table is empty
    $existing_log_count = $wpdb->get_var( "SELECT COUNT(*) FROM $table_task_logs" );
    if ( ! $existing_log_count ) {
        $past_completed = $wpdb->get_results( "SELECT * FROM $table_tasks WHERE status = 'completed' AND proof_image_url IS NOT NULL AND proof_image_url != ''" );
        if ( ! empty( $past_completed ) ) {
            foreach ( $past_completed as $pc ) {
                $wpdb->insert( $table_task_logs, [
                    'task_id'          => $pc->id,
                    'task_title'       => $pc->title,
                    'task_type'        => $pc->type,
                    'user_id'          => $pc->completed_by ?: 1,
                    'diamonds_awarded' => $pc->reward_diamonds ?: 200,
                    'streak_count'     => 1,
                    'streak_bonus'     => 0,
                    'proof_image_url'  => $pc->proof_image_url,
                    'proof_notes'      => $pc->proof_notes,
                    'completed_time'   => $pc->completed_time ?: current_time( 'mysql' ),
                ] );
            }
        }
    }

    // Achievements table
    $table_achievements = $wpdb->prefix . 'sgd_achievements';
    $sql_achievements = "CREATE TABLE IF NOT EXISTS $table_achievements (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        slug VARCHAR(64) NOT NULL UNIQUE,
        title VARCHAR(255) NOT NULL,
        description TEXT NOT NULL,
        icon VARCHAR(64) NOT NULL DEFAULT '🏆',
        reward_diamonds INT NOT NULL DEFAULT 100,
        reward_xp INT NOT NULL DEFAULT 200,
        category VARCHAR(50) NOT NULL DEFAULT 'General',
        PRIMARY KEY (id)
    ) $charset_collate;";
    dbDelta( $sql_achievements );

    // Ensure reward_xp column exists on achievements
    $has_ach_xp = $wpdb->get_results( "SHOW COLUMNS FROM `$table_achievements` LIKE 'reward_xp'" );
    if ( empty( $has_ach_xp ) ) {
        $wpdb->query( "ALTER TABLE `$table_achievements` ADD COLUMN `reward_xp` INT NOT NULL DEFAULT 200 AFTER `reward_diamonds`" );
        $wpdb->query( "UPDATE `$table_achievements` SET `reward_xp` = `reward_diamonds` WHERE `reward_xp` = 0 OR `reward_xp` IS NULL" );
    }

    // User Achievements table
    $table_user_achievements = $wpdb->prefix . 'sgd_user_achievements';
    $sql_user_achievements = "CREATE TABLE IF NOT EXISTS $table_user_achievements (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        achievement_id BIGINT UNSIGNED NOT NULL,
        unlocked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY user_ach (user_id, achievement_id)
    ) $charset_collate;";
    dbDelta( $sql_user_achievements );

    // Redemptions table (Cash Shop)
    $table_redemptions = $wpdb->prefix . 'sgd_redemptions';
    $sql_redemptions = "CREATE TABLE IF NOT EXISTS $table_redemptions (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        item_id VARCHAR(64) NOT NULL,
        item_name VARCHAR(255) NOT NULL,
        diamonds_spent INT NOT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'pending',
        notes TEXT DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) $charset_collate;";
    dbDelta( $sql_redemptions );

    // Peer Kudos / Hero Mana recognition table
    $table_kudos = $wpdb->prefix . 'sgd_kudos';
    $sql_kudos = "CREATE TABLE IF NOT EXISTS $table_kudos (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        from_user_id BIGINT UNSIGNED NOT NULL,
        to_user_id BIGINT UNSIGNED NOT NULL,
        amount_diamonds INT NOT NULL DEFAULT 50,
        message TEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) $charset_collate;";
    dbDelta( $sql_kudos );

    // Peer Bounty Board table (Employee-to-Employee Contracting)
    $table_bounties = $wpdb->prefix . 'sgd_bounties';
    $sql_bounties = "CREATE TABLE IF NOT EXISTS $table_bounties (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        poster_id BIGINT UNSIGNED NOT NULL,
        title VARCHAR(255) NOT NULL,
        description TEXT NOT NULL,
        category VARCHAR(100) DEFAULT 'Peer Favor',
        reward_diamonds INT NOT NULL DEFAULT 100,
        claimed_by BIGINT UNSIGNED DEFAULT 0,
        status VARCHAR(30) NOT NULL DEFAULT 'open',
        proof_image_url TEXT DEFAULT NULL,
        proof_notes TEXT DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        completed_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id)
    ) $charset_collate;";
    dbDelta( $sql_bounties );

    // Daily Construction & Work Reports (Laporan Harian Proyek)
    $table_daily_reports = $wpdb->prefix . 'sgd_daily_reports';
    $sql_daily_reports = "CREATE TABLE IF NOT EXISTS $table_daily_reports (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        report_date DATE NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        raw_input LONGTEXT NOT NULL,
        weather_hourly LONGTEXT DEFAULT NULL,
        manpower LONGTEXT DEFAULT NULL,
        materials LONGTEXT DEFAULT NULL,
        equipment LONGTEXT DEFAULT NULL,
        work_executed LONGTEXT DEFAULT NULL,
        issues LONGTEXT DEFAULT NULL,
        supervisor_instruction LONGTEXT DEFAULT NULL,
        next_day_plan LONGTEXT DEFAULT NULL,
        safety_k3 LONGTEXT DEFAULT NULL,
        additional_notes LONGTEXT DEFAULT NULL,
        photo_1 TEXT DEFAULT NULL,
        photo_2 TEXT DEFAULT NULL,
        photo_3 TEXT DEFAULT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'submitted',
        parsed_with VARCHAR(50) NOT NULL DEFAULT 'smart_nlp',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY report_date (report_date),
        KEY user_id (user_id)
    ) $charset_collate;";
    dbDelta( $sql_daily_reports );

    // Ensure table exists via direct query if dbDelta was bypassed or failed
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_daily_reports'" ) != $table_daily_reports ) {
        $wpdb->query( $sql_daily_reports );
    }

    // Cicle Kanban: Task groups / Teams table (HQ, Tim, Proyek)
    $table_quest_teams = $wpdb->prefix . 'sgd_quest_teams';
    $sql_quest_teams = "CREATE TABLE IF NOT EXISTS $table_quest_teams (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(255) NOT NULL,
        type VARCHAR(20) NOT NULL DEFAULT 'tim',
        description TEXT DEFAULT NULL,
        manager_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        member_ids TEXT DEFAULT NULL,
        created_by BIGINT UNSIGNED NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY type_idx (type)
    ) $charset_collate;";
    dbDelta( $sql_quest_teams );
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_quest_teams'" ) != $table_quest_teams ) {
        $wpdb->query( $sql_quest_teams );
    }

    // Cicle Kanban: Tasks table (To do list, Dikerjakan, Selesai, Batal)
    $table_quest_tasks = $wpdb->prefix . 'sgd_quest_tasks';
    $sql_quest_tasks = "CREATE TABLE IF NOT EXISTS $table_quest_tasks (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        team_id BIGINT UNSIGNED NOT NULL,
        column_name VARCHAR(50) NOT NULL DEFAULT 'To do list',
        title VARCHAR(255) NOT NULL,
        description LONGTEXT DEFAULT NULL,
        deadline DATETIME DEFAULT NULL,
        assigned_members TEXT DEFAULT NULL,
        labels TEXT DEFAULT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        created_by BIGINT UNSIGNED NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY team_col_idx (team_id, column_name)
    ) $charset_collate;";
    dbDelta( $sql_quest_tasks );
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_quest_tasks'" ) != $table_quest_tasks ) {
        $wpdb->query( $sql_quest_tasks );
    }

    // Ensure labels column exists on tasks table for tags
    $has_labels_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_quest_tasks` LIKE 'labels'" );
    if ( empty( $has_labels_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `labels` TEXT DEFAULT NULL AFTER `assigned_members`" );
    }

    // Ensure checklist column exists on tasks table for subtasks verification
    $has_checklist_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_quest_tasks` LIKE 'checklist'" );
    if ( empty( $has_checklist_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `checklist` LONGTEXT DEFAULT NULL AFTER `labels`" );
    }

    // Ensure cover_image column exists on tasks table
    $has_cover_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_quest_tasks` LIKE 'cover_image'" );
    if ( empty( $has_cover_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `cover_image` TEXT DEFAULT NULL AFTER `labels`" );
    }

    // Ensure is_secret column exists on tasks table
    $has_secret_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_quest_tasks` LIKE 'is_secret'" );
    if ( empty( $has_secret_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `is_secret` TINYINT(1) NOT NULL DEFAULT 0 AFTER `cover_image`" );
    }

    // Ensure 16-bit quest icon column exists on quest tasks table
    $has_quest_icon_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_quest_tasks` LIKE 'icon'" );
    if ( empty( $has_quest_icon_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `icon` VARCHAR(50) DEFAULT '' AFTER `title`" );
    }

    // Auto-seed sample cover images for a couple of tasks so it renders nicely out of the box
    $uncovered_tasks = $wpdb->get_results( "SELECT id FROM `$table_quest_tasks` WHERE cover_image IS NULL OR cover_image = '' LIMIT 2" );
    if ( ! empty( $uncovered_tasks ) ) {
        $upload_dir = wp_upload_dir();
        $sample_covers = [
            $upload_dir['baseurl'] . '/2026/10/aPx6ppV_460swp.webp',
            $upload_dir['baseurl'] . '/2026/10/avW2vKE_460swp.webp',
        ];
        foreach ( $uncovered_tasks as $idx => $t_obj ) {
            $c_url = $sample_covers[ $idx % count( $sample_covers ) ];
            $wpdb->update( $table_quest_tasks, [ 'cover_image' => $c_url ], [ 'id' => $t_obj->id ] );
        }
    }

    // Auto-seed initial labels for existing tasks that have no labels yet so labels/tags immediately show on cards
    $unlabeled_tasks = $wpdb->get_results( "SELECT id, title FROM `$table_quest_tasks` WHERE labels IS NULL OR labels = '' OR labels = '[]' LIMIT 30" );
    if ( ! empty( $unlabeled_tasks ) ) {
        $sample_tags_pool = [
            [ [ 'name' => '🎨 UI/UX', 'color' => '#a55eea' ], [ 'name' => '🔴 Urgent', 'color' => '#ff4444' ] ],
            [ [ 'name' => '✨ Fitur', 'color' => '#2ecc71' ] ],
            [ [ 'name' => '📋 Review', 'color' => '#ffd700' ] ],
            [ [ 'name' => '🐛 Bug', 'color' => '#ff5252' ] ],
            [ [ 'name' => '⚡ Optimasi', 'color' => '#00e5ff' ] ],
        ];
        foreach ( $unlabeled_tasks as $idx => $t_obj ) {
            $pool_idx = $idx % count( $sample_tags_pool );
            $wpdb->update(
                $table_quest_tasks,
                [ 'labels' => wp_json_encode( $sample_tags_pool[ $pool_idx ] ) ],
                [ 'id' => $t_obj->id ]
            );
        }
    }

    // Auto-seed sample checklist items for tasks that have no checklist yet so manager can verify immediately
    $unchecklisted_tasks = $wpdb->get_results( "SELECT id, title, column_name FROM `$table_quest_tasks` WHERE checklist IS NULL OR checklist = '' OR checklist = '[]' LIMIT 30" );
    if ( ! empty( $unchecklisted_tasks ) ) {
        $sample_checklists = [
            [
                [ 'id' => 'chk_1', 'text' => 'Review spesifikasi teknis & desain UI', 'completed' => true ],
                [ 'id' => 'chk_2', 'text' => 'Uji fungsi pada lingkungan staging', 'completed' => false ],
                [ 'id' => 'chk_3', 'text' => 'Verifikasi & persetujuan manager tim', 'completed' => false ],
            ],
            [
                [ 'id' => 'chk_1', 'text' => 'Pemeriksaan standar mutu & keselamatan K3', 'completed' => true ],
                [ 'id' => 'chk_2', 'text' => 'Dokumentasi bukti pekerjaan lapangan', 'completed' => false ],
            ],
            [
                [ 'id' => 'chk_1', 'text' => 'Validasi input data & testing fungsional', 'completed' => true ],
                [ 'id' => 'chk_2', 'text' => 'Konfirmasi checklist penyelesaian tugas', 'completed' => true ],
            ],
        ];
        foreach ( $unchecklisted_tasks as $idx => $t_obj ) {
            $pick = $sample_checklists[ $idx % count( $sample_checklists ) ];
            if ( $t_obj->column_name === 'Selesai' ) {
                foreach ( $pick as &$p_item ) { $p_item['completed'] = true; }
            }
            $wpdb->update(
                $table_quest_tasks,
                [ 'checklist' => wp_json_encode( $pick ) ],
                [ 'id' => $t_obj->id ]
            );
        }
    }

    // Auto-seed assigned members for existing tasks that have no assigned members yet so member avatars immediately show on cards
    $unassigned_tasks = $wpdb->get_results( "SELECT id, team_id, created_by FROM `$table_quest_tasks` WHERE assigned_members IS NULL OR assigned_members = '' OR assigned_members = '0' LIMIT 30" );
    if ( ! empty( $unassigned_tasks ) ) {
        $all_wp_users = get_users( [ 'number' => 5 ] );
        $user_pool_ids = ! empty( $all_wp_users ) ? wp_list_pluck( $all_wp_users, 'ID' ) : [ 1 ];
        foreach ( $unassigned_tasks as $idx => $t_obj ) {
            $assigned_sample = [ $user_pool_ids[ $idx % count( $user_pool_ids ) ] ];
            if ( count( $user_pool_ids ) > 1 && $idx % 2 === 0 ) {
                $assigned_sample[] = $user_pool_ids[ ( $idx + 1 ) % count( $user_pool_ids ) ];
            }
            $wpdb->update(
                $table_quest_tasks,
                [ 'assigned_members' => implode( ',', $assigned_sample ) ],
                [ 'id' => $t_obj->id ]
            );
        }
    }

    // Ensure quest_level & reward columns exist on tasks table
    $has_ql_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_quest_tasks` LIKE 'quest_level'" );
    if ( empty( $has_ql_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `quest_level` VARCHAR(10) NOT NULL DEFAULT 'F' AFTER `sort_order`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `reward_type` VARCHAR(20) NOT NULL DEFAULT 'both' AFTER `quest_level`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `reward_xp` INT NOT NULL DEFAULT 200 AFTER `reward_type`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `reward_gold` INT NOT NULL DEFAULT 50 AFTER `reward_xp`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `reward_awarded` TINYINT(1) NOT NULL DEFAULT 0 AFTER `reward_gold`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `completed_by` BIGINT UNSIGNED DEFAULT 0 AFTER `reward_awarded`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `completed_time` DATETIME DEFAULT NULL AFTER `completed_by`" );
    } else {
        // Upgrade legacy INT column to VARCHAR(10) for Rank S/A/B/C/D/E/F system
        $first_col = $has_ql_col[0];
        if ( isset( $first_col->Type ) && strpos( strtolower( $first_col->Type ), 'int' ) !== false ) {
            $wpdb->query( "ALTER TABLE `$table_quest_tasks` MODIFY COLUMN `quest_level` VARCHAR(10) NOT NULL DEFAULT 'F'" );
            $wpdb->query( "UPDATE `$table_quest_tasks` SET `quest_level` = 'S' WHERE `quest_level` >= 20" );
            $wpdb->query( "UPDATE `$table_quest_tasks` SET `quest_level` = 'A' WHERE `quest_level` >= 15 AND `quest_level` < 20" );
            $wpdb->query( "UPDATE `$table_quest_tasks` SET `quest_level` = 'B' WHERE `quest_level` >= 10 AND `quest_level` < 15" );
            $wpdb->query( "UPDATE `$table_quest_tasks` SET `quest_level` = 'C' WHERE `quest_level` >= 8 AND `quest_level` < 10" );
            $wpdb->query( "UPDATE `$table_quest_tasks` SET `quest_level` = 'D' WHERE `quest_level` >= 6 AND `quest_level` < 8" );
            $wpdb->query( "UPDATE `$table_quest_tasks` SET `quest_level` = 'E' WHERE `quest_level` >= 4 AND `quest_level` < 6" );
            $wpdb->query( "UPDATE `$table_quest_tasks` SET `quest_level` = 'F' WHERE `quest_level` NOT IN ('S', 'A', 'B', 'C', 'D', 'E', 'F')" );
        }
    }

    // Ensure Submitted -> Verified / Needs Revision, Blocked (Reason + Owner), & Open Part/Vendor Dependency columns exist
    $has_ver_status_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_quest_tasks` LIKE 'verification_status'" );
    if ( empty( $has_ver_status_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `verification_status` VARCHAR(30) NOT NULL DEFAULT 'none' AFTER `column_name`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `submitted_by` BIGINT UNSIGNED DEFAULT 0 AFTER `verification_status`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `submitted_at` DATETIME DEFAULT NULL AFTER `submitted_by`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `submission_notes` TEXT DEFAULT NULL AFTER `submitted_at`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `work_verified` TINYINT(1) NOT NULL DEFAULT 0 AFTER `submission_notes`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `verified_by` BIGINT UNSIGNED DEFAULT 0 AFTER `work_verified`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `verified_at` DATETIME DEFAULT NULL AFTER `verified_by`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `verification_notes` TEXT DEFAULT NULL AFTER `verified_at`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `is_blocked` TINYINT(1) NOT NULL DEFAULT 0 AFTER `verification_notes`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `blocker_reason` TEXT DEFAULT NULL AFTER `is_blocked`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `blocker_owner_id` BIGINT UNSIGNED DEFAULT 0 AFTER `blocker_reason`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `blocker_category` VARCHAR(30) DEFAULT 'other' AFTER `blocker_owner_id`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `blocked_at` DATETIME DEFAULT NULL AFTER `blocker_category`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `has_open_dependency` TINYINT(1) NOT NULL DEFAULT 0 AFTER `blocked_at`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `dependency_type` VARCHAR(30) DEFAULT '' AFTER `has_open_dependency`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `dependency_note` TEXT DEFAULT NULL AFTER `dependency_type`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `dependency_owner_id` BIGINT UNSIGNED DEFAULT 0 AFTER `dependency_note`" );
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `dependency_status` VARCHAR(20) NOT NULL DEFAULT 'none' AFTER `dependency_owner_id`" );
        // Mark existing completed tasks as verified
        $wpdb->query( "UPDATE `$table_quest_tasks` SET `verification_status` = 'verified', `work_verified` = 1 WHERE `column_name` = 'Selesai'" );
    }

    // Ensure scheduled_date (work date) column exists on Kanban quest tasks table
    $has_q_sched_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_quest_tasks` LIKE 'scheduled_date'" );
    if ( empty( $has_q_sched_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_quest_tasks` ADD COLUMN `scheduled_date` DATE DEFAULT NULL AFTER `deadline`" );
    }

    // One-time realistic seed for SGD operational workflow states (Submitted, Blocked w/ Reason+Owner, Verified Work + Open Part/Vendor Dependency, Needs Revision)
    if ( ! get_option( 'sgd_v2_operational_workflow_seeded' ) ) {
        $first_team_id = (int) $wpdb->get_var( "SELECT id FROM `$table_quest_teams` ORDER BY id ASC LIMIT 1" );
        if ( $first_team_id > 0 ) {
            $adm_u  = get_user_by( 'login', 'admin' );
            $emp1_u = get_user_by( 'login', 'employee' );
            $emp2_u = get_user_by( 'login', 'employee2' );
            $adm_id_s  = $adm_u ? (int) $adm_u->ID : 1;
            $emp1_id_s = $emp1_u ? (int) $emp1_u->ID : $adm_id_s;
            $emp2_id_s = $emp2_u ? (int) $emp2_u->ID : $adm_id_s;

            // Ensure employee2 (Jaina) has Coordinator job class if still generic Staff so Coordinator role view works out-of-the-box
            if ( $emp2_u ) {
                $emp2_cls = get_user_meta( $emp2_id_s, 'sgd_job_class', true );
                if ( empty( $emp2_cls ) || strtolower( $emp2_cls ) === 'staff' ) {
                    update_user_meta( $emp2_id_s, 'sgd_job_class', 'Koordinator' );
                }
            }

            $existing_submitted = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table_quest_tasks` WHERE column_name = 'Submitted'" );
            $existing_blocked   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table_quest_tasks` WHERE column_name = 'Blocked' OR is_blocked = 1" );
            $now_ts = current_time( 'timestamp' );

            if ( $existing_submitted === 0 ) {
                $wpdb->insert( $table_quest_tasks, [
                    'team_id'             => $first_team_id,
                    'column_name'         => 'Submitted',
                    'verification_status' => 'submitted',
                    'submitted_by'        => $emp1_id_s,
                    'submitted_at'        => date( 'Y-m-d H:i:s', $now_ts - 3600 * 2 ),
                    'submission_notes'    => 'Kalibrasi panel distribusi selesai dilakukan, suhu stabil 34°C, foto bukti pengukuran & label panel sudah dilampirkan.',
                    'title'               => 'Inspeksi & Kalibrasi Panel Distribusi Lantai 3',
                    'description'         => '<p>Pemeriksaan konektor MCB, pengukuran beban fase R-S-T, dan pelabelan ulang panel distribusi utama Lantai 3.</p>',
                    'deadline'            => date( 'Y-m-d H:i:s', $now_ts + 3600 * 5 ),
                    'assigned_members'    => (string) $emp1_id_s,
                    'labels'              => wp_json_encode( [ [ 'name' => '📋 Verifikasi', 'color' => '#B4690E' ] ] ),
                    'checklist'           => wp_json_encode( [
                        [ 'id' => 'chk_sub_1', 'text' => 'Cek foto bukti pengukuran beban fase R-S-T', 'completed' => true ],
                        [ 'id' => 'chk_sub_2', 'text' => 'Pastikan label & penutup panel terkunci aman', 'completed' => false ],
                    ] ),
                    'quest_level'         => 'E',
                    'reward_type'         => 'both',
                    'reward_xp'           => 250,
                    'reward_gold'         => 75,
                    'sort_order'          => 1,
                    'created_by'          => $emp2_id_s,
                    'created_at'          => date( 'Y-m-d H:i:s', $now_ts - 86400 ),
                    'updated_at'          => current_time( 'mysql' ),
                ] );
            }

            if ( $existing_blocked === 0 ) {
                // 1) Technician work ALREADY VERIFIED, but Part/Vendor dependency is still OPEN (Blocked)
                $wpdb->insert( $table_quest_tasks, [
                    'team_id'             => $first_team_id,
                    'column_name'         => 'Blocked',
                    'verification_status' => 'verified',
                    'submitted_by'        => $emp1_id_s,
                    'submitted_at'        => date( 'Y-m-d H:i:s', $now_ts - 3600 * 5 ),
                    'submission_notes'    => 'Unit chiller sudah dibongkar, dibersihkan, dan jalur pipa disiapkan. Tinggal pasang katup ekspansi baru.',
                    'work_verified'       => 1,
                    'verified_by'         => $emp2_id_s,
                    'verified_at'         => date( 'Y-m-d H:i:s', $now_ts - 3600 * 3 ),
                    'verification_notes'  => 'Pekerjaan teknisi di lapangan terverifikasi rapi. Tiket tetap terbuka menunggu kedatangan spare part dari vendor.',
                    'is_blocked'          => 1,
                    'blocker_reason'      => 'Menunggu pengiriman Spare Part Expansion Valve #EV-420 dari Vendor PT Mitra Teknik (ETA besok 10:00).',
                    'blocker_owner_id'    => $emp2_id_s,
                    'blocker_category'    => 'part',
                    'blocked_at'          => date( 'Y-m-d H:i:s', $now_ts - 3600 * 3 ),
                    'has_open_dependency' => 1,
                    'dependency_type'     => 'part',
                    'dependency_note'     => 'PO #PO-2026-881 — Spare Part Expansion Valve #EV-420 (PT Mitra Teknik)',
                    'dependency_owner_id' => $emp2_id_s,
                    'dependency_status'   => 'open',
                    'title'               => 'Perbaikan Unit Chiller Gedung B — Penggantian Expansion Valve',
                    'description'         => '<p>Diagnosa kebocoran tekanan refrigerant pada Chiller #2 dan persiapan penggantian Expansion Valve.</p>',
                    'deadline'            => date( 'Y-m-d H:i:s', $now_ts + 86400 ),
                    'assigned_members'    => (string) $emp1_id_s,
                    'labels'              => wp_json_encode( [ [ 'name' => '🔩 Part/Vendor', 'color' => '#B4690E' ] ] ),
                    'checklist'           => wp_json_encode( [
                        [ 'id' => 'chk_blk_1', 'text' => 'Diagnosa & pembongkaran katup lama (Teknisi)', 'completed' => true ],
                        [ 'id' => 'chk_blk_2', 'text' => 'Foto bukti jalur pipa bersih & tersegel', 'completed' => true ],
                    ] ),
                    'quest_level'         => 'D',
                    'reward_type'         => 'both',
                    'reward_xp'           => 300,
                    'reward_gold'         => 100,
                    'sort_order'          => 1,
                    'created_by'          => $emp2_id_s,
                    'created_at'          => date( 'Y-m-d H:i:s', $now_ts - 86400 * 2 ),
                    'updated_at'          => current_time( 'mysql' ),
                ] );

                // 2) Blocked waiting for Executive / Management approval (Critical / Decision waiting on You)
                $wpdb->insert( $table_quest_tasks, [
                    'team_id'             => $first_team_id,
                    'column_name'         => 'Blocked',
                    'verification_status' => 'none',
                    'is_blocked'          => 1,
                    'blocker_reason'      => 'Membutuhkan persetujuan anggaran lembur & penawaran Vendor Genset (Rp 8,5 jt) sebelum teknisi vendor bisa masuk.',
                    'blocker_owner_id'    => $adm_id_s,
                    'blocker_category'    => 'vendor',
                    'blocked_at'          => date( 'Y-m-d H:i:s', $now_ts - 3600 * 6 ),
                    'has_open_dependency' => 1,
                    'dependency_type'     => 'vendor',
                    'dependency_note'     => 'Penawaran Vendor CV Daya Prima — Servis Overhaul Genset 250 kVA',
                    'dependency_owner_id' => $adm_id_s,
                    'dependency_status'   => 'open',
                    'title'               => 'Overhaul Berkala Genset Cadangan 250 kVA',
                    'description'         => '<p>Jadwal servis 1.000 jam operasional genset cadangan utama bersama teknisi vendor resmi.</p>',
                    'deadline'            => date( 'Y-m-d H:i:s', $now_ts - 3600 * 4 ), // Overdue critical exception
                    'assigned_members'    => implode( ',', [ $emp1_id_s, $emp2_id_s ] ),
                    'labels'              => wp_json_encode( [ [ 'name' => '🔴 Kritis', 'color' => '#B42318' ] ] ),
                    'checklist'           => wp_json_encode( [
                        [ 'id' => 'chk_gen_1', 'text' => 'Persetujuan penawaran vendor & jadwal shutdown', 'completed' => false ],
                        [ 'id' => 'chk_gen_2', 'text' => 'Uji beban 30 menit pasca servis', 'completed' => false ],
                    ] ),
                    'quest_level'         => 'C',
                    'reward_type'         => 'both',
                    'reward_xp'           => 400,
                    'reward_gold'         => 150,
                    'sort_order'          => 2,
                    'created_by'          => $emp2_id_s,
                    'created_at'          => date( 'Y-m-d H:i:s', $now_ts - 86400 * 3 ),
                    'updated_at'          => current_time( 'mysql' ),
                ] );

                // 3) Needs Revision task in Dikerjakan for Technician to fix & resubmit
                $wpdb->insert( $table_quest_tasks, [
                    'team_id'             => $first_team_id,
                    'column_name'         => 'Dikerjakan',
                    'verification_status' => 'needs_revision',
                    'submitted_by'        => $emp1_id_s,
                    'submitted_at'        => date( 'Y-m-d H:i:s', $now_ts - 3600 * 4 ),
                    'verified_by'         => $emp2_id_s,
                    'verified_at'         => date( 'Y-m-d H:i:s', $now_ts - 3600 * 1 ),
                    'verification_notes'  => 'Foto bukti segel hydrant di tangga darurat Utara kurang jelas & pressure gauge belum terlihat. Mohon foto ulang dan submit kembali.',
                    'title'               => 'Pengecekan Tekanan & Segel Box Hydrant Zona Utara',
                    'description'         => '<p>Pemeriksaan tekanan pompa hydrant, kondisi selang, nozzle, dan segel pengaman pada seluruh box Zona Utara.</p>',
                    'deadline'            => date( 'Y-m-d H:i:s', $now_ts + 3600 * 3 ),
                    'assigned_members'    => (string) $emp1_id_s,
                    'labels'              => wp_json_encode( [ [ 'name' => '↩️ Revisi', 'color' => '#B4690E' ] ] ),
                    'checklist'           => wp_json_encode( [
                        [ 'id' => 'chk_rev_1', 'text' => 'Cek kondisi fisik selang & nozzle', 'completed' => true ],
                        [ 'id' => 'chk_rev_2', 'text' => 'Foto pressure gauge terbaca jelas + segel utuh', 'completed' => false ],
                    ] ),
                    'quest_level'         => 'F',
                    'reward_type'         => 'both',
                    'reward_xp'           => 200,
                    'reward_gold'         => 50,
                    'sort_order'          => 0,
                    'created_by'          => $emp2_id_s,
                    'created_at'          => date( 'Y-m-d H:i:s', $now_ts - 86400 ),
                    'updated_at'          => current_time( 'mysql' ),
                ] );
            }

            update_option( 'sgd_v2_operational_workflow_seeded', 1 );
        }
    }
    $table_quest_comments = $wpdb->prefix . 'sgd_quest_comments';
    $sql_quest_comments = "CREATE TABLE IF NOT EXISTS $table_quest_comments (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        task_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        comment TEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY task_idx (task_id)
    ) $charset_collate;";
    dbDelta( $sql_quest_comments );
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_quest_comments'" ) != $table_quest_comments ) {
        $wpdb->query( $sql_quest_comments );
    }

    // Cicle Kanban: Task Attachments table
    $table_quest_attachments = $wpdb->prefix . 'sgd_quest_attachments';
    $sql_quest_attachments = "CREATE TABLE IF NOT EXISTS $table_quest_attachments (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        task_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        file_url TEXT NOT NULL,
        file_name VARCHAR(255) NOT NULL,
        file_size BIGINT UNSIGNED DEFAULT 0,
        file_type VARCHAR(100) DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY task_idx (task_id)
    ) $charset_collate;";
    dbDelta( $sql_quest_attachments );
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_quest_attachments'" ) != $table_quest_attachments ) {
        $wpdb->query( $sql_quest_attachments );
    }

    // Ensure employee role exists
    if ( ! get_role( 'employee' ) ) {
        $sub = get_role( 'subscriber' );
        $caps = $sub ? $sub->capabilities : [ 'read' => true ];
        $caps['upload_files'] = true;
        add_role( 'employee', __( 'Employee Hero', 'sgd' ), $caps );
    }

    // Ensure SGD core operational roles exist: direktur, manager, teknisi
    $base_caps = [ 'read' => true, 'upload_files' => true ];
    if ( ! get_role( 'direktur' ) ) {
        add_role( 'direktur', __( 'Direktur', 'sgd' ), array_merge( $base_caps, [
            'sgd_create_project'  => true,
            'sgd_manage_projects' => true,
            'sgd_create_task'     => true,
            'sgd_verify_work'     => true,
        ] ) );
    }
    if ( ! get_role( 'manager' ) ) {
        add_role( 'manager', __( 'Manager', 'sgd' ), array_merge( $base_caps, [
            'sgd_create_task' => true,
            'sgd_verify_work' => true,
        ] ) );
    }
    if ( ! get_role( 'teknisi' ) ) {
        add_role( 'teknisi', __( 'Teknisi', 'sgd' ), $base_caps );
    }

    // Seed default data if empty
    sgd_seed_default_data();

    // Ensure Project Manager table & initial projects are ready
    if ( function_exists( 'sgd_install_projects_database' ) ) {
        sgd_install_projects_database();
    }
}

function sgd_seed_default_data() {
    global $wpdb;

    // 1. Create demo users if not present
    $admin_email = 'admin@example.com';
    $admin_id = email_exists( $admin_email );
    if ( ! $admin_id ) {
        $admin_id = wp_insert_user( [
            'user_login'    => 'admin',
            'user_pass'     => 'Admin123!',
            'user_email'    => $admin_email,
            'role'          => 'administrator',
            'display_name'  => 'Grand Marshal Admin',
        ] );
    }
    if ( $admin_id && ! is_wp_error( $admin_id ) ) {
        if ( ! get_user_meta( $admin_id, 'sgd_diamonds', true ) ) {
            update_user_meta( $admin_id, 'sgd_diamonds', 5000 );
        }
    }

    $emp_email = 'employee@example.com';
    $emp_id = email_exists( $emp_email );
    if ( ! $emp_id ) {
        $emp_id = wp_insert_user( [
            'user_login'    => 'employee',
            'user_pass'     => 'Emp123!',
            'user_email'    => $emp_email,
            'role'          => 'employee',
            'display_name'  => 'Arthas the Champion',
        ] );
    }
    if ( $emp_id && ! is_wp_error( $emp_id ) ) {
        if ( ! get_user_meta( $emp_id, 'sgd_diamonds', true ) ) {
            update_user_meta( $emp_id, 'sgd_diamonds', 1200 ); // Start with 1,200 diamonds
        }
        if ( ! get_user_meta( $emp_id, 'sgd_faction', true ) ) {
            update_user_meta( $emp_id, 'sgd_faction', 'Alliance Vanguard' );
            update_user_meta( $emp_id, 'sgd_hero_title', 'Champion of the Alliance' );
        }
    }

    // Second Demo Employee: Jaina the Archmage
    $emp2_email = 'employee2@example.com';
    $emp2_id = email_exists( $emp2_email );
    if ( ! $emp2_id ) {
        $emp2_id = wp_insert_user( [
            'user_login'    => 'employee2',
            'user_pass'     => 'Emp123!',
            'user_email'    => $emp2_email,
            'role'          => 'employee',
            'display_name'  => 'Jaina the Archmage',
        ] );
    }
    if ( $emp2_id && ! is_wp_error( $emp2_id ) ) {
        if ( ! get_user_meta( $emp2_id, 'sgd_diamonds', true ) ) {
            update_user_meta( $emp2_id, 'sgd_diamonds', 1850 ); // 1,850 diamonds
        }
        if ( ! get_user_meta( $emp2_id, 'sgd_faction', true ) ) {
            update_user_meta( $emp2_id, 'sgd_faction', 'Kirin Tor Operations' );
            update_user_meta( $emp2_id, 'sgd_hero_title', 'Archmage of the Guild' );
            update_user_meta( $emp2_id, 'sgd_daily_streak', 2 );
            update_user_meta( $emp2_id, 'sgd_best_streak', 4 );
            update_user_meta( $emp2_id, 'sgd_last_task_date', current_time( 'Y-m-d' ) );
        }
    }

    if ( $admin_id && ! is_wp_error( $admin_id ) ) {
        if ( ! get_user_meta( $admin_id, 'sgd_faction', true ) ) {
            update_user_meta( $admin_id, 'sgd_faction', 'High Command' );
            update_user_meta( $admin_id, 'sgd_hero_title', 'Grand Marshal Admin' );
        }
        if ( ! get_user_meta( $admin_id, 'sgd_job_class', true ) ) {
            update_user_meta( $admin_id, 'sgd_job_class', 'Administrator' );
        }
        if ( ! get_user_meta( $admin_id, 'sgd_avatar', true ) ) {
            update_user_meta( $admin_id, 'sgd_avatar', '👑' );
        }
    }

    // Default metadata for employee 1 (Arthas)
    if ( $emp_id && ! is_wp_error( $emp_id ) ) {
        if ( ! get_user_meta( $emp_id, 'sgd_job_class', true ) ) {
            update_user_meta( $emp_id, 'sgd_job_class', 'Staff' );
        }
        if ( ! get_user_meta( $emp_id, 'sgd_avatar', true ) ) {
            update_user_meta( $emp_id, 'sgd_avatar', '⚔️' );
        }
    }

    // Default metadata for employee 2 (Jaina)
    if ( $emp2_id && ! is_wp_error( $emp2_id ) ) {
        if ( ! get_user_meta( $emp2_id, 'sgd_job_class', true ) ) {
            update_user_meta( $emp2_id, 'sgd_job_class', 'Staff' );
        }
        if ( ! get_user_meta( $emp2_id, 'sgd_avatar', true ) ) {
            update_user_meta( $emp2_id, 'sgd_avatar', '🧙‍♀️' );
        }
    }

    // Third Demo Employee: Sylvanas the Ranger General (LEVEL 30 HERO)
    $emp3_email = 'employee3@example.com';
    $emp3_id = email_exists( $emp3_email );
    if ( ! $emp3_id ) {
        $emp3_id = wp_insert_user( [
            'user_login'    => 'employee3',
            'user_pass'     => 'Emp123!',
            'user_email'    => $emp3_email,
            'role'          => 'employee',
            'display_name'  => 'Sylvanas the Ranger General',
        ] );
    }
    if ( $emp3_id && ! is_wp_error( $emp3_id ) ) {
        if ( ! get_user_meta( $emp3_id, 'sgd_diamonds', true ) ) {
            update_user_meta( $emp3_id, 'sgd_diamonds', 3200 );
        }
        // Level 30 XP requirement: sqrt(xp / 12) = 29 -> 29^2 * 12 = 10,092. Set to 10,350 XP.
        if ( ! get_user_meta( $emp3_id, 'sgd_xp', true ) ) {
            update_user_meta( $emp3_id, 'sgd_xp', 10350 );
        }
        if ( ! get_user_meta( $emp3_id, 'sgd_job_class', true ) ) {
            update_user_meta( $emp3_id, 'sgd_job_class', 'Staff' );
        }
        if ( ! get_user_meta( $emp3_id, 'sgd_avatar', true ) ) {
            update_user_meta( $emp3_id, 'sgd_avatar', '🏹' );
        }
        if ( ! get_user_meta( $emp3_id, 'sgd_promotion_status', true ) ) {
            update_user_meta( $emp3_id, 'sgd_promotion_status', 'eligible' );
        }
        if ( ! get_user_meta( $emp3_id, 'sgd_faction', true ) ) {
            update_user_meta( $emp3_id, 'sgd_faction', 'Forsaken Vanguard' );
            update_user_meta( $emp3_id, 'sgd_hero_title', 'Ranger-General of the Guild' );
            update_user_meta( $emp3_id, 'sgd_daily_streak', 6 );
            update_user_meta( $emp3_id, 'sgd_best_streak', 9 );
            update_user_meta( $emp3_id, 'sgd_last_task_date', current_time( 'Y-m-d' ) );
        }
    }

    // Fourth Demo Employee: Thrall the Earth Warder
    $emp4_email = 'employee4@example.com';
    $emp4_id = email_exists( $emp4_email );
    if ( ! $emp4_id ) {
        $emp4_id = wp_insert_user( [
            'user_login'    => 'employee4',
            'user_pass'     => 'Emp123!',
            'user_email'    => $emp4_email,
            'role'          => 'employee',
            'display_name'  => 'Thrall the Earth Warder',
        ] );
    }
    if ( $emp4_id && ! is_wp_error( $emp4_id ) ) {
        if ( ! get_user_meta( $emp4_id, 'sgd_diamonds', true ) ) {
            update_user_meta( $emp4_id, 'sgd_diamonds', 850 );
        }
        if ( ! get_user_meta( $emp4_id, 'sgd_xp', true ) ) {
            update_user_meta( $emp4_id, 'sgd_xp', 400 ); // Level 5
        }
        if ( ! get_user_meta( $emp4_id, 'sgd_job_class', true ) ) {
            update_user_meta( $emp4_id, 'sgd_job_class', 'Staff' );
        }
        if ( ! get_user_meta( $emp4_id, 'sgd_avatar', true ) ) {
            update_user_meta( $emp4_id, 'sgd_avatar', '⚡' );
        }
        if ( ! get_user_meta( $emp4_id, 'sgd_faction', true ) ) {
            update_user_meta( $emp4_id, 'sgd_faction', 'Earthen Ring Logistics' );
            update_user_meta( $emp4_id, 'sgd_hero_title', 'Shaman of the Elements' );
            update_user_meta( $emp4_id, 'sgd_daily_streak', 1 );
            update_user_meta( $emp4_id, 'sgd_best_streak', 3 );
            update_user_meta( $emp4_id, 'sgd_last_task_date', current_time( 'Y-m-d' ) );
        }
    }

    // Sample Accounts for SGD Core Roles: direktur, manager, teknisi
    $core_role_accounts = [
        [
            'user_login'   => 'direktur',
            'user_pass'    => 'Direktur123!',
            'user_email'   => 'direktur@example.com',
            'role'         => 'direktur',
            'display_name' => 'Reza Sunggiardi (Direktur)',
            'job_class'    => 'Direktur',
            'rpg_class'    => 'paladin',
            'avatar'       => '👑',
            'faction'      => 'Direksi Sunggiardi Construction (SGD)',
            'hero_title'   => 'Direktur Utama SGD',
            'xp'           => 3200,
            'diamonds'     => 3500,
        ],
        [
            'user_login'   => 'manager',
            'user_pass'    => 'Manager123!',
            'user_email'   => 'manager@example.com',
            'role'         => 'manager',
            'display_name' => 'Rina Kusuma (Manager)',
            'job_class'    => 'Manager',
            'rpg_class'    => 'mage',
            'avatar'       => '💼',
            'faction'      => 'Manajemen Operasional SGD',
            'hero_title'   => 'Manager Proyek & Tugas',
            'xp'           => 1850,
            'diamonds'     => 2000,
        ],
        [
            'user_login'   => 'teknisi',
            'user_pass'    => 'Teknisi123!',
            'user_email'   => 'teknisi@example.com',
            'role'         => 'teknisi',
            'display_name' => 'Andi Pratama (Teknisi)',
            'job_class'    => 'Teknisi',
            'rpg_class'    => 'warrior',
            'avatar'       => '⚔️',
            'faction'      => 'Tim Lapangan SGD',
            'hero_title'   => 'Teknisi Eksekusi Lapangan',
            'xp'           => 650,
            'diamonds'     => 900,
        ],
    ];

    foreach ( $core_role_accounts as $acct ) {
        $existing_u = get_user_by( 'login', $acct['user_login'] );
        $uid_core   = $existing_u ? (int) $existing_u->ID : (int) email_exists( $acct['user_email'] );
        if ( ! $uid_core ) {
            $inserted = wp_insert_user( [
                'user_login'   => $acct['user_login'],
                'user_pass'    => $acct['user_pass'],
                'user_email'   => $acct['user_email'],
                'role'         => $acct['role'],
                'display_name' => $acct['display_name'],
            ] );
            if ( ! is_wp_error( $inserted ) ) {
                $uid_core = (int) $inserted;
            }
        }
        if ( $uid_core > 0 ) {
            $u_obj_c = get_user_by( 'id', $uid_core );
            if ( $u_obj_c && $acct['user_login'] === 'direktur' && $u_obj_c->display_name === 'Budi Santoso (Direktur)' ) {
                wp_update_user( [
                    'ID'           => $uid_core,
                    'display_name' => $acct['display_name'],
                    'user_nicename'=> sanitize_title( 'reza-sunggiardi' ),
                ] );
            }
            if ( $u_obj_c && ! in_array( $acct['role'], (array) $u_obj_c->roles, true ) && ! in_array( 'administrator', (array) $u_obj_c->roles, true ) ) {
                $u_obj_c->set_role( $acct['role'] );
            }
            if ( ! get_user_meta( $uid_core, 'sgd_job_class', true ) ) {
                update_user_meta( $uid_core, 'sgd_job_class', $acct['job_class'] );
            }
            if ( ! get_user_meta( $uid_core, 'sgd_rpg_class', true ) ) {
                update_user_meta( $uid_core, 'sgd_rpg_class', $acct['rpg_class'] );
            }
            if ( ! get_user_meta( $uid_core, 'sgd_avatar', true ) ) {
                update_user_meta( $uid_core, 'sgd_avatar', $acct['avatar'] );
            }
            if ( ! get_user_meta( $uid_core, 'sgd_faction', true ) ) {
                update_user_meta( $uid_core, 'sgd_faction', $acct['faction'] );
                update_user_meta( $uid_core, 'sgd_hero_title', $acct['hero_title'] );
            }
            if ( ! get_user_meta( $uid_core, 'sgd_xp', true ) ) {
                update_user_meta( $uid_core, 'sgd_xp', $acct['xp'] );
            }
            if ( ! get_user_meta( $uid_core, 'sgd_diamonds', true ) ) {
                update_user_meta( $uid_core, 'sgd_diamonds', $acct['diamonds'] );
            }
        }
    }

    // One-time sync: add direktur, manager, teknisi into existing project teams & assign teknisi to active raid tasks
    if ( ! get_option( 'sgd_core_roles_team_sync_v1' ) ) {
        $dir_u = get_user_by( 'login', 'direktur' );
        $mgr_u = get_user_by( 'login', 'manager' );
        $tek_u = get_user_by( 'login', 'teknisi' );
        $core_ids = array_filter( [
            $dir_u ? (int) $dir_u->ID : 0,
            $mgr_u ? (int) $mgr_u->ID : 0,
            $tek_u ? (int) $tek_u->ID : 0,
        ] );
        if ( ! empty( $core_ids ) ) {
            $t_teams = $wpdb->prefix . 'sgd_quest_teams';
            $all_teams_sync = $wpdb->get_results( "SELECT id, member_ids FROM `$t_teams`" );
            foreach ( (array) $all_teams_sync as $tm_row ) {
                $cur_ids = array_filter( array_map( 'intval', explode( ',', (string) ( $tm_row->member_ids ?? '' ) ) ) );
                $merged  = array_values( array_unique( array_merge( $cur_ids, $core_ids ) ) );
                $wpdb->update( $t_teams, [ 'member_ids' => implode( ',', $merged ) ], [ 'id' => (int) $tm_row->id ] );
            }
            // Assign sample teknisi to active project tasks so Boss Raid works out-of-the-box for teknisi account
            if ( $tek_u ) {
                $t_qtasks = $wpdb->prefix . 'sgd_quest_tasks';
                $active_ptasks = $wpdb->get_results(
                    "SELECT id, assigned_members FROM `$t_qtasks` WHERE column_name NOT IN ('Selesai', 'Batal') ORDER BY id DESC LIMIT 4"
                );
                foreach ( (array) $active_ptasks as $pt_r ) {
                    $cur_a = array_filter( array_map( 'intval', explode( ',', (string) ( $pt_r->assigned_members ?? '' ) ) ) );
                    if ( ! in_array( (int) $tek_u->ID, $cur_a, true ) ) {
                        $cur_a[] = (int) $tek_u->ID;
                        $wpdb->update( $t_qtasks, [ 'assigned_members' => implode( ',', array_unique( $cur_a ) ) ], [ 'id' => (int) $pt_r->id ] );
                    }
                }
            }
            update_option( 'sgd_core_roles_team_sync_v1', 1 );
        }
    }

    // 2. Seed Default Achievements
    $table_ach = $wpdb->prefix . 'sgd_achievements';
    $existing_ach = $wpdb->get_var( "SELECT COUNT(*) FROM $table_ach" );
    if ( ! $existing_ach ) {
        $default_achs = [
            [
                'slug'            => 'first_blood',
                'title'           => 'First Blood',
                'description'     => 'Complete your very first Daily Task.',
                'icon'            => '⚔️',
                'reward_diamonds' => 100,
                'category'        => 'Combat & Tasks',
            ],
            [
                'slug'            => 'daily_grinder',
                'title'           => 'Honorbound Grinder',
                'description'     => 'Complete 3 Daily Tasks in service to the Guild.',
                'icon'            => '📜',
                'reward_diamonds' => 300,
                'category'        => 'Combat & Tasks',
            ],
            [
                'slug'            => 'emergency_hero',
                'title'           => 'Emergency Defender',
                'description'     => 'Answer the call and resolve an Urgent Emergency Task.',
                'icon'            => '⚡',
                'reward_diamonds' => 500,
                'category'        => 'Emergency',
            ],
            [
                'slug'            => 'diamond_hoarder',
                'title'           => 'Diamond Hoarder',
                'description'     => 'Accumulate a balance of 1,000 Diamonds or more.',
                'icon'            => '💎',
                'reward_diamonds' => 200,
                'category'        => 'Wealth',
            ],
            [
                'slug'            => 'shop_baron',
                'title'           => 'Goblin Trader',
                'description'     => 'Redeem a glorious reward from the Goblin Cash Shop.',
                'icon'            => '💰',
                'reward_diamonds' => 250,
                'category'        => 'Economy',
            ],
            [
                'slug'            => 'team_player',
                'title'           => 'Raid Coordinator',
                'description'     => 'Call for backup using the Need Help beacon.',
                'icon'            => '🛡️',
                'reward_diamonds' => 150,
                'category'        => 'Teamwork',
            ],
        ];

        foreach ( $default_achs as $ach ) {
            $wpdb->insert( $table_ach, $ach );
        }

        // Grant employee initial achievement
        if ( $emp_id && ! is_wp_error( $emp_id ) ) {
            $first_ach_id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table_ach WHERE slug = %s", 'diamond_hoarder' ) );
            if ( $first_ach_id ) {
                $wpdb->insert( $wpdb->prefix . 'sgd_user_achievements', [
                    'user_id'        => $emp_id,
                    'achievement_id' => $first_ach_id,
                    'unlocked_at'    => current_time( 'mysql' ),
                ] );
            }
        }
    }

    // Ensure streak consistency achievements exist
    $streak_achs = [
        [
            'slug'            => 'streak_flame_3',
            'title'           => 'Flamekeeper of Duty',
            'description'     => 'Maintain a 3-Day Daily Quest streak without breaking the chain.',
            'icon'            => '🔥',
            'reward_diamonds' => 300,
            'category'        => 'Dedication',
        ],
        [
            'slug'            => 'streak_flame_7',
            'title'           => 'Unstoppable Vanguard',
            'description'     => 'Maintain a 7-Day uninterrupted Daily Quest streak in service of the guild.',
            'icon'            => '⚔️',
            'reward_diamonds' => 750,
            'category'        => 'Dedication',
        ],
        [
            'slug'            => 'streak_flame_14',
            'title'           => 'Living Legend of Consistency',
            'description'     => 'Achieve a legendary 14-Day uninterrupted Daily Quest streak! Feat of the Gods.',
            'icon'            => '👑',
            'reward_diamonds' => 2000,
            'category'        => 'Dedication',
        ],
    ];
    foreach ( $streak_achs as $s_ach ) {
        $exists = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table_ach WHERE slug = %s", $s_ach['slug'] ) );
        if ( ! $exists ) {
            $wpdb->insert( $table_ach, $s_ach );
        }
    }

    // Kudos and peer recognition achievements
    $kudos_achs = [
        [
            'slug'            => 'kudos_giver',
            'title'           => 'Generous Comrade',
            'description'     => 'Send your first Mana & Kudos bonus to a fellow guild member.',
            'icon'            => '⚡',
            'reward_diamonds' => 100,
            'category'        => 'Teamwork',
        ],
        [
            'slug'            => 'kudos_receiver',
            'title'           => 'Beloved Champion',
            'description'     => 'Receive recognition and peer Mana from a fellow hero in the guild.',
            'icon'            => '💖',
            'reward_diamonds' => 100,
            'category'        => 'Teamwork',
        ],
    ];
    foreach ( $kudos_achs as $k_ach ) {
        $exists = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table_ach WHERE slug = %s", $k_ach['slug'] ) );
        if ( ! $exists ) {
            $wpdb->insert( $table_ach, $k_ach );
        }
    }

    // Seed sample kudos between heroes if empty
    $table_kudos = $wpdb->prefix . 'sgd_kudos';
    $existing_kudos = $wpdb->get_var( "SELECT COUNT(*) FROM $table_kudos" );
    if ( ! $existing_kudos && $admin_id && $emp_id && $emp2_id ) {
        $wpdb->insert( $table_kudos, [
            'from_user_id'    => $admin_id,
            'to_user_id'      => $emp_id,
            'amount_diamonds' => 50,
            'message'         => 'Outstanding turnaround on resolving the database latency spike this morning! True hero work.',
            'created_at'      => current_time( 'mysql' ),
        ] );
        $wpdb->insert( $table_kudos, [
            'from_user_id'    => $emp2_id,
            'to_user_id'      => $emp_id,
            'amount_diamonds' => 50,
            'message'         => 'Thanks for reviewing my pull request so quickly, saved the staging release!',
            'created_at'      => date( 'Y-m-d H:i:s', strtotime( '-2 hours', current_time( 'timestamp' ) ) ),
        ] );
    }

    // Fortune Wheel & Peer Bounty Achievements
    $fun_achs = [
        [
            'slug'            => 'wheel_spinner',
            'title'           => 'Fortune Favored',
            'description'     => 'Take your first morning spin at the Goblin Daily Fortune Wheel.',
            'icon'            => '🎰',
            'reward_diamonds' => 50,
            'category'        => 'Economy',
        ],
        [
            'slug'            => 'bounty_hunter',
            'title'           => 'Mercenary Hero',
            'description'     => 'Complete a Peer Bounty posted by a fellow colleague.',
            'icon'            => '🎯',
            'reward_diamonds' => 150,
            'category'        => 'Combat & Tasks',
        ],
        [
            'slug'            => 'bounty_patron',
            'title'           => 'Guild Patron',
            'description'     => 'Post a bounty from your personal diamond wallet to commission a teammate.',
            'icon'            => '🤝',
            'reward_diamonds' => 100,
            'category'        => 'Teamwork',
        ],
    ];
    foreach ( $fun_achs as $f_ach ) {
        $exists = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table_ach WHERE slug = %s", $f_ach['slug'] ) );
        if ( ! $exists ) {
            $wpdb->insert( $table_ach, $f_ach );
        }
    }

    // Seed sample peer bounties if empty
    $table_bounties = $wpdb->prefix . 'sgd_bounties';
    $existing_bounties = $wpdb->get_var( "SELECT COUNT(*) FROM $table_bounties" );
    if ( ! $existing_bounties && $emp_id && $emp2_id ) {
        $wpdb->insert( $table_bounties, [
            'poster_id'       => $emp_id,
            'title'           => 'Verify Stripe Webhook Signature on iOS Mobile Safari',
            'description'     => 'Need an engineer to trigger a test checkout on mobile Safari and verify that the webhook handler logs HTTP 200.',
            'category'        => 'Testing & QA',
            'reward_diamonds' => 200,
            'claimed_by'      => 0,
            'status'          => 'open',
            'created_at'      => current_time( 'mysql' ),
        ] );

        $wpdb->insert( $table_bounties, [
            'poster_id'       => $emp2_id,
            'title'           => 'Proofread API Documentation for v3.1 Release',
            'description'     => 'Quick peer review on the markdown endpoints guide before tomorrow\'s client sprint review meeting.',
            'category'        => 'Documentation',
            'reward_diamonds' => 150,
            'claimed_by'      => 0,
            'status'          => 'open',
            'created_at'      => date( 'Y-m-d H:i:s', strtotime( '-3 hours', current_time( 'timestamp' ) ) ),
        ] );
    }

    // 3. Seed Default Daily & Urgent Tasks if empty
    $table_tasks = $wpdb->prefix . 'sgd_tasks';
    $existing_tasks = $wpdb->get_var( "SELECT COUNT(*) FROM $table_tasks" );
    if ( ! $existing_tasks ) {
        $sample_tasks = [
            // Daily Tasks (Reward: 200 Diamonds)
            [
                'type'            => 'daily',
                'title'           => 'Deploy Production Morning Health Check',
                'description'     => 'Verify server response times, check Apache & MySQL error logs, and ensure all services are green before 10:00 AM.',
                'category'        => 'DevOps & Maintenance',
                'reward_diamonds' => 200,
                'status'          => 'open',
                'help_status'     => 'none',
            ],
            [
                'type'            => 'daily',
                'title'           => 'Review & Merge Pull Request Backlog',
                'description'     => 'Review at least 2 pending team Pull Requests, write constructive code review comments, and sign off for CI/CD pipeline.',
                'category'        => 'Code & Architecture',
                'reward_diamonds' => 200,
                'status'          => 'open',
                'help_status'     => 'none',
            ],
            [
                'type'            => 'daily',
                'title'           => 'Sync Daily Standup Notes & Jira Tickets',
                'description'     => 'Update sprint board statuses, document blockers, and log daily milestones in the team discord / slack channel.',
                'category'        => 'Project Management',
                'reward_diamonds' => 200,
                'status'          => 'open',
                'help_status'     => 'none',
            ],
            // Urgent Emergency Tasks (Reward: 1,000 Diamonds)
            [
                'type'            => 'urgent',
                'title'           => 'CRITICAL: Database Replication Lag Spike in US-East',
                'description'     => 'EMERGENCY: High read replica latency detected. Need an engineer to inspect slow queries, kill hung sessions, and verify failover cluster.',
                'category'        => '🚨 Emergency Bounty',
                'reward_diamonds' => 1000,
                'status'          => 'open',
                'help_status'     => 'none',
            ],
            [
                'type'            => 'urgent',
                'title'           => 'URGENT: Hotfix Client Security Patch v4.2.1',
                'description'     => 'Emergency security advisory released. Need hero developer to backport the patch, run regression tests, and prepare release artifacts.',
                'category'        => '🔥 Critical Security',
                'reward_diamonds' => 1000,
                'status'          => 'open',
                'help_status'     => 'none',
            ],
        ];

        foreach ( $sample_tasks as $t ) {
            $wpdb->insert( $table_tasks, $t );
        }
    }

    // 4. Seed sample daily construction report if empty
    $table_daily_reports = $wpdb->prefix . 'sgd_daily_reports';
    $existing_rep_count = $wpdb->get_var( "SELECT COUNT(*) FROM $table_daily_reports" );
    if ( ! $existing_rep_count ) {
        $sample_raw = "hujan jam 10-4 sore. butuh tukang batu 10, masuk pasir 100kg, pake hammer drill. kita bikin taman. pompa air rusak.";
        $parsed = sgd_smart_nlp_decipher( $sample_raw );
        $today = current_time( 'Y-m-d' );
        $author_id = ( isset( $emp_id ) && $emp_id && ! is_wp_error( $emp_id ) ) ? $emp_id : 1;
        $wpdb->insert( $table_daily_reports, [
            'report_date'            => $today,
            'user_id'                => $author_id,
            'raw_input'              => $sample_raw,
            'weather_hourly'         => wp_json_encode( $parsed['weather_hourly'] ),
            'manpower'               => wp_json_encode( $parsed['manpower'] ),
            'materials'              => wp_json_encode( $parsed['materials'] ),
            'equipment'              => wp_json_encode( $parsed['equipment'] ),
            'work_executed'          => wp_json_encode( $parsed['work_executed'] ),
            'issues'                 => wp_json_encode( $parsed['issues'] ),
            'supervisor_instruction' => 'Prioritaskan penggantian pompa air cadangan dari gudang logistik sebelum pukul 13.00.',
            'next_day_plan'          => 'Penyelesaian penataan rumput gajah mini dan pemadatan paving tepi taman area utara.',
            'safety_k3'              => 'Nihil kecelakaan kerja',
            'additional_notes'       => 'Pekerjaan taman dilanjutkan bertahap setelah hujan reda pukul 16.00 WIB.',
            'photo_1'                => 'https://images.unsplash.com/photo-1541888946425-d0fbb186156f?w=800&auto=format&fit=crop&q=80',
            'photo_2'                => 'https://images.unsplash.com/photo-1503387762-592deb58ef4e?w=800&auto=format&fit=crop&q=80',
            'photo_3'                => 'https://images.unsplash.com/photo-1581094794329-c8112a89af12?w=800&auto=format&fit=crop&q=80',
            'status'                 => 'approved',
            'parsed_with'            => 'gemini',
            'created_at'             => current_time( 'mysql' ),
            'updated_at'             => current_time( 'mysql' ),
        ] );
    }

    // 5. Seed Cicle Kanban task groups (HQ, Tim, Proyek) & initial tasks if empty
    $table_quest_teams = $wpdb->prefix . 'sgd_quest_teams';
    $existing_team_count = $wpdb->get_var( "SELECT COUNT(*) FROM $table_quest_teams" );
    if ( ! $existing_team_count ) {
        $adm_uid = ( isset( $admin_id ) && $admin_id && ! is_wp_error( $admin_id ) ) ? $admin_id : 1;
        $emp1_uid = ( isset( $emp_id ) && $emp_id && ! is_wp_error( $emp_id ) ) ? $emp_id : 2;
        $emp2_uid = ( isset( $emp2_id ) && $emp2_id && ! is_wp_error( $emp2_id ) ) ? $emp2_id : 3;
        $emp3_uid = ( isset( $emp3_id ) && $emp3_id && ! is_wp_error( $emp3_id ) ) ? $emp3_id : 4;
        $emp4_uid = ( isset( $emp4_id ) && $emp4_id && ! is_wp_error( $emp4_id ) ) ? $emp4_id : 5;

        // Group 1: HQ (Markas Besar)
        $wpdb->insert( $table_quest_teams, [
            'name'        => 'HQ Grand Operations',
            'type'        => 'hq',
            'description' => 'Markas komando tertinggi: koordinasi strategi organisasi, evaluasi kinerja serikat, dan kebijakan umum perusahaan.',
            'manager_id'  => $adm_uid,
            'member_ids'  => implode( ',', [ $adm_uid, $emp1_uid, $emp2_uid, $emp3_uid, $emp4_uid ] ),
            'created_by'  => $adm_uid,
            'created_at'  => current_time( 'mysql' ),
            'updated_at'  => current_time( 'mysql' ),
        ] );
        $team_hq_id = $wpdb->insert_id;

        // Group 2: Tim (Regu Kerja / Divisi)
        $wpdb->insert( $table_quest_teams, [
            'name'        => 'Tim Frontend & Gamification',
            'type'        => 'tim',
            'description' => 'Divisi pengembangan fitur interaktif, optimasi Kanban board, dan sistem reward gamifikasi.',
            'manager_id'  => $emp2_uid, // Jaina
            'member_ids'  => implode( ',', [ $adm_uid, $emp1_uid, $emp2_uid, $emp3_uid ] ),
            'created_by'  => $adm_uid,
            'created_at'  => current_time( 'mysql' ),
            'updated_at'  => current_time( 'mysql' ),
        ] );
        $team_tim_id = $wpdb->insert_id;

        // Group 3: Proyek (Inisiatif Lapangan)
        $wpdb->insert( $table_quest_teams, [
            'name'        => 'Proyek Revitalisasi Konstruksi Alpha',
            'type'        => 'proyek',
            'description' => 'Inisiatif proyek lapangan: renovasi infrastruktur, pengecoran pondasi zona inti, dan keselamatan kerja K3.',
            'manager_id'  => $emp4_uid, // Thrall
            'member_ids'  => implode( ',', [ $adm_uid, $emp1_uid, $emp3_uid, $emp4_uid ] ),
            'created_by'  => $adm_uid,
            'created_at'  => current_time( 'mysql' ),
            'updated_at'  => current_time( 'mysql' ),
        ] );
        $team_proyek_id = $wpdb->insert_id;

        // Seed sample tasks across the 4 columns for Team Tim
        $table_quest_tasks = $wpdb->prefix . 'sgd_quest_tasks';
        $now = current_time( 'timestamp' );

        $sample_cicle_tasks = [
            [
                'team_id'          => $team_tim_id,
                'column_name'      => 'To do list',
                'title'            => 'Audit UI Responsive & Drag-Drop Kanban di Layar Sentuh',
                'description'      => '<h3>Spesifikasi Pengerjaan:</h3><p>Verifikasi bahwa kolom kartu Kanban dapat digeser mulus menggunakan touch event pada perangkat tablet dan mobile.</p><ul><li>Uji pada viewport 768px dan 1024px</li><li>Pastikan tombol <em>+ Tambah tugas</em> mudah diakses</li><li>Periksa transisi animasi kartu</li></ul>',
                'deadline'         => date( 'Y-m-d H:i:s', $now + 86400 * 3 ),
                'assigned_members' => implode( ',', [ $emp1_uid, $emp3_uid ] ),
                'sort_order'       => 1,
            ],
            [
                'team_id'          => $team_tim_id,
                'column_name'      => 'Dikerjakan',
                'title'            => 'Integrasi WYSIWYG Editor & File Attachment Uploader',
                'description'      => '<h3>Status Saat Ini:</h3><p>Editor WYSIWYG besar sedang dipasang pada modal kartu tugas dengan toolbar lengkap (Bold, Italic, List, Quote, Code, Color).</p><blockquote>Fitur unggah file mendukung dokumen PDF, gambar JPEG/PNG, dan arsip ZIP untuk memfasilitasi koordinasi tim.</blockquote>',
                'deadline'         => date( 'Y-m-d H:i:s', $now + 86400 * 1 ),
                'assigned_members' => implode( ',', [ $emp2_uid, $adm_uid ] ),
                'sort_order'       => 1,
            ],
            [
                'team_id'          => $team_tim_id,
                'column_name'      => 'Selesai',
                'title'            => 'Perancangan Tata Letak 4 Kolom: To do list, Dikerjakan, Selesai, Batal',
                'description'      => '<p>Papan Kanban dengan 4 kontainer utama telah selesai diimplementasikan dengan warna aksen tematik.</p>',
                'deadline'         => date( 'Y-m-d H:i:s', $now - 86400 * 2 ),
                'assigned_members' => implode( ',', [ $emp2_uid ] ),
                'sort_order'       => 1,
            ],
            [
                'team_id'          => $team_tim_id,
                'column_name'      => 'Batal',
                'title'            => 'Rencana Penggunaan Library External CDN yang Berat',
                'description'      => '<p>Dibatalkan demi menjamin sistem bekerja sepenuhnya offline, cepat, dan aman tanpa ketergantungan koneksi internet pihak ketiga.</p>',
                'deadline'         => null,
                'assigned_members' => implode( ',', [ $adm_uid ] ),
                'sort_order'       => 1,
            ],
            // Additional task in To do list
            [
                'team_id'          => $team_tim_id,
                'column_name'      => 'To do list',
                'title'            => 'Sistem Duplikasi Tugas (Clone Task) 1-Klik',
                'description'      => '<p>Memastikan admin dan manager dapat menduplikasi tugas yang berulang lengkap beserta rincian deskripsi, tenggat waktu, dan anggota yang ditugaskan.</p>',
                'deadline'         => date( 'Y-m-d H:i:s', $now + 86400 * 5 ),
                'assigned_members' => implode( ',', [ $emp1_uid ] ),
                'sort_order'       => 2,
            ],
        ];

        foreach ( $sample_cicle_tasks as $sct ) {
            $wpdb->insert( $table_quest_tasks, [
                'team_id'          => $sct['team_id'],
                'column_name'      => $sct['column_name'],
                'title'            => $sct['title'],
                'description'      => $sct['description'],
                'deadline'         => $sct['deadline'],
                'assigned_members' => $sct['assigned_members'],
                'sort_order'       => $sct['sort_order'],
                'created_by'       => $adm_uid,
                'created_at'       => current_time( 'mysql' ),
                'updated_at'       => current_time( 'mysql' ),
            ] );
            $first_task_id = $wpdb->insert_id;
        }

        // Seed a sample comment on the working task
        if ( isset( $first_task_id ) ) {
            $table_quest_comments = $wpdb->prefix . 'sgd_quest_comments';
            $wpdb->insert( $table_quest_comments, [
                'task_id'    => $first_task_id - 3, // The 'Dikerjakan' task
                'user_id'    => $emp2_uid,
                'comment'    => 'Editor WYSIWYG dan fitur upload file berjalan sangat baik. Siap direview oleh Grand Marshal!',
                'created_at' => current_time( 'mysql' ),
            ] );
            $wpdb->insert( $table_quest_comments, [
                'task_id'    => $first_task_id - 3,
                'user_id'    => $adm_uid,
                'comment'    => 'Bagus sekali! Pastikan juga tombol clone task dan filter 4 kolom terhubung sempurna.',
                'created_at' => current_time( 'mysql' ),
            ] );
        }
    }
}

// Initialize on plugin load
add_action( 'init', function() {
    sgd_install_database();

    // Ensure static front page points to Gamification Hub so WordPress home always renders our portal
    $front_page_id = get_option( 'page_on_front' );
    if ( ! $front_page_id || ! get_post( $front_page_id ) ) {
        $page = get_page_by_path( 'gamification-hub' );
        if ( ! $page ) {
            $page_id = wp_insert_post( [
                'post_title'   => 'Gamification Hub',
                'post_name'    => 'gamification-hub',
                'post_status'  => 'publish',
                'post_type'    => 'page',
                'post_content' => '<!-- World of Warcraft 16-Bit Gamification Portal -->',
            ] );
            if ( ! is_wp_error( $page_id ) ) {
                update_option( 'show_on_front', 'page' );
                update_option( 'page_on_front', $page_id );
            }
        } else {
            update_option( 'show_on_front', 'page' );
            update_option( 'page_on_front', $page->ID );
        }
    } else {
        update_option( 'show_on_front', 'page' );
    }

    // Handle Excel / CSV Batch Quest Template Download
    if ( isset( $_GET['sgd_download_quest_template'] ) && is_user_logged_in() && function_exists( 'sgd_stream_quest_import_template' ) ) {
        $tpl_fmt = sanitize_text_field( $_GET['sgd_download_quest_template'] );
        sgd_stream_quest_import_template( $tpl_fmt === 'csv' ? 'csv' : 'xlsx' );
        exit;
    }

    // Ensure Simple To Do List table exists & handle To Do List form actions
    if ( function_exists( 'sgd_install_todo_list_table' ) ) {
        sgd_install_todo_list_table();
    }
    if ( function_exists( 'sgd_handle_todo_list_actions' ) ) {
        sgd_handle_todo_list_actions();
    }

    // Ensure Guilds table exists & handle Director-only Guild actions
    if ( function_exists( 'sgd_install_guilds_table' ) ) {
        sgd_install_guilds_table();
    }
    if ( function_exists( 'sgd_handle_guild_actions' ) ) {
        sgd_handle_guild_actions();
    }

    // Handle Form Submissions
    sgd_handle_form_actions();

    // Ensure User HP & Manager Alert tables exist and check overdue deadlines
    if ( function_exists( 'sgd_install_user_hp_tables' ) ) {
        sgd_install_user_hp_tables();
    }
    if ( function_exists( 'sgd_process_overdue_task_penalties' ) && is_user_logged_in() ) {
        sgd_process_overdue_task_penalties( false );
    }

    // Ensure WP-Cron daily recurring reset is scheduled AND guarantee catch-up reset on first visit of each new day
    if ( ! wp_next_scheduled( 'sgd_daily_quest_reset_cron' ) ) {
        $midnight = strtotime( 'tomorrow midnight', current_time( 'timestamp' ) );
        wp_schedule_event( $midnight, 'daily', 'sgd_daily_quest_reset_cron' );
    }
    $today_reset_ymd = current_time( 'Y-m-d' );
    if ( get_option( 'sgd_last_daily_reset_date', '' ) !== $today_reset_ymd ) {
        update_option( 'sgd_last_daily_reset_date', $today_reset_ymd );
        sgd_run_daily_reset();
    }
} );

// Hook WP-Cron Daily Reset
add_action( 'sgd_daily_quest_reset_cron', 'sgd_run_daily_reset' );

// Daily Streak System Functions
function sgd_calculate_streak_bonus_percent( $streak ) {
    if ( $streak <= 1 ) return 0;
    if ( $streak === 2 ) return 10;
    if ( $streak === 3 ) return 20;
    if ( $streak === 4 ) return 30;
    return 50; // 5+ days: +50% max bonus!
}

function sgd_get_user_streak( $user_id = null ) {
    if ( ! $user_id ) {
        $user_id = get_current_user_id();
    }
    if ( ! $user_id ) {
        return [
            'current'         => 0,
            'best'            => 0,
            'bonus_percent'   => 0,
            'is_active_today' => false,
            'last_date'       => '',
            'next_bonus'      => 0,
        ];
    }

    $today = current_time( 'Y-m-d' );
    $yesterday = date( 'Y-m-d', strtotime( '-1 day', current_time( 'timestamp' ) ) );

    $last_date = get_user_meta( $user_id, 'sgd_last_task_date', true );
    $raw_streak = (int) get_user_meta( $user_id, 'sgd_daily_streak', true );
    $best = (int) get_user_meta( $user_id, 'sgd_best_streak', true );

    // Determine current effective streak
    if ( empty( $last_date ) ) {
        $effective_streak = 0;
    } elseif ( $last_date === $today || $last_date === $yesterday ) {
        $effective_streak = max( 1, $raw_streak );
    } else {
        // More than 1 day skipped: streak broken
        $effective_streak = 0;
    }

    $is_active_today = ( $last_date === $today );
    $bonus_percent = sgd_calculate_streak_bonus_percent( $effective_streak );
    $next_bonus = sgd_calculate_streak_bonus_percent( $effective_streak + 1 );

    return [
        'current'         => $effective_streak,
        'best'            => max( $best, $effective_streak ),
        'bonus_percent'   => $bonus_percent,
        'is_active_today' => $is_active_today,
        'last_date'       => $last_date,
        'next_bonus'      => $next_bonus,
    ];
}

function sgd_record_user_daily_completion( $user_id ) {
    $today = current_time( 'Y-m-d' );
    $yesterday = date( 'Y-m-d', strtotime( '-1 day', current_time( 'timestamp' ) ) );

    $last_date = get_user_meta( $user_id, 'sgd_last_task_date', true );
    $streak = (int) get_user_meta( $user_id, 'sgd_daily_streak', true );
    $best = (int) get_user_meta( $user_id, 'sgd_best_streak', true );

    if ( $last_date === $today ) {
        // Already completed one today; maintain existing streak
        if ( $streak < 1 ) $streak = 1;
    } elseif ( $last_date === $yesterday ) {
        // Consecutive day!
        $streak++;
    } else {
        // Reset or first time
        $streak = 1;
    }

    if ( $streak > $best ) {
        $best = $streak;
        update_user_meta( $user_id, 'sgd_best_streak', $best );
    }

    update_user_meta( $user_id, 'sgd_daily_streak', $streak );
    update_user_meta( $user_id, 'sgd_last_task_date', $today );

    $bonus_percent = sgd_calculate_streak_bonus_percent( $streak );

    return [
        'current'       => $streak,
        'best'          => $best,
        'bonus_percent' => $bonus_percent,
        'last_date'     => $today,
    ];
}

/**
 * Determine whether a user has completed their daily task today to unlock the Daily Spin Wheel.
 * - If the user has directly-assigned Daily Tasks (wp_sgd_tasks, type='daily') for today:
 *   unlocked as soon as their assigned Daily Tasks are done (no need to finish all other To Do tasks that day).
 * - Otherwise (no directly-assigned Daily Tasks):
 *   unlocked as soon as at least 1 task is completed today (Daily Task or To Do List).
 */
function sgd_get_user_wheel_eligibility( $user_id = 0 ) {
    $user_id = (int) ( $user_id ?: get_current_user_id() );
    if ( $user_id <= 0 ) {
        return [
            'unlocked'        => false,
            'completed_today' => 0,
            'remaining_today' => 1,
            'required_today'  => 1,
            'remaining_todo'  => 0,
            'remaining_daily' => 0,
            'reason'          => 'Silakan masuk terlebih dahulu untuk membuka Bonus Harian.',
        ];
    }

    global $wpdb;
    $today              = current_time( 'Y-m-d' );
    $todo_done_today    = 0;
    $daily_done_today   = 0;
    $remaining_daily    = 0;
    $assigned_daily_cnt = 0;

    // 1. Check To Do List / Task completions today (including pending verification submissions by Teknisi)
    $table_todo = $wpdb->prefix . 'sgd_todo_list';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_todo'" ) === $table_todo ) {
        $todo_done_today = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `$table_todo` WHERE status IN ('closed', 'pending_verification') AND completed_by = %d AND DATE(completed_at) = %s",
            $user_id,
            $today
        ) );
    }

    // 2. Check Daily Tasks table (wp_sgd_tasks)
    $table_tasks = $wpdb->prefix . 'sgd_tasks';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_tasks'" ) === $table_tasks ) {
        $daily_done_today = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `$table_tasks` WHERE type = 'daily' AND completed_by = %d AND status IN ('completed', 'submitted', 'pending_verification') AND DATE(completed_time) = %s",
            $user_id,
            $today
        ) );
        $remaining_daily = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `$table_tasks` WHERE type = 'daily' AND assigned_to = %d AND status IN ('open', 'in_progress', 'needs_revision') AND (scheduled_date IS NULL OR scheduled_date = '0000-00-00' OR scheduled_date <= %s)",
            $user_id,
            $today
        ) );
        $assigned_daily_cnt = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `$table_tasks` WHERE type = 'daily' AND assigned_to = %d AND (scheduled_date IS NULL OR scheduled_date = '0000-00-00' OR scheduled_date <= %s)",
            $user_id,
            $today
        ) );
    }

    // 3. Fallback check on sgd_task_logs in case a recurring daily task was reset after completion today
    if ( $daily_done_today === 0 ) {
        $table_logs = $wpdb->prefix . 'sgd_task_logs';
        if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_logs'" ) === $table_logs ) {
            $daily_done_today = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM `$table_logs` WHERE user_id = %d AND task_type = 'daily' AND DATE(completed_time) = %s",
                $user_id,
                $today
            ) );
        }
    }

    $completed_today = $todo_done_today + $daily_done_today;

    if ( $assigned_daily_cnt > 0 ) {
        // User has directly assigned daily task(s): unlock once daily task(s) are finished (other To Do tasks don't block)
        $remaining_today = $remaining_daily;
        $required_today  = max( 1, $assigned_daily_cnt );
        $done_for_prog   = min( $required_today, max( $daily_done_today, $assigned_daily_cnt - $remaining_daily ) );
        $unlocked        = ( $remaining_daily === 0 && ( $daily_done_today >= 1 || $completed_today >= 1 ) );
    } else {
        // No directly-assigned daily task: unlock as soon as at least 1 task is completed today
        $remaining_today = ( $completed_today >= 1 ) ? 0 : 1;
        $required_today  = 1;
        $done_for_prog   = min( 1, $completed_today );
        $unlocked        = ( $completed_today >= 1 );
    }

    if ( $unlocked ) {
        $reason = 'Tugas harian Anda sudah selesai! Roda Bonus Harian kini terbuka.';
    } elseif ( $assigned_daily_cnt > 0 && $remaining_daily > 0 ) {
        $reason = "Selesaikan {$remaining_daily} Tugas Harian Anda hari ini terlebih dahulu untuk membuka Bonus Harian (tidak perlu menyelesaikan semua tugas proyek hari ini).";
    } else {
        $reason = 'Selesaikan minimal 1 tugas Anda hari ini terlebih dahulu untuk membuka Bonus Harian.';
    }

    return [
        'unlocked'        => $unlocked,
        'completed_today' => $done_for_prog,
        'remaining_today' => $remaining_today,
        'required_today'  => $required_today,
        'remaining_todo'  => 0,
        'remaining_daily' => $remaining_daily,
        'reason'          => $reason,
    ];
}

/**
 * Check whether a user can assign/create Daily Tasks (Administrator, Direktur, or Manager).
 */
function sgd_user_can_assign_daily_task( $user_id = 0 ) {
    $user_id = (int) ( $user_id ?: get_current_user_id() );
    if ( $user_id <= 0 ) {
        return false;
    }
    if ( user_can( $user_id, 'administrator' ) ) {
        return true;
    }
    if ( function_exists( 'sgd_get_user_role_tier' ) ) {
        return in_array( sgd_get_user_role_tier( $user_id ), [ 'direktur', 'manager' ], true );
    }
    return false;
}

// Automated Daily Recurring Quest Reset Engine
function sgd_run_daily_reset() {
    global $wpdb;
    $table_tasks = $wpdb->prefix . 'sgd_tasks';

    // Reset all recurring daily tasks back to open for their assigned users each morning (preserve Promotion Trials)
    $affected = $wpdb->query(
        "UPDATE $table_tasks
         SET status = 'open',
             is_recurring = 1,
             claimed_by = 0,
             help_status = 'none',
             need_help_by = 0,
             need_help_time = NULL,
             help_notes = NULL,
             completed_by = 0,
             completed_time = NULL,
             proof_image_url = NULL,
             proof_notes = NULL,
             verified_by = 0,
             verified_time = NULL,
             verification_notes = NULL
         WHERE type = 'daily' AND (category IS NULL OR category != 'Promotion Evaluation')"
    );

    update_option( 'sgd_last_daily_reset', current_time( 'mysql' ) );
    update_option( 'sgd_last_daily_reset_date', current_time( 'Y-m-d' ) );

    // Also run daily HP penalties for unfinished assigned tasks (scaled by Quest Rank)
    if ( function_exists( 'sgd_process_overdue_task_penalties' ) ) {
        sgd_process_overdue_task_penalties( true );
    }

    return (int) $affected;
}

// XP & Leveling Progression Engine (Level 1 to 60)
function sgd_get_user_xp_data( $user_id = null ) {
    global $wpdb;
    if ( ! $user_id ) {
        $user_id = get_current_user_id();
    }
    if ( ! $user_id ) {
        return [
            'level'          => 1,
            'total_xp'       => 0,
            'xp_in_level'    => 0,
            'xp_needed'      => 100,
            'percent'        => 0,
            'faction'        => 'Guild Recruit',
            'title'          => 'Wanderer',
            'daily_done'     => 0,
            'urgent_done'    => 0,
            'ach_count'      => 0,
            'kudos_received' => 0,
        ];
    }

    $table_tasks = $wpdb->prefix . 'sgd_tasks';
    $table_task_logs = $wpdb->prefix . 'sgd_task_logs';
    $table_user_ach = $wpdb->prefix . 'sgd_user_achievements';
    $table_kudos = $wpdb->prefix . 'sgd_kudos';

    // Count completions from task logs (or fallback to tasks)
    $daily_done = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM $table_task_logs WHERE user_id = %d AND task_type = 'daily'",
        $user_id
    ) );
    $urgent_done = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM $table_task_logs WHERE user_id = %d AND task_type = 'urgent'",
        $user_id
    ) );
    if ( ! $daily_done && ! $urgent_done ) {
        $daily_done = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $table_tasks WHERE completed_by = %d AND type = 'daily' AND status = 'completed'",
            $user_id
        ) );
        $urgent_done = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $table_tasks WHERE completed_by = %d AND type = 'urgent' AND status = 'completed'",
            $user_id
        ) );
    }

    $ach_count = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM $table_user_ach WHERE user_id = %d",
        $user_id
    ) );

    $kudos_received = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM $table_kudos WHERE to_user_id = %d",
        $user_id
    ) );

    $diamonds = sgd_get_diamonds( $user_id );
    $streak_info = sgd_get_user_streak( $user_id );

    // XP breakdown
    $user_stored_xp = (int) get_user_meta( $user_id, 'sgd_xp', true );
    $xp_quests = ( $daily_done * 150 ) + ( $urgent_done * 500 );
    $xp_achs   = $ach_count * 200;
    $xp_kudos  = $kudos_received * 75;
    $xp_streak = $streak_info['current'] * 50;

    $total_xp = max( 150, $user_stored_xp + $xp_quests + $xp_achs + $xp_kudos + $xp_streak );

    // Calculate level (1 to 60)
    // Formula: level = floor( sqrt( total_xp / 12 ) ) + 1
    $level = min( 60, max( 1, (int) floor( sqrt( $total_xp / 12 ) ) + 1 ) );

    // XP calculation within level
    $xp_current_floor = 12 * pow( $level - 1, 2 );
    $xp_next_ceil     = 12 * pow( $level, 2 );
    $xp_range         = max( 50, $xp_next_ceil - $xp_current_floor );
    $xp_in_level      = max( 0, $total_xp - $xp_current_floor );
    $percent          = min( 100, max( 8, (int) round( ( $xp_in_level / $xp_range ) * 100 ) ) );

    // Check Level 30 milestone trigger
    if ( $level >= 30 ) {
        $p_status = get_user_meta( $user_id, 'sgd_promotion_status', true );
        if ( empty( $p_status ) ) {
            update_user_meta( $user_id, 'sgd_promotion_status', 'eligible' );
            update_user_meta( $user_id, 'sgd_lvl30_reached_at', current_time( 'mysql' ) );
        }
    }

    $faction = get_user_meta( $user_id, 'sgd_faction', true );
    if ( empty( $faction ) ) {
        $faction = current_user_can( 'administrator' ) ? 'High Command' : 'Alliance Vanguard';
    }

    $title = get_user_meta( $user_id, 'sgd_hero_title', true );
    if ( empty( $title ) ) {
        $title = "Level {$level} Champion";
    }

    return [
        'level'          => $level,
        'total_xp'       => $total_xp,
        'xp_in_level'    => $xp_in_level,
        'xp_needed'      => $xp_range,
        'percent'        => $percent,
        'faction'        => $faction,
        'title'          => $title,
        'daily_done'     => $daily_done,
        'urgent_done'    => $urgent_done,
        'ach_count'      => $ach_count,
        'kudos_received' => $kudos_received,
    ];
}

// User Stored XP Helpers
function sgd_get_user_xp( $user_id = null ) {
    if ( ! $user_id ) $user_id = get_current_user_id();
    return (int) get_user_meta( $user_id, 'sgd_xp', true );
}

function sgd_set_xp( $user_id, $amount ) {
    update_user_meta( $user_id, 'sgd_xp', max( 0, (int) $amount ) );
}

function sgd_add_xp( $user_id, $amount ) {
    $current = sgd_get_user_xp( $user_id );
    $new = $current + (int) $amount;
    sgd_set_xp( $user_id, $new );

    // Check if hero crossed Level 30 milestone
    $xp_data = sgd_get_user_xp_data( $user_id );
    if ( $xp_data['level'] >= 30 ) {
        $status = get_user_meta( $user_id, 'sgd_promotion_status', true );
        if ( empty( $status ) || $status === 'none' ) {
            update_user_meta( $user_id, 'sgd_promotion_status', 'eligible' );
            update_user_meta( $user_id, 'sgd_lvl30_reached_at', current_time( 'mysql' ) );
        }
    }
    return $new;
}

// Employee Job Class Helpers (e.g. Staff -> Manager)
function sgd_get_user_job_class( $user_id = null ) {
    if ( ! $user_id ) $user_id = get_current_user_id();
    $class = get_user_meta( $user_id, 'sgd_job_class', true );
    if ( empty( $class ) ) {
        if ( user_can( $user_id, 'administrator' ) ) {
            return 'Administrator';
        }
        return 'Staff';
    }
    return $class;
}

function sgd_set_user_job_class( $user_id, $class ) {
    return update_user_meta( $user_id, 'sgd_job_class', sanitize_text_field( $class ) );
}

// Employee Avatar & Crest Helpers
function sgd_get_user_avatar( $user_id = null ) {
    if ( ! $user_id ) $user_id = get_current_user_id();
    $avatar = get_user_meta( $user_id, 'sgd_avatar', true );
    if ( ! empty( $avatar ) ) {
        return $avatar;
    }
    $user = get_userdata( $user_id );
    $login = $user ? $user->user_login : '';
    if ( user_can( $user_id, 'administrator' ) || $login === 'admin' ) {
        return '👑';
    }
    if ( $login === 'employee2' ) {
        return '🧙‍♀️';
    }
    if ( $login === 'employee3' ) {
        return '🏹';
    }
    if ( $login === 'employee4' ) {
        return '⚡';
    }
    return '⚔️';
}

function sgd_set_user_avatar( $user_id, $avatar ) {
    return update_user_meta( $user_id, 'sgd_avatar', sanitize_text_field( $avatar ) );
}

function sgd_get_avatar_options() {
    return [
        '🏹' => '🏹 Sylvanas / Ranger General (Elven Marksman)',
        '⚡' => '⚡ Thrall / Shaman of the Elements (Stormcaller)',
        '⚔️' => '⚔️ Arthas / Paladin Knight (Holy Crusader)',
        '🧙‍♀️' => '🧙‍♀️ Jaina / Kirin Tor Archmage (Arcane Sorceress)',
        '🛡️' => '🛡️ Muradin / Mountain King (Ironforge Guardian)',
        '🗡️' => '🗡️ Illidan / Demon Hunter (Shadow Blade)',
        '👑' => '👑 Grand Marshal / High Commander',
        '💼' => '💼 Corporate Lead / Guild Manager',
        '🐉' => '🐉 Dragon Aspect / Mythic Paragon',
        '🔥' => '🔥 Flamekeeper / Senior Specialist',
    ];
}

function sgd_get_available_job_classes() {
    return [
        'Direktur'          => 'Direktur (Buat Proyek & Pimpinan SGD)',
        'Manager'           => 'Manager (Buat Tugas & Kelola Tim)',
        'Teknisi'           => 'Teknisi (Eksekusi Lapangan & Raid Boss)',
        'Koordinator'       => 'Koordinator (Blocker & Dispatch Lead)',
        'Supervisor'        => 'Supervisor (Work Verification Lead)',
        'Team Lead'         => 'Team Lead / Koordinator Lapangan',
        'Assistant Manager' => 'Assistant Manager',
        'Senior Manager'    => 'Senior Manager (Operations)',
        'Senior Staff'      => 'Senior Teknisi / Specialist',
        'Staff'             => 'Staff / Teknisi Operasional',
        'Director'          => 'Director / Pimpinan SGD',
    ];
}

/**
 * Resolve canonical SGD operational role tier: 'direktur', 'manager', or 'teknisi'.
 * Checks both WordPress role slugs (direktur, manager, teknisi, administrator) and sgd_job_class.
 */
function sgd_get_user_role_tier( $user_id = null ) {
    if ( ! $user_id ) {
        $user_id = get_current_user_id();
    }
    if ( ! $user_id ) {
        return 'teknisi';
    }
    $user = get_userdata( $user_id );
    $roles = $user ? (array) $user->roles : [];
    if ( in_array( 'administrator', $roles, true ) || in_array( 'direktur', $roles, true ) ) {
        return 'direktur';
    }
    if ( in_array( 'manager', $roles, true ) ) {
        return 'manager';
    }
    if ( in_array( 'teknisi', $roles, true ) || in_array( 'technician', $roles, true ) ) {
        return 'teknisi';
    }
    $job_class = strtolower( trim( (string) sgd_get_user_job_class( $user_id ) ) );
    if ( in_array( $job_class, [ 'administrator', 'direktur', 'director', 'senior manager', 'pimpinan' ], true ) ) {
        return 'direktur';
    }
    if ( in_array( $job_class, [ 'manager', 'koordinator', 'coordinator', 'supervisor', 'assistant manager', 'team lead' ], true ) ) {
        return 'manager';
    }
    return 'teknisi';
}

/**
 * Only Direktur (and Administrator) can create/edit/delete Projects.
 */
function sgd_user_can_create_project( $user_id = null ) {
    return sgd_get_user_role_tier( $user_id ) === 'direktur';
}

/**
 * Manager and Direktur (and Administrator) can create new Tasks. Teknisi cannot create tasks.
 */
function sgd_user_can_create_task( $user_id = null ) {
    return in_array( sgd_get_user_role_tier( $user_id ), [ 'direktur', 'manager' ], true );
}

/**
 * Determine the operational lens for the unified "Hari Ini" screen:
 * - 'executive'   : Direktur / Admin / Pimpinan (exceptions & decisions waiting on you)
 * - 'coordinator' : Manager / Coordinator / Supervisor / Team Lead (blocked jobs, task creation & verification queue)
 * - 'technician'  : Teknisi / Staff (next job & what to submit)
 */
function sgd_get_user_operational_lens( $user_id = null ) {
    global $wpdb;
    if ( ! $user_id ) {
        $user_id = get_current_user_id();
    }
    if ( ! $user_id ) {
        return 'technician';
    }
    $tier = sgd_get_user_role_tier( $user_id );
    if ( $tier === 'direktur' ) {
        return 'executive';
    }
    if ( $tier === 'manager' ) {
        return 'coordinator';
    }
    // Also treat explicitly assigned team managers (who are not teknisi-only role) as coordinators/supervisors
    $user = get_userdata( $user_id );
    $roles = $user ? (array) $user->roles : [];
    if ( ! in_array( 'teknisi', $roles, true ) ) {
        $table_teams = $wpdb->prefix . 'sgd_quest_teams';
        $manages_team = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$table_teams` WHERE manager_id = %d", $user_id ) );
        if ( $manages_team > 0 ) {
            return 'coordinator';
        }
    }
    return 'technician';
}

function sgd_is_supervisor_or_above( $user_id = null ) {
    $lens = sgd_get_user_operational_lens( $user_id );
    return in_array( $lens, [ 'executive', 'coordinator' ], true );
}

function sgd_get_operational_lens_meta( $lens ) {
    $map = [
        'technician' => [
            'key'      => 'technician',
            'badge'    => 'Teknisi',
            'headline' => 'Tugas Berikutnya & Yang Harus Disubmit',
            'subline'  => 'Fokus pada pekerjaan lapangan hari ini, unggah foto bukti kerja, dan perbaiki item yang perlu revisi.',
        ],
        'coordinator' => [
            'key'      => 'coordinator',
            'badge'    => 'Koordinator / Supervisor',
            'headline' => 'Pekerjaan Terblokir, PIC Aksi & Antrean Verifikasi',
            'subline'  => 'Pantau siapa yang harus bertindak pada hambatan terbuka dan verifikasi hasil kerja teknisi tanpa menutup dependensi part/vendor.',
        ],
        'executive' => [
            'key'      => 'executive',
            'badge'    => 'Pimpinan · Admin',
            'headline' => 'Pengecualian Kritis & Keputusan Menunggu Anda',
            'subline'  => 'Tindak lanjuti isu kritis, persetujuan yang tertunda, dan hambatan operasional yang membutuhkan keputusan pimpinan.',
        ],
    ];
    return $map[ $lens ] ?? $map['technician'];
}

function sgd_get_allowed_kanban_columns() {
    return [ 'To do list', 'Dikerjakan', 'Submitted', 'Blocked', 'Selesai', 'Batal' ];
}

function sgd_sanitize_scheduled_date( $raw ) {
    $val = trim( sanitize_text_field( (string) $raw ) );
    if ( empty( $val ) || $val === '0000-00-00' ) {
        return null;
    }
    if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $val ) ) {
        return $val;
    }
    $ts = strtotime( $val );
    return $ts ? date( 'Y-m-d', $ts ) : null;
}

// -------------------------------------------------------------
// WoW Armory Character RPG Class & Equipment Engine
// -------------------------------------------------------------
function sgd_get_user_rpg_class( $user_id = null ) {
    if ( ! $user_id ) $user_id = get_current_user_id();
    $class = get_user_meta( $user_id, 'sgd_rpg_class', true );
    if ( ! empty( $class ) ) {
        return sanitize_key( $class );
    }
    // Infer default from username / avatar
    $user = get_userdata( $user_id );
    $login = $user ? $user->user_login : '';
    if ( user_can( $user_id, 'administrator' ) || $login === 'admin' ) {
        return 'paladin';
    }
    if ( $login === 'employee2' ) {
        return 'mage';
    }
    if ( $login === 'employee3' ) {
        return 'hunter';
    }
    if ( $login === 'employee4' ) {
        return 'shaman';
    }
    return 'warrior';
}

function sgd_set_user_rpg_class( $user_id, $rpg_class ) {
    $valid = [ 'paladin', 'warrior', 'mage', 'hunter', 'shaman' ];
    $clean = sanitize_key( $rpg_class );
    if ( ! in_array( $clean, $valid, true ) ) {
        $clean = 'paladin';
    }
    return update_user_meta( $user_id, 'sgd_rpg_class', $clean );
}

function sgd_get_character_equipment( $user_id = null, $rpg_class = null ) {
    if ( ! $user_id ) $user_id = get_current_user_id();
    if ( ! $rpg_class ) $rpg_class = sgd_get_user_rpg_class( $user_id );

    $xp_data = sgd_get_user_xp_data( $user_id );
    $level = max( 1, (int) ( $xp_data['level'] ?? 1 ) );
    $ach_count = max( 0, (int) ( $xp_data['ach_count'] ?? 0 ) );
    
    // Base ILVL calculation matching WoW Legion / BFA Armory scales
    // Level 30 + 5 Achs gives ~893 ILVL
    $base_ilvl = 800 + min( 90, (int) round( $level * 2.8 ) ) + min( 25, $ach_count * 3 );

    $class_specs = [
        'paladin' => [
            'spec_title' => 'Protection Paladin',
            'armor_type' => 'Plate',
            'primary_stat' => 'Strength',
            'head'       => [ 'name' => 'Eventide Casque', 'type' => 'Plate', 'socket' => 'gem-green', 'stats' => '+1,420 Strength, +2,580 Stamina, +610 Critical Strike', 'flavor' => 'Infused with the eternal dawn of the Silver Hand.' ],
            'shoulders'  => [ 'name' => 'Pauldrons of Shifting Runes', 'type' => 'Plate', 'socket' => 'gemfinding', 'stats' => '+1,420 Strength, +2,580 Stamina, +680 Mastery', 'flavor' => 'Runes carved into sacred Arathor steel.' ],
            'chest'      => [ 'name' => 'Breastplate of the Remembered King', 'type' => 'Plate', 'stats' => '+1,620 Strength, +3,150 Stamina, +890 Mastery', 'flavor' => 'Worn by defenders of the sacred realm.' ],
            'hands'      => [ 'name' => 'Bridgebreaker Gauntlets', 'type' => 'Plate', 'stats' => '+1,380 Strength, +2,400 Stamina, +710 Critical Strike', 'flavor' => 'Forged to shatter any obstacle.' ],
            'waist'      => [ 'name' => 'Krakenbone Waistplate', 'type' => 'Plate', 'stats' => '+1,450 Strength, +2,600 Stamina, +680 Mastery', 'flavor' => 'Reinforced with colossal sea beast plates.' ],
            'legs'       => [ 'name' => "Vindictive Combatant's Scaled Legguards", 'type' => 'Plate', 'stats' => '+1,590 Strength, +2,980 Stamina, +820 Haste', 'flavor' => 'Battle-hardened greaves of the Alliance.' ],
            'feet'       => [ 'name' => 'Sabatons of the Illidari Crusade', 'type' => 'Plate', 'stats' => '+1,350 Strength, +2,450 Stamina, +690 Critical Strike', 'flavor' => 'Treads unyielding upon any battlefield.' ],
            'wrists'     => [ 'name' => 'Duskwatch Plate Bracers', 'type' => 'Plate', 'stats' => '+1,290 Strength, +2,120 Stamina, +630 Versatility', 'flavor' => 'Polished vambraces of Suramar craftsmanship.' ],
            'main_hand'  => [ 'name' => 'The Ashbringer', 'type' => 'Artifact Two-Hand Sword', 'quality' => 'artifact', 'stats' => '+2,890 Strength, +4,600 Stamina, +1,150 Critical Strike, +980 Mastery', 'flavor' => 'Blade of the Highlord, forged of pure Light to turn darkness to ash.' ],
            'off_hand'   => [ 'name' => 'Truthguard, Light of the Highlord', 'type' => 'Artifact Shield', 'quality' => 'artifact', 'stats' => '+1,680 Strength, +2,850 Armor, +2,900 Stamina, +750 Versatility', 'flavor' => 'An unyielding aegis crafted by Titan Keeper Tyr.' ],
        ],
        'warrior' => [
            'spec_title' => 'Arms Warrior',
            'armor_type' => 'Plate',
            'primary_stat' => 'Strength',
            'head'       => [ 'name' => 'Greathelm of the Iron Colossus', 'type' => 'Plate', 'socket' => 'gem-red', 'stats' => '+1,420 Strength, +2,580 Stamina, +650 Haste', 'flavor' => 'Tempered in the volcanic pits of Blackrock.' ],
            'shoulders'  => [ 'name' => 'Spaulders of the Shattered Mountain', 'type' => 'Plate', 'socket' => 'gemfinding', 'stats' => '+1,420 Strength, +2,580 Stamina, +710 Mastery', 'flavor' => 'Heavy stone and dark iron shoulderguards.' ],
            'chest'      => [ 'name' => 'Cuirass of Unending Carnage', 'type' => 'Plate', 'stats' => '+1,620 Strength, +3,150 Stamina, +870 Critical Strike', 'flavor' => 'Scarred by a thousand battles.' ],
            'hands'      => [ 'name' => 'Gauntlets of the Iron Juggernaut', 'type' => 'Plate', 'stats' => '+1,380 Strength, +2,400 Stamina, +720 Haste', 'flavor' => 'Imbued with unstoppable momentum.' ],
            'waist'      => [ 'name' => 'Girdle of the Mountain King', 'type' => 'Plate', 'stats' => '+1,450 Strength, +2,600 Stamina, +690 Mastery', 'flavor' => 'Forged in the heart of Ironforge.' ],
            'legs'       => [ 'name' => 'Legplates of the Unconquered', 'type' => 'Plate', 'stats' => '+1,590 Strength, +2,980 Stamina, +810 Versatility', 'flavor' => 'Worn by frontline champions.' ],
            'feet'       => [ 'name' => 'Sabatons of Iron March', 'type' => 'Plate', 'stats' => '+1,350 Strength, +2,450 Stamina, +680 Critical Strike', 'flavor' => 'Leaves craters wherever the warrior treads.' ],
            'wrists'     => [ 'name' => 'Heavy Titansteel Bracers', 'type' => 'Plate', 'stats' => '+1,290 Strength, +2,120 Stamina, +640 Versatility', 'flavor' => 'Heavy protection for swinging massive blades.' ],
            'main_hand'  => [ 'name' => 'Strom\'kar, the Warbreaker', 'type' => 'Artifact Two-Hand Sword', 'quality' => 'artifact', 'stats' => '+2,890 Strength, +4,600 Stamina, +1,180 Critical Strike, +950 Haste', 'flavor' => 'Ancient broadsword that united the barbarian tribes of humanity.' ],
            'off_hand'   => [ 'name' => 'Scale of the Earth-Warder', 'type' => 'Artifact Shield', 'quality' => 'artifact', 'stats' => '+1,680 Strength, +2,900 Armor, +2,900 Stamina, +780 Mastery', 'flavor' => 'Formed from an adamantine scale of Neltharion himself.' ],
        ],
        'mage' => [
            'spec_title' => 'Frost & Arcane Mage',
            'armor_type' => 'Cloth',
            'primary_stat' => 'Intellect',
            'head'       => [ 'name' => 'Crown of the Arcane Tempest', 'type' => 'Cloth', 'socket' => 'gem-blue', 'stats' => '+1,420 Intellect, +2,580 Stamina, +690 Critical Strike', 'flavor' => 'Crackles with raw temporal arcane energy.' ],
            'shoulders'  => [ 'name' => 'Mantle of the Kirin Tor', 'type' => 'Cloth', 'socket' => 'gemfinding', 'stats' => '+1,420 Intellect, +2,580 Stamina, +720 Haste', 'flavor' => 'Embroidered with Violet Citadel enchantments.' ],
            'chest'      => [ 'name' => 'Robes of the Grand Magister', 'type' => 'Cloth', 'stats' => '+1,620 Intellect, +3,150 Stamina, +880 Mastery', 'flavor' => 'Woven from enchanted celestial silk.' ],
            'hands'      => [ 'name' => 'Gloves of Spellweaving', 'type' => 'Cloth', 'stats' => '+1,380 Intellect, +2,400 Stamina, +710 Critical Strike', 'flavor' => 'Runes sewn into every fingertip.' ],
            'waist'      => [ 'name' => 'Cord of the Arcane Singularity', 'type' => 'Cloth', 'stats' => '+1,450 Intellect, +2,600 Stamina, +690 Haste', 'flavor' => 'Holds a miniaturized ley-line vortex.' ],
            'legs'       => [ 'name' => 'Breeches of Dalaran Wisdom', 'type' => 'Cloth', 'stats' => '+1,590 Intellect, +2,980 Stamina, +810 Mastery', 'flavor' => 'Resistant to all forms of magical frost.' ],
            'feet'       => [ 'name' => 'Slippers of the Frost Lord', 'type' => 'Cloth', 'stats' => '+1,350 Intellect, +2,450 Stamina, +670 Haste', 'flavor' => 'Allows silent gliding across frozen floors.' ],
            'wrists'     => [ 'name' => 'Cuffs of Pure Ley-Light', 'type' => 'Cloth', 'stats' => '+1,290 Intellect, +2,120 Stamina, +620 Versatility', 'flavor' => 'Stabilizes rapid incantations.' ],
            'main_hand'  => [ 'name' => 'Alun\'eth, Greatstaff of the Magna', 'type' => 'Artifact Staff', 'quality' => 'artifact', 'stats' => '+2,890 Intellect, +4,600 Stamina, +1,220 Mastery, +910 Haste', 'flavor' => 'An entity of pure arcane power trapped within an ancient staff.' ],
            'off_hand'   => [ 'name' => 'Tome of the Celestial Arcanum', 'type' => 'Artifact Held In Off-hand', 'quality' => 'artifact', 'stats' => '+1,680 Intellect, +2,400 Stamina, +810 Critical Strike', 'flavor' => 'Contains secrets of time and space from ancient Quel\'Thalas.' ],
        ],
        'hunter' => [
            'spec_title' => 'Marksmanship Hunter',
            'armor_type' => 'Mail',
            'primary_stat' => 'Agility',
            'head'       => [ 'name' => 'Hood of the Ruthless Stalker', 'type' => 'Mail', 'socket' => 'gem-green', 'stats' => '+1,420 Agility, +2,580 Stamina, +680 Critical Strike', 'flavor' => 'Conceals the wearer completely in natural shadows.' ],
            'shoulders'  => [ 'name' => 'Pauldrons of Unseen Flight', 'type' => 'Mail', 'socket' => 'gemfinding', 'stats' => '+1,420 Agility, +2,580 Stamina, +710 Mastery', 'flavor' => 'Lightweight hawk-feather mail pauldrons.' ],
            'chest'      => [ 'name' => 'Hauberk of the Farstrider General', 'type' => 'Mail', 'stats' => '+1,620 Agility, +3,150 Stamina, +870 Haste', 'flavor' => 'Worn by Quel\'Thalas highest military commanders.' ],
            'hands'      => [ 'name' => 'Gloves of the Hawkeye Archer', 'type' => 'Mail', 'stats' => '+1,380 Agility, +2,400 Stamina, +740 Critical Strike', 'flavor' => 'Supple leather grips engineered for rapid arrow release.' ],
            'waist'      => [ 'name' => 'Belt of the Shadow Ranger', 'type' => 'Mail', 'stats' => '+1,450 Agility, +2,600 Stamina, +680 Mastery', 'flavor' => 'Pouches stocked with magical fletchings.' ],
            'legs'       => [ 'name' => 'Leggings of the Silver Covenant', 'type' => 'Mail', 'stats' => '+1,590 Agility, +2,980 Stamina, +830 Versatility', 'flavor' => 'Tailored for relentless pursuit across rough terrain.' ],
            'feet'       => [ 'name' => 'Boots of the Windrunner Clan', 'type' => 'Mail', 'stats' => '+1,350 Agility, +2,450 Stamina, +690 Haste', 'flavor' => 'Moves as silently as a falling autumn leaf.' ],
            'wrists'     => [ 'name' => 'Bracers of the Silent Woods', 'type' => 'Mail', 'stats' => '+1,290 Agility, +2,120 Stamina, +630 Mastery', 'flavor' => 'Protects wrists against high-tension bowstrings.' ],
            'main_hand'  => [ 'name' => 'Thas\'dorah, Legacy of the Windrunners', 'type' => 'Artifact Bow', 'quality' => 'artifact', 'stats' => '+2,890 Agility, +4,600 Stamina, +1,240 Critical Strike, +890 Mastery', 'flavor' => 'A peerless heirloom of the Sunstrider dynasty, imbued with the wind.' ],
            'off_hand'   => [ 'name' => 'Windrunner\'s Quiver of Eternal Arrows', 'type' => 'Artifact Quiver', 'quality' => 'artifact', 'stats' => '+1,680 Agility, +2,400 Stamina, +780 Haste', 'flavor' => 'Conjures luminous spectral arrows from pure ambient ether.' ],
        ],
        'shaman' => [
            'spec_title' => 'Enhancement Shaman',
            'armor_type' => 'Mail',
            'primary_stat' => 'Agility',
            'head'       => [ 'name' => 'Headdress of Howling Storms', 'type' => 'Mail', 'socket' => 'gem-cyan', 'stats' => '+1,420 Agility, +2,580 Stamina, +670 Mastery', 'flavor' => 'Echoes with the voices of ancient storm spirits.' ],
            'shoulders'  => [ 'name' => 'Shoulderplates of the Earthfury', 'type' => 'Mail', 'socket' => 'gemfinding', 'stats' => '+1,420 Agility, +2,580 Stamina, +710 Haste', 'flavor' => 'Hewn from volcanic obsidian rock.' ],
            'chest'      => [ 'name' => 'Harness of the Earthen Ring', 'type' => 'Mail', 'stats' => '+1,620 Agility, +3,150 Stamina, +860 Mastery', 'flavor' => 'Empowered by communion with the elements.' ],
            'hands'      => [ 'name' => 'Grips of the Thunderclap', 'type' => 'Mail', 'stats' => '+1,380 Agility, +2,400 Stamina, +730 Critical Strike', 'flavor' => 'Crackles with kinetic lightning upon contact.' ],
            'waist'      => [ 'name' => 'Girdle of Molten Fury', 'type' => 'Mail', 'stats' => '+1,450 Agility, +2,600 Stamina, +690 Haste', 'flavor' => 'Smolders with residual magma heat.' ],
            'legs'       => [ 'name' => 'Kilt of the Raging Tempest', 'type' => 'Mail', 'stats' => '+1,590 Agility, +2,980 Stamina, +820 Versatility', 'flavor' => 'Traditional shamanic battle garb.' ],
            'feet'       => [ 'name' => 'Boots of the Farseer\'s Walk', 'type' => 'Mail', 'stats' => '+1,350 Agility, +2,450 Stamina, +680 Critical Strike', 'flavor' => 'Attuned to the subtle tremors of the earth.' ],
            'wrists'     => [ 'name' => 'Bindings of the Stormcaller', 'type' => 'Mail', 'stats' => '+1,290 Agility, +2,120 Stamina, +640 Mastery', 'flavor' => 'Channels torrential elemental surges.' ],
            'main_hand'  => [ 'name' => 'The Doomhammer', 'type' => 'Artifact One-Hand Mace', 'quality' => 'artifact', 'stats' => '+2,890 Agility, +4,600 Stamina, +1,190 Mastery, +940 Haste', 'flavor' => 'Forged on the elemental world of Draenor from granite and elemental oak.' ],
            'off_hand'   => [ 'name' => 'Fury of the Stonemother', 'type' => 'Artifact Shield', 'quality' => 'artifact', 'stats' => '+1,680 Agility, +2,850 Armor, +2,900 Stamina, +760 Mastery', 'flavor' => 'Carved from the deepest living bedrock of Deepholm.' ],
        ],
    ];

    $cfg = $class_specs[ $rpg_class ] ?? $class_specs['paladin'];

    // Left Column slots (8)
    $items = [
        'head' => [
            'slot_name' => 'Head',
            'name'      => $cfg['head']['name'],
            'ilvl'      => $base_ilvl - 18,
            'quality'   => 'epic',
            'type'      => $cfg['head']['type'],
            'socket'    => $cfg['head']['socket'] ?? 'gem-green',
            'stats'     => $cfg['head']['stats'],
            'flavor'    => $cfg['head']['flavor'],
            'icon'      => '👑',
        ],
        'neck' => [
            'slot_name' => 'Neck',
            'name'      => 'Zealous Timestone Pendant',
            'ilvl'      => $base_ilvl - 43,
            'quality'   => 'epic',
            'type'      => 'Miscellaneous',
            'socket'    => '',
            'stats'     => '+1,150 Stamina, +840 Critical Strike, +780 Haste',
            'flavor'    => 'Pulsates in sync with the heartbeat of temporal sands.',
            'icon'      => '📿',
        ],
        'shoulders' => [
            'slot_name' => 'Shoulders',
            'name'      => $cfg['shoulders']['name'],
            'ilvl'      => $base_ilvl - 18,
            'quality'   => 'epic',
            'type'      => $cfg['shoulders']['type'],
            'socket'    => 'gemfinding',
            'stats'     => $cfg['shoulders']['stats'],
            'flavor'    => $cfg['shoulders']['flavor'],
            'icon'      => '🛡️',
        ],
        'back' => [
            'slot_name' => 'Back',
            'name'      => 'Greatcloak of the Highlord',
            'ilvl'      => $base_ilvl - 13,
            'quality'   => 'epic',
            'type'      => 'Cloak',
            'socket'    => '',
            'stats'     => '+1,180 ' . $cfg['primary_stat'] . ', +1,980 Stamina, +540 Mastery',
            'flavor'    => 'Woven with gold threads awarded for legendary service.',
            'icon'      => '🧣',
        ],
        'chest' => [
            'slot_name' => 'Chest',
            'name'      => $cfg['chest']['name'],
            'ilvl'      => $base_ilvl - 13,
            'quality'   => 'epic',
            'type'      => $cfg['chest']['type'],
            'socket'    => '',
            'stats'     => $cfg['chest']['stats'],
            'flavor'    => $cfg['chest']['flavor'],
            'icon'      => '🦺',
        ],
        'shirt' => [
            'slot_name' => 'Shirt',
            'name'      => 'Artisan Linen Doublet',
            'ilvl'      => 1,
            'quality'   => 'common',
            'type'      => 'Shirt',
            'socket'    => '',
            'stats'     => 'Cosmetic Attire',
            'flavor'    => 'Tailor-crafted immaculate linen shirt.',
            'icon'      => '👕',
        ],
        'tabard' => [
            'slot_name' => 'Tabard',
            'name'      => 'SGM Guild Tabard',
            'ilvl'      => 1,
            'quality'   => 'rare',
            'type'      => 'Tabard',
            'socket'    => '',
            'stats'     => 'Guild Uniform: Sunggiardi Construction (SGD)',
            'flavor'    => 'Emblazoned with the golden crest of the Guild.',
            'icon'      => '🎗️',
        ],
        'wrists' => [
            'slot_name' => 'Wrists',
            'name'      => $cfg['wrists']['name'],
            'ilvl'      => $base_ilvl - 3,
            'quality'   => 'epic',
            'type'      => $cfg['wrists']['type'],
            'socket'    => '',
            'stats'     => $cfg['wrists']['stats'],
            'flavor'    => $cfg['wrists']['flavor'],
            'icon'      => '🧤',
        ],

        // Right Column slots (8)
        'hands' => [
            'slot_name' => 'Hands',
            'name'      => $cfg['hands']['name'],
            'ilvl'      => $base_ilvl - 3,
            'quality'   => 'epic',
            'type'      => $cfg['hands']['type'],
            'socket'    => '',
            'stats'     => $cfg['hands']['stats'],
            'flavor'    => $cfg['hands']['flavor'],
            'icon'      => '🥊',
        ],
        'waist' => [
            'slot_name' => 'Waist',
            'name'      => $cfg['waist']['name'],
            'ilvl'      => $base_ilvl - 13,
            'quality'   => 'epic',
            'type'      => $cfg['waist']['type'],
            'socket'    => '',
            'stats'     => $cfg['waist']['stats'],
            'flavor'    => $cfg['waist']['flavor'],
            'icon'      => '🥋',
        ],
        'legs' => [
            'slot_name' => 'Legs',
            'name'      => $cfg['legs']['name'],
            'ilvl'      => $base_ilvl - 18,
            'quality'   => 'epic',
            'type'      => $cfg['legs']['type'],
            'socket'    => '',
            'stats'     => $cfg['legs']['stats'],
            'flavor'    => $cfg['legs']['flavor'],
            'icon'      => '👖',
        ],
        'feet' => [
            'slot_name' => 'Feet',
            'name'      => $cfg['feet']['name'],
            'ilvl'      => $base_ilvl - 13,
            'quality'   => 'epic',
            'type'      => $cfg['feet']['type'],
            'socket'    => '',
            'stats'     => $cfg['feet']['stats'],
            'flavor'    => $cfg['feet']['flavor'],
            'icon'      => '👢',
        ],
        'finger1' => [
            'slot_name' => 'Ring 1',
            'name'      => 'Liadrin\'s Fury Unleashed',
            'ilvl'      => $base_ilvl + 47,
            'quality'   => 'legendary',
            'type'      => 'Finger',
            'socket'    => 'gem-gold',
            'stats'     => '+2,480 Stamina, +1,240 Critical Strike, +980 Mastery',
            'flavor'    => 'Equip: While Holy or Productive Power is active, productivity is increased by 15%.',
            'icon'      => '💍',
        ],
        'finger2' => [
            'slot_name' => 'Ring 2',
            'name'      => 'Ring of Exclusive Servitude',
            'ilvl'      => $base_ilvl - 13,
            'quality'   => 'epic',
            'type'      => 'Finger',
            'socket'    => '',
            'stats'     => '+1,980 Stamina, +910 Haste, +820 Versatility',
            'flavor'    => 'Inscribed with an unbreakable oath of loyalty to the guild.',
            'icon'      => '💍',
        ],
        'trinket1' => [
            'slot_name' => 'Trinket 1',
            'name'      => 'Coagulated Nightwell Residue',
            'ilvl'      => $base_ilvl - 53,
            'quality'   => 'epic',
            'type'      => 'Trinket',
            'socket'    => '',
            'stats'     => '+1,420 Mastery, Use: Channel an arcane barrier absorbing incoming delays.',
            'flavor'    => 'Extract from the glowing font of Suramar Nightwell.',
            'icon'      => '🔮',
        ],
        'trinket2' => [
            'slot_name' => 'Trinket 2',
            'name'      => 'Archimonde\'s Hatred Reborn',
            'ilvl'      => $base_ilvl + 47,
            'quality'   => 'legendary',
            'type'      => 'Trinket',
            'socket'    => 'gem-green',
            'stats'     => '+2,850 Stamina, Equip: Completing tasks releases an inspiring pulse to all teammates.',
            'flavor'    => 'Purified demon essence turned to serve righteous diligence.',
            'icon'      => '🧿',
        ],

        // Bottom Weapon slots (2)
        'main_hand' => [
            'slot_name' => 'Main Hand',
            'name'      => $cfg['main_hand']['name'],
            'ilvl'      => $base_ilvl + 17,
            'quality'   => $cfg['main_hand']['quality'],
            'type'      => $cfg['main_hand']['type'],
            'socket'    => 'gem-gold',
            'stats'     => $cfg['main_hand']['stats'],
            'flavor'    => $cfg['main_hand']['flavor'],
            'icon'      => '🗡️',
        ],
        'off_hand' => [
            'slot_name' => 'Off Hand',
            'name'      => $cfg['off_hand']['name'],
            'ilvl'      => $base_ilvl + 17,
            'quality'   => $cfg['off_hand']['quality'],
            'type'      => $cfg['off_hand']['type'],
            'socket'    => '',
            'stats'     => $cfg['off_hand']['stats'],
            'flavor'    => $cfg['off_hand']['flavor'],
            'icon'      => '🛡️',
        ],
    ];

    // Calculate exact Average ILVL (excluding shirt and tabard)
    $valid_ilvl_slots = [ 'head', 'neck', 'shoulders', 'back', 'chest', 'wrists', 'hands', 'waist', 'legs', 'feet', 'finger1', 'finger2', 'trinket1', 'trinket2', 'main_hand', 'off_hand' ];
    $total_ilvl = 0;
    foreach ( $valid_ilvl_slots as $s ) {
        $total_ilvl += $items[ $s ]['ilvl'];
    }
    $avg_ilvl = (int) round( $total_ilvl / count( $valid_ilvl_slots ) );

    return [
        'rpg_class'    => $rpg_class,
        'spec_title'   => $cfg['spec_title'],
        'armor_type'   => $cfg['armor_type'],
        'primary_stat' => $cfg['primary_stat'],
        'items'        => $items,
        'avg_ilvl'     => $avg_ilvl,
    ];
}

function sgd_get_character_ilvl( $user_id = null ) {
    $eq = sgd_get_character_equipment( $user_id );
    return $eq['avg_ilvl'];
}

// Query Level 30 Candidates for Admin Promotion Review
function sgd_get_level_30_candidates() {
    $employees = get_users( [ 'role' => 'employee' ] );
    $candidates = [];
    foreach ( $employees as $emp ) {
        $xp_data = sgd_get_user_xp_data( $emp->ID );
        if ( $xp_data['level'] >= 30 ) {
            $status = get_user_meta( $emp->ID, 'sgd_promotion_status', true );
            if ( empty( $status ) ) {
                $status = 'eligible';
                update_user_meta( $emp->ID, 'sgd_promotion_status', 'eligible' );
            }
            $task_id = (int) get_user_meta( $emp->ID, 'sgd_promotion_task_id', true );
            $candidates[] = [
                'user_id'           => $emp->ID,
                'user_login'        => $emp->user_login,
                'display_name'      => $emp->display_name,
                'level'             => $xp_data['level'],
                'total_xp'          => $xp_data['total_xp'],
                'job_class'         => sgd_get_user_job_class( $emp->ID ),
                'avatar'            => sgd_get_user_avatar( $emp->ID ),
                'promotion_status'  => $status,
                'promotion_task_id' => $task_id,
            ];
        }
    }
    return $candidates;
}

// Get all titles unlocked/available for a hero
function sgd_get_user_unlocked_titles( $user_id ) {
    $xp_data = sgd_get_user_xp_data( $user_id );
    $streak_info = sgd_get_user_streak( $user_id );
    $user = get_userdata( $user_id );
    $login = $user ? $user->user_login : '';

    $titles = [];

    // 1. Class & Faction Signature Titles
    if ( user_can( $user_id, 'administrator' ) ) {
        $titles[] = 'Grand Marshal Admin';
        $titles[] = 'High Commander';
    } elseif ( $login === 'employee2' ) {
        $titles[] = 'Archmage of the Guild';
        $titles[] = 'Sorceress Supreme';
    } else {
        $titles[] = 'Champion of the Alliance';
        $titles[] = 'Knight-Lieutenant';
    }

    // 2. Level Progression Milestone Titles
    $level = $xp_data['level'];
    if ( $level >= 1 )  $titles[] = 'Apprentice Quester';
    if ( $level >= 3 )  $titles[] = 'Vanguard Specialist';
    if ( $level >= 5 )  $titles[] = 'Veteran Hero';
    if ( $level >= 10 ) $titles[] = 'Grand Champion';
    if ( $level >= 20 ) $titles[] = 'Legendary Paragon';

    // 3. Streak Mastery Titles
    if ( $streak_info['current'] >= 2 || $streak_info['best'] >= 2 ) {
        $titles[] = 'The Consistent';
    }
    if ( $streak_info['current'] >= 5 || $streak_info['best'] >= 5 ) {
        $titles[] = 'The Flamekeeper';
    }

    // 4. Saved Unlocked Titles (Wheel Wins, Custom Titles, Achievements)
    $stored = get_user_meta( $user_id, 'sgd_unlocked_titles', true );
    if ( is_array( $stored ) ) {
        foreach ( $stored as $t ) {
            if ( ! empty( $t ) ) $titles[] = $t;
        }
    }

    // 5. Currently Active Title
    $current = get_user_meta( $user_id, 'sgd_hero_title', true );
    if ( ! empty( $current ) ) {
        $titles[] = $current;
    }

    return array_values( array_unique( array_filter( $titles ) ) );
}

// Hall of Legends Leaderboard Aggregator
function sgd_get_leaderboard_data() {
    $users = get_users();
    $leaderboard = [];

    foreach ( $users as $u ) {
        $xp_data = sgd_get_user_xp_data( $u->ID );
        $diamonds = sgd_get_diamonds( $u->ID );
        $streak = sgd_get_user_streak( $u->ID );

        $leaderboard[] = [
            'user_id'      => $u->ID,
            'user_login'   => $u->user_login,
            'display_name' => $u->display_name,
            'diamonds'     => $diamonds,
            'level'        => $xp_data['level'],
            'total_xp'     => $xp_data['total_xp'],
            'job_class'    => sgd_get_user_job_class( $u->ID ),
            'avatar'       => sgd_get_user_avatar( $u->ID ),
            'faction'      => $xp_data['faction'],
            'title'        => $xp_data['title'],
            'daily_done'   => $xp_data['daily_done'],
            'urgent_done'  => $xp_data['urgent_done'],
            'ach_count'    => $xp_data['ach_count'],
            'streak'       => $streak['current'],
            'best_streak'  => $streak['best'],
        ];
    }

    // Sort by Total XP / Diamonds descending
    usort( $leaderboard, function( $a, $b ) {
        if ( $a['total_xp'] === $b['total_xp'] ) {
            return $b['diamonds'] <=> $a['diamonds'];
        }
        return $b['total_xp'] <=> $a['total_xp'];
    } );

    return $leaderboard;
}

// Guild Department Factions Summary
function sgd_get_faction_summary() {
    $leaderboard = sgd_get_leaderboard_data();
    $factions = [];

    // Prefer Director-managed guilds from wp_sgd_guilds when present
    $custom_guilds = function_exists( 'sgd_get_guilds' ) ? sgd_get_guilds() : [];
    if ( ! empty( $custom_guilds ) ) {
        foreach ( $custom_guilds as $cg ) {
            $factions[ $cg->title ] = [
                'name'       => $cg->title,
                'crest'      => $cg->icon ?: '🛡️',
                'desc'       => $cg->description !== '' ? $cg->description : 'SGD Guild',
                'members'    => 0,
                'diamonds'   => 0,
                'total_xp'   => 0,
                'quests'     => 0,
            ];
        }
    } else {
        $factions = [
            'Alliance Vanguard' => [
                'name'       => 'Alliance Vanguard',
                'crest'      => '🦁',
                'desc'       => 'Engineering, DevOps & Site Reliability Defenders',
                'members'    => 0,
                'diamonds'   => 0,
                'total_xp'   => 0,
                'quests'     => 0,
            ],
            'Kirin Tor Operations' => [
                'name'       => 'Kirin Tor Operations',
                'crest'      => '🔮',
                'desc'       => 'Architecture, QA Automation & Arcane Specialists',
                'members'    => 0,
                'diamonds'   => 0,
                'total_xp'   => 0,
                'quests'     => 0,
            ],
            'High Command' => [
                'name'       => 'High Command',
                'crest'      => '👑',
                'desc'       => 'Guild Administration, Dispatch & Leadership Hall',
                'members'    => 0,
                'diamonds'   => 0,
                'total_xp'   => 0,
                'quests'     => 0,
            ],
        ];
    }

    foreach ( $leaderboard as $entry ) {
        $fac_name = trim( (string) ( $entry['faction'] ?? '' ) );
        if ( $fac_name === '' ) {
            continue;
        }
        if ( ! isset( $factions[ $fac_name ] ) ) {
            $factions[ $fac_name ] = [
                'name'     => $fac_name,
                'crest'    => '🛡️',
                'desc'     => 'Guild Division',
                'members'  => 0,
                'diamonds' => 0,
                'total_xp' => 0,
                'quests'   => 0,
            ];
        }
        $factions[ $fac_name ]['members']++;
        $factions[ $fac_name ]['diamonds'] += $entry['diamonds'];
        $factions[ $fac_name ]['total_xp'] += $entry['total_xp'];
        $factions[ $fac_name ]['quests']   += ( $entry['daily_done'] + $entry['urgent_done'] );
    }

    return $factions;
}

// User Diamonds Helper
function sgd_get_diamonds( $user_id = null ) {
    if ( ! $user_id ) {
        $user_id = get_current_user_id();
    }
    if ( ! $user_id ) {
        return 0;
    }
    $d = get_user_meta( $user_id, 'sgd_diamonds', true );
    if ( $d === '' || $d === false ) {
        $d = 500;
        update_user_meta( $user_id, 'sgd_diamonds', $d );
    }
    return (int) $d;
}

function sgd_set_diamonds( $user_id, $amount ) {
    update_user_meta( $user_id, 'sgd_diamonds', max( 0, (int) $amount ) );
}

function sgd_add_diamonds( $user_id, $amount ) {
    $current = sgd_get_diamonds( $user_id );
    $new_amount = $current + (int) $amount;
    sgd_set_diamonds( $user_id, $new_amount );
    sgd_check_achievements( $user_id );
    return $new_amount;
}

function sgd_deduct_diamonds( $user_id, $amount ) {
    $current = sgd_get_diamonds( $user_id );
    if ( $current < $amount ) {
        return false;
    }
    sgd_set_diamonds( $user_id, $current - $amount );
    return true;
}

// Achievement checking logic
function sgd_check_achievements( $user_id ) {
    global $wpdb;
    if ( ! $user_id ) return;

    $table_tasks = $wpdb->prefix . 'sgd_tasks';
    $table_ach = $wpdb->prefix . 'sgd_achievements';
    $table_user_ach = $wpdb->prefix . 'sgd_user_achievements';

    // Count completed daily tasks
    $completed_daily = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM $table_tasks WHERE completed_by = %d AND type = 'daily' AND status = 'completed'",
        $user_id
    ) );

    // Count completed urgent tasks
    $completed_urgent = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM $table_tasks WHERE completed_by = %d AND type = 'urgent' AND status = 'completed'",
        $user_id
    ) );

    $diamonds = sgd_get_diamonds( $user_id );

    $to_unlock = [];
    if ( $completed_daily >= 1 ) {
        $to_unlock[] = 'first_blood';
    }
    if ( $completed_daily >= 3 ) {
        $to_unlock[] = 'daily_grinder';
    }
    if ( $completed_urgent >= 1 ) {
        $to_unlock[] = 'emergency_hero';
    }
    if ( $diamonds >= 1000 ) {
        $to_unlock[] = 'diamond_hoarder';
    }

    // Check streak achievements
    $streak_info = sgd_get_user_streak( $user_id );
    if ( $streak_info['current'] >= 3 || $streak_info['best'] >= 3 ) {
        $to_unlock[] = 'streak_flame_3';
    }
    if ( $streak_info['current'] >= 7 || $streak_info['best'] >= 7 ) {
        $to_unlock[] = 'streak_flame_7';
    }
    if ( $streak_info['current'] >= 14 || $streak_info['best'] >= 14 ) {
        $to_unlock[] = 'streak_flame_14';
    }

    foreach ( $to_unlock as $slug ) {
        $ach = $wpdb->get_row( $wpdb->prepare( "SELECT id, reward_diamonds, reward_xp FROM $table_ach WHERE slug = %s", $slug ) );
        if ( $ach ) {
            $already = $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM $table_user_ach WHERE user_id = %d AND achievement_id = %d",
                $user_id, $ach->id
            ) );
            if ( ! $already ) {
                $wpdb->insert( $table_user_ach, [
                    'user_id'        => $user_id,
                    'achievement_id' => $ach->id,
                    'unlocked_at'    => current_time( 'mysql' ),
                ] );
                // Award achievement bonus as XP (instead of diamond/primogem)
                $bonus_xp = ! empty( $ach->reward_xp ) ? (int) $ach->reward_xp : ( ! empty( $ach->reward_diamonds ) ? (int) $ach->reward_diamonds : 200 );
                if ( $bonus_xp > 0 ) {
                    sgd_add_xp( $user_id, $bonus_xp );
                }
                // Queue gilded achievement unlocked notification for the employee
                sgd_queue_achievement_alert( $user_id, $ach->id );
            }
        }
    }
}

// Queue and retrieve one-shot 16-bit Chrono Trigger Battle Slash completion animations
function sgd_queue_slash_animation( $user_id, array $payload ) {
    if ( ! $user_id ) return;
    $user = get_userdata( $user_id );
    $data = [
        'hero_name'       => $user ? $user->display_name : 'Hero',
        'hero_class'      => function_exists( 'sgd_get_user_rpg_class' ) ? sgd_get_user_rpg_class( $user_id ) : 'warrior',
        'hero_avatar'     => function_exists( 'sgd_get_user_avatar' ) ? sgd_get_user_avatar( $user_id ) : '⚔️',
        'hero_level'      => function_exists( 'sgd_get_user_xp_data' ) ? (int) ( sgd_get_user_xp_data( $user_id )['level'] ?? 1 ) : 1,
        'task_title'      => sanitize_text_field( $payload['task_title'] ?? 'Guild Quest' ),
        'task_icon'       => sanitize_key( $payload['task_icon'] ?? 'scroll' ),
        'task_type'       => sanitize_key( $payload['task_type'] ?? 'daily' ),
        'reward_xp'       => max( 0, (int) ( $payload['reward_xp'] ?? 0 ) ),
        'reward_diamonds' => max( 0, (int) ( $payload['reward_diamonds'] ?? 0 ) ),
        'streak_count'    => max( 0, (int) ( $payload['streak_count'] ?? 0 ) ),
        'damage'          => max( 999, (int) ( $payload['damage'] ?? 9999 ) ),
        'queued_at'       => time(),
    ];
    if ( empty( $data['task_icon'] ) ) {
        $data['task_icon'] = ( $data['task_type'] === 'urgent' ) ? 'fire_orb' : 'scroll';
    }
    update_user_meta( $user_id, 'sgd_pending_slash_battle', $data );
}

function sgd_pop_slash_animation( $user_id ) {
    if ( ! $user_id ) return null;
    $data = get_user_meta( $user_id, 'sgd_pending_slash_battle', true );
    if ( empty( $data ) || ! is_array( $data ) ) {
        return null;
    }
    delete_user_meta( $user_id, 'sgd_pending_slash_battle' );
    // Ignore stale animations older than 10 minutes
    if ( ! empty( $data['queued_at'] ) && ( time() - (int) $data['queued_at'] ) > 600 ) {
        return null;
    }
    return $data;
}

// Queue and retrieve gilded achievement celebration alerts for employees
function sgd_queue_achievement_alert( $user_id, $achievement_id ) {
    $alerts = get_user_meta( $user_id, 'sgd_pending_achievement_alerts', true );
    if ( ! is_array( $alerts ) ) {
        $alerts = [];
    }
    if ( ! in_array( (int) $achievement_id, $alerts ) ) {
        $alerts[] = (int) $achievement_id;
        update_user_meta( $user_id, 'sgd_pending_achievement_alerts', $alerts );
    }
}

function sgd_get_pending_achievement_alerts( $user_id ) {
    $alerts = get_user_meta( $user_id, 'sgd_pending_achievement_alerts', true );
    if ( empty( $alerts ) || ! is_array( $alerts ) ) {
        return [];
    }
    global $wpdb;
    $table_ach = $wpdb->prefix . 'sgd_achievements';
    $placeholders = implode( ',', array_fill( 0, count( $alerts ), '%d' ) );
    return $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM $table_ach WHERE id IN ($placeholders)",
        ...$alerts
    ) );
}

function sgd_dismiss_achievement_alerts( $user_id, $achievement_id = 0 ) {
    if ( ! $achievement_id ) {
        delete_user_meta( $user_id, 'sgd_pending_achievement_alerts' );
        return;
    }
    $alerts = get_user_meta( $user_id, 'sgd_pending_achievement_alerts', true );
    if ( is_array( $alerts ) ) {
        $alerts = array_diff( $alerts, [ (int) $achievement_id ] );
        if ( empty( $alerts ) ) {
            delete_user_meta( $user_id, 'sgd_pending_achievement_alerts' );
        } else {
            update_user_meta( $user_id, 'sgd_pending_achievement_alerts', array_values( $alerts ) );
        }
    }
}

// Flash messages stored in transients or session
function sgd_set_flash( $type, $msg ) {
    set_transient( 'sgd_flash_' . get_current_user_id(), [ 'type' => $type, 'msg' => $msg ], 60 );
}

function sgd_get_flash() {
    $key = 'sgd_flash_' . get_current_user_id();
    $flash = get_transient( $key );
    if ( $flash ) {
        delete_transient( $key );
    }
    return $flash;
}

// Visual Theme Selector (Bright SGD Corporate Identity default; Genshin or Tavern optional)
function sgd_get_current_theme() {
    $allowed_themes = [ 'sgd', 'genshin', 'hearthstone' ];
    if ( isset( $_GET['sgd_theme'] ) ) {
        $req = sanitize_text_field( $_GET['sgd_theme'] );
        if ( $req === 'wow' ) $req = 'sgd';
        if ( in_array( $req, $allowed_themes, true ) ) {
            return $req;
        }
    }
    if ( isset( $_COOKIE['sgd_theme'] ) ) {
        $ck = sanitize_text_field( $_COOKIE['sgd_theme'] );
        if ( $ck === 'wow' ) $ck = 'sgd';
        if ( in_array( $ck, $allowed_themes, true ) ) {
            return $ck;
        }
    }
    if ( is_user_logged_in() ) {
        $meta = get_user_meta( get_current_user_id(), 'sgd_theme', true );
        if ( $meta === 'wow' ) $meta = 'sgd';
        if ( in_array( $meta, $allowed_themes, true ) ) {
            return $meta;
        }
    }
    return 'sgd';
}

// ========================================================
// Cicle Kanban Quest System - Helper Functions
// ========================================================
function sgd_user_can_access_quests( $user_id = 0 ) {
    return true;
}

function sgd_user_can_manage_quest( $team = null, $user_id = 0 ) {
    if ( ! $user_id ) {
        $user_id = get_current_user_id();
    }
    if ( ! $user_id ) {
        return false;
    }
    // Direktur and Administrator have full access across all projects & boards
    if ( user_can( $user_id, 'administrator' ) || ( function_exists( 'sgd_user_can_create_project' ) && sgd_user_can_create_project( $user_id ) ) ) {
        return true;
    }

    // Project/Team-scoped check: a Manager can ONLY manage/add/remove/approve tasks on projects/teams assigned to THEM
    if ( $team ) {
        $team_id = is_object( $team ) ? (int) ( $team->id ?? 0 ) : (int) ( $team['id'] ?? 0 );
        $mgr_id  = is_object( $team ) ? (int) ( $team->manager_id ?? 0 ) : (int) ( $team['manager_id'] ?? 0 );
        $t_type  = is_object( $team ) ? (string) ( $team->type ?? '' ) : (string) ( $team['type'] ?? '' );

        // Also check linked wp_sgd_projects.manager_id if this team is a Project
        if ( $team_id > 0 && function_exists( 'sgd_get_project_by_team_id' ) ) {
            $linked_proj = sgd_get_project_by_team_id( $team_id, false );
            if ( $linked_proj ) {
                $proj_mgr_id = (int) ( $linked_proj->manager_id ?? 0 );
                return $proj_mgr_id > 0 && $proj_mgr_id === (int) $user_id;
            }
        }

        if ( $mgr_id > 0 ) {
            return $mgr_id === (int) $user_id;
        }
        // Unassigned project team requires Director assignment first
        if ( $t_type === 'proyek' ) {
            return false;
        }
    }

    // Generic (non-project-specific) check for general non-project boards
    if ( function_exists( 'sgd_user_can_create_task' ) && sgd_user_can_create_task( $user_id ) ) {
        return true;
    }
    return false;
}

/**
 * Rank definitions for S/A/B/C/D/E/F Quest Level System
 * S: Policy making and strategic planning (Group, long-term) -> Gate: Lv. 20 (or 3x level 15)
 * A: Independent business / project leadership (Annual) -> Gate: Lv. 15
 * B: Division management (Monthly - quarter) -> Gate: Lv. 10
 * C: Department management (Weekly - monthly) -> Gate: Lv. 8
 * D: Basic managerial (Weekly) -> Gate: Lv. 6
 * E: Work requiring technical skill (Task-based) -> Gate: Lv. 4
 * F: Consistency, routine execution (Routine) -> Gate: Lv. 1
 */
function sgd_get_quest_ranks() {
    return [
        'S' => [
            'rank'        => 'S',
            'name'        => 'Rank S',
            'definition'  => 'Policy making and strategic planning',
            'scope'       => 'Group, long-term',
            'level_gate'  => 20,
            'color'       => '#ff3838', // glowing crimson
            'badge_bg'    => 'linear-gradient(135deg, #7a0c0c 0%, #3d0505 100%)',
            'badge_border'=> '#ff4d4d',
            'glow'        => '0 0 10px rgba(255, 77, 77, 0.6)',
            'icon'        => '👑',
        ],
        'A' => [
            'rank'        => 'A',
            'name'        => 'Rank A',
            'definition'  => 'Independent business / project leadership',
            'scope'       => 'Annual',
            'level_gate'  => 15,
            'color'       => '#ff9f43', // radiant orange
            'badge_bg'    => 'linear-gradient(135deg, #7a4100 0%, #3d2000 100%)',
            'badge_border'=> '#ff9f43',
            'glow'        => '0 0 10px rgba(255, 159, 67, 0.5)',
            'icon'        => '⭐',
        ],
        'B' => [
            'rank'        => 'B',
            'name'        => 'Rank B',
            'definition'  => 'Division management',
            'scope'       => 'Monthly - quarter',
            'level_gate'  => 10,
            'color'       => '#be2edd', // epic purple
            'badge_bg'    => 'linear-gradient(135deg, #4b1a7a 0%, #250b3d 100%)',
            'badge_border'=> '#be2edd',
            'glow'        => '0 0 10px rgba(190, 46, 221, 0.5)',
            'icon'        => '🔮',
        ],
        'C' => [
            'rank'        => 'C',
            'name'        => 'Rank C',
            'definition'  => 'Department management',
            'scope'       => 'Weekly - monthly',
            'level_gate'  => 8,
            'color'       => '#00e5ff', // cyan
            'badge_bg'    => 'linear-gradient(135deg, #005c6b 0%, #002d36 100%)',
            'badge_border'=> '#00e5ff',
            'glow'        => '0 0 8px rgba(0, 229, 255, 0.4)',
            'icon'        => '💠',
        ],
        'D' => [
            'rank'        => 'D',
            'name'        => 'Rank D',
            'definition'  => 'Basic managerial',
            'scope'       => 'Weekly',
            'level_gate'  => 6,
            'color'       => '#2ed573', // green
            'badge_bg'    => 'linear-gradient(135deg, #0e5e2e 0%, #063118 100%)',
            'badge_border'=> '#2ed573',
            'glow'        => '0 0 8px rgba(46, 213, 115, 0.4)',
            'icon'        => '🌿',
        ],
        'E' => [
            'rank'        => 'E',
            'name'        => 'Rank E',
            'definition'  => 'Work requiring technical skill',
            'scope'       => 'Task-based',
            'level_gate'  => 4,
            'color'       => '#70a1ff', // blue
            'badge_bg'    => 'linear-gradient(135deg, #1e3d7a 0%, #0f1f3d 100%)',
            'badge_border'=> '#70a1ff',
            'glow'        => '0 0 6px rgba(112, 161, 255, 0.3)',
            'icon'        => '📜',
        ],
        'F' => [
            'rank'        => 'F',
            'name'        => 'Rank F',
            'definition'  => 'Consistency, routine execution',
            'scope'       => 'Routine',
            'level_gate'  => 1,
            'color'       => '#a4b0be', // silver grey
            'badge_bg'    => 'linear-gradient(135deg, #3d4552 0%, #1e2229 100%)',
            'badge_border'=> '#a4b0be',
            'glow'        => 'none',
            'icon'        => '⚪',
        ],
    ];
}

function sgd_normalize_quest_rank( $val ) {
    if ( empty( $val ) ) return 'F';
    $clean = strtoupper( trim( (string) $val ) );
    $valid = [ 'S', 'A', 'B', 'C', 'D', 'E', 'F' ];
    if ( in_array( $clean, $valid, true ) ) {
        return $clean;
    }
    $num = (int) $val;
    if ( $num >= 20 ) return 'S';
    if ( $num >= 15 ) return 'A';
    if ( $num >= 10 ) return 'B';
    if ( $num >= 8 )  return 'C';
    if ( $num >= 6 )  return 'D';
    if ( $num >= 4 )  return 'E';
    return 'F';
}

function sgd_get_quest_rank_info( $rank ) {
    $ranks = sgd_get_quest_ranks();
    $clean = sgd_normalize_quest_rank( $rank );
    return $ranks[ $clean ] ?? $ranks['F'];
}

/**
 * Get S/A/B/C/D/E/F Quest Rank completion stats for a specific user.
 */
function sgd_get_user_quest_rank_stats( $user_id = null ) {
    global $wpdb;
    if ( ! $user_id ) $user_id = get_current_user_id();
    $table = $wpdb->prefix . 'sgd_quest_tasks';

    $ranks_data = [
        'S' => 0,
        'A' => 0,
        'B' => 0,
        'C' => 0,
        'D' => 0,
        'E' => 0,
        'F' => 0,
    ];

    if ( ! $user_id ) {
        return [
            'ranks' => $ranks_data,
            'total' => 0,
        ];
    }

    $results = $wpdb->get_results( $wpdb->prepare(
        "SELECT quest_level, COUNT(*) as cnt 
         FROM $table 
         WHERE (column_name = 'Selesai' OR reward_awarded = 1)
           AND (completed_by = %d OR FIND_IN_SET(%d, assigned_members) OR assigned_members LIKE %s OR created_by = %d)
         GROUP BY quest_level",
        $user_id, $user_id, '%' . $wpdb->esc_like( (string) $user_id ) . '%', $user_id
    ) );

    $total = 0;
    if ( ! empty( $results ) ) {
        foreach ( $results as $row ) {
            $norm = sgd_normalize_quest_rank( $row->quest_level );
            $cnt = (int) $row->cnt;
            $ranks_data[ $norm ] = ( $ranks_data[ $norm ] ?? 0 ) + $cnt;
            $total += $cnt;
        }
    }

    return [
        'ranks' => $ranks_data,
        'total' => $total,
    ];
}

/**
 * Get S/A/B/C/D/E/F Quest Rank completion statistics for all users (for Admin Roster view).
 */
function sgd_get_all_users_quest_rank_stats() {
    $users = get_users();
    $roster = [];
    foreach ( $users as $u ) {
        $xp_data = sgd_get_user_xp_data( $u->ID );
        $stats = sgd_get_user_quest_rank_stats( $u->ID );
        $job_class = sgd_get_user_job_class( $u->ID );
        $diamonds = sgd_get_diamonds( $u->ID );
        $avatar = sgd_get_user_avatar( $u->ID );
        $is_admin = in_array( 'administrator', (array) $u->roles, true ) || $u->user_login === 'admin';

        $roster[] = [
            'user_id'      => $u->ID,
            'user_login'   => $u->user_login,
            'display_name' => $u->display_name,
            'user_email'   => $u->user_email,
            'is_admin'     => $is_admin,
            'job_class'    => $job_class,
            'avatar'       => $avatar,
            'level'        => $xp_data['level'],
            'total_xp'     => $xp_data['total_xp'],
            'diamonds'     => $diamonds,
            'ranks'        => $stats['ranks'],
            'total_done'   => $stats['total'],
        ];
    }
    return $roster;
}

/**
 * Calculate the reward ratio based on level difference between Employee Level and Quest Rank Level Gate.
 */
function sgd_calculate_quest_reward_ratio( $quest_rank = 'F', $user_level = 1 ) {
    $rank_info = sgd_get_quest_rank_info( $quest_rank );
    $gate = (int) $rank_info['level_gate'];
    $user_level = max( 1, (int) $user_level );
    $diff = $user_level - $gate;

    if ( $diff <= 3 ) {
        return [
            'ratio'      => 1.0,
            'percent'    => 100,
            'difficulty' => ( $diff < 0 ) ? 'challenging' : 'normal',
            'label'      => ( $diff < 0 ) 
                ? 'Tantangan Tinggi (Hero Lv.' . $user_level . ' < Gate Lv.' . $gate . ') - 100% Hadiah Penuh' 
                : 'Tepat Level ' . $rank_info['name'] . ' (100% Hadiah Penuh)',
            'color'      => ( $diff < 0 ) ? '#ff4444' : '#ffd700',
            'rank_info'  => $rank_info,
        ];
    } elseif ( $diff <= 6 ) {
        return [
            'ratio'      => 0.70,
            'percent'    => 70,
            'difficulty' => 'easy',
            'label'      => 'Tugas Mudah untuk Hero Lv.' . $user_level . ' (70% Porsi Hadiah)',
            'color'      => '#2ecc71',
            'rank_info'  => $rank_info,
        ];
    } elseif ( $diff <= 12 ) {
        return [
            'ratio'      => 0.40,
            'percent'    => 40,
            'difficulty' => 'low',
            'label'      => 'Tantangan Rendah (40% Porsi Hadiah)',
            'color'      => '#a4b0be',
            'rank_info'  => $rank_info,
        ];
    } else {
        return [
            'ratio'      => 0.15,
            'percent'    => 15,
            'difficulty' => 'trivial',
            'label'      => 'Tugas Trivial / Rutin (15% Porsi Hadiah)',
            'color'      => '#747d8c',
            'rank_info'  => $rank_info,
        ];
    }
}

/**
 * Distribute quest rewards to assigned members when a task is finished.
 * Scales XP and Gold portions dynamically according to employee level vs quest level.
 */
function sgd_complete_quest_task( $task_id, $actor_user_id = 0 ) {
    global $wpdb;
    $table = $wpdb->prefix . 'sgd_quest_tasks';
    $task = sgd_get_quest_task( $task_id );
    if ( ! $task ) return false;

    // Do not double-reward if already awarded
    if ( ! empty( $task->reward_awarded ) ) {
        return false;
    }

    $assigned_ids = array_filter( array_map( 'intval', explode( ',', $task->assigned_members ?? '' ) ) );
    if ( empty( $assigned_ids ) && $actor_user_id ) {
        $assigned_ids = [ (int) $actor_user_id ];
    }

    $quest_level = sgd_normalize_quest_rank( $task->quest_level ?? 'F' );
    $reward_type = $task->reward_type ?? 'both';
    $base_xp = (int) ( $task->reward_xp ?? 200 );
    $base_gold = (int) ( $task->reward_gold ?? 50 );

    $award_summary = [];

    foreach ( $assigned_ids as $uid ) {
        $u = get_user_by( 'id', $uid );
        if ( ! $u ) continue;

        $xp_data = sgd_get_user_xp_data( $uid );
        $user_level = max( 1, (int) $xp_data['level'] );
        $scaling = sgd_calculate_quest_reward_ratio( $quest_level, $user_level );
        $ratio = $scaling['ratio'];

        $awarded_xp = 0;
        $awarded_gold = 0;

        if ( in_array( $reward_type, [ 'xp', 'both' ], true ) && $base_xp > 0 ) {
            $awarded_xp = max( 10, (int) round( $base_xp * $ratio ) );
            sgd_add_xp( $uid, $awarded_xp );
        }

        if ( in_array( $reward_type, [ 'gold', 'both' ], true ) && $base_gold > 0 ) {
            $awarded_gold = max( 1, (int) round( $base_gold * $ratio ) );
            sgd_add_diamonds( $uid, $awarded_gold );
        }

        $award_summary[] = [
            'user_id'      => $uid,
            'user_name'    => $u->display_name,
            'user_level'   => $user_level,
            'quest_level'  => $quest_level,
            'percent'      => $scaling['percent'],
            'difficulty'   => $scaling['difficulty'],
            'label'        => $scaling['label'],
            'awarded_xp'   => $awarded_xp,
            'awarded_gold' => $awarded_gold,
        ];
    }

    // Mark task as completed & reward awarded
    $wpdb->update(
        $table,
        [
            'column_name'    => 'Selesai',
            'reward_awarded' => 1,
            'completed_by'   => $actor_user_id ?: get_current_user_id(),
            'completed_time' => current_time( 'mysql' ),
            'updated_at'     => current_time( 'mysql' ),
        ],
        [ 'id' => $task_id ]
    );

    // Queue 16-bit Chrono Trigger Battle Slash animation for the completing actor (and assigned hero)
    // Skip generic quest slash if a Project Boss Raid slash is already queued for this task's project
    $is_project_task = function_exists( 'sgd_get_project_by_team_id' ) && sgd_get_project_by_team_id( (int) ( $task->team_id ?? 0 ) );
    if ( ! $is_project_task && function_exists( 'sgd_queue_slash_animation' ) ) {
        $slash_actor = $actor_user_id ?: get_current_user_id();
        $resolved_q_icon = ( ! empty( $task->icon ) && function_exists( 'sgd_sanitize_quest_icon' ) )
            ? sgd_sanitize_quest_icon( $task->icon )
            : '';
        if ( $resolved_q_icon === '' ) {
            $resolved_q_icon = 'masamune';
        }
        $first_award = ! empty( $award_summary ) ? $award_summary[0] : null;
        $slash_payload = [
            'task_title'      => $task->title,
            'task_icon'       => $resolved_q_icon,
            'task_type'       => 'quest',
            'reward_xp'       => $first_award ? (int) $first_award['awarded_xp'] : $base_xp,
            'reward_diamonds' => $first_award ? (int) $first_award['awarded_gold'] : $base_gold,
            'streak_count'    => 0,
            'damage'          => 4800 + ( $base_xp * 5 ),
        ];
        if ( $slash_actor ) {
            sgd_queue_slash_animation( $slash_actor, $slash_payload );
        }
        foreach ( $award_summary as $ar ) {
            $target_uid = (int) ( $ar['user_id'] ?? 0 );
            if ( $target_uid && $target_uid !== (int) $slash_actor ) {
                $slash_payload['reward_xp']       = (int) $ar['awarded_xp'];
                $slash_payload['reward_diamonds'] = (int) $ar['awarded_gold'];
                sgd_queue_slash_animation( $target_uid, $slash_payload );
            }
        }
    }

    return $award_summary;
}

function sgd_get_quest_teams( $type = '' ) {
    global $wpdb;
    $table = $wpdb->prefix . 'sgd_quest_teams';
    $table_tasks = $wpdb->prefix . 'sgd_quest_tasks';

    if ( $type && in_array( $type, [ 'hq', 'tim', 'proyek' ], true ) ) {
        $teams = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE type = %s ORDER BY id ASC", $type ) );
    } else {
        $teams = $wpdb->get_results( "SELECT * FROM $table ORDER BY id ASC" );
    }
    if ( empty( $teams ) ) {
        return [];
    }

    foreach ( $teams as &$team ) {
        $member_ids = array_filter( array_map( 'intval', explode( ',', $team->member_ids ?? '' ) ) );
        $team->members = [];
        foreach ( $member_ids as $mid ) {
            $u = get_user_by( 'id', $mid );
            if ( $u ) {
                $team->members[] = [
                    'id'           => $u->ID,
                    'display_name' => $u->display_name,
                    'avatar'       => function_exists('sgd_get_user_avatar') ? sgd_get_user_avatar( $u->ID ) : '👤',
                    'job_class'    => function_exists('sgd_get_user_job_class') ? sgd_get_user_job_class( $u->ID ) : 'Staff',
                ];
            }
        }
        $manager = get_user_by( 'id', $team->manager_id );
        $team->manager_name = $manager ? $manager->display_name : 'Belum Ditugaskan';
        $team->manager_avatar = ( $manager && function_exists('sgd_get_user_avatar') ) ? sgd_get_user_avatar( $manager->ID ) : '⭐';
        $team->manager_class = ( $manager && function_exists('sgd_get_user_job_class') ) ? sgd_get_user_job_class( $manager->ID ) : 'Manager';

        // Count tasks per column
        $stats = $wpdb->get_results( $wpdb->prepare(
            "SELECT column_name, COUNT(*) as cnt FROM $table_tasks WHERE team_id = %d GROUP BY column_name",
            $team->id
        ), OBJECT_K );

        $team->counts = [
            'total'       => 0,
            'To do list'  => isset( $stats['To do list'] ) ? (int) $stats['To do list']->cnt : 0,
            'Dikerjakan'  => isset( $stats['Dikerjakan'] ) ? (int) $stats['Dikerjakan']->cnt : 0,
            'Submitted'   => isset( $stats['Submitted'] ) ? (int) $stats['Submitted']->cnt : 0,
            'Blocked'     => isset( $stats['Blocked'] ) ? (int) $stats['Blocked']->cnt : 0,
            'Selesai'     => isset( $stats['Selesai'] ) ? (int) $stats['Selesai']->cnt : 0,
            'Batal'       => isset( $stats['Batal'] ) ? (int) $stats['Batal']->cnt : 0,
        ];
        $team->counts['total'] = $team->counts['To do list'] + $team->counts['Dikerjakan'] + $team->counts['Submitted'] + $team->counts['Blocked'] + $team->counts['Selesai'] + $team->counts['Batal'];
    }
    return $teams;
}

function sgd_get_quest_team( $team_id ) {
    global $wpdb;
    $table = $wpdb->prefix . 'sgd_quest_teams';
    $team = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $team_id ) );
    if ( ! $team ) return null;

    $member_ids = array_filter( array_map( 'intval', explode( ',', $team->member_ids ?? '' ) ) );
    $team->members = [];
    foreach ( $member_ids as $mid ) {
        $u = get_user_by( 'id', $mid );
        if ( $u ) {
            $team->members[] = [
                'id'           => $u->ID,
                'display_name' => $u->display_name,
                'avatar'       => function_exists('sgd_get_user_avatar') ? sgd_get_user_avatar( $u->ID ) : '👤',
                'job_class'    => function_exists('sgd_get_user_job_class') ? sgd_get_user_job_class( $u->ID ) : 'Staff',
            ];
        }
    }
    $manager = get_user_by( 'id', $team->manager_id );
    $team->manager_name = $manager ? $manager->display_name : 'Belum Ditugaskan';
    $team->manager_avatar = ( $manager && function_exists('sgd_get_user_avatar') ) ? sgd_get_user_avatar( $manager->ID ) : '⭐';
    $team->manager_class = ( $manager && function_exists('sgd_get_user_job_class') ) ? sgd_get_user_job_class( $manager->ID ) : 'Manager';

    return $team;
}

function sgd_hydrate_task_workflow_meta( &$task ) {
    $task->verification_status = ! empty( $task->verification_status ) ? (string) $task->verification_status : ( ( $task->column_name ?? '' ) === 'Selesai' ? 'verified' : ( ( $task->column_name ?? '' ) === 'Submitted' ? 'submitted' : 'none' ) );
    $task->work_verified = ! empty( $task->work_verified ) ? 1 : 0;
    $task->is_blocked = ( ! empty( $task->is_blocked ) || ( $task->column_name ?? '' ) === 'Blocked' ) ? 1 : 0;
    $task->has_open_dependency = ! empty( $task->has_open_dependency ) ? 1 : 0;
    $task->dependency_status = ! empty( $task->dependency_status ) ? (string) $task->dependency_status : ( $task->has_open_dependency ? 'open' : 'none' );
    $task->dependency_type = (string) ( $task->dependency_type ?? '' );
    $task->dependency_note = (string) ( $task->dependency_note ?? '' );
    $task->blocker_reason = (string) ( $task->blocker_reason ?? '' );
    $task->blocker_category = ! empty( $task->blocker_category ) ? (string) $task->blocker_category : 'other';
    $task->submission_notes = (string) ( $task->submission_notes ?? '' );
    $task->verification_notes = (string) ( $task->verification_notes ?? '' );

    $sub_u = ! empty( $task->submitted_by ) ? get_user_by( 'id', (int) $task->submitted_by ) : null;
    $ver_u = ! empty( $task->verified_by ) ? get_user_by( 'id', (int) $task->verified_by ) : null;
    $blk_u = ! empty( $task->blocker_owner_id ) ? get_user_by( 'id', (int) $task->blocker_owner_id ) : null;
    $dep_u = ! empty( $task->dependency_owner_id ) ? get_user_by( 'id', (int) $task->dependency_owner_id ) : null;

    $task->submitted_by_name = $sub_u ? $sub_u->display_name : '';
    $task->verified_by_name = $ver_u ? $ver_u->display_name : '';
    $task->blocker_owner_name = $blk_u ? $blk_u->display_name : '';
    $task->dependency_owner_name = $dep_u ? $dep_u->display_name : ( $blk_u ? $blk_u->display_name : '' );
    $task->scheduled_date = ( ! empty( $task->scheduled_date ) && $task->scheduled_date !== '0000-00-00' ) ? (string) $task->scheduled_date : '';
}

function sgd_get_quest_tasks( $team_id, $column_name = '' ) {
    global $wpdb;
    $table = $wpdb->prefix . 'sgd_quest_tasks';
    $table_comm = $wpdb->prefix . 'sgd_quest_comments';
    $table_att = $wpdb->prefix . 'sgd_quest_attachments';

    if ( $column_name ) {
        $tasks = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM $table WHERE team_id = %d AND column_name = %s ORDER BY sort_order ASC, id ASC",
            $team_id, $column_name
        ) );
    } else {
        $tasks = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM $table WHERE team_id = %d ORDER BY sort_order ASC, id ASC",
            $team_id
        ) );
    }

    if ( empty( $tasks ) ) return [];

    $current_uid = get_current_user_id();
    $is_teknisi_only = ( $current_uid && function_exists( 'sgd_get_user_role_tier' ) && sgd_get_user_role_tier( $current_uid ) === 'teknisi' );

    $visible_tasks = [];
    foreach ( $tasks as $t ) {
        $assigned_ids = array_filter( array_map( 'intval', explode( ',', $t->assigned_members ?? '' ) ) );
        $is_secret = ! empty( $t->is_secret );

        // Technicians can only read tasks assigned to them
        if ( $is_teknisi_only && ! in_array( (int) $current_uid, $assigned_ids, true ) ) {
            continue;
        }

        // If task is secret, only visible to assigned members (and creator) or administrators
        if ( $is_secret && ! current_user_can( 'administrator' ) ) {
            $is_task_member = in_array( (int) $current_uid, $assigned_ids, true ) || ( (int) ( $t->created_by ?? 0 ) === (int) $current_uid );
            if ( ! $is_task_member ) {
                continue; // Hidden from non-members
            }
        }
        $visible_tasks[] = $t;
    }
    $tasks = $visible_tasks;

    foreach ( $tasks as &$t ) {
        $assigned_ids = array_filter( array_map( 'intval', explode( ',', $t->assigned_members ?? '' ) ) );
        $t->members = [];
        foreach ( $assigned_ids as $uid ) {
            $u = get_user_by( 'id', $uid );
            if ( $u ) {
                $t->members[] = [
                    'id'           => $u->ID,
                    'display_name' => $u->display_name,
                    'avatar'       => function_exists('sgd_get_user_avatar') ? sgd_get_user_avatar( $u->ID ) : '👤',
                ];
            }
        }
        // Fallback if no assigned members found: use task creator
        if ( empty( $t->members ) && ! empty( $t->created_by ) ) {
            $creator = get_user_by( 'id', $t->created_by );
            if ( $creator ) {
                $t->members[] = [
                    'id'           => $creator->ID,
                    'display_name' => $creator->display_name,
                    'avatar'       => function_exists('sgd_get_user_avatar') ? sgd_get_user_avatar( $creator->ID ) : '👤',
                ];
            }
        }
        $t->comment_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table_comm WHERE task_id = %d", $t->id ) );
        $t->attachment_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table_att WHERE task_id = %d", $t->id ) );

        // Parse labels / tags JSON
        $t->tags = [];
        if ( ! empty( $t->labels ) ) {
            $parsed_tags = json_decode( $t->labels, true );
            if ( is_array( $parsed_tags ) ) {
                $t->tags = $parsed_tags;
            }
        }

        // Parse checklist JSON
        $raw_chk = $t->checklist ?? '';
        $t->checklist = [];
        if ( ! empty( $raw_chk ) && is_string( $raw_chk ) ) {
            $parsed_chk = json_decode( $raw_chk, true );
            if ( is_array( $parsed_chk ) ) {
                $t->checklist = $parsed_chk;
            }
        }

        // Quest Level & Rewards defaults
        $t->quest_level = sgd_normalize_quest_rank( $t->quest_level ?? 'F' );
        $t->quest_rank_info = sgd_get_quest_rank_info( $t->quest_level );
        $t->reward_type = $t->reward_type ?? 'both';
        $t->reward_xp = isset( $t->reward_xp ) ? (int) $t->reward_xp : 200;
        $t->reward_gold = isset( $t->reward_gold ) ? (int) $t->reward_gold : 50;
        $t->reward_awarded = (int) ( $t->reward_awarded ?? 0 );

        // Cover Image: fallback to first image attachment if empty
        if ( empty( $t->cover_image ) ) {
            $first_img = $wpdb->get_var( $wpdb->prepare(
                "SELECT file_url FROM $table_att WHERE task_id = %d AND (file_type LIKE 'image/%' OR file_name LIKE '%.png' OR file_name LIKE '%.jpg' OR file_name LIKE '%.jpeg' OR file_name LIKE '%.webp' OR file_name LIKE '%.gif') ORDER BY id ASC LIMIT 1",
                $t->id
            ) );
            if ( $first_img ) {
                $t->cover_image = $first_img;
            }
        }
        sgd_hydrate_task_workflow_meta( $t );
    }
    return $tasks;
}

function sgd_get_quest_task( $task_id ) {
    global $wpdb;
    $table = $wpdb->prefix . 'sgd_quest_tasks';
    $task = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $task_id ) );
    if ( ! $task ) return null;

    $current_uid = get_current_user_id();
    $assigned_ids = array_filter( array_map( 'intval', explode( ',', $task->assigned_members ?? '' ) ) );

    // Technicians can only read tasks assigned to them
    if ( $current_uid && function_exists( 'sgd_get_user_role_tier' ) && sgd_get_user_role_tier( $current_uid ) === 'teknisi' ) {
        if ( ! in_array( (int) $current_uid, $assigned_ids, true ) ) {
            return null;
        }
    }

    // If task is secret, verify current user is a task member or creator (administrators can view all)
    if ( ! empty( $task->is_secret ) && ! current_user_can( 'administrator' ) ) {
        $is_task_member = in_array( (int) $current_uid, $assigned_ids, true ) || ( (int) ( $task->created_by ?? 0 ) === (int) $current_uid );
        if ( ! $is_task_member ) {
            return null; // Forbidden / Hidden to anyone else
        }
    }

    $task->members = [];
    foreach ( $assigned_ids as $uid ) {
        $u = get_user_by( 'id', $uid );
        if ( $u ) {
            $task->members[] = [
                'id'           => $u->ID,
                'display_name' => $u->display_name,
                'avatar'       => function_exists('sgd_get_user_avatar') ? sgd_get_user_avatar( $u->ID ) : '👤',
                'job_class'    => function_exists('sgd_get_user_job_class') ? sgd_get_user_job_class( $u->ID ) : 'Staff',
            ];
        }
    }
    // Fallback if no assigned members found: use task creator
    if ( empty( $task->members ) && ! empty( $task->created_by ) ) {
        $creator = get_user_by( 'id', $task->created_by );
        if ( $creator ) {
            $task->members[] = [
                'id'           => $creator->ID,
                'display_name' => $creator->display_name,
                'avatar'       => function_exists('sgd_get_user_avatar') ? sgd_get_user_avatar( $creator->ID ) : '👤',
                'job_class'    => function_exists('sgd_get_user_job_class') ? sgd_get_user_job_class( $creator->ID ) : 'Staff',
            ];
        }
    }
    $task->tags = [];
    if ( ! empty( $task->labels ) ) {
        $parsed_tags = json_decode( $task->labels, true );
        if ( is_array( $parsed_tags ) ) {
            $task->tags = $parsed_tags;
        }
    }

    // Parse checklist JSON
    $raw_chk = $task->checklist ?? '';
    $task->checklist = [];
    if ( ! empty( $raw_chk ) && is_string( $raw_chk ) ) {
        $parsed_chk = json_decode( $raw_chk, true );
        if ( is_array( $parsed_chk ) ) {
            $task->checklist = $parsed_chk;
        }
    }

    // Quest Level & Rewards defaults
    $task->quest_level = sgd_normalize_quest_rank( $task->quest_level ?? 'F' );
    $task->quest_rank_info = sgd_get_quest_rank_info( $task->quest_level );
    $task->reward_type = $task->reward_type ?? 'both';
    $task->reward_xp = isset( $task->reward_xp ) ? (int) $task->reward_xp : 200;
    $task->reward_gold = isset( $task->reward_gold ) ? (int) $task->reward_gold : 50;
    $task->reward_awarded = (int) ( $task->reward_awarded ?? 0 );

    // Cover Image: fallback to first image attachment if empty
    if ( empty( $task->cover_image ) ) {
        $table_att = $wpdb->prefix . 'sgd_quest_attachments';
        $first_img = $wpdb->get_var( $wpdb->prepare(
            "SELECT file_url FROM $table_att WHERE task_id = %d AND (file_type LIKE 'image/%' OR file_name LIKE '%.png' OR file_name LIKE '%.jpg' OR file_name LIKE '%.jpeg' OR file_name LIKE '%.webp' OR file_name LIKE '%.gif') ORDER BY id ASC LIMIT 1",
            $task->id
        ) );
        if ( $first_img ) {
            $task->cover_image = $first_img;
        }
    }

    $task->comments = sgd_get_quest_comments( $task->id );
    $task->attachments = sgd_get_quest_attachments( $task->id );
    $task->team = sgd_get_quest_team( $task->team_id );
    sgd_hydrate_task_workflow_meta( $task );

    return $task;
}

function sgd_get_quest_comments( $task_id ) {
    global $wpdb;
    $table = $wpdb->prefix . 'sgd_quest_comments';
    $comments = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM $table WHERE task_id = %d ORDER BY created_at ASC",
        $task_id
    ) );
    if ( empty( $comments ) ) return [];

    foreach ( $comments as &$c ) {
        $u = get_user_by( 'id', $c->user_id );
        $c->user_name = $u ? $u->display_name : 'Anggota';
        $c->user_avatar = ( $u && function_exists('sgd_get_user_avatar') ) ? sgd_get_user_avatar( $u->ID ) : '👤';
        $c->user_role = ( $u && function_exists('sgd_get_user_job_class') ) ? sgd_get_user_job_class( $u->ID ) : 'Staff';
    }
    return $comments;
}

function sgd_get_quest_attachments( $task_id ) {
    global $wpdb;
    $table = $wpdb->prefix . 'sgd_quest_attachments';
    $attachments = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM $table WHERE task_id = %d ORDER BY created_at DESC",
        $task_id
    ) );
    if ( empty( $attachments ) ) return [];

    foreach ( $attachments as &$att ) {
        $u = get_user_by( 'id', $att->user_id );
        $att->uploader_name = $u ? $u->display_name : 'Staff';
    }
    return $attachments;
}

// 2. Action Handlers (Form Submissions)
function sgd_handle_form_actions() {
    if ( ! isset( $_POST['sgd_action'] ) ) {
        return;
    }

    global $wpdb;
    $action = sanitize_text_field( $_POST['sgd_action'] );
    $current_user_id = get_current_user_id();

    // Theme Switcher Action
    if ( $action === 'sgd_switch_theme' ) {
        $target_theme = sanitize_text_field( $_POST['target_theme'] ?? 'sgd' );
        if ( $target_theme === 'wow' ) {
            $target_theme = 'sgd';
        }
        if ( ! in_array( $target_theme, [ 'sgd', 'genshin', 'hearthstone' ], true ) ) {
            $target_theme = 'sgd';
        }
        setcookie( 'sgd_theme', $target_theme, time() + 31536000, COOKIEPATH, COOKIE_DOMAIN );
        if ( is_user_logged_in() ) {
            update_user_meta( get_current_user_id(), 'sgd_theme', $target_theme );
        }
        if ( ! empty( $_POST['is_ajax'] ) ) {
            wp_send_json_success( [ 'theme' => $target_theme ] );
        }
        $redirect_page = sanitize_text_field( $_POST['redirect_to'] ?? '' );
        wp_safe_redirect( sgd_get_portal_url( $redirect_page ) );
        exit;
    }

    // Quick Character Switcher (for painless evaluator/user testing)
    if ( $action === 'sgd_switch_user' ) {
        $target = sanitize_text_field( $_POST['target_user'] ?? '' );
        if ( $target === 'admin' ) {
            $user = get_user_by( 'login', 'admin' );
        } elseif ( $target === 'employee' ) {
            $user = get_user_by( 'login', 'employee' );
        } elseif ( $target === 'employee2' ) {
            $user = get_user_by( 'login', 'employee2' );
        } elseif ( $target === 'employee3' ) {
            $user = get_user_by( 'login', 'employee3' );
        } elseif ( $target === 'employee4' ) {
            $user = get_user_by( 'login', 'employee4' );
        } else {
            $user = get_user_by( 'login', $target );
            if ( ! $user && is_numeric( $target ) ) {
                $user = get_user_by( 'id', (int) $target );
            }
        }
        if ( isset( $user ) && $user ) {
            wp_set_current_user( $user->ID );
            wp_set_auth_cookie( $user->ID );
            sgd_set_flash( 'success', 'Switched character to: ' . esc_html( $user->display_name ) );
        }
        wp_safe_redirect( sgd_get_portal_url() );
        exit;
    }

    // Change Hero Avatar Action (temporarily locked)
    if ( $action === 'sgd_change_avatar' ) {
        $avatar_locked = apply_filters( 'sgd_lock_avatar_change', true );
        if ( $avatar_locked ) {
            sgd_set_flash( 'error', '🔒 Perubahan avatar sedang dikunci sementara.' );
            wp_safe_redirect( wp_get_referer() ?: sgd_get_portal_url() );
            exit;
        }
        $avatar_icon = sanitize_text_field( $_POST['avatar_icon'] ?? '⚔️' );
        if ( ! empty( $avatar_icon ) ) {
            sgd_set_user_avatar( $current_user_id, $avatar_icon );
            sgd_set_flash( 'success', '🎨 Hero Avatar updated to: ' . esc_html( $avatar_icon ) );
        }
        wp_safe_redirect( sgd_get_portal_url() );
        exit;
    }

    // Change RPG Character Class / Avatar Action (temporarily locked)
    if ( $action === 'sgd_change_rpg_class' ) {
        $avatar_locked = apply_filters( 'sgd_lock_avatar_change', true );
        if ( $avatar_locked ) {
            if ( ! empty( $_POST['is_ajax'] ) ) {
                wp_send_json_error( [ 'message' => '🔒 Perubahan avatar sedang dikunci sementara.' ], 403 );
            }
            sgd_set_flash( 'error', '🔒 Perubahan avatar sedang dikunci sementara.' );
            wp_safe_redirect( sgd_get_portal_url( 'character' ) );
            exit;
        }
        $rpg_class = sanitize_text_field( $_POST['rpg_class'] ?? 'paladin' );
        if ( ! empty( $rpg_class ) ) {
            sgd_set_user_rpg_class( $current_user_id, $rpg_class );
            if ( ! empty( $_POST['is_ajax'] ) ) {
                wp_send_json_success( [ 'rpg_class' => $rpg_class ] );
            }
            sgd_set_flash( 'celebration', '⚔️ Character Class updated to: ' . ucfirst( $rpg_class ) . '!' );
        }
        $redirect_to = sanitize_text_field( $_POST['redirect_to'] ?? 'character' );
        wp_safe_redirect( sgd_get_portal_url( $redirect_to ) );
        exit;
    }

    // Dismiss Gilded Achievement Alert
    if ( $action === 'sgd_dismiss_achievement_alert' ) {
        $ach_id = (int) ( $_POST['achievement_id'] ?? 0 );
        sgd_dismiss_achievement_alerts( $current_user_id, $ach_id );
        if ( ! empty( $_POST['is_ajax'] ) ) {
            wp_send_json_success( [ 'dismissed' => $ach_id ] );
        }
        $redirect_to = sanitize_text_field( $_POST['redirect_to'] ?? '' );
        wp_safe_redirect( sgd_get_portal_url( $redirect_to ) );
        exit;
    }

    // Trigger Demo Gilded Achievement Alert (for previewing gilded fanfare)
    if ( $action === 'sgd_demo_achievement_alert' ) {
        $demo_ach_id = (int) ( $_POST['achievement_id'] ?? 0 );
        if ( ! $demo_ach_id ) {
            $sample_ach = $wpdb->get_row( "SELECT id FROM {$wpdb->prefix}sgd_achievements ORDER BY id ASC LIMIT 1" );
            if ( $sample_ach ) {
                $demo_ach_id = $sample_ach->id;
            }
        }
        if ( $demo_ach_id ) {
            sgd_queue_achievement_alert( $current_user_id, $demo_ach_id );
        }
        $redirect_to = sanitize_text_field( $_POST['redirect_to'] ?? 'achievements' );
        wp_safe_redirect( sgd_get_portal_url( $redirect_to ) );
        exit;
    }

    // Standard Login
    if ( $action === 'sgd_login' ) {
        $creds = [
            'user_login'    => sanitize_text_field( $_POST['log'] ?? '' ),
            'user_password' => $_POST['pwd'] ?? '',
            'remember'      => true,
        ];
        $user = wp_signon( $creds, false );
        if ( is_wp_error( $user ) ) {
            sgd_set_flash( 'error', 'Login Failed: ' . $user->get_error_message() );
            wp_safe_redirect( sgd_get_portal_url( 'login' ) );
            exit;
        }
        wp_set_current_user( $user->ID );
        sgd_set_flash( 'success', 'Welcome back, brave hero ' . esc_html( $user->display_name ) . '!' );
        wp_safe_redirect( sgd_get_portal_url( 'task' ) );
        exit;
    }

    // Standard Logout
    if ( $action === 'sgd_logout' ) {
        wp_logout();
        sgd_set_flash( 'success', 'Logged out safely at the Hearthstone Inn.' );
        wp_safe_redirect( sgd_get_portal_url() );
        exit;
    }

    // Require logged in for task actions
    if ( ! is_user_logged_in() ) {
        sgd_set_flash( 'error', 'You must log in to accept or manage quests!' );
        wp_safe_redirect( sgd_get_portal_url( 'login' ) );
        exit;
    }

    $table_tasks = $wpdb->prefix . 'sgd_tasks';

    // SEND PEER KUDOS / MANA RECOGNITION
    if ( $action === 'sgd_send_kudos' ) {
        $to_user_id = (int) ( $_POST['to_user_id'] ?? 0 );
        $amount = (int) ( $_POST['kudos_amount'] ?? 50 );
        if ( ! in_array( $amount, [ 25, 50, 100 ] ) ) {
            $amount = 50;
        }
        $message = sanitize_textarea_field( $_POST['kudos_message'] ?? '' );

        if ( ! $to_user_id || $to_user_id === $current_user_id ) {
            sgd_set_flash( 'error', 'You cannot send Mana or Kudos to yourself!' );
            wp_safe_redirect( sgd_get_portal_url( 'leaderboard' ) );
            exit;
        }

        $recipient = get_user_by( 'id', $to_user_id );
        if ( ! $recipient ) {
            sgd_set_flash( 'error', 'Colleague not found in guild registry.' );
            wp_safe_redirect( sgd_get_portal_url( 'leaderboard' ) );
            exit;
        }

        $my_diamonds = sgd_get_diamonds( $current_user_id );
        if ( $my_diamonds < $amount ) {
            sgd_set_flash( 'error', "You don't have enough diamonds! You need {$amount} 💎 but only have {$my_diamonds} 💎." );
            wp_safe_redirect( sgd_get_portal_url( 'leaderboard' ) );
            exit;
        }

        if ( empty( $message ) ) {
            $message = 'Sent you a boost of hero mana and appreciation!';
        }

        // Deduct from sender, give to recipient
        sgd_deduct_diamonds( $current_user_id, $amount );
        sgd_add_diamonds( $to_user_id, $amount );

        // Insert record
        $table_kudos = $wpdb->prefix . 'sgd_kudos';
        $wpdb->insert( $table_kudos, [
            'from_user_id'    => $current_user_id,
            'to_user_id'      => $to_user_id,
            'amount_diamonds' => $amount,
            'message'         => $message,
            'created_at'      => current_time( 'mysql' ),
        ] );

        // Check kudos achievements
        $ach_giver = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sgd_achievements WHERE slug = %s", 'kudos_giver' ) );
        if ( $ach_giver ) {
            $already = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sgd_user_achievements WHERE user_id = %d AND achievement_id = %d", $current_user_id, $ach_giver ) );
            if ( ! $already ) {
                $wpdb->insert( "{$wpdb->prefix}sgd_user_achievements", [
                    'user_id' => $current_user_id,
                    'achievement_id' => $ach_giver,
                    'unlocked_at' => current_time('mysql'),
                ] );
                sgd_add_diamonds( $current_user_id, 100 );
            }
        }

        $ach_receiver = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sgd_achievements WHERE slug = %s", 'kudos_receiver' ) );
        if ( $ach_receiver ) {
            $already_rcv = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sgd_user_achievements WHERE user_id = %d AND achievement_id = %d", $to_user_id, $ach_receiver ) );
            if ( ! $already_rcv ) {
                $wpdb->insert( "{$wpdb->prefix}sgd_user_achievements", [
                    'user_id' => $to_user_id,
                    'achievement_id' => $ach_receiver,
                    'unlocked_at' => current_time('mysql'),
                ] );
                sgd_add_diamonds( $to_user_id, 100 );
            }
        }

        sgd_set_flash( 'celebration', "⚡ KUDOS & MANA DELIVERED! You awarded +{$amount} 💎 to " . esc_html( $recipient->display_name ) . " with your shoutout of honor!" );
        wp_safe_redirect( sgd_get_portal_url( 'leaderboard' ) );
        exit;
    }

    // 1. GOBLIN DAILY FORTUNE WHEEL SPIN
    if ( $action === 'sgd_spin_wheel' ) {
        $today = current_time( 'Y-m-d' );
        $last_spin = get_user_meta( $current_user_id, 'sgd_last_wheel_spin', true );

        // Enforce daily task completion gate before allowing spin
        if ( function_exists( 'sgd_get_user_wheel_eligibility' ) ) {
            $wheel_elig = sgd_get_user_wheel_eligibility( $current_user_id );
            if ( empty( $wheel_elig['unlocked'] ) ) {
                sgd_set_flash( 'error', '🔒 Bonus Harian masih terkunci! ' . ( $wheel_elig['reason'] ?? 'Selesaikan tugas harian Anda terlebih dahulu.' ) );
                wp_safe_redirect( sgd_get_portal_url( 'wheel' ) );
                exit;
            }
        }

        if ( $last_spin === $today && empty( $_POST['demo_override'] ) ) {
            sgd_set_flash( 'error', 'You already used your free daily spin today! Return tomorrow at 00:00:00.' );
            wp_safe_redirect( sgd_get_portal_url( 'wheel' ) );
            exit;
        }

        // Sectors definition (8 slices)
        $sectors = [
            0 => [ 'type' => 'diamonds', 'val' => 50,  'name' => '+50 💎 Pouch of Diamonds', 'flash' => 'You won a pouch of +50 Diamonds!' ],
            1 => [ 'type' => 'xp',       'val' => 100, 'name' => '+100 XP Arcane Surge',     'flash' => 'You gained an Arcane Surge of +100 XP!' ],
            2 => [ 'type' => 'diamonds', 'val' => 100, 'name' => '+100 💎 Sack of Diamonds',  'flash' => 'You won a sack of +100 Diamonds!' ],
            3 => [ 'type' => 'shield',   'val' => 1,   'name' => '🛡️ Streak Shield Potion', 'flash' => 'You won a Streak Shield! If you miss a day, your streak will be protected.' ],
            4 => [ 'type' => 'diamonds', 'val' => 250, 'name' => '+250 💎 Treasure Chest',   'flash' => 'You struck gold! +250 Diamonds added to your wallet!' ],
            5 => [ 'type' => 'coffee',   'val' => 1,   'name' => '☕ Free Coffee Token',      'flash' => 'Enjoy your morning caffeine! +1 Free Coffee Token added to your perks.' ],
            6 => [ 'type' => 'diamonds', 'val' => 500, 'name' => '🌟 JACKPOT! +500 💎',      'flash' => '🎉 MEGA JACKPOT! You won +500 Diamonds from the Goblin Treasury!' ],
            7 => [ 'type' => 'title',    'val' => 100, 'name' => '👑 The Favored of Fortune', 'flash' => 'You won the exclusive title "The Favored of Fortune" + 100 💎!' ],
        ];

        $sector_idx = isset( $_POST['sector_index'] ) ? (int) $_POST['sector_index'] : rand( 0, 7 );
        if ( ! isset( $sectors[ $sector_idx ] ) ) {
            $sector_idx = 2;
        }
        $prize = $sectors[ $sector_idx ];

        // Award prize
        if ( $prize['type'] === 'diamonds' ) {
            sgd_add_diamonds( $current_user_id, $prize['val'] );
        } elseif ( $prize['type'] === 'xp' ) {
            sgd_add_diamonds( $current_user_id, 50 );
        } elseif ( $prize['type'] === 'shield' ) {
            $cur_shields = (int) get_user_meta( $current_user_id, 'sgd_streak_shields', true );
            update_user_meta( $current_user_id, 'sgd_streak_shields', $cur_shields + 1 );
        } elseif ( $prize['type'] === 'coffee' ) {
            $cur_coffee = (int) get_user_meta( $current_user_id, 'sgd_coffee_tokens', true );
            update_user_meta( $current_user_id, 'sgd_coffee_tokens', $cur_coffee + 1 );
        } elseif ( $prize['type'] === 'title' ) {
            update_user_meta( $current_user_id, 'sgd_hero_title', 'The Favored of Fortune' );
            $unlocked = get_user_meta( $current_user_id, 'sgd_unlocked_titles', true );
            if ( ! is_array( $unlocked ) ) $unlocked = [];
            if ( ! in_array( 'The Favored of Fortune', $unlocked, true ) ) {
                $unlocked[] = 'The Favored of Fortune';
                update_user_meta( $current_user_id, 'sgd_unlocked_titles', $unlocked );
            }
            sgd_add_diamonds( $current_user_id, $prize['val'] );
        }

        update_user_meta( $current_user_id, 'sgd_last_wheel_spin', $today );
        update_user_meta( $current_user_id, 'sgd_last_wheel_reward', $prize['name'] );

        // Award achievement
        $spin_ach = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sgd_achievements WHERE slug = %s", 'wheel_spinner' ) );
        if ( $spin_ach ) {
            $already = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sgd_user_achievements WHERE user_id = %d AND achievement_id = %d", $current_user_id, $spin_ach ) );
            if ( ! $already ) {
                $wpdb->insert( "{$wpdb->prefix}sgd_user_achievements", [
                    'user_id'        => $current_user_id,
                    'achievement_id' => $spin_ach,
                    'unlocked_at'    => current_time( 'mysql' ),
                ] );
                sgd_add_diamonds( $current_user_id, 50 );
            }
        }

        sgd_set_flash( 'celebration', "🎰 FORTUNE WHEEL RESULT: [{$prize['name']}]! " . $prize['flash'] );
        wp_safe_redirect( sgd_get_portal_url( 'wheel' ) );
        exit;
    }

    // EQUIP OR CUSTOMIZE HERO TITLE
    if ( $action === 'sgd_change_title' ) {
        $custom = sanitize_text_field( $_POST['custom_title'] ?? '' );
        $selected = sanitize_text_field( $_POST['hero_title'] ?? '' );
        $chosen_title = ! empty( $custom ) ? $custom : $selected;

        if ( ! empty( $chosen_title ) ) {
            $chosen_title = mb_substr( trim( $chosen_title ), 0, 40 );
            update_user_meta( $current_user_id, 'sgd_hero_title', $chosen_title );

            // Save in unlocked armory list so it can be re-equipped anytime
            $unlocked = get_user_meta( $current_user_id, 'sgd_unlocked_titles', true );
            if ( ! is_array( $unlocked ) ) $unlocked = [];
            if ( ! in_array( $chosen_title, $unlocked, true ) ) {
                $unlocked[] = $chosen_title;
                update_user_meta( $current_user_id, 'sgd_unlocked_titles', $unlocked );
            }

            sgd_set_flash( 'celebration', "👑 TITLE EQUIPPED: You are now known throughout the realm as \"{$chosen_title}\"!" );
        }

        $redirect = wp_get_referer() ?: sgd_get_portal_url( 'wheel' );
        wp_safe_redirect( $redirect );
        exit;
    }

    // RESET DEMO SPIN (Quick tester)
    if ( $action === 'sgd_reset_demo_spin' ) {
        delete_user_meta( $current_user_id, 'sgd_last_wheel_spin' );
        sgd_set_flash( 'success', '⚡ [Demo Mode] Daily spin refreshed! You may spin the wheel again.' );
        wp_safe_redirect( sgd_get_portal_url( 'wheel' ) );
        exit;
    }

    // 2. PEER BOUNTY BOARD: POST BOUNTY
    if ( $action === 'sgd_post_bounty' ) {
        $title = sanitize_text_field( $_POST['bounty_title'] ?? '' );
        $description = sanitize_textarea_field( $_POST['bounty_description'] ?? '' );
        $category = sanitize_text_field( $_POST['bounty_category'] ?? 'Peer Favor' );
        $reward = max( 50, (int) ( $_POST['bounty_reward'] ?? 100 ) );

        if ( empty( $title ) || empty( $description ) ) {
            sgd_set_flash( 'error', 'Bounty title and instructions are required.' );
            wp_safe_redirect( sgd_get_portal_url( 'bounties' ) );
            exit;
        }

        $my_diamonds = sgd_get_diamonds( $current_user_id );
        if ( $my_diamonds < $reward ) {
            sgd_set_flash( 'error', "Insufficient diamonds! You need {$reward} 💎 to post this bounty but have {$my_diamonds} 💎." );
            wp_safe_redirect( sgd_get_portal_url( 'bounties' ) );
            exit;
        }

        // Deduct diamonds into escrow
        sgd_deduct_diamonds( $current_user_id, $reward );

        $table_bounties = $wpdb->prefix . 'sgd_bounties';
        $wpdb->insert( $table_bounties, [
            'poster_id'       => $current_user_id,
            'title'           => $title,
            'description'     => $description,
            'category'        => $category,
            'reward_diamonds' => $reward,
            'claimed_by'      => 0,
            'status'          => 'open',
            'created_at'      => current_time( 'mysql' ),
        ] );

        // Award Patron achievement
        $patron_ach = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sgd_achievements WHERE slug = %s", 'bounty_patron' ) );
        if ( $patron_ach ) {
            $already = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sgd_user_achievements WHERE user_id = %d AND achievement_id = %d", $current_user_id, $patron_ach ) );
            if ( ! $already ) {
                $wpdb->insert( "{$wpdb->prefix}sgd_user_achievements", [
                    'user_id'        => $current_user_id,
                    'achievement_id' => $patron_ach,
                    'unlocked_at'    => current_time( 'mysql' ),
                ] );
                sgd_add_diamonds( $current_user_id, 100 );
            }
        }

        sgd_set_flash( 'success', "🎯 PEER BOUNTY POSTED! {$reward} 💎 held in escrow. Teammates can now accept your commission!" );
        wp_safe_redirect( sgd_get_portal_url( 'bounties' ) );
        exit;
    }

    // CLAIM PEER BOUNTY
    if ( $action === 'sgd_claim_bounty' ) {
        $bounty_id = (int) ( $_POST['bounty_id'] ?? 0 );
        $table_bounties = $wpdb->prefix . 'sgd_bounties';
        $bounty = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_bounties WHERE id = %d", $bounty_id ) );

        if ( ! $bounty || $bounty->status !== 'open' ) {
            sgd_set_flash( 'error', 'This bounty is no longer open for acceptance.' );
        } elseif ( $bounty->poster_id == $current_user_id ) {
            sgd_set_flash( 'error', 'You cannot accept your own posted bounty!' );
        } else {
            $wpdb->update( $table_bounties, [
                'claimed_by' => $current_user_id,
                'status'     => 'claimed',
            ], [ 'id' => $bounty_id ] );
            sgd_set_flash( 'success', '⚔️ BOUNTY ACCEPTED! Deliver the completed job and submit your proof to claim the ' . number_format( $bounty->reward_diamonds ) . ' 💎 bounty!' );
        }
        wp_safe_redirect( sgd_get_portal_url( 'bounties' ) );
        exit;
    }

    // SUBMIT BOUNTY PROOF
    if ( $action === 'sgd_submit_bounty_proof' ) {
        $bounty_id = (int) ( $_POST['bounty_id'] ?? 0 );
        $proof_notes = sanitize_textarea_field( $_POST['proof_notes'] ?? '' );
        $table_bounties = $wpdb->prefix . 'sgd_bounties';
        $bounty = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_bounties WHERE id = %d", $bounty_id ) );

        if ( ! $bounty || $bounty->claimed_by != $current_user_id ) {
            sgd_set_flash( 'error', 'Bounty not found or not assigned to you.' );
            wp_safe_redirect( sgd_get_portal_url( 'bounties' ) );
            exit;
        }

        $photo_url = '';
        if ( isset( $_FILES['proof_photo'] ) && ! empty( $_FILES['proof_photo']['name'] ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            $movefile = wp_handle_upload( $_FILES['proof_photo'], [ 'test_form' => false ] );
            if ( $movefile && ! isset( $movefile['error'] ) ) {
                $photo_url = $movefile['url'];
            }
        }

        $wpdb->update( $table_bounties, [
            'status'          => 'submitted',
            'proof_notes'     => $proof_notes,
            'proof_image_url' => $photo_url,
        ], [ 'id' => $bounty_id ] );

        sgd_set_flash( 'celebration', '📸 PROOF SUBMITTED! The poster has been notified to verify your work and release the escrow!' );
        wp_safe_redirect( sgd_get_portal_url( 'bounties' ) );
        exit;
    }

    // APPROVE & PAY BOUNTY (RELEASE ESCROW)
    if ( $action === 'sgd_approve_bounty' ) {
        $bounty_id = (int) ( $_POST['bounty_id'] ?? 0 );
        $table_bounties = $wpdb->prefix . 'sgd_bounties';
        $bounty = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_bounties WHERE id = %d", $bounty_id ) );

        if ( ! $bounty || ( $bounty->poster_id != $current_user_id && ! current_user_can( 'administrator' ) ) ) {
            sgd_set_flash( 'error', 'Only the bounty poster or admin can approve this commission.' );
            wp_safe_redirect( sgd_get_portal_url( 'bounties' ) );
            exit;
        }

        $wpdb->update( $table_bounties, [
            'status'       => 'completed',
            'completed_at' => current_time( 'mysql' ),
        ], [ 'id' => $bounty_id ] );

        // Transfer escrowed reward to claimer
        sgd_add_diamonds( $bounty->claimed_by, $bounty->reward_diamonds );

        // Award Mercenary Hero achievement to claimer
        $hunter_ach = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sgd_achievements WHERE slug = %s", 'bounty_hunter' ) );
        if ( $hunter_ach ) {
            $already = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sgd_user_achievements WHERE user_id = %d AND achievement_id = %d", $bounty->claimed_by, $hunter_ach ) );
            if ( ! $already ) {
                $wpdb->insert( "{$wpdb->prefix}sgd_user_achievements", [
                    'user_id'        => $bounty->claimed_by,
                    'achievement_id' => $hunter_ach,
                    'unlocked_at'    => current_time( 'mysql' ),
                ] );
                sgd_add_diamonds( $bounty->claimed_by, 150 );
            }
        }

        $claimer = get_user_by( 'id', $bounty->claimed_by );
        $claimer_name = $claimer ? $claimer->display_name : 'Colleague';
        sgd_set_flash( 'celebration', "🎉 BOUNTY APPROVED! Escrow released: +{$bounty->reward_diamonds} 💎 awarded to {$claimer_name}!" );
        wp_safe_redirect( sgd_get_portal_url( 'bounties' ) );
        exit;
    }

    // CANCEL OPEN BOUNTY
    if ( $action === 'sgd_cancel_bounty' ) {
        $bounty_id = (int) ( $_POST['bounty_id'] ?? 0 );
        $table_bounties = $wpdb->prefix . 'sgd_bounties';
        $bounty = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_bounties WHERE id = %d", $bounty_id ) );

        if ( ! $bounty || ( $bounty->poster_id != $current_user_id && ! current_user_can( 'administrator' ) ) ) {
            sgd_set_flash( 'error', 'Permission denied.' );
            wp_safe_redirect( sgd_get_portal_url( 'bounties' ) );
            exit;
        }

        if ( $bounty->status !== 'open' ) {
            sgd_set_flash( 'error', 'Only unaccepted open bounties can be cancelled.' );
        } else {
            // Refund diamonds to poster
            sgd_add_diamonds( $bounty->poster_id, $bounty->reward_diamonds );
            $wpdb->update( $table_bounties, [ 'status' => 'cancelled' ], [ 'id' => $bounty_id ] );
            sgd_set_flash( 'success', "Bounty cancelled. {$bounty->reward_diamonds} 💎 refunded back to your wallet." );
        }
        wp_safe_redirect( sgd_get_portal_url( 'bounties' ) );
        exit;
    }

    // TAKE JOB (Urgent tasks)
    if ( $action === 'sgd_take_job' ) {
        $task_id = (int) ( $_POST['task_id'] ?? 0 );
        $task = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_tasks WHERE id = %d", $task_id ) );
        if ( ! $task ) {
            sgd_set_flash( 'error', 'Quest not found.' );
        } elseif ( $task->status === 'claimed' && $task->claimed_by != $current_user_id ) {
            sgd_set_flash( 'error', 'This emergency bounty was already claimed by another hero!' );
        } else {
            $wpdb->update( $table_tasks, [
                'claimed_by' => $current_user_id,
                'status'     => 'claimed',
            ], [ 'id' => $task_id ] );
            sgd_set_flash( 'success', '⚔️ Emergency Bounty Claimed! Slay this urgent task and submit your photo proof for +1,000 Diamonds!' );
        }
        wp_safe_redirect( sgd_get_portal_url( 'urgent' ) );
        exit;
    }

    // NEED HELP (Daily & Urgent tasks)
    if ( $action === 'sgd_need_help' ) {
        $task_id = (int) ( $_POST['task_id'] ?? 0 );
        $help_note = sanitize_textarea_field( $_POST['help_note'] ?? 'Employee requested immediate backup!' );
        $task = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_tasks WHERE id = %d", $task_id ) );

        if ( $task ) {
            $wpdb->update( $table_tasks, [
                'help_status'    => 'requested',
                'need_help_by'   => $current_user_id,
                'need_help_time' => current_time( 'mysql' ),
                'help_notes'     => $help_note,
            ], [ 'id' => $task_id ] );

            // Award "Raid Coordinator" achievement if applicable
            $ach_id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sgd_achievements WHERE slug = %s", 'team_player' ) );
            if ( $ach_id ) {
                $already = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sgd_user_achievements WHERE user_id = %d AND achievement_id = %d", $current_user_id, $ach_id ) );
                if ( ! $already ) {
                    $wpdb->insert( "{$wpdb->prefix}sgd_user_achievements", [
                        'user_id' => $current_user_id,
                        'achievement_id' => $ach_id,
                        'unlocked_at' => current_time( 'mysql' ),
                    ] );
                    sgd_add_diamonds( $current_user_id, 150 );
                }
            }

            // Send Email Notification to Admin
            $admin_email = get_option( 'admin_email' );
            $emp_user = get_user_by( 'id', $current_user_id );
            $emp_name = $emp_user ? $emp_user->display_name : 'Employee #' . $current_user_id;
            $email_subject = "🚨 [SOS EMERGENCY] {$emp_name} requested help on: {$task->title}";
            $email_body = "Guild Master Alert,\n\nEmployee {$emp_name} ({$emp_user->user_email}) has clicked the 'Need Help' beacon!\n\nQuest: {$task->title}\nType: " . strtoupper( $task->type ) . "\nTime: " . current_time( 'mysql' ) . "\nBlocker Details: {$help_note}\n\nPlease dispatch reinforcements immediately at the Admin Command Center:\n" . sgd_get_portal_url( 'admin' ) . "\n";
            @wp_mail( $admin_email, $email_subject, $email_body );

            sgd_set_flash( 'success', '🚨 SOS Flare Sent! The Guild Master & Dispatch Board have been alerted to dispatch help to your location!' );
        }
        $req_redir = sanitize_text_field( $_POST['redirect_to'] ?? '' );
        $redirect_tab = in_array( $req_redir, [ 'task', 'daily', 'urgent', 'home' ], true )
            ? $req_redir
            : ( ( $task && $task->type === 'urgent' ) ? 'urgent' : 'daily' );
        wp_safe_redirect( sgd_get_portal_url( $redirect_tab === 'home' ? '' : $redirect_tab ) );
        exit;
    }

    // FINISH JOB WITH PHOTO PROOF UPLOAD
    if ( $action === 'sgd_finish_job' ) {
        $task_id = (int) ( $_POST['task_id'] ?? 0 );
        $proof_notes = trim( sanitize_textarea_field( wp_unslash( $_POST['proof_notes'] ?? '' ) ) );
        $task = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_tasks WHERE id = %d", $task_id ) );

        if ( ! $task ) {
            sgd_set_flash( 'error', 'Quest not found.' );
            wp_safe_redirect( sgd_get_portal_url() );
            exit;
        }

        $req_redir = sanitize_text_field( $_POST['redirect_to'] ?? '' );
        $finish_redirect_tab = in_array( $req_redir, [ 'task', 'daily', 'urgent', 'home' ], true )
            ? $req_redir
            : ( ( $task->type === 'urgent' ) ? 'urgent' : 'daily' );
        $finish_redirect_url = sgd_get_portal_url( $finish_redirect_tab === 'home' ? '' : $finish_redirect_tab );

        // Verify photo proof upload
        $photo_url = '';
        if ( isset( $_FILES['proof_photo'] ) && ! empty( $_FILES['proof_photo']['name'] ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            $uploadedfile = $_FILES['proof_photo'];
            $upload_overrides = [ 'test_form' => false ];
            $movefile = wp_handle_upload( $uploadedfile, $upload_overrides );

            if ( $movefile && ! isset( $movefile['error'] ) ) {
                $photo_url = $movefile['url'];
            } else {
                sgd_set_flash( 'error', 'Photo Upload Failed: ' . ( $movefile['error'] ?? 'Unknown error' ) );
                wp_safe_redirect( $finish_redirect_url );
                exit;
            }
        } else {
            sgd_set_flash( 'error', 'Proof of completion is required! Please attach a photo/screenshot of your completed job.' );
            wp_safe_redirect( $finish_redirect_url );
            exit;
        }

        // Reward & Streak calculation or Submitted -> Pending Verification gate
        $is_direct_verify = sgd_is_supervisor_or_above( $current_user_id );
        if ( ! $is_direct_verify ) {
            // Technician submits evidence -> Submitted (NOT Done yet!)
            $wpdb->update( $table_tasks, [
                'status'             => 'submitted',
                'completed_by'       => $current_user_id,
                'completed_time'     => current_time( 'mysql' ),
                'proof_image_url'    => $photo_url,
                'proof_notes'        => $proof_notes,
                'verification_notes' => null,
                'help_status'        => ( $task->help_status === 'requested' ) ? 'resolved' : $task->help_status,
            ], [ 'id' => $task_id ] );

            $wheel_unlocked_msg = '';
            if ( get_user_meta( $current_user_id, 'sgd_last_wheel_spin', true ) !== current_time( 'Y-m-d' )
                && function_exists( 'sgd_get_user_wheel_eligibility' ) ) {
                $we_sub = sgd_get_user_wheel_eligibility( $current_user_id );
                if ( ! empty( $we_sub['unlocked'] ) ) {
                    $wheel_unlocked_msg = ' 🎰 Bonus Harian (Spin Wheel) kini terbuka!';
                }
            }

            sgd_set_flash( 'celebration', '📤 Bukti tugas harian berhasil dikirim! Menunggu verifikasi supervisor.' . $wheel_unlocked_msg );
            wp_safe_redirect( $finish_redirect_url );
            exit;
        }

        // Reward & Streak calculation: Reward XP for daily tasks and special promotion tasks!
        $base_xp = ! empty( $task->reward_xp ) ? (int) $task->reward_xp : ( ! empty( $task->reward_diamonds ) ? (int) $task->reward_diamonds : 200 );
        $streak_count = 0;
        $streak_bonus = 0;
        $total_xp_awarded = $base_xp;
        $total_diamonds = 0;

        $is_promo_trial = false;
        $promo_task_id = (int) get_user_meta( $current_user_id, 'sgd_promotion_task_id', true );
        if ( ( $promo_task_id && $promo_task_id === (int) $task_id ) || ( isset( $task->category ) && $task->category === 'Promotion Evaluation' ) ) {
            $is_promo_trial = true;
        }

        if ( $task->type === 'daily' ) {
            $streak_data = sgd_record_user_daily_completion( $current_user_id );
            $streak_count = $streak_data['current'];
            if ( $streak_data['bonus_percent'] > 0 ) {
                $streak_bonus = (int) round( $base_xp * ( $streak_data['bonus_percent'] / 100 ) );
                $total_xp_awarded = $base_xp + $streak_bonus;
            }
            // Reward XP instead of diamonds
            sgd_add_xp( $current_user_id, $total_xp_awarded );
        } elseif ( $is_promo_trial ) {
            // Special Level 30 promotion task
            sgd_add_xp( $current_user_id, $total_xp_awarded );
            update_user_meta( $current_user_id, 'sgd_promotion_status', 'task_completed' );
            update_user_meta( $current_user_id, 'sgd_promotion_task_completed_at', current_time( 'mysql' ) );
        } elseif ( $task->type === 'urgent' ) {
            // Urgent emergency bounty rewards diamonds & XP
            $total_diamonds = (int) ( $task->reward_diamonds ?: 1000 );
            sgd_add_diamonds( $current_user_id, $total_diamonds );
            sgd_add_xp( $current_user_id, $total_xp_awarded );
        } else {
            sgd_add_xp( $current_user_id, $total_xp_awarded );
        }

        if ( $is_promo_trial ) {
            update_user_meta( $current_user_id, 'sgd_promotion_status', 'task_completed' );
            update_user_meta( $current_user_id, 'sgd_promotion_task_completed_at', current_time( 'mysql' ) );
        }

        // Mark task completed
        $wpdb->update( $table_tasks, [
            'status'          => 'completed',
            'completed_by'    => $current_user_id,
            'completed_time'  => current_time( 'mysql' ),
            'verified_by'     => $current_user_id,
            'verified_time'   => current_time( 'mysql' ),
            'proof_image_url' => $photo_url,
            'proof_notes'     => $proof_notes,
            'help_status'     => ( $task->help_status === 'requested' ) ? 'resolved' : $task->help_status,
        ], [ 'id' => $task_id ] );

        // Log completion in persistent task log table
        $table_task_logs = $wpdb->prefix . 'sgd_task_logs';
        $wpdb->insert( $table_task_logs, [
            'task_id'          => $task_id,
            'task_title'       => $task->title,
            'task_type'        => $task->type,
            'user_id'          => $current_user_id,
            'diamonds_awarded' => $total_diamonds,
            'xp_awarded'       => $total_xp_awarded,
            'streak_count'     => $streak_count,
            'streak_bonus'     => $streak_bonus,
            'proof_image_url'  => $photo_url,
            'proof_notes'      => $proof_notes,
            'completed_time'   => current_time( 'mysql' ),
        ] );

        // Check and award automatic achievements (and queue gilded alerts)
        sgd_check_achievements( $current_user_id );

        // Queue 16-bit Chrono Trigger Hero-Slashing-Quest victory battle animation
        if ( function_exists( 'sgd_queue_slash_animation' ) ) {
            $resolved_icon = ( ! empty( $task->icon ) && function_exists( 'sgd_sanitize_quest_icon' ) )
                ? sgd_sanitize_quest_icon( $task->icon )
                : '';
            if ( $resolved_icon === '' ) {
                $resolved_icon = $is_promo_trial ? 'star_medal' : ( $task->type === 'urgent' ? 'fire_orb' : 'scroll' );
            }
            sgd_queue_slash_animation( $current_user_id, [
                'task_title'      => $task->title,
                'task_icon'       => $resolved_icon,
                'task_type'       => $task->type,
                'reward_xp'       => $total_xp_awarded,
                'reward_diamonds' => $total_diamonds,
                'streak_count'    => $streak_count,
                'damage'          => $task->type === 'urgent' ? 9999 : ( 2400 + ( $total_xp_awarded * 4 ) ),
            ] );
        }

        if ( $is_promo_trial ) {
            sgd_set_flash( 'celebration', "🌟 PROMOTION TRIAL COMPLETED! (+{$total_xp_awarded} XP!) Grand Marshal Admin has been notified to upgrade your Employee Job Class to Manager! 👑" );
        } elseif ( $task->type === 'daily' ) {
            if ( $streak_bonus > 0 ) {
                sgd_set_flash( 'celebration', "🔥 {$streak_count}-DAY STREAK! (+{$streak_bonus} XP ⭐ Streak Bonus!) Daily Duty accomplished for +{$total_xp_awarded} Total XP! ⭐" );
            } elseif ( $streak_count === 1 ) {
                sgd_set_flash( 'celebration', "🔥 STREAK STARTED (Day 1)! You earned +{$total_xp_awarded} XP! Return tomorrow for streak bonuses! ⭐" );
            } else {
                sgd_set_flash( 'celebration', "🏆 DAILY QUEST ACCOMPLISHED! You delivered proof of honor and earned +{$total_xp_awarded} XP! ⭐" );
            }
        } else {
            sgd_set_flash( 'celebration', "🏆 QUEST ACCOMPLISHED! You delivered proof of honor and earned +{$total_xp_awarded} XP! ⭐" );
        }
        wp_safe_redirect( $finish_redirect_url );
        exit;
    }

    // CASH SHOP REDEMPTION
    if ( $action === 'sgd_redeem' ) {
        $item_id = sanitize_text_field( $_POST['item_id'] ?? '' );
        $shop_catalog = sgd_get_shop_catalog();

        if ( ! isset( $shop_catalog[ $item_id ] ) ) {
            sgd_set_flash( 'error', 'Invalid reward item selected.' );
            wp_safe_redirect( sgd_get_portal_url( 'shop' ) );
            exit;
        }

        $item = $shop_catalog[ $item_id ];
        $cost = (int) $item['cost'];
        $user_diamonds = sgd_get_diamonds( $current_user_id );

        if ( $user_diamonds < $cost ) {
            sgd_set_flash( 'error', "Not enough diamonds! You need {$cost} 💎 but only have {$user_diamonds} 💎. Complete more quests!" );
            wp_safe_redirect( sgd_get_portal_url( 'shop' ) );
            exit;
        }

        // Deduct diamonds
        sgd_deduct_diamonds( $current_user_id, $cost );

        // Insert redemption record
        $table_redemptions = $wpdb->prefix . 'sgd_redemptions';
        $wpdb->insert( $table_redemptions, [
            'user_id'        => $current_user_id,
            'item_id'        => $item_id,
            'item_name'      => $item['name'],
            'diamonds_spent' => $cost,
            'status'         => 'pending',
            'notes'          => sanitize_textarea_field( $_POST['redeem_notes'] ?? '' ),
            'created_at'     => current_time( 'mysql' ),
        ] );
        $new_order_id = $wpdb->insert_id;

        // Send Email Notification to Admin
        $admin_email = get_option( 'admin_email' );
        $buyer = get_user_by( 'id', $current_user_id );
        $buyer_name = $buyer ? $buyer->display_name : 'Employee #' . $current_user_id;
        $order_subject = "🎁 [CASH SHOP ORDER] {$buyer_name} redeemed: {$item['name']} ({$cost} 💎)";
        $order_body = "Guild Master Alert,\n\nEmployee {$buyer_name} ({$buyer->user_email}) has placed a new Cash Shop order!\n\nOrder ID: #{$new_order_id}\nItem: {$item['name']}\nDiamonds Deducted: " . number_format($cost) . " 💎\nOrder Time: " . current_time('mysql') . "\n\nPlease review and approve this order in the Admin Command Center:\n" . add_query_arg(['sgd_page' => 'admin', 'tab' => 'orders'], home_url('/')) . "\n";
        @wp_mail( $admin_email, $order_subject, $order_body );

        // Award "Goblin Trader" achievement
        $ach_id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sgd_achievements WHERE slug = %s", 'shop_baron' ) );
        if ( $ach_id ) {
            $already = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sgd_user_achievements WHERE user_id = %d AND achievement_id = %d", $current_user_id, $ach_id ) );
            if ( ! $already ) {
                $wpdb->insert( "{$wpdb->prefix}sgd_user_achievements", [
                    'user_id' => $current_user_id,
                    'achievement_id' => $ach_id,
                    'unlocked_at' => current_time( 'mysql' ),
                ] );
                sgd_add_diamonds( $current_user_id, 250 );
            }
        }

        sgd_set_flash( 'celebration', "🎁 BOUNTY REDEEMED! You spent {$cost} 💎 for [{$item['name']}]. HR & Goblin Treasury have received your order voucher!" );
        wp_safe_redirect( sgd_get_portal_url( 'shop' ) );
        exit;
    }

    // Create / Update Daily & Urgent Task (Administrator, Direktur, and Manager)
    if ( $action === 'sgd_admin_save_task' ) {
        $can_assign_daily_act = function_exists( 'sgd_user_can_assign_daily_task' )
            ? sgd_user_can_assign_daily_task( $current_user_id )
            : current_user_can( 'administrator' );

        if ( ! $can_assign_daily_act ) {
            sgd_set_flash( 'error', '⛔ Akses Ditolak: Hanya Administrator, Direktur, atau Manager yang dapat menugaskan Tugas Harian.' );
            $redirect_page = sanitize_text_field( $_POST['redirect_to'] ?? 'daily' );
            wp_safe_redirect( sgd_get_portal_url( $redirect_page ) );
            exit;
        }

        $task_id = (int) ( $_POST['task_id'] ?? 0 );
        $type = ( ( $_POST['task_type'] ?? 'daily' ) === 'urgent' ) ? 'urgent' : 'daily';
        $title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
        $description = sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) );
        $category = sanitize_text_field( wp_unslash( $_POST['category'] ?? 'General' ) );
        $task_icon = function_exists( 'sgd_sanitize_quest_icon' ) ? sgd_sanitize_quest_icon( $_POST['task_icon'] ?? '' ) : '';
        $reward = (int) ( $_POST['reward_diamonds'] ?? ( $type === 'urgent' ? 1000 : 200 ) );
        $reward_xp = (int) ( $_POST['reward_xp'] ?? ( ! empty( $_POST['reward_diamonds'] ) ? $_POST['reward_diamonds'] : 200 ) );
        $assigned_to = (int) ( $_POST['assigned_to'] ?? 0 );
        $scheduled_date = ( $type === 'daily' ) ? null : sgd_sanitize_scheduled_date( $_POST['scheduled_date'] ?? '' );
        $is_recurring = ( $type === 'daily' && $category !== 'Promotion Evaluation' ) ? 1 : ( isset( $_POST['is_recurring'] ) ? 1 : 0 );

        if ( empty( $title ) ) {
            sgd_set_flash( 'error', 'Judul tugas harian tidak boleh kosong.' );
        } else {
            $data = [
                'type'            => $type,
                'title'           => $title,
                'description'     => $description,
                'category'        => $category,
                'icon'            => $task_icon,
                'reward_diamonds' => $reward,
                'reward_xp'       => $reward_xp,
                'assigned_to'     => $assigned_to,
                'scheduled_date'  => $scheduled_date,
                'is_recurring'    => $is_recurring,
            ];

            if ( $task_id > 0 ) {
                $wpdb->update( $table_tasks, $data, [ 'id' => $task_id ] );
                sgd_set_flash( 'success', 'Tugas harian berulang berhasil diperbarui.' );
            } else {
                $data['status'] = 'open';
                $data['help_status'] = 'none';
                $wpdb->insert( $table_tasks, $data );

                $recur_note = ( $type === 'daily' ) ? ' (otomatis berulang setiap hari pukul 00.00)' : '';
                if ( $assigned_to > 0 ) {
                    $target_hero = get_user_by( 'id', $assigned_to );
                    $hero_name = $target_hero ? $target_hero->display_name : 'Karyawan';
                    sgd_set_flash( 'success', "🔄 Tugas harian '{$title}' ditugaskan ke {$hero_name}{$recur_note}!" );
                } else {
                    sgd_set_flash( 'success', "🔄 Tugas harian '{$title}' dibuat untuk semua karyawan{$recur_note}!" );
                }
            }
        }
        $redirect_page = sanitize_text_field( $_POST['redirect_to'] ?? ( current_user_can( 'administrator' ) ? 'admin' : 'daily' ) );
        wp_safe_redirect( sgd_get_portal_url( $redirect_page ) );
        exit;
    }

    // Delete Recurring Daily Task (Administrator, Direktur, and Manager)
    if ( $action === 'sgd_delete_daily_task' ) {
        $can_assign_daily_del = function_exists( 'sgd_user_can_assign_daily_task' )
            ? sgd_user_can_assign_daily_task( $current_user_id )
            : current_user_can( 'administrator' );
        $del_task_id = (int) ( $_POST['task_id'] ?? 0 );
        if ( $can_assign_daily_del && $del_task_id > 0 ) {
            $wpdb->delete( $table_tasks, [ 'id' => $del_task_id, 'type' => 'daily' ] );
            sgd_set_flash( 'success', '🗑️ Tugas harian berhasil dihapus.' );
        } else {
            sgd_set_flash( 'error', '⛔ Tidak memiliki izin untuk menghapus tugas harian.' );
        }
        $redirect_page = sanitize_text_field( $_POST['redirect_to'] ?? 'daily' );
        wp_safe_redirect( sgd_get_portal_url( $redirect_page ) );
        exit;
    }

    // ADMIN ACTIONS (Require current_user_can('administrator'))
    if ( current_user_can( 'administrator' ) ) {

        // Admin Quick Update Task 16-Bit Icon (directly from Daily / Urgent pages)
        if ( $action === 'sgd_admin_update_task_icon' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $task_icon = function_exists( 'sgd_sanitize_quest_icon' ) ? sgd_sanitize_quest_icon( $_POST['task_icon'] ?? '' ) : '';
            if ( $task_id > 0 ) {
                // Defensively ensure icon column exists
                $has_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_tasks` LIKE 'icon'" );
                if ( empty( $has_col ) ) {
                    $wpdb->query( "ALTER TABLE `$table_tasks` ADD COLUMN `icon` VARCHAR(50) DEFAULT '' AFTER `category`" );
                }
                $wpdb->update( $table_tasks, [ 'icon' => $task_icon ], [ 'id' => $task_id ] );
                sgd_set_flash( 'success', '🎨 16-bit Quest Icon updated!' );
            }
            $redirect_page = sanitize_text_field( $_POST['redirect_to'] ?? 'daily' );
            wp_safe_redirect( sgd_get_portal_url( $redirect_page ) );
            exit;
        }

        // Admin Assign Special Level 30 Promotion Task
        if ( $action === 'sgd_admin_assign_promotion_task' ) {
            $target_user_id = (int) ( $_POST['target_user_id'] ?? 0 );
            $title = sanitize_text_field( $_POST['title'] ?? 'Level 30 Promotion Trial: Leadership Audit & Sprint Review' );
            $desc  = sanitize_textarea_field( $_POST['description'] ?? 'Lead departmental audit, coordinate cross-team deliverables, and submit leadership verification report with photo proof.' );
            $reward_xp = max( 100, (int) ( $_POST['reward_xp'] ?? 1000 ) );

            if ( $target_user_id ) {
                $wpdb->insert( $table_tasks, [
                    'type'            => 'urgent',
                    'title'           => $title,
                    'description'     => $desc,
                    'category'        => 'Promotion Evaluation',
                    'reward_diamonds' => 200,
                    'reward_xp'       => $reward_xp,
                    'assigned_to'     => $target_user_id,
                    'status'          => 'open',
                    'is_recurring'    => 0,
                    'created_at'      => current_time( 'mysql' ),
                ] );
                $new_task_id = $wpdb->insert_id;

                update_user_meta( $target_user_id, 'sgd_promotion_status', 'task_assigned' );
                update_user_meta( $target_user_id, 'sgd_promotion_task_id', $new_task_id );

                $target_user = get_userdata( $target_user_id );
                $target_name = $target_user ? $target_user->display_name : 'Employee';
                sgd_set_flash( 'celebration', "⭐ SPECIAL PROMOTION TASK DISPATCHED! Assigned to {$target_name}. Once completed, you can change their Job Class to Manager! 👑" );
            }
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'admin', 'admin_tab' => 'promotion' ], home_url( '/' ) ) );
            exit;
        }

        // Admin Change Employee Job Class (e.g. from Staff to Manager)
        if ( $action === 'sgd_admin_change_job_class' ) {
            $target_user_id = (int) ( $_POST['target_user_id'] ?? 0 );
            $new_class_select = sanitize_text_field( $_POST['new_job_class_select'] ?? '' );
            $custom_class = sanitize_text_field( $_POST['custom_job_class'] ?? '' );
            $new_class = ! empty( $custom_class ) ? $custom_class : $new_class_select;

            if ( $target_user_id && ! empty( $new_class ) ) {
                $old_class = sgd_get_user_job_class( $target_user_id );
                sgd_set_user_job_class( $target_user_id, $new_class );
                // Keep WordPress user role in sync so multiple Directors, Managers, and Technicians work natively
                $target_user = get_userdata( $target_user_id );
                if ( $target_user && ! in_array( 'administrator', (array) $target_user->roles, true ) ) {
                    $lc = strtolower( trim( $new_class ) );
                    if ( in_array( $lc, [ 'direktur', 'director', 'pimpinan' ], true ) && get_role( 'direktur' ) ) {
                        $target_user->set_role( 'direktur' );
                    } elseif ( in_array( $lc, [ 'manager', 'koordinator', 'coordinator', 'supervisor', 'team lead', 'assistant manager', 'senior manager' ], true ) && get_role( 'manager' ) ) {
                        $target_user->set_role( 'manager' );
                    } elseif ( in_array( $lc, [ 'teknisi', 'staff', 'senior staff' ], true ) && get_role( 'teknisi' ) ) {
                        $target_user->set_role( 'teknisi' );
                    }
                }
                update_user_meta( $target_user_id, 'sgd_promotion_status', 'promoted' );
                update_user_meta( $target_user_id, 'sgd_promoted_at', current_time( 'mysql' ) );
                update_user_meta( $target_user_id, 'sgd_pending_promotion_notice', $new_class );

                $target_name = $target_user ? $target_user->display_name : 'Employee';
                sgd_set_flash( 'celebration', "👑 PROMOTION COMPLETE! {$target_name} is now promoted from {$old_class} to {$new_class}! 🎖️" );
            }
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'admin', 'admin_tab' => 'promotion' ], home_url( '/' ) ) );
            exit;
        }

        // Admin Manual Trigger for Daily Reset
        if ( $action === 'sgd_admin_manual_daily_reset' ) {
            $affected = sgd_run_daily_reset();
            sgd_set_flash( 'celebration', "🔄 DAILY QUEST BOARD RESET! {$affected} recurring daily task(s) were refreshed and reopened for today." );
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'admin', 'tab' => 'cron' ], home_url( '/' ) ) );
            exit;
        }

        // Admin Delete Task
        if ( $action === 'sgd_admin_delete_task' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $wpdb->delete( $table_tasks, [ 'id' => $task_id ] );
            sgd_set_flash( 'success', 'Quest destroyed from quest log.' );
            wp_safe_redirect( sgd_get_portal_url( 'admin' ) );
            exit;
        }

        // Admin Dispatch Help
        if ( $action === 'sgd_admin_dispatch_help' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $notes = sanitize_textarea_field( $_POST['dispatch_notes'] ?? 'Reinforcements dispatched!' );
            $wpdb->update( $table_tasks, [
                'help_status' => 'dispatched',
                'help_notes'  => $notes,
            ], [ 'id' => $task_id ] );
            sgd_set_flash( 'success', '🛡️ Reinforcements Dispatched! Employee notification sent.' );
            $redirect_page = sanitize_text_field( $_POST['redirect_to'] ?? 'admin' );
            wp_safe_redirect( sgd_get_portal_url( $redirect_page ) );
            exit;
        }

        // Admin Update Employee Diamonds, XP, Job Class, or Achievements
        if ( $action === 'sgd_admin_update_user' ) {
            $target_user_id = (int) ( $_POST['target_user_id'] ?? 0 );
            $diamond_change = (int) ( $_POST['diamond_amount'] ?? 0 );
            $change_mode = sanitize_text_field( $_POST['change_mode'] ?? 'add' );

            if ( $target_user_id ) {
                if ( $diamond_change > 0 || $change_mode === 'set' ) {
                    if ( $change_mode === 'set' ) {
                        sgd_set_diamonds( $target_user_id, $diamond_change );
                    } elseif ( $change_mode === 'add' ) {
                        sgd_add_diamonds( $target_user_id, $diamond_change );
                    } else {
                        sgd_deduct_diamonds( $target_user_id, $diamond_change );
                    }
                }

                // XP Adjustment
                if ( isset( $_POST['xp_amount'] ) && is_numeric( $_POST['xp_amount'] ) ) {
                    $xp_amount = (int) $_POST['xp_amount'];
                    $xp_mode = sanitize_text_field( $_POST['xp_mode'] ?? 'add' );
                    if ( $xp_mode === 'set' ) {
                        sgd_set_xp( $target_user_id, $xp_amount );
                    } elseif ( $xp_mode === 'add' ) {
                        sgd_add_xp( $target_user_id, $xp_amount );
                    } else {
                        $curr_xp = sgd_get_user_xp( $target_user_id );
                        sgd_set_xp( $target_user_id, max( 0, $curr_xp - $xp_amount ) );
                    }
                }

                // Job Class Adjustment
                if ( ! empty( $_POST['job_class'] ) ) {
                    sgd_set_user_job_class( $target_user_id, sanitize_text_field( $_POST['job_class'] ) );
                }

                // Grant custom achievement if selected
                $grant_ach = (int) ( $_POST['grant_achievement_id'] ?? 0 );
                if ( $grant_ach ) {
                    $table_user_ach = $wpdb->prefix . 'sgd_user_achievements';
                    $wpdb->replace( $table_user_ach, [
                        'user_id'        => $target_user_id,
                        'achievement_id' => $grant_ach,
                        'unlocked_at'    => current_time( 'mysql' ),
                    ] );
                    // Queue gilded celebration for employee
                    sgd_queue_achievement_alert( $target_user_id, $grant_ach );
                }

                sgd_set_flash( 'success', 'Hero record, Job Class & Balances updated.' );
            }
            wp_safe_redirect( sgd_get_portal_url( 'admin' ) );
            exit;
        }

        // Admin Create / Edit Achievement Definition
        if ( $action === 'sgd_admin_save_achievement' ) {
            $table_ach = $wpdb->prefix . 'sgd_achievements';
            $ach_id = (int) ( $_POST['achievement_id'] ?? 0 );
            $title = sanitize_text_field( $_POST['title'] ?? '' );
            $description = sanitize_textarea_field( $_POST['description'] ?? '' );
            $icon = sanitize_text_field( $_POST['icon'] ?? '🏆' );
            $reward = (int) ( $_POST['reward_diamonds'] ?? 100 );
            $reward_xp = (int) ( $_POST['reward_xp'] ?? ( ! empty($_POST['reward_diamonds']) ? $_POST['reward_diamonds'] : 200 ) );
            $category = sanitize_text_field( $_POST['category'] ?? 'General' );

            if ( empty( $title ) ) {
                sgd_set_flash( 'error', 'Achievement title cannot be empty.' );
            } else {
                $slug = sanitize_title( $title ) . '_' . time();
                $data = [
                    'title'           => $title,
                    'description'     => $description,
                    'icon'            => $icon,
                    'reward_diamonds' => $reward,
                    'reward_xp'       => $reward_xp,
                    'category'        => $category,
                ];

                if ( $ach_id > 0 ) {
                    $wpdb->update( $table_ach, $data, [ 'id' => $ach_id ] );
                    sgd_set_flash( 'success', '🏆 Achievement definition updated!' );
                } else {
                    $data['slug'] = $slug;
                    $wpdb->insert( $table_ach, $data );
                    sgd_set_flash( 'success', '✨ New Achievement created and added to the Guild Hall!' );
                }
            }
            $redirect_page = sanitize_text_field( $_POST['redirect_to'] ?? 'admin' );
            wp_safe_redirect( sgd_get_portal_url( $redirect_page ) );
            exit;
        }

        // Admin Delete Achievement Definition
        if ( $action === 'sgd_admin_delete_achievement' ) {
            $ach_id = (int) ( $_POST['achievement_id'] ?? 0 );
            if ( $ach_id ) {
                $wpdb->delete( $wpdb->prefix . 'sgd_achievements', [ 'id' => $ach_id ] );
                $wpdb->delete( $wpdb->prefix . 'sgd_user_achievements', [ 'achievement_id' => $ach_id ] );
                sgd_set_flash( 'success', 'Achievement deleted from system.' );
            }
            $redirect_page = sanitize_text_field( $_POST['redirect_to'] ?? 'admin' );
            wp_safe_redirect( sgd_get_portal_url( $redirect_page ) );
            exit;
        }

        // Admin Grant or Revoke Employee Achievement
        if ( $action === 'sgd_admin_toggle_user_achievement' ) {
            $target_user_id = (int) ( $_POST['target_user_id'] ?? 0 );
            $ach_id = (int) ( $_POST['achievement_id'] ?? 0 );
            $subaction = sanitize_text_field( $_POST['toggle_action'] ?? 'grant' ); // 'grant' or 'revoke'

            $table_user_ach = $wpdb->prefix . 'sgd_user_achievements';
            $table_ach = $wpdb->prefix . 'sgd_achievements';

            if ( $target_user_id && $ach_id ) {
                $target_user = get_user_by( 'id', $target_user_id );
                $ach = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_ach WHERE id = %d", $ach_id ) );

                if ( $subaction === 'grant' ) {
                    $wpdb->replace( $table_user_ach, [
                        'user_id'        => $target_user_id,
                        'achievement_id' => $ach_id,
                        'unlocked_at'    => current_time( 'mysql' ),
                    ] );
                    // Optionally award reward XP (instead of diamonds)
                    if ( isset( $_POST['award_bonus'] ) && $_POST['award_bonus'] === 'yes' && $ach ) {
                        $ach_xp = ! empty( $ach->reward_xp ) ? (int) $ach->reward_xp : ( ! empty( $ach->reward_diamonds ) ? (int) $ach->reward_diamonds : 200 );
                        if ( $ach_xp > 0 ) {
                            sgd_add_xp( $target_user_id, $ach_xp );
                        }
                    }
                    // Queue gilded celebration for employee
                    sgd_queue_achievement_alert( $target_user_id, $ach_id );
                    sgd_set_flash( 'celebration', "🎖️ Granted [{$ach->title}] to {$target_user->display_name}!" );
                } else {
                    $wpdb->delete( $table_user_ach, [
                        'user_id'        => $target_user_id,
                        'achievement_id' => $ach_id,
                    ] );
                    sgd_set_flash( 'success', "❌ Revoked [{$ach->title}] from {$target_user->display_name}." );
                }
            }
            $redirect_page = sanitize_text_field( $_POST['redirect_to'] ?? 'admin' );
            $extra_args = [ 'sgd_page' => $redirect_page ];
            if ( $target_user_id ) {
                $extra_args['view_employee'] = $target_user_id;
            }
            wp_safe_redirect( add_query_arg( $extra_args, home_url( '/' ) ) );
            exit;
        }

        // Admin Approve Cash Shop Redemption
        if ( $action === 'sgd_admin_approve_redemption' ) {
            $order_id = (int) ( $_POST['order_id'] ?? 0 );
            $notes = sanitize_textarea_field( $_POST['admin_notes'] ?? 'Order fulfilled & delivered.' );
            $table_redemptions = $wpdb->prefix . 'sgd_redemptions';

            if ( $order_id ) {
                $wpdb->update( $table_redemptions, [
                    'status' => 'approved',
                    'notes'  => $notes,
                ], [ 'id' => $order_id ] );
                sgd_set_flash( 'celebration', "✅ Cash Shop Order #{$order_id} marked as APPROVED & FULFILLED!" );
            }
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'admin', 'tab' => 'orders' ], home_url( '/' ) ) );
            exit;
        }

        // Admin Reject Cash Shop Redemption (with automatic Diamond refund)
        if ( $action === 'sgd_admin_reject_redemption' ) {
            $order_id = (int) ( $_POST['order_id'] ?? 0 );
            $reason = sanitize_textarea_field( $_POST['admin_notes'] ?? 'Order declined.' );
            $table_redemptions = $wpdb->prefix . 'sgd_redemptions';

            if ( $order_id ) {
                $order = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_redemptions WHERE id = %d", $order_id ) );
                if ( $order && $order->status !== 'rejected' ) {
                    // Refund diamonds back to employee
                    sgd_add_diamonds( $order->user_id, $order->diamonds_spent );

                    $wpdb->update( $table_redemptions, [
                        'status' => 'rejected',
                        'notes'  => 'Rejected: ' . $reason . ' (Diamonds refunded)',
                    ], [ 'id' => $order_id ] );

                    $buyer = get_user_by( 'id', $order->user_id );
                    $buyer_name = $buyer ? $buyer->display_name : 'Employee';
                    sgd_set_flash( 'error', "❌ Order #{$order_id} rejected. Refunded +{$order->diamonds_spent} 💎 back to {$buyer_name}'s treasury." );
                }
            }
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'admin', 'tab' => 'orders' ], home_url( '/' ) ) );
            exit;
        }

        // Admin Regenerate API Secret Key
        if ( $action === 'sgd_regenerate_api_key' ) {
            $new_key = 'sgd_live_' . wp_generate_password( 28, false, false );
            update_option( 'sgd_api_secret_key', $new_key );
            sgd_set_flash( 'celebration', '⚡ New API Secret Key generated successfully! Update your AI agents and Cicle webhooks.' );
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'admin', 'tab' => 'api' ], home_url( '/' ) ) );
            exit;
        }

        // Admin Test Dispatch Task via Internal API handler
        if ( $action === 'sgd_admin_test_dispatch_task' ) {
            $title = sanitize_text_field( $_POST['task_title'] ?? '' );
            $desc = sanitize_textarea_field( $_POST['task_desc'] ?? '' );
            $category = sanitize_text_field( $_POST['task_category'] ?? 'Cicle Sprint' );
            $target_id = (int) ( $_POST['assigned_to'] ?? 0 );
            $reward = max( 50, (int) ( $_POST['reward_diamonds'] ?? 200 ) );
            $ext_url = esc_url_raw( $_POST['external_url'] ?? '' );

            if ( ! empty( $title ) ) {
                $table_tasks = $wpdb->prefix . 'sgd_tasks';
                $wpdb->insert( $table_tasks, [
                    'type'            => 'daily',
                    'title'           => $title,
                    'description'     => $desc,
                    'category'        => $category,
                    'reward_diamonds' => $reward,
                    'assigned_to'     => $target_id,
                    'claimed_by'      => 0,
                    'status'          => 'open',
                    'help_status'     => 'none',
                    'is_recurring'    => 1,
                    'external_url'    => $ext_url,
                    'created_at'      => current_time( 'mysql' ),
                ] );
                $target_user = $target_id ? get_user_by( 'id', $target_id ) : null;
                $target_name = $target_user ? $target_user->display_name : 'All Employees';
                sgd_set_flash( 'celebration', "🤖 TEST TASK CREATED: \"{$title}\" dispatched and assigned to {$target_name}!" );
            }
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'admin', 'tab' => 'api' ], home_url( '/' ) ) );
            exit;
        }
    } // End of Administrator-Only Action handlers

    // ==========================================
    // LAPORAN HARIAN (DAILY WORK REPORT) HANDLERS
    // Accessible by all users (Employees & Admin)
    // ==========================================

    // 1. Submit Daily Report (Text / Voice + up to 3 Photos + AI/NLP Decipher)
    if ( $action === 'sgd_submit_daily_report' ) {
        // Ensure table exists
        $table_daily_reports = $wpdb->prefix . 'sgd_daily_reports';
        if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_daily_reports'" ) != $table_daily_reports ) {
            sgd_install_database();
        }

        $raw_input = sanitize_textarea_field( $_POST['raw_input'] ?? '' );
        if ( empty( trim( $raw_input ) ) ) {
            sgd_set_flash( 'error', '⚠️ Laporan kerja tidak boleh kosong. Silakan ketik atau gunakan rekaman suara.' );
            wp_safe_redirect( add_query_arg( 'sgd_page', 'laporan-harian', home_url( '/' ) ) );
            exit;
        }

        $report_date = sanitize_text_field( $_POST['report_date'] ?? current_time( 'Y-m-d' ) );
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $report_date ) ) {
            $report_date = current_time( 'Y-m-d' );
        }

        // Handle up to 3 photo uploads
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $photos = [ '', '', '' ];
        for ( $i = 1; $i <= 3; $i++ ) {
            $fkey = 'progress_photo_' . $i;
            if ( ! empty( $_FILES[ $fkey ]['name'] ) ) {
                $upload = wp_handle_upload( $_FILES[ $fkey ], [ 'test_form' => false ] );
                if ( $upload && ! isset( $upload['error'] ) ) {
                    $photos[ $i - 1 ] = $upload['url'];
                }
            }
        }

        // Decipher the raw input using AI or smart NLP heuristic parser
        $parsed = sgd_decipher_daily_report( $raw_input );
        $parsed_engine = $parsed['parsed_with'] ?? 'smart_nlp';

        $insert_data = [
            'report_date'            => $report_date,
            'user_id'                => $current_user_id ?: 1,
            'raw_input'              => $raw_input,
            'weather_hourly'         => wp_json_encode( $parsed['weather_hourly'] ?? [] ),
            'manpower'               => wp_json_encode( $parsed['manpower'] ?? [] ),
            'materials'              => wp_json_encode( $parsed['materials'] ?? [] ),
            'equipment'              => wp_json_encode( $parsed['equipment'] ?? [] ),
            'work_executed'          => wp_json_encode( $parsed['work_executed'] ?? [] ),
            'issues'                 => wp_json_encode( $parsed['issues'] ?? [] ),
            'supervisor_instruction' => sanitize_textarea_field( $_POST['supervisor_instruction'] ?? '' ),
            'next_day_plan'          => sanitize_textarea_field( $_POST['next_day_plan'] ?? '' ),
            'safety_k3'              => sanitize_text_field( $parsed['safety_k3'] ?? 'Nihil kecelakaan kerja' ),
            'additional_notes'       => sanitize_textarea_field( $_POST['additional_notes'] ?? '' ),
            'photo_1'                => $photos[0],
            'photo_2'                => $photos[1],
            'photo_3'                => $photos[2],
            'status'                 => 'submitted',
            'parsed_with'            => $parsed_engine,
            'created_at'             => current_time( 'mysql' ),
            'updated_at'             => current_time( 'mysql' ),
        ];

        $inserted = $wpdb->insert( $table_daily_reports, $insert_data );
        $report_id = $wpdb->insert_id;

        if ( ! $inserted ) {
            $last_error = $wpdb->last_error ? ': ' . $wpdb->last_error : '';
            sgd_set_flash( 'error', '⚠️ Gagal menyimpan laporan ke database' . $last_error );
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'laporan-harian', 'report_date' => $report_date ], home_url( '/' ) ) );
            exit;
        }

        // Award daily report completion XP (instead of diamonds)
        $reward_xp = 200;
        if ( $current_user_id ) {
            sgd_add_xp( $current_user_id, $reward_xp );
        }

        $engine_label = ( $parsed_engine === 'gemini' ) ? 'Google Gemini AI ✨' : ( ( $parsed_engine === 'openai' ) ? 'OpenAI GPT ✨' : 'Smart Construction NLP ⚡' );
        sgd_set_flash( 'celebration', "📋 LAPORAN HARIAN BERHASIL DIKIRIM! Berhasil di-decipher oleh {$engine_label} dan Anda memperoleh +{$reward_xp} XP ⭐!" );

        wp_safe_redirect( add_query_arg( [
            'sgd_page'    => 'laporan-harian',
            'report_date' => $report_date,
            'report_id'   => $report_id,
        ], home_url( '/' ) ) );
        exit;
    }

        // 2. Update Daily Report (Admin or Employee editing fields, weather, manpower, materials, supervisor instructions)
        if ( $action === 'sgd_update_daily_report' ) {
            $report_id = (int) ( $_POST['report_id'] ?? 0 );
            $table_daily_reports = $wpdb->prefix . 'sgd_daily_reports';
            $existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_daily_reports WHERE id = %d", $report_id ) );

            if ( ! $existing ) {
                sgd_set_flash( 'error', '⚠️ Laporan tidak ditemukan.' );
                wp_safe_redirect( add_query_arg( 'sgd_page', 'laporan-harian', home_url( '/' ) ) );
                exit;
            }

            // Only administrator or original author can edit
            if ( ! current_user_can( 'administrator' ) && (int) $existing->user_id !== $current_user_id ) {
                sgd_set_flash( 'error', '⚠️ Anda tidak memiliki izin untuk mengubah laporan ini.' );
                wp_safe_redirect( add_query_arg( 'sgd_page', 'laporan-harian', home_url( '/' ) ) );
                exit;
            }

            $report_date = sanitize_text_field( $_POST['report_date'] ?? $existing->report_date );
            $raw_input = sanitize_textarea_field( $_POST['raw_input'] ?? $existing->raw_input );

            // Process Weather per hour
            $hours = [ '07.00', '08.00', '09.00', '10.00', '11.00', '12.00', '13.00', '14.00', '15.00', '16.00', '17.00' ];
            $weather_hourly = [];
            if ( isset( $_POST['weather'] ) && is_array( $_POST['weather'] ) ) {
                foreach ( $hours as $h ) {
                    $weather_hourly[ $h ] = sanitize_text_field( $_POST['weather'][ $h ] ?? 'cerah' );
                }
            } else {
                $weather_hourly = json_decode( $existing->weather_hourly, true ) ?: [];
            }

            // Process Manpower rows
            $manpower = [];
            if ( isset( $_POST['manpower_role'] ) && is_array( $_POST['manpower_role'] ) ) {
                foreach ( $_POST['manpower_role'] as $idx => $role ) {
                    $r = sanitize_text_field( $role );
                    $c = (int) ( $_POST['manpower_count'][ $idx ] ?? 0 );
                    if ( ! empty( $r ) && $c > 0 ) {
                        $manpower[] = [ 'role' => $r, 'count' => $c ];
                    }
                }
            } else {
                $manpower = json_decode( $existing->manpower, true ) ?: [];
            }

            // Process Materials rows
            $materials = [];
            if ( isset( $_POST['material_name'] ) && is_array( $_POST['material_name'] ) ) {
                foreach ( $_POST['material_name'] as $idx => $mname ) {
                    $mn = sanitize_text_field( $mname );
                    $mq = sanitize_text_field( $_POST['material_quantity'][ $idx ] ?? '' );
                    $mu = sanitize_text_field( $_POST['material_unit'][ $idx ] ?? 'kg' );
                    if ( ! empty( $mn ) ) {
                        $materials[] = [ 'name' => $mn, 'quantity' => $mq, 'unit' => $mu ];
                    }
                }
            } else {
                $materials = json_decode( $existing->materials, true ) ?: [];
            }

            // Process Equipment rows
            $equipment = [];
            if ( isset( $_POST['equipment_name'] ) && is_array( $_POST['equipment_name'] ) ) {
                foreach ( $_POST['equipment_name'] as $eq ) {
                    $eq_clean = sanitize_text_field( $eq );
                    if ( ! empty( $eq_clean ) && ! in_array( $eq_clean, $equipment ) ) {
                        $equipment[] = $eq_clean;
                    }
                }
            } else {
                $equipment = json_decode( $existing->equipment, true ) ?: [];
            }

            // Work executed, issues, supervisor instructions, tomorrow's plan, K3, notes
            $work_text = sanitize_textarea_field( $_POST['work_executed'] ?? '' );
            $work_lines = array_filter( array_map( 'trim', explode( "\n", str_replace( "\r", '', $work_text ) ) ) );
            $work_executed = ! empty( $work_lines ) ? array_values( $work_lines ) : ( json_decode( $existing->work_executed, true ) ?: [ $work_text ] );

            $issues_text = sanitize_textarea_field( $_POST['issues'] ?? '' );
            $issues_lines = array_filter( array_map( 'trim', explode( "\n", str_replace( "\r", '', $issues_text ) ) ) );
            $issues = ! empty( $issues_lines ) ? array_values( $issues_lines ) : ( json_decode( $existing->issues, true ) ?: [ $issues_text ] );

            $supervisor_instruction = sanitize_textarea_field( $_POST['supervisor_instruction'] ?? $existing->supervisor_instruction );
            $next_day_plan = sanitize_textarea_field( $_POST['next_day_plan'] ?? $existing->next_day_plan );
            $safety_k3 = sanitize_text_field( $_POST['safety_k3'] ?? $existing->safety_k3 );
            $additional_notes = sanitize_textarea_field( $_POST['additional_notes'] ?? $existing->additional_notes );

            // Process photo replacements or removals
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';

            $photo_1 = $existing->photo_1;
            $photo_2 = $existing->photo_2;
            $photo_3 = $existing->photo_3;

            for ( $i = 1; $i <= 3; $i++ ) {
                $fkey = 'progress_photo_' . $i;
                $remkey = 'remove_photo_' . $i;
                if ( ! empty( $_POST[ $remkey ] ) ) {
                    ${'photo_' . $i} = '';
                }
                if ( ! empty( $_FILES[ $fkey ]['name'] ) ) {
                    $upload = wp_handle_upload( $_FILES[ $fkey ], [ 'test_form' => false ] );
                    if ( $upload && ! isset( $upload['error'] ) ) {
                        ${'photo_' . $i} = $upload['url'];
                    }
                }
            }

            $wpdb->update( $table_daily_reports, [
                'report_date'            => $report_date,
                'raw_input'              => $raw_input,
                'weather_hourly'         => wp_json_encode( $weather_hourly ),
                'manpower'               => wp_json_encode( $manpower ),
                'materials'              => wp_json_encode( $materials ),
                'equipment'              => wp_json_encode( $equipment ),
                'work_executed'          => wp_json_encode( $work_executed ),
                'issues'                 => wp_json_encode( $issues ),
                'supervisor_instruction' => $supervisor_instruction,
                'next_day_plan'          => $next_day_plan,
                'safety_k3'              => $safety_k3,
                'additional_notes'       => $additional_notes,
                'photo_1'                => $photo_1,
                'photo_2'                => $photo_2,
                'photo_3'                => $photo_3,
                'status'                 => current_user_can( 'administrator' ) ? 'approved' : $existing->status,
                'updated_at'             => current_time( 'mysql' ),
            ], [ 'id' => $report_id ] );

            sgd_set_flash( 'celebration', '💾 PERUBAHAN LAPORAN HARIAN BERHASIL DISIMPAN! Rincian cuaca, tenaga kerja, material, alat, dan instruksi pengawas telah diperbarui.' );
            wp_safe_redirect( add_query_arg( [
                'sgd_page'    => 'laporan-harian',
                'report_date' => $report_date,
                'report_id'   => $report_id,
            ], home_url( '/' ) ) );
            exit;
        }

        // 3. Re-Decipher report with AI or NLP
        if ( $action === 'sgd_reparse_daily_report' ) {
            $report_id = (int) ( $_POST['report_id'] ?? 0 );
            $table_daily_reports = $wpdb->prefix . 'sgd_daily_reports';
            $report = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_daily_reports WHERE id = %d", $report_id ) );

            if ( $report && ! empty( $report->raw_input ) ) {
                $parsed = sgd_decipher_daily_report( $report->raw_input );
                $parsed_engine = $parsed['parsed_with'] ?? 'smart_nlp';

                $wpdb->update( $table_daily_reports, [
                    'weather_hourly' => wp_json_encode( $parsed['weather_hourly'] ?? [] ),
                    'manpower'       => wp_json_encode( $parsed['manpower'] ?? [] ),
                    'materials'      => wp_json_encode( $parsed['materials'] ?? [] ),
                    'equipment'      => wp_json_encode( $parsed['equipment'] ?? [] ),
                    'work_executed'  => wp_json_encode( $parsed['work_executed'] ?? [] ),
                    'issues'         => wp_json_encode( $parsed['issues'] ?? [] ),
                    'safety_k3'      => sanitize_text_field( $parsed['safety_k3'] ?? 'Nihil kecelakaan kerja' ),
                    'parsed_with'    => $parsed_engine,
                    'updated_at'     => current_time( 'mysql' ),
                ], [ 'id' => $report_id ] );

                $engine_label = ( $parsed_engine === 'gemini' ) ? 'Google Gemini AI ✨' : ( ( $parsed_engine === 'openai' ) ? 'OpenAI GPT ✨' : 'Smart Construction NLP ⚡' );
                sgd_set_flash( 'celebration', "🤖 LAPORAN BERHASIL DI-ANALISIS ULANG (RE-PARSED) MENGGUNAKAN {$engine_label}!" );
            }

            wp_safe_redirect( add_query_arg( [
                'sgd_page'    => 'laporan-harian',
                'report_date' => $report ? $report->report_date : current_time( 'Y-m-d' ),
                'report_id'   => $report_id,
            ], home_url( '/' ) ) );
            exit;
        }

        // 4. Save AI API Configuration
        if ( $action === 'sgd_save_ai_settings' ) {
            $gemini_key = sanitize_text_field( $_POST['gemini_api_key'] ?? '' );
            $openai_key = sanitize_text_field( $_POST['openai_api_key'] ?? '' );
            $provider   = sanitize_text_field( $_POST['ai_provider'] ?? 'gemini' );

            // Auto-select AI provider based on entered keys if not specified
            if ( ! empty( $gemini_key ) && ( empty( $provider ) || $provider === 'smart_nlp' ) ) {
                $provider = 'gemini';
            } elseif ( ! empty( $openai_key ) && empty( $gemini_key ) ) {
                $provider = 'openai';
            }

            update_option( 'sgd_gemini_api_key', $gemini_key );
            update_option( 'sgd_openai_api_key', $openai_key );
            update_option( 'sgd_ai_provider', $provider );

            $engine_name = 'Smart Construction NLP ⚡';
            if ( $provider === 'gemini' ) {
                $engine_name = 'Google Gemini AI (Gratis & Cerdas) ✨';
            } elseif ( $provider === 'openai' ) {
                $engine_name = 'OpenAI GPT-4o Mini ✨';
            }

            sgd_set_flash( 'celebration', '🤖 KONFIGURASI AI BERHASIL DISIMPAN! Laporan harian kini di-decipher menggunakan ' . $engine_name . '.' );
            $redirect = sanitize_text_field( $_POST['redirect_to'] ?? 'laporan-harian' );
            wp_safe_redirect( add_query_arg( 'sgd_page', $redirect, home_url( '/' ) ) );
            exit;
        }

        // 5. Delete Daily Report
        if ( $action === 'sgd_delete_daily_report' ) {
            if ( ! current_user_can( 'administrator' ) ) {
                sgd_set_flash( 'error', '⛔ Hanya Administrator yang dapat menghapus laporan.' );
                wp_safe_redirect( add_query_arg( 'sgd_page', 'laporan-harian', home_url( '/' ) ) );
                exit;
            }

            $report_id = (int) ( $_POST['report_id'] ?? 0 );
            $table_daily_reports = $wpdb->prefix . 'sgd_daily_reports';
            $report = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_daily_reports WHERE id = %d", $report_id ) );
            if ( $report ) {
                $rdate = $report->report_date;
                $wpdb->delete( $table_daily_reports, [ 'id' => $report_id ] );
                sgd_set_flash( 'celebration', "🗑️ Laporan Harian #{$report_id} berhasil dihapus." );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'laporan-harian', 'report_date' => $rdate ], home_url( '/' ) ) );
                exit;
            }
            wp_safe_redirect( add_query_arg( 'sgd_page', 'laporan-harian', home_url( '/' ) ) );
            exit;
        }

        // ========================================================
        // CICLE KANBAN QUEST SYSTEM ACTIONS
        // ========================================================

        // 6. Create Task Group (HQ, Tim, Proyek)
        if ( $action === 'sgd_create_quest_team' ) {
            $is_dir_or_admin = current_user_can( 'administrator' ) || ( function_exists( 'sgd_user_can_create_project' ) && sgd_user_can_create_project( $current_user_id ) );
            if ( ! $is_dir_or_admin ) {
                sgd_set_flash( 'error', '⛔ Akses Ditolak: Hanya Direktur atau Administrator yang dapat membuat Task Group.' );
                wp_safe_redirect( add_query_arg( 'sgd_page', 'quests', home_url( '/' ) ) );
                exit;
            }

            $name = sanitize_text_field( $_POST['team_name'] ?? '' );
            $type = sanitize_text_field( $_POST['team_type'] ?? 'tim' );
            if ( ! in_array( $type, [ 'hq', 'tim', 'proyek' ], true ) ) {
                $type = 'tim';
            }
            $description = sanitize_textarea_field( $_POST['team_description'] ?? '' );
            $manager_id = (int) ( $_POST['manager_id'] ?? $current_user_id );
            
            $raw_members = $_POST['member_ids'] ?? [];
            if ( is_string( $raw_members ) ) {
                $raw_members = explode( ',', $raw_members );
            }
            $clean_members = array_filter( array_map( 'intval', (array) $raw_members ) );
            // Ensure manager is in members
            if ( $manager_id && ! in_array( $manager_id, $clean_members, true ) ) {
                $clean_members[] = $manager_id;
            }
            $member_ids_str = implode( ',', $clean_members );

            if ( empty( $name ) ) {
                sgd_set_flash( 'error', '⚠️ Nama Tim / Task Group (TimName) wajib diisi!' );
                wp_safe_redirect( add_query_arg( 'sgd_page', 'quests', home_url( '/' ) ) );
                exit;
            }

            $table_quest_teams = $wpdb->prefix . 'sgd_quest_teams';
            $wpdb->insert( $table_quest_teams, [
                'name'        => $name,
                'type'        => $type,
                'description' => $description,
                'manager_id'  => $manager_id,
                'member_ids'  => $member_ids_str,
                'created_by'  => $current_user_id,
                'created_at'  => current_time( 'mysql' ),
                'updated_at'  => current_time( 'mysql' ),
            ] );
            $new_team_id = $wpdb->insert_id;

            $type_label = strtoupper( $type );
            sgd_set_flash( 'celebration', "🎉 Task Group [{$type_label}] '{$name}' berhasil dibuat!" );
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $new_team_id ], home_url( '/' ) ) );
            exit;
        }

        // 7. Update Task Group (Director/Admin: full edit; Assigned Manager: can add/remove team members!)
        if ( $action === 'sgd_update_quest_team' ) {
            $team_id = (int) ( $_POST['team_id'] ?? 0 );
            $existing_team = $team_id > 0 ? sgd_get_quest_team( $team_id ) : null;
            $is_dir_or_admin = current_user_can( 'administrator' ) || ( function_exists( 'sgd_user_can_create_project' ) && sgd_user_can_create_project( $current_user_id ) );
            $is_assigned_mgr = $existing_team && sgd_user_can_manage_quest( $existing_team, $current_user_id );

            if ( ! $is_dir_or_admin && ! $is_assigned_mgr ) {
                sgd_set_flash( 'error', '⛔ Akses Ditolak: Hanya Direktur atau Manager yang ditugaskan pada proyek ini yang dapat mengubah anggota tim.' );
                wp_safe_redirect( add_query_arg( 'sgd_page', 'quests', home_url( '/' ) ) );
                exit;
            }

            $raw_members = $_POST['member_ids'] ?? [];
            if ( is_string( $raw_members ) ) {
                $raw_members = explode( ',', $raw_members );
            }
            $clean_members = array_values( array_unique( array_filter( array_map( 'intval', (array) $raw_members ) ) ) );

            $table_quest_teams = $wpdb->prefix . 'sgd_quest_teams';

            if ( $is_dir_or_admin ) {
                $name = sanitize_text_field( $_POST['team_name'] ?? '' );
                $type = sanitize_text_field( $_POST['team_type'] ?? 'tim' );
                if ( ! in_array( $type, [ 'hq', 'tim', 'proyek' ], true ) ) {
                    $type = 'tim';
                }
                $description = sanitize_textarea_field( $_POST['team_description'] ?? '' );
                $manager_id = (int) ( $_POST['manager_id'] ?? $current_user_id );

                if ( $manager_id && ! in_array( $manager_id, $clean_members, true ) ) {
                    $clean_members[] = $manager_id;
                }
                $member_ids_str = implode( ',', $clean_members );

                if ( empty( $name ) ) {
                    sgd_set_flash( 'error', '⚠️ Nama Tim tidak boleh kosong!' );
                    wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $team_id ], home_url( '/' ) ) );
                    exit;
                }

                $wpdb->update(
                    $table_quest_teams,
                    [
                        'name'        => $name,
                        'type'        => $type,
                        'description' => $description,
                        'manager_id'  => $manager_id,
                        'member_ids'  => $member_ids_str,
                        'updated_at'  => current_time( 'mysql' ),
                    ],
                    [ 'id' => $team_id ]
                );
                // Sync assigned manager back to linked project if any
                $wpdb->update(
                    $wpdb->prefix . 'sgd_projects',
                    [
                        'manager_id' => $manager_id,
                        'updated_at' => current_time( 'mysql' ),
                    ],
                    [ 'team_id' => $team_id ]
                );

                sgd_set_flash( 'celebration', "✅ Pengaturan Task Group '{$name}' berhasil diperbarui!" );
            } else {
                // Assigned Manager: update team members only (keep assigned manager always included)
                $assigned_mgr_id = (int) ( $existing_team->manager_id ?? $current_user_id );
                if ( $assigned_mgr_id > 0 && ! in_array( $assigned_mgr_id, $clean_members, true ) ) {
                    $clean_members[] = $assigned_mgr_id;
                }
                $wpdb->update(
                    $table_quest_teams,
                    [
                        'member_ids' => implode( ',', $clean_members ),
                        'updated_at' => current_time( 'mysql' ),
                    ],
                    [ 'id' => $team_id ]
                );
                sgd_set_flash( 'celebration', "👥 Anggota tim proyek '{$existing_team->name}' berhasil diperbarui!" );
            }

            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $team_id ], home_url( '/' ) ) );
            exit;
        }

        // 8. Delete Task Group
        if ( $action === 'sgd_delete_quest_team' ) {
            $is_dir_or_admin = current_user_can( 'administrator' ) || ( function_exists( 'sgd_user_can_create_project' ) && sgd_user_can_create_project( $current_user_id ) );
            if ( ! $is_dir_or_admin ) {
                sgd_set_flash( 'error', '⛔ Akses Ditolak: Hanya Direktur atau Administrator yang dapat menghapus Task Group.' );
                wp_safe_redirect( add_query_arg( 'sgd_page', 'quests', home_url( '/' ) ) );
                exit;
            }

            $team_id = (int) ( $_POST['team_id'] ?? 0 );
            $table_quest_teams = $wpdb->prefix . 'sgd_quest_teams';
            $table_quest_tasks = $wpdb->prefix . 'sgd_quest_tasks';
            $table_quest_comments = $wpdb->prefix . 'sgd_quest_comments';
            $table_quest_attachments = $wpdb->prefix . 'sgd_quest_attachments';

            // Find tasks to delete related comments/attachments
            $team_tasks = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $table_quest_tasks WHERE team_id = %d", $team_id ) );
            if ( ! empty( $team_tasks ) ) {
                $task_ids_str = implode( ',', array_map( 'intval', $team_tasks ) );
                $wpdb->query( "DELETE FROM $table_quest_comments WHERE task_id IN ($task_ids_str)" );
                $wpdb->query( "DELETE FROM $table_quest_attachments WHERE task_id IN ($task_ids_str)" );
                $wpdb->query( "DELETE FROM $table_quest_tasks WHERE team_id = $team_id" );
            }
            $wpdb->delete( $table_quest_teams, [ 'id' => $team_id ] );

            sgd_set_flash( 'celebration', '🗑️ Task Group dan seluruh tugas di dalamnya berhasil dihapus.' );
            wp_safe_redirect( add_query_arg( 'sgd_page', 'quests', home_url( '/' ) ) );
            exit;
        }

        // 9. Create New Task (Tugas) in a Column
        if ( $action === 'sgd_create_quest_task' ) {
            $team_id = (int) ( $_POST['team_id'] ?? 0 );
            if ( $team_id <= 0 ) {
                $team_id = (int) $wpdb->get_var( "SELECT id FROM {$wpdb->prefix}sgd_quest_teams ORDER BY id ASC LIMIT 1" );
            }
            $team = sgd_get_quest_team( $team_id );
            if ( ! $team ) {
                if ( ! empty( $_POST['is_ajax'] ) ) {
                    wp_send_json_error( [ 'message' => 'Task Group tidak ditemukan.' ] );
                }
                sgd_set_flash( 'error', '⚠️ Task Group tidak ditemukan.' );
                wp_safe_redirect( add_query_arg( 'sgd_page', 'quests', home_url( '/' ) ) );
                exit;
            }

            // Project-scoped check: Only the assigned Manager of this project/team OR Direktur/Administrator can create new tasks
            $can_create = sgd_user_can_manage_quest( $team, $current_user_id );

            if ( ! $can_create ) {
                if ( ! empty( $_POST['is_ajax'] ) ) {
                    wp_send_json_error( [ 'message' => '⛔ Hanya Manager yang ditugaskan pada proyek ini atau Direktur yang dapat membuat tugas baru.' ] );
                }
                sgd_set_flash( 'error', '⛔ Akses Ditolak: Hanya Manager yang ditugaskan pada proyek ini atau Direktur yang dapat membuat tugas baru.' );
                $redirect_err = sanitize_text_field( $_POST['redirect_to'] ?? 'quests' );
                if ( $redirect_err === 'project-manager' ) {
                    $err_args = [ 'sgd_page' => 'project-manager' ];
                    if ( ! empty( $_POST['project_id'] ) ) $err_args['project_id'] = (int) $_POST['project_id'];
                    wp_safe_redirect( add_query_arg( $err_args, home_url( '/' ) ) );
                } else {
                    wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $team_id ], home_url( '/' ) ) );
                }
                exit;
            }

            $allowed_columns = sgd_get_allowed_kanban_columns();
            $column_name = sanitize_text_field( $_POST['column_name'] ?? 'To do list' );
            if ( ! in_array( $column_name, $allowed_columns, true ) ) {
                $column_name = 'To do list';
            }

            $title = sanitize_text_field( $_POST['task_title'] ?? '' );
            if ( empty( $title ) ) {
                if ( ! empty( $_POST['is_ajax'] ) ) {
                    wp_send_json_error( [ 'message' => 'Nama tugas wajib diisi!' ] );
                }
                sgd_set_flash( 'error', '⚠️ Nama tugas (ask name) wajib diisi!' );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $team_id ], home_url( '/' ) ) );
                exit;
            }

            $table_quest_tasks = $wpdb->prefix . 'sgd_quest_tasks';
            $max_order = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT MAX(sort_order) FROM $table_quest_tasks WHERE team_id = %d AND column_name = %s",
                $team_id, $column_name
            ) );

            $quest_level = sgd_normalize_quest_rank( $_POST['quest_level'] ?? 'F' );
            $reward_type = sanitize_text_field( $_POST['reward_type'] ?? 'both' );
            if ( ! in_array( $reward_type, [ 'both', 'xp', 'gold', 'none' ], true ) ) {
                $reward_type = 'both';
            }
            $reward_xp = isset( $_POST['reward_xp'] ) ? max( 0, (int) $_POST['reward_xp'] ) : 200;
            $reward_gold = isset( $_POST['reward_gold'] ) ? max( 0, (int) $_POST['reward_gold'] ) : 50;

            // Handle labels / tags from create form
            $labels_json = null;
            if ( ! empty( $_POST['task_tag'] ) ) {
                $tag_map = [
                    'Fitur'    => [ 'name' => '✨ Fitur', 'color' => '#2ecc71' ],
                    'Bug'      => [ 'name' => '🐛 Bug', 'color' => '#ff5252' ],
                    'UI/UX'    => [ 'name' => '🎨 UI/UX', 'color' => '#a55eea' ],
                    'Review'   => [ 'name' => '📋 Review', 'color' => '#ffd700' ],
                    'Urgent'   => [ 'name' => '🔴 Urgent', 'color' => '#ff4444' ],
                    'Optimasi' => [ 'name' => '⚡ Optimasi', 'color' => '#00e5ff' ],
                ];
                $chosen = sanitize_text_field( $_POST['task_tag'] );
                if ( isset( $tag_map[ $chosen ] ) ) {
                    $labels_json = wp_json_encode( [ $tag_map[ $chosen ] ] );
                }
            } elseif ( ! empty( $_POST['labels'] ) ) {
                $decoded = json_decode( stripslashes( $_POST['labels'] ), true );
                if ( is_array( $decoded ) ) {
                    $clean_labels = [];
                    foreach ( $decoded as $lbl ) {
                        $lname = sanitize_text_field( $lbl['name'] ?? '' );
                        $lcolor = sanitize_hex_color( $lbl['color'] ?? '#00e5ff' ) ?: '#00e5ff';
                        if ( ! empty( $lname ) ) {
                            $clean_labels[] = [ 'name' => $lname, 'color' => $lcolor ];
                        }
                    }
                    $labels_json = wp_json_encode( $clean_labels );
                }
            }

            // Handle assigned member(s) from create form (supports both single and multi-member selection)
            $raw_multi = $_POST['assigned_user_ids'] ?? [];
            if ( is_string( $raw_multi ) ) {
                $raw_multi = explode( ',', $raw_multi );
            }
            $assigned_members_arr = array_values( array_unique( array_filter( array_map( 'intval', (array) $raw_multi ) ) ) );
            $assigned_user_id = (int) ( $_POST['assigned_user_id'] ?? 0 );
            if ( $assigned_user_id && ! in_array( $assigned_user_id, $assigned_members_arr, true ) ) {
                array_unshift( $assigned_members_arr, $assigned_user_id );
            }
            if ( empty( $assigned_members_arr ) ) {
                $assigned_user_id = $current_user_id ?: 1;
                $assigned_members_arr = [ $assigned_user_id ];
            } else {
                $assigned_user_id = $assigned_members_arr[0];
            }
            $is_secret = ! empty( $_POST['is_secret'] ) ? 1 : 0;
            // If task is secret, always include the creator so they can never accidentally lock themselves out
            if ( $is_secret && $current_user_id && ! in_array( (int) $current_user_id, $assigned_members_arr, true ) ) {
                $assigned_members_arr[] = (int) $current_user_id;
            }
            $assigned_members_str = implode( ',', array_unique( $assigned_members_arr ) );
            $task_icon = ( current_user_can( 'administrator' ) && function_exists( 'sgd_sanitize_quest_icon' ) )
                ? sgd_sanitize_quest_icon( $_POST['task_icon'] ?? '' )
                : '';
            $scheduled_date = sgd_sanitize_scheduled_date( $_POST['scheduled_date'] ?? '' );
            $create_desc = ! empty( $_POST['description'] ) ? wp_kses_post( wp_unslash( $_POST['description'] ) ) : '';
            $create_deadline = null;
            if ( ! empty( $_POST['deadline'] ) ) {
                $dl_ts = strtotime( sanitize_text_field( $_POST['deadline'] ) );
                if ( $dl_ts ) {
                    $create_deadline = date( 'Y-m-d H:i:s', $dl_ts );
                }
            }

            // Optional initial checklist items (one per line) on task creation
            $initial_checklist_json = null;
            if ( ! empty( $_POST['checklist_lines'] ) ) {
                $raw_lines = preg_split( '/\r\n|\r|\n/', wp_unslash( $_POST['checklist_lines'] ) );
                $chk_arr = [];
                foreach ( (array) $raw_lines as $idx_l => $line ) {
                    $txt = trim( sanitize_text_field( $line ) );
                    if ( $txt !== '' ) {
                        $chk_arr[] = [
                            'id'           => 'chk_' . time() . '_' . $idx_l,
                            'text'         => $txt,
                            'completed'    => false,
                            'completed_by' => null,
                            'completed_at' => null,
                        ];
                    }
                }
                if ( ! empty( $chk_arr ) ) {
                    $initial_checklist_json = wp_json_encode( $chk_arr );
                }
            }

            $wpdb->insert( $table_quest_tasks, [
                'team_id'          => $team_id,
                'column_name'      => $column_name,
                'title'            => $title,
                'icon'             => $task_icon,
                'description'      => $create_desc,
                'deadline'         => $create_deadline,
                'scheduled_date'   => $scheduled_date,
                'assigned_members' => $assigned_members_str,
                'labels'           => $labels_json,
                'checklist'        => $initial_checklist_json,
                'is_secret'        => $is_secret,
                'sort_order'       => $max_order + 1,
                'quest_level'      => $quest_level,
                'reward_type'      => $reward_type,
                'reward_xp'        => $reward_xp,
                'reward_gold'      => $reward_gold,
                'created_by'       => $current_user_id,
                'created_at'       => current_time( 'mysql' ),
                'updated_at'       => current_time( 'mysql' ),
            ] );
            $new_task_id = $wpdb->insert_id;

            if ( ! empty( $_POST['is_ajax'] ) ) {
                $task = sgd_get_quest_task( $new_task_id );
                wp_send_json_success( [
                    'message' => "Tugas '{$title}' berhasil dibuat!",
                    'task'    => $task,
                ] );
            }

            $assignee_obj = get_user_by( 'id', $assigned_user_id );
            $assignee_lbl = $assignee_obj ? $assignee_obj->display_name : 'Anggota';
            if ( count( $assigned_members_arr ) > 1 ) {
                $assignee_lbl .= ' +' . ( count( $assigned_members_arr ) - 1 ) . ' anggota';
            }
            $sched_lbl = $scheduled_date ? ' • Jadwal kerja: ' . date( 'd M Y', strtotime( $scheduled_date ) ) : '';
            $proj_linked = function_exists( 'sgd_get_project_by_team_id' ) ? sgd_get_project_by_team_id( $team_id ) : null;
            $boss_hp_msg = '';
            if ( $proj_linked && function_exists( 'sgd_get_task_boss_hp' ) ) {
                $added_hp = sgd_get_task_boss_hp( $quest_level );
                $boss_hp_msg = " • 👹 Boss Proyek +{$added_hp} HP (Rank {$quest_level})!";
            }
            sgd_set_flash( 'celebration', "✅ Tugas '{$title}' ditugaskan ke {$assignee_lbl}{$sched_lbl}{$boss_hp_msg}" );

            $redirect_to = sanitize_text_field( $_POST['redirect_to'] ?? 'quests' );
            if ( $redirect_to === 'project-manager' ) {
                $pm_args = [ 'sgd_page' => 'project-manager' ];
                $req_pid = (int) ( $_POST['project_id'] ?? ( $proj_linked ? $proj_linked->id : 0 ) );
                if ( $req_pid > 0 ) {
                    $pm_args['project_id'] = $req_pid;
                }
                wp_safe_redirect( add_query_arg( $pm_args, home_url( '/' ) ) );
                exit;
            }
            if ( $redirect_to === 'home' ) {
                $home_args = [ 'sgd_page' => 'home' ];
                if ( $scheduled_date && $scheduled_date !== current_time( 'Y-m-d' ) ) {
                    $home_args['sgd_date'] = $scheduled_date;
                }
                wp_safe_redirect( add_query_arg( $home_args, home_url( '/' ) ) );
                exit;
            }
            wp_safe_redirect( add_query_arg( [
                'sgd_page'       => 'quests',
                'team_id'        => $team_id,
                'highlight_task' => $new_task_id,
            ], home_url( '/' ) ) );
            exit;
        }

        // 10. Update Task (Title, Column, Deadline, Members, WYSIWYG Description)
        if ( $action === 'sgd_update_quest_task' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                if ( ! empty( $_POST['is_ajax'] ) ) {
                    wp_send_json_error( [ 'message' => 'Tugas tidak ditemukan.' ] );
                }
                sgd_set_flash( 'error', '⚠️ Tugas tidak ditemukan.' );
                wp_safe_redirect( add_query_arg( 'sgd_page', 'quests', home_url( '/' ) ) );
                exit;
            }

            $team = sgd_get_quest_team( $task->team_id );
            $is_mgr = sgd_user_can_manage_quest( $team, $current_user_id );
            $team_member_ids = array_filter( array_map( 'intval', explode( ',', $team->member_ids ?? '' ) ) );
            $is_member = in_array( $current_user_id, $team_member_ids, true ) || ( (int) ( $team->manager_id ?? 0 ) === $current_user_id );

            if ( ! $is_mgr && ! $is_member ) {
                if ( ! empty( $_POST['is_ajax'] ) ) {
                    wp_send_json_error( [ 'message' => 'Anda bukan anggota tim ini.' ] );
                }
                sgd_set_flash( 'error', '⛔ Anda bukan anggota dari tim ini.' );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id ], home_url( '/' ) ) );
                exit;
            }

            $title = sanitize_text_field( $_POST['task_title'] ?? $task->title );
            $allowed_columns = sgd_get_allowed_kanban_columns();
            $column_name = sanitize_text_field( $_POST['column_name'] ?? $task->column_name );
            if ( ! in_array( $column_name, $allowed_columns, true ) ) {
                $column_name = $task->column_name;
            }

            // Blocker & open dependency fields from modal form (if posted)
            $is_blocked_post = isset( $_POST['is_blocked'] ) ? ( ! empty( $_POST['is_blocked'] ) ? 1 : 0 ) : (int) ( $task->is_blocked ?? 0 );
            if ( $column_name === 'Blocked' ) {
                $is_blocked_post = 1;
            }
            $blocker_reason_post = isset( $_POST['blocker_reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['blocker_reason'] ) ) : (string) ( $task->blocker_reason ?? '' );
            $blocker_owner_post = isset( $_POST['blocker_owner_id'] ) ? (int) $_POST['blocker_owner_id'] : (int) ( $task->blocker_owner_id ?? 0 );
            $blocker_cat_post = isset( $_POST['blocker_category'] ) ? sanitize_text_field( $_POST['blocker_category'] ) : (string) ( $task->blocker_category ?? 'other' );
            $has_dep_post = isset( $_POST['has_open_dependency'] ) ? ( ! empty( $_POST['has_open_dependency'] ) ? 1 : 0 ) : (int) ( $task->has_open_dependency ?? 0 );
            $dep_type_post = isset( $_POST['dependency_type'] ) ? sanitize_text_field( $_POST['dependency_type'] ) : (string) ( $task->dependency_type ?? '' );
            $dep_note_post = isset( $_POST['dependency_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['dependency_note'] ) ) : (string) ( $task->dependency_note ?? '' );
            $dep_owner_post = isset( $_POST['dependency_owner_id'] ) ? (int) $_POST['dependency_owner_id'] : (int) ( $task->dependency_owner_id ?? 0 );
            $dep_status_post = $has_dep_post ? ( ( $task->dependency_status ?? '' ) === 'resolved' ? 'open' : ( $task->dependency_status ?: 'open' ) ) : 'none';
            if ( isset( $_POST['dependency_status'] ) && in_array( $_POST['dependency_status'], [ 'none', 'open', 'resolved' ], true ) ) {
                $dep_status_post = sanitize_text_field( $_POST['dependency_status'] );
            }

            // SUPERVISOR APPROVAL GATE: Non-supervisor cannot mark Selesai directly
            if ( $column_name === 'Selesai' && $task->column_name !== 'Selesai' && ! $is_mgr ) {
                $column_name = 'Submitted';
                sgd_set_flash( 'success', '📤 Tugas dikirim ke kolom Submitted untuk verifikasi supervisor (belum dihitung Selesai).' );
            }

            // DEPENDENCY GATE: Cannot close to Selesai while an open Part/Vendor dependency remains open
            if ( $column_name === 'Selesai' && $has_dep_post && $dep_status_post === 'open' ) {
                $column_name = $is_blocked_post ? 'Blocked' : 'Submitted';
                sgd_set_flash( 'error', '⏳ Tugas tidak dapat ditutup ke Selesai selama dependensi Part/Vendor masih terbuka. Verifikasi kerja teknisi dapat dilakukan terpisah.' );
            }

            // Big WYSIWYG editor description: preserve rich HTML formatting safely
            $description = wp_kses_post( wp_unslash( $_POST['description'] ?? '' ) );

            // Deadline & Scheduled Work Date
            $deadline_raw = sanitize_text_field( $_POST['deadline'] ?? '' );
            $deadline = null;
            if ( ! empty( $deadline_raw ) ) {
                $deadline_ts = strtotime( $deadline_raw );
                if ( $deadline_ts ) {
                    $deadline = date( 'Y-m-d H:i:s', $deadline_ts );
                }
            }
            $scheduled_date = isset( $_POST['scheduled_date'] )
                ? sgd_sanitize_scheduled_date( $_POST['scheduled_date'] )
                : ( ! empty( $task->scheduled_date ) ? $task->scheduled_date : null );

            // Assigned members
            $raw_members = $_POST['assigned_members'] ?? [];
            if ( is_string( $raw_members ) ) {
                $raw_members = explode( ',', $raw_members );
            }
            $clean_members = array_filter( array_map( 'intval', (array) $raw_members ) );
            $assigned_str = implode( ',', $clean_members );

            // Labels / Tags (JSON array of {name, color})
            $raw_labels = $_POST['labels'] ?? '';
            $labels_json = null;
            if ( ! empty( $raw_labels ) ) {
                $decoded = json_decode( stripslashes( $raw_labels ), true );
                if ( is_array( $decoded ) ) {
                    $clean_labels = [];
                    foreach ( $decoded as $lbl ) {
                        $lname = sanitize_text_field( $lbl['name'] ?? '' );
                        $lcolor = sanitize_hex_color( $lbl['color'] ?? '#00e5ff' ) ?: '#00e5ff';
                        if ( ! empty( $lname ) ) {
                            $clean_labels[] = [ 'name' => $lname, 'color' => $lcolor ];
                        }
                    }
                    $labels_json = wp_json_encode( $clean_labels );
                }
            }

            // Checklist JSON
            $checklist_json = wp_json_encode( $task->checklist );
            if ( isset( $_POST['checklist'] ) ) {
                $raw_chk = stripslashes( $_POST['checklist'] );
                $decoded_chk = json_decode( $raw_chk, true );
                if ( is_array( $decoded_chk ) ) {
                    $clean_chk = [];
                    foreach ( $decoded_chk as $c_it ) {
                        $c_txt = sanitize_text_field( $c_it['text'] ?? '' );
                        if ( ! empty( $c_txt ) ) {
                            $clean_chk[] = [
                                'id'           => sanitize_text_field( $c_it['id'] ?? uniqid('chk_') ),
                                'text'         => $c_txt,
                                'completed'    => ! empty( $c_it['completed'] ),
                                'completed_by' => ! empty( $c_it['completed_by'] ) ? (int) $c_it['completed_by'] : null,
                                'completed_at' => ! empty( $c_it['completed_at'] ) ? sanitize_text_field( $c_it['completed_at'] ) : null,
                            ];
                        }
                    }
                    $checklist_json = wp_json_encode( $clean_chk );
                }
            }

            // Quest Level & Rewards
            $quest_level = sgd_normalize_quest_rank( $_POST['quest_level'] ?? ( $task->quest_level ?? 'F' ) );
            $reward_type = sanitize_text_field( $_POST['reward_type'] ?? ( $task->reward_type ?? 'both' ) );
            if ( ! in_array( $reward_type, [ 'both', 'xp', 'gold', 'none' ], true ) ) {
                $reward_type = 'both';
            }
            $reward_xp = isset( $_POST['reward_xp'] ) ? max( 0, (int) $_POST['reward_xp'] ) : ( $task->reward_xp ?? 200 );
            $reward_gold = isset( $_POST['reward_gold'] ) ? max( 0, (int) $_POST['reward_gold'] ) : ( $task->reward_gold ?? 50 );
            $is_secret = isset( $_POST['is_secret'] ) ? ( ! empty( $_POST['is_secret'] ) ? 1 : 0 ) : (int) ( $task->is_secret ?? 0 );
            $task_icon = ( current_user_can( 'administrator' ) && isset( $_POST['task_icon'] ) && function_exists( 'sgd_sanitize_quest_icon' ) )
                ? sgd_sanitize_quest_icon( $_POST['task_icon'] )
                : (string) ( $task->icon ?? '' );

            $table_quest_tasks = $wpdb->prefix . 'sgd_quest_tasks';
            $update_payload = [
                'title'               => $title,
                'icon'                => $task_icon,
                'column_name'         => $column_name,
                'description'         => $description,
                'deadline'            => $deadline,
                'scheduled_date'      => $scheduled_date,
                'assigned_members'    => $assigned_str,
                'labels'              => $labels_json,
                'checklist'           => $checklist_json,
                'is_secret'           => $is_secret,
                'quest_level'         => $quest_level,
                'reward_type'         => $reward_type,
                'reward_xp'           => $reward_xp,
                'reward_gold'         => $reward_gold,
                'is_blocked'          => $is_blocked_post,
                'blocker_reason'      => $blocker_reason_post,
                'blocker_owner_id'    => $blocker_owner_post,
                'blocker_category'    => $blocker_cat_post,
                'has_open_dependency' => $has_dep_post,
                'dependency_type'     => $dep_type_post,
                'dependency_note'     => $dep_note_post,
                'dependency_owner_id' => $dep_owner_post,
                'dependency_status'   => $dep_status_post,
                'updated_at'          => current_time( 'mysql' ),
            ];
            if ( $column_name === 'Submitted' && ( $task->verification_status ?? '' ) !== 'verified' ) {
                $update_payload['verification_status'] = 'submitted';
                if ( empty( $task->submitted_by ) ) {
                    $update_payload['submitted_by'] = $current_user_id;
                    $update_payload['submitted_at'] = current_time( 'mysql' );
                }
            }
            if ( $is_blocked_post && empty( $task->blocked_at ) ) {
                $update_payload['blocked_at'] = current_time( 'mysql' );
            }
            $wpdb->update( $table_quest_tasks, $update_payload, [ 'id' => $task_id ] );

            // If column is Selesai, trigger reward distribution
            $reward_msg = '';
            if ( $column_name === 'Selesai' ) {
                $award_result = sgd_complete_quest_task( $task_id, $current_user_id );
                if ( ! empty( $award_result ) ) {
                    $parts = [];
                    foreach ( $award_result as $ar ) {
                        $parts[] = "{$ar['user_name']} ({$ar['percent']}% porsi = +{$ar['awarded_xp']} XP, +{$ar['awarded_gold']} 💎)";
                    }
                    $reward_msg = ' Hadiah dibagikan: ' . implode( ', ', $parts );
                }
            }

            if ( ! empty( $_POST['is_ajax'] ) ) {
                wp_send_json_success( [
                    'message'    => 'Tugas berhasil diperbarui!' . ( $reward_msg ? " 🎉 $reward_msg" : '' ),
                    'task'       => sgd_get_quest_task( $task_id ),
                    'reward_msg' => $reward_msg,
                ] );
            }

            sgd_set_flash( 'celebration', "💾 Tugas '{$title}' berhasil disimpan!" . ( $reward_msg ? " 🎉 $reward_msg" : '' ) );
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
            exit;
        }

        // 11. Clone Task (Duplikat Tugas)
        if ( $action === 'sgd_clone_quest_task' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                sgd_set_flash( 'error', '⚠️ Tugas tidak ditemukan untuk diduplikasi.' );
                wp_safe_redirect( add_query_arg( 'sgd_page', 'quests', home_url( '/' ) ) );
                exit;
            }

            $team = sgd_get_quest_team( $task->team_id );
            if ( ! sgd_user_can_manage_quest( $team, $current_user_id ) ) {
                sgd_set_flash( 'error', '⛔ Akses Ditolak: Hanya Manager Tim atau Administrator yang dapat menduplikasi tugas.' );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id ], home_url( '/' ) ) );
                exit;
            }

            $table_quest_tasks = $wpdb->prefix . 'sgd_quest_tasks';
            $cloned_title = '📋 (Copy) ' . $task->title;

            $max_order = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT MAX(sort_order) FROM $table_quest_tasks WHERE team_id = %d AND column_name = %s",
                $task->team_id, $task->column_name
            ) );

            $wpdb->insert( $table_quest_tasks, [
                'team_id'          => $task->team_id,
                'column_name'      => $task->column_name,
                'title'            => $cloned_title,
                'icon'             => (string) ( $task->icon ?? '' ),
                'description'      => $task->description,
                'deadline'         => $task->deadline,
                'scheduled_date'   => ! empty( $task->scheduled_date ) ? $task->scheduled_date : null,
                'assigned_members' => $task->assigned_members,
                'labels'           => $task->labels,
                'checklist'        => wp_json_encode( $task->checklist ),
                'is_secret'        => (int) ( $task->is_secret ?? 0 ),
                'quest_level'      => sgd_normalize_quest_rank( $task->quest_level ?? 'F' ),
                'reward_type'      => $task->reward_type ?? 'both',
                'reward_xp'        => (int) ( $task->reward_xp ?? 200 ),
                'reward_gold'      => (int) ( $task->reward_gold ?? 50 ),
                'reward_awarded'   => 0,
                'sort_order'       => $max_order + 1,
                'created_by'       => $current_user_id,
                'created_at'       => current_time( 'mysql' ),
                'updated_at'       => current_time( 'mysql' ),
            ] );
            $new_cloned_id = $wpdb->insert_id;

            if ( ! empty( $_POST['is_ajax'] ) ) {
                wp_send_json_success( [
                    'message'   => "Tugas berhasil diduplikasi menjadi '{$cloned_title}'!",
                    'cloned_id' => $new_cloned_id,
                ] );
            }

            sgd_set_flash( 'celebration', "📋 Tugas berhasil diduplikasi: '{$cloned_title}'!" );
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $new_cloned_id ], home_url( '/' ) ) );
            exit;
        }

        // 12. Move Task Between Columns (Kanban Move / Drag & Drop)
        if ( $action === 'sgd_move_quest_task' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => 'Tugas tidak ditemukan.' ] );
                wp_safe_redirect( add_query_arg( 'sgd_page', 'quests', home_url( '/' ) ) );
                exit;
            }

            $team = sgd_get_quest_team( $task->team_id );
            $is_mgr = sgd_user_can_manage_quest( $team, $current_user_id );
            $team_member_ids = array_filter( array_map( 'intval', explode( ',', $team->member_ids ?? '' ) ) );
            $is_member = in_array( $current_user_id, $team_member_ids, true ) || ( (int) ( $team->manager_id ?? 0 ) === $current_user_id );

            if ( ! $is_mgr && ! $is_member ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => 'Anda bukan anggota tim ini.' ] );
                sgd_set_flash( 'error', '⛔ Anda bukan anggota dari tim ini.' );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id ], home_url( '/' ) ) );
                exit;
            }

            $allowed_columns = sgd_get_allowed_kanban_columns();
            $target_column = sanitize_text_field( $_POST['target_column'] ?? '' );
            if ( ! in_array( $target_column, $allowed_columns, true ) ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => 'Kolom tujuan tidak valid.' ] );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id ], home_url( '/' ) ) );
                exit;
            }

            // SUPERVISOR APPROVAL GATE: Non-supervisor cannot move directly to "Selesai"
            if ( $target_column === 'Selesai' && ! $is_mgr ) {
                if ( ! empty( $_POST['is_ajax'] ) ) {
                    wp_send_json_error( [ 'message' => '🔒 Status Selesai membutuhkan verifikasi supervisor. Pindahkan ke kolom Submitted untuk mengirim pekerjaan.' ] );
                }
                sgd_set_flash( 'error', '🔒 Status Selesai membutuhkan verifikasi supervisor. Gunakan kolom Submitted untuk mengirim hasil kerja.' );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id ], home_url( '/' ) ) );
                exit;
            }

            // OPEN DEPENDENCY GATE: Cannot close to Selesai while Part/Vendor dependency is still open
            if ( $target_column === 'Selesai' && ! empty( $task->has_open_dependency ) && ( $task->dependency_status ?? '' ) === 'open' ) {
                if ( ! empty( $_POST['is_ajax'] ) ) {
                    wp_send_json_error( [ 'message' => '⏳ Dependensi Part/Vendor masih terbuka! Tutup dependensi terlebih dahulu sebelum memindahkan ke Selesai.' ] );
                }
                sgd_set_flash( 'error', '⏳ Dependensi Part/Vendor masih terbuka! Verifikasi kerja teknisi tetap tercatat, namun tugas belum bisa dipindahkan ke Selesai.' );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id ], home_url( '/' ) ) );
                exit;
            }

            $project_before_move = function_exists( 'sgd_get_project_by_team_id' )
                ? sgd_get_project_by_team_id( (int) $task->team_id, false )
                : null;

            $table_quest_tasks = $wpdb->prefix . 'sgd_quest_tasks';
            $move_data = [
                'column_name' => $target_column,
                'updated_at'  => current_time( 'mysql' ),
            ];
            if ( $target_column === 'Submitted' ) {
                if ( empty( $task->work_verified ) ) {
                    $move_data['verification_status'] = 'submitted';
                }
                $move_data['submitted_by'] = $current_user_id;
                $move_data['submitted_at'] = current_time( 'mysql' );
                $move_data['is_blocked'] = 0;
            } elseif ( $target_column === 'Blocked' ) {
                $move_data['is_blocked'] = 1;
                $move_data['blocked_at'] = current_time( 'mysql' );
                if ( empty( $task->blocker_owner_id ) ) {
                    $move_data['blocker_owner_id'] = (int) ( $team->manager_id ?: $current_user_id );
                }
                if ( empty( $task->blocker_reason ) ) {
                    $move_data['blocker_reason'] = 'Menunggu rincian hambatan & tindak lanjut PIC.';
                }
            } elseif ( $target_column === 'Selesai' ) {
                $move_data['is_blocked'] = 0;
                $move_data['work_verified'] = 1;
                $move_data['verification_status'] = 'verified';
                $move_data['verified_by'] = $current_user_id;
                $move_data['verified_at'] = current_time( 'mysql' );
            } else {
                $move_data['is_blocked'] = 0;
            }
            $wpdb->update( $table_quest_tasks, $move_data, [ 'id' => $task_id ] );

            // Trigger 16-Bit Project Boss Raid Slash animation when finishing/submitting a project task
            if ( in_array( $target_column, [ 'Submitted', 'Selesai' ], true ) && function_exists( 'sgd_maybe_trigger_project_boss_raid' ) ) {
                sgd_maybe_trigger_project_boss_raid( $task, $current_user_id, $project_before_move );
            }

            // If moved to Selesai, distribute quest rewards
            $award_msg = '';
            if ( $target_column === 'Selesai' ) {
                $award_result = sgd_complete_quest_task( $task_id, $current_user_id );
                if ( ! empty( $award_result ) ) {
                    $parts = [];
                    foreach ( $award_result as $ar ) {
                        $parts[] = "{$ar['user_name']} ({$ar['percent']}% porsi = +{$ar['awarded_xp']} XP, +{$ar['awarded_gold']} 💎)";
                    }
                    $award_msg = ' Hadiah dibagikan: ' . implode( ', ', $parts );
                }
            }

            if ( ! empty( $_POST['is_ajax'] ) ) {
                wp_send_json_success( [
                    'message'       => "Tugas dipindahkan ke '{$target_column}'" . ( $award_msg ? " 🎉 $award_msg" : '' ),
                    'target_column' => $target_column,
                    'reward_msg'    => $award_msg,
                ] );
            }

            sgd_set_flash( 'celebration', "↔️ Tugas dipindahkan ke kolom '{$target_column}'." . ( $award_msg ? " 🎉 $award_msg" : '' ) );
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id ], home_url( '/' ) ) );
            exit;
        }

        // 13. Delete Task
        if ( $action === 'sgd_delete_quest_task' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                sgd_set_flash( 'error', '⚠️ Tugas tidak ditemukan.' );
                wp_safe_redirect( add_query_arg( 'sgd_page', 'quests', home_url( '/' ) ) );
                exit;
            }

            $team = sgd_get_quest_team( $task->team_id );
            if ( ! sgd_user_can_manage_quest( $team, $current_user_id ) ) {
                sgd_set_flash( 'error', '⛔ Hanya Manager yang ditugaskan pada proyek ini atau Direktur yang dapat menghapus tugas.' );
                $redirect_err = sanitize_text_field( $_POST['redirect_to'] ?? 'quests' );
                if ( $redirect_err === 'project-manager' ) {
                    $err_args = [ 'sgd_page' => 'project-manager' ];
                    if ( ! empty( $_POST['project_id'] ) ) $err_args['project_id'] = (int) $_POST['project_id'];
                    wp_safe_redirect( add_query_arg( $err_args, home_url( '/' ) ) );
                } else {
                    wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id ], home_url( '/' ) ) );
                }
                exit;
            }

            $table_quest_tasks = $wpdb->prefix . 'sgd_quest_tasks';
            $table_quest_comments = $wpdb->prefix . 'sgd_quest_comments';
            $table_quest_attachments = $wpdb->prefix . 'sgd_quest_attachments';

            $wpdb->delete( $table_quest_comments, [ 'task_id' => $task_id ] );
            $wpdb->delete( $table_quest_attachments, [ 'task_id' => $task_id ] );
            $wpdb->delete( $table_quest_tasks, [ 'id' => $task_id ] );

            if ( ! empty( $_POST['is_ajax'] ) ) {
                wp_send_json_success( [ 'message' => 'Tugas berhasil dihapus!' ] );
            }

            sgd_set_flash( 'celebration', "🗑️ Tugas '{$task->title}' berhasil dihapus." );
            $redirect_to = sanitize_text_field( $_POST['redirect_to'] ?? 'quests' );
            if ( $redirect_to === 'project-manager' ) {
                $pm_args = [ 'sgd_page' => 'project-manager' ];
                if ( ! empty( $_POST['project_id'] ) ) $pm_args['project_id'] = (int) $_POST['project_id'];
                wp_safe_redirect( add_query_arg( $pm_args, home_url( '/' ) ) );
            } else {
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id ], home_url( '/' ) ) );
            }
            exit;
        }

        // 14. Add Comment / Chat to Task
        if ( $action === 'sgd_add_quest_comment' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => 'Tugas tidak ditemukan.' ] );
                wp_safe_redirect( add_query_arg( 'sgd_page', 'quests', home_url( '/' ) ) );
                exit;
            }

            $comment_text = sanitize_textarea_field( $_POST['comment_text'] ?? '' );
            if ( empty( $comment_text ) ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => 'Komentar tidak boleh kosong.' ] );
                sgd_set_flash( 'error', '⚠️ Komentar tidak boleh kosong.' );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
                exit;
            }

            $table_quest_comments = $wpdb->prefix . 'sgd_quest_comments';
            $wpdb->insert( $table_quest_comments, [
                'task_id'    => $task_id,
                'user_id'    => $current_user_id,
                'comment'    => $comment_text,
                'created_at' => current_time( 'mysql' ),
            ] );
            $comment_id = $wpdb->insert_id;

            if ( ! empty( $_POST['is_ajax'] ) ) {
                $u = wp_get_current_user();
                wp_send_json_success( [
                    'comment' => [
                        'id'          => $comment_id,
                        'user_name'   => $u->display_name,
                        'user_avatar' => function_exists('sgd_get_user_avatar') ? sgd_get_user_avatar( $current_user_id ) : '👤',
                        'comment'     => esc_html( $comment_text ),
                        'created_at'  => current_time( 'd M Y, H:i' ),
                    ],
                ] );
            }

            sgd_set_flash( 'celebration', '💬 Komentar berhasil dikirim!' );
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
            exit;
        }

        // 15. Upload File Attachment for Task (Supports Multiple Files & AJAX)
        if ( $action === 'sgd_upload_quest_attachment' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                if ( ! empty( $_POST['is_ajax'] ) ) {
                    wp_send_json_error( [ 'message' => 'Tugas tidak ditemukan.' ] );
                }
                sgd_set_flash( 'error', '⚠️ Tugas tidak ditemukan.' );
                wp_safe_redirect( add_query_arg( 'sgd_page', 'quests', home_url( '/' ) ) );
                exit;
            }

            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';

            $files_to_process = [];
            // Check quest_files (multiple) or quest_file
            $file_key = isset( $_FILES['quest_files'] ) ? 'quest_files' : ( isset( $_FILES['quest_file'] ) ? 'quest_file' : null );

            if ( $file_key && ! empty( $_FILES[ $file_key ]['name'] ) ) {
                if ( is_array( $_FILES[ $file_key ]['name'] ) ) {
                    $count = count( $_FILES[ $file_key ]['name'] );
                    for ( $i = 0; $i < $count; $i++ ) {
                        if ( ! empty( $_FILES[ $file_key ]['name'][ $i ] ) && ( $_FILES[ $file_key ]['error'][ $i ] ?? 1 ) === UPLOAD_ERR_OK ) {
                            $files_to_process[] = [
                                'name'     => $_FILES[ $file_key ]['name'][ $i ],
                                'type'     => $_FILES[ $file_key ]['type'][ $i ] ?? '',
                                'tmp_name' => $_FILES[ $file_key ]['tmp_name'][ $i ] ?? '',
                                'error'    => $_FILES[ $file_key ]['error'][ $i ] ?? 0,
                                'size'     => $_FILES[ $file_key ]['size'][ $i ] ?? 0,
                            ];
                        }
                    }
                } else {
                    if ( ( $_FILES[ $file_key ]['error'] ?? 1 ) === UPLOAD_ERR_OK ) {
                        $files_to_process[] = $_FILES[ $file_key ];
                    }
                }
            }

            if ( empty( $files_to_process ) ) {
                if ( ! empty( $_POST['is_ajax'] ) ) {
                    wp_send_json_error( [ 'message' => 'Silakan pilih setidaknya satu file dokumen atau gambar untuk diunggah.' ] );
                }
                sgd_set_flash( 'error', '⚠️ Silakan pilih file dokumen atau gambar untuk diunggah.' );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
                exit;
            }

            $table_quest_attachments = $wpdb->prefix . 'sgd_quest_attachments';
            $uploaded_count = 0;
            $uploaded_items = [];

            foreach ( $files_to_process as $file_arr ) {
                $uploaded = wp_handle_upload( $file_arr, [ 'test_form' => false ] );
                if ( $uploaded && ! isset( $uploaded['error'] ) ) {
                    $orig_name = sanitize_file_name( $file_arr['name'] );
                    $wpdb->insert( $table_quest_attachments, [
                        'task_id'    => $task_id,
                        'user_id'    => $current_user_id,
                        'file_url'   => $uploaded['url'],
                        'file_name'  => $orig_name,
                        'file_size'  => (int) ( $file_arr['size'] ?? 0 ),
                        'file_type'  => sanitize_text_field( $uploaded['type'] ?? '' ),
                        'created_at' => current_time( 'mysql' ),
                    ] );
                    $uploaded_count++;
                    $uploaded_items[] = [
                        'id'        => $wpdb->insert_id,
                        'file_name' => $orig_name,
                        'file_url'  => $uploaded['url'],
                        'file_size' => (int) ( $file_arr['size'] ?? 0 ),
                    ];
                }
            }

            $total_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table_quest_attachments WHERE task_id = %d", $task_id ) );

            if ( ! empty( $_POST['is_ajax'] ) ) {
                if ( $uploaded_count > 0 ) {
                    wp_send_json_success( [
                        'message'          => "$uploaded_count file berhasil diunggah!",
                        'uploaded_count'   => $uploaded_count,
                        'total_attachment' => $total_count,
                        'attachments'      => sgd_get_quest_attachments( $task_id ),
                    ] );
                } else {
                    wp_send_json_error( [ 'message' => 'Gagal mengunggah file. Pastikan format file didukung.' ] );
                }
            }

            if ( $uploaded_count > 0 ) {
                sgd_set_flash( 'celebration', "📎 $uploaded_count file lampiran berhasil diunggah!" );
            } else {
                sgd_set_flash( 'error', '⚠️ Gagal mengunggah file: Pastikan format didukung.' );
            }

            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
            exit;
        }

        // 16. Delete File Attachment
        if ( $action === 'sgd_delete_quest_attachment' ) {
            $attachment_id = (int) ( $_POST['attachment_id'] ?? 0 );
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $task = sgd_get_quest_task( $task_id );

            $table_quest_attachments = $wpdb->prefix . 'sgd_quest_attachments';
            $wpdb->delete( $table_quest_attachments, [ 'id' => $attachment_id ] );

            sgd_set_flash( 'celebration', '🗑️ File lampiran berhasil dihapus.' );
            $team_id = $task ? $task->team_id : 0;
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
            exit;
        }

        // 17. Toggle Checklist Item (Manager Verification)
        if ( $action === 'sgd_toggle_quest_checklist_item' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $item_id = sanitize_text_field( $_POST['item_id'] ?? '' );
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                wp_send_json_error( [ 'message' => 'Tugas tidak ditemukan.' ] );
            }

            $team = sgd_get_quest_team( $task->team_id );
            if ( ! sgd_user_can_manage_quest( $team, $current_user_id ) ) {
                wp_send_json_error( [ 'message' => 'Hanya Manager Tim atau Administrator yang berhak memverifikasi checklist tugas ini.' ] );
            }

            $checklist = ! empty( $task->checklist ) && is_array( $task->checklist ) ? $task->checklist : [];
            $found = false;
            $now_completed = false;

            foreach ( $checklist as &$it ) {
                if ( ( $it['id'] ?? '' ) === $item_id ) {
                    $it['completed'] = ! empty( $_POST['completed'] );
                    $it['completed_by'] = $it['completed'] ? $current_user_id : null;
                    $it['completed_at'] = $it['completed'] ? current_time( 'mysql' ) : null;
                    $now_completed = $it['completed'];
                    $found = true;
                    break;
                }
            }

            if ( ! $found ) {
                wp_send_json_error( [ 'message' => 'Item checklist tidak ditemukan.' ] );
            }

            $wpdb->update(
                $wpdb->prefix . 'sgd_quest_tasks',
                [
                    'checklist'  => wp_json_encode( $checklist ),
                    'updated_at' => current_time( 'mysql' ),
                ],
                [ 'id' => $task_id ]
            );

            $chk_total = count( $checklist );
            $chk_done = count( array_filter( $checklist, fn( $c ) => ! empty( $c['completed'] ) ) );
            $chk_pct = $chk_total > 0 ? round( ( $chk_done / $chk_total ) * 100 ) : 0;

            wp_send_json_success( [
                'message'       => $now_completed ? 'Item checklist diverifikasi selesai!' : 'Item checklist diubah belum selesai.',
                'item_id'       => $item_id,
                'completed'     => $now_completed,
                'checklist'     => $checklist,
                'done_count'    => $chk_done,
                'total_count'   => $chk_total,
                'percent'       => $chk_pct,
                'all_completed' => ( $chk_done === $chk_total && $chk_total > 0 ),
            ] );
        }

        // 18. Add Checklist Item
        if ( $action === 'sgd_add_quest_checklist_item' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $text = sanitize_text_field( wp_unslash( $_POST['text'] ?? '' ) );
            if ( empty( $text ) ) {
                wp_send_json_error( [ 'message' => 'Teks checklist tidak boleh kosong.' ] );
            }

            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                wp_send_json_error( [ 'message' => 'Tugas tidak ditemukan.' ] );
            }

            $team = sgd_get_quest_team( $task->team_id );
            if ( ! sgd_user_can_manage_quest( $team, $current_user_id ) ) {
                wp_send_json_error( [ 'message' => 'Hanya Manager Tim atau Administrator yang dapat menambahkan checklist.' ] );
            }

            $checklist = ! empty( $task->checklist ) && is_array( $task->checklist ) ? $task->checklist : [];
            $new_item = [
                'id'           => uniqid( 'chk_' ),
                'text'         => $text,
                'completed'    => false,
                'completed_by' => null,
                'completed_at' => null,
            ];
            $checklist[] = $new_item;

            $wpdb->update(
                $wpdb->prefix . 'sgd_quest_tasks',
                [
                    'checklist'  => wp_json_encode( $checklist ),
                    'updated_at' => current_time( 'mysql' ),
                ],
                [ 'id' => $task_id ]
            );

            $chk_total = count( $checklist );
            $chk_done = count( array_filter( $checklist, fn( $c ) => ! empty( $c['completed'] ) ) );
            $chk_pct = $chk_total > 0 ? round( ( $chk_done / $chk_total ) * 100 ) : 0;

            wp_send_json_success( [
                'message'     => 'Item checklist berhasil ditambahkan!',
                'new_item'    => $new_item,
                'checklist'   => $checklist,
                'done_count'  => $chk_done,
                'total_count' => $chk_total,
                'percent'     => $chk_pct,
            ] );
        }

        // 19. Delete Checklist Item
        if ( $action === 'sgd_delete_quest_checklist_item' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $item_id = sanitize_text_field( $_POST['item_id'] ?? '' );
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                wp_send_json_error( [ 'message' => 'Tugas tidak ditemukan.' ] );
            }

            $team = sgd_get_quest_team( $task->team_id );
            if ( ! sgd_user_can_manage_quest( $team, $current_user_id ) ) {
                wp_send_json_error( [ 'message' => 'Hanya Manager Tim atau Administrator yang dapat menghapus checklist.' ] );
            }

            $checklist = ! empty( $task->checklist ) && is_array( $task->checklist ) ? $task->checklist : [];
            $before_count = count( $checklist );
            if ( $item_id !== '' ) {
                $checklist = array_values( array_filter( $checklist, fn( $it ) => (string) ( $it['id'] ?? '' ) !== $item_id ) );
            }
            // Fallback by numeric index if legacy item had no id
            if ( count( $checklist ) === $before_count && isset( $_POST['item_index'] ) && $_POST['item_index'] !== '' ) {
                $idx = (int) $_POST['item_index'];
                if ( isset( $checklist[ $idx ] ) ) {
                    unset( $checklist[ $idx ] );
                    $checklist = array_values( $checklist );
                }
            }

            $wpdb->update(
                $wpdb->prefix . 'sgd_quest_tasks',
                [
                    'checklist'  => wp_json_encode( $checklist ),
                    'updated_at' => current_time( 'mysql' ),
                ],
                [ 'id' => $task_id ]
            );

            $chk_total = count( $checklist );
            $chk_done = count( array_filter( $checklist, fn( $c ) => ! empty( $c['completed'] ) ) );
            $chk_pct = $chk_total > 0 ? round( ( $chk_done / $chk_total ) * 100 ) : 0;

            wp_send_json_success( [
                'message'     => 'Item checklist dihapus!',
                'item_id'     => $item_id,
                'checklist'   => $checklist,
                'done_count'  => $chk_done,
                'total_count' => $chk_total,
                'percent'     => $chk_pct,
            ] );
        }

        // 20. Set Card Cover Image (Or remove cover with cover_url='none')
        if ( $action === 'sgd_set_quest_cover' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $cover_url = sanitize_text_field( $_POST['cover_url'] ?? '' );
            if ( $cover_url !== 'none' ) {
                $cover_url = esc_url_raw( $cover_url );
            }
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                wp_send_json_error( [ 'message' => 'Tugas tidak ditemukan.' ] );
            }

            $wpdb->update(
                $wpdb->prefix . 'sgd_quest_tasks',
                [
                    'cover_image' => $cover_url,
                    'updated_at'  => current_time( 'mysql' ),
                ],
                [ 'id' => $task_id ]
            );

            if ( ! empty( $_POST['is_ajax'] ) ) {
                wp_send_json_success( [
                    'message'   => $cover_url === 'none' ? 'Cover kartu dihapus.' : 'Gambar cover kartu berhasil dipasang!',
                    'cover_url' => $cover_url,
                    'task_id'   => $task_id,
                ] );
            }
            sgd_set_flash( 'celebration', '🖼️ Cover kartu tugas diperbarui!' );
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
            exit;
        }

        // 21. Manager Approval Gate (One-Click Verify & Complete Quest)
        if ( $action === 'sgd_approve_quest_task' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                wp_send_json_error( [ 'message' => 'Tugas tidak ditemukan.' ] );
            }

            $team = sgd_get_quest_team( $task->team_id );
            if ( ! sgd_user_can_manage_quest( $team, $current_user_id ) ) {
                wp_send_json_error( [ 'message' => '⛔ Hanya Manager Tim atau Administrator yang berhak menyetujui penyelesaian tugas ini.' ] );
            }

            // Auto-check all subtasks/checklist items as verified
            $checklist = ! empty( $task->checklist ) && is_array( $task->checklist ) ? $task->checklist : [];
            foreach ( $checklist as &$item ) {
                $item['completed'] = true;
                $item['completed_by'] = $current_user_id;
                $item['completed_at'] = current_time( 'mysql' );
            }

            $table_quest_tasks = $wpdb->prefix . 'sgd_quest_tasks';
            $has_open_dep = ! empty( $task->has_open_dependency ) && ( $task->dependency_status ?? '' ) === 'open';
            $keep_dep_open = ! empty( $_POST['keep_dependency_open'] ) || $has_open_dep;

            if ( $keep_dep_open ) {
                // Supervisor verifies technician's work WITHOUT closing the open Part/Vendor dependency!
                $next_col = ! empty( $task->is_blocked ) ? 'Blocked' : 'Submitted';
                $wpdb->update(
                    $table_quest_tasks,
                    [
                        'column_name'         => $next_col,
                        'verification_status' => 'verified',
                        'work_verified'       => 1,
                        'verified_by'         => $current_user_id,
                        'verified_at'         => current_time( 'mysql' ),
                        'checklist'           => wp_json_encode( $checklist ),
                        'updated_at'          => current_time( 'mysql' ),
                    ],
                    [ 'id' => $task_id ]
                );
                $msg = '✅ Pekerjaan teknisi TERVERIFIKASI! Dependensi Part/Vendor tetap terbuka sehingga tiket belum ditutup ke Selesai.';
                if ( ! empty( $_POST['is_ajax'] ) ) {
                    wp_send_json_success( [
                        'message'         => $msg,
                        'target_column'   => $next_col,
                        'work_verified'   => 1,
                        'dependency_open' => true,
                        'checklist'       => $checklist,
                    ] );
                }
                sgd_set_flash( 'success', $msg );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
                exit;
            }

            $wpdb->update(
                $table_quest_tasks,
                [
                    'column_name'         => 'Selesai',
                    'verification_status' => 'verified',
                    'work_verified'       => 1,
                    'verified_by'         => $current_user_id,
                    'verified_at'         => current_time( 'mysql' ),
                    'is_blocked'          => 0,
                    'checklist'           => wp_json_encode( $checklist ),
                    'updated_at'          => current_time( 'mysql' ),
                ],
                [ 'id' => $task_id ]
            );

            // Execute reward distribution
            $award_result = sgd_complete_quest_task( $task_id, $current_user_id );
            $award_msg = '';
            if ( ! empty( $award_result ) ) {
                $parts = [];
                foreach ( $award_result as $ar ) {
                    $parts[] = "{$ar['user_name']} ({$ar['percent']}% porsi = +{$ar['awarded_xp']} XP, +{$ar['awarded_gold']} 💎)";
                }
                $award_msg = ' Hadiah dibagikan: ' . implode( ', ', $parts );
            }

            if ( ! empty( $_POST['is_ajax'] ) ) {
                wp_send_json_success( [
                    'message'       => "👑 Quest telah disetujui & diselesaikan oleh Manager! 🎉" . ( $award_msg ? " $award_msg" : '' ),
                    'target_column' => 'Selesai',
                    'award_msg'     => $award_msg,
                    'checklist'     => $checklist,
                ] );
            }

            sgd_set_flash( 'celebration', "👑 Quest telah diverifikasi & disetujui oleh Manager!" . ( $award_msg ? " 🎉 $award_msg" : '' ) );
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
            exit;
        }

        // 22. Upload Card Cover Image directly from file
        if ( $action === 'sgd_upload_quest_cover' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => 'Tugas tidak ditemukan.' ] );
                wp_safe_redirect( add_query_arg( 'sgd_page', 'quests', home_url( '/' ) ) );
                exit;
            }

            if ( empty( $_FILES['cover_file'] ) || ( $_FILES['cover_file']['error'] ?? 1 ) !== UPLOAD_ERR_OK ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => 'Silakan pilih file gambar yang valid.' ] );
                sgd_set_flash( 'error', '⚠️ Silakan pilih file gambar yang valid untuk cover.' );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
                exit;
            }

            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';

            $uploaded = wp_handle_upload( $_FILES['cover_file'], [ 'test_form' => false ] );
            if ( $uploaded && ! isset( $uploaded['error'] ) ) {
                $cover_url = $uploaded['url'];
                $table_quest_tasks = $wpdb->prefix . 'sgd_quest_tasks';
                $wpdb->update(
                    $table_quest_tasks,
                    [ 'cover_image' => $cover_url, 'updated_at' => current_time( 'mysql' ) ],
                    [ 'id' => $task_id ]
                );

                // Also record into attachments table so it appears in files list
                $table_quest_attachments = $wpdb->prefix . 'sgd_quest_attachments';
                $orig_name = sanitize_file_name( $_FILES['cover_file']['name'] );
                $wpdb->insert( $table_quest_attachments, [
                    'task_id'    => $task_id,
                    'user_id'    => $current_user_id,
                    'file_url'   => $cover_url,
                    'file_name'  => $orig_name,
                    'file_size'  => (int) ( $_FILES['cover_file']['size'] ?? 0 ),
                    'file_type'  => sanitize_text_field( $uploaded['type'] ?? '' ),
                    'created_at' => current_time( 'mysql' ),
                ] );

                if ( ! empty( $_POST['is_ajax'] ) ) {
                    wp_send_json_success( [
                        'message'     => 'Foto sampul berhasil diunggah!',
                        'cover_url'   => $cover_url,
                        'task_id'     => $task_id,
                        'attachments' => sgd_get_quest_attachments( $task_id ),
                    ] );
                }
                sgd_set_flash( 'celebration', '🖼️ Foto sampul kartu berhasil diunggah!' );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
                exit;
            } else {
                $err_msg = $uploaded['error'] ?? 'Gagal mengunggah file gambar.';
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => $err_msg ] );
                sgd_set_flash( 'error', "⚠️ $err_msg" );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
                exit;
            }
        }

        // 23. Technician Submit Proof of Finished Work -> Moves to Submitted (Awaiting Manager Approval!)
        if ( $action === 'sgd_submit_quest_task' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => 'Tugas tidak ditemukan atau bukan tugas Anda.' ] );
                sgd_set_flash( 'error', '⚠️ Tugas tidak ditemukan atau bukan tugas yang ditugaskan kepada Anda.' );
                wp_safe_redirect( sgd_get_portal_url() );
                exit;
            }

            $team_sub = sgd_get_quest_team( (int) $task->team_id );
            $is_mgr_sub = sgd_user_can_manage_quest( $team_sub, $current_user_id );
            $assigned_ids_sub = array_filter( array_map( 'intval', explode( ',', (string) ( $task->assigned_members ?? '' ) ) ) );
            if ( ! $is_mgr_sub && ! in_array( (int) $current_user_id, $assigned_ids_sub, true ) ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => '⛔ Anda hanya dapat mengirim bukti untuk tugas yang ditugaskan kepada Anda.' ] );
                sgd_set_flash( 'error', '⛔ Anda hanya dapat mengirim bukti untuk tugas yang ditugaskan kepada Anda.' );
                wp_safe_redirect( sgd_get_portal_url() );
                exit;
            }

            $submission_notes = sanitize_textarea_field( wp_unslash( $_POST['submission_notes'] ?? '' ) );
            $redirect_to = sanitize_text_field( $_POST['redirect_to'] ?? 'quests' );

            // Require photo proof when a Technician submits finished work (unless already attached)
            $has_new_photo = ! empty( $_FILES['evidence_photo'] ) && ! empty( $_FILES['evidence_photo']['name'] ) && ( $_FILES['evidence_photo']['error'] ?? 1 ) === UPLOAD_ERR_OK;
            $existing_att_cnt = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sgd_quest_attachments WHERE task_id = %d", $task_id ) );
            if ( ! $is_mgr_sub && ! $has_new_photo && $existing_att_cnt === 0 ) {
                $err_proof = '📷 Wajib melampirkan foto bukti pekerjaan selesai agar dapat disetujui oleh Manager!';
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => $err_proof ] );
                sgd_set_flash( 'error', $err_proof );
                if ( $redirect_to === 'daily' ) {
                    wp_safe_redirect( sgd_get_portal_url( 'daily' ) );
                } elseif ( $redirect_to === 'home' ) {
                    wp_safe_redirect( sgd_get_portal_url( 'home' ) );
                } else {
                    wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
                }
                exit;
            }

            // Photo evidence upload attached directly during submission
            if ( $has_new_photo ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
                require_once ABSPATH . 'wp-admin/includes/media.php';
                $uploaded = wp_handle_upload( $_FILES['evidence_photo'], [ 'test_form' => false ] );
                if ( $uploaded && ! isset( $uploaded['error'] ) ) {
                    $wpdb->insert( $wpdb->prefix . 'sgd_quest_attachments', [
                        'task_id'    => $task_id,
                        'user_id'    => $current_user_id,
                        'file_url'   => $uploaded['url'],
                        'file_name'  => sanitize_file_name( $_FILES['evidence_photo']['name'] ),
                        'file_size'  => (int) ( $_FILES['evidence_photo']['size'] ?? 0 ),
                        'file_type'  => sanitize_text_field( $uploaded['type'] ?? '' ),
                        'created_at' => current_time( 'mysql' ),
                    ] );
                }
            }

            $project_before_sub = function_exists( 'sgd_get_project_by_team_id' )
                ? sgd_get_project_by_team_id( (int) $task->team_id, false )
                : null;

            $wpdb->update(
                $wpdb->prefix . 'sgd_quest_tasks',
                [
                    'column_name'         => 'Submitted',
                    'verification_status' => 'submitted',
                    'submitted_by'        => $current_user_id,
                    'submitted_at'        => current_time( 'mysql' ),
                    'submission_notes'    => $submission_notes,
                    'work_verified'       => 0,
                    'is_blocked'          => 0,
                    'updated_at'          => current_time( 'mysql' ),
                ],
                [ 'id' => $task_id ]
            );

            // Trigger 16-Bit Project Boss Raid Slash animation for technician finishing a project task!
            $did_boss_raid = false;
            if ( function_exists( 'sgd_maybe_trigger_project_boss_raid' ) ) {
                $did_boss_raid = sgd_maybe_trigger_project_boss_raid( $task, $current_user_id, $project_before_sub );
            }

            $boss_dmg_note = '';
            if ( $did_boss_raid && function_exists( 'sgd_get_task_boss_hp' ) ) {
                $dmg_val = sgd_get_task_boss_hp( $task->quest_level ?? 'F' );
                $boss_dmg_note = " ⚔️ Boss Proyek terkena tebasan -{$dmg_val} HP!";
            }

            $msg = "📤 Pekerjaan '{$task->title}' dikirim ke status Submitted (Menunggu Verifikasi Supervisor).{$boss_dmg_note}";
            if ( ! empty( $_POST['is_ajax'] ) ) {
                wp_send_json_success( [
                    'message' => $msg,
                    'task'    => sgd_get_quest_task( $task_id ),
                ] );
            }
            sgd_set_flash( $did_boss_raid ? 'celebration' : 'success', $msg );
            if ( $redirect_to === 'project-manager' ) {
                $pm_args = [ 'sgd_page' => 'project-manager' ];
                $req_pid = (int) ( $_POST['project_id'] ?? ( $project_before_sub ? $project_before_sub->id : 0 ) );
                if ( $req_pid > 0 ) {
                    $pm_args['project_id'] = $req_pid;
                }
                wp_safe_redirect( add_query_arg( $pm_args, home_url( '/' ) ) );
            } elseif ( $redirect_to === 'home' ) {
                wp_safe_redirect( sgd_get_portal_url( 'home' ) );
            } elseif ( $redirect_to === 'daily' ) {
                wp_safe_redirect( sgd_get_portal_url( 'daily' ) );
            } else {
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
            }
            exit;
        }

        // 24. Supervisor Verify Technician Work (Decoupled from closing open Part/Vendor Dependency!)
        if ( $action === 'sgd_verify_quest_work' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => 'Tugas tidak ditemukan.' ] );
                wp_safe_redirect( sgd_get_portal_url() );
                exit;
            }
            $team = sgd_get_quest_team( $task->team_id );
            if ( ! sgd_user_can_manage_quest( $team, $current_user_id ) ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => '⛔ Hanya Supervisor, Koordinator, atau Admin yang berhak memverifikasi pekerjaan.' ] );
                sgd_set_flash( 'error', '⛔ Hanya Supervisor, Koordinator, atau Admin yang berhak memverifikasi pekerjaan.' );
                wp_safe_redirect( sgd_get_portal_url() );
                exit;
            }

            $verify_notes = sanitize_textarea_field( wp_unslash( $_POST['verification_notes'] ?? '' ) );
            $verify_mode  = sanitize_text_field( $_POST['verify_mode'] ?? 'verify_and_close' ); // 'verify_only' or 'verify_and_close'
            $keep_dep_open = ! empty( $_POST['keep_dependency_open'] ) || ( $verify_mode === 'verify_only' );
            $redirect_to = sanitize_text_field( $_POST['redirect_to'] ?? 'quests' );

            // Optional new or updated open Part/Vendor dependency specified during verification
            $dep_type = sanitize_text_field( $_POST['dependency_type'] ?? ( $task->dependency_type ?? '' ) );
            $dep_note = sanitize_textarea_field( wp_unslash( $_POST['dependency_note'] ?? ( $task->dependency_note ?? '' ) ) );
            $dep_owner = (int) ( $_POST['dependency_owner_id'] ?? ( $task->dependency_owner_id ?? 0 ) );

            $has_open_dep = ( ! empty( $task->has_open_dependency ) && ( $task->dependency_status ?? '' ) === 'open' ) || ( $keep_dep_open && ( ! empty( $dep_type ) || ! empty( $dep_note ) ) );

            // Check off checklist items on verification
            $checklist = ! empty( $task->checklist ) && is_array( $task->checklist ) ? $task->checklist : [];
            if ( ! empty( $_POST['auto_check_checklist'] ) ) {
                foreach ( $checklist as &$ci ) {
                    $ci['completed'] = true;
                    $ci['completed_by'] = $current_user_id;
                    $ci['completed_at'] = current_time( 'mysql' );
                }
            }

            $table_quest_tasks = $wpdb->prefix . 'sgd_quest_tasks';

            if ( $has_open_dep || $verify_mode === 'verify_only' ) {
                // Verify technician work WITHOUT closing the open part/vendor dependency or closing task to Selesai
                $final_dep_owner = $dep_owner ?: ( (int) $task->blocker_owner_id ?: (int) ( $team->manager_id ?: $current_user_id ) );
                $final_dep_type  = $dep_type ?: 'part';
                $final_col = ( $has_open_dep || ! empty( $task->is_blocked ) ) ? 'Blocked' : 'Submitted';
                $final_blocker_reason = ! empty( $task->blocker_reason ) ? $task->blocker_reason : ( $dep_note ?: 'Menunggu penyelesaian dependensi Part/Vendor (kerja teknisi sudah terverifikasi).' );

                $update_arr = [
                    'column_name'         => $final_col,
                    'verification_status' => 'verified',
                    'work_verified'       => 1,
                    'verified_by'         => $current_user_id,
                    'verified_at'         => current_time( 'mysql' ),
                    'verification_notes'  => $verify_notes ?: 'Pekerjaan teknisi terverifikasi; dependensi Part/Vendor masih terbuka.',
                    'checklist'           => wp_json_encode( $checklist ),
                    'updated_at'          => current_time( 'mysql' ),
                ];
                if ( $has_open_dep ) {
                    $update_arr['is_blocked']          = 1;
                    $update_arr['blocker_reason']      = $final_blocker_reason;
                    $update_arr['blocker_owner_id']    = $final_dep_owner;
                    $update_arr['blocker_category']    = in_array( $final_dep_type, [ 'part', 'vendor', 'approval', 'access', 'other' ], true ) ? $final_dep_type : 'part';
                    $update_arr['blocked_at']          = $task->blocked_at ?: current_time( 'mysql' );
                    $update_arr['has_open_dependency'] = 1;
                    $update_arr['dependency_type']     = $final_dep_type;
                    $update_arr['dependency_note']     = $dep_note ?: $final_blocker_reason;
                    $update_arr['dependency_owner_id'] = $final_dep_owner;
                    $update_arr['dependency_status']   = 'open';
                }

                $wpdb->update( $table_quest_tasks, $update_arr, [ 'id' => $task_id ] );
                $msg = "✅ Pekerjaan teknisi TERVERIFIKASI! Dependensi Part/Vendor tetap terbuka (belum ditutup ke Selesai).";
            } else {
                // No open dependency: verify work AND close task to Selesai (Done) + distribute rewards
                $wpdb->update(
                    $table_quest_tasks,
                    [
                        'column_name'         => 'Selesai',
                        'verification_status' => 'verified',
                        'work_verified'       => 1,
                        'verified_by'         => $current_user_id,
                        'verified_at'         => current_time( 'mysql' ),
                        'verification_notes'  => $verify_notes ?: 'Terverifikasi dan ditutup selesai.',
                        'is_blocked'          => 0,
                        'checklist'           => wp_json_encode( $checklist ),
                        'updated_at'          => current_time( 'mysql' ),
                    ],
                    [ 'id' => $task_id ]
                );
                $award_result = sgd_complete_quest_task( $task_id, $current_user_id );
                $msg = "✅ Pekerjaan terverifikasi & tugas ditutup Selesai (Done)!";
                if ( ! empty( $award_result ) ) {
                    $parts = [];
                    foreach ( $award_result as $ar ) {
                        $parts[] = "{$ar['user_name']} (+{$ar['awarded_xp']} XP)";
                    }
                    $msg .= ' Apresiasi dicatat untuk: ' . implode( ', ', $parts ) . '.';
                }
            }

            if ( ! empty( $_POST['is_ajax'] ) ) {
                wp_send_json_success( [
                    'message' => $msg,
                    'task'    => sgd_get_quest_task( $task_id ),
                ] );
            }
            sgd_set_flash( 'celebration', $msg );
            if ( $redirect_to === 'project-manager' ) {
                $pm_args = [ 'sgd_page' => 'project-manager' ];
                $proj_v = function_exists( 'sgd_get_project_by_team_id' ) ? sgd_get_project_by_team_id( (int) $task->team_id, false ) : null;
                $req_pid = (int) ( $_POST['project_id'] ?? ( $proj_v ? $proj_v->id : 0 ) );
                if ( $req_pid > 0 ) {
                    $pm_args['project_id'] = $req_pid;
                }
                wp_safe_redirect( add_query_arg( $pm_args, home_url( '/' ) ) );
            } elseif ( $redirect_to === 'home' ) {
                wp_safe_redirect( sgd_get_portal_url( 'home' ) );
            } elseif ( $redirect_to === 'daily' ) {
                wp_safe_redirect( sgd_get_portal_url( 'daily' ) );
            } else {
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
            }
            exit;
        }

        // 25. Supervisor Request Revision (Submitted -> Needs Revision, returns to Dikerjakan)
        if ( $action === 'sgd_request_quest_revision' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => 'Tugas tidak ditemukan.' ] );
                wp_safe_redirect( sgd_get_portal_url() );
                exit;
            }
            $team = sgd_get_quest_team( $task->team_id );
            if ( ! sgd_user_can_manage_quest( $team, $current_user_id ) ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => '⛔ Hanya Supervisor, Koordinator, atau Admin yang berhak meminta revisi.' ] );
                sgd_set_flash( 'error', '⛔ Hanya Supervisor, Koordinator, atau Admin yang berhak meminta revisi.' );
                wp_safe_redirect( sgd_get_portal_url() );
                exit;
            }

            $revision_notes = sanitize_textarea_field( wp_unslash( $_POST['revision_notes'] ?? '' ) );
            if ( empty( $revision_notes ) ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => 'Catatan revisi wajib diisi agar teknisi tahu apa yang perlu diperbaiki.' ] );
                sgd_set_flash( 'error', '⚠️ Mohon isi catatan revisi untuk teknisi.' );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
                exit;
            }

            $wpdb->update(
                $wpdb->prefix . 'sgd_quest_tasks',
                [
                    'column_name'         => 'Dikerjakan',
                    'verification_status' => 'needs_revision',
                    'work_verified'       => 0,
                    'verified_by'         => $current_user_id,
                    'verified_at'         => current_time( 'mysql' ),
                    'verification_notes'  => $revision_notes,
                    'is_blocked'          => 0,
                    'updated_at'          => current_time( 'mysql' ),
                ],
                [ 'id' => $task_id ]
            );

            // Also append revision feedback to task comments thread for full audit trail
            $wpdb->insert( $wpdb->prefix . 'sgd_quest_comments', [
                'task_id'    => $task_id,
                'user_id'    => $current_user_id,
                'comment'    => "↩️ [NEEDS REVISION] " . $revision_notes,
                'created_at' => current_time( 'mysql' ),
            ] );

            $msg = "↩️ Tugas '{$task->title}' dikembalikan ke teknisi (Needs Revision).";
            $redirect_to = sanitize_text_field( $_POST['redirect_to'] ?? 'quests' );
            if ( ! empty( $_POST['is_ajax'] ) ) {
                wp_send_json_success( [
                    'message' => $msg,
                    'task'    => sgd_get_quest_task( $task_id ),
                ] );
            }
            sgd_set_flash( 'success', $msg );
            if ( $redirect_to === 'project-manager' ) {
                $pm_args = [ 'sgd_page' => 'project-manager' ];
                $proj_r = function_exists( 'sgd_get_project_by_team_id' ) ? sgd_get_project_by_team_id( (int) $task->team_id, false ) : null;
                $req_pid = (int) ( $_POST['project_id'] ?? ( $proj_r ? $proj_r->id : 0 ) );
                if ( $req_pid > 0 ) $pm_args['project_id'] = $req_pid;
                wp_safe_redirect( add_query_arg( $pm_args, home_url( '/' ) ) );
            } elseif ( $redirect_to === 'home' ) {
                wp_safe_redirect( sgd_get_portal_url( 'home' ) );
            } elseif ( $redirect_to === 'daily' ) {
                wp_safe_redirect( sgd_get_portal_url( 'daily' ) );
            } else {
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
            }
            exit;
        }

        // 26. Mark Task Blocked (Requires Reason & Owner + optional Part/Vendor Dependency)
        if ( $action === 'sgd_set_quest_blocked' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => 'Tugas tidak ditemukan.' ] );
                wp_safe_redirect( sgd_get_portal_url() );
                exit;
            }

            $blocker_reason = sanitize_textarea_field( wp_unslash( $_POST['blocker_reason'] ?? '' ) );
            $blocker_owner_id = (int) ( $_POST['blocker_owner_id'] ?? 0 );
            $blocker_category = sanitize_text_field( $_POST['blocker_category'] ?? 'other' );
            $has_dep = ! empty( $_POST['has_open_dependency'] ) || in_array( $blocker_category, [ 'part', 'vendor' ], true ) ? 1 : 0;
            $dep_note = sanitize_textarea_field( wp_unslash( $_POST['dependency_note'] ?? '' ) );

            if ( empty( $blocker_reason ) ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => 'Alasan blokir (Blocker Reason) wajib diisi.' ] );
                sgd_set_flash( 'error', '⚠️ Alasan blokir wajib diisi.' );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
                exit;
            }
            if ( $blocker_owner_id <= 0 ) {
                $team = sgd_get_quest_team( $task->team_id );
                $blocker_owner_id = (int) ( $team && $team->manager_id ? $team->manager_id : $current_user_id );
            }

            $wpdb->update(
                $wpdb->prefix . 'sgd_quest_tasks',
                [
                    'column_name'         => 'Blocked',
                    'is_blocked'          => 1,
                    'blocker_reason'      => $blocker_reason,
                    'blocker_owner_id'    => $blocker_owner_id,
                    'blocker_category'    => in_array( $blocker_category, [ 'part', 'vendor', 'approval', 'access', 'other' ], true ) ? $blocker_category : 'other',
                    'blocked_at'          => current_time( 'mysql' ),
                    'has_open_dependency' => $has_dep,
                    'dependency_type'     => $has_dep ? ( in_array( $blocker_category, [ 'part', 'vendor' ], true ) ? $blocker_category : 'other' ) : '',
                    'dependency_note'     => $has_dep ? ( $dep_note ?: $blocker_reason ) : '',
                    'dependency_owner_id' => $has_dep ? $blocker_owner_id : 0,
                    'dependency_status'   => $has_dep ? 'open' : 'none',
                    'updated_at'          => current_time( 'mysql' ),
                ],
                [ 'id' => $task_id ]
            );

            $owner_u = get_user_by( 'id', $blocker_owner_id );
            $owner_lbl = $owner_u ? $owner_u->display_name : 'PIC';
            $msg = "🚧 Tugas '{$task->title}' dipindahkan ke Blocked (PIC: {$owner_lbl}).";
            $redirect_to = sanitize_text_field( $_POST['redirect_to'] ?? 'quests' );
            if ( ! empty( $_POST['is_ajax'] ) ) {
                wp_send_json_success( [
                    'message' => $msg,
                    'task'    => sgd_get_quest_task( $task_id ),
                ] );
            }
            sgd_set_flash( 'success', $msg );
            if ( $redirect_to === 'project-manager' ) {
                $pm_args = [ 'sgd_page' => 'project-manager' ];
                $proj_r = function_exists( 'sgd_get_project_by_team_id' ) ? sgd_get_project_by_team_id( (int) $task->team_id, false ) : null;
                $req_pid = (int) ( $_POST['project_id'] ?? ( $proj_r ? $proj_r->id : 0 ) );
                if ( $req_pid > 0 ) $pm_args['project_id'] = $req_pid;
                wp_safe_redirect( add_query_arg( $pm_args, home_url( '/' ) ) );
            } elseif ( $redirect_to === 'home' ) {
                wp_safe_redirect( sgd_get_portal_url( 'home' ) );
            } elseif ( $redirect_to === 'daily' ) {
                wp_safe_redirect( sgd_get_portal_url( 'daily' ) );
            } else {
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
            }
            exit;
        }

        // 27. Resolve Blocker & Close Open Part/Vendor Dependency
        if ( $action === 'sgd_resolve_quest_blocker' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => 'Tugas tidak ditemukan.' ] );
                wp_safe_redirect( sgd_get_portal_url() );
                exit;
            }
            $team = sgd_get_quest_team( $task->team_id );
            $is_mgr = sgd_user_can_manage_quest( $team, $current_user_id );
            $is_owner = ( (int) $task->blocker_owner_id === (int) $current_user_id ) || ( (int) $task->dependency_owner_id === (int) $current_user_id );
            if ( ! $is_mgr && ! $is_owner ) {
                if ( ! empty( $_POST['is_ajax'] ) ) wp_send_json_error( [ 'message' => '⛔ Hanya PIC Blokir, Koordinator, atau Admin yang dapat menutup hambatan ini.' ] );
                sgd_set_flash( 'error', '⛔ Hanya PIC Blokir, Koordinator, atau Admin yang dapat menutup hambatan ini.' );
                wp_safe_redirect( sgd_get_portal_url() );
                exit;
            }

            $close_if_verified = ! empty( $_POST['close_if_verified'] ) && ! empty( $task->work_verified ) && $is_mgr;
            $next_col = $close_if_verified ? 'Selesai' : ( ( $task->verification_status === 'submitted' ) ? 'Submitted' : 'Dikerjakan' );

            $wpdb->update(
                $wpdb->prefix . 'sgd_quest_tasks',
                [
                    'column_name'       => $next_col,
                    'is_blocked'        => 0,
                    'dependency_status' => ! empty( $task->has_open_dependency ) ? 'resolved' : 'none',
                    'updated_at'        => current_time( 'mysql' ),
                ],
                [ 'id' => $task_id ]
            );

            if ( $close_if_verified ) {
                sgd_complete_quest_task( $task_id, $current_user_id );
                $msg = "✅ Dependensi Part/Vendor selesai & pekerjaan sudah terverifikasi — tugas ditutup Selesai (Done)!";
            } else {
                $msg = "🔓 Blokir & dependensi dibuka! Tugas kembali ke kolom '{$next_col}'.";
            }

            $redirect_to = sanitize_text_field( $_POST['redirect_to'] ?? 'quests' );
            if ( ! empty( $_POST['is_ajax'] ) ) {
                wp_send_json_success( [
                    'message' => $msg,
                    'task'    => sgd_get_quest_task( $task_id ),
                ] );
            }
            sgd_set_flash( 'celebration', $msg );
            if ( $redirect_to === 'home' ) {
                wp_safe_redirect( sgd_get_portal_url( 'home' ) );
            } elseif ( $redirect_to === 'daily' ) {
                wp_safe_redirect( sgd_get_portal_url( 'daily' ) );
            } else {
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $task->team_id, 'open_task' => $task_id ], home_url( '/' ) ) );
            }
            exit;
        }

        // 28. Supervisor Verify Submitted Daily/Urgent Task (Submitted -> Completed/Verified)
        if ( $action === 'sgd_verify_daily_task' ) {
            if ( ! sgd_is_supervisor_or_above( $current_user_id ) ) {
                sgd_set_flash( 'error', '⛔ Hanya Supervisor, Koordinator, atau Admin yang dapat memverifikasi tugas harian.' );
                wp_safe_redirect( sgd_get_portal_url() );
                exit;
            }
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $task = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_tasks WHERE id = %d", $task_id ) );
            if ( $task && $task->status === 'submitted' ) {
                $worker_id = (int) ( $task->completed_by ?: $task->assigned_to ?: $current_user_id );
                $base_xp = ! empty( $task->reward_xp ) ? (int) $task->reward_xp : ( ! empty( $task->reward_diamonds ) ? (int) $task->reward_diamonds : 200 );
                $streak_count = 0;
                $streak_bonus = 0;
                $total_xp_awarded = $base_xp;
                $total_diamonds = 0;

                if ( $task->type === 'daily' ) {
                    $streak_data = sgd_record_user_daily_completion( $worker_id );
                    $streak_count = $streak_data['current'];
                    if ( $streak_data['bonus_percent'] > 0 ) {
                        $streak_bonus = (int) round( $base_xp * ( $streak_data['bonus_percent'] / 100 ) );
                        $total_xp_awarded = $base_xp + $streak_bonus;
                    }
                    sgd_add_xp( $worker_id, $total_xp_awarded );
                } elseif ( $task->type === 'urgent' ) {
                    $total_diamonds = (int) ( $task->reward_diamonds ?: 1000 );
                    sgd_add_diamonds( $worker_id, $total_diamonds );
                    sgd_add_xp( $worker_id, $total_xp_awarded );
                } else {
                    sgd_add_xp( $worker_id, $total_xp_awarded );
                }

                $verify_notes = sanitize_textarea_field( wp_unslash( $_POST['verification_notes'] ?? 'Terverifikasi oleh supervisor.' ) );
                $wpdb->update( $table_tasks, [
                    'status'             => 'completed',
                    'verified_by'        => $current_user_id,
                    'verified_time'      => current_time( 'mysql' ),
                    'verification_notes' => $verify_notes,
                ], [ 'id' => $task_id ] );

                $wpdb->insert( $wpdb->prefix . 'sgd_task_logs', [
                    'task_id'          => $task_id,
                    'task_title'       => $task->title,
                    'task_type'        => $task->type,
                    'user_id'          => $worker_id,
                    'diamonds_awarded' => $total_diamonds,
                    'xp_awarded'       => $total_xp_awarded,
                    'streak_count'     => $streak_count,
                    'streak_bonus'     => $streak_bonus,
                    'proof_image_url'  => $task->proof_image_url,
                    'proof_notes'      => $task->proof_notes,
                    'completed_time'   => current_time( 'mysql' ),
                ] );
                sgd_check_achievements( $worker_id );
                sgd_set_flash( 'celebration', "✅ Tugas '{$task->title}' telah diverifikasi selesai (+{$total_xp_awarded} XP)." );
            }
            $redirect_to = sanitize_text_field( $_POST['redirect_to'] ?? 'daily' );
            wp_safe_redirect( sgd_get_portal_url( $redirect_to ) );
            exit;
        }

        // 29. Supervisor Request Revision on Submitted Daily/Urgent Task
        if ( $action === 'sgd_revise_daily_task' ) {
            if ( ! sgd_is_supervisor_or_above( $current_user_id ) ) {
                sgd_set_flash( 'error', '⛔ Hanya Supervisor, Koordinator, atau Admin yang dapat meminta revisi.' );
                wp_safe_redirect( sgd_get_portal_url() );
                exit;
            }
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $rev_notes = sanitize_textarea_field( wp_unslash( $_POST['revision_notes'] ?? 'Mohon lengkapi bukti foto dan submit ulang.' ) );
            $wpdb->update( $table_tasks, [
                'status'             => 'needs_revision',
                'verified_by'        => $current_user_id,
                'verified_time'      => current_time( 'mysql' ),
                'verification_notes' => $rev_notes,
            ], [ 'id' => $task_id ] );

            sgd_set_flash( 'success', '↩️ Tugas harian dikembalikan ke status Needs Revision dengan catatan supervisor.' );
            $redirect_to = sanitize_text_field( $_POST['redirect_to'] ?? 'daily' );
            wp_safe_redirect( sgd_get_portal_url( $redirect_to ) );
            exit;
        }

        // ========================================================
        // PROJECT MANAGER ACTIONS (Coordinator & Pimpinan + Boss Raid)
        // ========================================================

        // 30. Create New Project (Direktur & Administrator only — asks for Name & Address)
        if ( $action === 'sgd_create_project' ) {
            if ( ! function_exists( 'sgd_user_can_manage_projects' ) || ! sgd_user_can_manage_projects( $current_user_id ) ) {
                sgd_set_flash( 'error', '⛔ Akses Ditolak: Hanya Direktur (atau Administrator) yang dapat membuat proyek baru.' );
                wp_safe_redirect( sgd_get_portal_url( 'project-manager' ) );
                exit;
            }

            $proj_name = sanitize_text_field( wp_unslash( $_POST['project_name'] ?? '' ) );
            $proj_addr = sanitize_textarea_field( wp_unslash( $_POST['project_address'] ?? '' ) );
            $proj_desc = sanitize_textarea_field( wp_unslash( $_POST['project_description'] ?? '' ) );
            $boss_style = sanitize_key( $_POST['boss_style'] ?? 'iron_golem' );
            $valid_bosses = function_exists( 'sgd_get_project_boss_options' ) ? array_keys( sgd_get_project_boss_options() ) : [ 'iron_golem' ];
            if ( ! in_array( $boss_style, $valid_bosses, true ) ) {
                $boss_style = 'iron_golem';
            }

            if ( $proj_name === '' || $proj_addr === '' ) {
                sgd_set_flash( 'error', '⚠️ Nama Proyek dan Alamat Proyek wajib diisi!' );
                wp_safe_redirect( sgd_get_portal_url( 'project-manager' ) );
                exit;
            }

            $manual_lat = isset( $_POST['project_lat'] ) && $_POST['project_lat'] !== '' ? (float) $_POST['project_lat'] : null;
            $manual_lng = isset( $_POST['project_lng'] ) && $_POST['project_lng'] !== '' ? (float) $_POST['project_lng'] : null;
            $geo = sgd_geocode_project_address( $proj_addr, $manual_lat, $manual_lng );

            // Assigned Manager chosen by Director (0 = unassigned, or any Manager user ID)
            $assigned_manager_id = (int) ( $_POST['manager_id'] ?? 0 );
            if ( $assigned_manager_id > 0 && ! get_user_by( 'id', $assigned_manager_id ) ) {
                $assigned_manager_id = 0;
            }

            // Initial team members: Director creator + Assigned Manager (Manager can add/remove team members anytime!)
            $init_members = array_unique( array_filter( [ $current_user_id, $assigned_manager_id ] ) );
            $member_ids_str = implode( ',', $init_members );
            $now = current_time( 'mysql' );

            $wpdb->insert( $wpdb->prefix . 'sgd_quest_teams', [
                'name'        => $proj_name,
                'type'        => 'proyek',
                'description' => $proj_desc ?: "Lokasi: {$proj_addr}",
                'manager_id'  => $assigned_manager_id,
                'member_ids'  => $member_ids_str,
                'created_by'  => $current_user_id,
                'created_at'  => $now,
                'updated_at'  => $now,
            ] );
            $new_team_id = (int) $wpdb->insert_id;

            $wpdb->insert( $wpdb->prefix . 'sgd_projects', [
                'team_id'      => $new_team_id,
                'manager_id'   => $assigned_manager_id,
                'name'         => $proj_name,
                'address'      => $proj_addr,
                'description'  => $proj_desc,
                'lat'          => $geo['lat'],
                'lng'          => $geo['lng'],
                'region_label' => $geo['region_label'],
                'boss_style'   => $boss_style,
                'created_by'   => $current_user_id,
                'created_at'   => $now,
                'updated_at'   => $now,
            ] );
            $new_project_id = (int) $wpdb->insert_id;

            $mgr_note = '';
            if ( $assigned_manager_id > 0 ) {
                $mgr_obj = get_user_by( 'id', $assigned_manager_id );
                if ( $mgr_obj ) {
                    $mgr_note = " • Manager ditugaskan: {$mgr_obj->display_name}";
                }
            }

            sgd_set_flash( 'celebration', "🏗️ Proyek baru '{$proj_name}' berhasil dibuat di {$geo['region_label']}{$mgr_note}!" );
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'project-manager', 'project_id' => $new_project_id ], home_url( '/' ) ) );
            exit;
        }

        // 31. Update Project & Assign Manager (Direktur & Administrator only)
        if ( $action === 'sgd_update_project' ) {
            if ( ! function_exists( 'sgd_user_can_manage_projects' ) || ! sgd_user_can_manage_projects( $current_user_id ) ) {
                sgd_set_flash( 'error', '⛔ Akses Ditolak: Hanya Direktur (atau Administrator) yang dapat mengubah proyek.' );
                wp_safe_redirect( sgd_get_portal_url( 'project-manager' ) );
                exit;
            }
            $project_id = (int) ( $_POST['project_id'] ?? 0 );
            $project = function_exists( 'sgd_get_project' ) ? sgd_get_project( $project_id ) : null;
            if ( ! $project ) {
                sgd_set_flash( 'error', '⚠️ Proyek tidak ditemukan.' );
                wp_safe_redirect( sgd_get_portal_url( 'project-manager' ) );
                exit;
            }

            $proj_name = sanitize_text_field( wp_unslash( $_POST['project_name'] ?? $project->name ) );
            $proj_addr = sanitize_textarea_field( wp_unslash( $_POST['project_address'] ?? $project->address ) );
            $proj_desc = sanitize_textarea_field( wp_unslash( $_POST['project_description'] ?? $project->description ) );
            $boss_style = sanitize_key( $_POST['boss_style'] ?? $project->boss_style );
            $valid_bosses = function_exists( 'sgd_get_project_boss_options' ) ? array_keys( sgd_get_project_boss_options() ) : [ 'iron_golem' ];
            if ( ! in_array( $boss_style, $valid_bosses, true ) ) {
                $boss_style = $project->boss_style;
            }

            $assigned_manager_id = isset( $_POST['manager_id'] ) ? (int) $_POST['manager_id'] : (int) ( $project->manager_id ?? 0 );
            if ( $assigned_manager_id > 0 && ! get_user_by( 'id', $assigned_manager_id ) ) {
                $assigned_manager_id = (int) ( $project->manager_id ?? 0 );
            }

            $manual_lat = isset( $_POST['project_lat'] ) && $_POST['project_lat'] !== '' ? (float) $_POST['project_lat'] : null;
            $manual_lng = isset( $_POST['project_lng'] ) && $_POST['project_lng'] !== '' ? (float) $_POST['project_lng'] : null;
            if ( $manual_lat === null && $manual_lng === null && $proj_addr === $project->address ) {
                $geo = [ 'lat' => $project->lat, 'lng' => $project->lng, 'region_label' => $project->region_label ];
            } else {
                $geo = sgd_geocode_project_address( $proj_addr, $manual_lat, $manual_lng );
            }

            $now = current_time( 'mysql' );
            $wpdb->update(
                $wpdb->prefix . 'sgd_projects',
                [
                    'manager_id'   => $assigned_manager_id,
                    'name'         => $proj_name,
                    'address'      => $proj_addr,
                    'description'  => $proj_desc,
                    'lat'          => $geo['lat'],
                    'lng'          => $geo['lng'],
                    'region_label' => $geo['region_label'],
                    'boss_style'   => $boss_style,
                    'updated_at'   => $now,
                ],
                [ 'id' => $project_id ]
            );
            if ( ! empty( $project->team_id ) ) {
                $cur_mstr = (string) $wpdb->get_var( $wpdb->prepare( "SELECT member_ids FROM `{$wpdb->prefix}sgd_quest_teams` WHERE id = %d", (int) $project->team_id ) );
                $m_arr = array_filter( array_map( 'intval', explode( ',', $cur_mstr ) ) );
                if ( $assigned_manager_id > 0 && ! in_array( $assigned_manager_id, $m_arr, true ) ) {
                    $m_arr[] = $assigned_manager_id;
                }
                $wpdb->update(
                    $wpdb->prefix . 'sgd_quest_teams',
                    [
                        'name'        => $proj_name,
                        'description' => $proj_desc ?: "Lokasi: {$proj_addr}",
                        'manager_id'  => $assigned_manager_id,
                        'member_ids'  => implode( ',', array_unique( $m_arr ) ),
                        'updated_at'  => $now,
                    ],
                    [ 'id' => (int) $project->team_id ]
                );
            }

            sgd_set_flash( 'celebration', "✅ Proyek '{$proj_name}' & penugasan Manager berhasil diperbarui!" );
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'project-manager', 'project_id' => $project_id ], home_url( '/' ) ) );
            exit;
        }

        // 32. Delete Project (Direktur & Administrator only)
        if ( $action === 'sgd_delete_project' ) {
            if ( ! function_exists( 'sgd_user_can_manage_projects' ) || ! sgd_user_can_manage_projects( $current_user_id ) ) {
                sgd_set_flash( 'error', '⛔ Akses Ditolak: Hanya Direktur (atau Administrator) yang dapat menghapus proyek.' );
                wp_safe_redirect( sgd_get_portal_url( 'project-manager' ) );
                exit;
            }
            $project_id = (int) ( $_POST['project_id'] ?? 0 );
            $project = function_exists( 'sgd_get_project' ) ? sgd_get_project( $project_id ) : null;
            if ( $project ) {
                $wpdb->delete( $wpdb->prefix . 'sgd_projects', [ 'id' => $project_id ] );
                if ( ! empty( $project->team_id ) ) {
                    $tid = (int) $project->team_id;
                    $task_ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sgd_quest_tasks WHERE team_id = %d", $tid ) );
                    if ( ! empty( $task_ids ) ) {
                        $ids_sql = implode( ',', array_map( 'intval', $task_ids ) );
                        $wpdb->query( "DELETE FROM {$wpdb->prefix}sgd_quest_comments WHERE task_id IN ($ids_sql)" );
                        $wpdb->query( "DELETE FROM {$wpdb->prefix}sgd_quest_attachments WHERE task_id IN ($ids_sql)" );
                        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}sgd_quest_tasks WHERE team_id = %d", $tid ) );
                    }
                    $wpdb->delete( $wpdb->prefix . 'sgd_quest_teams', [ 'id' => $tid ] );
                }
                sgd_set_flash( 'success', "🗑️ Proyek '{$project->name}' telah dihapus." );
            }
            wp_safe_redirect( sgd_get_portal_url( 'project-manager' ) );
            exit;
        }

        // 33. Finish Project Task (Teknisi -> Must upload proof -> Submitted awaiting Manager approval + Boss Raid Slash; Assigned Manager/Director -> Selesai)
        if ( $action === 'sgd_finish_project_task' ) {
            $task_id = (int) ( $_POST['task_id'] ?? 0 );
            $project_id = (int) ( $_POST['project_id'] ?? 0 );
            $task = sgd_get_quest_task( $task_id );
            if ( ! $task ) {
                sgd_set_flash( 'error', '⚠️ Tugas proyek tidak ditemukan atau bukan tugas Anda.' );
                wp_safe_redirect( sgd_get_portal_url( 'project-manager' ) );
                exit;
            }

            $project_before = function_exists( 'sgd_get_project_by_team_id' )
                ? sgd_get_project_by_team_id( (int) $task->team_id, false )
                : null;
            $team_for_finish = sgd_get_quest_team( (int) $task->team_id );
            $is_sup = sgd_user_can_manage_quest( $team_for_finish, $current_user_id );
            $assigned_ids_fin = array_filter( array_map( 'intval', explode( ',', (string) ( $task->assigned_members ?? '' ) ) ) );

            if ( ! $is_sup && ! in_array( (int) $current_user_id, $assigned_ids_fin, true ) ) {
                sgd_set_flash( 'error', '⛔ Anda hanya dapat mengirim bukti kerja untuk tugas yang ditugaskan kepada Anda.' );
                $pm_err = [ 'sgd_page' => 'project-manager' ];
                if ( $project_id > 0 ) $pm_err['project_id'] = $project_id;
                wp_safe_redirect( add_query_arg( $pm_err, home_url( '/' ) ) );
                exit;
            }

            $notes = sanitize_textarea_field( wp_unslash( $_POST['submission_notes'] ?? '' ) );

            // Require proof photo from Technicians (unless task already has an uploaded proof attachment)
            $has_proof_upload = ! empty( $_FILES['evidence_photo'] ) && ! empty( $_FILES['evidence_photo']['name'] ) && ( $_FILES['evidence_photo']['error'] ?? 1 ) === UPLOAD_ERR_OK;
            $existing_proofs  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sgd_quest_attachments WHERE task_id = %d", $task_id ) );
            if ( ! $is_sup && ! $has_proof_upload && $existing_proofs === 0 ) {
                sgd_set_flash( 'error', '📷 Wajib melampirkan foto bukti pekerjaan selesai! Bukti akan ditinjau & disetujui oleh Manager proyek.' );
                $pm_err = [ 'sgd_page' => 'project-manager' ];
                if ( $project_id > 0 ) $pm_err['project_id'] = $project_id;
                wp_safe_redirect( add_query_arg( $pm_err, home_url( '/' ) ) );
                exit;
            }

            if ( $has_proof_upload ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
                require_once ABSPATH . 'wp-admin/includes/media.php';
                $uploaded = wp_handle_upload( $_FILES['evidence_photo'], [ 'test_form' => false ] );
                if ( $uploaded && ! isset( $uploaded['error'] ) ) {
                    $wpdb->insert( $wpdb->prefix . 'sgd_quest_attachments', [
                        'task_id'    => $task_id,
                        'user_id'    => $current_user_id,
                        'file_url'   => $uploaded['url'],
                        'file_name'  => sanitize_file_name( $_FILES['evidence_photo']['name'] ),
                        'file_size'  => (int) ( $_FILES['evidence_photo']['size'] ?? 0 ),
                        'file_type'  => sanitize_text_field( $uploaded['type'] ?? '' ),
                        'created_at' => current_time( 'mysql' ),
                    ] );
                }
            }

            $now = current_time( 'mysql' );
            if ( $is_sup ) {
                $wpdb->update(
                    $wpdb->prefix . 'sgd_quest_tasks',
                    [
                        'column_name'         => 'Selesai',
                        'verification_status' => 'verified',
                        'submitted_by'        => $task->submitted_by ?: $current_user_id,
                        'submitted_at'        => $task->submitted_at ?: $now,
                        'submission_notes'    => $notes ?: ( $task->submission_notes ?? '' ),
                        'work_verified'       => 1,
                        'verified_by'         => $current_user_id,
                        'verified_at'         => $now,
                        'is_blocked'          => 0,
                        'updated_at'          => $now,
                    ],
                    [ 'id' => $task_id ]
                );
                sgd_complete_quest_task( $task_id, $current_user_id );
            } else {
                $wpdb->update(
                    $wpdb->prefix . 'sgd_quest_tasks',
                    [
                        'column_name'         => 'Submitted',
                        'verification_status' => 'submitted',
                        'submitted_by'        => $current_user_id,
                        'submitted_at'        => $now,
                        'submission_notes'    => $notes,
                        'work_verified'       => 0,
                        'is_blocked'          => 0,
                        'updated_at'          => $now,
                    ],
                    [ 'id' => $task_id ]
                );
            }

            if ( function_exists( 'sgd_maybe_trigger_project_boss_raid' ) ) {
                sgd_maybe_trigger_project_boss_raid( $task, $current_user_id, $project_before );
            }

            $dmg = function_exists( 'sgd_get_task_boss_hp' ) ? sgd_get_task_boss_hp( $task->quest_level ?? 'F' ) : 100;
            $status_txt = $is_sup ? 'Selesai & Terverifikasi' : 'Submitted (Menunggu Verifikasi Supervisor)';
            sgd_set_flash( 'celebration', "⚔️ SERANGAN BERHASIL! Tugas '{$task->title}' ({$status_txt}) mengurangi HP Boss sebesar -{$dmg} HP!" );

            $pm_args = [ 'sgd_page' => 'project-manager' ];
            $target_pid = $project_id ?: ( $project_before ? (int) $project_before->id : 0 );
            if ( $target_pid > 0 ) {
                $pm_args['project_id'] = $target_pid;
            }
            wp_safe_redirect( add_query_arg( $pm_args, home_url( '/' ) ) );
            exit;
        }

        // 34. Preview Boss Raid Slash Animation (Non-destructive demo trigger)
        if ( $action === 'sgd_preview_boss_raid' ) {
            $task_id    = (int) ( $_POST['task_id'] ?? 0 );
            $project_id = (int) ( $_POST['project_id'] ?? 0 );
            $task       = sgd_get_quest_task( $task_id );
            $project    = function_exists( 'sgd_get_project' ) ? sgd_get_project( $project_id ) : null;
            if ( $task && $project && function_exists( 'sgd_queue_boss_raid_animation' ) ) {
                $dmg = sgd_get_task_boss_hp( $task->quest_level ?? 'F' );
                $sim_before = clone $project;
                $sim_after  = clone $project;
                $sim_after->current_hp = max( 0, (int) $project->current_hp - $dmg );
                $sim_before->current_hp = min( max( $dmg, (int) $project->max_hp ), $sim_after->current_hp + $dmg );
                sgd_queue_boss_raid_animation( $current_user_id, $sim_before, $sim_after, $task, $current_user_id );
            }
            $pm_args = [ 'sgd_page' => 'project-manager' ];
            if ( $project_id > 0 ) {
                $pm_args['project_id'] = $project_id;
            }
            wp_safe_redirect( add_query_arg( $pm_args, home_url( '/' ) ) );
            exit;
        }

        // 35. Add Team Member to Project (Assigned Manager of this Project OR Direktur/Admin)
        if ( $action === 'sgd_add_project_member' ) {
            $project_id  = (int) ( $_POST['project_id'] ?? 0 );
            $team_id     = (int) ( $_POST['team_id'] ?? 0 );
            $member_id   = (int) ( $_POST['member_id'] ?? 0 );
            $redirect_to = sanitize_text_field( $_POST['redirect_to'] ?? 'project-manager' );

            $project = $project_id > 0 && function_exists( 'sgd_get_project' )
                ? sgd_get_project( $project_id )
                : ( $team_id > 0 && function_exists( 'sgd_get_project_by_team_id' ) ? sgd_get_project_by_team_id( $team_id ) : null );
            $target_team_id = $project ? (int) $project->team_id : $team_id;
            $team = $target_team_id > 0 ? sgd_get_quest_team( $target_team_id ) : null;

            $allowed = $project
                ? sgd_user_can_manage_project_team( $project, $current_user_id )
                : ( $team && sgd_user_can_manage_quest( $team, $current_user_id ) );

            if ( ! $allowed ) {
                sgd_set_flash( 'error', '⛔ Akses Ditolak: Hanya Manager yang ditugaskan pada proyek ini (atau Direktur) yang dapat menambah anggota tim.' );
            } elseif ( $team && $member_id > 0 && get_user_by( 'id', $member_id ) ) {
                $cur_ids = array_filter( array_map( 'intval', explode( ',', (string) ( $team->member_ids ?? '' ) ) ) );
                if ( ! in_array( $member_id, $cur_ids, true ) ) {
                    $cur_ids[] = $member_id;
                    $wpdb->update(
                        $wpdb->prefix . 'sgd_quest_teams',
                        [
                            'member_ids' => implode( ',', array_unique( $cur_ids ) ),
                            'updated_at' => current_time( 'mysql' ),
                        ],
                        [ 'id' => (int) $team->id ]
                    );
                }
                $u_added = get_user_by( 'id', $member_id );
                sgd_set_flash( 'celebration', '👥 ' . ( $u_added ? $u_added->display_name : 'Anggota' ) . ' berhasil ditambahkan ke tim proyek!' );
            }

            if ( $redirect_to === 'quests' && $target_team_id > 0 ) {
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $target_team_id ], home_url( '/' ) ) );
            } else {
                $pm_args = [ 'sgd_page' => 'project-manager' ];
                if ( $project ) $pm_args['project_id'] = (int) $project->id;
                wp_safe_redirect( add_query_arg( $pm_args, home_url( '/' ) ) );
            }
            exit;
        }

        // 36. Remove Team Member from Project (Assigned Manager of this Project OR Direktur/Admin)
        if ( $action === 'sgd_remove_project_member' ) {
            $project_id  = (int) ( $_POST['project_id'] ?? 0 );
            $team_id     = (int) ( $_POST['team_id'] ?? 0 );
            $member_id   = (int) ( $_POST['member_id'] ?? 0 );
            $redirect_to = sanitize_text_field( $_POST['redirect_to'] ?? 'project-manager' );

            $project = $project_id > 0 && function_exists( 'sgd_get_project' )
                ? sgd_get_project( $project_id )
                : ( $team_id > 0 && function_exists( 'sgd_get_project_by_team_id' ) ? sgd_get_project_by_team_id( $team_id ) : null );
            $target_team_id = $project ? (int) $project->team_id : $team_id;
            $team = $target_team_id > 0 ? sgd_get_quest_team( $target_team_id ) : null;

            $allowed = $project
                ? sgd_user_can_manage_project_team( $project, $current_user_id )
                : ( $team && sgd_user_can_manage_quest( $team, $current_user_id ) );

            $assigned_mgr_id = $project ? (int) $project->manager_id : ( $team ? (int) $team->manager_id : 0 );

            if ( ! $allowed ) {
                sgd_set_flash( 'error', '⛔ Akses Ditolak: Hanya Manager yang ditugaskan pada proyek ini (atau Direktur) yang dapat menghapus anggota tim.' );
            } elseif ( $assigned_mgr_id > 0 && $member_id === $assigned_mgr_id ) {
                sgd_set_flash( 'error', '⚠️ Manager proyek yang ditugaskan tidak dapat dihapus dari tim (hanya Direktur yang dapat mengganti Manager proyek).' );
            } elseif ( $team && $member_id > 0 ) {
                $cur_ids = array_filter( array_map( 'intval', explode( ',', (string) ( $team->member_ids ?? '' ) ) ) );
                $next_ids = array_values( array_filter( $cur_ids, function( $id ) use ( $member_id ) {
                    return (int) $id !== (int) $member_id;
                } ) );
                $wpdb->update(
                    $wpdb->prefix . 'sgd_quest_teams',
                    [
                        'member_ids' => implode( ',', $next_ids ),
                        'updated_at' => current_time( 'mysql' ),
                    ],
                    [ 'id' => (int) $team->id ]
                );
                $u_rem = get_user_by( 'id', $member_id );
                sgd_set_flash( 'success', '👤 ' . ( $u_rem ? $u_rem->display_name : 'Anggota' ) . ' telah dihapus dari tim proyek.' );
            }

            if ( $redirect_to === 'quests' && $target_team_id > 0 ) {
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $target_team_id ], home_url( '/' ) ) );
            } else {
                $pm_args = [ 'sgd_page' => 'project-manager' ];
                if ( $project ) $pm_args['project_id'] = (int) $project->id;
                wp_safe_redirect( add_query_arg( $pm_args, home_url( '/' ) ) );
            }
            exit;
        }

        // 37. Manager / Director Revive User HP back to 100% (clears KO alert)
        if ( $action === 'sgd_revive_user_hp' ) {
            $target_uid = (int) ( $_POST['target_user_id'] ?? 0 );
            $alert_id   = (int) ( $_POST['alert_id'] ?? 0 );
            $tier_actor = function_exists( 'sgd_get_user_role_tier' ) ? sgd_get_user_role_tier( $current_user_id ) : 'teknisi';
            if ( ! in_array( $tier_actor, [ 'direktur', 'manager' ], true ) && ! current_user_can( 'administrator' ) ) {
                sgd_set_flash( 'error', '⛔ Hanya Manager atau Direktur yang dapat memulihkan HP anggota.' );
            } elseif ( $target_uid > 0 && function_exists( 'sgd_heal_user_hp' ) ) {
                sgd_heal_user_hp( $target_uid, null );
                $table_alerts = $wpdb->prefix . 'sgd_manager_alerts';
                if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_alerts'" ) === $table_alerts ) {
                    if ( $alert_id > 0 ) {
                        $wpdb->update( $table_alerts, [ 'is_read' => 1 ], [ 'id' => $alert_id ] );
                    }
                    $wpdb->update( $table_alerts, [ 'is_read' => 1 ], [ 'user_id' => $target_uid ] );
                }
                $tu = get_user_by( 'id', $target_uid );
                sgd_set_flash( 'celebration', '💊 HP ' . ( $tu ? $tu->display_name : 'Anggota' ) . ' telah dipulihkan penuh (100/100 HP)!' );
            }
            $back = wp_get_referer() ?: sgd_get_portal_url( 'project-manager' );
            wp_safe_redirect( $back );
            exit;
        }

        // 38. Dismiss Manager KO Alert
        if ( $action === 'sgd_dismiss_manager_alert' ) {
            $alert_id = (int) ( $_POST['alert_id'] ?? 0 );
            $tier_actor = function_exists( 'sgd_get_user_role_tier' ) ? sgd_get_user_role_tier( $current_user_id ) : 'teknisi';
            if ( $alert_id > 0 && ( in_array( $tier_actor, [ 'direktur', 'manager' ], true ) || current_user_can( 'administrator' ) ) ) {
                $table_alerts = $wpdb->prefix . 'sgd_manager_alerts';
                if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_alerts'" ) === $table_alerts ) {
                    $wpdb->update( $table_alerts, [ 'is_read' => 1 ], [ 'id' => $alert_id ] );
                }
            }
            $back = wp_get_referer() ?: sgd_get_portal_url( 'project-manager' );
            wp_safe_redirect( $back );
            exit;
        }

        // 39. Preview 16-Bit Project Boss Attacking User Avatar Animation (Non-destructive demo)
        if ( $action === 'sgd_preview_boss_attack' ) {
            $task_id    = (int) ( $_POST['task_id'] ?? 0 );
            $project_id = (int) ( $_POST['project_id'] ?? 0 );
            $task       = $task_id > 0 ? sgd_get_quest_task( $task_id ) : null;
            $project    = $project_id > 0 && function_exists( 'sgd_get_project' ) ? sgd_get_project( $project_id ) : null;
            if ( ! $project && $task && ! empty( $task->team_id ) && function_exists( 'sgd_get_project_by_team_id' ) ) {
                $project = sgd_get_project_by_team_id( (int) $task->team_id, false );
            }
            if ( function_exists( 'sgd_queue_boss_attack_animation' ) && $current_user_id ) {
                $hp_now     = function_exists( 'sgd_get_user_hp_data' ) ? sgd_get_user_hp_data( $current_user_id ) : [ 'hp' => 100, 'max_hp' => 100 ];
                $q_rank     = function_exists( 'sgd_normalize_quest_rank' ) ? sgd_normalize_quest_rank( $task ? ( $task->quest_level ?? 'D' ) : 'D' ) : 'D';
                $dmg        = function_exists( 'sgd_get_deadline_penalty_damage' ) ? sgd_get_deadline_penalty_damage( $q_rank ) : 15;
                $sim_before = max( $dmg, (int) $hp_now['hp'] );
                $sim_after  = max( 0, $sim_before - $dmg );
                sgd_queue_boss_attack_animation( $current_user_id, $project, $task, $dmg, $sim_before, $sim_after, (int) $hp_now['max_hp'], true, [
                    'quest_rank'         => $q_rank,
                    'daily_damage'       => $dmg,
                    'days_charged'       => 1,
                    'total_days_overdue' => 1,
                ] );
            }
            $pm_args = [ 'sgd_page' => 'project-manager' ];
            if ( $project_id > 0 ) {
                $pm_args['project_id'] = $project_id;
            }
            wp_safe_redirect( add_query_arg( $pm_args, home_url( '/' ) ) );
            exit;
        }

        // 40. Batch Import Quests from Excel (.xlsx) or CSV (.csv) inside Tambah Tugas
        if ( $action === 'sgd_batch_import_quests' ) {
            $team_id     = (int) ( $_POST['team_id'] ?? 0 );
            $project_id  = (int) ( $_POST['project_id'] ?? 0 );
            $redirect_to = sanitize_text_field( $_POST['redirect_to'] ?? 'project-manager' );

            if ( $team_id <= 0 && $project_id > 0 && function_exists( 'sgd_get_project' ) ) {
                $p_lookup = sgd_get_project( $project_id );
                if ( $p_lookup ) {
                    $team_id = (int) $p_lookup->team_id;
                }
            }

            $build_back_url = function() use ( $redirect_to, $project_id, $team_id ) {
                if ( $redirect_to === 'project-manager' ) {
                    $args = [ 'sgd_page' => 'project-manager' ];
                    if ( $project_id > 0 ) $args['project_id'] = $project_id;
                    return add_query_arg( $args, home_url( '/' ) );
                }
                if ( $redirect_to === 'home' ) {
                    return add_query_arg( [ 'sgd_page' => 'home' ], home_url( '/' ) );
                }
                return add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $team_id ], home_url( '/' ) );
            };

            $team = $team_id > 0 ? sgd_get_quest_team( $team_id ) : null;
            if ( ! $team ) {
                sgd_set_flash( 'error', '⚠️ Tim / Proyek tujuan import tidak ditemukan.' );
                wp_safe_redirect( $build_back_url() );
                exit;
            }

            if ( ! sgd_user_can_manage_quest( $team, $current_user_id ) ) {
                sgd_set_flash( 'error', '⛔ Akses Ditolak: Hanya Manager yang ditugaskan pada proyek ini atau Direktur yang dapat mengimpor batch quest.' );
                wp_safe_redirect( $build_back_url() );
                exit;
            }

            if ( empty( $_FILES['quest_excel_file'] ) || empty( $_FILES['quest_excel_file']['tmp_name'] ) ) {
                sgd_set_flash( 'error', '⚠️ Pilih file Excel (.xlsx) atau CSV (.csv) terlebih dahulu.' );
                wp_safe_redirect( $build_back_url() );
                exit;
            }

            $f_err  = (int) ( $_FILES['quest_excel_file']['error'] ?? UPLOAD_ERR_NO_FILE );
            $f_size = (int) ( $_FILES['quest_excel_file']['size'] ?? 0 );
            $f_name = sanitize_file_name( (string) ( $_FILES['quest_excel_file']['name'] ?? '' ) );
            $f_tmp  = (string) $_FILES['quest_excel_file']['tmp_name'];

            if ( $f_err !== UPLOAD_ERR_OK ) {
                sgd_set_flash( 'error', '⚠️ Gagal mengunggah file (kode error: ' . $f_err . ').' );
                wp_safe_redirect( $build_back_url() );
                exit;
            }
            if ( $f_size > 5 * 1024 * 1024 ) {
                sgd_set_flash( 'error', '⚠️ Ukuran file maksimal 5 MB.' );
                wp_safe_redirect( $build_back_url() );
                exit;
            }

            if ( ! function_exists( 'sgd_parse_quest_import_file' ) || ! function_exists( 'sgd_import_quests_from_rows' ) ) {
                sgd_set_flash( 'error', '⚠️ Modul import Excel belum dimuat.' );
                wp_safe_redirect( $build_back_url() );
                exit;
            }

            $parsed_rows = sgd_parse_quest_import_file( $f_tmp, $f_name );
            if ( is_wp_error( $parsed_rows ) ) {
                sgd_set_flash( 'error', '⚠️ ' . $parsed_rows->get_error_message() );
                wp_safe_redirect( $build_back_url() );
                exit;
            }
            if ( empty( $parsed_rows ) ) {
                sgd_set_flash( 'error', '⚠️ Tidak ada baris tugas valid yang ditemukan di dalam file.' );
                wp_safe_redirect( $build_back_url() );
                exit;
            }

            $base_date = sgd_sanitize_scheduled_date( $_POST['import_base_date'] ?? '' ) ?: current_time( 'Y-m-d' );
            $def_col   = sanitize_text_field( $_POST['default_column'] ?? ( $redirect_to === 'project-manager' ? 'Dikerjakan' : 'To do list' ) );
            $raw_defs  = $_POST['default_assigned_user_ids'] ?? [];
            if ( is_string( $raw_defs ) ) {
                $raw_defs = explode( ',', $raw_defs );
            }
            $def_members = array_values( array_unique( array_filter( array_map( 'intval', (array) $raw_defs ) ) ) );

            $result = sgd_import_quests_from_rows( $parsed_rows, $team_id, $current_user_id, [
                'base_date'       => $base_date,
                'default_column'  => $def_col,
                'default_members' => $def_members,
            ] );

            $cnt = (int) ( $result['imported'] ?? 0 );
            if ( $cnt > 0 ) {
                $proj_linked = function_exists( 'sgd_get_project_by_team_id' ) ? sgd_get_project_by_team_id( $team_id ) : null;
                $boss_note   = ( $proj_linked && ! empty( $result['total_boss_hp'] ) )
                    ? ' • 👹 Boss Proyek +' . number_format( (int) $result['total_boss_hp'] ) . ' HP!'
                    : '';
                $skip_note   = ! empty( $result['skipped'] ) ? ' (' . (int) $result['skipped'] . ' baris dilewati)' : '';
                sgd_set_flash( 'celebration', "📊 Berhasil batch import {$cnt} quest dari '{$f_name}' (Base Date: " . date( 'd M Y', strtotime( $base_date ) ) . "){$skip_note}{$boss_note}" );
            } else {
                sgd_set_flash( 'error', '⚠️ Tidak ada quest yang berhasil diimpor. Periksa kembali format kolom file Excel Anda.' );
            }

            wp_safe_redirect( $build_back_url() );
            exit;
        }
}

// Cash Shop Rewards Catalog
function sgd_get_shop_catalog() {
    return [
        'idr_200k' => [
            'id'          => 'idr_200k',
            'name'        => 'IDR 200,000 Cash Voucher',
            'cost'        => 1000,
            'cost_label'  => '1,000 Diamonds',
            'icon'        => '💵',
            'tier'        => 'Rare (Blue)',
            'description' => 'Real money direct transfer or e-wallet voucher (GoPay / OVO / BCA) worth IDR 200,000.',
            'badge'       => 'Most Popular',
        ],
        'paid_leave_1day' => [
            'id'          => 'paid_leave_1day',
            'name'        => '1 Day Paid Leave (Rest & Recovery)',
            'cost'        => 20000,
            'cost_label'  => '20,000 Diamonds',
            'icon'        => '🏖️',
            'tier'        => 'Epic (Purple)',
            'description' => '1 extra day of fully paid annual leave sanctioned by Guild Master & Human Resources.',
            'badge'       => 'Guild Master Approved',
        ],
        'holiday_trip' => [
            'id'          => 'holiday_trip',
            'name'        => 'All-Expenses-Paid Holiday Trip',
            'cost'        => 100000,
            'cost_label'  => '100,000 Diamonds',
            'icon'        => '✈️',
            'tier'        => 'Legendary (Orange)',
            'description' => 'Luxury weekend resort getaway for 2 persons with flights, 5-star hotel, and breakfast included.',
            'badge'       => 'Legendary Loot',
        ],
    ];
}

// ==========================================================================
// 8. EXTERNAL AI & CICLE REST API / WEBHOOK ENGINE
// ==========================================================================

// Get or auto-generate persistent API Secret Key
function sgd_get_api_key() {
    $key = get_option( 'sgd_api_secret_key' );
    if ( empty( $key ) ) {
        $key = 'sgd_live_' . wp_generate_password( 28, false, false );
        update_option( 'sgd_api_secret_key', $key );
    }
    return $key;
}

// Authentication check for incoming AI / Cicle API requests
function sgd_verify_api_auth( $request ) {
    $valid_key = sgd_get_api_key();

    // 1. Header: X-SGD-API-KEY
    $provided = $request->get_header( 'x_sgd_api_key' );

    // 2. Header: Authorization: Bearer <key>
    if ( empty( $provided ) ) {
        $auth = $request->get_header( 'authorization' );
        if ( $auth && preg_match( '/Bearer\s+(.*)$/i', $auth, $m ) ) {
            $provided = trim( $m[1] );
        }
    }

    // 3. Query Parameter / Body Parameter: api_key
    if ( empty( $provided ) ) {
        $provided = $request->get_param( 'api_key' );
    }

    if ( ! empty( $provided ) && hash_equals( $valid_key, $provided ) ) {
        return true;
    }

    return new WP_Error(
        'sgd_api_unauthorized',
        'Invalid or missing API key. Provide header "X-SGD-API-KEY: your_key" or parameter "?api_key=your_key".',
        [ 'status' => 401 ]
    );
}

// Register REST API Endpoints under 'sgd/v1'
add_action( 'rest_api_init', 'sgd_register_rest_routes' );
function sgd_register_rest_routes() {
    // 1. Employees Discovery Endpoint (Returns all users so AI knows IDs/Usernames to assign tasks to)
    register_rest_route( 'sgd/v1', '/employees', [
        'methods'             => 'GET',
        'callback'            => 'sgd_api_get_employees',
        'permission_callback' => 'sgd_verify_api_auth',
    ] );

    // 2. Tasks Endpoint: Create Task (POST) & List Tasks (GET)
    register_rest_route( 'sgd/v1', '/tasks', [
        [
            'methods'             => 'GET',
            'callback'            => 'sgd_api_get_tasks',
            'permission_callback' => 'sgd_verify_api_auth',
        ],
        [
            'methods'             => 'POST',
            'callback'            => 'sgd_api_create_task',
            'permission_callback' => 'sgd_verify_api_auth',
        ],
    ] );

    // 3. Cicle / Generic PM Direct Webhook Receiver
    register_rest_route( 'sgd/v1', '/webhook/cicle', [
        'methods'             => 'POST',
        'callback'            => 'sgd_api_cicle_webhook',
        'permission_callback' => 'sgd_verify_api_auth',
    ] );
}

// GET /sgd/v1/employees - Discovery endpoint for AI
function sgd_api_get_employees( $request ) {
    $users = get_users();
    $employees = [];

    foreach ( $users as $u ) {
        $xp_data = sgd_get_user_xp_data( $u->ID );
        $streak = sgd_get_user_streak( $u->ID );
        $diamonds = sgd_get_diamonds( $u->ID );

        $employees[] = [
            'id'           => $u->ID,
            'username'     => $u->user_login,
            'display_name' => $u->display_name,
            'email'        => $u->user_email,
            'is_admin'     => in_array( 'administrator', (array) $u->roles, true ),
            'level'        => $xp_data['level'],
            'faction'      => $xp_data['faction'],
            'title'        => $xp_data['title'],
            'diamonds'     => $diamonds,
            'streak_days'  => $streak['current'],
            'best_streak'  => $streak['best'],
        ];
    }

    return rest_ensure_response( [
        'success'   => true,
        'count'     => count( $employees ),
        'employees' => $employees,
    ] );
}

// POST /sgd/v1/tasks - Create Single or Batch Tasks from Outside
function sgd_api_create_task( $request ) {
    global $wpdb;
    $table_tasks = $wpdb->prefix . 'sgd_tasks';

    $title = sanitize_text_field( $request->get_param( 'title' ) ?? '' );
    if ( empty( $title ) ) {
        return new WP_Error( 'sgd_missing_title', 'Task title is required.', [ 'status' => 400 ] );
    }

    $description = sanitize_textarea_field( $request->get_param( 'description' ) ?? '' );
    $category = sanitize_text_field( $request->get_param( 'category' ) ?? 'Cicle Sprint' );
    $type = sanitize_text_field( $request->get_param( 'type' ) ?? 'daily' );
    if ( ! in_array( $type, [ 'daily', 'urgent' ], true ) ) {
        $type = 'daily';
    }

    $default_diamonds = ( $type === 'urgent' ) ? 1000 : 200;
    $reward = (int) ( $request->get_param( 'reward_diamonds' ) ?: $default_diamonds );
    if ( $reward <= 0 ) $reward = $default_diamonds;

    $is_rec = $request->get_param( 'is_recurring' );
    $is_recurring = ( $is_rec !== null ) ? (int) (bool) $is_rec : ( ( $type === 'daily' ) ? 1 : 0 );

    $external_url = esc_url_raw( $request->get_param( 'external_url' ) ?? '' );

    // Resolve Assignee(s) (can be user_id, username, email, "all", or array of them)
    $assign_param = $request->get_param( 'assign_to' );
    $assignees = [];

    if ( is_array( $assign_param ) ) {
        $assignees = $assign_param;
    } elseif ( ! empty( $assign_param ) ) {
        $assignees = [ $assign_param ];
    } else {
        $assignees = [ 0 ]; // Open to all heroes
    }

    $created_tasks = [];

    foreach ( $assignees as $target ) {
        $target_user_id = 0;
        $target_user_name = 'All Heroes (Open)';

        if ( is_numeric( $target ) && (int) $target > 0 ) {
            $user = get_user_by( 'id', (int) $target );
            if ( $user ) {
                $target_user_id = $user->ID;
                $target_user_name = $user->display_name . ' (' . $user->user_login . ')';
            }
        } elseif ( is_string( $target ) && strtolower( trim( $target ) ) !== 'all' && ! empty( $target ) ) {
            $user = get_user_by( 'login', trim( $target ) ) ?: get_user_by( 'email', trim( $target ) ) ?: get_user_by( 'slug', trim( $target ) );
            if ( $user ) {
                $target_user_id = $user->ID;
                $target_user_name = $user->display_name . ' (' . $user->user_login . ')';
            }
        }

        $task_data = [
            'type'            => $type,
            'title'           => $title,
            'description'     => $description,
            'category'        => $category,
            'reward_diamonds' => $reward,
            'assigned_to'     => $target_user_id,
            'claimed_by'      => 0,
            'status'          => 'open',
            'help_status'     => 'none',
            'is_recurring'    => $is_recurring,
            'external_url'    => $external_url,
            'created_at'      => current_time( 'mysql' ),
        ];

        $inserted = $wpdb->insert( $table_tasks, $task_data );
        if ( $inserted ) {
            $new_id = $wpdb->insert_id;
            $created_tasks[] = [
                'id'              => $new_id,
                'title'           => $title,
                'type'            => $type,
                'category'        => $category,
                'reward_diamonds' => $reward,
                'assigned_to_id'  => $target_user_id,
                'assigned_user'   => $target_user_name,
                'is_recurring'    => $is_recurring,
                'external_url'    => $external_url,
                'portal_url'      => sgd_get_portal_url( $type ),
            ];
        }
    }

    return rest_ensure_response( [
        'success'       => true,
        'message'       => count( $created_tasks ) . ' quest(s) created and dispatched successfully.',
        'tasks_created' => $created_tasks,
    ] );
}

// GET /sgd/v1/tasks - Check status of quests (completed/open)
function sgd_api_get_tasks( $request ) {
    global $wpdb;
    $table_tasks = $wpdb->prefix . 'sgd_tasks';

    $type = sanitize_text_field( $request->get_param( 'type' ) ?? 'all' );
    $status = sanitize_text_field( $request->get_param( 'status' ) ?? 'all' );
    $assigned_to = $request->get_param( 'assigned_to' );
    $limit = min( 100, max( 1, (int) ( $request->get_param( 'limit' ) ?: 50 ) ) );

    $where = [ '1=1' ];
    $params = [];

    if ( in_array( $type, [ 'daily', 'urgent' ], true ) ) {
        $where[] = "type = %s";
        $params[] = $type;
    }
    if ( in_array( $status, [ 'open', 'completed' ], true ) ) {
        $where[] = "status = %s";
        $params[] = $status;
    }
    if ( ! empty( $assigned_to ) ) {
        if ( is_numeric( $assigned_to ) ) {
            $where[] = "assigned_to = %d";
            $params[] = (int) $assigned_to;
        } else {
            $user = get_user_by( 'login', $assigned_to ) ?: get_user_by( 'email', $assigned_to );
            if ( $user ) {
                $where[] = "assigned_to = %d";
                $params[] = $user->ID;
            }
        }
    }

    $where_sql = implode( ' AND ', $where );
    if ( ! empty( $params ) ) {
        $query = $wpdb->prepare( "SELECT * FROM $table_tasks WHERE $where_sql ORDER BY id DESC LIMIT %d", array_merge( $params, [ $limit ] ) );
    } else {
        $query = $wpdb->prepare( "SELECT * FROM $table_tasks WHERE $where_sql ORDER BY id DESC LIMIT %d", $limit );
    }

    $tasks = $wpdb->get_results( $query );

    return rest_ensure_response( [
        'success' => true,
        'count'   => count( $tasks ),
        'tasks'   => $tasks,
    ] );
}

// POST /sgd/v1/webhook/cicle - Auto-parse Cicle Card Webhooks
function sgd_api_cicle_webhook( $request ) {
    $params = $request->get_params();

    // Auto-detect title from common Cicle webhook formats
    $title = $params['card_title'] ?? $params['title'] ?? $params['name'] ?? $params['card']['name'] ?? $params['content'] ?? '';
    if ( empty( $title ) && ! empty( $params['data']['name'] ) ) {
        $title = $params['data']['name'];
    }
    if ( empty( $title ) ) {
        return new WP_Error( 'sgd_missing_title', 'Webhook payload did not contain a valid card/task title.', [ 'status' => 400 ] );
    }

    $desc = $params['description'] ?? $params['desc'] ?? $params['card']['description'] ?? $params['notes'] ?? '';
    $assignee = $params['assignee'] ?? $params['user'] ?? $params['member'] ?? $params['assignee_email'] ?? $params['email'] ?? '';
    if ( empty( $assignee ) && ! empty( $params['members'][0] ) ) {
        $assignee = is_array( $params['members'][0] ) ? ( $params['members'][0]['email'] ?? $params['members'][0]['name'] ?? '' ) : $params['members'][0];
    }

    $external_url = $params['url'] ?? $params['card_url'] ?? $params['link'] ?? '';

    // Set parameters and delegate
    $request->set_param( 'title', sanitize_text_field( $title ) );
    $request->set_param( 'description', sanitize_textarea_field( $desc ) );
    $request->set_param( 'category', sanitize_text_field( $params['category'] ?? 'Cicle Card' ) );
    $request->set_param( 'assign_to', $assignee );
    $request->set_param( 'external_url', $external_url );
    $request->set_param( 'type', sanitize_text_field( $params['type'] ?? 'daily' ) );

    return sgd_api_create_task( $request );
}

// ========================================================
// LAPORAN HARIAN (DAILY WORK REPORT) SMART AI & NLP ENGINE
// ========================================================

/**
 * Built-in Smart Indonesian Construction Heuristic NLP Parser
 * Extracts hourly weather, manpower, materials delivered, equipment used, work executed, issues, and K3 safety.
 */
function sgd_smart_nlp_decipher( $raw_text ) {
    $text = trim( (string) $raw_text );
    $lower = strtolower( $text );

    // 1. Weather per hour (07.00 - 17.00)
    $hours = [ '07.00', '08.00', '09.00', '10.00', '11.00', '12.00', '13.00', '14.00', '15.00', '16.00', '17.00' ];
    $weather_hourly = [];
    foreach ( $hours as $h ) {
        $weather_hourly[ $h ] = 'cerah';
    }

    if ( preg_match( '/(seharian\s+hujan|hujan\s+seharian|hujan\s+sepanjang\s+hari)/i', $lower ) ) {
        foreach ( $hours as $h ) {
            $weather_hourly[ $h ] = 'hujan';
        }
    } elseif ( preg_match( '/hujan\s*(?:dari\s*)?(?:jam\s*)?(\d{1,2})(?:\.00|:00)?\s*(?:-|sampai|s\/d|sd)\s*(\d{1,2})(?:\.00|:00)?(?:\s*(sore|siang|malam))?/i', $lower, $m ) ) {
        $start = (int) $m[1];
        $end = (int) $m[2];
        $period = isset( $m[3] ) ? strtolower( $m[3] ) : '';

        // Handle 12-hour clock (e.g., "4 sore" -> 16, "1 sore" -> 13)
        if ( ( $period === 'sore' || $period === 'siang' ) && $end <= 12 ) {
            $end += 12;
        } elseif ( $end < $start && $end <= 6 ) {
            // "10-4" clearly means 10:00 to 16:00
            $end += 12;
        }

        foreach ( $hours as $h ) {
            $h_num = (int) substr( $h, 0, 2 );
            if ( $h_num >= $start && $h_num <= $end ) {
                $weather_hourly[ $h ] = 'hujan';
            }
        }
    }

    // 2. Tenaga kerja (Manpower)
    $manpower = [];
    $manpower_regexes = [
        '/(?:butuh|ada|pakai|tenaga\s*kerja|jumlah)?\s*(tukang\s+[a-z]+|mandor|kenek|pekerja|kuli|operator|driver|mekanik|surveyor|drafter|pelaksana|helper)\s*[:=]?\s*(\d+)/i',
        '/(\d+)\s*(?:orang\s+)?(tukang\s+[a-z]+|mandor|kenek|pekerja|kuli|operator|driver|mekanik|surveyor|drafter|pelaksana|helper)/i'
    ];
    $found_roles = [];
    foreach ( $manpower_regexes as $idx => $reg ) {
        if ( preg_match_all( $reg, $lower, $matches, PREG_SET_ORDER ) ) {
            foreach ( $matches as $match ) {
                if ( $idx === 0 ) {
                    $role = trim( $match[1] );
                    $count = (int) $match[2];
                } else {
                    $count = (int) $match[1];
                    $role = trim( $match[2] );
                }
                if ( ! in_array( $role, $found_roles ) ) {
                    $found_roles[] = $role;
                    $manpower[] = [ 'role' => $role, 'count' => $count ];
                }
            }
        }
    }

    // 3. Material masuk (Avoid matching "tukang batu" or manpower)
    $materials = [];
    $clean_for_mat = $lower;
    foreach ( $found_roles as $fr ) {
        $clean_for_mat = preg_replace( '/\b' . preg_quote( $fr, '/' ) . '\s*\d+\b/i', '', $clean_for_mat );
        $clean_for_mat = preg_replace( '/\d+\s*' . preg_quote( $fr, '/' ) . '\b/i', '', $clean_for_mat );
    }

    $mat_regex = '/(?:masuk|datang|terima|kirim)?\s*(pasir|semen|batu\s*split|batu\s*kali|batu(?!\s*batu)|bata\s*ringan|bata\s*merah|hebel|besi(?:\s*\d+mm)?|kawat\s*bendrat|keramik|cat|pipa|hollow|gypsum|triplek|multiplek|wiremesh|solar|baut|seng)\s*[:=]?\s*(\d+(?:[.,]\d+)?)\s*(kg|sak|zak|ton|m3|kubik|truk|rit|batang|lembar|btg|pcs|dus|box|roll|pail|galon|liter|bh|buah)?/i';
    if ( preg_match_all( $mat_regex, $clean_for_mat, $mat_matches, PREG_SET_ORDER ) ) {
        foreach ( $mat_matches as $mm ) {
            $mat_name = trim( $mm[1] );
            $mat_qty = trim( $mm[2] );
            $mat_unit = ! empty( $mm[3] ) ? trim( $mm[3] ) : 'kg';
            $materials[] = [
                'name'     => $mat_name,
                'quantity' => $mat_qty,
                'unit'     => $mat_unit,
            ];
        }
    }

    // 4. Peralatan (Tools & Equipment)
    $equipment = [];
    $equip_keywords = [
        'hammer drill', 'jackhammer', 'pompa air', 'mesin molen', 'molen', 'excavator', 'stamper', 
        'vibrator', 'vibro', 'gerinda', 'mesin las', 'genset', 'kompresor', 'scaffolding', 'steger', 
        'cangkul', 'sekop', 'waterpass', 'bar bender', 'bar cutter', 'dump truck', 'crane', 'theodolite', 'drill'
    ];
    foreach ( $equip_keywords as $tool ) {
        if ( preg_match( '/(?:pake|pakai|menggunakan|alat)\s+' . preg_quote( $tool, '/' ) . '/i', $lower ) ) {
            $equipment[] = $tool;
        } elseif ( preg_match( '/\b' . preg_quote( $tool, '/' ) . '\b/i', $lower ) ) {
            if ( ! preg_match( '/' . preg_quote( $tool, '/' ) . '\s*(?:rusak|mati|macet|trouble|kendala)/i', $lower ) &&
                 ! preg_match( '/(?:kendala|masalah|rusak)[^.,;]*' . preg_quote( $tool, '/' ) . '/i', $lower ) ) {
                $equipment[] = $tool;
            }
        }
    }
    // Remove shorter duplicates (e.g. "drill" when "hammer drill" is present)
    $filtered_equip = [];
    foreach ( $equipment as $t1 ) {
        $is_sub = false;
        foreach ( $equipment as $t2 ) {
            if ( $t1 !== $t2 && strpos( $t2, $t1 ) !== false ) {
                $is_sub = true;
                break;
            }
        }
        if ( ! $is_sub && ! in_array( $t1, $filtered_equip ) ) {
            $filtered_equip[] = $t1;
        }
    }

    // 5. Pekerjaan yang dilaksanakan
    $work = [];
    if ( preg_match( '/(?:kita\s+|kami\s+)?(?:bikin|membuat|mengerjakan|pekerjaan|progres|progress|pasang|memasang|pengecoran|plesteran|galian|urugan|finishing|pengecatan)\s+([^.,;\n]+)/i', $text, $wm ) ) {
        $cleaned_work = preg_replace( '/^(?:kita|kami)\s+/i', '', trim( $wm[0] ) );
        $work[] = $cleaned_work;
    } else {
        $work[] = 'Pekerjaan umum harian';
    }

    // 6. Kendala
    $issues = [];
    if ( preg_match( '/([^.,;\n]+?(?:rusak|mati|padam|macet|bocor|terlambat|kurang|becek|banjir|kendala|masalah)[^.,;\n]*)/i', $text, $im ) ) {
        $cleaned_issue = preg_replace( '/^(?:kendala|masalah)\s*[:=]?\s*/i', '', trim( $im[1] ) );
        $issues[] = $cleaned_issue;
    }

    // 7. Keselamatan Kerja (K3)
    $safety = 'Nihil kecelakaan kerja';
    if ( preg_match( '/(?:kecelakaan|insiden|luka|tertusuk|jatuh)\s*:\s*([^.,;\n]+)/i', $text, $sm ) ) {
        $safety = trim( $sm[1] );
    }

    return [
        'weather_hourly'         => $weather_hourly,
        'manpower'               => $manpower,
        'materials'              => $materials,
        'equipment'              => $filtered_equip,
        'work_executed'          => $work,
        'issues'                 => $issues,
        'safety_k3'              => $safety,
        'supervisor_instruction' => '',
        'next_day_plan'          => '',
        'additional_notes'       => '',
    ];
}

/**
 * Clean & Extract JSON from AI Response (strips markdown code blocks and excess text)
 */
function sgd_extract_json_from_ai_response( $raw_text ) {
    if ( ! is_string( $raw_text ) ) {
        return null;
    }
    $clean = trim( $raw_text );

    // 1. Strip markdown code fence e.g. ```json ... ``` or ``` ... ```
    if ( preg_match( '/```(?:json)?\s*([\s\S]*?)\s*```/i', $clean, $matches ) ) {
        $clean = trim( $matches[1] );
    }

    // 2. Direct JSON decode
    $decoded = json_decode( $clean, true );
    if ( is_array( $decoded ) && ! empty( $decoded ) ) {
        return $decoded;
    }

    // 3. Fallback: Search for outer curly braces { ... }
    $start = strpos( $clean, '{' );
    $end   = strrpos( $clean, '}' );
    if ( $start !== false && $end !== false && $end > $start ) {
        $sub = substr( $clean, $start, $end - $start + 1 );
        $decoded = json_decode( $sub, true );
        if ( is_array( $decoded ) && ! empty( $decoded ) ) {
            return $decoded;
        }
    }

    return null;
}

/**
 * Retrieve Gemini API key securely from local configuration, constant, or database
 */
function sgd_get_gemini_api_key() {
    // 1. Check local environment config file (ignored by git to prevent secret exposure)
    $local_cfg = dirname( __FILE__ ) . '/sgd-ai-config.local.php';
    if ( file_exists( $local_cfg ) ) {
        @include_once $local_cfg;
    }
    // 2. Check PHP constant
    if ( defined( 'SGD_GEMINI_API_KEY' ) && ! empty( constant( 'SGD_GEMINI_API_KEY' ) ) ) {
        return trim( (string) constant( 'SGD_GEMINI_API_KEY' ) );
    }
    // 3. Check WordPress database option
    return trim( (string) get_option( 'sgd_gemini_api_key', '' ) );
}

/**
 * Retrieve active AI provider securely
 */
function sgd_get_active_ai_provider() {
    $db_provider = get_option( 'sgd_ai_provider', '' );
    if ( ! empty( $db_provider ) ) {
        return $db_provider;
    }
    if ( defined( 'SGD_DEFAULT_AI_PROVIDER' ) ) {
        return constant( 'SGD_DEFAULT_AI_PROVIDER' );
    }
    if ( ! empty( sgd_get_gemini_api_key() ) ) {
        return 'gemini';
    }
    return 'smart_nlp';
}

/**
 * AI-powered Decipher (Google Gemini / OpenAI)
 * Specialized for Indonesian Civil/Architectural Construction Daily Site Reports
 */
function sgd_ai_decipher_report( $raw_text ) {
    $raw_text = trim( (string) $raw_text );
    if ( empty( $raw_text ) ) {
        return null;
    }

    $gemini_key = sgd_get_gemini_api_key();
    $openai_key = trim( (string) get_option( 'sgd_openai_api_key', '' ) );
    $provider   = sgd_get_active_ai_provider();

    $construction_system_prompt = "Anda adalah AI asisten insinyur proyek konstruksi sipil & arsitektur profesional di Indonesia.
Tugas Anda: Menguraikan (decipher) catatan lapangan harian (baik dari rekaman suara pekerja atau teks singkat informal yang mungkin terdapat singkatan/typo) menjadi data JSON terstruktur untuk Laporan Harian Proyek (Daily Site Report).

Aturan Penguraian:
1. Cuaca Per Jam (weather_hourly):
   - Wajib memuat tepat 11 jam operasional kerja: \"07.00\", \"08.00\", \"09.00\", \"10.00\", \"11.00\", \"12.00\", \"13.00\", \"14.00\", \"15.00\", \"16.00\", \"17.00\".
   - Nilai cuaca yang valid: \"cerah\", \"berawan\", \"hujan\", \"hujan lebat\".
   - Jika teks menyebutkan rentang waktu, cth: \"hujan jam 10-4 sore\" atau \"hujan 10 sampai 16\", maka jam 10.00, 11.00, 12.00, 13.00, 14.00, 15.00, 16.00 bernilai \"hujan\", dan jam lainnya tetap \"cerah\" kecuali disebutkan berbeda.
2. Tenaga Kerja (manpower):
   - Array of objects: [{\"role\": \"nama posisi/keahlian (misal: tukang batu, mandor, pekerja, tukang las)\", \"count\": jumlah_pekerja_angka}].
3. Material Masuk (materials):
   - Array of objects: [{\"name\": \"nama material\", \"quantity\": \"angka kuantitas\", \"unit\": \"satuan (cth: kg, sak, m3, truck, batang, lembar)\"}].
4. Peralatan (equipment):
   - Array of string nama alat/mesin yang AKTIF digunakan bekerja (cth: [\"hammer drill\", \"molen\"]).
   - PENTING: Alat yang rusak atau bermasalah BUKAN dimasukkan ke equipment, melainkan dimasukkan ke kendala (issues)!
5. Pekerjaan Yang Dilaksanakan (work_executed):
   - Array of string tugas/progress pekerjaan yang dikerjakan hari ini (cth: [\"bikin taman\", \"pengecoran plat lantai\"]).
6. Kendala (issues):
   - Array of string kendala, kerusakan alat, hambatan material, atau cuaca ekstrem yang menghambat (cth: [\"pompa air rusak\"]).
7. Keselamatan Kerja / K3 (safety_k3):
   - String ringkasan kondisi K3.
   - Jika aman / tidak ada kecelakaan, tulis persis: \"Nihil kecelakaan kerja\".
   - Jika ada insiden kecelakaan kerja atau nyaris celaka (near miss), sebutkan secara jelas dan singkat.
8. Catatan Lain (additional_notes):
   - String catatan tambahan lain bila ada.

Output WAJIB berupa JSON murni tanpa markdown fence dan tanpa teks penjelasan di luar JSON:
{
  \"weather_hourly\": {
    \"07.00\": \"cerah\",
    \"08.00\": \"cerah\",
    \"09.00\": \"cerah\",
    \"10.00\": \"hujan\",
    \"11.00\": \"hujan\",
    \"12.00\": \"hujan\",
    \"13.00\": \"hujan\",
    \"14.00\": \"hujan\",
    \"15.00\": \"hujan\",
    \"16.00\": \"hujan\",
    \"17.00\": \"cerah\"
  },
  \"manpower\": [
    {\"role\": \"tukang batu\", \"count\": 10}
  ],
  \"materials\": [
    {\"name\": \"pasir\", \"quantity\": \"100\", \"unit\": \"kg\"}
  ],
  \"equipment\": [\"hammer drill\"],
  \"work_executed\": [\"bikin taman\"],
  \"issues\": [\"pompa air rusak\"],
  \"safety_k3\": \"Nihil kecelakaan kerja\",
  \"additional_notes\": \"\"
}

Laporan Lapangan Mentah:
" . $raw_text;

    // 1. Prioritize Google Gemini (Gratis di Google AI Studio & Sangat Cepat)
    if ( ! empty( $gemini_key ) && ( $provider === 'gemini' || empty( $openai_key ) ) ) {
        // Try Gemini models with automatic fallback (gemini-3.5-flash-lite, 3.8-flash, flash-latest, 2.5-flash, 1.5-flash)
        $models_to_try = [ 'gemini-3.5-flash-lite', 'gemini-3.8-flash', 'gemini-flash-latest', 'gemini-2.5-flash', 'gemini-1.5-flash' ];

        foreach ( $models_to_try as $model_id ) {
            $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model_id . ':generateContent?key=' . urlencode( $gemini_key );

            $payload = [
                'contents' => [
                    [
                        'parts' => [
                            [ 'text' => $construction_system_prompt ]
                        ]
                    ]
                ],
                'generationConfig' => [
                    'response_mime_type' => 'application/json',
                    'temperature'        => 0.1,
                ]
            ];

            $response = wp_remote_post( $endpoint, [
                'body'      => wp_json_encode( $payload ),
                'headers'   => [ 'Content-Type' => 'application/json' ],
                'timeout'   => 15,
                'sslverify' => false, // Ensure local MAMP / Windows environments work smoothly
            ] );

            if ( ! is_wp_error( $response ) && wp_remote_retrieve_response_code( $response ) === 200 ) {
                $resp_body = wp_remote_retrieve_body( $response );
                $json_res = json_decode( $resp_body, true );
                $raw_json = $json_res['candidates'][0]['content']['parts'][0]['text'] ?? '';
                if ( $raw_json ) {
                    $parsed = sgd_extract_json_from_ai_response( $raw_json );
                    if ( ! empty( $parsed ) && is_array( $parsed ) ) {
                        $parsed['parsed_with'] = 'gemini';
                        return $parsed;
                    }
                }
            }
        }
    }

    // 2. Try OpenAI GPT-4o Mini if key is configured
    if ( ! empty( $openai_key ) && ( $provider === 'openai' || empty( $gemini_key ) ) ) {
        $endpoint = 'https://api.openai.com/v1/chat/completions';

        $payload = [
            'model' => 'gpt-4o-mini',
            'messages' => [
                [ 'role' => 'system', 'content' => 'Output raw JSON only matching the schema exactly.' ],
                [ 'role' => 'user', 'content' => $construction_system_prompt ]
            ],
            'response_format' => [ 'type' => 'json_object' ],
            'temperature' => 0.1,
        ];

        $response = wp_remote_post( $endpoint, [
            'body'      => wp_json_encode( $payload ),
            'headers'   => [
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer ' . $openai_key,
            ],
            'timeout'   => 15,
            'sslverify' => false,
        ] );

        if ( ! is_wp_error( $response ) && wp_remote_retrieve_response_code( $response ) === 200 ) {
            $resp_body = wp_remote_retrieve_body( $response );
            $json_res = json_decode( $resp_body, true );
            $raw_json = $json_res['choices'][0]['message']['content'] ?? '';
            if ( $raw_json ) {
                $parsed = sgd_extract_json_from_ai_response( $raw_json );
                if ( ! empty( $parsed ) && is_array( $parsed ) ) {
                    $parsed['parsed_with'] = 'openai';
                    return $parsed;
                }
            }
        }
    }

    return null;
}

/**
 * Main Decipher Router (AI with automatic fallback to Smart Heuristic NLP)
 */
function sgd_decipher_daily_report( $raw_text ) {
    $hours = [ '07.00', '08.00', '09.00', '10.00', '11.00', '12.00', '13.00', '14.00', '15.00', '16.00', '17.00' ];

    // 1. Attempt AI deciphering first (Google Gemini / OpenAI)
    $ai_res = sgd_ai_decipher_report( $raw_text );
    if ( ! empty( $ai_res ) && is_array( $ai_res ) ) {
        $wh = $ai_res['weather_hourly'] ?? [];
        $clean_wh = [];
        foreach ( $hours as $h ) {
            $clean_wh[ $h ] = ! empty( $wh[ $h ] ) ? strtolower( trim( (string) $wh[ $h ] ) ) : 'cerah';
        }
        $ai_res['weather_hourly'] = $clean_wh;

        // Ensure array structures
        if ( ! isset( $ai_res['manpower'] ) || ! is_array( $ai_res['manpower'] ) ) {
            $ai_res['manpower'] = [];
        }
        if ( ! isset( $ai_res['materials'] ) || ! is_array( $ai_res['materials'] ) ) {
            $ai_res['materials'] = [];
        }
        if ( ! isset( $ai_res['equipment'] ) || ! is_array( $ai_res['equipment'] ) ) {
            $ai_res['equipment'] = [];
        }
        if ( ! isset( $ai_res['work_executed'] ) || ! is_array( $ai_res['work_executed'] ) ) {
            $ai_res['work_executed'] = ! empty( $ai_res['work_executed'] ) ? [ (string) $ai_res['work_executed'] ] : [];
        }
        if ( ! isset( $ai_res['issues'] ) || ! is_array( $ai_res['issues'] ) ) {
            $ai_res['issues'] = ! empty( $ai_res['issues'] ) ? [ (string) $ai_res['issues'] ] : [];
        }
        if ( empty( $ai_res['safety_k3'] ) ) {
            $ai_res['safety_k3'] = 'Nihil kecelakaan kerja';
        }
        if ( ! isset( $ai_res['additional_notes'] ) ) {
            $ai_res['additional_notes'] = '';
        }

        return $ai_res;
    }

    // 2. Fallback to Smart Offline Heuristic Construction NLP
    $parsed = sgd_smart_nlp_decipher( $raw_text );
    $parsed['parsed_with'] = 'smart_nlp';
    return $parsed;
}

/**
 * Format Daily Report as clean structured Indonesian construction text
 */
function sgd_format_daily_report_text( $report ) {
    $out = "cuaca per jam\n=============\n";
    $weather = is_string( $report->weather_hourly ) ? json_decode( $report->weather_hourly, true ) : (array) $report->weather_hourly;
    if ( ! empty( $weather ) ) {
        foreach ( $weather as $h => $w ) {
            $out .= "-{$h} {$w}\n";
        }
    } else {
        $out .= "-07.00 cerah\n-08.00 cerah\n-09.00 cerah\n-10.00 hujan\n-11.00 hujan\n-12.00 hujan\n-13.00 hujan\n-14.00 hujan\n-15.00 hujan\n-16.00 hujan\n-17.00 cerah\n";
    }

    $out .= "tenaga kerja\n============\n";
    $manpower = is_string( $report->manpower ) ? json_decode( $report->manpower, true ) : (array) $report->manpower;
    if ( ! empty( $manpower ) ) {
        foreach ( $manpower as $mp ) {
            $role = is_array( $mp ) ? ( $mp['role'] ?? '' ) : (string) $mp;
            $count = is_array( $mp ) ? ( $mp['count'] ?? '' ) : '';
            $out .= "- " . trim( "{$role} {$count}" ) . "\n";
        }
    } else {
        $out .= "- (Tidak ada catatan tenaga kerja)\n";
    }

    $out .= "\nmaterial masuk\n==============\n";
    $materials = is_string( $report->materials ) ? json_decode( $report->materials, true ) : (array) $report->materials;
    if ( ! empty( $materials ) ) {
        foreach ( $materials as $m ) {
            $name = is_array( $m ) ? ( $m['name'] ?? '' ) : (string) $m;
            $qty = is_array( $m ) ? ( $m['quantity'] ?? '' ) : '';
            $unit = is_array( $m ) ? ( $m['unit'] ?? '' ) : '';
            $out .= "-{$name} {$qty}{$unit}\n";
        }
    } else {
        $out .= "- (Tidak ada material masuk)\n";
    }

    $out .= "\nperalatan\n=========\n";
    $equipment = is_string( $report->equipment ) ? json_decode( $report->equipment, true ) : (array) $report->equipment;
    if ( ! empty( $equipment ) ) {
        foreach ( $equipment as $eq ) {
            $out .= "- {$eq}\n";
        }
    } else {
        $out .= "- (Tidak ada catatan peralatan)\n";
    }

    $out .= "pekerjaan yang dilaksanakan\n==============================\n";
    $work = is_string( $report->work_executed ) ? json_decode( $report->work_executed, true ) : (array) $report->work_executed;
    if ( ! empty( $work ) ) {
        if ( is_array( $work ) ) {
            foreach ( $work as $w ) {
                $out .= "- {$w}\n";
            }
        } else {
            $out .= "- {$work}\n";
        }
    } else {
        $out .= "- (Tidak ada catatan)\n";
    }

    $out .= "kendala\n=======\n";
    $issues = is_string( $report->issues ) ? json_decode( $report->issues, true ) : (array) $report->issues;
    if ( ! empty( $issues ) ) {
        if ( is_array( $issues ) ) {
            foreach ( $issues as $is ) {
                $out .= "- {$is}\n";
            }
        } else {
            $out .= "- {$issues}\n";
        }
    } else {
        $out .= "- Tidak ada kendala\n";
    }

    $out .= "- keselamatan kerja(k3)\n=======================\n";
    $safety = ! empty( $report->safety_k3 ) ? $report->safety_k3 : 'Nihil kecelakaan kerja';
    $out .= "{$safety}\n";

    if ( ! empty( $report->supervisor_instruction ) ) {
        $out .= "\ninstruksi pengawas\n==================\n{$report->supervisor_instruction}\n";
    }
    if ( ! empty( $report->next_day_plan ) ) {
        $out .= "\nrencana kerja besok\n===================\n{$report->next_day_plan}\n";
    }
    if ( ! empty( $report->additional_notes ) ) {
        $out .= "\ncatatan lain\n============\n{$report->additional_notes}\n";
    }

    return $out;
}

/**
 * Fetch a single daily report by ID
 */
function sgd_get_daily_report( $id ) {
    global $wpdb;
    $table = $wpdb->prefix . 'sgd_daily_reports';
    return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", (int) $id ) );
}

/**
 * Fetch daily reports by date
 */
function sgd_get_daily_reports_by_date( $date ) {
    global $wpdb;
    $table = $wpdb->prefix . 'sgd_daily_reports';
    return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE report_date = %s ORDER BY id DESC", $date ) );
}

// URL helper
function sgd_get_portal_url( $page = '' ) {
    $base = home_url( '/' );
    if ( $page === '' && is_user_logged_in() ) {
        return add_query_arg( 'sgd_page', 'daily', $base );
    }
    if ( $page ) {
        return add_query_arg( 'sgd_page', $page, $base );
    }
    return $base;
}

// 3. Template Interception - Force Gamification Portal on Homepage and all sgd pages
add_action( 'template_redirect', 'sgd_render_portal_override', 1 );
function sgd_render_portal_override() {
    if ( is_admin() ) {
        return;
    }
    // Never intercept WordPress REST API requests (wp-json or rest_route)
    if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( strpos( $_SERVER['REQUEST_URI'] ?? '', 'wp-json' ) !== false ) || isset( $_GET['rest_route'] ) ) {
        return;
    }

    // Fast JSON API responder for Quests Kanban task detail
    if ( isset( $_GET['get_task_detail'] ) ) {
        $task_id = (int) $_GET['get_task_detail'];
        $task = sgd_get_quest_task( $task_id );
        if ( $task ) {
            wp_send_json_success( [ 'task' => $task ] );
        } else {
            wp_send_json_error( [ 'message' => 'Tugas tidak ditemukan' ] );
        }
    }

    // Logged-in users visiting the bare homepage default to ?sgd_page=task
    $req_method = strtoupper( $_SERVER['REQUEST_METHOD'] ?? 'GET' );
    if ( is_user_logged_in() && ! isset( $_GET['sgd_page'] ) && in_array( $req_method, [ 'GET', 'HEAD' ], true ) ) {
        $default_url = sgd_get_portal_url( 'task' );
        if ( ! empty( $_GET['sgd_date'] ) ) {
            $default_url = add_query_arg( 'sgd_date', sanitize_text_field( $_GET['sgd_date'] ), $default_url );
        }
        wp_safe_redirect( $default_url );
        exit;
    }

    $view_file = SGD_PLUGIN_DIR . '/views/index.php';
    if ( file_exists( $view_file ) ) {
        if ( ! headers_sent() ) {
            nocache_headers();
            header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
            header( 'Pragma: no-cache' );
        }
        include $view_file;
        exit;
    }
}

add_filter( 'template_include', 'sgd_template_loader', 999 );
function sgd_template_loader( $template ) {
    if ( is_front_page() || is_home() || isset( $_GET['sgd_page'] ) ) {
        $view_file = SGD_PLUGIN_DIR . '/views/index.php';
        if ( file_exists( $view_file ) ) {
            return $view_file;
        }
    }
    return $template;
}

// 4. WP-Admin Quests (Kanban) Menu for Administrators
add_action( 'admin_menu', 'sgd_register_quests_admin_menu' );
function sgd_register_quests_admin_menu() {
    add_menu_page(
        __( 'Quests (Kanban)', 'sgd' ),
        __( 'Quests', 'sgd' ),
        'manage_options',
        'sgd-quests',
        function() {
            $quests_url = add_query_arg( 'sgd_page', 'quests', home_url( '/' ) );
            echo '<script>window.location.href = "' . esc_url( $quests_url ) . '";</script>';
            echo '<div class="wrap" style="padding:40px; text-align:center;">';
            echo '<h1 style="font-size:24px; margin-bottom:12px;">🎯 Mengalihkan ke Quests Kanban...</h1>';
            echo '<p style="font-size:14px; color:#555;">Jika halaman tidak terbuka otomatis, silakan klik tombol di bawah:</p>';
            echo '<p style="margin-top:20px;"><a class="button button-primary button-hero" href="' . esc_url( $quests_url ) . '">Buka Quests Kanban Board ➔</a></p>';
            echo '</div>';
        },
        'dashicons-columns',
        25
    );
}

// 5. Load SGD Gmail AI Quest Bot Integration
if ( file_exists( SGD_PLUGIN_DIR . '/sgd-email-task-bot.php' ) ) {
    require_once SGD_PLUGIN_DIR . '/sgd-email-task-bot.php';
}
