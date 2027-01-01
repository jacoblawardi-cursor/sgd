<?php
/**
 * SGD Heroes 1.0 — Extended Operations Suite
 * Powers Figma 01 — Implementation 1.0 Modules:
 *  - 03 Projects v2 (Modes, Scope, Approval, Closure)
 *  - 04 Work Setup (Checklist Templates, Batch Apply, CSV/Spreadsheet Import)
 *  - 05 PMO (Hari Ini, Kendali Dependensi, Paket Penagihan)
 *  - 06 Finance (Hari Ini, Tinjau Paket Penagihan, Draf Invoice, Piutang)
 *  - 07 Management (Hari Ini, Tinjau Perubahan & Persetujuan)
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function sgd_get_project_modes() {
    return [
        'simple'          => [ 'label' => 'Proyek sederhana', 'short' => 'Sederhana', 'desc' => 'Checklist ringkas & penugasan cepat' ],
        'advanced'        => [ 'label' => 'Proyek lanjutan', 'short' => 'Lanjutan', 'desc' => 'Prasyarat tugas, impor rencana & kontrol dependensi' ],
        'annual_contract' => [ 'label' => 'Kontrak tahunan', 'short' => 'Kontrak Tahunan', 'desc' => 'Pekerjaan pemeliharaan berulang & penagihan berkala' ],
        'internal'        => [ 'label' => 'Proyek internal', 'short' => 'Internal', 'desc' => 'Inisiatif internal tanpa penagihan klien' ],
        'continuous_ops'  => [ 'label' => 'Operasi berkelanjutan', 'short' => 'Operasi', 'desc' => 'Operasional rutin harian / mingguan tim' ],
    ];
}

function sgd_ensure_operations_suite_schema() {
    static $done = false;
    if ( $done ) {
        return;
    }
    $done = true;

    global $wpdb;
    $charset = $wpdb->get_charset_collate();

    // 1. Extend wp_sgd_projects with Projects v2 fields
    $t_proj = $wpdb->prefix . 'sgd_projects';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$t_proj'" ) === $t_proj ) {
        if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$t_proj` LIKE 'project_mode'" ) ) {
            $wpdb->query( "ALTER TABLE `$t_proj` ADD COLUMN project_mode VARCHAR(30) NOT NULL DEFAULT 'simple'" );
        }
        if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$t_proj` LIKE 'approval_status'" ) ) {
            $wpdb->query( "ALTER TABLE `$t_proj` ADD COLUMN approval_status VARCHAR(30) NOT NULL DEFAULT 'approved'" );
        }
        if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$t_proj` LIKE 'contract_value'" ) ) {
            $wpdb->query( "ALTER TABLE `$t_proj` ADD COLUMN contract_value BIGINT NOT NULL DEFAULT 0" );
        }
        if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$t_proj` LIKE 'scope_summary'" ) ) {
            $wpdb->query( "ALTER TABLE `$t_proj` ADD COLUMN scope_summary TEXT DEFAULT NULL" );
        }
        if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$t_proj` LIKE 'pic_user_id'" ) ) {
            $wpdb->query( "ALTER TABLE `$t_proj` ADD COLUMN pic_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0" );
        }
        if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$t_proj` LIKE 'business_purpose'" ) ) {
            $wpdb->query( "ALTER TABLE `$t_proj` ADD COLUMN business_purpose VARCHAR(30) NOT NULL DEFAULT 'klien'" );
        }
        if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$t_proj` LIKE 'complexity_mode'" ) ) {
            $wpdb->query( "ALTER TABLE `$t_proj` ADD COLUMN complexity_mode VARCHAR(20) NOT NULL DEFAULT 'simple'" );
        }
        if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$t_proj` LIKE 'execution_pattern'" ) ) {
            $wpdb->query( "ALTER TABLE `$t_proj` ADD COLUMN execution_pattern VARCHAR(30) NOT NULL DEFAULT 'one_time'" );
        }
        if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$t_proj` LIKE 'business_category'" ) ) {
            $wpdb->query( "ALTER TABLE `$t_proj` ADD COLUMN business_category VARCHAR(100) DEFAULT NULL" );
        }
        if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$t_proj` LIKE 'client_property'" ) ) {
            $wpdb->query( "ALTER TABLE `$t_proj` ADD COLUMN client_property VARCHAR(255) DEFAULT NULL" );
        }
        if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$t_proj` LIKE 'start_date'" ) ) {
            $wpdb->query( "ALTER TABLE `$t_proj` ADD COLUMN start_date DATE DEFAULT NULL" );
        }
        if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$t_proj` LIKE 'target_date'" ) ) {
            $wpdb->query( "ALTER TABLE `$t_proj` ADD COLUMN target_date DATE DEFAULT NULL" );
        }
        if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `$t_proj` LIKE 'billing_basis'" ) ) {
            $wpdb->query( "ALTER TABLE `$t_proj` ADD COLUMN billing_basis VARCHAR(100) DEFAULT NULL" );
        }
    }

    // 2. Checklist Templates (Work Setup 04)
    $t_chk = $wpdb->prefix . 'sgd_checklist_templates';
    $wpdb->query( "CREATE TABLE IF NOT EXISTS `$t_chk` (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(180) NOT NULL,
        description TEXT DEFAULT NULL,
        default_reward INT NOT NULL DEFAULT 200,
        items_json LONGTEXT NOT NULL,
        created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) $charset;" );

    $chk_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$t_chk`" );
    if ( $chk_count === 0 ) {
        $wpdb->insert( $t_chk, [
            'name'           => 'Servis satu unit (JOB-01 · Maintenance)',
            'description'    => 'Templat default JOB-01 pemeliharaan unit indoor & outdoor AC.',
            'default_reward' => 200,
            'items_json'     => wp_json_encode( [
                'Inspeksi awal',
                'Bersihkan indoor',
                'Bersihkan outdoor',
                'Uji fungsi',
                'Buat laporan hasil',
            ] ),
            'created_by'     => 1,
        ] );
        $wpdb->insert( $t_chk, [
            'name'           => 'Inspeksi Panel & Kelistrikan (4 Langkah)',
            'description'    => 'Templat inspeksi berkala panel distribusi gedung.',
            'default_reward' => 250,
            'items_json'     => wp_json_encode( [
                'Cek keamanan area & kunci akses panel',
                'Inspeksi visual kabel, MCB, dan koneksi terminal',
                'Pengukuran tegangan & suhu komponen panel',
                'Dokumentasi foto sebelum/sesudah & laporan temuan',
            ] ),
            'created_by'     => 1,
        ] );
    } elseif ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `$t_chk` WHERE name LIKE %s LIMIT 1", '%JOB-01%' ) ) ) {
        $wpdb->insert( $t_chk, [
            'name'           => 'Servis satu unit (JOB-01 · Maintenance)',
            'description'    => 'Templat default JOB-01 pemeliharaan unit indoor & outdoor AC.',
            'default_reward' => 200,
            'items_json'     => wp_json_encode( [
                'Inspeksi awal',
                'Bersihkan indoor',
                'Bersihkan outdoor',
                'Uji fungsi',
                'Buat laporan hasil',
            ] ),
            'created_by'     => 1,
        ] );
    }

    // 3. Scope Changes & Management Approvals (Projects v2 & Management 07)
    $t_chg = $wpdb->prefix . 'sgd_scope_changes';
    $wpdb->query( "CREATE TABLE IF NOT EXISTS `$t_chg` (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        project_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        change_type VARCHAR(30) NOT NULL DEFAULT 'scope',
        title VARCHAR(255) NOT NULL,
        reason TEXT DEFAULT NULL,
        cost_delta BIGINT NOT NULL DEFAULT 0,
        status VARCHAR(30) NOT NULL DEFAULT 'pending',
        requested_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        reviewed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        review_notes TEXT DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        reviewed_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id),
        KEY status_idx (status),
        KEY project_idx (project_id)
    ) $charset;" );

    // 4. Billing Packages, Draft Invoices & Receivables (PMO 05 & Finance 06)
    $t_bill = $wpdb->prefix . 'sgd_billing_packages';
    $wpdb->query( "CREATE TABLE IF NOT EXISTS `$t_bill` (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        project_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        package_code VARCHAR(40) NOT NULL,
        title VARCHAR(255) NOT NULL,
        amount BIGINT NOT NULL DEFAULT 0,
        status VARCHAR(30) NOT NULL DEFAULT 'draft',
        invoice_number VARCHAR(60) DEFAULT NULL,
        due_date DATE DEFAULT NULL,
        notes TEXT DEFAULT NULL,
        created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        reviewed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        invoiced_at DATETIME DEFAULT NULL,
        paid_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id),
        KEY status_idx (status),
        KEY project_idx (project_id)
    ) $charset;" );

    // 5. Annual Contract Recurring Work Schedules (Figma 61:4025 & 61:4062)
    $t_rec = $wpdb->prefix . 'sgd_recurring_schedules';
    $wpdb->query( "CREATE TABLE IF NOT EXISTS `$t_rec` (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        project_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        schedule_name VARCHAR(180) NOT NULL,
        template_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        template_label VARCHAR(180) DEFAULT NULL,
        asset_group VARCHAR(180) DEFAULT NULL,
        frequency VARCHAR(60) NOT NULL DEFAULT 'Setiap bulan',
        active_period VARCHAR(120) DEFAULT NULL,
        lead_rule VARCHAR(180) DEFAULT NULL,
        last_generated_period VARCHAR(80) DEFAULT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'active',
        created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY project_idx (project_id)
    ) $charset;" );
}

/**
 * Format compact Indonesian contract period range (e.g. "01 Jan–31 Des 2027").
 */
