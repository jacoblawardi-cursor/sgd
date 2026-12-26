<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! is_user_logged_in() ) {
    echo '<div class="sgd-flash-banner sgd-flash-error">⚠️ Silakan masuk untuk melihat halaman To Do List.</div>';
    return;
}

$current_user_id = get_current_user_id();
$current_user_lv = function_exists( 'sgd_get_todo_user_level' ) ? sgd_get_todo_user_level( $current_user_id ) : 1;
$can_manage      = function_exists( 'sgd_user_can_manage_todo_list' ) ? sgd_user_can_manage_todo_list( $current_user_id ) : current_user_can( 'administrator' );
$all_users       = get_users( [ 'orderby' => 'display_name', 'order' => 'ASC' ] );
$all_projects      = function_exists( 'sgd_get_projects' ) ? sgd_get_projects( false ) : [];
$approved_projects = function_exists( 'sgd_get_approved_projects' ) ? sgd_get_approved_projects() : $all_projects;
$pending_projects  = array_values( array_filter( $all_projects, fn( $p ) => in_array( (string) ( $p->approval_status ?? 'approved' ), [ 'pending_approval', 'changes_requested' ], true ) ) );
$reg_project_url   = add_query_arg( [ 'sgd_page' => 'pmo', 'register_project' => '1' ], home_url( '/' ) ) . '#sgd-register-project';
$projects_by_id    = [];
foreach ( $all_projects as $pr ) {
    $projects_by_id[ (int) $pr->id ] = $pr;
}
$all_guilds      = function_exists( 'sgd_get_guilds' ) ? sgd_get_guilds() : [];
$guilds_by_id    = [];
foreach ( $all_guilds as $gl ) {
    $guilds_by_id[ (int) $gl->id ] = $gl;
}
$todo_items      = function_exists( 'sgd_get_todo_list_items' ) ? sgd_get_todo_list_items() : [];

// Optional edit target (?edit_todo=ID) or preselected project (?project_id=ID) for Director / Manager / Admin
$edit_todo_id      = $can_manage ? (int) ( $_GET['edit_todo'] ?? 0 ) : 0;
$preselect_proj_id = $can_manage ? (int) ( $_GET['project_id'] ?? 0 ) : 0;
$edit_item         = null;
if ( $edit_todo_id > 0 ) {
    foreach ( $todo_items as $ti ) {
        if ( (int) $ti->id === $edit_todo_id ) {
            $edit_item = $ti;
            break;
        }
    }
}

$open_cnt    = 0;
$pending_cnt = 0;
$closed_cnt  = 0;
$sos_cnt     = 0;
$mine_cnt    = 0;
$overdue_cnt = 0;
$urgent_cnt  = 0;
foreach ( $todo_items as $ti ) {
    $ti_st = (string) ( $ti->status ?? 'open' );
    if ( $ti_st === 'closed' ) {
        $closed_cnt++;
    } elseif ( $ti_st === 'pending_verification' ) {
        $pending_cnt++;
    } else {
        $open_cnt++;
    }
    if ( $ti_st === 'blocked' || ( in_array( $ti_st, [ 'open', 'needs_revision' ], true ) && $ti->help_status === 'requested' ) ) {
        $sos_cnt++;
    }
    if ( ! empty( $ti->is_urgent ) ) {
        $urgent_cnt++;
    }
    $guild_ok_cnt = function_exists( 'sgd_user_matches_todo_guild' ) ? sgd_user_matches_todo_guild( $ti->guild_id ?? 0, $current_user_id ) : true;
    if ( (int) $ti->assigned_to === $current_user_id || ( ( ! empty( $ti->is_urgent ) || (int) $ti->assigned_to === 0 ) && $guild_ok_cnt ) ) {
        $mine_cnt++;
    }
    if ( in_array( $ti_st, [ 'open', 'needs_revision' ], true ) ) {
        $dl_chk = function_exists( 'sgd_get_todo_deadline_meta' ) ? sgd_get_todo_deadline_meta( $ti->deadline ?? '', $ti->status ) : [ 'is_overdue' => false ];
        if ( ! empty( $dl_chk['is_overdue'] ) ) {
            $overdue_cnt++;
        }
    }
}

// Also include submitted Daily Tasks (wp_sgd_tasks) waiting for supervisor verification so Manager/Direktur can verify everything in one place
global $wpdb;
$table_daily_tasks   = $wpdb->prefix . 'sgd_tasks';
$pending_daily_verif = [];
if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_daily_tasks'" ) === $table_daily_tasks ) {
    if ( $can_manage ) {
        $pending_daily_verif = (array) $wpdb->get_results(
            "SELECT * FROM `$table_daily_tasks`
             WHERE type = 'daily' AND status IN ('submitted', 'pending_verification')
             ORDER BY completed_time DESC, id DESC"
        );
    } else {
        $pending_daily_verif = (array) $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM `$table_daily_tasks`
             WHERE type = 'daily' AND status IN ('submitted', 'pending_verification')
               AND (completed_by = %d OR assigned_to = %d)
             ORDER BY completed_time DESC, id DESC",
            $current_user_id,
            $current_user_id
        ) );
    }
    $pending_cnt += count( $pending_daily_verif );
}
$pending_dq_cat_verif = ( $can_manage && function_exists( 'sgd_get_pending_daily_quest_entries' ) )
    ? sgd_get_pending_daily_quest_entries( 20 )
    : [];
$dq_cat_labels_todo = function_exists( 'sgd_get_daily_quest_categories' ) ? sgd_get_daily_quest_categories() : [];
$dq_nonce_todo      = wp_create_nonce( 'sgd_dq_action' );
$pending_cnt       += count( $pending_dq_cat_verif );
$total_todo_rows    = count( $todo_items ) + count( $pending_daily_verif ) + count( $pending_dq_cat_verif );

$todo_nonce = wp_create_nonce( 'sgd_todo_list_action' );
$todo_url   = function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( 'todo-list' ) : home_url( '/?sgd_page=todo-list' );
$task_url   = function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( 'task' ) : home_url( '/?sgd_page=task' );
$allowed_todo_filters = [ 'open', 'pending', 'all', 'closed', 'mine', 'urgent', 'overdue', 'sos' ];
$req_filter = sanitize_key( $_GET['filter'] ?? 'open' );
$initial_todo_filter = in_array( $req_filter, $allowed_todo_filters, true ) ? $req_filter : 'open';
$ico_todo = function_exists( 'sgd_figma_icon' ) ? 'sgd_figma_icon' : null;
?>

