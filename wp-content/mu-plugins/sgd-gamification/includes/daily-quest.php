<?php
/**
 * SGD Heroes 1.0 — Daily Quest 4-of-7 Engine
 *
 * Implements the exact Figma Daily Quest rules (61:1489 – 61:1720 & 61:2717 – 61:2860):
 *  - 7 Categories per activity date:
 *      1. produktivitas (Auto: achieved when daily task or To Do task is completed & verified)
 *      2. kualitas      (Auto: achieved when task is verified without revision)
 *      3. kerja_sama    (User-reported with description + photo proof -> supervisor verifies)
 *      4. inisiatif     (User-reported with description + photo proof -> supervisor verifies)
 *      5. efisiensi     (User-reported with description + photo proof -> supervisor verifies)
 *      6. komunikasi    (User-reported with description + photo proof -> supervisor verifies)
 *      7. kepedulian    (User-reported with description + photo proof -> supervisor verifies)
 *  - Minimum 4 of 7 verified categories achieves Daily Complete and unlocks Bonus Harian (Spin Wheel).
 *  - Evidence is preserved per activity_date across midnight; late verification credits the original activity_date.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function sgd_get_daily_quest_categories() {
    return [
        'produktivitas' => [
            'key'         => 'produktivitas',
            'label'       => 'Produktivitas',
            'desc'        => 'Otomatis tercapai saat tugas harian selesai (≥1 Job EXP)',
            'mode'        => 'auto',
            'prompt'      => 'Otomatis diverifikasi saat Anda menyelesaikan tugas harian atau tugas proyek.',
        ],
        'kualitas'      => [
            'key'         => 'kualitas',
            'label'       => 'Kualitas',
            'desc'        => 'Otomatis tercapai jika tugas terverifikasi tanpa revisi',
            'mode'        => 'auto',
            'prompt'      => 'Otomatis diverifikasi saat tugas Anda diterima supervisor tanpa permintaan revisi.',
        ],
        'kerja_sama'    => [
            'key'         => 'kerja_sama',
            'label'       => 'Kerja sama',
            'desc'        => 'Bantu satu tugas rekan',
            'mode'        => 'report',
            'prompt'      => 'Laporkan bantuan nyata yang Anda berikan pada tugas rekan hari ini.',
            'placeholder' => 'Jelaskan tugas rekan yang Anda bantu dan bagian apa yang dikerjakan bersama.',
        ],
        'inisiatif'     => [
            'key'         => 'inisiatif',
            'label'       => 'Inisiatif',
            'desc'        => 'Laporkan satu temuan tambahan',
            'mode'        => 'report',
            'prompt'      => 'Laporkan satu kerusakan atau temuan tambahan yang Anda temukan saat bertugas.',
            'placeholder' => 'Jelaskan apa yang ditemukan dan di bagian mana.',
        ],
        'efisiensi'     => [
            'key'         => 'efisiensi',
            'label'       => 'Efisiensi',
            'desc'        => 'Selesai sesuai estimasi',
            'mode'        => 'report',
            'prompt'      => 'Laporkan pekerjaan yang selesai tepat waktu atau langkah penghematan waktu/material.',
            'placeholder' => 'Jelaskan pekerjaan yang diselesaikan sesuai estimasi atau efisiensi yang dilakukan.',
        ],
        'komunikasi'    => [
            'key'         => 'komunikasi',
            'label'       => 'Komunikasi',
            'desc'        => 'Satu pembaruan kerja bermanfaat',
            'mode'        => 'report',
            'prompt'      => 'Laporkan satu pembaruan kondisi lapangan/koordinasi bermanfaat yang Anda sampaikan ke tim.',
            'placeholder' => 'Jelaskan pembaruan kerja atau koordinasi penting yang Anda laporkan.',
        ],
        'kepedulian'    => [
            'key'         => 'kepedulian',
            'label'       => 'Kepedulian tempat kerja',
            'desc'        => 'Rawat alat/area kerja secara sukarela',
            'mode'        => 'report',
            'prompt'      => 'Laporkan aksi sukarela merapikan, membersihkan, atau merawat alat/area kerja.',
            'placeholder' => 'Jelaskan alat atau area kerja yang Anda rawat/rapikan hari ini.',
        ],
    ];
}

function sgd_ensure_daily_quest_schema() {
    static $checked = false;
    if ( $checked ) {
        return;
    }
    $checked = true;

    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $t_dq = $wpdb->prefix . 'sgd_daily_quest_entries';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$t_dq'" ) !== $t_dq ) {
        dbDelta( "CREATE TABLE `$t_dq` (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            activity_date DATE NOT NULL,
            category_key VARCHAR(40) NOT NULL,
            related_task_label VARCHAR(255) DEFAULT NULL,
            description TEXT NOT NULL,
            extra_notes TEXT DEFAULT NULL,
            proof_photo_url TEXT DEFAULT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'pending',
            revision_reason VARCHAR(120) DEFAULT NULL,
            revision_notes TEXT DEFAULT NULL,
            reviewed_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            reviewed_at DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_user_date_cat (user_id, activity_date, category_key),
            KEY idx_status_date (status, activity_date)
        ) $charset;" );
    }

    // Add revision_count on wp_sgd_tasks and wp_sgd_todo_list to track zero-revision Kualitas accurately
    $t_tasks = $wpdb->prefix . 'sgd_tasks';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$t_tasks'" ) === $t_tasks ) {
        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `$t_tasks`", 0 );
        if ( is_array( $cols ) && ! in_array( 'revision_count', $cols, true ) ) {
            $wpdb->query( "ALTER TABLE `$t_tasks` ADD COLUMN `revision_count` INT NOT NULL DEFAULT 0" );
        }
    }
    $t_todo = $wpdb->prefix . 'sgd_todo_list';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$t_todo'" ) === $t_todo ) {
        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `$t_todo`", 0 );
        if ( is_array( $cols ) && ! in_array( 'revision_count', $cols, true ) ) {
            $wpdb->query( "ALTER TABLE `$t_todo` ADD COLUMN `revision_count` INT NOT NULL DEFAULT 0" );
        }
    }
}

/**
 * Evaluate a user's full 7-category Daily Quest status for a given activity_date (defaults to today).
 */