function sgd_format_contract_period_str( $start_date, $target_date ) {
    $sd = ( ! empty( $start_date ) && $start_date !== '0000-00-00' ) ? strtotime( (string) $start_date ) : false;
    $td = ( ! empty( $target_date ) && $target_date !== '0000-00-00' ) ? strtotime( (string) $target_date ) : false;
    if ( $sd && $td ) {
        if ( date( 'Y-m-d', $sd ) === date( 'Y-m-d', $td ) ) {
            return date_i18n( 'd M Y', $sd );
        }
        if ( date( 'Y-m', $sd ) === date( 'Y-m', $td ) ) {
            return date_i18n( 'd', $sd ) . '–' . date_i18n( 'd M Y', $td );
        }
        if ( date( 'Y', $sd ) === date( 'Y', $td ) ) {
            return date_i18n( 'd M', $sd ) . '–' . date_i18n( 'd M Y', $td );
        }
        return date_i18n( 'd M Y', $sd ) . '–' . date_i18n( 'd M Y', $td );
    }
    if ( $td ) {
        return date_i18n( 'd M Y', $td );
    }
    if ( $sd ) {
        return date_i18n( 'd M Y', $sd );
    }
    $yr = date_i18n( 'Y', current_time( 'timestamp' ) );
    return "01 Jan–31 Des {$yr}";
}

/**
 * Fetch recurring work schedules for an Annual Contract project (optionally seeding a default schedule upon activation).
 */
function sgd_get_project_recurring_schedules( $project_id, $ensure_default = false, $proj_obj = null ) {
    global $wpdb;
    sgd_ensure_operations_suite_schema();
    $pid = (int) $project_id;
    if ( $pid <= 0 ) {
        return [];
    }
    $t_rec = $wpdb->prefix . 'sgd_recurring_schedules';
    $rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$t_rec` WHERE project_id = %d ORDER BY id ASC", $pid ) );
    if ( empty( $rows ) && $ensure_default ) {
        $t_chk   = $wpdb->prefix . 'sgd_checklist_templates';
        $def_tpl = $wpdb->get_row( $wpdb->prepare( "SELECT id, name FROM `$t_chk` WHERE name LIKE %s ORDER BY id ASC LIMIT 1", '%JOB-01%' ) );
        if ( ! $def_tpl ) {
            $def_tpl = $wpdb->get_row( "SELECT id, name FROM `$t_chk` ORDER BY id ASC LIMIT 1" );
        }
        $pic_lbl = 'Manager';
        if ( $proj_obj && ! empty( $proj_obj->pic_user_id ) ) {
            $u = get_user_by( 'id', (int) $proj_obj->pic_user_id );
            if ( $u ) {
                $pic_lbl = $u->display_name;
            }
        }
        $period_str = $proj_obj
            ? sgd_format_contract_period_str( $proj_obj->start_date ?? '', $proj_obj->target_date ?? '' )
            : sgd_format_contract_period_str( '', '' );
        $now = current_time( 'mysql' );
        $wpdb->insert( $t_rec, [
            'project_id'     => $pid,
            'schedule_name'  => 'Preventif — grup bulanan',
            'template_id'    => $def_tpl ? (int) $def_tpl->id : 0,
            'template_label' => 'Maintenance AC · Checklist',
            'asset_group'    => 'Grup A · aset terpilih',
            'frequency'      => 'Setiap bulan',
            'active_period'  => $period_str,
            'lead_rule'      => '7 hari sebelum jadwal · PIC ' . $pic_lbl,
            'status'         => 'active',
            'created_by'     => get_current_user_id(),
            'created_at'     => $now,
            'updated_at'     => $now,
        ] );
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$t_rec` WHERE project_id = %d ORDER BY id ASC", $pid ) );
    }
    return $rows;
}

function sgd_get_checklist_templates() {
    global $wpdb;
    sgd_ensure_operations_suite_schema();
    $t = $wpdb->prefix . 'sgd_checklist_templates';
    $rows = (array) $wpdb->get_results( "SELECT * FROM `$t` ORDER BY id DESC" );
    foreach ( $rows as $r ) {
        $decoded = json_decode( (string) ( $r->items_json ?? '[]' ), true );
        $r->items_list = is_array( $decoded ) ? array_values( array_filter( array_map( 'trim', $decoded ) ) ) : [];
    }
    return $rows;
}

function sgd_get_scope_changes( $status = '' ) {
    global $wpdb;
    sgd_ensure_operations_suite_schema();
    $t_chg  = $wpdb->prefix . 'sgd_scope_changes';
    $t_proj = $wpdb->prefix . 'sgd_projects';
    $where  = '';
    if ( in_array( $status, [ 'pending', 'approved', 'rejected' ], true ) ) {
        $where = $wpdb->prepare( ' WHERE c.status = %s', $status );
    }
    return (array) $wpdb->get_results(
        "SELECT c.*, p.name AS project_name
         FROM `$t_chg` c
         LEFT JOIN `$t_proj` p ON c.project_id = p.id
         {$where}
         ORDER BY (c.status = 'pending') DESC, c.id DESC"
    );
}

function sgd_get_billing_packages( $status = '' ) {
    global $wpdb;
    sgd_ensure_operations_suite_schema();
    $t_bill = $wpdb->prefix . 'sgd_billing_packages';
    $t_proj = $wpdb->prefix . 'sgd_projects';
    $where  = '';
    if ( in_array( $status, [ 'draft', 'submitted', 'invoiced', 'paid', 'revision_needed' ], true ) ) {
        $where = $wpdb->prepare( ' WHERE b.status = %s', $status );
    }
    return (array) $wpdb->get_results(
        "SELECT b.*, p.name AS project_name
         FROM `$t_bill` b
         LEFT JOIN `$t_proj` p ON b.project_id = p.id
         {$where}
         ORDER BY FIELD(b.status, 'submitted', 'revision_needed', 'draft', 'invoiced', 'paid') ASC, b.id DESC"
    );
}

function sgd_format_rupiah( $amount ) {
    $val = (int) $amount;
    $sign = $val < 0 ? '-' : '';
    return $sign . 'Rp ' . number_format( abs( $val ), 0, ',', '.' );
}

/**
 * Return all registered projects that are approved and open for task creation.
 */
function sgd_get_approved_projects() {
    sgd_ensure_operations_suite_schema();
    $all = function_exists( 'sgd_get_projects' ) ? sgd_get_projects( false ) : [];
    $out = [];
    foreach ( $all as $p ) {
        $st = (string) ( $p->approval_status ?? 'approved' );
        if ( $st === '' || $st === 'approved' ) {
            $out[] = $p;
        }
    }
    return $out;
}

/**
 * Validate that $project_id refers to a registered, approved, non-closed project.
 * Returns [ 'ok' => bool, 'error' => string, 'project' => object|null ].
 */