<div class="sgd-todo-page-wrap">

    <!-- PAGE HEADER (FIGMA 61:2173 ANTREAN VERIFIKASI & TO DO LIST) -->
    <div class="sgd-todo-header">
        <div>
            <h1 class="sgd-todo-heading"><?php echo $initial_todo_filter === 'pending' ? 'Antrean Verifikasi' : 'To Do List'; ?></h1>
            <p class="sgd-todo-sub">
                <?php if ( $can_manage ): ?>
                    Kelola tugas tim, tinjau bukti penyelesaian, dan tindaklanjuti kendala lapangan.
                <?php else: ?>
                    Daftar tugas operasional tim. Jika mengalami kendala pada tugas aktif, kirim permintaan bantuan ke supervisor.
                <?php endif; ?>
            </p>
        </div>

        <div class="sgd-todo-header-actions">
            <?php if ( $sos_cnt > 0 ): ?>
                <span class="sgd-fig-pill is-red"><span class="sgd-fig-dot"></span> <?php echo (int) $sos_cnt; ?> Kendala Aktif</span>
            <?php endif; ?>
            <a href="<?php echo esc_url( $task_url ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">
                <?php echo $ico_todo ? $ico_todo( 'tasks', 15 ) : '📌'; ?> Tugas Saya
            </a>
            <?php if ( $can_manage ): ?>
                <a href="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">
                    <?php echo $ico_todo ? $ico_todo( 'project', 15 ) : '🏗️'; ?> Portofolio Proyek
                </a>
                <a href="<?php echo esc_url( sgd_get_portal_url( 'work-setup' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">
                    <?php echo $ico_todo ? $ico_todo( 'doc', 15 ) : '📋'; ?> Templat &amp; Impor
                </a>
                <button type="button"
                        class="sgd-btn sgd-btn-sm sgd-fig-btn-primary"
                        id="sgd-todo-toggle-form-btn"
                        onclick="(function(){var p=document.getElementById('sgd-todo-editor-panel');if(!p)return;p.style.display=(p.style.display==='none'?'':'none');})();">
                    <?php echo $edit_item ? 'Edit Tugas #' . (int) $edit_item->id : '+ Buat Tugas'; ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- ADD / EDIT FORM (DIRECTOR, MANAGER & ADMIN ONLY — SGD IDENTITY THEME) -->
    <?php if ( $can_manage ): ?>
        <div class="sgd-todo-editor-panel sgd-add-task-sgd-theme" id="sgd-todo-editor-panel" style="<?php echo ( $edit_item || $preselect_proj_id > 0 || empty( $todo_items ) ) ? '' : 'display:none;'; ?>">
            <div class="sgd-todo-editor-head">
                <strong><?php echo $edit_item ? '✏️ Edit To Do #' . (int) $edit_item->id : '➕ Tambah To Do Baru'; ?></strong>
                <?php if ( $edit_item ): ?>
                    <a href="<?php echo esc_url( $todo_url ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">✕ Batal Edit</a>
                <?php endif; ?>
            </div>

            <?php if ( empty( $approved_projects ) ): ?>
                <div class="sgd-fig-card" style="padding:18px 16px; display:flex; flex-direction:column; gap:10px; border-left:3px solid var(--fig-amber-ink);">
                    <span class="sgd-fig-pill is-amber" style="align-self:flex-start;">Prasyarat Pembuatan Tugas</span>
                    <div>
                        <strong style="display:block; font-size:15px; color:var(--fig-ink);">Daftarkan &amp; setujui proyek terlebih dahulu</strong>
                        <p style="margin:4px 0 0; font-size:13px; color:var(--fig-muted);">
                            Sesuai alur SGD, Manager dan Direktur wajib mendaftarkan proyek (dan disetujui Direktur) sebelum dapat membuat tugas baru.
                            <?php if ( ! empty( $pending_projects ) ): ?>
                                Saat ini ada <strong><?php echo count( $pending_projects ); ?> proyek</strong> menunggu persetujuan Direktur.
                            <?php endif; ?>
                        </p>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <a href="<?php echo esc_url( $reg_project_url ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">+ Daftar Proyek / Operasi</a>
                        <?php if ( ! empty( $pending_projects ) ): ?>
                            <a href="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">Lihat Persetujuan Proyek</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php else: ?>
            <?php if ( ! empty( $pending_projects ) ): ?>
                <div style="margin-bottom:10px; padding:8px 12px; border-radius:10px; background:var(--fig-amber-soft); border:1px solid var(--fig-border); font-size:12px; color:var(--fig-amber-ink); display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                    <span>⏳ Ada <strong><?php echo count( $pending_projects ); ?> proyek</strong> menunggu persetujuan Direktur sebelum dapat dipilih.</span>
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" style="color:var(--fig-forest); font-weight:700; text-decoration:none;">Buka Persetujuan ›</a>
                </div>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url( $todo_url ); ?>">
                <input type="hidden" name="sgd_action" value="sgd_todo_save">
                <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                <?php if ( $edit_item ): ?>
                    <input type="hidden" name="todo_id" value="<?php echo (int) $edit_item->id; ?>">
                <?php endif; ?>

                <div class="sgd-todo-form-grid">
                    <div class="sgd-form-group sgd-todo-col-title">
                        <label class="sgd-form-label" for="sgd-todo-title">Title (Judul Tugas) *</label>
                        <input type="text"
                               id="sgd-todo-title"
                               name="title"
                               class="sgd-form-input"
                               placeholder="Contoh: Cek panel distribusi lantai 2 & foto kondisi kabel"
                               value="<?php echo esc_attr( $edit_item ? $edit_item->title : '' ); ?>"
                               required
                               maxlength="255">
                    </div>

                    <div class="sgd-form-group sgd-todo-col-project">
                        <label class="sgd-form-label" for="sgd-todo-project">
                            Project (Proyek Terdaftar) * <a href="<?php echo esc_url( $reg_project_url ); ?>" style="font-weight:700; color:var(--fig-forest); margin-left:4px;">+ Daftar baru</a>
                        </label>
                        <select id="sgd-todo-project" name="project_id" class="sgd-form-select" required>
                            <option value="">— Pilih Proyek Terdaftar * —</option>
                            <?php
                            $sel_proj_val = $edit_item ? (int) ( $edit_item->project_id ?? 0 ) : $preselect_proj_id;
                            foreach ( $approved_projects as $pr ):
                            ?>
                                <option value="<?php echo (int) $pr->id; ?>" <?php selected( $sel_proj_val, (int) $pr->id ); ?>>
                                    🏗️ <?php echo esc_html( $pr->name . ( ( (string) ( $pr->complexity_mode ?? 'simple' ) ) === 'advanced' ? ' [Advanced]' : ' [Simple]' ) ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="sgd-form-group sgd-todo-col-guild">
                        <label class="sgd-form-label" for="sgd-todo-guild">🛡️ Guild Limit (Batas Guild)</label>
                        <select id="sgd-todo-guild" name="guild_id" class="sgd-form-select">
                            <option value="0" <?php selected( $edit_item ? (int) ( $edit_item->guild_id ?? 0 ) : 0, 0 ); ?>>🌐 Semua Guild (Tanpa Batas)</option>
                            <?php foreach ( $all_guilds as $gl ): ?>
                                <option value="<?php echo (int) $gl->id; ?>" <?php selected( $edit_item ? (int) ( $edit_item->guild_id ?? 0 ) : 0, (int) $gl->id ); ?>>
                                    <?php echo esc_html( ( $gl->icon ?: '🛡️' ) . ' ' . $gl->title ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label" for="sgd-todo-assigned">Assigned To</label>
                        <select id="sgd-todo-assigned" name="assigned_to" class="sgd-form-select">
                            <option value="0" <?php selected( $edit_item ? (int) $edit_item->assigned_to : 0, 0 ); ?>>🌐 All Heroes</option>
                            <?php foreach ( $all_users as $u ):
                                $u_tier = function_exists( 'sgd_get_user_role_tier' ) ? ucfirst( sgd_get_user_role_tier( $u->ID ) ) : 'Staff';
                            ?>
                                <option value="<?php echo (int) $u->ID; ?>" <?php selected( $edit_item ? (int) $edit_item->assigned_to : 0, (int) $u->ID ); ?>>
                                    👤 <?php echo esc_html( $u->display_name . ' [' . $u_tier . ']' ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php
                        $edit_dl_raw = ( $edit_item && ! empty( $edit_item->deadline ) && $edit_item->deadline !== '0000-00-00' ) ? $edit_item->deadline : '';
                        $edit_dl_fmt = '';
                        if ( $edit_dl_raw !== '' && function_exists( 'sgd_get_todo_deadline_meta' ) ) {
                            $edit_dl_meta = sgd_get_todo_deadline_meta( $edit_dl_raw, 'open' );
                            $edit_dl_fmt  = (string) ( $edit_dl_meta['formatted'] ?? '' );
                        }
                    ?>
                    <div class="sgd-form-group sgd-datepicker-field">
                        <label class="sgd-form-label" for="sgd-todo-deadline-trigger">Deadline</label>
                        <div class="sgd-datepicker-wrap" id="sgd-todo-datepicker">
                            <input type="hidden"
                                   id="sgd-todo-deadline"
                                   name="deadline"
                                   value="<?php echo esc_attr( $edit_dl_raw ); ?>">
                            <button type="button"
                                    id="sgd-todo-deadline-trigger"
                                    class="sgd-form-input sgd-datepicker-trigger <?php echo $edit_dl_raw !== '' ? 'has-value' : ''; ?>"
                                    aria-haspopup="dialog"
                                    aria-expanded="false">
                                <span class="sgd-dp-icon">📅</span>
                                <span class="sgd-dp-text" id="sgd-todo-deadline-text">
                                    <?php echo $edit_dl_fmt !== '' ? esc_html( $edit_dl_fmt ) : 'Pilih tanggal...'; ?>
                                </span>
                                <span class="sgd-dp-caret">▾</span>
                            </button>
                            <button type="button"
                                    id="sgd-todo-deadline-clear"
                                    class="sgd-dp-clear-btn"
                                    title="Hapus deadline"
                                    aria-label="Hapus deadline"
                                    style="<?php echo $edit_dl_raw !== '' ? '' : 'display:none;'; ?>">&times;</button>

                            <div class="sgd-cal-popover" id="sgd-todo-cal-popover" role="dialog" aria-label="Pilih tanggal deadline">
                                <div class="sgd-cal-quick-row">
                                    <button type="button" class="sgd-cal-quick-btn" data-offset="0">Hari Ini</button>
                                    <button type="button" class="sgd-cal-quick-btn" data-offset="1">Besok</button>
                                    <button type="button" class="sgd-cal-quick-btn" data-offset="3">+3 Hari</button>
                                    <button type="button" class="sgd-cal-quick-btn" data-offset="7">+7 Hari</button>
                                </div>
                                <div class="sgd-cal-header">
                                    <button type="button" class="sgd-cal-nav-btn" id="sgd-cal-prev" aria-label="Bulan sebelumnya">‹</button>
                                    <strong class="sgd-cal-month-label" id="sgd-cal-month-label"></strong>
                                    <button type="button" class="sgd-cal-nav-btn" id="sgd-cal-next" aria-label="Bulan berikutnya">›</button>
                                </div>
                                <div class="sgd-cal-weekdays">
                                    <span>Sen</span><span>Sel</span><span>Rab</span><span>Kam</span><span>Jum</span><span>Sab</span><span>Min</span>
                                </div>
                                <div class="sgd-cal-days" id="sgd-cal-days"></div>
                                <div class="sgd-cal-footer">
                                    <button type="button" class="sgd-cal-foot-btn is-clear" id="sgd-cal-clear-btn">✕ Kosongkan</button>
                                    <button type="button" class="sgd-cal-foot-btn" id="sgd-cal-close-btn">Tutup</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label" for="sgd-todo-reward">Reward (💎)</label>
                        <input type="number"
                               id="sgd-todo-reward"
                               name="reward"
                               class="sgd-form-input"
                               min="0"
                               step="50"
                               value="<?php echo esc_attr( $edit_item ? (int) $edit_item->reward : 200 ); ?>"
                               required>
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label" for="sgd-todo-status">Status</label>
                        <select id="sgd-todo-status" name="status" class="sgd-form-select">
                            <option value="open" <?php selected( $edit_item ? $edit_item->status : 'open', 'open' ); ?>>🟢 Open</option>
                            <option value="closed" <?php selected( $edit_item ? $edit_item->status : 'open', 'closed' ); ?>>⚪ Closed</option>
                        </select>
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label" for="sgd-todo-prereq">🔗 Prasyarat Tugas (Dependensi)</label>
                        <select id="sgd-todo-prereq" name="prerequisite_todo_id" class="sgd-form-select">
                            <option value="0" <?php selected( $edit_item ? (int) ( $edit_item->prerequisite_todo_id ?? 0 ) : 0, 0 ); ?>>Tanpa prasyarat</option>
                            <?php foreach ( $todo_items as $pr_opt ):
                                if ( $edit_item && (int) $pr_opt->id === (int) $edit_item->id ) continue;
                            ?>
                                <option value="<?php echo (int) $pr_opt->id; ?>" <?php selected( $edit_item ? (int) ( $edit_item->prerequisite_todo_id ?? 0 ) : 0, (int) $pr_opt->id ); ?>>
                                    #<?php echo (int) $pr_opt->id . ' · ' . esc_html( mb_strimwidth( $pr_opt->title, 0, 48, '…' ) ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- URGENT QUEST TOGGLE & MINIMUM LEVEL LIMIT -->
                <?php
                    $edit_is_urgent = $edit_item ? ! empty( $edit_item->is_urgent ) : false;
                    $edit_min_level = $edit_item ? max( 1, (int) ( $edit_item->min_level ?? 1 ) ) : 1;
                ?>
                <div class="sgd-todo-urgent-box <?php echo $edit_is_urgent ? 'is-active' : ''; ?>" id="sgd-todo-urgent-box">
                    <label class="sgd-todo-urgent-switch">
                        <input type="checkbox"
                               id="sgd-todo-is-urgent"
                               name="is_urgent"
                               value="1"
                               <?php checked( $edit_is_urgent ); ?>>
                        <span class="sgd-todo-switch-slider" aria-hidden="true"></span>
                        <span class="sgd-todo-urgent-switch-text">
                            <strong>⚡ Urgent Quest</strong>
                            <small>Dapat dibaca &amp; diselesaikan oleh <strong>siapa saja</strong> yang memenuhi batas level minimum.</small>
                        </span>
                    </label>

                    <div class="sgd-todo-min-level-wrap" id="sgd-todo-min-level-wrap" style="<?php echo $edit_is_urgent ? '' : 'display:none;'; ?>">
                        <label class="sgd-form-label" for="sgd-todo-min-level" style="margin-bottom:4px;">🔒 Minimum Level Limit</label>
                        <div class="sgd-todo-min-level-controls">
                            <input type="number"
                                   id="sgd-todo-min-level"
                                   name="min_level"
                                   class="sgd-form-input sgd-todo-min-level-input"
                                   min="1"
                                   max="60"
                                   value="<?php echo (int) $edit_min_level; ?>">
                            <div class="sgd-todo-lv-presets">
                                <button type="button" class="sgd-preset-pill" data-lv="1">Lv.1</button>
                                <button type="button" class="sgd-preset-pill" data-lv="5">Lv.5</button>
                                <button type="button" class="sgd-preset-pill" data-lv="10">Lv.10</button>
                                <button type="button" class="sgd-preset-pill" data-lv="15">Lv.15</button>
                                <button type="button" class="sgd-preset-pill" data-lv="20">Lv.20</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="sgd-todo-form-footer">
                    <span class="sgd-excel-hint">ℹ️ Teknisi dapat melihat daftar ini dan menekan <strong>Ask for Help</strong> (Help Beacon) jika butuh bantuan.</span>
                    <div style="display:flex; gap:8px;">
                        <?php if ( $edit_item ): ?>
                            <a href="<?php echo esc_url( $todo_url ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">Batal</a>
                        <?php else: ?>
                            <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" onclick="document.getElementById('sgd-todo-editor-panel').style.display='none';">Batal</button>
                        <?php endif; ?>
                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">
                            <?php echo $edit_item ? '💾 Simpan Perubahan' : '✅ Tambah ke To Do List'; ?>
                        </button>
                    </div>
                </div>
            </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- SEGMENTED QUICK SWITCH (FIGMA 61:2173 / 61:2950 — AKTIF / VERIFIKASI / KENDALA) -->
    <?php if ( $can_manage ): ?>
        <div class="sgd-fig-seg-switch sgd-fig-seg-3" id="sgd-todo-seg-switch">
            <button type="button" class="sgd-fig-seg-btn <?php echo ( $initial_todo_filter !== 'pending' && $initial_todo_filter !== 'sos' ) ? 'is-active' : ''; ?>" data-seg-filter="open">
                Aktif (<?php echo (int) $open_cnt; ?>)
            </button>
            <button type="button" class="sgd-fig-seg-btn <?php echo $initial_todo_filter === 'pending' ? 'is-active' : ''; ?>" data-seg-filter="pending">
                Verifikasi (<?php echo (int) $pending_cnt; ?>)
            </button>
            <button type="button" class="sgd-fig-seg-btn <?php echo $initial_todo_filter === 'sos' ? 'is-active' : ''; ?>" data-seg-filter="sos">
                Kendala (<?php echo (int) $sos_cnt; ?>)
            </button>
        </div>
    <?php endif; ?>

    <!-- FILTER BAR & LIVE SEARCH -->
    <div class="sgd-todo-toolbar">
        <div class="sgd-todo-filter-pills" id="sgd-todo-filter-pills">
            <button type="button" class="sgd-todo-pill <?php echo $initial_todo_filter === 'open' ? 'is-active' : ''; ?>" data-filter="open">
                Aktif <span><?php echo (int) $open_cnt; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill <?php echo $initial_todo_filter === 'pending' ? 'is-active' : ''; ?> <?php echo $pending_cnt > 0 ? 'is-pending-pill' : ''; ?>" data-filter="pending">
                Verifikasi <span><?php echo (int) $pending_cnt; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill <?php echo $initial_todo_filter === 'all' ? 'is-active' : ''; ?>" data-filter="all">
                Semua <span><?php echo (int) $total_todo_rows; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill <?php echo $initial_todo_filter === 'closed' ? 'is-active' : ''; ?>" data-filter="closed">
                Selesai <span><?php echo (int) $closed_cnt; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill <?php echo $initial_todo_filter === 'mine' ? 'is-active' : ''; ?>" data-filter="mine">
                Tugas Saya <span><?php echo (int) $mine_cnt; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill <?php echo $initial_todo_filter === 'urgent' ? 'is-active' : ''; ?> <?php echo $urgent_cnt > 0 ? 'has-sos' : ''; ?>" data-filter="urgent">
                Mendesak <span><?php echo (int) $urgent_cnt; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill <?php echo $initial_todo_filter === 'overdue' ? 'is-active' : ''; ?> <?php echo $overdue_cnt > 0 ? 'has-sos' : ''; ?>" data-filter="overdue">
                Terlambat <span><?php echo (int) $overdue_cnt; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill <?php echo $initial_todo_filter === 'sos' ? 'is-active' : ''; ?> <?php echo $sos_cnt > 0 ? 'has-sos' : ''; ?>" data-filter="sos">
                Kendala <span><?php echo (int) $sos_cnt; ?></span>
            </button>
        </div>

        <div class="sgd-todo-search-controls">
            <?php if ( ! empty( $all_projects ) ): ?>
                <select id="sgd-todo-project-filter" class="sgd-todo-search-input sgd-todo-project-filter" title="Filter berdasarkan Proyek">
                    <option value="">🏗️ Semua Proyek</option>
                    <option value="0">🏢 Umum / Tanpa Proyek</option>
                    <?php foreach ( $all_projects as $pr ): ?>
                        <option value="<?php echo (int) $pr->id; ?>">🏗️ <?php echo esc_html( $pr->name ); ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <?php if ( ! empty( $all_guilds ) ): ?>
                <select id="sgd-todo-guild-filter" class="sgd-todo-search-input sgd-todo-guild-filter" title="Filter berdasarkan Guild">
                    <option value="">🛡️ Semua Guild</option>
                    <option value="0">🌐 Tanpa Batas Guild</option>
                    <?php foreach ( $all_guilds as $gl ): ?>
                        <option value="<?php echo (int) $gl->id; ?>"><?php echo esc_html( ( $gl->icon ?: '🛡️' ) . ' ' . $gl->title ); ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <input type="text"
                   id="sgd-todo-search"
                   class="sgd-todo-search-input"
                   placeholder="🔍 Cari judul, proyek, guild, atau assignee..."
                   autocomplete="off">
        </div>
    </div>

    <!-- CLEAN TABLE CARD (MATCHING ALL ACTIVE & HISTORICAL QUESTS STYLE) -->
    <div class="sgd-todo-table-card">
        <table class="sgd-todo-table" id="sgd-todo-table">
            <thead>
                <tr>
                    <th>TITLE</th>
                    <th>PROJECT</th>
                    <th>ASSIGNED TO</th>
                    <th>DEADLINE</th>
                    <th>REWARD</th>
                    <th>STATUS</th>
                    <th>HELP BEACON</th>
                    <th style="text-align:right;">ACTIONS</th>
                </tr>
            </thead>
            <tbody>
                <?php if ( empty( $todo_items ) && empty( $pending_daily_verif ) && empty( $pending_dq_cat_verif ) ): ?>
                    <tr class="sgd-todo-empty-row">
                        <td colspan="8">
                            <div class="sgd-todo-empty">
                                <span style="font-size:32px; display:block; margin-bottom:6px;">📋</span>
                                <strong>Belum ada item di To Do List.</strong>
                                <p><?php echo $can_manage ? 'Gunakan form di atas untuk menambahkan tugas pertama.' : 'Belum ada tugas yang ditambahkan oleh Direktur atau Manager.'; ?></p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ( $pending_dq_cat_verif as $dqe ):
                        $dqe_u     = get_user_by( 'id', (int) $dqe->user_id );
                        $dqe_uname = $dqe_u ? $dqe_u->display_name : 'Teknisi';
                        $dqe_cat   = $dq_cat_labels_todo[ $dqe->category_key ]['label'] ?? ucfirst( $dqe->category_key );
                        $dqe_proof = trim( (string) ( $dqe->proof_photo_url ?? '' ) );
                        $dqe_at    = ( ! empty( $dqe->created_at ) && function_exists( 'sgd_format_todo_completed_at' ) ) ? sgd_format_todo_completed_at( $dqe->created_at ) : '';
                        $dqe_search = strtolower( $dqe_cat . ' daily quest ' . $dqe_uname . ' ' . $dqe->description . ' ' . ( $dqe->related_task_label ?? '' ) );
                    ?>
                        <tr class="sgd-todo-row"
                            data-status="pending"
                            data-mine="0"
                            data-urgent="0"
                            data-project="0"
                            data-guild="0"
                            data-overdue="0"
                            data-sos="0"
                            data-search="<?php echo esc_attr( $dqe_search ); ?>">
                            <td class="sgd-todo-cell-title">
                                <div class="sgd-todo-title-wrap">
                                    <div class="sgd-todo-badges-row">
                                        <span class="sgd-fig-pill is-amber">⭐ Daily Quest · <?php echo esc_html( $dqe_cat ); ?></span>
                                    </div>
                                    <div class="sgd-todo-title-text"><?php echo esc_html( $dqe_cat . ' — ' . $dqe->description ); ?></div>
                                    <div class="sgd-todo-proof-summary is-compact">
                                        <?php if ( $dqe_proof !== '' ): ?>
                                            <button type="button"
                                                    class="sgd-todo-proof-thumb-btn sgd-todo-proof-lightbox-trigger"
                                                    data-proof-src="<?php echo esc_url( $dqe_proof ); ?>"
                                                    data-proof-title="<?php echo esc_attr( 'Daily Quest · ' . $dqe_cat ); ?>"
                                                    data-proof-by="<?php echo esc_attr( $dqe_uname ); ?>"
                                                    data-proof-at="<?php echo esc_attr( $dqe_at ); ?>"
                                                    data-proof-comment="<?php echo esc_attr( $dqe->description ); ?>">
                                                <img src="<?php echo esc_url( $dqe_proof ); ?>" alt="Bukti Daily Quest" class="sgd-todo-proof-thumb" loading="lazy">
                                            </button>
                                        <?php endif; ?>
                                        <div class="sgd-todo-proof-details">
                                            <div class="sgd-todo-finished-by" style="margin-top:0;">
                                                📤 Dilaporkan oleh <strong><?php echo esc_html( $dqe_uname ); ?></strong><?php if ( $dqe_at !== '' ): ?> <span class="sgd-todo-finished-at">· <?php echo esc_html( $dqe_at ); ?></span><?php endif; ?>
                                            </div>
                                            <?php if ( ! empty( $dqe->related_task_label ) ): ?>
                                                <div class="sgd-todo-proof-comment">🔗 Tugas terkait: <?php echo esc_html( $dqe->related_task_label ); ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td><span class="sgd-todo-project-pill">⭐ Daily Quest (4/7)</span></td>
                            <td><span class="sgd-todo-assignee-pill">👤 <?php echo esc_html( $dqe_uname ); ?></span></td>
                            <td><span class="sgd-todo-deadline-pill tone-done">📅 <?php echo esc_html( date_i18n( 'd M Y', strtotime( $dqe->activity_date ) ) ); ?></span></td>
                            <td class="sgd-todo-cell-reward">+1/4 Daily</td>
                            <td><span class="sgd-todo-status-badge is-pending">⏳ VERIFIKASI</span></td>
                            <td class="sgd-todo-cell-beacon"><span class="sgd-todo-beacon is-none">None</span></td>
                            <td style="text-align:right; white-space:nowrap;">
                                <div class="sgd-todo-actions">
                                    <form method="post" action="<?php echo esc_url( $todo_url ); ?>" style="display:inline;">
                                        <input type="hidden" name="sgd_action" value="sgd_dq_verify_entry">
                                        <input type="hidden" name="sgd_dq_nonce" value="<?php echo esc_attr( $dq_nonce_todo ); ?>">
                                        <input type="hidden" name="return_page" value="todo-list">
                                        <input type="hidden" name="entry_id" value="<?php echo (int) $dqe->id; ?>">
                                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">✅ Verifikasi</button>
                                    </form>
                                    <a href="<?php echo esc_url( sgd_get_portal_url( 'daily' ) . '#sgd-dq-supervisor-queue' ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">
                                        🔍 Tinjau / Revisi
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php foreach ( $pending_daily_verif as $pdt ):
                        $pdt_asgn_u  = ( (int) ( $pdt->assigned_to ?? 0 ) > 0 ) ? get_user_by( 'id', (int) $pdt->assigned_to ) : null;
                        $pdt_comp_u  = ( (int) ( $pdt->completed_by ?? 0 ) > 0 ) ? get_user_by( 'id', (int) $pdt->completed_by ) : $pdt_asgn_u;
                        $pdt_at_fmt  = ( ! empty( $pdt->completed_time ) && function_exists( 'sgd_format_todo_completed_at' ) ) ? sgd_format_todo_completed_at( $pdt->completed_time ) : '';
                        $pdt_proof   = trim( (string) ( $pdt->proof_image_url ?? '' ) );
                        $pdt_notes   = trim( (string) ( $pdt->proof_notes ?? '' ) );
                        $pdt_xp      = ! empty( $pdt->reward_xp ) ? (int) $pdt->reward_xp : ( ! empty( $pdt->reward_diamonds ) ? (int) $pdt->reward_diamonds : 200 );
                        $pdt_mine    = ( (int) ( $pdt->assigned_to ?? 0 ) === $current_user_id || (int) ( $pdt->completed_by ?? 0 ) === $current_user_id );
                        $pdt_dl_meta = ( ! empty( $pdt->scheduled_date ) && $pdt->scheduled_date !== '0000-00-00' && function_exists( 'sgd_get_todo_deadline_meta' ) )
                            ? sgd_get_todo_deadline_meta( $pdt->scheduled_date, 'closed' )
                            : [ 'formatted' => '' ];
                        $pdt_search  = strtolower( $pdt->title . ' tugas harian ' . ( $pdt->category ?? '' ) . ' ' . ( $pdt_comp_u ? $pdt_comp_u->display_name : '' ) . ' ' . $pdt_notes );
                    ?>
                        <tr class="sgd-todo-row"
                            data-status="pending"
                            data-mine="<?php echo $pdt_mine ? '1' : '0'; ?>"
                            data-urgent="0"
                            data-project="0"
                            data-guild="0"
                            data-overdue="0"
                            data-sos="0"
                            data-search="<?php echo esc_attr( $pdt_search ); ?>">

                            <!-- TITLE & SUBMITTED PROOF -->
                            <td class="sgd-todo-cell-title">
                                <div class="sgd-todo-title-wrap">
                                    <div class="sgd-todo-badges-row">
                                        <span class="sgd-daily-recurring-badge">📜 Tugas Harian<?php echo ! empty( $pdt->is_recurring ) ? ' · 🔄 Rutin' : ''; ?></span>
                                    </div>
                                    <div class="sgd-todo-title-text"><?php echo esc_html( $pdt->title ); ?></div>
                                    <div class="sgd-todo-proof-summary is-compact">
                                        <?php if ( $pdt_proof !== '' ): ?>
                                            <button type="button"
                                                    class="sgd-todo-proof-thumb-btn sgd-todo-proof-lightbox-trigger"
                                                    data-proof-src="<?php echo esc_url( $pdt_proof ); ?>"
                                                    data-proof-title="<?php echo esc_attr( $pdt->title ); ?>"
                                                    data-proof-by="<?php echo esc_attr( $pdt_comp_u ? $pdt_comp_u->display_name : '' ); ?>"
                                                    data-proof-at="<?php echo esc_attr( $pdt_at_fmt ); ?>"
                                                    data-proof-comment="<?php echo esc_attr( $pdt_notes ); ?>"
                                                    title="Lihat foto bukti">
                                                <img src="<?php echo esc_url( $pdt_proof ); ?>" alt="Bukti foto" class="sgd-todo-proof-thumb" loading="lazy">
                                            </button>
                                        <?php endif; ?>
                                        <div class="sgd-todo-proof-details">
                                            <?php if ( $pdt_comp_u ): ?>
                                                <div class="sgd-todo-finished-by" style="margin-top:0;">
                                                    📤 Dikirim oleh <strong><?php echo esc_html( $pdt_comp_u->display_name ); ?></strong><?php if ( $pdt_at_fmt !== '' ): ?> <span class="sgd-todo-finished-at">· <?php echo esc_html( $pdt_at_fmt ); ?></span><?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ( $pdt_notes !== '' ): ?>
                                                <div class="sgd-todo-proof-comment">💬 <?php echo esc_html( $pdt_notes ); ?></div>
                                            <?php endif; ?>
                                            <?php if ( $pdt_proof !== '' ): ?>
                                                <button type="button"
                                                        class="sgd-todo-proof-view-link sgd-todo-proof-lightbox-trigger"
                                                        data-proof-src="<?php echo esc_url( $pdt_proof ); ?>"
                                                        data-proof-title="<?php echo esc_attr( $pdt->title ); ?>"
                                                        data-proof-by="<?php echo esc_attr( $pdt_comp_u ? $pdt_comp_u->display_name : '' ); ?>"
                                                        data-proof-at="<?php echo esc_attr( $pdt_at_fmt ); ?>"
                                                        data-proof-comment="<?php echo esc_attr( $pdt_notes ); ?>">
                                                    📸 Lihat Bukti
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </td>

                            <!-- PROJECT -->
                            <td>
                                <span class="sgd-todo-project-pill">📜 Tugas Harian</span>
                            </td>

                            <!-- ASSIGNED TO -->
                            <td>
                                <?php if ( $pdt_asgn_u ): ?>
                                    <span class="sgd-todo-assignee-pill">🎯 <?php echo esc_html( $pdt_asgn_u->display_name ); ?></span>
                                <?php elseif ( $pdt_comp_u ): ?>
                                    <span class="sgd-todo-assignee-pill">🎯 <?php echo esc_html( $pdt_comp_u->display_name ); ?></span>
                                <?php else: ?>
                                    <span class="sgd-todo-assignee-all">🌐 All Heroes</span>
                                <?php endif; ?>
                            </td>

                            <!-- DEADLINE -->
                            <td>
                                <?php if ( ! empty( $pdt_dl_meta['formatted'] ) ): ?>
                                    <span class="sgd-todo-deadline-pill tone-done">📅 <?php echo esc_html( $pdt_dl_meta['formatted'] ); ?></span>
                                <?php else: ?>
                                    <span class="sgd-todo-deadline-none">🔄 Harian</span>
                                <?php endif; ?>
                            </td>

                            <!-- REWARD -->
                            <td class="sgd-todo-cell-reward">
                                +<?php echo number_format( $pdt_xp ); ?> XP ⭐
                            </td>

                            <!-- STATUS -->
                            <td>
                                <span class="sgd-todo-status-badge is-pending">⏳ VERIFIKASI</span>
                            </td>

                            <!-- HELP BEACON -->
                            <td class="sgd-todo-cell-beacon">
                                <span class="sgd-todo-beacon is-none">None</span>
                            </td>

                            <!-- ACTIONS -->
                            <td style="text-align:right; white-space:nowrap;">
                                <div class="sgd-todo-actions">
                                    <?php if ( $can_manage ): ?>
                                        <button type="button"
                                                class="sgd-btn sgd-btn-sm sgd-fig-btn-primary sgd-todo-review-trigger"
                                                data-kind="daily"
                                                data-id="<?php echo (int) $pdt->id; ?>"
                                                data-title="<?php echo esc_attr( $pdt->title ); ?>"
                                                data-project="Tugas Harian"
                                                data-by="<?php echo esc_attr( $pdt_comp_u ? $pdt_comp_u->display_name : 'Teknisi' ); ?>"
                                                data-at="<?php echo esc_attr( $pdt_at_fmt ); ?>"
                                                data-reward="+<?php echo (int) $pdt_xp; ?> XP"
                                                data-proof-before=""
                                                data-proof-after="<?php echo esc_url( $pdt_proof ); ?>"
                                                data-comment="<?php echo esc_attr( $pdt_notes ); ?>">
                                            🔍 Tinjau Bukti
                                        </button>
                                        <form method="post"
                                              action="<?php echo esc_url( $todo_url ); ?>"
                                              style="display:inline;"
                                              onsubmit="return confirm('Verifikasi &amp; setujui Tugas Harian \'<?php echo esc_js( $pdt->title ); ?>\'? Reward +<?php echo (int) $pdt_xp; ?> XP akan langsung diberikan.');">
                                            <input type="hidden" name="sgd_action" value="sgd_verify_daily_task">
                                            <input type="hidden" name="task_id" value="<?php echo (int) $pdt->id; ?>">
                                            <input type="hidden" name="redirect_to" value="todo-list">
                                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green" title="Setujui bukti &amp; selesaikan Tugas Harian">
                                                ✅ Setujui
                                            </button>
                                        </form>
                                        <button type="button"
                                                class="sgd-btn sgd-btn-sm sgd-btn-amber sgd-todo-daily-revision-trigger"
                                                data-task-id="<?php echo (int) $pdt->id; ?>"
                                                data-todo-title="<?php echo esc_attr( $pdt->title ); ?>"
                                                title="Minta Teknisi memperbaiki bukti / Tugas Harian">
                                            ↩️ Revisi
                                        </button>
                                    <?php else: ?>
                                        <span style="color:#b45309; font-size:11px; font-weight:700;">Menunggu Verifikasi</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php foreach ( $todo_items as $item ):
                        $assigned_u   = ( (int) $item->assigned_to > 0 ) ? get_user_by( 'id', (int) $item->assigned_to ) : null;
                        $is_urgent    = ! empty( $item->is_urgent );
                        $min_level    = max( 1, (int) ( $item->min_level ?? 1 ) );
                        $completed_u  = ( ! empty( $item->completed_by ) ) ? get_user_by( 'id', (int) $item->completed_by ) : null;
                        $guild_id_row = (int) ( $item->guild_id ?? 0 );
                        $guild_obj    = ( $guild_id_row > 0 && isset( $guilds_by_id[ $guild_id_row ] ) ) ? $guilds_by_id[ $guild_id_row ] : null;
                        $guild_lbl    = $guild_obj ? $guild_obj->title : '';
                        $guild_ok     = function_exists( 'sgd_user_matches_todo_guild' ) ? sgd_user_matches_todo_guild( $guild_id_row, $current_user_id ) : true;
                        $assigned_lbl = $is_urgent ? 'Anyone (Min Lv.' . $min_level . ')' : ( $assigned_u ? $assigned_u->display_name : 'All Heroes' );
                        $proj_id_row  = (int) ( $item->project_id ?? 0 );
                        $proj_obj     = ( $proj_id_row > 0 && isset( $projects_by_id[ $proj_id_row ] ) ) ? $projects_by_id[ $proj_id_row ] : null;
                        $proj_lbl     = $proj_obj ? $proj_obj->name : 'Umum';
                        $is_mine_row  = ( (int) $item->assigned_to === $current_user_id || ( ( $is_urgent || (int) $item->assigned_to === 0 ) && $guild_ok ) );
                        $item_st      = (string) ( $item->status ?? 'open' );
                        $is_pending   = ( $item_st === 'pending_verification' );
                        $is_closed    = ( $item_st === 'closed' );
                        $is_revision  = ( $item_st === 'needs_revision' );
                        $is_blocked   = ( $item_st === 'blocked' );
                        $is_open      = in_array( $item_st, [ 'open', 'needs_revision' ], true );
                        $data_status  = $is_closed ? 'closed' : ( $is_pending ? 'pending' : 'open' );
                        $help_st      = (string) ( $item->help_status ?: 'none' );
                        $blocker_cat  = trim( (string) ( $item->blocker_category ?? '' ) );
                        $blocker_imp  = trim( (string) ( $item->blocker_impact ?? '' ) );
                        $help_u       = ( (int) $item->help_requested_by > 0 ) ? get_user_by( 'id', (int) $item->help_requested_by ) : null;
                        $can_ask_help = $is_open && ( $can_manage || $is_mine_row );
                        $can_finish_u = $is_open && $is_urgent && $guild_ok && ( $current_user_lv >= $min_level );
                        $can_finish   = function_exists( 'sgd_user_can_finish_todo' ) ? sgd_user_can_finish_todo( $item, $current_user_id ) : ( $is_open && ( $can_finish_u || ( ! $is_urgent && ( $can_manage || $is_mine_row ) ) ) );
                        $comp_at_fmt  = ( ! empty( $item->completed_at ) && function_exists( 'sgd_format_todo_completed_at' ) ) ? sgd_format_todo_completed_at( $item->completed_at ) : '';
                        $proof_photo  = trim( (string) ( $item->proof_photo_url ?? '' ) );
                        $proof_before = trim( (string) ( $item->proof_before_url ?? '' ) );
                        $prereq_lock  = function_exists( 'sgd_get_todo_prerequisite_lock' ) ? sgd_get_todo_prerequisite_lock( $item ) : [ 'locked' => false, 'reason' => '' ];
                        $comp_comment = trim( (string) ( $item->completion_comment ?? '' ) );
                        $ver_notes    = trim( (string) ( $item->verification_notes ?? '' ) );
                        $dl_meta      = function_exists( 'sgd_get_todo_deadline_meta' ) ? sgd_get_todo_deadline_meta( $item->deadline ?? '', $is_open ? 'open' : 'closed' ) : [ 'formatted' => '', 'tone' => 'none', 'tag' => '', 'is_overdue' => false ];
                        $search_blob  = strtolower( $item->title . ' ' . $proj_lbl . ' ' . $guild_lbl . ' ' . $assigned_lbl . ' ' . ( $is_urgent ? 'urgent' : '' ) . ' ' . ( $is_blocked ? 'terblokir blocked kendala' : '' ) . ' ' . $blocker_cat . ' ' . ( $dl_meta['formatted'] ?? '' ) . ' ' . ( $item->help_notes ?? '' ) . ' ' . $comp_comment . ' ' . $ver_notes );
                    ?>
                        <tr class="sgd-todo-row <?php echo $is_urgent && $is_open ? 'is-urgent-row' : ''; ?> <?php echo ( $is_blocked || ( $help_st === 'requested' && $is_open ) ) ? 'is-sos-row' : ''; ?> <?php echo $is_closed ? 'is-closed-row' : ''; ?>"
                            data-status="<?php echo esc_attr( $data_status ); ?>"
                            data-mine="<?php echo $is_mine_row ? '1' : '0'; ?>"
                            data-urgent="<?php echo $is_urgent ? '1' : '0'; ?>"
                            data-project="<?php echo (int) $proj_id_row; ?>"
                            data-guild="<?php echo (int) $guild_id_row; ?>"
                            data-overdue="<?php echo ( $is_open && ! empty( $dl_meta['is_overdue'] ) ) ? '1' : '0'; ?>"
                            data-sos="<?php echo ( $is_blocked || ( $is_open && $help_st === 'requested' ) ) ? '1' : '0'; ?>"
                            data-search="<?php echo esc_attr( $search_blob ); ?>">

                            <!-- TITLE -->
                            <td class="sgd-todo-cell-title">
                                <div class="sgd-todo-title-wrap">
                                    <div class="sgd-todo-badges-row">
                                        <?php if ( $is_revision ): ?>
                                            <span class="sgd-todo-urgent-badge">⚠️ PERLU REVISI</span>
                                        <?php endif; ?>
                                        <?php if ( $is_urgent ): ?>
                                            <span class="sgd-todo-urgent-badge">⚡ URGENT · Min. Lv.<?php echo (int) $min_level; ?></span>
                                        <?php endif; ?>
                                        <?php if ( $guild_obj ): ?>
                                            <span class="sgd-todo-guild-pill" title="Dibatasi khusus untuk Guild <?php echo esc_attr( $guild_obj->title ); ?>">
                                                <?php echo esc_html( ( $guild_obj->icon ?: '🛡️' ) . ' ' . $guild_obj->title ); ?>
                                            </span>
                                        <?php endif; ?>
                                        <?php if ( ! empty( $prereq_lock['locked'] ) ): ?>
                                            <span class="sgd-fig-pill is-neutral" title="<?php echo esc_attr( $prereq_lock['reason'] ); ?>">🔗 Prasyarat</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="sgd-todo-title-text"><?php echo esc_html( $item->title ); ?></div>
                                    <?php if ( $is_revision && $ver_notes !== '' ): ?>
                                        <div class="sgd-fig-rev-note" style="margin-top:6px;">
                                            <div class="sgd-fig-rev-title">Catatan supervisor</div>
                                            <div class="sgd-fig-rev-body"><?php echo esc_html( $ver_notes ); ?></div>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ( ( $is_closed || $is_pending ) && ( $completed_u || $proof_photo !== '' || $comp_comment !== '' ) ): ?>
                                        <div class="sgd-todo-proof-summary is-compact">
                                            <?php if ( $proof_photo !== '' ): ?>
                                                <button type="button"
                                                        class="sgd-todo-proof-thumb-btn sgd-todo-proof-lightbox-trigger"
                                                        data-proof-src="<?php echo esc_url( $proof_photo ); ?>"
                                                        data-proof-title="<?php echo esc_attr( $item->title ); ?>"
                                                        data-proof-by="<?php echo esc_attr( $completed_u ? $completed_u->display_name : '' ); ?>"
                                                        data-proof-at="<?php echo esc_attr( $comp_at_fmt ); ?>"
                                                        data-proof-comment="<?php echo esc_attr( $comp_comment ); ?>"
                                                        title="Lihat foto bukti penyelesaian">
                                                    <img src="<?php echo esc_url( $proof_photo ); ?>" alt="Bukti foto" class="sgd-todo-proof-thumb" loading="lazy">
                                                </button>
                                            <?php endif; ?>
                                            <div class="sgd-todo-proof-details">
                                                <?php if ( $completed_u ): ?>
                                                    <div class="sgd-todo-finished-by" style="margin-top:0;">
                                                        <?php echo $is_pending ? '📤 Dikirim oleh' : '✅ Diselesaikan oleh'; ?> <strong><?php echo esc_html( $completed_u->display_name ); ?></strong><?php if ( $comp_at_fmt !== '' ): ?> <span class="sgd-todo-finished-at">· <?php echo esc_html( $comp_at_fmt ); ?></span><?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if ( $comp_comment !== '' ): ?>
                                                    <div class="sgd-todo-proof-comment">💬 <?php echo esc_html( $comp_comment ); ?></div>
                                                <?php endif; ?>
                                                <?php if ( $proof_photo !== '' ): ?>
                                                    <button type="button"
                                                            class="sgd-todo-proof-view-link sgd-todo-proof-lightbox-trigger"
                                                            data-proof-src="<?php echo esc_url( $proof_photo ); ?>"
                                                            data-proof-title="<?php echo esc_attr( $item->title ); ?>"
                                                            data-proof-by="<?php echo esc_attr( $completed_u ? $completed_u->display_name : '' ); ?>"
                                                            data-proof-at="<?php echo esc_attr( $comp_at_fmt ); ?>"
                                                            data-proof-comment="<?php echo esc_attr( $comp_comment ); ?>">
                                                        📸 Lihat Bukti
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- PROJECT -->
                            <td>
                                <?php if ( $proj_obj ): ?>
                                    <span class="sgd-todo-project-pill">🏗️ <?php echo esc_html( $proj_obj->name ); ?></span>
                                <?php else: ?>
                                    <span class="sgd-todo-project-none">🏢 Umum</span>
                                <?php endif; ?>
                            </td>

                            <!-- ASSIGNED TO -->
                            <td>
                                <?php if ( $is_urgent ): ?>
                                    <span class="sgd-todo-assignee-urgent">⚡ Anyone (Min. Lv.<?php echo (int) $min_level; ?>)</span>
                                <?php elseif ( $assigned_u ): ?>
                                    <span class="sgd-todo-assignee-pill">
                                        🎯 <?php echo esc_html( $assigned_u->display_name ); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="sgd-todo-assignee-all">🌐 All Heroes</span>
                                <?php endif; ?>
                            </td>

                            <!-- DEADLINE -->
                            <td>
                                <?php if ( ! empty( $dl_meta['formatted'] ) ): ?>
                                    <span class="sgd-todo-deadline-pill tone-<?php echo esc_attr( $dl_meta['tone'] ); ?>">
                                        📅 <?php echo esc_html( $dl_meta['formatted'] ); ?>
                                        <?php if ( ! empty( $dl_meta['tag'] ) ): ?>
                                            <em class="sgd-todo-dl-tag"><?php echo esc_html( $dl_meta['tag'] ); ?></em>
                                        <?php endif; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="sgd-todo-deadline-none">—</span>
                                <?php endif; ?>
                            </td>

                            <!-- REWARD -->
                            <td class="sgd-todo-cell-reward">
                                +<?php echo number_format( (int) $item->reward ); ?> 💎
                            </td>

                            <!-- STATUS (OPEN / TERBLOKIR / VERIFIKASI / REVISI / TERVERIFIKASI / CLOSED) -->
                            <?php $is_verified_closed = ( ! $is_open && ! $is_blocked && ! $is_pending && ! $is_revision && ( ! empty( $item->verified_by ) || ! empty( $item->verified_at ) || $proof_photo !== '' ) ); ?>
                            <td>
                                <?php if ( $is_blocked ): ?>
                                    <span class="sgd-todo-status-badge is-pending">⛔ TERBLOKIR</span>
                                <?php elseif ( $is_pending ): ?>
                                    <span class="sgd-todo-status-badge is-pending">⏳ VERIFIKASI</span>
                                <?php elseif ( $is_revision ): ?>
                                    <span class="sgd-todo-status-badge is-pending">⚠️ REVISI</span>
                                <?php elseif ( $can_manage ): ?>
                                    <form method="post" action="<?php echo esc_url( $todo_url ); ?>" style="display:inline;">
                                        <input type="hidden" name="sgd_action" value="sgd_todo_toggle_status">
                                        <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                                        <input type="hidden" name="todo_id" value="<?php echo (int) $item->id; ?>">
                                        <button type="submit"
                                                class="sgd-todo-status-badge <?php echo $is_open ? 'is-open' : ( $is_verified_closed ? 'is-verified' : 'is-closed' ); ?> is-clickable"
                                                title="Klik untuk ubah ke <?php echo $is_open ? 'CLOSED' : 'OPEN'; ?>">
                                            <?php echo $is_open ? 'OPEN' : ( $is_verified_closed ? '✓ TERVERIFIKASI' : 'CLOSED' ); ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="sgd-todo-status-badge <?php echo $is_open ? 'is-open' : ( $is_verified_closed ? 'is-verified' : 'is-closed' ); ?>">
                                        <?php echo $is_open ? 'OPEN' : ( $is_verified_closed ? '✓ TERVERIFIKASI' : 'CLOSED' ); ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- HELP BEACON / KENDALA -->
                            <td class="sgd-todo-cell-beacon">
                                <?php if ( $is_blocked ): ?>
                                    <div class="sgd-todo-beacon-card is-dispatched">
                                        <span class="sgd-todo-beacon-status">⛔ Terblokir<?php echo $blocker_cat !== '' ? ' · ' . esc_html( $blocker_cat ) : ''; ?></span>
                                        <div class="sgd-todo-beacon-reason" style="white-space:pre-line;">
                                            <?php echo esc_html( ! empty( $item->help_notes ) ? $item->help_notes : 'Kendala dikonfirmasi' ); ?>
                                        </div>
                                        <?php if ( $blocker_imp !== '' ): ?>
                                            <div style="font-size:11px; color:var(--fig-muted); margin-top:2px;">Dampak: <?php echo esc_html( $blocker_imp ); ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ( $help_st === 'requested' ): ?>
                                    <div class="sgd-todo-beacon-card is-requested">
                                        <span class="sgd-todo-beacon-status">⚑ Kendala<?php echo $blocker_cat !== '' ? ' · ' . esc_html( $blocker_cat ) : ''; ?><?php echo $help_u ? ' (' . esc_html( $help_u->display_name ) . ')' : ''; ?></span>
                                        <div class="sgd-todo-beacon-reason">
                                            <?php echo esc_html( ! empty( $item->help_notes ) ? $item->help_notes : 'Membutuhkan bantuan' ); ?>
                                        </div>
                                        <?php if ( $blocker_imp !== '' ): ?>
                                            <div style="font-size:11px; color:var(--fig-muted); margin-top:2px;">Dampak: <?php echo esc_html( $blocker_imp ); ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ( $help_st === 'dispatched' ): ?>
                                    <div class="sgd-todo-beacon-card is-dispatched">
                                        <span class="sgd-todo-beacon-status">🛡️ Dispatched<?php echo $help_u ? ' · ' . esc_html( $help_u->display_name ) : ''; ?></span>
                                        <?php if ( ! empty( $item->help_notes ) ): ?>
                                            <div class="sgd-todo-beacon-reason"><?php echo esc_html( $item->help_notes ); ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ( $help_st === 'resolved' ): ?>
                                    <div class="sgd-todo-beacon-card is-resolved">
                                        <span class="sgd-todo-beacon-status">✅ Resolved</span>
                                        <?php if ( ! empty( $item->help_notes ) ): ?>
                                            <div class="sgd-todo-beacon-reason"><?php echo esc_html( $item->help_notes ); ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="sgd-todo-beacon is-none">None</span>
                                <?php endif; ?>
                            </td>

                            <!-- ACTIONS -->
                            <td style="text-align:right; white-space:nowrap;">
                                <div class="sgd-todo-actions">
                                    <?php if ( $is_open ): ?>
                                        <?php if ( $can_finish ): ?>
                                            <button type="button"
                                                    class="sgd-btn sgd-btn-sm sgd-btn-green sgd-todo-finish-trigger"
                                                    data-todo-id="<?php echo (int) $item->id; ?>"
                                                    data-todo-title="<?php echo esc_attr( $item->title ); ?>"
                                                    data-todo-reward="<?php echo (int) $item->reward; ?>"
                                                    data-is-urgent="<?php echo $is_urgent ? '1' : '0'; ?>"
                                                    title="Selesaikan tugas dengan foto bukti &amp; komentar">
                                                <?php echo $is_urgent ? '⚡ Finish Quest' : '✅ Finish'; ?>
                                            </button>
                                        <?php elseif ( $is_urgent ): ?>
                                            <?php if ( ! $guild_ok && $guild_obj ): ?>
                                                <span class="sgd-todo-level-lock" title="Urgent Quest ini dibatasi khusus untuk anggota Guild <?php echo esc_attr( $guild_obj->title ); ?>.">
                                                    🔒 Guild: <?php echo esc_html( $guild_obj->title ); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="sgd-todo-level-lock" title="Level Anda saat ini Lv.<?php echo (int) $current_user_lv; ?>. Butuh minimal Lv.<?php echo (int) $min_level; ?> untuk menyelesaikan.">
                                                    🔒 Min. Lv.<?php echo (int) $min_level; ?>
                                                </span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    <?php endif; ?>

                                    <?php if ( $can_manage ): ?>
                                        <?php if ( $is_pending ): ?>
                                            <button type="button"
                                                    class="sgd-btn sgd-btn-sm sgd-fig-btn-primary sgd-todo-review-trigger"
                                                    data-kind="todo"
                                                    data-id="<?php echo (int) $item->id; ?>"
                                                    data-title="<?php echo esc_attr( $item->title ); ?>"
                                                    data-project="<?php echo esc_attr( $proj_lbl ); ?>"
                                                    data-by="<?php echo esc_attr( $completed_u ? $completed_u->display_name : 'Teknisi' ); ?>"
                                                    data-at="<?php echo esc_attr( $comp_at_fmt ); ?>"
                                                    data-reward="+<?php echo (int) $item->reward; ?> Gems"
                                                    data-proof-before="<?php echo esc_url( $proof_before ); ?>"
                                                    data-proof-after="<?php echo esc_url( $proof_photo ); ?>"
                                                    data-comment="<?php echo esc_attr( $comp_comment ); ?>">
                                                🔍 Tinjau Bukti
                                            </button>
                                            <form method="post"
                                                  action="<?php echo esc_url( $todo_url ); ?>"
                                                  style="display:inline;"
                                                  onsubmit="return confirm('Verifikasi & setujui bukti tugas \'<?php echo esc_js( $item->title ); ?>\'? Reward +<?php echo (int) $item->reward; ?> 💎 akan langsung diberikan.');">
                                                <input type="hidden" name="sgd_action" value="sgd_todo_verify">
                                                <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                                                <input type="hidden" name="todo_id" value="<?php echo (int) $item->id; ?>">
                                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green" title="Setujui bukti & selesaikan tugas">
                                                    ✅ Setujui
                                                </button>
                                            </form>
                                            <button type="button"
                                                    class="sgd-btn sgd-btn-sm sgd-btn-amber sgd-todo-revision-trigger"
                                                    data-todo-id="<?php echo (int) $item->id; ?>"
                                                    data-todo-title="<?php echo esc_attr( $item->title ); ?>"
                                                    title="Minta Teknisi memperbaiki bukti / pekerjaan">
                                                ↩️ Revisi
                                            </button>
                                        <?php endif; ?>
                                        <?php if ( $is_blocked ): ?>
                                            <form method="post" action="<?php echo esc_url( $todo_url ); ?>" style="display:inline;">
                                                <input type="hidden" name="sgd_action" value="sgd_todo_unblock">
                                                <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                                                <input type="hidden" name="todo_id" value="<?php echo (int) $item->id; ?>">
                                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green" title="Buka blokir dan kembalikan ke Aktif">
                                                    🔓 Buka Blokir
                                                </button>
                                            </form>
                                        <?php elseif ( $help_st === 'requested' ): ?>
                                            <form method="post" action="<?php echo esc_url( $todo_url ); ?>" style="display:inline;">
                                                <input type="hidden" name="sgd_action" value="sgd_todo_confirm_blocked">
                                                <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                                                <input type="hidden" name="todo_id" value="<?php echo (int) $item->id; ?>">
                                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-amber" title="Konfirmasi kendala menjadi status Tugas Terblokir">
                                                    ⛔ Konfirmasi Terblokir
                                                </button>
                                            </form>
                                            <form method="post" action="<?php echo esc_url( $todo_url ); ?>" style="display:inline;">
                                                <input type="hidden" name="sgd_action" value="sgd_todo_update_help">
                                                <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                                                <input type="hidden" name="todo_id" value="<?php echo (int) $item->id; ?>">
                                                <input type="hidden" name="help_status" value="dispatched">
                                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green" title="Tandai bantuan sudah dikirim">
                                                    🛡️ Dispatch
                                                </button>
                                            </form>
                                        <?php elseif ( $help_st === 'dispatched' && $is_open ): ?>
                                            <form method="post" action="<?php echo esc_url( $todo_url ); ?>" style="display:inline;">
                                                <input type="hidden" name="sgd_action" value="sgd_todo_confirm_blocked">
                                                <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                                                <input type="hidden" name="todo_id" value="<?php echo (int) $item->id; ?>">
                                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-amber" title="Konfirmasi status Tugas Terblokir">
                                                    ⛔ Terblokir
                                                </button>
                                            </form>
                                            <form method="post" action="<?php echo esc_url( $todo_url ); ?>" style="display:inline;">
                                                <input type="hidden" name="sgd_action" value="sgd_todo_update_help">
                                                <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                                                <input type="hidden" name="todo_id" value="<?php echo (int) $item->id; ?>">
                                                <input type="hidden" name="help_status" value="resolved">
                                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green" title="Tandai kendala selesai">
                                                    ✓ Resolve
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'todo-list', 'edit_todo' => (int) $item->id ], home_url( '/' ) ) ); ?>"
                                           class="sgd-btn sgd-btn-sm sgd-btn-blue">
                                            EDIT
                                        </a>

                                        <form method="post"
                                              action="<?php echo esc_url( $todo_url ); ?>"
                                              style="display:inline;"
                                              onsubmit="return confirm('Hapus tugas \'<?php echo esc_js( $item->title ); ?>\' dari To Do List?');">
                                            <input type="hidden" name="sgd_action" value="sgd_todo_delete">
                                            <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                                            <input type="hidden" name="todo_id" value="<?php echo (int) $item->id; ?>">
                                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-red">DELETE</button>
                                        </form>
                                    <?php elseif ( $can_ask_help ): ?>
                                        <button type="button"
                                                class="sgd-btn sgd-btn-sm <?php echo $help_st === 'requested' ? 'sgd-btn-gold' : 'sgd-btn-red'; ?> sgd-todo-ask-help-btn"
                                                data-todo-id="<?php echo (int) $item->id; ?>"
                                                data-todo-title="<?php echo esc_attr( $item->title ); ?>"
                                                data-help-notes="<?php echo esc_attr( (string) ( $item->help_notes ?? '' ) ); ?>">
                                            <?php echo $help_st === 'requested' ? '🚨 Update Help' : '🚨 Ask for Help'; ?>
                                        </button>
                                    <?php else: ?>
                                        <span style="color:#64748b; font-size:11px;"><?php echo $is_open ? 'View Only' : 'Closed'; ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- FINISH TASK (PHOTO PROOF & COMMENT) MODAL -->