function sgd_get_user_daily_quest_summary( $user_id = 0, $activity_date = '' ) {
    sgd_ensure_daily_quest_schema();
    $user_id = (int) ( $user_id ?: get_current_user_id() );
    $date    = ( $activity_date !== '' && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $activity_date ) )
        ? $activity_date
        : current_time( 'Y-m-d' );

    $defs = sgd_get_daily_quest_categories();
    if ( $user_id <= 0 ) {
        return [
            'activity_date'  => $date,
            'verified_count' => 0,
            'pending_count'  => 0,
            'revision_count' => 0,
            'target'         => 4,
            'is_complete'    => false,
            'categories'     => [],
        ];
    }

    global $wpdb;
    $t_tasks = $wpdb->prefix . 'sgd_tasks';
    $t_todo  = $wpdb->prefix . 'sgd_todo_list';
    $t_logs  = $wpdb->prefix . 'sgd_task_logs';
    $t_dq    = $wpdb->prefix . 'sgd_daily_quest_entries';

    // 1. Auto-evaluate Produktivitas & Kualitas from verified/completed tasks on $date
    $verified_daily_cnt        = 0;
    $pending_daily_cnt         = 0;
    $verified_no_rev_daily_cnt = 0;

    if ( $wpdb->get_var( "SHOW TABLES LIKE '$t_tasks'" ) === $t_tasks ) {
        $verified_daily_cnt = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `$t_tasks`
             WHERE type = 'daily' AND status = 'completed' AND completed_by = %d
               AND (DATE(completed_time) = %s OR DATE(verified_time) = %s)",
            $user_id, $date, $date
        ) );
        $pending_daily_cnt = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `$t_tasks`
             WHERE type = 'daily' AND status IN ('submitted', 'pending_verification') AND completed_by = %d
               AND DATE(completed_time) = %s",
            $user_id, $date
        ) );
        $verified_no_rev_daily_cnt = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `$t_tasks`
             WHERE type = 'daily' AND status = 'completed' AND completed_by = %d
               AND COALESCE(revision_count, 0) = 0
               AND (DATE(completed_time) = %s OR DATE(verified_time) = %s)",
            $user_id, $date, $date
        ) );
    }

    // Fallback to sgd_task_logs in case daily tasks already reset after $date
    if ( $verified_daily_cnt === 0 && $wpdb->get_var( "SHOW TABLES LIKE '$t_logs'" ) === $t_logs ) {
        $log_cnt = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `$t_logs` WHERE user_id = %d AND task_type = 'daily' AND DATE(completed_time) = %s",
            $user_id, $date
        ) );
        if ( $log_cnt > 0 ) {
            $verified_daily_cnt        = $log_cnt;
            $verified_no_rev_daily_cnt = max( $verified_no_rev_daily_cnt, $log_cnt );
        }
    }

    $verified_todo_cnt        = 0;
    $pending_todo_cnt         = 0;
    $verified_no_rev_todo_cnt = 0;

    if ( $wpdb->get_var( "SHOW TABLES LIKE '$t_todo'" ) === $t_todo ) {
        $verified_todo_cnt = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `$t_todo`
             WHERE status = 'closed' AND completed_by = %d
               AND (DATE(completed_at) = %s OR DATE(verified_at) = %s)",
            $user_id, $date, $date
        ) );
        $pending_todo_cnt = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `$t_todo`
             WHERE status = 'pending_verification' AND completed_by = %d
               AND DATE(completed_at) = %s",
            $user_id, $date
        ) );
        $verified_no_rev_todo_cnt = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `$t_todo`
             WHERE status = 'closed' AND completed_by = %d
               AND COALESCE(revision_count, 0) = 0
               AND (DATE(completed_at) = %s OR DATE(verified_at) = %s)",
            $user_id, $date, $date
        ) );
    }

    $prod_verified = ( $verified_daily_cnt + $verified_todo_cnt ) >= 1;
    $prod_pending  = ! $prod_verified && ( $pending_daily_cnt + $pending_todo_cnt ) >= 1;
    $qual_verified = ( $verified_no_rev_daily_cnt + $verified_no_rev_todo_cnt ) >= 1;
    $qual_pending  = ! $qual_verified && $prod_pending;

    // 2. Load reported entries (3-7) for ($user_id, $date)
    $entries_by_key = [];
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$t_dq'" ) === $t_dq ) {
        $rows = (array) $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM `$t_dq` WHERE user_id = %d AND activity_date = %s",
            $user_id, $date
        ) );
        foreach ( $rows as $r ) {
            $entries_by_key[ (string) $r->category_key ] = $r;
        }
    }

    $categories     = [];
    $verified_count = 0;
    $pending_count  = 0;
    $revision_count = 0;

    foreach ( $defs as $key => $meta ) {
        $status = 'none';
        $entry  = $entries_by_key[ $key ] ?? null;

        if ( $key === 'produktivitas' ) {
            $status = $prod_verified ? 'verified' : ( $prod_pending ? 'pending' : 'none' );
        } elseif ( $key === 'kualitas' ) {
            $status = $qual_verified ? 'verified' : ( $qual_pending ? 'pending' : 'none' );
        } elseif ( $entry ) {
            $st = (string) ( $entry->status ?? 'pending' );
            if ( in_array( $st, [ 'verified', 'pending', 'needs_revision' ], true ) ) {
                $status = $st;
            }
        }

        if ( $status === 'verified' ) {
            $verified_count++;
        } elseif ( $status === 'pending' ) {
            $pending_count++;
        } elseif ( $status === 'needs_revision' ) {
            $revision_count++;
        }

        $categories[ $key ] = array_merge( $meta, [
            'status' => $status,
            'entry'  => $entry,
        ] );
    }

    return [
        'activity_date'  => $date,
        'verified_count' => $verified_count,
        'pending_count'  => $pending_count,
        'revision_count' => $revision_count,
        'target'         => 4,
        'is_complete'    => ( $verified_count >= 4 ),
        'categories'     => $categories,
    ];
}