function sgd_validate_registered_project( $project_id ) {
    global $wpdb;
    sgd_ensure_operations_suite_schema();
    $pid = (int) $project_id;
    if ( $pid <= 0 ) {
        return [
            'ok'      => false,
            'error'   => '⚠️ Wajib mendaftarkan & memilih proyek terlebih dahulu sebelum membuat tugas.',
            'project' => null,
        ];
    }
    $t_proj = $wpdb->prefix . 'sgd_projects';
    $proj   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t_proj` WHERE id = %d", $pid ) );
    if ( ! $proj ) {
        return [
            'ok'      => false,
            'error'   => '⚠️ Proyek tidak ditemukan. Daftarkan proyek terlebih dahulu di menu PMO / Proyek.',
            'project' => null,
        ];
    }
    $st = (string) ( $proj->approval_status ?? 'approved' );
    if ( $st === 'pending_approval' ) {
        return [
            'ok'      => false,
            'error'   => '⏳ Proyek "' . $proj->name . '" masih menunggu persetujuan Direktur sebelum tugas dapat dibuat.',
            'project' => $proj,
        ];
    }
    if ( $st === 'changes_requested' ) {
        return [
            'ok'      => false,
            'error'   => '↩️ Pendaftaran proyek "' . $proj->name . '" perlu diperbaiki dan disetujui terlebih dahulu.',
            'project' => $proj,
        ];
    }
    if ( $st === 'closed' ) {
        return [
            'ok'      => false,
            'error'   => '🔒 Proyek "' . $proj->name . '" sudah ditutup dan tidak dapat menerima tugas baru.',
            'project' => $proj,
        ];
    }
    return [
        'ok'      => true,
        'error'   => '',
        'project' => $proj,
    ];
}

/**
 * Seed default JOB-01 5-step maintenance checklist matching Figma 61:3639 graph:
 *  1. Inspeksi awal (Level E, ready)
 *  2. Bersihkan indoor (Level F, waits for #1 verified)
 *  3. Bersihkan outdoor (Level F, waits for #1 verified — parallel with #2)
 *  4. Uji fungsi (Level E, waits for #2 AND #3 verified)
 *  5. Buat laporan hasil (Level E, waits for #4 verified)
 */
function sgd_seed_default_job01_checklist( $project_id, $target_dt, $user_id, $now, $assigned_to = 0 ) {
    global $wpdb;
    $project_id = (int) $project_id;
    if ( $project_id <= 0 ) {
        return [];
    }
    if ( function_exists( 'sgd_ensure_todo_list_schema' ) ) {
        sgd_ensure_todo_list_schema();
    }
    $t_todo = $wpdb->prefix . 'sgd_todo_list';
    $defs   = [
        [ 'title' => 'Inspeksi awal',      'min_level' => 4, 'deps' => [] ],
        [ 'title' => 'Bersihkan indoor',   'min_level' => 1, 'deps' => [ 0 ] ],
        [ 'title' => 'Bersihkan outdoor',  'min_level' => 1, 'deps' => [ 0 ] ],
        [ 'title' => 'Uji fungsi',         'min_level' => 4, 'deps' => [ 1, 2 ] ],
        [ 'title' => 'Buat laporan hasil', 'min_level' => 4, 'deps' => [ 3 ] ],
    ];
    $inserted_ids = [];
    foreach ( $defs as $idx => $def ) {
        $conds = [];
        foreach ( $def['deps'] as $dep_idx ) {
            if ( ! empty( $inserted_ids[ $dep_idx ] ) ) {
                $conds[] = [
                    'type'        => 'verified_required',
                    'ref_todo_id' => (int) $inserted_ids[ $dep_idx ],
                    'pic'         => '',
                    'note'        => '',
                    'met'         => false,
                ];
            }
        }
        $first_ref = ! empty( $conds ) ? (int) $conds[0]['ref_todo_id'] : 0;
        $wpdb->insert( $t_todo, [
            'title'                        => $def['title'],
            'project_id'                   => $project_id,
            'guild_id'                     => 0,
            'assigned_to'                  => max( 0, (int) $assigned_to ),
            'reward'                       => 200,
            'deadline'                     => $target_dt ?: null,
            'is_urgent'                    => 0,
            'min_level'                    => (int) $def['min_level'],
            'status'                       => 'open',
            'help_status'                  => 'none',
            'prerequisite_todo_id'         => $first_ref,
            'prerequisite_rule'            => ! empty( $conds ) ? 'and:verified_required' : null,
            'prerequisite_conditions_json' => ! empty( $conds ) ? wp_json_encode( $conds ) : null,
            'created_by'                   => (int) $user_id,
            'created_at'                   => $now,
            'updated_at'                   => $now,
        ] );
        $inserted_ids[ $idx ] = (int) $wpdb->insert_id;
    }
    return $inserted_ids;
}

add_action( 'init', 'sgd_handle_operations_suite_actions', 12 );
function sgd_handle_operations_suite_actions() {
    if ( ! isset( $_POST['sgd_action'] ) ) {
        return;
    }
    $action = sanitize_text_field( $_POST['sgd_action'] );
    $ops_actions = [
        'sgd_ops_register_project',
        'sgd_ops_approve_project',
        'sgd_ops_upgrade_project_mode',
        'sgd_ops_save_checklist_template',
        'sgd_ops_delete_checklist_template',
        'sgd_ops_apply_checklist_template',
        'sgd_ops_update_project_v2',
        'sgd_ops_create_scope_change',
        'sgd_ops_review_scope_change',
        'sgd_ops_create_billing_package',
        'sgd_ops_submit_billing_package',
        'sgd_ops_finance_issue_invoice',
        'sgd_ops_finance_return_package',
        'sgd_ops_finance_mark_paid',
        'sgd_ops_import_todo_csv',
        'sgd_ops_save_prerequisite_rule',
        'sgd_ops_assign_checklist_task',
        'sgd_ops_save_recurring_schedule',
    ];
    if ( ! in_array( $action, $ops_actions, true ) ) {
        return;
    }

    $return_page = sanitize_key( $_POST['return_page'] ?? 'pmo' );
    $allowed_pages = [ 'pmo', 'finance', 'management', 'work-setup', 'project-manager', 'todo-list', 'bantuan-kendala', 'tim', 'home' ];
    if ( ! in_array( $return_page, $allowed_pages, true ) ) {
        $return_page = 'pmo';
    }
    $return_pid = max( 0, (int) ( $_POST['return_project_id'] ?? 0 ) );
    if ( $return_page === 'pmo' && $return_pid > 0 ) {
        $redirect_url = add_query_arg( [ 'sgd_page' => 'pmo', 'project_id' => $return_pid ], home_url( '/' ) );
    } else {
        $redirect_url = function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( $return_page ) : home_url( '/?sgd_page=' . $return_page );
    }

    if ( ! is_user_logged_in() ) {
        sgd_set_flash( 'error', '⚠️ Silakan masuk terlebih dahulu.' );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    $nonce = sanitize_text_field( $_POST['sgd_ops_nonce'] ?? '' );
    if ( ! wp_verify_nonce( $nonce, 'sgd_ops_action' ) ) {
        sgd_set_flash( 'error', '⛔ Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.' );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    $user_id    = get_current_user_id();
    $can_manage = function_exists( 'sgd_user_can_manage_todo_list' ) ? sgd_user_can_manage_todo_list( $user_id ) : current_user_can( 'administrator' );
    if ( ! $can_manage ) {
        sgd_set_flash( 'error', '⛔ Akses khusus Supervisor, Manager, atau Direktur.' );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    global $wpdb;
    sgd_ensure_operations_suite_schema();
    $now = current_time( 'mysql' );

    // 0A. Register New Project / Operation (Figma Projects v2: Daftar Proyek -> Lingkup & PIC -> Persetujuan)
    if ( $action === 'sgd_ops_register_project' ) {
        $proj_name  = sanitize_text_field( wp_unslash( $_POST['project_name'] ?? '' ) );
        $client_prp = sanitize_text_field( wp_unslash( $_POST['client_property'] ?? '' ) );
        $proj_addr  = sanitize_textarea_field( wp_unslash( $_POST['project_address'] ?? '' ) );
        if ( $proj_addr === '' && $client_prp !== '' ) {
            $proj_addr = $client_prp;
        }
        $scope      = sanitize_textarea_field( wp_unslash( $_POST['scope_summary'] ?? '' ) );
        $purpose    = sanitize_key( $_POST['business_purpose'] ?? 'klien' );
        if ( ! in_array( $purpose, [ 'klien', 'internal', 'operasi' ], true ) ) {
            $purpose = 'klien';
        }
        $complexity = sanitize_key( $_POST['complexity_mode'] ?? 'simple' );
        if ( ! in_array( $complexity, [ 'simple', 'advanced' ], true ) ) {
            $complexity = 'simple';
        }
        $pattern    = sanitize_key( $_POST['execution_pattern'] ?? 'one_time' );
        if ( ! in_array( $pattern, [ 'one_time', 'recurring', 'continuous' ], true ) ) {
            $pattern = 'one_time';
        }
        $biz_cat    = sanitize_text_field( wp_unslash( $_POST['business_category'] ?? '' ) );
        $start_dt   = function_exists( 'sgd_sanitize_todo_deadline' ) ? sgd_sanitize_todo_deadline( $_POST['start_date'] ?? '' ) : null;
        $target_dt  = function_exists( 'sgd_sanitize_todo_deadline' ) ? sgd_sanitize_todo_deadline( $_POST['target_date'] ?? '' ) : null;
        $bill_basis = sanitize_text_field( wp_unslash( $_POST['billing_basis'] ?? '' ) );

        // Derive canonical project_mode from Figma axes
        if ( $purpose === 'operasi' || $pattern === 'continuous' ) {
            $mode = 'continuous_ops';
        } elseif ( $purpose === 'internal' ) {
            $mode = 'internal';
        } elseif ( $pattern === 'recurring' ) {
            $mode = 'annual_contract';
        } else {
            $mode = ( $complexity === 'advanced' ) ? 'advanced' : 'simple';
        }
        $modes      = sgd_get_project_modes();
        $val        = max( 0, (int) preg_replace( '/[^0-9]/', '', (string) ( $_POST['contract_value'] ?? '0' ) ) );
        $pic_uid    = max( 0, (int) ( $_POST['pic_user_id'] ?? $user_id ) );
        $mgr_uid    = max( 0, (int) ( $_POST['manager_id'] ?? $user_id ) );
        $is_dir_adm = current_user_can( 'administrator' ) || ( function_exists( 'sgd_get_user_role_tier' ) && sgd_get_user_role_tier( $user_id ) === 'direktur' );

        if ( $proj_name === '' || $proj_addr === '' ) {
            sgd_set_flash( 'error', '⚠️ Nama Proyek / Operasi dan Klien / Lokasi wajib diisi.' );
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'pmo', 'register_project' => '1' ], home_url( '/' ) ) );
            exit;
        }

        $geo = function_exists( 'sgd_geocode_project_address' )
            ? sgd_geocode_project_address( $proj_addr )
            : [ 'lat' => -6.2088, 'lng' => 106.8456, 'region_label' => 'Indonesia' ];

        $init_members = array_unique( array_filter( [ $user_id, $mgr_uid, $pic_uid ] ) );
        $wpdb->insert( $wpdb->prefix . 'sgd_quest_teams', [
            'name'        => $proj_name,
            'type'        => 'proyek',
            'description' => $scope !== '' ? $scope : "Lokasi: {$proj_addr}",
            'manager_id'  => $mgr_uid,
            'member_ids'  => implode( ',', $init_members ),
            'created_by'  => $user_id,
            'created_at'  => $now,
            'updated_at'  => $now,
        ] );
        $new_team_id = (int) $wpdb->insert_id;

        $approval_st = $is_dir_adm ? 'approved' : 'pending_approval';
        $wpdb->insert( $wpdb->prefix . 'sgd_projects', [
            'team_id'           => $new_team_id,
            'manager_id'        => $mgr_uid,
            'name'              => $proj_name,
            'address'           => $proj_addr,
            'description'       => $scope,
            'lat'               => $geo['lat'],
            'lng'               => $geo['lng'],
            'region_label'      => $geo['region_label'],
            'boss_style'        => 'iron_golem',
            'project_mode'      => $mode,
            'business_purpose'  => $purpose,
            'complexity_mode'   => $complexity,
            'execution_pattern' => $pattern,
            'business_category' => $biz_cat !== '' ? $biz_cat : null,
            'client_property'   => $client_prp !== '' ? $client_prp : $proj_addr,
            'start_date'        => $start_dt,
            'target_date'       => $target_dt,
            'billing_basis'     => $bill_basis !== '' ? $bill_basis : null,
            'approval_status'   => $approval_st,
            'contract_value'    => $val,
            'scope_summary'     => $scope,
            'pic_user_id'       => $pic_uid,
            'created_by'        => $user_id,
            'created_at'        => $now,
            'updated_at'        => $now,
        ] );
        $new_pid = (int) $wpdb->insert_id;

        // Auto-seed JOB-01 default maintenance checklist for one-time Simple projects, or recurring schedule for Annual Contract
        if ( $approval_st === 'approved' ) {
            if ( $mode === 'annual_contract' || $pattern === 'recurring' ) {
                $new_proj_obj = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}sgd_projects` WHERE id = %d", $new_pid ) );
                sgd_get_project_recurring_schedules( $new_pid, true, $new_proj_obj );
            } elseif ( $complexity === 'simple' && ! empty( $_POST['seed_default_job01'] ) ) {
                sgd_seed_default_job01_checklist( $new_pid, $target_dt, $user_id, $now );
            }
        }

        $comp_lbl = ( $complexity === 'advanced' ) ? 'Advanced' : 'Simple';
        if ( $approval_st === 'approved' ) {
            sgd_set_flash( 'celebration', "✅ Proyek \"{$proj_name}\" ({$comp_lbl} · {$modes[$mode]['label']}) terdaftar & aktif! Sekarang Anda dapat menambahkan To Do List di dalam proyek ini." );
        } else {
            sgd_set_flash( 'celebration', "📨 Pendaftaran proyek \"{$proj_name}\" ({$comp_lbl}) dikirim untuk persetujuan Direktur. To Do List dapat ditambahkan setelah proyek disetujui." );
        }
        wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'pmo', 'project_id' => $new_pid ], home_url( '/' ) ) );
        exit;
    }

    // 0C. Upgrade / Switch Project Complexity Mode (Simple <-> Advanced, preserving scope approval — Figma 37:331)
    if ( $action === 'sgd_ops_upgrade_project_mode' ) {
        $pid  = (int) ( $_POST['project_id'] ?? 0 );
        $next = sanitize_key( $_POST['complexity_mode'] ?? 'advanced' );
        if ( ! in_array( $next, [ 'simple', 'advanced' ], true ) ) {
            $next = 'advanced';
        }
        if ( $pid > 0 ) {
            $patch = [
                'complexity_mode' => $next,
                'updated_at'      => $now,
            ];
            $cur = $wpdb->get_row( $wpdb->prepare( "SELECT project_mode FROM `{$wpdb->prefix}sgd_projects` WHERE id = %d", $pid ) );
            if ( $cur && in_array( (string) $cur->project_mode, [ 'simple', 'advanced' ], true ) ) {
                $patch['project_mode'] = $next;
            }
            $wpdb->update( $wpdb->prefix . 'sgd_projects', $patch, [ 'id' => $pid ] );
            $lbl = ( $next === 'advanced' ) ? 'Advanced (Proyek Lanjutan)' : 'Simple (Proyek Sederhana)';
            sgd_set_flash( 'celebration', "🔄 Mode proyek diubah menjadi {$lbl}. Otorisasi lingkup tetap berlaku." );
            wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'pmo', 'project_id' => $pid ], home_url( '/' ) ) );
            exit;
        }
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // 0B. Approve / Request Changes on Pending Project Registration (Direktur / Admin)
    if ( $action === 'sgd_ops_approve_project' ) {
        $is_dir_adm = current_user_can( 'administrator' ) || ( function_exists( 'sgd_get_user_role_tier' ) && sgd_get_user_role_tier( $user_id ) === 'direktur' );
        if ( ! $is_dir_adm ) {
            sgd_set_flash( 'error', '⛔ Hanya Direktur atau Administrator yang dapat menyetujui pendaftaran proyek.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }
        $pid = (int) ( $_POST['project_id'] ?? 0 );
        $dec = sanitize_key( $_POST['decision'] ?? 'approved' );
        if ( ! in_array( $dec, [ 'approved', 'changes_requested' ], true ) ) {
            $dec = 'approved';
        }
        $proj = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}sgd_projects` WHERE id = %d", $pid ) );
        if ( $proj ) {
            $wpdb->update( $wpdb->prefix . 'sgd_projects', [
                'approval_status' => $dec,
                'updated_at'      => $now,
            ], [ 'id' => $pid ] );
            if ( $dec === 'approved' ) {
                $p_mode_chk = (string) ( $proj->project_mode ?? 'simple' );
                $p_patt_chk = (string) ( $proj->execution_pattern ?? ( $p_mode_chk === 'annual_contract' ? 'recurring' : 'one_time' ) );
                $p_comp_chk = (string) ( $proj->complexity_mode ?? ( $p_mode_chk === 'advanced' ? 'advanced' : 'simple' ) );
                if ( $p_mode_chk === 'annual_contract' || $p_patt_chk === 'recurring' ) {
                    sgd_get_project_recurring_schedules( $pid, true, $proj );
                } elseif ( $p_comp_chk === 'simple' ) {
                    if ( function_exists( 'sgd_ensure_todo_list_schema' ) ) {
                        sgd_ensure_todo_list_schema();
                    }
                    $t_todo_chk = $wpdb->prefix . 'sgd_todo_list';
                    $existing_c = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$t_todo_chk` WHERE project_id = %d", $pid ) );
                    if ( $existing_c === 0 ) {
                        sgd_seed_default_job01_checklist( $pid, ! empty( $proj->target_date ) ? $proj->target_date : null, $user_id, $now );
                    }
                }
                sgd_set_flash( 'celebration', "✅ Proyek \"{$proj->name}\" disetujui & diaktifkan!" );
            } else {
                sgd_set_flash( 'success', "↩️ Pendaftaran proyek \"{$proj->name}\" dikembalikan ke draf." );
                $redirect_url = function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( 'pmo' ) : home_url( '/?sgd_page=pmo' );
            }
        }
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // 1. Save Checklist Template (Work Setup 04)
    if ( $action === 'sgd_ops_save_checklist_template' ) {
        $name   = sanitize_text_field( wp_unslash( $_POST['template_name'] ?? '' ) );
        $desc   = sanitize_textarea_field( wp_unslash( $_POST['template_desc'] ?? '' ) );
        $reward = max( 0, (int) ( $_POST['default_reward'] ?? 200 ) );
        $raw    = sanitize_textarea_field( wp_unslash( $_POST['template_items'] ?? '' ) );
        $lines  = array_values( array_filter( array_map( 'trim', preg_split( '/\r?\n/', $raw ) ) ) );

        if ( $name === '' || empty( $lines ) ) {
            sgd_set_flash( 'error', '⚠️ Nama templat dan minimal 1 langkah checklist wajib diisi.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }
        $wpdb->insert( $wpdb->prefix . 'sgd_checklist_templates', [
            'name'           => $name,
            'description'    => $desc,
            'default_reward' => $reward,
            'items_json'     => wp_json_encode( $lines ),
            'created_by'     => $user_id,
            'created_at'     => $now,
        ] );
        sgd_set_flash( 'celebration', "✅ Templat checklist \"{$name}\" (" . count( $lines ) . ' langkah) berhasil disimpan!' );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // 2. Delete Checklist Template
    if ( $action === 'sgd_ops_delete_checklist_template' ) {
        $tid = (int) ( $_POST['template_id'] ?? 0 );
        if ( $tid > 0 ) {
            $wpdb->delete( $wpdb->prefix . 'sgd_checklist_templates', [ 'id' => $tid ] );
            sgd_set_flash( 'success', '🗑️ Templat checklist dihapus.' );
        }
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // 3. Apply Checklist Template -> Batch Generate To Do List Tasks (with optional sequential prerequisites!)
    if ( $action === 'sgd_ops_apply_checklist_template' ) {
        $tid         = (int) ( $_POST['template_id'] ?? 0 );
        $project_id  = max( 0, (int) ( $_POST['project_id'] ?? 0 ) );
        $assigned_to = max( 0, (int) ( $_POST['assigned_to'] ?? 0 ) );
        $deadline    = function_exists( 'sgd_sanitize_todo_deadline' ) ? sgd_sanitize_todo_deadline( $_POST['deadline'] ?? '' ) : null;
        $chain_prereq = ! empty( $_POST['chain_prerequisites'] );

        $proj_chk = sgd_validate_registered_project( $project_id );
        if ( empty( $proj_chk['ok'] ) ) {
            sgd_set_flash( 'error', $proj_chk['error'] );
            wp_safe_redirect( sgd_get_portal_url( 'work-setup' ) );
            exit;
        }

        $tpl = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}sgd_checklist_templates` WHERE id = %d", $tid ) );
        if ( ! $tpl ) {
            sgd_set_flash( 'error', '⚠️ Templat checklist tidak ditemukan.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }
        $steps = json_decode( (string) $tpl->items_json, true );
        if ( ! is_array( $steps ) || empty( $steps ) ) {
            sgd_set_flash( 'error', '⚠️ Templat checklist kosong.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }
        if ( function_exists( 'sgd_ensure_todo_list_schema' ) ) {
            sgd_ensure_todo_list_schema();
        }
        if ( $chain_prereq && stripos( (string) $tpl->name, 'JOB-01' ) !== false && count( $steps ) === 5 ) {
            $seeded  = sgd_seed_default_job01_checklist( $project_id, $deadline, $user_id, $now, $assigned_to );
            $created = count( $seeded );
        } else {
            $t_todo  = $wpdb->prefix . 'sgd_todo_list';
            $prev_id = 0;
            $created = 0;
            foreach ( $steps as $step_title ) {
                $st = trim( (string) $step_title );
                if ( $st === '' ) continue;
                $conds = ( $chain_prereq && $prev_id > 0 ) ? [ [
                    'type'        => 'verified_required',
                    'ref_todo_id' => $prev_id,
                    'pic'         => '',
                    'note'        => '',
                    'met'         => false,
                ] ] : [];
                $wpdb->insert( $t_todo, [
                    'title'                        => $st,
                    'project_id'                   => $project_id,
                    'guild_id'                     => 0,
                    'assigned_to'                  => $assigned_to,
                    'reward'                       => (int) $tpl->default_reward,
                    'deadline'                     => $deadline,
                    'is_urgent'                    => 0,
                    'min_level'                    => 1,
                    'status'                       => 'open',
                    'help_status'                  => 'none',
                    'prerequisite_todo_id'         => ( $chain_prereq && $prev_id > 0 ) ? $prev_id : 0,
                    'prerequisite_rule'            => ( $chain_prereq && $prev_id > 0 ) ? 'and:verified_required' : null,
                    'prerequisite_conditions_json' => ! empty( $conds ) ? wp_json_encode( $conds ) : null,
                    'created_by'                   => $user_id,
                    'created_at'                   => $now,
                    'updated_at'                   => $now,
                ] );
                $prev_id = (int) $wpdb->insert_id;
                $created++;
            }
        }
        $chain_msg = $chain_prereq ? ' (berurutan dengan prasyarat otomatis)' : '';
        sgd_set_flash( 'celebration', "✅ {$created} tugas dari templat \"{$tpl->name}\" berhasil dibuat{$chain_msg}!" );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // 4. Update Project v2 Metadata (Mode, Approval, Contract Value, Scope, PIC, Location, Dates)
    if ( $action === 'sgd_ops_update_project_v2' ) {
        $pid   = (int) ( $_POST['project_id'] ?? 0 );
        $mode  = sanitize_key( $_POST['project_mode'] ?? 'simple' );
        $modes = sgd_get_project_modes();
        if ( ! isset( $modes[ $mode ] ) ) $mode = 'simple';
        $comp  = sanitize_key( $_POST['complexity_mode'] ?? '' );
        $appr  = sanitize_key( $_POST['approval_status'] ?? 'approved' );
        if ( ! in_array( $appr, [ 'approved', 'pending_approval', 'changes_requested', 'closed' ], true ) ) $appr = 'approved';
        $val   = max( 0, (int) preg_replace( '/[^0-9]/', '', (string) ( $_POST['contract_value'] ?? '0' ) ) );
        $scope = sanitize_textarea_field( wp_unslash( $_POST['scope_summary'] ?? '' ) );
        $pic   = max( 0, (int) ( $_POST['pic_user_id'] ?? 0 ) );

        if ( $pid > 0 ) {
            $patch = [
                'project_mode'    => $mode,
                'approval_status' => $appr,
                'contract_value'  => $val,
                'scope_summary'   => $scope,
                'pic_user_id'     => $pic,
                'updated_at'      => $now,
            ];
            if ( in_array( $comp, [ 'simple', 'advanced' ], true ) ) {
                $patch['complexity_mode'] = $comp;
                if ( in_array( $mode, [ 'simple', 'advanced' ], true ) ) {
                    $patch['project_mode'] = $comp;
                }
            }
            if ( isset( $_POST['execution_pattern'] ) ) {
                $ep = sanitize_key( $_POST['execution_pattern'] );
                if ( in_array( $ep, [ 'one_time', 'recurring', 'continuous' ], true ) ) {
                    $patch['execution_pattern'] = $ep;
                    if ( $ep === 'recurring' ) {
                        $patch['project_mode'] = 'annual_contract';
                    } elseif ( $ep === 'continuous' ) {
                        $patch['project_mode'] = 'continuous_ops';
                    } elseif ( $patch['project_mode'] === 'annual_contract' || $patch['project_mode'] === 'continuous_ops' ) {
                        $patch['project_mode'] = in_array( $comp, [ 'simple', 'advanced' ], true ) ? $comp : 'simple';
                    }
                }
            }
            if ( isset( $_POST['client_property'] ) ) {
                $cp = sanitize_text_field( wp_unslash( $_POST['client_property'] ) );
                if ( $cp !== '' ) {
                    $patch['client_property'] = $cp;
                    $patch['address']         = $cp;
                }
            }
            if ( isset( $_POST['start_date'] ) && function_exists( 'sgd_sanitize_todo_deadline' ) ) {
                $patch['start_date'] = sgd_sanitize_todo_deadline( $_POST['start_date'] );
            }
            if ( isset( $_POST['target_date'] ) && function_exists( 'sgd_sanitize_todo_deadline' ) ) {
                $patch['target_date'] = sgd_sanitize_todo_deadline( $_POST['target_date'] );
            }
            $wpdb->update( $wpdb->prefix . 'sgd_projects', $patch, [ 'id' => $pid ] );
            sgd_set_flash( 'success', '✅ Pengaturan proyek berhasil diperbarui.' );
        }
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // 5. Submit Scope Change / Closure Request to Management
    if ( $action === 'sgd_ops_create_scope_change' ) {
        $pid   = max( 0, (int) ( $_POST['project_id'] ?? 0 ) );
        $ctype = sanitize_key( $_POST['change_type'] ?? 'scope' );
        if ( ! in_array( $ctype, [ 'scope', 'budget', 'schedule', 'closure' ], true ) ) $ctype = 'scope';
        $title = sanitize_text_field( wp_unslash( $_POST['change_title'] ?? '' ) );
        $reason = sanitize_textarea_field( wp_unslash( $_POST['change_reason'] ?? '' ) );
        $delta = (int) preg_replace( '/[^0-9\-]/', '', (string) ( $_POST['cost_delta'] ?? '0' ) );

        if ( $title === '' ) {
            sgd_set_flash( 'error', '⚠️ Judul perubahan lingkup / pengajuan wajib diisi.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }
        $wpdb->insert( $wpdb->prefix . 'sgd_scope_changes', [
            'project_id'   => $pid,
            'change_type'  => $ctype,
            'title'        => $title,
            'reason'       => $reason,
            'cost_delta'   => $delta,
            'status'       => 'pending',
            'requested_by' => $user_id,
            'created_at'   => $now,
        ] );
        sgd_set_flash( 'celebration', "📨 Pengajuan \"{$title}\" terkirim ke antrean keputusan Management." );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // 6. Management Review Scope Change (Approve / Reject)
    if ( $action === 'sgd_ops_review_scope_change' ) {
        $cid   = (int) ( $_POST['change_id'] ?? 0 );
        $dec   = sanitize_key( $_POST['decision'] ?? 'approved' );
        $notes = sanitize_textarea_field( wp_unslash( $_POST['review_notes'] ?? '' ) );
        if ( ! in_array( $dec, [ 'approved', 'rejected' ], true ) ) $dec = 'approved';

        $chg = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}sgd_scope_changes` WHERE id = %d", $cid ) );
        if ( $chg ) {
            $wpdb->update( $wpdb->prefix . 'sgd_scope_changes', [
                'status'       => $dec,
                'reviewed_by'  => $user_id,
                'review_notes' => $notes,
                'reviewed_at'  => $now,
            ], [ 'id' => $cid ] );
            if ( $dec === 'approved' && $chg->change_type === 'closure' && (int) $chg->project_id > 0 ) {
                $wpdb->update( $wpdb->prefix . 'sgd_projects', [ 'approval_status' => 'closed' ], [ 'id' => (int) $chg->project_id ] );
            }
            $lbl = $dec === 'approved' ? 'DISETUJUI' : 'DITOLAK';
            sgd_set_flash( 'celebration', "✅ Pengajuan \"{$chg->title}\" {$lbl}." );
        }
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // 7. PMO Create Billing Package
    if ( $action === 'sgd_ops_create_billing_package' ) {
        $pid    = max( 0, (int) ( $_POST['project_id'] ?? 0 ) );
        $title  = sanitize_text_field( wp_unslash( $_POST['package_title'] ?? '' ) );
        $amount = max( 0, (int) preg_replace( '/[^0-9]/', '', (string) ( $_POST['package_amount'] ?? '0' ) ) );
        $notes  = sanitize_textarea_field( wp_unslash( $_POST['package_notes'] ?? '' ) );
        $submit_now = ! empty( $_POST['submit_to_finance'] );

        if ( $title === '' || $amount <= 0 ) {
            sgd_set_flash( 'error', '⚠️ Judul paket penagihan dan nominal wajib diisi.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }
        $code = 'PKT-' . date( 'Ym' ) . '-' . strtoupper( wp_generate_password( 4, false, false ) );
        $wpdb->insert( $wpdb->prefix . 'sgd_billing_packages', [
            'project_id'   => $pid,
            'package_code' => $code,
            'title'        => $title,
            'amount'       => $amount,
            'status'       => $submit_now ? 'submitted' : 'draft',
            'notes'        => $notes,
            'created_by'   => $user_id,
            'created_at'   => $now,
        ] );
        $st_msg = $submit_now ? 'dan langsung dikirim ke Finance' : 'sebagai draf';
        sgd_set_flash( 'celebration', "✅ Paket penagihan {$code} (\"{$title}\") dibuat {$st_msg}." );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // 8. PMO Submit Draft Billing Package to Finance
    if ( $action === 'sgd_ops_submit_billing_package' ) {
        $bid = (int) ( $_POST['package_id'] ?? 0 );
        if ( $bid > 0 ) {
            $wpdb->update( $wpdb->prefix . 'sgd_billing_packages', [ 'status' => 'submitted' ], [ 'id' => $bid ] );
            sgd_set_flash( 'success', '📨 Paket penagihan dikirim ke antrean Finance.' );
        }
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // 9. Finance Issue Draft Invoice
    if ( $action === 'sgd_ops_finance_issue_invoice' ) {
        $bid  = (int) ( $_POST['package_id'] ?? 0 );
        $due  = function_exists( 'sgd_sanitize_todo_deadline' ) ? sgd_sanitize_todo_deadline( $_POST['due_date'] ?? '' ) : null;
        if ( ! $due ) {
            $due = date( 'Y-m-d', strtotime( '+14 days', current_time( 'timestamp' ) ) );
        }
        $inv_no = sanitize_text_field( wp_unslash( $_POST['invoice_number'] ?? '' ) );
        if ( $inv_no === '' ) {
            $inv_no = 'INV-SGD-' . date( 'Ym' ) . '-' . str_pad( (string) $bid, 3, '0', STR_PAD_LEFT );
        }
        if ( $bid > 0 ) {
            $wpdb->update( $wpdb->prefix . 'sgd_billing_packages', [
                'status'         => 'invoiced',
                'invoice_number' => $inv_no,
                'due_date'       => $due,
                'reviewed_by'    => $user_id,
                'invoiced_at'    => $now,
            ], [ 'id' => $bid ] );
            sgd_set_flash( 'celebration', "🧾 Invoice {$inv_no} diterbitkan dan masuk ke daftar Piutang (jatuh tempo {$due})." );
        }
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // 10. Finance Return Package to PMO
    if ( $action === 'sgd_ops_finance_return_package' ) {
        $bid   = (int) ( $_POST['package_id'] ?? 0 );
        $notes = sanitize_textarea_field( wp_unslash( $_POST['return_notes'] ?? '' ) );
        if ( $bid > 0 ) {
            $wpdb->update( $wpdb->prefix . 'sgd_billing_packages', [
                'status'      => 'revision_needed',
                'notes'       => $notes !== '' ? $notes : 'Perlu kelengkapan dokumen dari PMO.',
                'reviewed_by' => $user_id,
            ], [ 'id' => $bid ] );
            sgd_set_flash( 'success', '↩️ Paket penagihan dikembalikan ke PMO untuk perbaikan.' );
        }
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // 11. Finance Mark Invoice Paid (Piutang -> Lunas)
    if ( $action === 'sgd_ops_finance_mark_paid' ) {
        $bid = (int) ( $_POST['package_id'] ?? 0 );
        if ( $bid > 0 ) {
            $wpdb->update( $wpdb->prefix . 'sgd_billing_packages', [
                'status'  => 'paid',
                'paid_at' => $now,
            ], [ 'id' => $bid ] );
            sgd_set_flash( 'celebration', '✅ Pembayaran invoice dicatat LUNAS!' );
        }
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // 12. Work Setup: Batch CSV / Spreadsheet Import into To Do List (Figma 61:4843-61:4975)
    if ( $action === 'sgd_ops_import_todo_csv' ) {
        $project_id  = max( 0, (int) ( $_POST['project_id'] ?? 0 ) );
        $assigned_to = max( 0, (int) ( $_POST['assigned_to'] ?? 0 ) );
        $rows_raw    = sanitize_textarea_field( wp_unslash( $_POST['csv_rows'] ?? '' ) );
        $lines       = array_values( array_filter( array_map( 'trim', preg_split( '/\r?\n/', $rows_raw ) ) ) );

        $proj_chk = sgd_validate_registered_project( $project_id );
        if ( empty( $proj_chk['ok'] ) ) {
            sgd_set_flash( 'error', $proj_chk['error'] );
            wp_safe_redirect( sgd_get_portal_url( 'work-setup' ) );
            exit;
        }

        if ( empty( $lines ) ) {
            sgd_set_flash( 'error', '⚠️ Tidak ada baris tugas untuk diimpor.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }
        if ( function_exists( 'sgd_ensure_todo_list_schema' ) ) {
            sgd_ensure_todo_list_schema();
        }
        $t_todo  = $wpdb->prefix . 'sgd_todo_list';
        $created = 0;
        foreach ( $lines as $idx => $line ) {
            $cols = str_getcsv( $line );
            if ( count( $cols ) === 1 && strpos( $line, "\t" ) !== false ) {
                $cols = explode( "\t", $line );
            } elseif ( count( $cols ) === 1 && strpos( $line, ';' ) !== false ) {
                $cols = explode( ';', $line );
            }
            $title = sanitize_text_field( trim( (string) ( $cols[0] ?? '' ) ) );
            if ( $title === '' || ( $idx === 0 && preg_match( '/^(judul|title|nama\s*tugas)/i', $title ) ) ) {
                continue;
            }
            $rwd = isset( $cols[1] ) && is_numeric( trim( $cols[1] ) ) ? max( 0, (int) trim( $cols[1] ) ) : 200;
            $dl  = isset( $cols[2] ) && function_exists( 'sgd_sanitize_todo_deadline' ) ? sgd_sanitize_todo_deadline( trim( $cols[2] ) ) : null;
            $wpdb->insert( $t_todo, [
                'title'       => $title,
                'project_id'  => $project_id,
                'guild_id'    => 0,
                'assigned_to' => $assigned_to,
                'reward'      => $rwd,
                'deadline'    => $dl,
                'is_urgent'   => 0,
                'min_level'   => 1,
                'status'      => 'open',
                'help_status' => 'none',
                'created_by'  => $user_id,
                'created_at'  => $now,
                'updated_at'  => $now,
            ] );
            $created++;
        }
        sgd_set_flash( 'celebration', "✅ {$created} tugas berhasil diimpor ke To Do List!" );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // 13. Save Task Prerequisite Rule — Multi-condition AND / OR (Figma 61:3680, 61:3719, 61:3755)
    if ( $action === 'sgd_ops_save_prerequisite_rule' ) {
        $todo_id     = max( 0, (int) ( $_POST['todo_id'] ?? 0 ) );
        $prereq_id   = max( 0, (int) ( $_POST['prerequisite_todo_id'] ?? 0 ) );
        $logic       = sanitize_key( $_POST['prereq_logic'] ?? 'and' );
        $cond_type   = sanitize_key( $_POST['prereq_type'] ?? 'done_required' );
        $raw_conds   = wp_unslash( $_POST['conditions_json'] ?? '' );
        $valid_types = [ 'done_required', 'verified_required', 'material_ready', 'authorization', 'schedule_ready' ];

        if ( ! in_array( $logic, [ 'and', 'or' ], true ) ) {
            $logic = 'and';
        }
        if ( ! in_array( $cond_type, $valid_types, true ) ) {
            $cond_type = 'done_required';
        }

        if ( function_exists( 'sgd_ensure_todo_list_schema' ) ) {
            sgd_ensure_todo_list_schema();
        }
        $t_todo = $wpdb->prefix . 'sgd_todo_list';
        $target = $wpdb->get_row( $wpdb->prepare( "SELECT id, title, project_id FROM `$t_todo` WHERE id = %d", $todo_id ) );

        if ( ! $target ) {
            sgd_set_flash( 'error', '⚠️ Tugas target tidak ditemukan.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        $clean_conds = [];
        if ( is_string( $raw_conds ) && trim( $raw_conds ) !== '' ) {
            $decoded = json_decode( $raw_conds, true );
            if ( is_array( $decoded ) ) {
                foreach ( $decoded as $c ) {
                    if ( ! is_array( $c ) ) {
                        continue;
                    }
                    $ct = sanitize_key( $c['type'] ?? 'done_required' );
                    if ( ! in_array( $ct, $valid_types, true ) ) {
                        $ct = 'done_required';
                    }
                    $cref = max( 0, (int) ( $c['ref_todo_id'] ?? 0 ) );
                    if ( in_array( $ct, [ 'done_required', 'verified_required' ], true ) ) {
                        if ( $cref <= 0 ) {
                            continue;
                        }
                    } else {
                        $cref = 0;
                    }
                    $clean_conds[] = [
                        'type'        => $ct,
                        'ref_todo_id' => $cref,
                        'pic'         => sanitize_text_field( (string) ( $c['pic'] ?? '' ) ),
                        'note'        => sanitize_text_field( (string) ( $c['note'] ?? '' ) ),
                        'met'         => ! empty( $c['met'] ),
                    ];
                }
            }
        } elseif ( $prereq_id > 0 ) {
            $clean_conds[] = [
                'type'        => in_array( $cond_type, [ 'done_required', 'verified_required' ], true ) ? $cond_type : 'done_required',
                'ref_todo_id' => $prereq_id,
                'pic'         => '',
                'note'        => '',
                'met'         => false,
            ];
        }

        // Validate self-dependency & circular dependencies across all task references
        $ref_ids_to_check = [];
        foreach ( $clean_conds as $cc ) {
            if ( $cc['ref_todo_id'] > 0 ) {
                if ( (int) $cc['ref_todo_id'] === $todo_id ) {
                    sgd_set_flash( 'error', '⚠️ Validasi dependensi: tugas tidak boleh bergantung pada dirinya sendiri.' );
                    wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'pmo', 'project_id' => (int) $target->project_id, 'view' => 'checklist' ], home_url( '/' ) ) );
                    exit;
                }
                $ref_ids_to_check[] = (int) $cc['ref_todo_id'];
            }
        }

        if ( ! empty( $ref_ids_to_check ) ) {
            $proj_rows = (array) $wpdb->get_results( $wpdb->prepare(
                "SELECT id, prerequisite_todo_id, prerequisite_conditions_json FROM `$t_todo` WHERE project_id = %d",
                (int) $target->project_id
            ) );
            $adj = [];
            foreach ( $proj_rows as $pr_row ) {
                $rid = (int) $pr_row->id;
                if ( $rid === $todo_id ) {
                    continue;
                }
                $edges = [];
                if ( ! empty( $pr_row->prerequisite_conditions_json ) && function_exists( 'sgd_parse_todo_prerequisite_conditions' ) ) {
                    $p_meta = sgd_parse_todo_prerequisite_conditions( $pr_row );
                    foreach ( $p_meta['conditions'] as $pm_c ) {
                        if ( ! empty( $pm_c['ref_todo_id'] ) ) {
                            $edges[] = (int) $pm_c['ref_todo_id'];
                        }
                    }
                } elseif ( (int) $pr_row->prerequisite_todo_id > 0 ) {
                    $edges[] = (int) $pr_row->prerequisite_todo_id;
                }
                $adj[ $rid ] = array_values( array_unique( $edges ) );
            }
            $adj[ $todo_id ] = array_values( array_unique( $ref_ids_to_check ) );

            // BFS from every ref_todo_id to verify none can reach $todo_id
            $queue     = $adj[ $todo_id ];
            $visited   = [];
            $has_cycle = false;
            while ( ! empty( $queue ) ) {
                $curr = (int) array_shift( $queue );
                if ( $curr === $todo_id ) {
                    $has_cycle = true;
                    break;
                }
                if ( isset( $visited[ $curr ] ) ) {
                    continue;
                }
                $visited[ $curr ] = true;
                foreach ( ( $adj[ $curr ] ?? [] ) as $nxt ) {
                    if ( ! isset( $visited[ $nxt ] ) ) {
                        $queue[] = (int) $nxt;
                    }
                }
            }
            if ( $has_cycle ) {
                sgd_set_flash( 'error', '⚠️ Validasi dependensi: tugas tidak boleh bergantung pada dirinya sendiri atau membentuk siklus.' );
                wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'pmo', 'project_id' => (int) $target->project_id, 'view' => 'checklist' ], home_url( '/' ) ) );
                exit;
            }
        }

        $first_task_ref = 0;
        foreach ( $clean_conds as $cc ) {
            if ( $cc['ref_todo_id'] > 0 ) {
                $first_task_ref = (int) $cc['ref_todo_id'];
                break;
            }
        }
        $first_type = ! empty( $clean_conds ) ? $clean_conds[0]['type'] : $cond_type;
        $rule_val   = ! empty( $clean_conds ) ? ( $logic . ':' . $first_type ) : null;
        $json_val   = ! empty( $clean_conds ) ? wp_json_encode( $clean_conds ) : null;

        $wpdb->update( $t_todo, [
            'prerequisite_todo_id'         => $first_task_ref,
            'prerequisite_rule'            => $rule_val,
            'prerequisite_conditions_json' => $json_val,
            'updated_at'                   => $now,
        ], [ 'id' => $todo_id ] );

        if ( ! empty( $clean_conds ) ) {
            $mode_lbl = ( $logic === 'or' ) ? 'SALAH SATU (OR)' : 'SEMUA (AND)';
            sgd_set_flash( 'celebration', '✅ Aturan prasyarat (' . count( $clean_conds ) . " kondisi · {$mode_lbl}) untuk \"{$target->title}\" berhasil disimpan." );
        } else {
            sgd_set_flash( 'success', "✅ Prasyarat dihapus — \"{$target->title}\" sekarang langsung siap dikerjakan." );
        }

        $ret = ( $return_page === 'pmo' && (int) $target->project_id > 0 )
            ? add_query_arg( [ 'sgd_page' => 'pmo', 'project_id' => (int) $target->project_id, 'view' => 'checklist' ], home_url( '/' ) )
            : $redirect_url;
        wp_safe_redirect( $ret );
        exit;
    }

    // 14. Assign / Confirm Checklist Task Handoff (Figma 61:3784 — Penugasan dikonfirmasi)
    if ( $action === 'sgd_ops_assign_checklist_task' ) {
        $todo_id     = max( 0, (int) ( $_POST['todo_id'] ?? 0 ) );
        $assigned_to = max( 0, (int) ( $_POST['assigned_to'] ?? 0 ) );
        $rank_letter = sanitize_text_field( wp_unslash( $_POST['rank_letter'] ?? 'E' ) );
        $min_lv      = function_exists( 'sgd_todo_rank_letter_to_level' ) ? sgd_todo_rank_letter_to_level( $rank_letter ) : 1;
        $deadline    = function_exists( 'sgd_sanitize_todo_deadline' ) ? sgd_sanitize_todo_deadline( $_POST['deadline'] ?? '' ) : null;

        if ( function_exists( 'sgd_ensure_todo_list_schema' ) ) {
            sgd_ensure_todo_list_schema();
        }
        $t_todo = $wpdb->prefix . 'sgd_todo_list';
        $target = $wpdb->get_row( $wpdb->prepare( "SELECT id, title, project_id FROM `$t_todo` WHERE id = %d", $todo_id ) );
        if ( ! $target ) {
            sgd_set_flash( 'error', '⚠️ Tugas checklist tidak ditemukan.' );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        $wpdb->update( $t_todo, [
            'assigned_to' => $assigned_to,
            'min_level'   => $min_lv,
            'deadline'    => $deadline,
            'updated_at'  => $now,
        ], [ 'id' => $todo_id ] );

        $pic_u   = $assigned_to > 0 ? get_user_by( 'id', $assigned_to ) : null;
        $pic_lbl = $pic_u ? $pic_u->display_name : 'Semua Tim';
        sgd_set_flash( 'celebration', "✅ Penugasan tercatat: \"{$target->title}\" ditugaskan kepada {$pic_lbl}." );

        $ret = add_query_arg( [
            'sgd_page'    => 'pmo',
            'project_id'  => (int) $target->project_id,
            'view'        => 'assign',
            'assign_todo' => (int) $target->id,
        ], home_url( '/' ) );
        wp_safe_redirect( $ret );
        exit;
    }

    // 15. Save Annual Contract Recurring Work Schedule & Optional Period-Deduplicated Task Generation (Figma 61:4062)
    if ( $action === 'sgd_ops_save_recurring_schedule' ) {
        $project_id    = max( 0, (int) ( $_POST['project_id'] ?? 0 ) );
        $schedule_id   = max( 0, (int) ( $_POST['schedule_id'] ?? 0 ) );
        $schedule_name = sanitize_text_field( wp_unslash( $_POST['schedule_name'] ?? '' ) );
        $template_id   = max( 0, (int) ( $_POST['template_id'] ?? 0 ) );
        $asset_group   = sanitize_text_field( wp_unslash( $_POST['asset_group'] ?? '' ) );
        $frequency     = sanitize_text_field( wp_unslash( $_POST['frequency'] ?? 'Setiap bulan' ) );
        $active_period = sanitize_text_field( wp_unslash( $_POST['active_period'] ?? '' ) );
        $lead_rule     = sanitize_text_field( wp_unslash( $_POST['lead_rule'] ?? '' ) );
        $gen_now       = ! empty( $_POST['generate_occurrence_now'] );

        $proj_chk = sgd_validate_registered_project( $project_id );
        if ( empty( $proj_chk['ok'] ) ) {
            sgd_set_flash( 'error', $proj_chk['error'] );
            wp_safe_redirect( $redirect_url );
            exit;
        }
        if ( $schedule_name === '' ) {
            $schedule_name = 'Preventif — grup bulanan';
        }
        if ( $asset_group === '' ) {
            $asset_group = 'Grup A · aset terpilih';
        }

        $allowed_freqs = [ 'Setiap minggu', 'Setiap 2 minggu', 'Setiap bulan', 'Setiap kuartal', 'Setiap semester', 'Setiap tahun' ];
        if ( ! in_array( $frequency, $allowed_freqs, true ) ) {
            $frequency = 'Setiap bulan';
        }

        $t_chk     = $wpdb->prefix . 'sgd_checklist_templates';
        $tpl_row   = $template_id > 0 ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t_chk` WHERE id = %d", $template_id ) ) : null;
        $tpl_label = $tpl_row ? ( stripos( (string) $tpl_row->name, 'JOB-01' ) !== false ? 'Maintenance AC · Checklist' : (string) $tpl_row->name ) : 'Maintenance AC · Checklist';

        $t_rec = $wpdb->prefix . 'sgd_recurring_schedules';
        $existing_sched = $schedule_id > 0
            ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t_rec` WHERE id = %d AND project_id = %d", $schedule_id, $project_id ) )
            : null;

        $data_row = [
            'project_id'     => $project_id,
            'schedule_name'  => $schedule_name,
            'template_id'    => $tpl_row ? (int) $tpl_row->id : 0,
            'template_label' => $tpl_label,
            'asset_group'    => $asset_group,
            'frequency'      => $frequency,
            'active_period'  => $active_period !== '' ? $active_period : sgd_format_contract_period_str( $proj_chk['project']->start_date ?? '', $proj_chk['project']->target_date ?? '' ),
            'lead_rule'      => $lead_rule !== '' ? $lead_rule : '7 hari sebelum jadwal',
            'status'         => 'active',
            'updated_at'     => $now,
        ];

        if ( $existing_sched ) {
            $wpdb->update( $t_rec, $data_row, [ 'id' => (int) $existing_sched->id ] );
            $saved_sid = (int) $existing_sched->id;
            $prev_gen  = (string) ( $existing_sched->last_generated_period ?? '' );
        } else {
            $data_row['created_by'] = $user_id;
            $data_row['created_at'] = $now;
            $wpdb->insert( $t_rec, $data_row );
            $saved_sid = (int) $wpdb->insert_id;
            $prev_gen  = '';
        }

        // Optional occurrence generation with deduplication by schedule + asset_group + period bucket (Figma 61:4079)
        $gen_msg = '';
        if ( $gen_now && $tpl_row ) {
            $ts_now = current_time( 'timestamp' );
            if ( $frequency === 'Setiap minggu' || $frequency === 'Setiap 2 minggu' ) {
                $bucket = date( 'Y-\WW', $ts_now );
            } elseif ( $frequency === 'Setiap kuartal' ) {
                $bucket = date( 'Y', $ts_now ) . '-Q' . ceil( (int) date( 'n', $ts_now ) / 3 );
            } elseif ( $frequency === 'Setiap semester' ) {
                $bucket = date( 'Y', $ts_now ) . '-H' . ( (int) date( 'n', $ts_now ) <= 6 ? 1 : 2 );
            } elseif ( $frequency === 'Setiap tahun' ) {
                $bucket = date( 'Y', $ts_now );
            } else {
                $bucket = date( 'Y-m', $ts_now );
            }
            $dedup_key = substr( sanitize_title( $asset_group ) . ':' . $bucket, 0, 78 );

            if ( $prev_gen !== '' && $prev_gen === $dedup_key ) {
                $gen_msg = ' Pekerjaan untuk aset & periode ini sudah pernah dibuat (duplikasi dicegah).';
            } else {
                $steps = json_decode( (string) $tpl_row->items_json, true );
                if ( is_array( $steps ) && ! empty( $steps ) ) {
                    if ( stripos( (string) $tpl_row->name, 'JOB-01' ) !== false && count( $steps ) === 5 ) {
                        $seeded  = sgd_seed_default_job01_checklist( $project_id, null, $user_id, $now, 0 );
                        $created = count( $seeded );
                    } else {
                        if ( function_exists( 'sgd_ensure_todo_list_schema' ) ) {
                            sgd_ensure_todo_list_schema();
                        }
                        $t_todo  = $wpdb->prefix . 'sgd_todo_list';
                        $prev_id = 0;
                        $created = 0;
                        foreach ( $steps as $step_title ) {
                            $st = trim( (string) $step_title );
                            if ( $st === '' ) continue;
                            $conds = $prev_id > 0 ? [ [
                                'type'        => 'verified_required',
                                'ref_todo_id' => $prev_id,
                                'pic'         => '',
                                'note'        => '',
                                'met'         => false,
                            ] ] : [];
                            $wpdb->insert( $t_todo, [
                                'title'                        => $st,
                                'project_id'                   => $project_id,
                                'guild_id'                     => 0,
                                'assigned_to'                  => 0,
                                'reward'                       => (int) $tpl_row->default_reward,
                                'deadline'                     => null,
                                'is_urgent'                    => 0,
                                'min_level'                    => 1,
                                'status'                       => 'open',
                                'help_status'                  => 'none',
                                'prerequisite_todo_id'         => $prev_id > 0 ? $prev_id : 0,
                                'prerequisite_rule'            => $prev_id > 0 ? 'and:verified_required' : null,
                                'prerequisite_conditions_json' => ! empty( $conds ) ? wp_json_encode( $conds ) : null,
                                'created_by'                   => $user_id,
                                'created_at'                   => $now,
                                'updated_at'                   => $now,
                            ] );
                            $prev_id = (int) $wpdb->insert_id;
                            $created++;
                        }
                    }
                    $wpdb->update( $t_rec, [ 'last_generated_period' => $dedup_key ], [ 'id' => $saved_sid ] );
                    $gen_msg = " {$created} tugas checklist periode {$bucket} berhasil diterapkan.";
                }
            }
        }

        sgd_set_flash( 'celebration', "✅ Jadwal pekerjaan berulang \"{$schedule_name}\" disimpan.{$gen_msg}" );
        wp_safe_redirect( add_query_arg( [ 'sgd_page' => 'pmo', 'project_id' => $project_id ], home_url( '/' ) ) );
        exit;
    }
}