<div class="sgd-modal-backdrop sgd-add-task-sgd-theme" id="sgd-todo-finish-modal" onclick="if(event.target===this)this.classList.remove('open');">
    <div class="sgd-modal-box" style="max-width:500px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title">✅ Finish Task — Photo Proof &amp; Comment</h3>
            <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-todo-finish-modal').classList.remove('open');">&times;</button>
        </div>
        <form method="post" action="<?php echo esc_url( $todo_url ); ?>" enctype="multipart/form-data" id="sgd-todo-finish-form">
            <input type="hidden" name="sgd_action" value="sgd_todo_complete">
            <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
            <input type="hidden" name="return_page" value="todo-list">
            <input type="hidden" name="todo_id" id="sgd-todo-finish-id" value="">
            <div class="sgd-modal-body">
                <div class="sgd-finish-task-banner">
                    <div>
                        <span class="sgd-finish-task-lbl">Tugas:</span>
                        <strong id="sgd-todo-finish-title-display"></strong>
                    </div>
                    <span class="sgd-mytask-reward" id="sgd-todo-finish-reward-display">+0 💎</span>
                </div>

                <div class="sgd-form-group">
                    <label class="sgd-form-label" for="sgd-todo-proof-photo">📸 Photo Proof (Foto Bukti Penyelesaian) *</label>
                    <label class="sgd-proof-upload-box" for="sgd-todo-proof-photo">
                        <input type="file"
                               id="sgd-todo-proof-photo"
                               name="proof_photo"
                               accept="image/*"
                               class="sgd-proof-file-input"
                               required>
                        <div class="sgd-proof-upload-placeholder" id="sgd-todo-proof-placeholder">
                            <span style="font-size:28px; line-height:1;">📷</span>
                            <strong>Pilih atau Ambil Foto Bukti</strong>
                            <small>JPG, PNG, WEBP, GIF</small>
                        </div>
                        <div class="sgd-proof-preview-wrap" id="sgd-todo-proof-preview-wrap" style="display:none;">
                            <img id="sgd-todo-proof-preview-img" src="" alt="Preview bukti foto" class="sgd-proof-preview-img">
                            <span class="sgd-proof-preview-name" id="sgd-todo-proof-preview-name"></span>
                        </div>
                    </label>
                </div>

                <div class="sgd-form-group">
                    <label class="sgd-form-label" for="sgd-todo-completion-comment">💬 Comment / Catatan Penyelesaian (Opsional)</label>
                    <textarea id="sgd-todo-completion-comment"
                              name="completion_comment"
                              rows="3"
                              class="sgd-form-textarea"
                              placeholder="Opsional — tambahkan catatan hasil pekerjaan jika perlu..."></textarea>
                </div>

                <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:14px;">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" onclick="document.getElementById('sgd-todo-finish-modal').classList.remove('open');">Batal</button>
                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green" id="sgd-todo-finish-submit-btn">✅ Submit Proof &amp; Finish</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- PHOTO PROOF LIGHTBOX MODAL -->