/**
 * Fetch pending user-reported Daily Quest category entries for Supervisor review (oldest first, across dates).
 */
function sgd_get_pending_daily_quest_entries( $limit = 30 ) {
    sgd_ensure_daily_quest_schema();
    global $wpdb;
    $t_dq = $wpdb->prefix . 'sgd_daily_quest_entries';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$t_dq'" ) !== $t_dq ) {
        return [];
    }
    return (array) $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM `$t_dq` WHERE status = 'pending' ORDER BY activity_date ASC, created_at ASC LIMIT %d",
        max( 1, (int) $limit )
    ) );
}

add_action( 'init', 'sgd_handle_daily_quest_actions', 13 );
function sgd_handle_daily_quest_actions() {
    if ( ! isset( $_POST['sgd_action'] ) ) {
        return;
    }
    $action = sanitize_text_field( $_POST['sgd_action'] );
    $dq_actions = [ 'sgd_dq_submit_entry', 'sgd_dq_verify_entry', 'sgd_dq_revise_entry' ];
    if ( ! in_array( $action, $dq_actions, true ) ) {
        return;
    }

    $return_page  = sanitize_key( $_POST['return_page'] ?? 'daily' );
    $allowed_ret  = [ 'daily', 'task', 'todo-list', 'home', 'wheel', 'verifikasi' ];
    if ( ! in_array( $return_page, $allowed_ret, true ) ) {
        $return_page = 'daily';
    }
    if ( $return_page === 'verifikasi' ) {
        $redirect_url = add_query_arg( [ 'sgd_page' => 'verifikasi', 'tab' => 'daily' ], home_url( '/' ) );
    } else {
        $redirect_url = function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( $return_page ) : home_url( '/?sgd_page=' . $return_page );
    }

    if ( ! is_user_logged_in() ) {
        sgd_set_flash( 'error', '⚠️ Silakan masuk terlebih dahulu.' );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    $nonce = sanitize_text_field( $_POST['sgd_dq_nonce'] ?? '' );
    if ( ! wp_verify_nonce( $nonce, 'sgd_dq_action' ) ) {
        sgd_set_flash( 'error', '⛔ Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.' );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    global $wpdb;
    sgd_ensure_daily_quest_schema();
    $t_dq       = $wpdb->prefix . 'sgd_daily_quest_entries';
    $user_id    = get_current_user_id();
    $now        = current_time( 'mysql' );
    $cats       = sgd_get_daily_quest_categories();
    $can_review = function_exists( 'sgd_is_supervisor_or_above' ) ? sgd_is_supervisor_or_above( $user_id ) : current_user_can( 'administrator' );

    // 1. User Submits Evidence for Category 3-7 (Figma 61:1592 Bukti Daily Quest)
    if ( $action === 'sgd_dq_submit_entry' ) {
        $cat_key = sanitize_key( $_POST['category_key'] ?? '' );
        if ( ! isset( $cats[ $cat_key ] ) || $cats[ $cat_key ]['mode'] !== 'report' ) {
            sgd_set_flash( 'error', '⚠️ Kategori Daily Quest tidak valid untuk pelaporan manual.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        $act_date = sanitize_text_field( $_POST['activity_date'] ?? current_time( 'Y-m-d' ) );
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $act_date ) ) {
            $act_date = current_time( 'Y-m-d' );
        }
        $desc    = trim( sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) ) );
        $extra   = trim( sanitize_textarea_field( wp_unslash( $_POST['extra_notes'] ?? '' ) ) );
        $rel_lbl = trim( sanitize_text_field( wp_unslash( $_POST['related_task_label'] ?? '' ) ) );

        if ( $desc === '' ) {
            sgd_set_flash( 'error', '⚠️ Deskripsi bukti/temuan wajib diisi.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        $existing = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM `$t_dq` WHERE user_id = %d AND activity_date = %s AND category_key = %s",
            $user_id, $act_date, $cat_key
        ) );

        if ( $existing && $existing->status === 'verified' ) {
            sgd_set_flash( 'success', '✅ Kategori ini sudah terverifikasi untuk tanggal ' . $act_date . '.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        $photo_url = $existing ? (string) ( $existing->proof_photo_url ?? '' ) : '';
        if ( isset( $_FILES['dq_proof_photo'] ) && ! empty( $_FILES['dq_proof_photo']['name'] ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            $move = wp_handle_upload( $_FILES['dq_proof_photo'], [ 'test_form' => false ] );
            if ( $move && ! isset( $move['error'] ) ) {
                $photo_url = $move['url'];
            } else {
                sgd_set_flash( 'error', '⚠️ Gagal mengunggah foto bukti: ' . ( $move['error'] ?? 'Kesalahan upload' ) );
                wp_safe_redirect( $redirect_url );
                exit;
            }
        }

        if ( $photo_url === '' ) {
            sgd_set_flash( 'error', '⚠️ Foto bukti wajib diunggah untuk mengirim laporan Daily Quest.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        $payload = [
            'related_task_label' => $rel_lbl !== '' ? $rel_lbl : null,
            'description'        => $desc,
            'extra_notes'        => $extra !== '' ? $extra : null,
            'proof_photo_url'    => $photo_url,
            'status'             => 'pending',
            'revision_reason'    => null,
            'revision_notes'     => null,
            'updated_at'         => $now,
        ];

        if ( $existing ) {
            $wpdb->update( $t_dq, $payload, [ 'id' => (int) $existing->id ] );
        } else {
            $wpdb->insert( $t_dq, array_merge( $payload, [
                'user_id'       => $user_id,
                'activity_date' => $act_date,
                'category_key'  => $cat_key,
                'created_at'    => $now,
            ] ) );
        }

        sgd_set_flash( 'celebration', '📤 Bukti Daily Quest "' . $cats[ $cat_key ]['label'] . '" terkirim ke supervisor. Menunggu verifikasi (belum menambah capaian sampai diverifikasi).' );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // 2. Supervisor Verifies a Daily Quest Category Entry (Figma 61:2717 -> 61:2860)
    if ( $action === 'sgd_dq_verify_entry' ) {
        if ( ! $can_review ) {
            sgd_set_flash( 'error', '⛔ Hanya Supervisor, Manager, atau Direktur yang dapat memverifikasi Daily Quest.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }
        $eid   = (int) ( $_POST['entry_id'] ?? 0 );
        $entry = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t_dq` WHERE id = %d", $eid ) );
        if ( ! $entry ) {
            sgd_set_flash( 'error', '⚠️ Entri Daily Quest tidak ditemukan.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        $wpdb->update( $t_dq, [
            'status'          => 'verified',
            'revision_reason' => null,
            'revision_notes'  => null,
            'reviewed_by'     => $user_id,
            'reviewed_at'     => $now,
            'updated_at'      => $now,
        ], [ 'id' => $eid ] );

        $cat_lbl = $cats[ $entry->category_key ]['label'] ?? ucfirst( $entry->category_key );
        $summary = sgd_get_user_daily_quest_summary( (int) $entry->user_id, (string) $entry->activity_date );
        $extra_msg = '';
        if ( ! empty( $summary['is_complete'] ) ) {
            if ( function_exists( 'sgd_record_user_daily_completion' ) && $entry->activity_date === current_time( 'Y-m-d' ) ) {
                sgd_record_user_daily_completion( (int) $entry->user_id );
            }
            $extra_msg = ' 🎉 Daily Complete (4/4) tercapai — Bonus Harian terbuka!';
        } else {
            $extra_msg = ' (Progres tanggal ' . $entry->activity_date . ': ' . (int) $summary['verified_count'] . '/4 terverifikasi).';
        }

        sgd_set_flash( 'celebration', "✅ Kategori \"{$cat_lbl}\" diverifikasi untuk tanggal {$entry->activity_date}.{$extra_msg}" );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // 3. Supervisor Requests Revision on Daily Quest Category Entry (Figma 61:2793 Revisi Daily Quest)
    if ( $action === 'sgd_dq_revise_entry' ) {
        if ( ! $can_review ) {
            sgd_set_flash( 'error', '⛔ Hanya Supervisor, Manager, atau Direktur yang dapat meminta revisi.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }
        $eid    = (int) ( $_POST['entry_id'] ?? 0 );
        $reason = sanitize_text_field( wp_unslash( $_POST['revision_reason'] ?? 'Bukti belum cukup' ) );
        $notes  = trim( sanitize_textarea_field( wp_unslash( $_POST['revision_notes'] ?? '' ) ) );

        if ( $notes === '' ) {
            sgd_set_flash( 'error', '⚠️ Catatan revisi wajib diisi.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        $entry = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t_dq` WHERE id = %d", $eid ) );
        if ( $entry ) {
            $wpdb->update( $t_dq, [
                'status'          => 'needs_revision',
                'revision_reason' => $reason,
                'revision_notes'  => $notes,
                'reviewed_by'     => $user_id,
                'reviewed_at'     => $now,
                'updated_at'      => $now,
            ], [ 'id' => $eid ] );
            $cat_lbl = $cats[ $entry->category_key ]['label'] ?? ucfirst( $entry->category_key );
            sgd_set_flash( 'success', "↩️ Permintaan revisi untuk \"{$cat_lbl}\" ({$reason}) telah dikirim ke teknisi." );
        }
        wp_safe_redirect( $redirect_url );
        exit;
    }
}