<div class="sgd-modal-backdrop sgd-add-task-sgd-theme" id="sgd-todo-proof-lightbox" onclick="if(event.target===this)this.classList.remove('open');">
    <div class="sgd-modal-box" style="max-width:620px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title" id="sgd-todo-lightbox-title">📸 Bukti Penyelesaian Tugas</h3>
            <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-todo-proof-lightbox').classList.remove('open');">&times;</button>
        </div>
        <div class="sgd-modal-body">
            <div class="sgd-proof-lightbox-frame">
                <img id="sgd-todo-lightbox-img" src="" alt="Bukti penyelesaian" class="sgd-proof-lightbox-img">
            </div>
            <div class="sgd-proof-lightbox-meta" id="sgd-todo-lightbox-meta"></div>
            <div class="sgd-proof-lightbox-comment" id="sgd-todo-lightbox-comment"></div>
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-top:12px;">
                <a id="sgd-todo-lightbox-open" href="#" target="_blank" rel="noopener noreferrer" class="sgd-btn sgd-btn-sm sgd-btn-blue">🔗 Buka Gambar Penuh</a>
                <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-green" onclick="document.getElementById('sgd-todo-proof-lightbox').classList.remove('open');">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- TINJAU BUKTI PEKERJAAN MODAL (FIGMA 61:2305 — SUPERVISOR REVIEW WITH CHECKLIST) -->
<div class="sgd-modal-backdrop sgd-add-task-sgd-theme" id="sgd-todo-review-modal" onclick="if(event.target===this)this.classList.remove('open');">
    <div class="sgd-modal-box" style="max-width:560px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title">Tinjau Bukti Pekerjaan</h3>
            <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-todo-review-modal').classList.remove('open');">&times;</button>
        </div>
        <div class="sgd-modal-body" style="display:flex; flex-direction:column; gap:12px;">
            <div class="sgd-fig-card" style="padding:12px 14px;">
                <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px;">
                    <div>
                        <strong id="sgd-rev-m-title" style="display:block; font-size:15px; color:var(--fig-ink);"></strong>
                        <span id="sgd-rev-m-sub" style="font-size:12px; color:var(--fig-muted);"></span>
                    </div>
                    <span class="sgd-fig-pill is-gold" id="sgd-rev-m-reward"></span>
                </div>
            </div>

            <div id="sgd-rev-m-photos" style="display:grid; grid-template-columns:1fr; gap:8px;">
                <div id="sgd-rev-m-before-wrap" style="display:none;">
                    <div style="font-size:11px; font-weight:700; color:var(--fig-muted); margin-bottom:4px;">SEBELUM</div>
                    <a id="sgd-rev-m-before-link" href="#" target="_blank" rel="noopener noreferrer">
                        <img id="sgd-rev-m-before-img" src="" alt="Foto sebelum" style="width:100%; max-height:200px; object-fit:cover; border-radius:10px; border:1px solid var(--fig-border);">
                    </a>
                </div>
                <div id="sgd-rev-m-after-wrap">
                    <div style="font-size:11px; font-weight:700; color:var(--fig-forest); margin-bottom:4px;" id="sgd-rev-m-after-lbl">SESUDAH</div>
                    <a id="sgd-rev-m-after-link" href="#" target="_blank" rel="noopener noreferrer">
                        <img id="sgd-rev-m-after-img" src="" alt="Foto sesudah" style="width:100%; max-height:240px; object-fit:cover; border-radius:10px; border:1px solid var(--fig-border);">
                    </a>
                </div>
            </div>

            <div id="sgd-rev-m-comment-box" class="sgd-fig-card" style="padding:10px 12px; display:none;">
                <div style="font-size:11px; font-weight:700; color:var(--fig-muted); margin-bottom:2px;">CATATAN TEKNISI</div>
                <div id="sgd-rev-m-comment" style="font-size:13px; color:var(--fig-ink);"></div>
            </div>

            <div class="sgd-fig-card" style="padding:12px 14px;">
                <div style="font-size:12px; font-weight:700; color:var(--fig-ink); margin-bottom:8px;">Checklist verifikasi</div>
                <div class="sgd-fig-dt-checklist">
                    <label class="sgd-fig-dt-check-item"><input type="checkbox" class="sgd-rev-m-chk" checked> <span>Lingkup pekerjaan lengkap</span></label>
                    <label class="sgd-fig-dt-check-item"><input type="checkbox" class="sgd-rev-m-chk" checked> <span>Bukti foto valid &amp; jelas</span></label>
                    <label class="sgd-fig-dt-check-item"><input type="checkbox" class="sgd-rev-m-chk" checked> <span>Fungsi dan kualitas diperiksa</span></label>
                </div>
            </div>

            <div class="sgd-form-group" style="margin:0;">
                <label class="sgd-form-label" for="sgd-rev-m-note">Catatan peninjau (wajib jika minta revisi)</label>
                <textarea id="sgd-rev-m-note" rows="2" class="sgd-form-textarea" placeholder="Tambahkan catatan persetujuan atau instruksi revisi untuk teknisi..."></textarea>
            </div>

            <form method="post" action="<?php echo esc_url( $todo_url ); ?>" id="sgd-rev-m-form" style="margin:0;">
                <input type="hidden" name="sgd_action" id="sgd-rev-m-action" value="sgd_todo_verify">
                <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                <input type="hidden" name="redirect_to" value="todo-list">
                <input type="hidden" name="todo_id" id="sgd-rev-m-todo-id" value="">
                <input type="hidden" name="task_id" id="sgd-rev-m-task-id" value="">
                <input type="hidden" name="revision_notes" id="sgd-rev-m-notes-hidden" value="">
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-amber" id="sgd-rev-m-btn-revise" style="min-height:42px;">↩️ Minta revisi</button>
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary" id="sgd-rev-m-btn-verify" style="min-height:42px;">✅ Verifikasi pekerjaan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- REQUEST REVISION MODAL (DIRECTOR / MANAGER) -->
<div class="sgd-modal-backdrop sgd-add-task-sgd-theme" id="sgd-todo-revision-modal" onclick="if(event.target===this)this.classList.remove('open');">
    <div class="sgd-modal-box" style="max-width:480px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title">↩️ Minta Revisi Tugas</h3>
            <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-todo-revision-modal').classList.remove('open');">&times;</button>
        </div>
        <form method="post" action="<?php echo esc_url( $todo_url ); ?>">
            <input type="hidden" name="sgd_action" id="sgd-todo-revision-action" value="sgd_todo_request_revision">
            <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
            <input type="hidden" name="redirect_to" value="todo-list">
            <input type="hidden" name="todo_id" id="sgd-todo-revision-id" value="">
            <input type="hidden" name="task_id" id="sgd-todo-revision-daily-id" value="">
            <div class="sgd-modal-body">
                <div style="font-size:12.5px; margin-bottom:10px; padding:8px 10px; border-radius:8px; background:var(--sgd-amber-tint); border:1px solid var(--sgd-amber-border);">
                    Tugas: <strong id="sgd-todo-revision-title-display"></strong>
                </div>
                <div class="sgd-form-group">
                    <label class="sgd-form-label" for="sgd-todo-revision-notes">Catatan Revisi untuk Teknisi *</label>
                    <textarea id="sgd-todo-revision-notes" name="revision_notes" rows="3" class="sgd-form-textarea" placeholder="Jelaskan bagian yang perlu diperbaiki atau foto bukti tambahan yang dibutuhkan..." required></textarea>
                </div>
                <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:12px;">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" onclick="document.getElementById('sgd-todo-revision-modal').classList.remove('open');">Batal</button>
                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-amber">↩️ Kirim Permintaan Revisi</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ASK FOR HELP (HELP BEACON) MODAL FOR TEKNISI -->
<div class="sgd-modal-backdrop sgd-add-task-sgd-theme" id="sgd-todo-help-modal" onclick="if(event.target===this)this.classList.remove('open');">
    <div class="sgd-modal-box" style="max-width:480px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title">🚨 Ask for Help — Aktifkan Help Beacon</h3>
            <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-todo-help-modal').classList.remove('open');">&times;</button>
        </div>
        <form method="post" action="<?php echo esc_url( $todo_url ); ?>">
            <input type="hidden" name="sgd_action" value="sgd_todo_ask_help">
            <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
            <input type="hidden" name="todo_id" id="sgd-todo-help-id" value="">
            <div class="sgd-modal-body">
                <div style="font-size:12.5px; margin-bottom:10px; padding:8px 10px; border-radius:8px; background:var(--sgd-amber-tint); border:1px solid var(--sgd-amber-border);">
                    Tugas: <strong id="sgd-todo-help-title-display"></strong>
                </div>
                <div class="sgd-form-group">
                    <label class="sgd-form-label" for="sgd-todo-help-notes">Alasan Butuh Bantuan (Reason) *</label>
                    <textarea id="sgd-todo-help-notes" name="help_notes" rows="3" class="sgd-form-textarea" placeholder="Jelaskan kendala atau bantuan yang dibutuhkan (akan tampil di kolom Help Beacon To Do List)..." required></textarea>
                </div>
                <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:12px;">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" onclick="document.getElementById('sgd-todo-help-modal').classList.remove('open');">Batal</button>
                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green" style="background:#b91c1c !important; border-color:#991b1b !important;">🚨 Kirim Help Beacon</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
(function() {
    var activeFilter = '<?php echo esc_js( $initial_todo_filter ); ?>';
    var searchInput = document.getElementById('sgd-todo-search');
    var projectFilter = document.getElementById('sgd-todo-project-filter');
    var guildFilter = document.getElementById('sgd-todo-guild-filter');
    var rows = document.querySelectorAll('#sgd-todo-table tbody tr.sgd-todo-row');
    var pills = document.querySelectorAll('#sgd-todo-filter-pills .sgd-todo-pill');

    pills.forEach(function(p) {
        p.classList.toggle('is-active', p.getAttribute('data-filter') === activeFilter);
    });

    function applyTodoFilters() {
        var q = searchInput ? searchInput.value.trim().toLowerCase() : '';
        var pSel = projectFilter ? projectFilter.value : '';
        var gSel = guildFilter ? guildFilter.value : '';
        rows.forEach(function(row) {
            var st = row.getAttribute('data-status');
            var mine = row.getAttribute('data-mine') === '1';
            var urgent = row.getAttribute('data-urgent') === '1';
            var proj = row.getAttribute('data-project') || '0';
            var gld = row.getAttribute('data-guild') || '0';
            var overdue = row.getAttribute('data-overdue') === '1';
            var sos = row.getAttribute('data-sos') === '1';
            var txt = row.getAttribute('data-search') || '';
            var ok = true;
            if (activeFilter === 'open' && st !== 'open') ok = false;
            else if (activeFilter === 'pending' && st !== 'pending') ok = false;
            else if (activeFilter === 'closed' && st !== 'closed') ok = false;
            else if (activeFilter === 'mine' && !mine) ok = false;
            else if (activeFilter === 'urgent' && !urgent) ok = false;
            else if (activeFilter === 'overdue' && !overdue) ok = false;
            else if (activeFilter === 'sos' && !sos) ok = false;
            if (ok && pSel !== '' && proj !== pSel) ok = false;
            if (ok && gSel !== '' && gld !== gSel) ok = false;
            if (ok && q && txt.indexOf(q) === -1) ok = false;
            row.classList.toggle('is-filtered-out', !ok);
            row.style.display = ok ? '' : 'none';
        });
    }

    if (guildFilter) {
        guildFilter.addEventListener('change', applyTodoFilters);
    }

    // Urgent Quest toggle & Min Level presets inside Add/Edit form
    var urgentChk = document.getElementById('sgd-todo-is-urgent');
    var urgentBox = document.getElementById('sgd-todo-urgent-box');
    var minLvWrap = document.getElementById('sgd-todo-min-level-wrap');
    var minLvInput = document.getElementById('sgd-todo-min-level');
    var assignedSel = document.getElementById('sgd-todo-assigned');

    function syncUrgentUI() {
        if (!urgentChk) return;
        var on = urgentChk.checked;
        if (urgentBox) urgentBox.classList.toggle('is-active', on);
        if (minLvWrap) minLvWrap.style.display = on ? '' : 'none';
        if (assignedSel) {
            assignedSel.disabled = on;
            if (on) assignedSel.value = '0';
        }
    }
    if (urgentChk) {
        urgentChk.addEventListener('change', syncUrgentUI);
        syncUrgentUI();
    }
    document.querySelectorAll('.sgd-todo-lv-presets .sgd-preset-pill').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (minLvInput) minLvInput.value = btn.getAttribute('data-lv') || '1';
        });
    });

    if (projectFilter) {
        projectFilter.addEventListener('change', applyTodoFilters);
    }

    var segBtns = document.querySelectorAll('#sgd-todo-seg-switch .sgd-fig-seg-btn');
    function syncSegButtons() {
        segBtns.forEach(function(b) {
            var sf = b.getAttribute('data-seg-filter');
            if (sf === 'pending') b.classList.toggle('is-active', activeFilter === 'pending');
            else if (sf === 'sos') b.classList.toggle('is-active', activeFilter === 'sos');
            else b.classList.toggle('is-active', activeFilter !== 'pending' && activeFilter !== 'sos');
        });
    }
    segBtns.forEach(function(b) {
        b.addEventListener('click', function() {
            activeFilter = b.getAttribute('data-seg-filter') || 'open';
            pills.forEach(function(x) { x.classList.toggle('is-active', x.getAttribute('data-filter') === activeFilter); });
            syncSegButtons();
            applyTodoFilters();
        });
    });

    pills.forEach(function(p) {
        p.addEventListener('click', function() {
            activeFilter = p.getAttribute('data-filter') || 'all';
            pills.forEach(function(x) { x.classList.toggle('is-active', x === p); });
            syncSegButtons();
            applyTodoFilters();
        });
    });
    if (searchInput) {
        searchInput.addEventListener('input', applyTodoFilters);
    }

    syncSegButtons();
    applyTodoFilters();

    // Teknisi Ask for Help modal trigger
    var helpModal = document.getElementById('sgd-todo-help-modal');
    var helpIdInp = document.getElementById('sgd-todo-help-id');
    var helpTitleEl = document.getElementById('sgd-todo-help-title-display');
    var helpNotesEl = document.getElementById('sgd-todo-help-notes');
    document.querySelectorAll('.sgd-todo-ask-help-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!helpModal) return;
            helpIdInp.value = btn.getAttribute('data-todo-id') || '';
            helpTitleEl.textContent = btn.getAttribute('data-todo-title') || '';
            helpNotesEl.value = btn.getAttribute('data-help-notes') || '';
            helpModal.classList.add('open');
            helpNotesEl.focus();
        });
    });

    // Supervisor Review Proof Modal (Figma 61:2305)
    var revM = document.getElementById('sgd-todo-review-modal');
    var revMTitle = document.getElementById('sgd-rev-m-title');
    var revMSub = document.getElementById('sgd-rev-m-sub');
    var revMReward = document.getElementById('sgd-rev-m-reward');
    var revMPhotos = document.getElementById('sgd-rev-m-photos');
    var revMBeforeWrap = document.getElementById('sgd-rev-m-before-wrap');
    var revMBeforeImg = document.getElementById('sgd-rev-m-before-img');
    var revMBeforeLink = document.getElementById('sgd-rev-m-before-link');
    var revMAfterWrap = document.getElementById('sgd-rev-m-after-wrap');
    var revMAfterLbl = document.getElementById('sgd-rev-m-after-lbl');
    var revMAfterImg = document.getElementById('sgd-rev-m-after-img');
    var revMAfterLink = document.getElementById('sgd-rev-m-after-link');
    var revMCommentBox = document.getElementById('sgd-rev-m-comment-box');
    var revMComment = document.getElementById('sgd-rev-m-comment');
    var revMNote = document.getElementById('sgd-rev-m-note');
    var revMForm = document.getElementById('sgd-rev-m-form');
    var revMAction = document.getElementById('sgd-rev-m-action');
    var revMTodoId = document.getElementById('sgd-rev-m-todo-id');
    var revMTaskId = document.getElementById('sgd-rev-m-task-id');
    var revMNotesHidden = document.getElementById('sgd-rev-m-notes-hidden');
    var revMBtnVerify = document.getElementById('sgd-rev-m-btn-verify');
    var revMBtnRevise = document.getElementById('sgd-rev-m-btn-revise');
    var revMKind = 'todo';

    document.querySelectorAll('.sgd-todo-review-trigger').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!revM) return;
            revMKind = btn.getAttribute('data-kind') || 'todo';
            var idVal = btn.getAttribute('data-id') || '';
            var beforeSrc = btn.getAttribute('data-proof-before') || '';
            var afterSrc = btn.getAttribute('data-proof-after') || '';
            var cmt = btn.getAttribute('data-comment') || '';
            var by = btn.getAttribute('data-by') || '';
            var at = btn.getAttribute('data-at') || '';
            var proj = btn.getAttribute('data-project') || '';
            if (revMTitle) revMTitle.textContent = btn.getAttribute('data-title') || '';
            if (revMSub) revMSub.textContent = [by, proj, at].filter(Boolean).join(' · ');
            if (revMReward) revMReward.textContent = btn.getAttribute('data-reward') || '';
            if (revMTodoId) revMTodoId.value = revMKind === 'todo' ? idVal : '';
            if (revMTaskId) revMTaskId.value = revMKind === 'daily' ? idVal : '';
            if (revMNote) revMNote.value = '';
            var hasBoth = !!(beforeSrc && afterSrc);
            if (revMPhotos) revMPhotos.style.gridTemplateColumns = hasBoth ? '1fr 1fr' : '1fr';
            if (revMBeforeWrap) revMBeforeWrap.style.display = beforeSrc ? '' : 'none';
            if (revMBeforeImg) revMBeforeImg.src = beforeSrc;
            if (revMBeforeLink) revMBeforeLink.href = beforeSrc || '#';
            if (revMAfterWrap) revMAfterWrap.style.display = afterSrc ? '' : 'none';
            if (revMAfterLbl) revMAfterLbl.textContent = hasBoth ? 'SESUDAH' : 'FOTO BUKTI';
            if (revMAfterImg) revMAfterImg.src = afterSrc;
            if (revMAfterLink) revMAfterLink.href = afterSrc || '#';
            if (revMCommentBox) revMCommentBox.style.display = cmt ? '' : 'none';
            if (revMComment) revMComment.textContent = cmt;
            revM.classList.add('open');
        });
    });

    if (revMBtnVerify && revMForm) {
        revMBtnVerify.addEventListener('click', function() {
            if (revMAction) revMAction.value = (revMKind === 'daily') ? 'sgd_verify_daily_task' : 'sgd_todo_verify';
            if (revMNotesHidden && revMNote) revMNotesHidden.value = revMNote.value.trim();
            revMForm.submit();
        });
    }
    if (revMBtnRevise && revMForm) {
        revMBtnRevise.addEventListener('click', function() {
            var noteVal = revMNote ? revMNote.value.trim() : '';
            if (!noteVal) {
                if (revMNote) {
                    revMNote.focus();
                    revMNote.placeholder = 'Harap isi alasan revisi terlebih dahulu...';
                }
                return;
            }
            if (revMAction) revMAction.value = (revMKind === 'daily') ? 'sgd_revise_daily_task' : 'sgd_todo_request_revision';
            if (revMNotesHidden) revMNotesHidden.value = noteVal;
            revMForm.submit();
        });
    }

    // Manager / Director Revision modal trigger (handles both To Do List & Daily Tasks)
    var revModal = document.getElementById('sgd-todo-revision-modal');
    var revAction = document.getElementById('sgd-todo-revision-action');
    var revIdInp = document.getElementById('sgd-todo-revision-id');
    var revDailyIdInp = document.getElementById('sgd-todo-revision-daily-id');
    var revTitleEl = document.getElementById('sgd-todo-revision-title-display');
    var revNotesEl = document.getElementById('sgd-todo-revision-notes');
    document.querySelectorAll('.sgd-todo-revision-trigger').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!revModal) return;
            if (revAction) revAction.value = 'sgd_todo_request_revision';
            revIdInp.value = btn.getAttribute('data-todo-id') || '';
            if (revDailyIdInp) revDailyIdInp.value = '';
            revTitleEl.textContent = btn.getAttribute('data-todo-title') || '';
            revNotesEl.value = '';
            revModal.classList.add('open');
            revNotesEl.focus();
        });
    });
    document.querySelectorAll('.sgd-todo-daily-revision-trigger').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!revModal) return;
            if (revAction) revAction.value = 'sgd_revise_daily_task';
            revIdInp.value = '';
            if (revDailyIdInp) revDailyIdInp.value = btn.getAttribute('data-task-id') || '';
            revTitleEl.textContent = btn.getAttribute('data-todo-title') || '';
            revNotesEl.value = '';
            revModal.classList.add('open');
            revNotesEl.focus();
        });
    });

    // Finish task modal (photo proof + comment)
    var finishModal = document.getElementById('sgd-todo-finish-modal');
    var finishForm = document.getElementById('sgd-todo-finish-form');
    var finishId = document.getElementById('sgd-todo-finish-id');
    var finishTitle = document.getElementById('sgd-todo-finish-title-display');
    var finishReward = document.getElementById('sgd-todo-finish-reward-display');
    var finishPhoto = document.getElementById('sgd-todo-proof-photo');
    var finishPlaceholder = document.getElementById('sgd-todo-proof-placeholder');
    var finishPreviewWrap = document.getElementById('sgd-todo-proof-preview-wrap');
    var finishPreviewImg = document.getElementById('sgd-todo-proof-preview-img');
    var finishPreviewName = document.getElementById('sgd-todo-proof-preview-name');
    var finishComment = document.getElementById('sgd-todo-completion-comment');
    var finishSubmit = document.getElementById('sgd-todo-finish-submit-btn');

    function resetTodoFinishPreview() {
        if (finishPhoto) finishPhoto.value = '';
        if (finishPreviewImg) finishPreviewImg.src = '';
        if (finishPreviewName) finishPreviewName.textContent = '';
        if (finishPreviewWrap) finishPreviewWrap.style.display = 'none';
        if (finishPlaceholder) finishPlaceholder.style.display = '';
    }

    document.querySelectorAll('.sgd-todo-finish-trigger').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!finishModal) return;
            var rwd = parseInt(btn.getAttribute('data-todo-reward') || '0', 10) || 0;
            finishId.value = btn.getAttribute('data-todo-id') || '';
            finishTitle.textContent = btn.getAttribute('data-todo-title') || '';
            if (finishReward) {
                finishReward.textContent = '+' + rwd.toLocaleString() + ' 💎';
                finishReward.style.display = rwd > 0 ? '' : 'none';
            }
            if (finishComment) finishComment.value = '';
            resetTodoFinishPreview();
            if (finishSubmit) {
                finishSubmit.disabled = false;
                finishSubmit.textContent = '✅ Submit Proof & Finish';
            }
            finishModal.classList.add('open');
        });
    });

    if (finishPhoto) {
        finishPhoto.addEventListener('change', function() {
            var file = finishPhoto.files && finishPhoto.files[0];
            if (!file) {
                resetTodoFinishPreview();
                return;
            }
            if (finishPreviewName) finishPreviewName.textContent = file.name;
            var reader = new FileReader();
            reader.onload = function(ev) {
                if (finishPreviewImg) finishPreviewImg.src = ev.target.result;
                if (finishPlaceholder) finishPlaceholder.style.display = 'none';
                if (finishPreviewWrap) finishPreviewWrap.style.display = '';
            };
            reader.readAsDataURL(file);
        });
    }

    if (finishForm) {
        finishForm.addEventListener('submit', function() {
            if (finishSubmit) {
                finishSubmit.disabled = true;
                finishSubmit.textContent = '⏳ Mengunggah bukti...';
            }
        });
    }

    // Proof lightbox
    var lightbox = document.getElementById('sgd-todo-proof-lightbox');
    var lbTitle = document.getElementById('sgd-todo-lightbox-title');
    var lbImg = document.getElementById('sgd-todo-lightbox-img');
    var lbMeta = document.getElementById('sgd-todo-lightbox-meta');
    var lbComment = document.getElementById('sgd-todo-lightbox-comment');
    var lbOpen = document.getElementById('sgd-todo-lightbox-open');

    document.querySelectorAll('.sgd-todo-proof-lightbox-trigger').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!lightbox) return;
            var src = btn.getAttribute('data-proof-src') || '';
            var title = btn.getAttribute('data-proof-title') || 'Bukti Penyelesaian Tugas';
            var by = btn.getAttribute('data-proof-by') || '';
            var at = btn.getAttribute('data-proof-at') || '';
            var cmt = btn.getAttribute('data-proof-comment') || '';
            if (lbTitle) lbTitle.textContent = '📸 ' + title;
            if (lbImg) lbImg.src = src;
            if (lbOpen) lbOpen.href = src;
            if (lbMeta) {
                lbMeta.textContent = by ? ('Diselesaikan oleh ' + by + (at ? ' · ' + at : '')) : at;
                lbMeta.style.display = lbMeta.textContent ? '' : 'none';
            }
            if (lbComment) {
                lbComment.textContent = cmt ? ('💬 ' + cmt) : '';
                lbComment.style.display = cmt ? '' : 'none';
            }
            lightbox.classList.add('open');
        });
    });

    // Interactive Popup Calendar Datepicker for To Do Deadline
    (function initTodoDatepicker() {
        var wrap = document.getElementById('sgd-todo-datepicker');
        var hiddenInp = document.getElementById('sgd-todo-deadline');
        var triggerBtn = document.getElementById('sgd-todo-deadline-trigger');
        var textEl = document.getElementById('sgd-todo-deadline-text');
        var clearBtn = document.getElementById('sgd-todo-deadline-clear');
        var popover = document.getElementById('sgd-todo-cal-popover');
        var monthLabel = document.getElementById('sgd-cal-month-label');
        var daysGrid = document.getElementById('sgd-cal-days');
        var prevBtn = document.getElementById('sgd-cal-prev');
        var nextBtn = document.getElementById('sgd-cal-next');
        var clearFoot = document.getElementById('sgd-cal-clear-btn');
        var closeFoot = document.getElementById('sgd-cal-close-btn');
        if (!wrap || !hiddenInp || !triggerBtn || !popover || !daysGrid) return;

        var hariShort = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
        var bulanShort = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        var bulanFull = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        var now = new Date();
        var todayY = now.getFullYear();
        var todayM = now.getMonth();
        var todayD = now.getDate();

        function pad2(n) { return n < 10 ? '0' + n : String(n); }
        function toYmd(y, m, d) { return y + '-' + pad2(m + 1) + '-' + pad2(d); }
        function parseYmd(str) {
            var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec((str || '').trim());
            if (!m) return null;
            return { y: parseInt(m[1], 10), m: parseInt(m[2], 10) - 1, d: parseInt(m[3], 10) };
        }
        function formatIndo(y, m, d) {
            var dt = new Date(y, m, d);
            return hariShort[dt.getDay()] + ', ' + d + ' ' + bulanShort[m] + ' ' + y;
        }

        var initParsed = parseYmd(hiddenInp.value);
        var viewYear = initParsed ? initParsed.y : todayY;
        var viewMonth = initParsed ? initParsed.m : todayM;

        function setDeadline(ymd) {
            hiddenInp.value = ymd || '';
            var p = parseYmd(ymd);
            if (p) {
                textEl.textContent = formatIndo(p.y, p.m, p.d);
                triggerBtn.classList.add('has-value');
                if (clearBtn) clearBtn.style.display = '';
                viewYear = p.y;
                viewMonth = p.m;
            } else {
                textEl.textContent = 'Pilih tanggal...';
                triggerBtn.classList.remove('has-value');
                if (clearBtn) clearBtn.style.display = 'none';
            }
            renderCalendar();
        }

        function renderCalendar() {
            monthLabel.textContent = bulanFull[viewMonth] + ' ' + viewYear;
            daysGrid.innerHTML = '';

            var firstDay = new Date(viewYear, viewMonth, 1).getDay(); // 0=Sun..6=Sat
            var mondayOffset = (firstDay + 6) % 7; // 0=Mon..6=Sun
            var daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
            var selectedYmd = hiddenInp.value;
            var todayYmd = toYmd(todayY, todayM, todayD);

            for (var i = 0; i < mondayOffset; i++) {
                var blank = document.createElement('span');
                blank.className = 'sgd-cal-day is-empty';
                daysGrid.appendChild(blank);
            }

            for (var d = 1; d <= daysInMonth; d++) {
                var ymd = toYmd(viewYear, viewMonth, d);
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'sgd-cal-day';
                btn.textContent = String(d);
                btn.setAttribute('data-ymd', ymd);
                var dow = (mondayOffset + d - 1) % 7;
                if (dow >= 5) btn.classList.add('is-weekend');
                if (ymd === todayYmd) btn.classList.add('is-today');
                if (ymd === selectedYmd) btn.classList.add('is-selected');
                btn.addEventListener('click', (function(picked) {
                    return function() {
                        setDeadline(picked);
                        closePopover();
                    };
                })(ymd));
                daysGrid.appendChild(btn);
            }
        }

        function openPopover() {
            var p = parseYmd(hiddenInp.value);
            if (p) {
                viewYear = p.y;
                viewMonth = p.m;
            }
            renderCalendar();
            popover.classList.add('open');
            triggerBtn.setAttribute('aria-expanded', 'true');
        }

        function closePopover() {
            popover.classList.remove('open');
            triggerBtn.setAttribute('aria-expanded', 'false');
        }

        triggerBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            if (popover.classList.contains('open')) {
                closePopover();
            } else {
                openPopover();
            }
        });

        if (clearBtn) {
            clearBtn.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                setDeadline('');
            });
        }

        if (clearFoot) {
            clearFoot.addEventListener('click', function() {
                setDeadline('');
                closePopover();
            });
        }

        if (closeFoot) {
            closeFoot.addEventListener('click', closePopover);
        }

        if (prevBtn) {
            prevBtn.addEventListener('click', function() {
                viewMonth--;
                if (viewMonth < 0) { viewMonth = 11; viewYear--; }
                renderCalendar();
            });
        }

        if (nextBtn) {
            nextBtn.addEventListener('click', function() {
                viewMonth++;
                if (viewMonth > 11) { viewMonth = 0; viewYear++; }
                renderCalendar();
            });
        }

        popover.querySelectorAll('.sgd-cal-quick-btn').forEach(function(qbtn) {
            qbtn.addEventListener('click', function() {
                var offset = parseInt(qbtn.getAttribute('data-offset') || '0', 10) || 0;
                var target = new Date(todayY, todayM, todayD + offset);
                setDeadline(toYmd(target.getFullYear(), target.getMonth(), target.getDate()));
                closePopover();
            });
        });

        document.addEventListener('click', function(e) {
            if (!wrap.contains(e.target)) {
                closePopover();
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && popover.classList.contains('open')) {
                closePopover();
            }
        });
    })();
})();
</script>
