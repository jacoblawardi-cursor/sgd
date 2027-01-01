<?php
/**
 * SGD Heroes 1.0 — Operations Hub (PMO, Finance, Management & Work Setup / Projects v2)
 * Handles:
 *  - ?sgd_page=pmo         (05 — PMO: Hari Ini, Projects v2, Kendali Dependensi, Paket Penagihan)
 *  - ?sgd_page=finance     (06 — Finance: Hari Ini, Tinjau Paket Penagihan, Draf Invoice, Piutang)
 *  - ?sgd_page=management  (07 — Management: Hari Ini, Tinjau Perubahan & Persetujuan Proyek)
 *  - ?sgd_page=work-setup  (04 — Work Setup: Templat Checklist, Buat Checklist, Impor CSV/Spreadsheet)
 */
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! is_user_logged_in() ) {
    echo '<div class="sgd-flash-banner sgd-flash-error">⚠️ Silakan masuk terlebih dahulu.</div>';
    return;
}

if ( function_exists( 'sgd_ensure_operations_suite_schema' ) ) {
    sgd_ensure_operations_suite_schema();
}
if ( function_exists( 'sgd_ensure_todo_list_schema' ) ) {
    sgd_ensure_todo_list_schema();
}

global $wpdb;
$user_id    = get_current_user_id();
$can_manage = function_exists( 'sgd_user_can_manage_todo_list' ) ? sgd_user_can_manage_todo_list( $user_id ) : current_user_can( 'administrator' );
$page_mode  = sanitize_key( $_GET['sgd_page'] ?? 'pmo' );
if ( $page_mode === 'portofolio' ) {
    $page_mode = 'pmo';
}
$ops_nonce  = wp_create_nonce( 'sgd_ops_action' );
$ico        = function_exists( 'sgd_figma_icon' ) ? 'sgd_figma_icon' : null;
$all_users  = get_users( [ 'orderby' => 'display_name', 'order' => 'ASC' ] );
$all_projs  = function_exists( 'sgd_get_projects' ) ? sgd_get_projects( false ) : [];
$approved_projs = function_exists( 'sgd_get_approved_projects' ) ? sgd_get_approved_projects() : $all_projs;
$pending_projs  = array_values( array_filter( $all_projs, fn( $p ) => in_array( (string) ( $p->approval_status ?? 'approved' ), [ 'pending_approval', 'changes_requested' ], true ) ) );
$is_dir_adm     = current_user_can( 'administrator' ) || ( function_exists( 'sgd_get_user_role_tier' ) && sgd_get_user_role_tier( $user_id ) === 'direktur' );
$open_reg_form  = ! empty( $_GET['register_project'] );
$view_proj_id   = max( 0, (int) ( $_GET['project_id'] ?? 0 ) );
$view_proj      = null;
if ( $view_proj_id > 0 ) {
    foreach ( $all_projs as $ap ) {
        if ( (int) $ap->id === $view_proj_id ) {
            $view_proj = $ap;
            break;
        }
    }
}
$todo_nonce_ops = wp_create_nonce( 'sgd_todo_list_action' );
$reg_proj_url   = add_query_arg( [ 'sgd_page' => 'pmo', 'register_project' => '1' ], home_url( '/' ) ) . '#sgd-register-project';
$proj_modes = function_exists( 'sgd_get_project_modes' ) ? sgd_get_project_modes() : [];
$t_todo     = $wpdb->prefix . 'sgd_todo_list';
$t_proj     = $wpdb->prefix . 'sgd_projects';

$packages   = function_exists( 'sgd_get_billing_packages' ) ? sgd_get_billing_packages() : [];
$changes    = function_exists( 'sgd_get_scope_changes' ) ? sgd_get_scope_changes() : [];
$templates  = function_exists( 'sgd_get_checklist_templates' ) ? sgd_get_checklist_templates() : [];
$fmt_rp     = function_exists( 'sgd_format_rupiah' ) ? 'sgd_format_rupiah' : function( $n ) { return 'Rp ' . number_format( (int) $n, 0, ',', '.' ); };

if ( ! $can_manage ) {
    echo '<div class="sgd-fig-ops-wrap"><div class="sgd-fig-card"><strong>Akses Terbatas</strong><p style="margin:6px 0 0; color:var(--fig-muted); font-size:13px;">Modul operasional PMO, Finance, Management, dan Work Setup hanya tersedia untuk Supervisor, Manager, dan Direktur.</p></div></div>';
    return;
}

// Shared sub-navigation across the 4 operational suites (hidden inside Figma PMO / Project Workspace)
$is_proj_workspace = ( $page_mode === 'pmo' );
?>
<div class="sgd-fig-ops-wrap<?php echo $is_proj_workspace ? ' is-proj-detail' : ''; ?>" id="sgd-fig-ops-root">
    <?php if ( $page_mode !== 'pmo' ) : ?>
        <div class="sgd-fig-ops-tabs" id="sgd-ops-top-tabs">
            <a href="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-ops-tab <?php echo $page_mode === 'pmo' ? 'is-active' : ''; ?>">Portofolio Proyek</a>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'work-setup' ) ); ?>" class="sgd-fig-ops-tab <?php echo $page_mode === 'work-setup' ? 'is-active' : ''; ?>">Work Setup &amp; Templat</a>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'finance' ) ); ?>" class="sgd-fig-ops-tab <?php echo $page_mode === 'finance' ? 'is-active' : ''; ?>">Finance &amp; Piutang</a>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'management' ) ); ?>" class="sgd-fig-ops-tab <?php echo $page_mode === 'management' ? 'is-active' : ''; ?>">Management</a>
        </div>
    <?php endif; ?>

<?php if ( $page_mode === 'work-setup' ) : ?>
    <!-- ===================================================================== -->
    <!-- 04 — WORK SETUP: TEMPLAT CHECKLIST, BUAT CHECKLIST & IMPOR CSV        -->
    <!-- ===================================================================== -->
    <div class="sgd-fig-page-head" style="margin-bottom:0;">
        <div>
            <h1 class="sgd-fig-h1">Work Setup</h1>
            <p class="sgd-fig-sub">Templat checklist, pembuatan tugas berurutan (prasyarat), dan impor CSV/Spreadsheet</p>
        </div>
        <a href="<?php echo esc_url( sgd_get_portal_url( 'todo-list' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">Buka To Do List</a>
    </div>

    <!-- 1. GUNAKAN TEMPLAT CHECKLIST -->
    <section>
        <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">Templat checklist (<?php echo count( $templates ); ?>)</h2>
        <div style="display:flex; flex-direction:column; gap:10px;">
            <?php foreach ( $templates as $tpl ): ?>
                <div class="sgd-fig-card" style="display:flex; flex-direction:column; gap:10px;">
                    <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px;">
                        <div>
                            <div style="font-size:15.5px; font-weight:700; color:var(--fig-ink);"><?php echo esc_html( $tpl->name ); ?></div>
                            <?php if ( ! empty( $tpl->description ) ): ?>
                                <div style="font-size:12.5px; color:var(--fig-muted); margin-top:2px;"><?php echo esc_html( $tpl->description ); ?></div>
                            <?php endif; ?>
                        </div>
                        <span class="sgd-fig-pill is-gold"><?php echo count( $tpl->items_list ); ?> langkah · +<?php echo (int) $tpl->default_reward; ?> Gems</span>
                    </div>

                    <ol style="margin:0; padding-left:18px; font-size:13px; color:var(--fig-ink); display:flex; flex-direction:column; gap:3px;">
                        <?php foreach ( $tpl->items_list as $step ): ?>
                            <li><?php echo esc_html( $step ); ?></li>
                        <?php endforeach; ?>
                    </ol>

                    <div class="sgd-fig-task-sep"></div>

                    <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'work-setup' ) ); ?>" style="display:flex; flex-direction:column; gap:8px; margin:0;">
                        <input type="hidden" name="sgd_action" value="sgd_ops_apply_checklist_template">
                        <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                        <input type="hidden" name="return_page" value="todo-list">
                        <input type="hidden" name="template_id" value="<?php echo (int) $tpl->id; ?>">
                        <div class="sgd-fig-form-grid-2">
                            <select name="project_id" class="sgd-form-select" required>
                                <option value="">— Pilih Proyek Terdaftar * —</option>
                                <?php foreach ( $approved_projs as $pr ): ?>
                                    <option value="<?php echo (int) $pr->id; ?>" <?php selected( $view_proj_id, (int) $pr->id ); ?>><?php echo esc_html( $pr->name ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select name="assigned_to" class="sgd-form-select">
                                <option value="0">Semua Tim</option>
                                <?php foreach ( $all_users as $u ): ?>
                                    <option value="<?php echo (int) $u->ID; ?>"><?php echo esc_html( $u->display_name ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px;">
                            <label style="display:inline-flex; align-items:center; gap:7px; font-size:12.5px; color:var(--fig-ink); cursor:pointer;">
                                <input type="checkbox" name="chain_prerequisites" value="1" checked style="accent-color:var(--fig-forest);">
                                <span>Aktifkan prasyarat berurutan (langkah 2 menunggu langkah 1 selesai)</span>
                            </label>
                            <?php if ( empty( $approved_projs ) ): ?>
                                <a href="<?php echo esc_url( $reg_proj_url ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">+ Daftarkan proyek dulu</a>
                            <?php else: ?>
                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Gunakan templat ini</button>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- 2. BUAT CHECKLIST BARU -->
    <section>
        <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">+ Buat templat checklist baru</h2>
        <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'work-setup' ) ); ?>" class="sgd-fig-form-card">
            <input type="hidden" name="sgd_action" value="sgd_ops_save_checklist_template">
            <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
            <input type="hidden" name="return_page" value="work-setup">
            <div class="sgd-fig-form-grid-2">
                <div>
                    <label class="sgd-form-label">Nama templat *</label>
                    <input type="text" name="template_name" class="sgd-form-input" placeholder="Contoh: Pemasangan Chiller Baru" required>
                </div>
                <div>
                    <label class="sgd-form-label">Imbalan default per tugas (Gems)</label>
                    <input type="number" name="default_reward" class="sgd-form-input" value="200" min="0" step="50">
                </div>
            </div>
            <div>
                <label class="sgd-form-label">Deskripsi singkat</label>
                <input type="text" name="template_desc" class="sgd-form-input" placeholder="Catatan singkat kegunaan templat...">
            </div>
            <div>
                <label class="sgd-form-label">Daftar langkah checklist (1 baris = 1 tugas) *</label>
                <textarea name="template_items" rows="4" class="sgd-form-textarea" placeholder="Cek material di gudang&#10;Pemasangan unit utama&#10;Uji fungsi dan foto bukti" required></textarea>
            </div>
            <div style="display:flex; justify-content:flex-end;">
                <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Simpan templat checklist</button>
            </div>
        </form>
    </section>

    <!-- 3. IMPOR CSV / SPREADSHEET KE TO DO LIST (FIGMA 61:4843-61:4975) -->
    <section>
        <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">Impor Excel / CSV ke To Do List</h2>
        <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'work-setup' ) ); ?>" class="sgd-fig-form-card">
            <input type="hidden" name="sgd_action" value="sgd_ops_import_todo_csv">
            <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
            <input type="hidden" name="return_page" value="todo-list">
            <p style="font-size:12.5px; color:var(--fig-muted); margin:0;">
                Tempel baris dari Excel / Google Sheets dengan format: <code>Judul Tugas, Imbalan, YYYY-MM-DD</code> (kolom imbalan &amp; tenggat opsional).
            </p>
            <div class="sgd-fig-form-grid-2">
                <div>
                    <label class="sgd-form-label">Target Proyek Terdaftar * (<a href="<?php echo esc_url( $reg_proj_url ); ?>" style="color:var(--fig-forest);">+ Daftar baru</a>)</label>
                    <select name="project_id" class="sgd-form-select" required>
                        <option value="">— Pilih Proyek Terdaftar * —</option>
                        <?php foreach ( $approved_projs as $pr ): ?>
                            <option value="<?php echo (int) $pr->id; ?>" <?php selected( $view_proj_id, (int) $pr->id ); ?>><?php echo esc_html( $pr->name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="sgd-form-label">Tugaskan kepada</label>
                    <select name="assigned_to" class="sgd-form-select">
                        <option value="0">Semua Tim</option>
                        <?php foreach ( $all_users as $u ): ?>
                            <option value="<?php echo (int) $u->ID; ?>"><?php echo esc_html( $u->display_name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div>
                <label class="sgd-form-label">Baris CSV / Excel *</label>
                <textarea name="csv_rows" rows="4" class="sgd-form-textarea" placeholder="Judul Tugas, Imbalan, Tenggat&#10;Cuci AC Unit 201, 200, 2026-12-30&#10;Cek Drainase Unit 203, 150, 2026-12-31" required></textarea>
            </div>
            <div style="display:flex; justify-content:flex-end;">
                <?php if ( empty( $approved_projs ) ): ?>
                    <a href="<?php echo esc_url( $reg_proj_url ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">+ Daftarkan proyek terlebih dahulu</a>
                <?php else: ?>
                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Impor ke To Do List</button>
                <?php endif; ?>
            </div>
        </form>
    </section>

<?php elseif ( $page_mode === 'pmo' ) :
    // =========================================================================
    // 03 & 05 — PORTOFOLIO PROYEK (SIMPLE / ADVANCED) & PMO
    // =========================================================================
    $blocked_deps = (array) $wpdb->get_results(
        "SELECT t.*, p.name AS project_name
         FROM `$t_todo` t
         LEFT JOIN `$t_proj` p ON t.project_id = p.id
         WHERE t.status = 'blocked' OR t.prerequisite_todo_id > 0
         ORDER BY (t.status = 'blocked') DESC, t.id DESC
         LIMIT 20"
    );
    $draft_pkgs = array_filter( $packages, fn( $b ) => in_array( $b->status, [ 'draft', 'revision_needed' ], true ) );
    $pending_chg_cnt = count( array_filter( $changes, fn( $c ) => $c->status === 'pending' ) );

    $purpose_labels = [ 'klien' => 'Klien', 'internal' => 'Internal', 'operasi' => 'Operasi' ];
    $pattern_labels = [ 'one_time' => 'Satu kali', 'recurring' => 'Berulang', 'continuous' => 'Kontinu' ];

    if ( $view_proj ) :
        // =====================================================================
        // FIGMA 62:1483 — SIMPLE PROJECT & PREREQUISITE RULES WORKSPACE
        // =====================================================================
        $vp_id      = (int) $view_proj->id;
        $vp_ap      = (string) ( $view_proj->approval_status ?? 'approved' );
        $vp_comp    = (string) ( $view_proj->complexity_mode ?? ( ( (string) ( $view_proj->project_mode ?? 'simple' ) ) === 'advanced' ? 'advanced' : 'simple' ) );
        $vp_is_adv  = ( $vp_comp === 'advanced' );
        $vp_purp    = (string) ( $view_proj->business_purpose ?? ( ( (string) ( $view_proj->project_mode ?? '' ) ) === 'internal' ? 'internal' : ( ( (string) ( $view_proj->project_mode ?? '' ) ) === 'continuous_ops' ? 'operasi' : 'klien' ) ) );
        $vp_patt    = (string) ( $view_proj->execution_pattern ?? ( ( (string) ( $view_proj->project_mode ?? '' ) ) === 'annual_contract' ? 'recurring' : ( ( (string) ( $view_proj->project_mode ?? '' ) ) === 'continuous_ops' ? 'continuous' : 'one_time' ) ) );
        $vp_pic     = ! empty( $view_proj->pic_user_id ) ? get_user_by( 'id', (int) $view_proj->pic_user_id ) : ( ! empty( $view_proj->manager_id ) ? get_user_by( 'id', (int) $view_proj->manager_id ) : null );
        $vp_todos   = (array) $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM `$t_todo` WHERE project_id = %d ORDER BY id ASC",
            $vp_id
        ) );

        // Evaluate prerequisite rules & task readiness across project checklist
        $vp_todo_by_id = [];
        foreach ( $vp_todos as $vt_row ) {
            $vp_todo_by_id[ (int) $vt_row->id ] = $vt_row;
        }

        $vp_total_c  = count( $vp_todos );
        $vp_done_c   = 0;
        $vp_blk_c    = 0;
        $vp_prereq_c = 0;
        $vp_ready_c  = 0;
        $vp_wait_c   = 0;
        $vp_steps    = [];

        foreach ( $vp_todos as $vt_row ) {
            $vt_st     = (string) ( $vt_row->status ?? 'open' );
            $pre_id    = (int) ( $vt_row->prerequisite_todo_id ?? 0 );
            $pre_title = '';
            $is_locked = false;

            if ( $pre_id > 0 ) {
                $vp_prereq_c++;
                if ( isset( $vp_todo_by_id[ $pre_id ] ) ) {
                    $pre_obj   = $vp_todo_by_id[ $pre_id ];
                    $pre_title = (string) $pre_obj->title;
                    $is_locked = ( (string) $pre_obj->status !== 'closed' );
                } elseif ( function_exists( 'sgd_get_todo_prerequisite_lock' ) ) {
                    $lk        = sgd_get_todo_prerequisite_lock( $vt_row );
                    $pre_title = (string) ( $lk['prereq_title'] ?? '' );
                    $is_locked = ! empty( $lk['locked'] );
                }
            }

            if ( $vt_st === 'closed' ) {
                $vp_done_c++;
            } elseif ( $vt_st === 'blocked' ) {
                $vp_blk_c++;
            } elseif ( $is_locked ) {
                $vp_wait_c++;
            } else {
                $vp_ready_c++;
            }

            $raw_rule  = (string) ( $vt_row->prerequisite_rule ?? '' );
            $r_logic   = 'and';
            $r_type    = 'done_required';
            if ( $raw_rule !== '' ) {
                if ( strpos( $raw_rule, ':' ) !== false ) {
                    list( $p_lg, $p_tp ) = explode( ':', $raw_rule, 2 );
                    $r_logic = ( strtolower( $p_lg ) === 'or' ) ? 'or' : 'and';
                    if ( $p_tp !== '' ) {
                        $r_type = sanitize_key( $p_tp );
                    }
                } else {
                    $r_type = sanitize_key( $raw_rule );
                }
            }

            $vp_steps[] = [
                'item'       => $vt_row,
                'status'     => $vt_st,
                'prereq_id'  => $pre_id,
                'prereq_lbl' => $pre_title !== '' ? $pre_title : ( $pre_id > 0 ? '#' . $pre_id : '' ),
                'is_locked'  => $is_locked,
                'rule_logic' => $r_logic,
                'rule_type'  => $r_type,
            ];
        }

        $vp_rule_type_labels = [
            'done_required'     => 'Tugas selesai',
            'verified_required' => 'Tugas terverifikasi',
            'material_ready'    => 'Material / peralatan',
            'authorization'     => 'Otorisasi',
            'schedule_ready'    => 'Waktu / jadwal',
        ];
        $vp_prereq_json = [];
        foreach ( $vp_steps as $s_idx => $sm ) {
            $vt_j = $sm['item'];
            $vp_prereq_json[] = [
                'id'         => (int) $vt_j->id,
                'num'        => (int) ( $s_idx + 1 ),
                'title'      => (string) $vt_j->title,
                'status'     => (string) $sm['status'],
                'prereqId'   => (int) $sm['prereq_id'],
                'prereqLbl'  => (string) $sm['prereq_lbl'],
                'logic'      => (string) $sm['rule_logic'],
                'ruleType'   => (string) $sm['rule_type'],
            ];
        }

        $vp_is_appr  = ( $vp_ap === '' || $vp_ap === 'approved' );
        $vp_ws_url   = add_query_arg( [ 'sgd_page' => 'work-setup', 'project_id' => $vp_id ], home_url( '/' ) );
        $vp_td_url   = add_query_arg( [ 'sgd_page' => 'todo-list', 'project_id' => $vp_id ], home_url( '/' ) );
        $vp_code     = ! empty( $view_proj->project_code ) ? (string) $view_proj->project_code : sprintf( 'PRJ-%02d', $vp_id );
        $vp_axes_str = ( $purpose_labels[ $vp_purp ] ?? 'Klien' ) . ' / ' . ( $vp_is_adv ? 'Advanced' : 'Simple' ) . ' / ' . ( $pattern_labels[ $vp_patt ] ?? 'Satu kali' );

        // Format location & compact Indonesian date range (e.g. "Unit 203 · 05–06 Jan 2027")
        $vp_loc_str = trim( (string) ( ! empty( $view_proj->client_property ) ? $view_proj->client_property : ( $view_proj->address ?? '' ) ) );
        $vp_sd_raw  = ( ! empty( $view_proj->start_date ) && $view_proj->start_date !== '0000-00-00' ) ? strtotime( $view_proj->start_date ) : false;
        $vp_td_raw  = ( ! empty( $view_proj->target_date ) && $view_proj->target_date !== '0000-00-00' ) ? strtotime( $view_proj->target_date ) : false;
        $vp_sched   = '';
        if ( $vp_sd_raw && $vp_td_raw ) {
            if ( date( 'Y-m-d', $vp_sd_raw ) === date( 'Y-m-d', $vp_td_raw ) ) {
                $vp_sched = date_i18n( 'd M Y', $vp_sd_raw );
            } elseif ( date( 'Y-m', $vp_sd_raw ) === date( 'Y-m', $vp_td_raw ) ) {
                $vp_sched = date_i18n( 'd', $vp_sd_raw ) . '–' . date_i18n( 'd M Y', $vp_td_raw );
            } elseif ( date( 'Y', $vp_sd_raw ) === date( 'Y', $vp_td_raw ) ) {
                $vp_sched = date_i18n( 'd M', $vp_sd_raw ) . ' – ' . date_i18n( 'd M Y', $vp_td_raw );
            } else {
                $vp_sched = date_i18n( 'd M Y', $vp_sd_raw ) . ' – ' . date_i18n( 'd M Y', $vp_td_raw );
            }
        } elseif ( $vp_td_raw ) {
            $vp_sched = date_i18n( 'd M Y', $vp_td_raw );
        } elseif ( $vp_sd_raw ) {
            $vp_sched = date_i18n( 'd M Y', $vp_sd_raw );
        } elseif ( ! empty( $view_proj->business_category ) ) {
            $vp_sched = trim( (string) $view_proj->business_category );
        }
        $vp_line2_parts = array_values( array_filter( [ $vp_loc_str, $vp_sched ] ) );
        $vp_line2_str   = ! empty( $vp_line2_parts ) ? implode( ' · ', $vp_line2_parts ) : 'Lokasi belum diisi';

        // Checklist subtitle after "Checklist · "
        $vp_raw_scope = trim( (string) ( $view_proj->scope_summary ?? '' ) );
        if ( $vp_raw_scope !== '' ) {
            $vp_first_line = trim( (string) preg_split( '/[\r\n\.]+/', $vp_raw_scope )[0] );
            $vp_chk_name   = mb_strimwidth( $vp_first_line !== '' ? $vp_first_line : $vp_raw_scope, 0, 38, '…' );
        } elseif ( ! empty( $view_proj->business_category ) ) {
            $vp_chk_name = mb_strimwidth( trim( (string) $view_proj->business_category ), 0, 38, '…' );
        } else {
            $vp_chk_name = $vp_total_c > 0 ? 'Daftar tugas proyek' : 'Belum ada tugas';
        }

        $vp_proj_changes  = array_values( array_filter( $changes, fn( $c ) => (int) ( $c->project_id ?? 0 ) === $vp_id ) );
        $vp_pend_chg_cnt  = count( array_filter( $vp_proj_changes, fn( $c ) => (string) $c->status === 'pending' ) );
        $vp_billing_ready = ( $vp_total_c > 0 && $vp_done_c === $vp_total_c && $vp_blk_c === 0 );
        $vp_auto_open_chk = ( isset( $_GET['view'] ) && sanitize_key( $_GET['view'] ) === 'checklist' );
        $vp_dots_axes     = ( $purpose_labels[ $vp_purp ] ?? 'Klien' ) . ' · ' . ( $vp_is_adv ? 'Advanced' : 'Simple' ) . ' · ' . ( $pattern_labels[ $vp_patt ] ?? 'Satu kali' );
?>
        <?php if ( ! $vp_is_appr && $vp_ap !== 'closed' ) : ?>
            <!-- ========================================================= -->
            <!-- FIGMA 61:3560 — PERSETUJUAN PROYEK (TINJAU SEBELUM AKTIVASI) -->
            <!-- ========================================================= -->
            <div class="sgd-fig-proj-workspace">
                <header class="sgd-fig-proj-appbar">
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-proj-back" aria-label="Kembali ke Portofolio">
                        <svg class="sgd-fig-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M14.5 6.5L9 12l5.5 5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </a>
                    <div class="sgd-fig-proj-appbar-titles">
                        <span class="sgd-fig-proj-appbar-title">Persetujuan proyek</span>
                        <span class="sgd-fig-proj-appbar-sub">Management &middot; Otorisasi</span>
                    </div>
                </header>

                <div class="sgd-fig-proj-hero">
                    <h1 class="sgd-fig-proj-h1">Tinjau sebelum aktivasi</h1>
                    <p class="sgd-fig-proj-code-line">Otorisasi &middot; Reviewer berwenang</p>
                </div>

                <div class="sgd-fig-proj-status-card">
                    <h2 class="sgd-fig-proj-status-title"><?php echo esc_html( $view_proj->name ); ?></h2>
                    <p class="sgd-fig-proj-status-line"><?php echo esc_html( $vp_dots_axes ); ?></p>
                    <p class="sgd-fig-proj-status-line"><?php echo esc_html( $vp_line2_str ); ?></p>
                </div>

                <section class="sgd-fig-proj-section">
                    <h2 class="sgd-fig-proj-sec-head">Dasar persetujuan</h2>
                    <div class="sgd-fig-summary-row">
                        <span class="sgd-fig-summary-lbl">Lingkup</span>
                        <span class="sgd-fig-summary-val"><?php echo esc_html( $vp_chk_name ); ?></span>
                    </div>
                    <div class="sgd-fig-summary-row">
                        <span class="sgd-fig-summary-lbl">PIC / Manajer</span>
                        <span class="sgd-fig-summary-val"><?php echo esc_html( $vp_pic ? $vp_pic->display_name : 'Belum ditetapkan' ); ?></span>
                    </div>
                    <div class="sgd-fig-summary-row">
                        <span class="sgd-fig-summary-lbl">Pekerjaan awal</span>
                        <span class="sgd-fig-summary-val"><?php echo esc_html( 'JOB-01 · ' . ( ! empty( $view_proj->business_category ) ? $view_proj->business_category : 'Maintenance' ) ); ?></span>
                    </div>
                </section>

                <div class="sgd-fig-prereq-panel">
                    <strong>Batas pekerjaan</strong>
                    <span><?php echo esc_html( $vp_raw_scope !== '' ? $vp_raw_scope : 'Lingkup sesuai pengajuan proyek.' ); ?> Perbaikan tambahan memerlukan perubahan lingkup.</span>
                </div>

                <div class="sgd-fig-proj-billing-note">
                    <p class="sgd-fig-proj-billing-title">Menunggu persetujuan</p>
                    <p class="sgd-fig-proj-billing-desc">Draf tidak dapat ditugaskan. Sistem membuat catatan persetujuan dan mengaktifkan lingkup saat disetujui.</p>
                </div>

                <?php if ( $is_dir_adm ) : ?>
                    <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-proj-footer" style="display:flex; flex-direction:column; gap:8px; margin-bottom:0;">
                        <input type="hidden" name="sgd_action" value="sgd_ops_approve_project">
                        <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                        <input type="hidden" name="return_page" value="pmo">
                        <input type="hidden" name="return_project_id" value="<?php echo $vp_id; ?>">
                        <input type="hidden" name="project_id" value="<?php echo $vp_id; ?>">
                        <button type="submit" name="decision" value="approved" class="sgd-fig-cta-lg">Setujui &amp; aktifkan</button>
                        <button type="submit" name="decision" value="changes_requested" class="sgd-fig-proj-outline-btn">Kembalikan ke draf</button>
                    </form>
                <?php else : ?>
                    <div class="sgd-fig-proj-footer">
                        <a href="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-proj-outline-btn">Kembali ke Portofolio</a>
                    </div>
                <?php endif; ?>
            </div>
        <?php else : ?>
        <div class="sgd-fig-proj-workspace">
            <!-- TOP FOREST GREEN WORKSPACE BAR (FIGMA 61:3596) -->
            <header class="sgd-fig-proj-appbar">
                <a href="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-proj-back" aria-label="Kembali ke Portofolio">
                    <svg class="sgd-fig-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M14.5 6.5L9 12l5.5 5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </a>
                <div class="sgd-fig-proj-appbar-titles">
                    <span class="sgd-fig-proj-appbar-title"><?php echo $vp_is_adv ? 'Proyek lanjutan' : 'Proyek sederhana'; ?></span>
                    <span class="sgd-fig-proj-appbar-sub">Manager / PMO &middot; Workspace</span>
                </div>
            </header>

            <!-- PROJECT TITLE & CODE / AXES SUBTITLE -->
            <div class="sgd-fig-proj-hero">
                <h1 class="sgd-fig-proj-h1"><?php echo esc_html( $view_proj->name ); ?></h1>
                <p class="sgd-fig-proj-code-line"><?php echo esc_html( $vp_code . ' · ' . $vp_axes_str ); ?></p>
            </div>

            <!-- STATUS & SCOPE APPROVAL CARD ("Aktif · Lingkup disetujui") -->
            <div class="sgd-fig-proj-status-card">
                <h2 class="sgd-fig-proj-status-title">
                    <?php echo esc_html( $vp_is_appr ? 'Aktif · Lingkup disetujui' : 'Ditutup · Proyek selesai' ); ?>
                </h2>
                <p class="sgd-fig-proj-status-line"><?php echo esc_html( $vp_line2_str ); ?></p>
                <p class="sgd-fig-proj-status-line">
                    PIC <?php echo esc_html( $vp_pic ? $vp_pic->display_name : 'Belum ditetapkan' ); ?> &middot; <?php echo (int) $vp_done_c; ?>/<?php echo (int) $vp_total_c; ?> tugas terverifikasi
                </p>
            </div>

            <?php if ( $vp_is_appr ) : ?>
                <!-- SECTION 1: TUGAS & CHECKLIST (WITH PREREQUISITE READINESS) -->
                <section class="sgd-fig-proj-section">
                    <h2 class="sgd-fig-proj-sec-head">Tugas &amp; checklist</h2>

                    <button type="button"
                            class="sgd-fig-proj-checklist-card"
                            data-open-proj-sheet="sgd-proj-sheet-checklist"
                            aria-label="Buka checklist proyek">
                        <span class="sgd-fig-proj-checklist-body">
                            <span class="sgd-fig-proj-checklist-title">Checklist &middot; <?php echo esc_html( $vp_chk_name ); ?></span>
                            <span class="sgd-fig-proj-checklist-meta">
                                <?php echo (int) $vp_total_c; ?> tugas &middot; <?php echo (int) $vp_prereq_c; ?> prasyarat
                            </span>
                            <span class="sgd-fig-proj-checklist-ready">
                                <?php if ( $vp_total_c > 0 && $vp_done_c === $vp_total_c ) : ?>
                                    Semua tugas terverifikasi
                                <?php else : ?>
                                    <?php echo (int) $vp_ready_c; ?> siap &middot; <?php echo (int) $vp_wait_c; ?> menunggu<?php echo $vp_blk_c > 0 ? ' · ' . (int) $vp_blk_c . ' terblokir' : ''; ?>
                                <?php endif; ?>
                            </span>
                        </span>
                        <span class="sgd-fig-proj-checklist-chev" aria-hidden="true">
                            <?php echo $ico ? $ico( 'chevron', 18 ) : '›'; ?>
                        </span>
                    </button>

                    <button type="button" class="sgd-fig-proj-outline-btn" data-open-proj-sheet="sgd-proj-sheet-add-task">
                        + Buat tugas
                    </button>

                    <button type="button" class="sgd-fig-proj-outline-btn" data-open-proj-sheet="sgd-proj-sheet-template">
                        + Checklist / templat
                    </button>

                    <?php if ( $vp_is_adv ) : ?>
                        <a href="<?php echo esc_url( $vp_ws_url ); ?>" class="sgd-fig-proj-outline-btn">
                            + Impor Excel / CSV (Batch)
                        </a>
                    <?php endif; ?>
                </section>

                <!-- SECTION 2: KENDALI PROYEK -->
                <section class="sgd-fig-proj-section">
                    <h2 class="sgd-fig-proj-sec-head">Kendali proyek</h2>

                    <button type="button" class="sgd-fig-proj-outline-btn" data-open-proj-sheet="sgd-proj-sheet-scope">
                        Tinjau perubahan lingkup<?php echo $vp_pend_chg_cnt > 0 ? ' (' . (int) $vp_pend_chg_cnt . ')' : ''; ?>
                    </button>

                    <button type="button" class="sgd-fig-proj-outline-btn" data-open-proj-sheet="sgd-proj-sheet-closure">
                        Tinjau kesiapan penutupan
                    </button>

                    <button type="button" class="sgd-fig-proj-outline-btn" data-open-proj-sheet="sgd-proj-sheet-settings">
                        Pengaturan &amp; ubah mode
                    </button>

                    <?php if ( $vp_billing_ready ) : ?>
                        <div class="sgd-fig-proj-billing-note is-ready">
                            <p class="sgd-fig-proj-billing-title">Penagihan siap ditinjau</p>
                            <p class="sgd-fig-proj-billing-desc">Seluruh layanan telah terverifikasi dan paket bukti lengkap. Tidak membuat invoice otomatis.</p>
                        </div>
                    <?php else : ?>
                        <div class="sgd-fig-proj-billing-note">
                            <p class="sgd-fig-proj-billing-title">Penagihan belum siap</p>
                            <p class="sgd-fig-proj-billing-desc">Layanan harus terverifikasi dan paket bukti lengkap. Tidak membuat invoice otomatis.</p>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- BOTTOM PRIMARY CTA FOOTER ("Buka checklist") -->
                <div class="sgd-fig-proj-footer">
                    <button type="button" class="sgd-fig-cta-lg" data-open-proj-sheet="sgd-proj-sheet-checklist">
                        Buka checklist
                    </button>
                </div>
            <?php endif; ?>
        </div>

        <?php if ( $vp_is_appr ) : ?>
            <!-- ============================================================= -->
            <!-- SHEET 1: CHECKLIST PEKERJAAN & PRASYARAT (FIGMA 61:3639)      -->
            <!-- ============================================================= -->
            <div class="sgd-fig-detail-overlay<?php echo $vp_auto_open_chk ? ' open' : ''; ?>"
                 id="sgd-proj-sheet-checklist"
                 aria-hidden="<?php echo $vp_auto_open_chk ? 'false' : 'true'; ?>"
                 role="dialog"
                 aria-modal="true">
                <div class="sgd-fig-detail-shell">
                    <header class="sgd-fig-detail-appbar">
                        <button type="button" class="sgd-fig-detail-back" data-close-proj-sheet aria-label="Kembali">
                            <svg class="sgd-fig-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M14.5 6.5L9 12l5.5 5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </button>
                        <div class="sgd-fig-proj-appbar-titles">
                            <span class="sgd-fig-detail-appbar-title">Checklist pekerjaan</span>
                            <span class="sgd-fig-proj-appbar-sub">Manager / PMO &middot; <?php echo esc_html( $view_proj->name ); ?></span>
                        </div>
                    </header>

                    <div class="sgd-fig-detail-scroll" style="gap:8px;">
                        <div>
                            <h2 class="sgd-fig-proj-h1" style="font-size:22px; line-height:28px;">Checklist &middot; <?php echo esc_html( $vp_chk_name ); ?></h2>
                            <p class="sgd-fig-proj-code-line" style="margin-top:4px;">
                                <?php echo (int) $vp_total_c; ?> tugas &middot; <?php echo (int) $vp_prereq_c; ?> prasyarat &middot; <?php echo (int) $vp_ready_c; ?> siap &middot; <?php echo (int) $vp_wait_c; ?> menunggu
                            </p>
                        </div>

                        <!-- NOTE · ATURAN PEKERJAAN (FIGMA 61:3648) -->
                        <div class="sgd-fig-proj-billing-note" style="background:var(--fig-forest-tint);">
                            <p class="sgd-fig-proj-billing-title" style="color:var(--fig-forest);">Aturan pekerjaan</p>
                            <p class="sgd-fig-proj-billing-desc">Tugas dengan prasyarat berstatus <strong>Menunggu</strong> hingga syarat selesai atau terverifikasi. Ketuk tugas untuk mengatur prasyaratnya.</p>
                        </div>

                        <?php if ( empty( $vp_steps ) ) : ?>
                            <div class="sgd-fig-card" style="text-align:center; padding:22px 14px;">
                                <strong style="display:block; font-size:14.5px; color:var(--fig-ink);">Checklist masih kosong</strong>
                                <p style="margin:4px 0 0; font-size:13px; color:var(--fig-muted);">Tambahkan tugas pertama atau gunakan templat checklist berurutan.</p>
                            </div>
                        <?php else : ?>
                            <?php foreach ( $vp_steps as $s_idx => $step_meta ) :
                                $vt       = $step_meta['item'];
                                $vt_u     = ! empty( $vt->assigned_to ) ? get_user_by( 'id', (int) $vt->assigned_to ) : null;
                                $vt_st    = $step_meta['status'];
                                $vt_lk    = $step_meta['is_locked'];
                                $pre_id   = $step_meta['prereq_id'];
                                $pre_lbl  = $step_meta['prereq_lbl'];
                                $r_lg_lbl = ( $step_meta['rule_logic'] === 'or' ) ? 'OR' : 'AND';
                                $r_tp_lbl = $vp_rule_type_labels[ $step_meta['rule_type'] ] ?? 'Tugas selesai';

                                if ( $vt_st === 'closed' ) {
                                    $st_cls = 'is-green';
                                    $st_txt = 'Terverifikasi';
                                } elseif ( $vt_st === 'blocked' ) {
                                    $st_cls = 'is-red';
                                    $st_txt = 'Terblokir';
                                } elseif ( $vt_st === 'pending_verification' ) {
                                    $st_cls = 'is-amber';
                                    $st_txt = 'Verifikasi';
                                } elseif ( $vt_st === 'needs_revision' ) {
                                    $st_cls = 'is-amber';
                                    $st_txt = 'Perlu revisi';
                                } elseif ( $vt_lk ) {
                                    $st_cls = 'is-neutral';
                                    $st_txt = 'Menunggu';
                                } else {
                                    $st_cls = 'is-green';
                                    $st_txt = 'Siap';
                                }
                            ?>
                                <div class="sgd-fig-prereq-step-card is-interactive"
                                     role="button"
                                     tabindex="0"
                                     data-open-prereq-task="<?php echo (int) $vt->id; ?>"
                                     aria-label="Atur prasyarat <?php echo esc_attr( $vt->title ); ?>">
                                    <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px;">
                                        <div style="min-width:0; flex:1;">
                                            <div class="sgd-fig-row-title"><?php echo (int) ( $s_idx + 1 ) . '. ' . esc_html( $vt->title ); ?></div>
                                            <div class="sgd-fig-row-sub">
                                                <?php echo esc_html( $vt_u ? $vt_u->display_name : 'Semua Tim' ); ?>
                                                <?php if ( ! empty( $vt->deadline ) && $vt->deadline !== '0000-00-00' ) : ?>
                                                    &middot; <?php echo esc_html( date_i18n( 'd M Y', strtotime( $vt->deadline ) ) ); ?>
                                                <?php endif; ?>
                                                <?php if ( (int) $vt->reward > 0 ) : ?>
                                                    &middot; +<?php echo (int) $vt->reward; ?> Gems
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <span class="sgd-fig-pill <?php echo esc_attr( $st_cls ); ?>"><?php echo esc_html( $st_txt ); ?></span>
                                    </div>

                                    <?php if ( $pre_id > 0 ) : ?>
                                        <div class="sgd-fig-prereq-rule-line<?php echo ! $vt_lk ? ' is-ready' : ''; ?>">
                                            <?php echo $ico ? $ico( $vt_lk ? 'lock' : 'check', 14 ) : ''; ?>
                                            <span style="min-width:0; flex:1;">
                                                <?php if ( $vt_lk ) : ?>
                                                    Menunggu (<?php echo esc_html( $r_lg_lbl . ' · ' . $r_tp_lbl ); ?>): <?php echo esc_html( $pre_lbl ); ?>
                                                <?php else : ?>
                                                    Prasyarat terpenuhi: <?php echo esc_html( $pre_lbl ); ?>
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <p style="font-size:12px; color:var(--fig-muted); margin:2px 0;">
                            Ketuk salah satu langkah di atas untuk membuka editor aturan prasyarat (SEMUA / SALAH SATU).
                        </p>

                        <button type="button" class="sgd-fig-proj-outline-btn" data-switch-proj-sheet="sgd-proj-sheet-add-task">
                            + Tambah tugas
                        </button>
                    </div>

                    <div class="sgd-fig-detail-footer" style="display:flex; flex-direction:column; gap:8px;">
                        <button type="button" class="sgd-fig-cta-lg" data-open-prereq-default>
                            Atur prasyarat tugas
                        </button>
                        <a href="<?php echo esc_url( $vp_td_url ); ?>" class="sgd-fig-proj-outline-btn" style="font-size:13.5px;">
                            Penugasan &amp; To Do List
                        </a>
                    </div>
                </div>
            </div>

            <!-- ============================================================= -->
            <!-- SHEET 1B: PRASYARAT TUGAS — AND / OR (FIGMA 61:3680)          -->
            <!-- ============================================================= -->
            <div class="sgd-fig-detail-overlay" id="sgd-proj-sheet-prereq" aria-hidden="true" role="dialog" aria-modal="true">
                <div class="sgd-fig-detail-shell">
                    <header class="sgd-fig-detail-appbar">
                        <button type="button" class="sgd-fig-detail-back" data-switch-proj-sheet="sgd-proj-sheet-checklist" aria-label="Kembali ke Checklist">
                            <svg class="sgd-fig-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M14.5 6.5L9 12l5.5 5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </button>
                        <div class="sgd-fig-proj-appbar-titles">
                            <span class="sgd-fig-detail-appbar-title">Prasyarat tugas</span>
                            <span class="sgd-fig-proj-appbar-sub" id="sgd-prereq-appbar-sub"><?php echo esc_html( $view_proj->name ); ?></span>
                        </div>
                    </header>

                    <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" style="display:flex; flex-direction:column; flex:1; min-height:0; margin:0;">
                        <input type="hidden" name="sgd_action" value="sgd_ops_save_prerequisite_rule">
                        <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                        <input type="hidden" name="return_page" value="pmo">
                        <input type="hidden" name="return_project_id" value="<?php echo $vp_id; ?>">
                        <input type="hidden" name="prereq_logic" id="sgd-prereq-logic-input" value="and">
                        <input type="hidden" name="prereq_type" id="sgd-prereq-type-input" value="done_required">

                        <div class="sgd-fig-detail-scroll" style="gap:8px;">
                            <div>
                                <h2 class="sgd-fig-proj-h1" style="font-size:21px; line-height:26px;" id="sgd-prereq-heading">Aturan mulai tugas</h2>
                                <p class="sgd-fig-proj-code-line" style="margin-top:4px;">Pilih tugas target lalu tentukan syarat yang harus terpenuhi sebelum dikerjakan.</p>
                            </div>

                            <div>
                                <label class="sgd-form-label" for="sgd-prereq-target-task">Tugas yang diatur</label>
                                <select id="sgd-prereq-target-task" name="todo_id" class="sgd-form-select" required>
                                    <?php foreach ( $vp_steps as $s_idx => $sm ) :
                                        $vt_opt = $sm['item'];
                                    ?>
                                        <option value="<?php echo (int) $vt_opt->id; ?>">
                                            <?php echo (int) ( $s_idx + 1 ) . '. ' . esc_html( $vt_opt->title ); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- KAPAN TUGAS BOLEH DIMULAI? (FIGMA 61:3690) -->
                            <div class="sgd-fig-proj-section" style="margin-top:2px;">
                                <h3 class="sgd-fig-proj-sec-head" style="font-size:14.5px;">Kapan tugas boleh dimulai?</h3>
                                <div class="sgd-fig-logic-toggle" id="sgd-prereq-logic-toggle">
                                    <button type="button" class="sgd-fig-logic-opt is-active" data-logic="and">SEMUA (AND)</button>
                                    <button type="button" class="sgd-fig-logic-opt" data-logic="or">SALAH SATU (OR)</button>
                                </div>
                            </div>

                            <!-- ACTIVE CONDITION CARD -->
                            <div class="sgd-fig-prereq-step-card" id="sgd-prereq-active-card">
                                <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px;">
                                    <div style="min-width:0; flex:1;">
                                        <div class="sgd-fig-row-title" id="sgd-prereq-cond-title">Kondisi 01 &middot; Tugas selesai</div>
                                        <div class="sgd-fig-row-sub" id="sgd-prereq-cond-sub">Belum ada prasyarat aktif — tugas langsung siap.</div>
                                    </div>
                                    <span class="sgd-fig-pill is-neutral" id="sgd-prereq-cond-pill">Opsional</span>
                                </div>
                            </div>

                            <div>
                                <label class="sgd-form-label" for="sgd-prereq-ref-select">Tugas prasyarat (Referensi)</label>
                                <select id="sgd-prereq-ref-select" name="prerequisite_todo_id" class="sgd-form-select">
                                    <option value="0">Tanpa prasyarat — langsung siap dikerjakan</option>
                                    <?php foreach ( $vp_steps as $s_idx => $sm ) :
                                        $vt_ref = $sm['item'];
                                    ?>
                                        <option value="<?php echo (int) $vt_ref->id; ?>">
                                            <?php echo (int) ( $s_idx + 1 ) . '. ' . esc_html( $vt_ref->title ); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- JENIS SYARAT YANG TERSEDIA (FIGMA 61:3698 & 61:3701) -->
                            <div class="sgd-fig-proj-section">
                                <h3 class="sgd-fig-proj-sec-head" style="font-size:14.5px;">Jenis syarat yang tersedia</h3>
                                <div class="sgd-fig-prereq-panel">
                                    <strong>Tugas &amp; verifikasi</strong>
                                    <span>Tugas selesai atau tugas terverifikasi oleh supervisor sebelum langkah ini terbuka.</span>
                                </div>
                                <div class="sgd-fig-prereq-panel">
                                    <strong>Eksternal &amp; waktu</strong>
                                    <span>Kesiapan material / peralatan, otorisasi klien, atau jadwal mulai pekerjaan.</span>
                                </div>
                            </div>

                            <!-- NOTE · VALIDASI DEPENDENSI (FIGMA 61:3704) -->
                            <div class="sgd-fig-proj-billing-note">
                                <p class="sgd-fig-proj-billing-title">Validasi dependensi</p>
                                <p class="sgd-fig-proj-billing-desc">Sistem menolak ketergantungan melingkar (mis. tugas A menunggu B sementara B menunggu A). Status diperbarui otomatis setelah disimpan.</p>
                            </div>

                            <button type="button" class="sgd-fig-proj-outline-btn" data-switch-proj-sheet="sgd-proj-sheet-add-prereq">
                                + Tambah kondisi
                            </button>
                        </div>

                        <div class="sgd-fig-detail-footer">
                            <button type="submit" class="sgd-fig-cta-lg">Simpan aturan</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ============================================================= -->
            <!-- SHEET 1C: TAMBAH PRASYARAT (FIGMA 61:3719)                    -->
            <!-- ============================================================= -->
            <div class="sgd-fig-detail-overlay" id="sgd-proj-sheet-add-prereq" aria-hidden="true" role="dialog" aria-modal="true">
                <div class="sgd-fig-detail-shell">
                    <header class="sgd-fig-detail-appbar">
                        <button type="button" class="sgd-fig-detail-back" data-switch-proj-sheet="sgd-proj-sheet-prereq" aria-label="Kembali ke Prasyarat">
                            <svg class="sgd-fig-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M14.5 6.5L9 12l5.5 5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </button>
                        <div class="sgd-fig-proj-appbar-titles">
                            <span class="sgd-fig-detail-appbar-title">Tambah prasyarat</span>
                            <span class="sgd-fig-proj-appbar-sub">Pilih jenis kondisi mulai</span>
                        </div>
                    </header>

                    <div class="sgd-fig-detail-scroll" style="gap:8px;">
                        <h3 class="sgd-fig-proj-sec-head" style="font-size:14.5px;">Jenis kondisi</h3>

                        <label class="sgd-fig-cond-opt is-active" data-cond-opt="done_required">
                            <input type="radio" name="tmp_prereq_type" value="done_required" checked>
                            <span>
                                <strong>Tugas selesai</strong>
                                <small>Langkah sebelumnya harus sudah dikerjakan oleh tim lapangan.</small>
                            </span>
                        </label>
                        <label class="sgd-fig-cond-opt" data-cond-opt="verified_required">
                            <input type="radio" name="tmp_prereq_type" value="verified_required">
                            <span>
                                <strong>Tugas terverifikasi</strong>
                                <small>Wajib lolos tinjauan bukti &amp; persetujuan supervisor terlebih dahulu.</small>
                            </span>
                        </label>
                        <label class="sgd-fig-cond-opt" data-cond-opt="material_ready">
                            <input type="radio" name="tmp_prereq_type" value="material_ready">
                            <span>
                                <strong>Material / peralatan</strong>
                                <small>Alat atau suku cadang harus tersedia di lokasi sebelum dikerjakan.</small>
                            </span>
                        </label>
                        <label class="sgd-fig-cond-opt" data-cond-opt="authorization">
                            <input type="radio" name="tmp_prereq_type" value="authorization">
                            <span>
                                <strong>Otorisasi</strong>
                                <small>Memerlukan izin akses unit / persetujuan tertulis dari klien atau PIC.</small>
                            </span>
                        </label>
                        <label class="sgd-fig-cond-opt" data-cond-opt="schedule_ready">
                            <input type="radio" name="tmp_prereq_type" value="schedule_ready">
                            <span>
                                <strong>Waktu / jadwal</strong>
                                <small>Pekerjaan hanya boleh dimulai pada slot jadwal yang telah ditentukan.</small>
                            </span>
                        </label>

                        <div>
                            <label class="sgd-form-label" for="sgd-tmp-cond-pic">PIC kondisi</label>
                            <select id="sgd-tmp-cond-pic" class="sgd-form-select">
                                <option value="">Supervisor / PIC Proyek</option>
                                <?php foreach ( $all_users as $u ) : ?>
                                    <option value="<?php echo esc_attr( $u->display_name ); ?>"><?php echo esc_html( $u->display_name ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="sgd-form-label" for="sgd-tmp-cond-note">Konfirmasi yang diperlukan</label>
                            <input type="text" id="sgd-tmp-cond-note" class="sgd-form-input" placeholder="Contoh: Foto unit siap dikerjakan / izin masuk gedung">
                        </div>
                    </div>

                    <div class="sgd-fig-detail-footer">
                        <button type="button" class="sgd-fig-cta-lg" id="sgd-btn-apply-cond">Tambah kondisi</button>
                    </div>
                </div>
            </div>

            <!-- ============================================================= -->
            <!-- SHEET 2: + BUAT TUGAS (WITH PREREQUISITE RULE SELECTOR)       -->
            <!-- ============================================================= -->
            <div class="sgd-fig-detail-overlay" id="sgd-proj-sheet-add-task" aria-hidden="true" role="dialog" aria-modal="true">
                <div class="sgd-fig-detail-shell">
                    <header class="sgd-fig-detail-appbar">
                        <button type="button" class="sgd-fig-detail-back" data-close-proj-sheet aria-label="Kembali">
                            <svg class="sgd-fig-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M14.5 6.5L9 12l5.5 5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </button>
                        <div class="sgd-fig-proj-appbar-titles">
                            <span class="sgd-fig-detail-appbar-title">Buat tugas</span>
                            <span class="sgd-fig-proj-appbar-sub"><?php echo esc_html( $view_proj->name ); ?></span>
                        </div>
                    </header>

                    <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'todo-list' ) ); ?>" style="display:flex; flex-direction:column; flex:1; min-height:0; margin:0;">
                        <input type="hidden" name="sgd_action" value="sgd_todo_save">
                        <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce_ops ); ?>">
                        <input type="hidden" name="return_page" value="pmo">
                        <input type="hidden" name="return_project_id" value="<?php echo $vp_id; ?>">
                        <input type="hidden" name="project_id" value="<?php echo $vp_id; ?>">
                        <input type="hidden" name="status" value="open">
                        <input type="hidden" name="prerequisite_rule" value="done_required">

                        <div class="sgd-fig-detail-scroll">
                            <div>
                                <label class="sgd-form-label" for="sgd-vp-todo-title">Judul tugas *</label>
                                <input type="text" id="sgd-vp-todo-title" name="title" class="sgd-form-input" placeholder="Contoh: Cuci unit indoor &amp; cek drainase" required>
                            </div>

                            <div>
                                <label class="sgd-form-label" for="sgd-vp-todo-asgn">Ditugaskan kepada</label>
                                <select id="sgd-vp-todo-asgn" name="assigned_to" class="sgd-form-select">
                                    <option value="0">Semua Tim</option>
                                    <?php foreach ( $all_users as $u ) : ?>
                                        <option value="<?php echo (int) $u->ID; ?>"><?php echo esc_html( $u->display_name ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="sgd-fig-form-grid-2">
                                <div>
                                    <label class="sgd-form-label" for="sgd-vp-todo-dl">Tenggat (Opsional)</label>
                                    <input type="date" id="sgd-vp-todo-dl" name="deadline" class="sgd-form-input" value="<?php echo esc_attr( ! empty( $view_proj->target_date ) && $view_proj->target_date !== '0000-00-00' ? $view_proj->target_date : '' ); ?>">
                                </div>
                                <div>
                                    <label class="sgd-form-label" for="sgd-vp-todo-rwd">Imbalan (Gems)</label>
                                    <input type="number" id="sgd-vp-todo-rwd" name="reward" class="sgd-form-input" value="200" min="0" step="50">
                                </div>
                            </div>

                            <div>
                                <label class="sgd-form-label" for="sgd-vp-todo-prereq">Aturan prasyarat (Tugas yang harus terverifikasi lebih dulu)</label>
                                <select id="sgd-vp-todo-prereq" name="prerequisite_todo_id" class="sgd-form-select">
                                    <option value="0">Tanpa prasyarat — langsung siap dikerjakan</option>
                                    <?php foreach ( $vp_todos as $idx_p => $pt ) : ?>
                                        <option value="<?php echo (int) $pt->id; ?>">
                                            Menunggu selesai: <?php echo (int) ( $idx_p + 1 ) . '. ' . esc_html( $pt->title ); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="sgd-fig-detail-footer">
                            <button type="submit" class="sgd-fig-cta-lg">Simpan tugas</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ============================================================= -->
            <!-- SHEET 3: + CHECKLIST / TEMPLAT                                -->
            <!-- ============================================================= -->
            <div class="sgd-fig-detail-overlay" id="sgd-proj-sheet-template" aria-hidden="true" role="dialog" aria-modal="true">
                <div class="sgd-fig-detail-shell">
                    <header class="sgd-fig-detail-appbar">
                        <button type="button" class="sgd-fig-detail-back" data-close-proj-sheet aria-label="Kembali">
                            <svg class="sgd-fig-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M14.5 6.5L9 12l5.5 5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </button>
                        <div class="sgd-fig-proj-appbar-titles">
                            <span class="sgd-fig-detail-appbar-title">Checklist / templat</span>
                            <span class="sgd-fig-proj-appbar-sub"><?php echo esc_html( $view_proj->name ); ?></span>
                        </div>
                    </header>

                    <div class="sgd-fig-detail-scroll">
                        <?php foreach ( $templates as $tpl ) : ?>
                            <div class="sgd-fig-card" style="display:flex; flex-direction:column; gap:9px;">
                                <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px;">
                                    <div>
                                        <div style="font-size:15px; font-weight:700; color:var(--fig-ink);"><?php echo esc_html( $tpl->name ); ?></div>
                                        <?php if ( ! empty( $tpl->description ) ) : ?>
                                            <div style="font-size:12.5px; color:var(--fig-muted); margin-top:2px;"><?php echo esc_html( $tpl->description ); ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <span class="sgd-fig-pill is-green"><?php echo count( $tpl->items_list ); ?> tugas</span>
                                </div>
                                <ol style="margin:0; padding-left:18px; font-size:12.5px; color:var(--fig-ink); display:flex; flex-direction:column; gap:2px;">
                                    <?php foreach ( $tpl->items_list as $step_txt ) : ?>
                                        <li><?php echo esc_html( $step_txt ); ?></li>
                                    <?php endforeach; ?>
                                </ol>
                                <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" style="display:flex; flex-direction:column; gap:8px; margin:0; padding-top:8px; border-top:1px solid var(--fig-border);">
                                    <input type="hidden" name="sgd_action" value="sgd_ops_apply_checklist_template">
                                    <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                                    <input type="hidden" name="return_page" value="pmo">
                                    <input type="hidden" name="return_project_id" value="<?php echo $vp_id; ?>">
                                    <input type="hidden" name="project_id" value="<?php echo $vp_id; ?>">
                                    <input type="hidden" name="template_id" value="<?php echo (int) $tpl->id; ?>">
                                    <select name="assigned_to" class="sgd-form-select">
                                        <option value="0">Ditugaskan ke: Semua Tim</option>
                                        <?php foreach ( $all_users as $u ) : ?>
                                            <option value="<?php echo (int) $u->ID; ?>"><?php echo esc_html( $u->display_name ); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <label style="display:flex; align-items:flex-start; gap:7px; font-size:12.5px; color:var(--fig-ink); cursor:pointer;">
                                        <input type="checkbox" name="chain_prerequisites" value="1" checked style="margin-top:2px; accent-color:var(--fig-forest);">
                                        <span>Aktifkan aturan prasyarat berurutan (1 siap, langkah berikutnya menunggu)</span>
                                    </label>
                                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Terapkan ke proyek ini</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="sgd-fig-detail-footer">
                        <a href="<?php echo esc_url( $vp_ws_url ); ?>" class="sgd-fig-proj-outline-btn" style="min-height:44px; font-size:14px;">
                            + Buat templat baru di Work Setup
                        </a>
                    </div>
                </div>
            </div>

            <!-- ============================================================= -->
            <!-- SHEET 4: TINJAU PERUBAHAN LINGKUP                             -->
            <!-- ============================================================= -->
            <div class="sgd-fig-detail-overlay" id="sgd-proj-sheet-scope" aria-hidden="true" role="dialog" aria-modal="true">
                <div class="sgd-fig-detail-shell">
                    <header class="sgd-fig-detail-appbar">
                        <button type="button" class="sgd-fig-detail-back" data-close-proj-sheet aria-label="Kembali">
                            <svg class="sgd-fig-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M14.5 6.5L9 12l5.5 5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </button>
                        <div class="sgd-fig-proj-appbar-titles">
                            <span class="sgd-fig-detail-appbar-title">Tinjau perubahan lingkup</span>
                            <span class="sgd-fig-proj-appbar-sub"><?php echo esc_html( $view_proj->name ); ?></span>
                        </div>
                    </header>

                    <div class="sgd-fig-detail-scroll">
                        <?php if ( ! empty( $view_proj->scope_summary ) ) : ?>
                            <div class="sgd-fig-proj-status-card">
                                <strong style="font-size:12px; color:var(--fig-muted); text-transform:uppercase; letter-spacing:0.3px;">Lingkup saat ini</strong>
                                <p class="sgd-fig-proj-status-line" style="color:var(--fig-ink); margin-top:2px;"><?php echo esc_html( $view_proj->scope_summary ); ?></p>
                            </div>
                        <?php endif; ?>

                        <?php if ( ! empty( $vp_proj_changes ) ) : ?>
                            <div class="sgd-fig-list-card">
                                <?php foreach ( $vp_proj_changes as $pc_row ) : ?>
                                    <div class="sgd-fig-list-row">
                                        <div style="min-width:0; flex:1;">
                                            <div class="sgd-fig-row-title"><?php echo esc_html( $pc_row->title ); ?></div>
                                            <div class="sgd-fig-row-sub"><?php echo esc_html( ucfirst( (string) $pc_row->change_type ) ); ?><?php echo ! empty( $pc_row->reason ) ? ' · ' . esc_html( $pc_row->reason ) : ''; ?></div>
                                        </div>
                                        <span class="sgd-fig-pill <?php echo $pc_row->status === 'approved' ? 'is-green' : ( $pc_row->status === 'rejected' ? 'is-red' : 'is-amber' ); ?>">
                                            <?php echo $pc_row->status === 'approved' ? 'Disetujui' : ( $pc_row->status === 'rejected' ? 'Ditolak' : 'Menunggu' ); ?>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-form-card" style="margin:0;">
                            <input type="hidden" name="sgd_action" value="sgd_ops_create_scope_change">
                            <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                            <input type="hidden" name="return_page" value="pmo">
                            <input type="hidden" name="return_project_id" value="<?php echo $vp_id; ?>">
                            <input type="hidden" name="project_id" value="<?php echo $vp_id; ?>">
                            <input type="hidden" name="change_type" value="scope">

                            <strong style="font-size:14px; color:var(--fig-ink);">+ Ajukan perubahan lingkup</strong>
                            <div>
                                <label class="sgd-form-label">Judul perubahan *</label>
                                <input type="text" name="change_title" class="sgd-form-input" placeholder="Contoh: Penambahan servis unit kamar kedua" required>
                            </div>
                            <div>
                                <label class="sgd-form-label">Dampak biaya (Rp, opsional)</label>
                                <input type="number" name="cost_delta" class="sgd-form-input" value="0" step="50000">
                            </div>
                            <div>
                                <label class="sgd-form-label">Alasan perubahan</label>
                                <textarea name="change_reason" rows="2" class="sgd-form-textarea" placeholder="Jelaskan alasan perubahan lingkup..."></textarea>
                            </div>
                            <button type="submit" class="sgd-fig-cta-lg">Kirim ke Management</button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- ============================================================= -->
            <!-- SHEET 5: TINJAU KESIAPAN PENUTUPAN                            -->
            <!-- ============================================================= -->
            <div class="sgd-fig-detail-overlay" id="sgd-proj-sheet-closure" aria-hidden="true" role="dialog" aria-modal="true">
                <div class="sgd-fig-detail-shell">
                    <header class="sgd-fig-detail-appbar">
                        <button type="button" class="sgd-fig-detail-back" data-close-proj-sheet aria-label="Kembali">
                            <svg class="sgd-fig-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M14.5 6.5L9 12l5.5 5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </button>
                        <div class="sgd-fig-proj-appbar-titles">
                            <span class="sgd-fig-detail-appbar-title">Tinjau kesiapan penutupan</span>
                            <span class="sgd-fig-proj-appbar-sub"><?php echo esc_html( $view_proj->name ); ?></span>
                        </div>
                    </header>

                    <div class="sgd-fig-detail-scroll">
                        <div class="sgd-fig-list-card">
                            <div class="sgd-fig-list-row">
                                <div>
                                    <div class="sgd-fig-row-title">Verifikasi seluruh tugas</div>
                                    <div class="sgd-fig-row-sub"><?php echo (int) $vp_done_c; ?> dari <?php echo (int) $vp_total_c; ?> tugas telah terverifikasi</div>
                                </div>
                                <span class="sgd-fig-pill <?php echo ( $vp_total_c > 0 && $vp_done_c === $vp_total_c ) ? 'is-green' : 'is-amber'; ?>">
                                    <?php echo ( $vp_total_c > 0 && $vp_done_c === $vp_total_c ) ? 'Lengkap' : 'Belum lengkap'; ?>
                                </span>
                            </div>
                            <div class="sgd-fig-list-row">
                                <div>
                                    <div class="sgd-fig-row-title">Kendala lapangan</div>
                                    <div class="sgd-fig-row-sub"><?php echo (int) $vp_blk_c; ?> tugas terblokir</div>
                                </div>
                                <span class="sgd-fig-pill <?php echo $vp_blk_c === 0 ? 'is-green' : 'is-red'; ?>">
                                    <?php echo $vp_blk_c === 0 ? 'Aman' : 'Ada kendala'; ?>
                                </span>
                            </div>
                            <div class="sgd-fig-list-row">
                                <div>
                                    <div class="sgd-fig-row-title">Keputusan perubahan lingkup</div>
                                    <div class="sgd-fig-row-sub"><?php echo (int) $vp_pend_chg_cnt; ?> pengajuan menunggu Management</div>
                                </div>
                                <span class="sgd-fig-pill <?php echo $vp_pend_chg_cnt === 0 ? 'is-green' : 'is-amber'; ?>">
                                    <?php echo $vp_pend_chg_cnt === 0 ? 'Bersih' : 'Menunggu'; ?>
                                </span>
                            </div>
                        </div>

                        <?php if ( ! $vp_billing_ready ) : ?>
                            <div class="sgd-fig-proj-billing-note">
                                <p class="sgd-fig-proj-billing-title">Penutupan &amp; penagihan belum siap</p>
                                <p class="sgd-fig-proj-billing-desc">Selesaikan dan verifikasi seluruh tugas checklist sebelum mengajukan penutupan proyek.</p>
                            </div>
                        <?php else : ?>
                            <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-form-card" style="margin:0;">
                                <input type="hidden" name="sgd_action" value="sgd_ops_create_scope_change">
                                <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                                <input type="hidden" name="return_page" value="pmo">
                                <input type="hidden" name="return_project_id" value="<?php echo $vp_id; ?>">
                                <input type="hidden" name="project_id" value="<?php echo $vp_id; ?>">
                                <input type="hidden" name="change_type" value="closure">
                                <input type="hidden" name="change_title" value="<?php echo esc_attr( 'Penutupan Proyek: ' . $view_proj->name ); ?>">
                                <div>
                                    <label class="sgd-form-label">Catatan serah terima &amp; bukti lengkap</label>
                                    <textarea name="change_reason" rows="2" class="sgd-form-textarea" placeholder="Seluruh tugas terverifikasi dan siap ditutup..."></textarea>
                                </div>
                                <button type="submit" class="sgd-fig-cta-lg">Ajukan penutupan proyek</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- ============================================================= -->
            <!-- SHEET 6: PENGATURAN & UBAH MODE (SIMPLE <-> ADVANCED)         -->
            <!-- ============================================================= -->
            <div class="sgd-fig-detail-overlay" id="sgd-proj-sheet-settings" aria-hidden="true" role="dialog" aria-modal="true">
                <div class="sgd-fig-detail-shell">
                    <header class="sgd-fig-detail-appbar">
                        <button type="button" class="sgd-fig-detail-back" data-close-proj-sheet aria-label="Kembali">
                            <svg class="sgd-fig-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M14.5 6.5L9 12l5.5 5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </button>
                        <div class="sgd-fig-proj-appbar-titles">
                            <span class="sgd-fig-detail-appbar-title">Pengaturan &amp; ubah mode</span>
                            <span class="sgd-fig-proj-appbar-sub"><?php echo esc_html( $view_proj->name ); ?></span>
                        </div>
                    </header>

                    <div class="sgd-fig-detail-scroll">
                        <!-- MODE SWITCHER -->
                        <div class="sgd-fig-card" style="display:flex; flex-direction:column; gap:8px;">
                            <strong style="font-size:14.5px; color:var(--fig-ink);">Mode kompleksitas proyek</strong>
                            <p style="margin:0; font-size:12.5px; color:var(--fig-muted); line-height:1.45;">
                                <?php echo $vp_is_adv
                                    ? 'Saat ini dalam Mode Advanced (Proyek lanjutan). Anda dapat kembali ke Mode Simple kapan saja.'
                                    : 'Saat ini dalam Mode Simple (Proyek sederhana). Tingkatkan ke Mode Advanced untuk batch impor CSV & paket bertahap tanpa mengulang persetujuan lingkup.'; ?>
                            </p>
                            <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" style="margin:0;">
                                <input type="hidden" name="sgd_action" value="sgd_ops_upgrade_project_mode">
                                <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                                <input type="hidden" name="return_page" value="pmo">
                                <input type="hidden" name="return_project_id" value="<?php echo $vp_id; ?>">
                                <input type="hidden" name="project_id" value="<?php echo $vp_id; ?>">
                                <input type="hidden" name="complexity_mode" value="<?php echo $vp_is_adv ? 'simple' : 'advanced'; ?>">
                                <button type="submit" class="sgd-fig-proj-outline-btn" style="min-height:44px; font-size:14px;">
                                    <?php echo $vp_is_adv ? 'Ubah ke Mode Simple (Proyek sederhana)' : 'Tingkatkan ke Mode Advanced (Proyek lanjutan)'; ?>
                                </button>
                            </form>
                        </div>

                        <!-- PROJECT METADATA FORM -->
                        <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-form-card" style="margin:0;">
                            <input type="hidden" name="sgd_action" value="sgd_ops_update_project_v2">
                            <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                            <input type="hidden" name="return_page" value="pmo">
                            <input type="hidden" name="return_project_id" value="<?php echo $vp_id; ?>">
                            <input type="hidden" name="project_id" value="<?php echo $vp_id; ?>">
                            <input type="hidden" name="project_mode" value="<?php echo esc_attr( (string) ( $view_proj->project_mode ?? 'simple' ) ); ?>">
                            <input type="hidden" name="approval_status" value="<?php echo esc_attr( $vp_ap ?: 'approved' ); ?>">

                            <strong style="font-size:14.5px; color:var(--fig-ink);">Detail operasional proyek</strong>
                            <div>
                                <label class="sgd-form-label">Lokasi / unit properti</label>
                                <input type="text" name="client_property" class="sgd-form-input" value="<?php echo esc_attr( $vp_loc_str ); ?>" placeholder="Contoh: Unit 203">
                            </div>
                            <div class="sgd-fig-form-grid-2">
                                <div>
                                    <label class="sgd-form-label">Tanggal mulai</label>
                                    <input type="date" name="start_date" class="sgd-form-input" value="<?php echo esc_attr( ( ! empty( $view_proj->start_date ) && $view_proj->start_date !== '0000-00-00' ) ? $view_proj->start_date : '' ); ?>">
                                </div>
                                <div>
                                    <label class="sgd-form-label">Target selesai</label>
                                    <input type="date" name="target_date" class="sgd-form-input" value="<?php echo esc_attr( ( ! empty( $view_proj->target_date ) && $view_proj->target_date !== '0000-00-00' ) ? $view_proj->target_date : '' ); ?>">
                                </div>
                            </div>
                            <div class="sgd-fig-form-grid-2">
                                <div>
                                    <label class="sgd-form-label">PIC Proyek</label>
                                    <select name="pic_user_id" class="sgd-form-select">
                                        <?php foreach ( $all_users as $u ) : ?>
                                            <option value="<?php echo (int) $u->ID; ?>" <?php selected( (int) $u->ID, $vp_pic ? (int) $vp_pic->ID : $user_id ); ?>><?php echo esc_html( $u->display_name ); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="sgd-form-label">Nilai kontrak (Rp)</label>
                                    <input type="number" name="contract_value" class="sgd-form-input" value="<?php echo (int) ( $view_proj->contract_value ?? 0 ); ?>" min="0" step="100000">
                                </div>
                            </div>
                            <div>
                                <label class="sgd-form-label">Judul checklist / ringkasan lingkup</label>
                                <textarea name="scope_summary" rows="2" class="sgd-form-textarea"><?php echo esc_textarea( (string) ( $view_proj->scope_summary ?? '' ) ); ?></textarea>
                            </div>
                            <button type="submit" class="sgd-fig-cta-lg">Simpan pengaturan</button>
                        </form>
                    </div>
                </div>
            </div>

            <script>
            (function(){
                var projTasks = <?php echo wp_json_encode( $vp_prereq_json ); ?>;
                var typeLabels = <?php echo wp_json_encode( $vp_rule_type_labels ); ?>;
                var activeCondNote = '';
                var activeCondPic = '';

                function closeAllProjSheets() {
                    document.querySelectorAll('.sgd-fig-detail-overlay.open').forEach(function(el){
                        el.classList.remove('open');
                        el.setAttribute('aria-hidden', 'true');
                    });
                }
                function openProjSheet(id) {
                    closeAllProjSheets();
                    var el = document.getElementById(id);
                    if (el) {
                        el.classList.add('open');
                        el.setAttribute('aria-hidden', 'false');
                    }
                }
                function getTaskMeta(id) {
                    var tid = parseInt(id, 10) || 0;
                    for (var i = 0; i < projTasks.length; i++) {
                        if (projTasks[i].id === tid) return projTasks[i];
                    }
                    return null;
                }
                function syncPrereqPreview() {
                    var refSel = document.getElementById('sgd-prereq-ref-select');
                    var lgInp = document.getElementById('sgd-prereq-logic-input');
                    var tpInp = document.getElementById('sgd-prereq-type-input');
                    var titleEl = document.getElementById('sgd-prereq-cond-title');
                    var subEl = document.getElementById('sgd-prereq-cond-sub');
                    var pillEl = document.getElementById('sgd-prereq-cond-pill');
                    if (!refSel || !lgInp || !tpInp || !titleEl || !subEl || !pillEl) return;

                    var refId = parseInt(refSel.value, 10) || 0;
                    var lg = lgInp.value === 'or' ? 'SALAH SATU (OR)' : 'SEMUA (AND)';
                    var tpLbl = typeLabels[tpInp.value] || 'Tugas selesai';
                    if (refId > 0) {
                        var refObj = getTaskMeta(refId);
                        titleEl.textContent = 'Kondisi 01 · ' + tpLbl;
                        var extra = [];
                        if (refObj) extra.push(refObj.num + '. ' + refObj.title);
                        if (activeCondPic) extra.push('PIC ' + activeCondPic);
                        if (activeCondNote) extra.push(activeCondNote);
                        subEl.textContent = lg + ' · ' + (extra.length ? extra.join(' · ') : 'Prasyarat #' + refId);
                        pillEl.textContent = 'Aktif';
                        pillEl.className = 'sgd-fig-pill is-green';
                    } else {
                        titleEl.textContent = 'Kondisi 01 · ' + tpLbl;
                        subEl.textContent = 'Belum ada prasyarat aktif — tugas langsung siap dikerjakan.';
                        pillEl.textContent = 'Opsional';
                        pillEl.className = 'sgd-fig-pill is-neutral';
                    }
                }
                function loadPrereqForTask(taskId) {
                    var tSel = document.getElementById('sgd-prereq-target-task');
                    var refSel = document.getElementById('sgd-prereq-ref-select');
                    var lgInp = document.getElementById('sgd-prereq-logic-input');
                    var tpInp = document.getElementById('sgd-prereq-type-input');
                    var subBar = document.getElementById('sgd-prereq-appbar-sub');
                    var headEl = document.getElementById('sgd-prereq-heading');
                    if (!tSel || !projTasks.length) {
                        openProjSheet('sgd-proj-sheet-add-task');
                        return;
                    }
                    var meta = getTaskMeta(taskId) || projTasks[0];
                    tSel.value = String(meta.id);
                    if (subBar) subBar.textContent = meta.num + '. ' + meta.title;
                    if (headEl) headEl.textContent = meta.num + '. ' + meta.title;
                    if (refSel) {
                        Array.prototype.forEach.call(refSel.options, function(opt){
                            opt.disabled = (parseInt(opt.value, 10) === meta.id);
                        });
                        refSel.value = String(meta.prereqId || 0);
                    }
                    var lg = (meta.logic === 'or') ? 'or' : 'and';
                    if (lgInp) lgInp.value = lg;
                    document.querySelectorAll('#sgd-prereq-logic-toggle .sgd-fig-logic-opt').forEach(function(b){
                        b.classList.toggle('is-active', b.getAttribute('data-logic') === lg);
                    });
                    if (tpInp) tpInp.value = meta.ruleType || 'done_required';
                    activeCondNote = '';
                    activeCondPic = '';
                    syncPrereqPreview();
                    openProjSheet('sgd-proj-sheet-prereq');
                }

                document.querySelectorAll('[data-open-proj-sheet]').forEach(function(btn){
                    btn.addEventListener('click', function(){
                        openProjSheet(btn.getAttribute('data-open-proj-sheet'));
                    });
                });
                document.querySelectorAll('[data-switch-proj-sheet]').forEach(function(btn){
                    btn.addEventListener('click', function(){
                        openProjSheet(btn.getAttribute('data-switch-proj-sheet'));
                    });
                });
                document.querySelectorAll('[data-close-proj-sheet]').forEach(function(btn){
                    btn.addEventListener('click', closeAllProjSheets);
                });
                document.querySelectorAll('[data-open-prereq-task]').forEach(function(card){
                    card.addEventListener('click', function(){
                        loadPrereqForTask(card.getAttribute('data-open-prereq-task'));
                    });
                    card.addEventListener('keydown', function(e){
                        if (e.key === 'Enter' || e.key === ' ') {
                            e.preventDefault();
                            loadPrereqForTask(card.getAttribute('data-open-prereq-task'));
                        }
                    });
                });
                document.querySelectorAll('[data-open-prereq-default]').forEach(function(btn){
                    btn.addEventListener('click', function(){
                        var preferred = projTasks.length > 1 ? projTasks[1].id : (projTasks[0] ? projTasks[0].id : 0);
                        loadPrereqForTask(preferred);
                    });
                });

                var tSelMain = document.getElementById('sgd-prereq-target-task');
                if (tSelMain) {
                    tSelMain.addEventListener('change', function(){
                        loadPrereqForTask(tSelMain.value);
                    });
                }
                var refSelMain = document.getElementById('sgd-prereq-ref-select');
                if (refSelMain) {
                    refSelMain.addEventListener('change', syncPrereqPreview);
                }
                document.querySelectorAll('#sgd-prereq-logic-toggle .sgd-fig-logic-opt').forEach(function(btn){
                    btn.addEventListener('click', function(){
                        var lg = btn.getAttribute('data-logic') === 'or' ? 'or' : 'and';
                        var lgInp = document.getElementById('sgd-prereq-logic-input');
                        if (lgInp) lgInp.value = lg;
                        document.querySelectorAll('#sgd-prereq-logic-toggle .sgd-fig-logic-opt').forEach(function(b){
                            b.classList.toggle('is-active', b === btn);
                        });
                        syncPrereqPreview();
                    });
                });

                // Tambah prasyarat condition type selection (Figma 61:3719)
                document.querySelectorAll('[data-cond-opt]').forEach(function(lbl){
                    lbl.addEventListener('click', function(){
                        document.querySelectorAll('[data-cond-opt]').forEach(function(x){ x.classList.toggle('is-active', x === lbl); });
                    });
                });
                var applyCondBtn = document.getElementById('sgd-btn-apply-cond');
                if (applyCondBtn) {
                    applyCondBtn.addEventListener('click', function(){
                        var checked = document.querySelector('input[name="tmp_prereq_type"]:checked');
                        var tpInp = document.getElementById('sgd-prereq-type-input');
                        var picEl = document.getElementById('sgd-tmp-cond-pic');
                        var noteEl = document.getElementById('sgd-tmp-cond-note');
                        if (tpInp && checked) tpInp.value = checked.value;
                        activeCondPic = picEl ? picEl.value : '';
                        activeCondNote = noteEl ? noteEl.value.trim() : '';
                        syncPrereqPreview();
                        openProjSheet('sgd-proj-sheet-prereq');
                    });
                }

                document.querySelectorAll('.sgd-fig-detail-overlay').forEach(function(ov){
                    ov.addEventListener('click', function(e){
                        if (e.target === ov) closeAllProjSheets();
                    });
                });
                document.addEventListener('keydown', function(e){
                    if (e.key === 'Escape') closeAllProjSheets();
                });
            })();
            </script>
        <?php endif; ?>
        <?php endif; ?>

    <?php else :
        // =====================================================================
        // FIGMA 37:219 — PORTOFOLIO (DAFTAR SELURUH PROYEK & OPERASI)
        // =====================================================================
        $cnt_blocked_projs = 0;
        $proj_stats        = [];
        foreach ( $all_projs as $pr ) {
            $pid_s = (int) $pr->id;
            $tot_c = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$t_todo` WHERE project_id = %d", $pid_s ) );
            $dn_c  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$t_todo` WHERE project_id = %d AND status = 'closed'", $pid_s ) );
            $bl_c  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$t_todo` WHERE project_id = %d AND status = 'blocked'", $pid_s ) );
            if ( $bl_c > 0 ) $cnt_blocked_projs++;
            $proj_stats[ $pid_s ] = [ 'tot' => $tot_c, 'done' => $dn_c, 'blocked' => $bl_c ];
        }
    ?>
    <!-- ===================================================================== -->
    <!-- FIGMA 61:3481 -> 61:3525 -> 61:3560: 3-SCREEN PROJECT REGISTRATION    -->
    <!-- ===================================================================== -->
    <div id="sgd-register-project" class="sgd-fig-proj-workspace" style="<?php echo $open_reg_form ? '' : 'display:none;'; ?>">
        <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" id="sgd-reg-wizard-form" style="margin:0;">
            <input type="hidden" name="sgd_action" value="sgd_ops_register_project">
            <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
            <input type="hidden" name="return_page" value="pmo">
            <input type="hidden" name="business_purpose" id="sgd-reg-inp-purpose" value="klien">
            <input type="hidden" name="complexity_mode" id="sgd-reg-inp-complexity" value="simple">
            <input type="hidden" name="execution_pattern" id="sgd-reg-inp-pattern" value="one_time">
            <input type="hidden" name="seed_default_job01" value="1">
            <input type="hidden" name="manager_id" id="sgd-reg-proj-mgr" value="<?php echo (int) $user_id; ?>">

            <!-- ============================================================= -->
            <!-- SCREEN 1 (FIGMA 61:3481): KLASIFIKASI PEKERJAAN               -->
            <!-- ============================================================= -->
            <div id="sgd-reg-step-1" style="display:flex; flex-direction:column; gap:8px;">
                <header class="sgd-fig-proj-appbar">
                    <button type="button" class="sgd-fig-proj-back" id="sgd-reg-close-to-port" aria-label="Kembali ke Portofolio">
                        <svg class="sgd-fig-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M14.5 6.5L9 12l5.5 5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                    <div class="sgd-fig-proj-appbar-titles">
                        <span class="sgd-fig-proj-appbar-title">Daftar proyek / operasi</span>
                        <span class="sgd-fig-proj-appbar-sub">Management &middot; Registrasi</span>
                    </div>
                </header>

                <div class="sgd-fig-proj-hero">
                    <h1 class="sgd-fig-proj-h1">Klasifikasi pekerjaan</h1>
                    <p class="sgd-fig-proj-code-line">Langkah 1 dari 2 &middot; Pilih struktur &amp; pola kerja</p>
                </div>

                <!-- TUJUAN BISNIS (FIGMA 61:3490) -->
                <section class="sgd-fig-proj-section">
                    <h2 class="sgd-fig-proj-sec-head">Tujuan bisnis</h2>
                    <div class="sgd-fig-seg3-toggle" id="sgd-reg-seg-purpose">
                        <button type="button" class="sgd-fig-seg3-opt is-active" data-val="klien">Klien</button>
                        <button type="button" class="sgd-fig-seg3-opt" data-val="internal">Internal</button>
                        <button type="button" class="sgd-fig-seg3-opt" data-val="operasi">Operasi</button>
                    </div>
                    <p class="sgd-fig-proj-status-line" id="sgd-reg-purpose-desc">
                        Klien = komitmen eksternal. Internal = hasil dengan akhir. Operasi = kegiatan berkelanjutan.
                    </p>
                </section>

                <!-- KOMPLEKSITAS PENGELOLAAN (FIGMA 61:3499) -->
                <section class="sgd-fig-proj-section">
                    <h2 class="sgd-fig-proj-sec-head">Kompleksitas pengelolaan</h2>
                    <button type="button" class="sgd-fig-comp-panel is-active" data-comp="simple" id="sgd-reg-comp-simple">
                        <span class="sgd-fig-comp-panel-title" id="sgd-reg-comp-simple-lbl">Simple &middot; Terpilih</span>
                        <span class="sgd-fig-comp-panel-desc">Checklist, tugas, prasyarat, bukti dan verifikasi.</span>
                    </button>
                    <button type="button" class="sgd-fig-comp-panel" data-comp="advanced" id="sgd-reg-comp-advanced">
                        <span class="sgd-fig-comp-panel-title" id="sgd-reg-comp-adv-lbl">Advanced</span>
                        <span class="sgd-fig-comp-panel-desc">WBS, jadwal, risiko, biaya dan perubahan. Modul lanjutan bertahap.</span>
                    </button>
                </section>

                <!-- POLA PELAKSANAAN (FIGMA 61:3506) -->
                <section class="sgd-fig-proj-section">
                    <h2 class="sgd-fig-proj-sec-head">Pola pelaksanaan</h2>
                    <div class="sgd-fig-seg3-toggle" id="sgd-reg-seg-pattern">
                        <button type="button" class="sgd-fig-seg3-opt is-active" data-val="one_time">Satu kali</button>
                        <button type="button" class="sgd-fig-seg3-opt" data-val="recurring">Berulang</button>
                        <button type="button" class="sgd-fig-seg3-opt" data-val="continuous">Kontinu</button>
                    </div>

                    <div class="sgd-fig-field-card">
                        <label class="sgd-fig-field-lbl" for="sgd-reg-biz-cat">Kategori bisnis (untuk pelaporan)</label>
                        <input type="text" id="sgd-reg-biz-cat" name="business_category" class="sgd-fig-field-ctrl" value="Maintenance" placeholder="Maintenance">
                    </div>

                    <div class="sgd-fig-green-note" id="sgd-reg-pattern-note">
                        <p class="sgd-fig-green-note-title" id="sgd-reg-pattern-note-title">Satu kali</p>
                        <p class="sgd-fig-green-note-desc" id="sgd-reg-pattern-note-desc">Kontrak tahunan: pilih Berulang. Operasi: pilih Kontinu. Mode bisa ditingkatkan tanpa membuat proyek baru.</p>
                    </div>
                </section>

                <div class="sgd-fig-proj-footer">
                    <button type="button" class="sgd-fig-cta-lg" id="sgd-reg-to-step-2">
                        Lanjut ke lingkup
                    </button>
                </div>
            </div>

            <!-- ============================================================= -->
            <!-- SCREEN 2 (FIGMA 61:3525): LINGKUP & PENANGGUNG JAWAB          -->
            <!-- ============================================================= -->
            <div id="sgd-reg-step-2" style="display:none; flex-direction:column; gap:8px;">
                <header class="sgd-fig-proj-appbar">
                    <button type="button" class="sgd-fig-proj-back" id="sgd-reg-back-to-step-1" aria-label="Kembali ke Klasifikasi pekerjaan">
                        <svg class="sgd-fig-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M14.5 6.5L9 12l5.5 5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                    <div class="sgd-fig-proj-appbar-titles">
                        <span class="sgd-fig-proj-appbar-title">Lingkup &amp; penanggung jawab</span>
                        <span class="sgd-fig-proj-appbar-sub">Management &middot; Registrasi</span>
                    </div>
                </header>

                <div class="sgd-fig-proj-hero">
                    <h1 class="sgd-fig-proj-h1">Definisikan lingkup</h1>
                    <p class="sgd-fig-proj-code-line" id="sgd-reg-step2-ctx">Langkah 2 dari 2 &middot; Klien / Simple / Satu kali</p>
                </div>

                <div class="sgd-fig-field-card">
                    <label class="sgd-fig-field-lbl" for="sgd-reg-proj-name">Nama proyek &middot; wajib</label>
                    <input type="text" id="sgd-reg-proj-name" name="project_name" class="sgd-fig-field-ctrl" placeholder="Servis AC Apartemen" required>
                </div>

                <div class="sgd-fig-field-card">
                    <label class="sgd-fig-field-lbl" for="sgd-reg-proj-client">Klien / properti &middot; wajib</label>
                    <input type="text" id="sgd-reg-proj-client" name="project_address" class="sgd-fig-field-ctrl" placeholder="Apartemen Demo · Unit 203" required>
                </div>

                <div class="sgd-fig-field-card">
                    <label class="sgd-fig-field-lbl" for="sgd-reg-proj-scope">Lingkup &amp; hasil yang disetujui</label>
                    <textarea id="sgd-reg-proj-scope" name="scope_summary" rows="2" class="sgd-fig-field-ctrl" placeholder="Inspeksi, cuci indoor/outdoor, uji fungsi dan laporan 1 unit AC." required></textarea>
                </div>

                <div class="sgd-fig-field-card">
                    <label class="sgd-fig-field-lbl" for="sgd-reg-proj-pic">Pemilik proyek &middot; wajib</label>
                    <select id="sgd-reg-proj-pic" name="pic_user_id" class="sgd-fig-field-ctrl">
                        <?php foreach ( $all_users as $u ) : ?>
                            <option value="<?php echo (int) $u->ID; ?>" data-uname="<?php echo esc_attr( $u->display_name ); ?>" <?php selected( (int) $u->ID, $user_id ); ?>>
                                <?php echo esc_html( $u->display_name ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="sgd-fig-field-card">
                    <label class="sgd-fig-field-lbl" for="sgd-reg-start">Mulai &ndash; target</label>
                    <div class="sgd-fig-field-dates">
                        <input type="date" id="sgd-reg-start" name="start_date" class="sgd-fig-field-ctrl" aria-label="Tanggal mulai">
                        <span style="color:var(--fig-muted); font-size:13px;">&ndash;</span>
                        <input type="date" id="sgd-reg-target" name="target_date" class="sgd-fig-field-ctrl" aria-label="Target selesai">
                    </div>
                </div>

                <div class="sgd-fig-field-card">
                    <label class="sgd-fig-field-lbl" for="sgd-reg-bill-basis">Dasar penagihan</label>
                    <select id="sgd-reg-bill-basis" name="billing_basis" class="sgd-fig-field-ctrl">
                        <option value="Sesudah layanan terverifikasi + bukti lengkap">Sesudah layanan terverifikasi + bukti lengkap</option>
                        <option value="Termin / progres bertahap">Termin / progres bertahap</option>
                        <option value="Bulanan / kontrak tahunan">Bulanan / kontrak tahunan</option>
                        <option value="Tanpa penagihan (Internal)">Tanpa penagihan (Internal)</option>
                    </select>
                </div>

                <!-- NOTE · CHECKLIST AWAL (FIGMA 61:3540) -->
                <div class="sgd-fig-green-note">
                    <p class="sgd-fig-green-note-title">Checklist awal</p>
                    <p class="sgd-fig-green-note-desc">Sistem membuat JOB-01 default dari templat maintenance. Tugas baru tetap berada dalam pekerjaan.</p>
                </div>

                <div class="sgd-fig-proj-footer">
                    <button type="button" class="sgd-fig-cta-lg" id="sgd-reg-to-step-3">
                        Ajukan persetujuan
                    </button>
                </div>
            </div>

            <!-- ============================================================= -->
            <!-- SCREEN 3 (FIGMA 61:3560): PERSETUJUAN PROYEK                  -->
            <!-- ============================================================= -->
            <div id="sgd-reg-step-3" style="display:none; flex-direction:column; gap:8px;">
                <header class="sgd-fig-proj-appbar">
                    <button type="button" class="sgd-fig-proj-back" id="sgd-reg-back-to-step-2" aria-label="Kembali ke Lingkup dan penanggung jawab">
                        <svg class="sgd-fig-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M14.5 6.5L9 12l5.5 5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                    <div class="sgd-fig-proj-appbar-titles">
                        <span class="sgd-fig-proj-appbar-title">Persetujuan proyek</span>
                        <span class="sgd-fig-proj-appbar-sub">Management &middot; Otorisasi</span>
                    </div>
                </header>

                <div class="sgd-fig-proj-hero">
                    <h1 class="sgd-fig-proj-h1">Tinjau sebelum aktivasi</h1>
                    <p class="sgd-fig-proj-code-line">Otorisasi &middot; Reviewer berwenang</p>
                </div>

                <!-- PROJECT PREVIEW PANEL (FIGMA 61:3569) -->
                <div class="sgd-fig-proj-status-card">
                    <h2 class="sgd-fig-proj-status-title" id="sgd-reg-rev-name">Servis AC Apartemen</h2>
                    <p class="sgd-fig-proj-status-line" id="sgd-reg-rev-meta">Klien &middot; Simple &middot; Satu kali</p>
                    <p class="sgd-fig-proj-status-line" id="sgd-reg-rev-sched">Jadwal fleksibel</p>
                </div>

                <!-- DASAR PERSETUJUAN SUMMARY ROWS (FIGMA 61:3572 - 61:3581) -->
                <section class="sgd-fig-proj-section">
                    <h2 class="sgd-fig-proj-sec-head">Dasar persetujuan</h2>
                    <div class="sgd-fig-summary-row">
                        <span class="sgd-fig-summary-lbl">Lingkup</span>
                        <span class="sgd-fig-summary-val" id="sgd-reg-rev-scope">&mdash;</span>
                    </div>
                    <div class="sgd-fig-summary-row">
                        <span class="sgd-fig-summary-lbl">PIC / Manajer</span>
                        <span class="sgd-fig-summary-val" id="sgd-reg-rev-pic">&mdash;</span>
                    </div>
                    <div class="sgd-fig-summary-row">
                        <span class="sgd-fig-summary-lbl">Pekerjaan awal</span>
                        <span class="sgd-fig-summary-val" id="sgd-reg-rev-work">JOB-01 &middot; Maintenance</span>
                    </div>
                </section>

                <!-- PANEL · BATAS PEKERJAAN (FIGMA 61:3582) -->
                <div class="sgd-fig-prereq-panel">
                    <strong>Batas pekerjaan</strong>
                    <span id="sgd-reg-rev-boundary">Perbaikan tambahan memerlukan perubahan lingkup.</span>
                </div>

                <!-- NOTE · MENUNGGU PERSETUJUAN (FIGMA 61:3585) -->
                <div class="sgd-fig-proj-billing-note">
                    <p class="sgd-fig-proj-billing-title">Menunggu persetujuan</p>
                    <p class="sgd-fig-proj-billing-desc">Draf tidak dapat ditugaskan. Sistem membuat catatan persetujuan dan mengaktifkan lingkup saat disetujui.</p>
                </div>

                <div class="sgd-fig-proj-footer" style="display:flex; flex-direction:column; gap:8px;">
                    <button type="submit" class="sgd-fig-cta-lg">
                        <?php echo $is_dir_adm ? 'Setujui &amp; aktifkan' : 'Ajukan ke reviewer'; ?>
                    </button>
                    <button type="button" class="sgd-fig-proj-outline-btn" id="sgd-reg-back-draft">
                        Kembalikan ke draf
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- ===================================================================== -->
    <!-- FIGMA 61:3416 — PORTOFOLIO MAIN VIEW                                  -->
    <!-- ===================================================================== -->
    <div id="sgd-portfolio-main-view" class="sgd-fig-proj-workspace" style="<?php echo $open_reg_form ? 'display:none;' : 'display:flex;'; ?>">
        <header class="sgd-fig-proj-appbar">
            <a href="<?php echo esc_url( sgd_get_portal_url( 'home' ) ); ?>" class="sgd-fig-proj-back" aria-label="Kembali ke Hari Ini">
                <svg class="sgd-fig-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M14.5 6.5L9 12l5.5 5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </a>
            <div class="sgd-fig-proj-appbar-titles">
                <span class="sgd-fig-proj-appbar-title">Portofolio</span>
                <span class="sgd-fig-proj-appbar-sub">Management &middot; Proyek &amp; Operasi</span>
            </div>
        </header>

        <div class="sgd-fig-proj-hero">
            <h1 class="sgd-fig-proj-h1">Proyek &amp; operasi</h1>
            <p class="sgd-fig-proj-code-line">Portofolio perusahaan</p>
        </div>

        <!-- PORTFOLIO STATISTICS (FIGMA 61:3425 — AKTIF / MENUNGGU / KENDALA) -->
        <div class="sgd-fig-port-metrics">
            <div class="sgd-fig-port-metric">
                <span class="sgd-fig-port-metric-val"><?php echo count( $approved_projs ); ?></span>
                <span class="sgd-fig-port-metric-lbl">Aktif</span>
            </div>
            <div class="sgd-fig-port-metric">
                <span class="sgd-fig-port-metric-val"><?php echo count( $pending_projs ); ?></span>
                <span class="sgd-fig-port-metric-lbl">Menunggu</span>
            </div>
            <div class="sgd-fig-port-metric">
                <span class="sgd-fig-port-metric-val"><?php echo (int) $cnt_blocked_projs; ?></span>
                <span class="sgd-fig-port-metric-lbl">Kendala</span>
            </div>
        </div>

        <!-- PORTFOLIO SEARCH & CATEGORY FILTER (FIGMA 61:3435 — SEMUA / KLIEN / INTERNAL / OPERASI) -->
        <div style="display:flex; flex-direction:column; gap:6px;">
            <input type="text" id="sgd-port-search" class="sgd-fig-port-search" placeholder="Cari proyek atau operasi..." autocomplete="off">
            <div class="sgd-fig-seg4-toggle" id="sgd-port-filters">
                <button type="button" class="sgd-fig-seg3-opt is-active" data-pfilter="all">Semua</button>
                <button type="button" class="sgd-fig-seg3-opt" data-pfilter="klien">Klien</button>
                <button type="button" class="sgd-fig-seg3-opt" data-pfilter="internal">Internal</button>
                <button type="button" class="sgd-fig-seg3-opt" data-pfilter="operasi">Operasi</button>
            </div>
        </div>

        <!-- PORTFOLIO PROJECT LIST (FIGMA 61:3446 - 61:3455) -->
        <div style="display:flex; flex-direction:column; gap:8px;" id="sgd-port-list">
            <?php if ( empty( $all_projs ) ) : ?>
                <div class="sgd-fig-card" style="text-align:center; padding:24px 16px;">
                    <strong style="display:block; font-size:15px; color:var(--fig-ink);">Belum ada proyek atau operasi</strong>
                    <p style="margin:4px 0 0; font-size:13px; color:var(--fig-muted);">Ketuk "+ Buat proyek / operasi" di bawah untuk mendaftarkan proyek pertama.</p>
                </div>
            <?php else : ?>
                <?php
                $port_pattern_labels = [
                    'one_time'   => 'Satu kali',
                    'recurring'  => 'Tahunan',
                    'continuous' => 'Berkelanjutan',
                ];
                foreach ( $all_projs as $pr ) :
                    $pid_r      = (int) $pr->id;
                    $pm_key     = (string) ( $pr->project_mode ?? 'simple' );
                    $p_comp     = (string) ( $pr->complexity_mode ?? ( $pm_key === 'advanced' ? 'advanced' : 'simple' ) );
                    $p_purp     = (string) ( $pr->business_purpose ?? ( $pm_key === 'internal' ? 'internal' : ( $pm_key === 'continuous_ops' ? 'operasi' : 'klien' ) ) );
                    $p_patt     = (string) ( $pr->execution_pattern ?? ( $pm_key === 'annual_contract' ? 'recurring' : ( $pm_key === 'continuous_ops' ? 'continuous' : 'one_time' ) ) );
                    $ap_st      = (string) ( $pr->approval_status ?? 'approved' );
                    $st_row     = $proj_stats[ $pid_r ] ?? [ 'tot' => 0, 'done' => 0, 'blocked' => 0 ];
                    $open_p_url = add_query_arg( [ 'sgd_page' => 'pmo', 'project_id' => $pid_r ], home_url( '/' ) );
                    $p_axes_txt = ( $purpose_labels[ $p_purp ] ?? 'Klien' ) . ' · ' . ( $p_comp === 'advanced' ? 'Advanced' : 'Simple' ) . ' · ' . ( $port_pattern_labels[ $p_patt ] ?? 'Satu kali' );
                    $p_search   = strtolower( $pr->name . ' ' . ( $pr->address ?? '' ) . ' ' . ( $pr->client_property ?? '' ) . ' ' . $p_axes_txt );

                    if ( $ap_st === 'pending_approval' ) {
                        $p_st_cls = ' is-amber';
                        $p_st_txt = 'Menunggu persetujuan · Tinjau sebelum aktivasi';
                    } elseif ( $ap_st === 'changes_requested' ) {
                        $p_st_cls = ' is-amber';
                        $p_st_txt = 'Draf · Dikembalikan untuk revisi';
                    } elseif ( $ap_st === 'closed' ) {
                        $p_st_cls = ' is-muted';
                        $p_st_txt = 'Ditutup · Proyek selesai';
                    } elseif ( $st_row['tot'] > 0 ) {
                        $p_st_cls = $st_row['blocked'] > 0 ? ' is-amber' : '';
                        $p_st_txt = 'Aktif · JOB-01, ' . (int) $st_row['done'] . '/' . (int) $st_row['tot'] . ' terverifikasi' . ( $st_row['blocked'] > 0 ? ' (' . (int) $st_row['blocked'] . ' kendala)' : '' );
                    } else {
                        $p_st_cls = '';
                        $p_st_txt = 'Aktif · ' . ( $p_patt === 'continuous' ? 'Pekerjaan rutin' : ( $p_patt === 'recurring' ? 'Jadwal berulang' : 'Lingkup disetujui' ) );
                    }
                ?>
                    <a href="<?php echo esc_url( $open_p_url ); ?>"
                       class="sgd-fig-port-item sgd-port-card"
                       data-purpose="<?php echo esc_attr( $p_purp ); ?>"
                       data-search="<?php echo esc_attr( $p_search ); ?>">
                        <span class="sgd-fig-port-item-top">
                            <span class="sgd-fig-port-item-name"><?php echo esc_html( $pr->name ); ?></span>
                            <span class="sgd-fig-port-item-chev" aria-hidden="true"><?php echo $ico ? $ico( 'chevron', 16 ) : '›'; ?></span>
                        </span>
                        <span class="sgd-fig-port-item-axes"><?php echo esc_html( $p_axes_txt ); ?></span>
                        <span class="sgd-fig-port-item-status<?php echo esc_attr( $p_st_cls ); ?>"><?php echo esc_html( $p_st_txt ); ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- FIXED ACTIONS FOOTER: + BUAT PROYEK / OPERASI (FIGMA 61:3456) -->
        <div class="sgd-fig-proj-footer">
            <button type="button" class="sgd-fig-cta-lg" id="sgd-open-reg-wizard-btn">
                + Buat proyek / operasi
            </button>
        </div>

        <!-- SECONDARY PMO CONTROLS (KENDALI DEPENDENSI & PAKET PENAGIHAN) -->
        <details class="sgd-fig-card" style="padding:10px 13px;">
            <summary style="cursor:pointer; font-size:13.5px; font-weight:700; color:var(--fig-forest);">
                PMO &middot; Kendali Dependensi &amp; Paket Penagihan (<?php echo count( $packages ); ?>)
            </summary>
            <div style="display:flex; flex-direction:column; gap:12px; margin-top:10px;">
                <div>
                    <h3 class="sgd-fig-section-title" style="font-size:14px; margin-bottom:6px;">Kendali Dependensi</h3>
                    <div class="sgd-fig-list-card">
                        <?php if ( empty( $blocked_deps ) ) : ?>
                            <div class="sgd-fig-list-row">
                                <div>
                                    <div class="sgd-fig-row-title">Tidak ada dependensi terblokir</div>
                                    <div class="sgd-fig-row-sub">Tugas terblokir atau yang memiliki prasyarat tugas dipantau di sini.</div>
                                </div>
                            </div>
                        <?php else : ?>
                            <?php foreach ( $blocked_deps as $bd ) : ?>
                                <div class="sgd-fig-list-row">
                                    <div style="min-width:0;">
                                        <div class="sgd-fig-row-title"><?php echo esc_html( $bd->title ); ?></div>
                                        <div class="sgd-fig-row-sub"><?php echo esc_html( $bd->project_name ?: 'Umum' ); ?></div>
                                    </div>
                                    <span class="sgd-fig-pill <?php echo $bd->status === 'blocked' ? 'is-amber' : 'is-neutral'; ?>">
                                        <?php echo $bd->status === 'blocked' ? 'Terblokir' : 'Prasyarat'; ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div>
                    <h3 class="sgd-fig-section-title" style="font-size:14px; margin-bottom:6px;">+ Buat Paket Penagihan</h3>
                    <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-form-card" style="margin-bottom:8px;">
                        <input type="hidden" name="sgd_action" value="sgd_ops_create_billing_package">
                        <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                        <input type="hidden" name="return_page" value="pmo">
                        <div class="sgd-fig-form-grid-2">
                            <div>
                                <label class="sgd-form-label">Proyek</label>
                                <select name="project_id" class="sgd-form-select">
                                    <option value="0">Umum / Tanpa Proyek</option>
                                    <?php foreach ( $all_projs as $pr ) : ?>
                                        <option value="<?php echo (int) $pr->id; ?>"><?php echo esc_html( $pr->name ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="sgd-form-label">Nominal Tagihan (Rp) *</label>
                                <input type="number" name="package_amount" class="sgd-form-input" placeholder="15000000" min="1" required>
                            </div>
                        </div>
                        <div>
                            <label class="sgd-form-label">Judul Termin / Paket *</label>
                            <input type="text" name="package_title" class="sgd-form-input" placeholder="Termin 1 — Pemeliharaan AC" required>
                        </div>
                        <div>
                            <label class="sgd-form-label">Catatan Kelengkapan Bukti</label>
                            <input type="text" name="package_notes" class="sgd-form-input" placeholder="Berita acara &amp; foto bukti terverifikasi">
                        </div>
                        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px;">
                            <label style="display:inline-flex; align-items:center; gap:6px; font-size:12.5px;">
                                <input type="checkbox" name="submit_to_finance" value="1" checked style="accent-color:var(--fig-forest);">
                                <span>Langsung kirim ke Finance</span>
                            </label>
                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Buat paket penagihan</button>
                        </div>
                    </form>

                    <?php if ( ! empty( $packages ) ) : ?>
                        <div class="sgd-fig-list-card">
                            <?php foreach ( $packages as $pk ) : ?>
                                <div class="sgd-fig-list-row" style="flex-wrap:wrap;">
                                    <div style="min-width:0; flex:1;">
                                        <div class="sgd-fig-row-title"><?php echo esc_html( $pk->package_code . ' · ' . $pk->title ); ?></div>
                                        <div class="sgd-fig-row-sub"><?php echo esc_html( $pk->project_name ?: 'Umum' ); ?> &middot; <strong><?php echo esc_html( $fmt_rp( $pk->amount ) ); ?></strong></div>
                                    </div>
                                    <span class="sgd-fig-pill <?php echo $pk->status === 'paid' ? 'is-green' : ( in_array( $pk->status, [ 'submitted', 'revision_needed' ], true ) ? 'is-amber' : 'is-neutral' ); ?>">
                                        <?php echo esc_html( strtoupper( str_replace( '_', ' ', $pk->status ) ) ); ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </details>
    </div><!-- /#sgd-portfolio-main-view -->

    <script>
    (function(){
        var activePurp = 'all';
        var pBtns = document.querySelectorAll('#sgd-port-filters .sgd-fig-seg3-opt');
        var pInp = document.getElementById('sgd-port-search');
        var pCards = document.querySelectorAll('#sgd-port-list .sgd-port-card');
        function filterPort() {
            var q = pInp ? pInp.value.trim().toLowerCase() : '';
            pCards.forEach(function(c){
                var purp = c.getAttribute('data-purpose') || 'klien';
                var txt = c.getAttribute('data-search') || '';
                var ok = (activePurp === 'all' || purp === activePurp) && (!q || txt.indexOf(q) !== -1);
                c.classList.toggle('is-filtered-out', !ok);
                c.style.display = ok ? '' : 'none';
            });
        }
        pBtns.forEach(function(b){
            b.addEventListener('click', function(){
                activePurp = b.getAttribute('data-pfilter') || 'all';
                pBtns.forEach(function(x){ x.classList.toggle('is-active', x === b); });
                filterPort();
            });
        });
        if (pInp) pInp.addEventListener('input', filterPort);

        var regWrap = document.getElementById('sgd-register-project');
        var portWrap = document.getElementById('sgd-portfolio-main-view');
        var step1 = document.getElementById('sgd-reg-step-1');
        var step2 = document.getElementById('sgd-reg-step-2');
        var step3 = document.getElementById('sgd-reg-step-3');

        var inpPurp = document.getElementById('sgd-reg-inp-purpose');
        var inpComp = document.getElementById('sgd-reg-inp-complexity');
        var inpPatt = document.getElementById('sgd-reg-inp-pattern');

        var purpLabels = { klien: 'Klien', internal: 'Internal', operasi: 'Operasi' };
        var pattLabels = { one_time: 'Satu kali', recurring: 'Berulang', continuous: 'Kontinu' };
        var monthsShort = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        function getAxesSlash() {
            var p = purpLabels[inpPurp ? inpPurp.value : 'klien'] || 'Klien';
            var c = (inpComp && inpComp.value === 'advanced') ? 'Advanced' : 'Simple';
            var t = pattLabels[inpPatt ? inpPatt.value : 'one_time'] || 'Satu kali';
            return p + ' / ' + c + ' / ' + t;
        }

        function getAxesDots() {
            var p = purpLabels[inpPurp ? inpPurp.value : 'klien'] || 'Klien';
            var c = (inpComp && inpComp.value === 'advanced') ? 'Advanced' : 'Simple';
            var t = pattLabels[inpPatt ? inpPatt.value : 'one_time'] || 'Satu kali';
            return p + ' · ' + c + ' · ' + t;
        }

        function formatCompactRange(sdStr, tdStr) {
            if (!sdStr && !tdStr) return '';
            var d1 = sdStr ? new Date(sdStr + 'T00:00:00') : null;
            var d2 = tdStr ? new Date(tdStr + 'T00:00:00') : null;
            var pad = function(n){ return n < 10 ? '0' + n : String(n); };
            if (d1 && d2 && !isNaN(d1) && !isNaN(d2)) {
                if (sdStr === tdStr) {
                    return pad(d1.getDate()) + ' ' + monthsShort[d1.getMonth()] + ' ' + d1.getFullYear();
                }
                if (d1.getFullYear() === d2.getFullYear() && d1.getMonth() === d2.getMonth()) {
                    return pad(d1.getDate()) + '–' + pad(d2.getDate()) + ' ' + monthsShort[d2.getMonth()] + ' ' + d2.getFullYear();
                }
                return pad(d1.getDate()) + ' ' + monthsShort[d1.getMonth()] + ' – ' + pad(d2.getDate()) + ' ' + monthsShort[d2.getMonth()] + ' ' + d2.getFullYear();
            }
            var only = d2 && !isNaN(d2) ? d2 : d1;
            return only && !isNaN(only) ? (pad(only.getDate()) + ' ' + monthsShort[only.getMonth()] + ' ' + only.getFullYear()) : '';
        }

        function showWizardStep(n) {
            if (!step1 || !step2 || !step3) return;
            step1.style.display = (n === 1) ? 'flex' : 'none';
            step2.style.display = (n === 2) ? 'flex' : 'none';
            step3.style.display = (n === 3) ? 'flex' : 'none';
            var ctx2 = document.getElementById('sgd-reg-step2-ctx');
            if (ctx2) {
                ctx2.textContent = 'Langkah 2 dari 2 · ' + getAxesSlash();
            }
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function toggleRegWizard(open) {
            if (!regWrap || !portWrap) return;
            regWrap.style.display = open ? '' : 'none';
            portWrap.style.display = open ? 'none' : 'flex';
            if (open) showWizardStep(1);
        }

        var openBtn = document.getElementById('sgd-open-reg-wizard-btn');
        if (openBtn) openBtn.addEventListener('click', function(){ toggleRegWizard(true); });

        var closeBtn = document.getElementById('sgd-reg-close-to-port');
        if (closeBtn) closeBtn.addEventListener('click', function(){ toggleRegWizard(false); });

        var picSelSync = document.getElementById('sgd-reg-proj-pic');
        var mgrInpSync = document.getElementById('sgd-reg-proj-mgr');
        if (picSelSync && mgrInpSync) {
            picSelSync.addEventListener('change', function(){ mgrInpSync.value = picSelSync.value; });
        }

        document.querySelectorAll('#sgd-reg-seg-purpose .sgd-fig-seg3-opt').forEach(function(btn){
            btn.addEventListener('click', function(){
                var v = btn.getAttribute('data-val') || 'klien';
                if (inpPurp) inpPurp.value = v;
                document.querySelectorAll('#sgd-reg-seg-purpose .sgd-fig-seg3-opt').forEach(function(b){
                    b.classList.toggle('is-active', b === btn);
                });
                var billSel = document.getElementById('sgd-reg-bill-basis');
                if (billSel) {
                    billSel.value = (v === 'internal') ? 'Tanpa penagihan (Internal)' : 'Sesudah layanan terverifikasi + bukti lengkap';
                }
            });
        });

        var compSimple = document.getElementById('sgd-reg-comp-simple');
        var compAdv = document.getElementById('sgd-reg-comp-advanced');
        function setComplexity(mode) {
            var isAdv = (mode === 'advanced');
            if (inpComp) inpComp.value = isAdv ? 'advanced' : 'simple';
            if (compSimple) compSimple.classList.toggle('is-active', !isAdv);
            if (compAdv) compAdv.classList.toggle('is-active', isAdv);
            var sLbl = document.getElementById('sgd-reg-comp-simple-lbl');
            var aLbl = document.getElementById('sgd-reg-comp-adv-lbl');
            if (sLbl) sLbl.textContent = !isAdv ? 'Simple · Terpilih' : 'Simple';
            if (aLbl) aLbl.textContent = isAdv ? 'Advanced · Terpilih' : 'Advanced';
        }
        if (compSimple) compSimple.addEventListener('click', function(){ setComplexity('simple'); });
        if (compAdv) compAdv.addEventListener('click', function(){ setComplexity('advanced'); });

        document.querySelectorAll('#sgd-reg-seg-pattern .sgd-fig-seg3-opt').forEach(function(btn){
            btn.addEventListener('click', function(){
                var v = btn.getAttribute('data-val') || 'one_time';
                if (inpPatt) inpPatt.value = v;
                document.querySelectorAll('#sgd-reg-seg-pattern .sgd-fig-seg3-opt').forEach(function(b){
                    b.classList.toggle('is-active', b === btn);
                });
                var ntTitle = document.getElementById('sgd-reg-pattern-note-title');
                if (ntTitle) ntTitle.textContent = pattLabels[v] || 'Satu kali';
            });
        });

        var toStep2Btn = document.getElementById('sgd-reg-to-step-2');
        if (toStep2Btn) toStep2Btn.addEventListener('click', function(){ showWizardStep(2); });

        var backStep1Btn = document.getElementById('sgd-reg-back-to-step-1');
        if (backStep1Btn) backStep1Btn.addEventListener('click', function(){ showWizardStep(1); });

        var toStep3Btn = document.getElementById('sgd-reg-to-step-3');
        if (toStep3Btn) {
            toStep3Btn.addEventListener('click', function(){
                var nameInp = document.getElementById('sgd-reg-proj-name');
                var cliInp = document.getElementById('sgd-reg-proj-client');
                var scpInp = document.getElementById('sgd-reg-proj-scope');
                if (nameInp && !nameInp.value.trim()) { nameInp.reportValidity(); nameInp.focus(); return; }
                if (cliInp && !cliInp.value.trim()) { cliInp.reportValidity(); cliInp.focus(); return; }
                if (scpInp && !scpInp.value.trim()) { scpInp.reportValidity(); scpInp.focus(); return; }

                var revName = document.getElementById('sgd-reg-rev-name');
                var revMeta = document.getElementById('sgd-reg-rev-meta');
                var revSched = document.getElementById('sgd-reg-rev-sched');
                var revScope = document.getElementById('sgd-reg-rev-scope');
                var revPic = document.getElementById('sgd-reg-rev-pic');
                var revWork = document.getElementById('sgd-reg-rev-work');
                var revBound = document.getElementById('sgd-reg-rev-boundary');
                var catInp = document.getElementById('sgd-reg-biz-cat');

                if (revName && nameInp) revName.textContent = nameInp.value.trim();
                if (revMeta) revMeta.textContent = getAxesDots();

                var sd = document.getElementById('sgd-reg-start');
                var td = document.getElementById('sgd-reg-target');
                var rangeTxt = formatCompactRange(sd ? sd.value : '', td ? td.value : '');
                var cliTxt = cliInp ? cliInp.value.trim() : '';
                var line2Arr = [];
                if (cliTxt) line2Arr.push(cliTxt);
                if (rangeTxt) line2Arr.push(rangeTxt);
                if (revSched) revSched.textContent = line2Arr.length ? line2Arr.join(' · ') : 'Jadwal fleksibel';

                var rawScope = scpInp ? scpInp.value.trim() : '';
                if (revScope) {
                    revScope.textContent = rawScope.length > 28 ? rawScope.slice(0, 28) + '…' : (rawScope || '—');
                }
                if (revBound) {
                    var cleanScp = rawScope ? (rawScope.replace(/\.\s*$/, '') + '. ') : '';
                    revBound.textContent = cleanScp + 'Perbaikan tambahan memerlukan perubahan lingkup.';
                }
                var picSel = document.getElementById('sgd-reg-proj-pic');
                if (revPic && picSel && picSel.options[picSel.selectedIndex]) {
                    revPic.textContent = picSel.options[picSel.selectedIndex].text.trim();
                }
                if (revWork) {
                    var catVal = (catInp && catInp.value.trim()) ? catInp.value.trim() : 'Maintenance';
                    revWork.textContent = (inpComp && inpComp.value === 'advanced')
                        ? ('Rencana draf · ' + catVal)
                        : ('JOB-01 · ' + catVal);
                }

                showWizardStep(3);
            });
        }

        var backStep2Btn = document.getElementById('sgd-reg-back-to-step-2');
        if (backStep2Btn) backStep2Btn.addEventListener('click', function(){ showWizardStep(2); });

        var backDraftBtn = document.getElementById('sgd-reg-back-draft');
        if (backDraftBtn) backDraftBtn.addEventListener('click', function(){ showWizardStep(2); });
    })();
    </script>
    <?php endif; ?>

<?php elseif ( $page_mode === 'finance' ) :
    // =========================================================================
    // 06 — FINANCE: HARI INI, TINJAU PAKET PENAGIHAN, DRAF INVOICE & PIUTANG
    // =========================================================================
    $fin_submitted = array_filter( $packages, fn( $b ) => $b->status === 'submitted' );
    $fin_invoiced  = array_filter( $packages, fn( $b ) => $b->status === 'invoiced' );
    $fin_paid      = array_filter( $packages, fn( $b ) => $b->status === 'paid' );
    $total_piutang = array_sum( array_map( fn( $b ) => (int) $b->amount, $fin_invoiced ) );
    $total_lunas   = array_sum( array_map( fn( $b ) => (int) $b->amount, $fin_paid ) );
?>
    <div class="sgd-fig-page-head" style="margin-bottom:0;">
        <div>
            <h1 class="sgd-fig-h1">Finance</h1>
            <p class="sgd-fig-sub">Tinjauan paket penagihan dari PMO, penerbitan draf invoice, dan pelacakan piutang</p>
        </div>
    </div>

    <div class="sgd-fig-kpi-grid">
        <div class="sgd-fig-kpi-card">
            <div class="sgd-fig-kpi-top"><span class="sgd-fig-kpi-num"><?php echo count( $fin_submitted ); ?></span></div>
            <div class="sgd-fig-kpi-lbl is-amber">Paket ditinjau</div>
        </div>
        <div class="sgd-fig-kpi-card">
            <div class="sgd-fig-kpi-top"><span class="sgd-fig-kpi-num"><?php echo count( $fin_invoiced ); ?></span></div>
            <div class="sgd-fig-kpi-lbl">Invoice aktif</div>
        </div>
        <div class="sgd-fig-kpi-card">
            <div class="sgd-fig-kpi-top"><span class="sgd-fig-kpi-num"><?php echo count( $fin_paid ); ?></span></div>
            <div class="sgd-fig-kpi-lbl">Lunas</div>
        </div>
    </div>

    <div class="sgd-fig-two-col">
        <div class="sgd-fig-stat-tile">
            <div class="sgd-fig-stat-lbl">Total Piutang Berjalan</div>
            <div class="sgd-fig-stat-val is-gold" style="font-size:18px;"><?php echo esc_html( $fmt_rp( $total_piutang ) ); ?></div>
        </div>
        <div class="sgd-fig-stat-tile">
            <div class="sgd-fig-stat-lbl">Total Terbayar (Lunas)</div>
            <div class="sgd-fig-stat-val" style="font-size:18px;"><?php echo esc_html( $fmt_rp( $total_lunas ) ); ?></div>
        </div>
    </div>

    <!-- TINJAU PAKET PENAGIHAN -> TERBITKAN DRAF INVOICE -->
    <section>
        <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">Tinjau Paket Penagihan (<?php echo count( $fin_submitted ); ?>)</h2>
        <?php if ( empty( $fin_submitted ) ): ?>
            <div class="sgd-fig-card"><span style="font-size:13px; color:var(--fig-muted);">Tidak ada paket penagihan menunggu tinjauan Finance.</span></div>
        <?php else: ?>
            <div style="display:flex; flex-direction:column; gap:10px;">
                <?php foreach ( $fin_submitted as $sp ): ?>
                    <div class="sgd-fig-card" style="display:flex; flex-direction:column; gap:10px;">
                        <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                            <div>
                                <div style="font-size:15px; font-weight:700; color:var(--fig-ink);"><?php echo esc_html( $sp->title ); ?></div>
                                <div style="font-size:12.5px; color:var(--fig-muted);"><?php echo esc_html( $sp->package_code ); ?> &middot; <?php echo esc_html( $sp->project_name ?: 'Umum' ); ?></div>
                            </div>
                            <span class="sgd-fig-pill is-gold"><?php echo esc_html( $fmt_rp( $sp->amount ) ); ?></span>
                        </div>
                        <?php if ( ! empty( $sp->notes ) ): ?>
                            <div style="font-size:12.5px; color:var(--fig-muted);">Catatan PMO: <?php echo esc_html( $sp->notes ); ?></div>
                        <?php endif; ?>
                        <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'finance' ) ); ?>" style="display:flex; flex-direction:column; gap:8px; margin:0;">
                            <input type="hidden" name="sgd_action" value="sgd_ops_finance_issue_invoice">
                            <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                            <input type="hidden" name="return_page" value="finance">
                            <input type="hidden" name="package_id" value="<?php echo (int) $sp->id; ?>">
                            <div class="sgd-fig-form-grid-2">
                                <input type="text" name="invoice_number" class="sgd-form-input" placeholder="No. Invoice (otomatis jika kosong)">
                                <input type="date" name="due_date" class="sgd-form-input" value="<?php echo esc_attr( date( 'Y-m-d', strtotime( '+14 days', current_time( 'timestamp' ) ) ) ); ?>">
                            </div>
                            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Terbitkan Draf Invoice</button>
                                <button type="submit" formaction="<?php echo esc_url( sgd_get_portal_url( 'finance' ) ); ?>" name="sgd_action" value="sgd_ops_finance_return_package" class="sgd-btn sgd-btn-sm sgd-btn-amber">Kembalikan ke PMO</button>
                            </div>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- PIUTANG (INVOICED & PAID) -->
    <section>
        <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">Piutang &amp; Riwayat Pembayaran</h2>
        <div class="sgd-fig-list-card">
            <?php
            $ar_list = array_merge( array_values( $fin_invoiced ), array_values( $fin_paid ) );
            if ( empty( $ar_list ) ):
            ?>
                <div class="sgd-fig-list-row"><div class="sgd-fig-row-sub">Belum ada invoice diterbitkan.</div></div>
            <?php else: ?>
                <?php foreach ( $ar_list as $inv ): ?>
                    <div class="sgd-fig-list-row" style="flex-wrap:wrap;">
                        <div style="min-width:0; flex:1;">
                            <div class="sgd-fig-row-title"><?php echo esc_html( ( $inv->invoice_number ?: $inv->package_code ) . ' · ' . $inv->title ); ?></div>
                            <div class="sgd-fig-row-sub">
                                <?php echo esc_html( $fmt_rp( $inv->amount ) ); ?>
                                <?php if ( ! empty( $inv->due_date ) ): ?> &middot; Jatuh tempo <?php echo esc_html( date_i18n( 'd M Y', strtotime( $inv->due_date ) ) ); ?><?php endif; ?>
                            </div>
                        </div>
                        <div style="display:flex; align-items:center; gap:8px;">
                            <?php if ( $inv->status === 'paid' ): ?>
                                <span class="sgd-fig-pill is-green">✓ Lunas</span>
                            <?php else: ?>
                                <span class="sgd-fig-pill is-amber">Piutang</span>
                                <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'finance' ) ); ?>" style="margin:0;">
                                    <input type="hidden" name="sgd_action" value="sgd_ops_finance_mark_paid">
                                    <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                                    <input type="hidden" name="return_page" value="finance">
                                    <input type="hidden" name="package_id" value="<?php echo (int) $inv->id; ?>">
                                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Tandai Lunas</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

<?php else :
    // =========================================================================
    // 07 — MANAGEMENT: HARI INI & TINJAU PERUBAHAN LINGKUP / PENUTUPAN PROYEK
    // =========================================================================
    $pending_changes = array_filter( $changes, fn( $c ) => $c->status === 'pending' );
    $decided_changes = array_filter( $changes, fn( $c ) => $c->status !== 'pending' );
    $total_contract  = array_sum( array_map( fn( $p ) => (int) ( $p->contract_value ?? 0 ), $all_projs ) );
?>
    <div class="sgd-fig-page-head" style="margin-bottom:0;">
        <div>
            <h1 class="sgd-fig-h1">Management</h1>
            <p class="sgd-fig-sub">Antrean keputusan persetujuan perubahan lingkup, anggaran, dan penutupan proyek</p>
        </div>
    </div>

    <div class="sgd-fig-kpi-grid">
        <div class="sgd-fig-kpi-card">
            <div class="sgd-fig-kpi-top"><span class="sgd-fig-kpi-num"><?php echo count( $pending_changes ) + count( $pending_projs ); ?></span></div>
            <div class="sgd-fig-kpi-lbl is-amber">Menunggu keputusan</div>
        </div>
        <div class="sgd-fig-kpi-card">
            <div class="sgd-fig-kpi-top"><span class="sgd-fig-kpi-num"><?php echo count( $all_projs ); ?></span></div>
            <div class="sgd-fig-kpi-lbl">Total proyek</div>
        </div>
        <div class="sgd-fig-kpi-card">
            <div class="sgd-fig-kpi-top"><span class="sgd-fig-kpi-num"><?php echo count( $decided_changes ); ?></span></div>
            <div class="sgd-fig-kpi-lbl">Sudah diputuskan</div>
        </div>
    </div>

    <?php if ( ! empty( $pending_projs ) ): ?>
        <section>
            <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">Persetujuan Pendaftaran Proyek (<?php echo count( $pending_projs ); ?>)</h2>
            <div style="display:flex; flex-direction:column; gap:10px;">
                <?php foreach ( $pending_projs as $pp ):
                    $pp_mode = $proj_modes[ (string) ( $pp->project_mode ?? 'simple' ) ]['label'] ?? 'Proyek sederhana';
                ?>
                    <div class="sgd-fig-card" style="display:flex; flex-direction:column; gap:8px; border-left:3px solid var(--fig-amber-ink);">
                        <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                            <div>
                                <span class="sgd-fig-pill is-amber" style="margin-bottom:4px;">Pendaftaran Proyek Baru</span>
                                <div style="font-size:15.5px; font-weight:700; color:var(--fig-ink);"><?php echo esc_html( $pp->name ); ?></div>
                                <div style="font-size:12.5px; color:var(--fig-muted);"><?php echo esc_html( $pp_mode ); ?> &middot; <?php echo esc_html( $pp->address ?: '' ); ?></div>
                            </div>
                            <?php if ( ! empty( $pp->contract_value ) ): ?>
                                <span class="sgd-fig-pill is-gold"><?php echo esc_html( $fmt_rp( $pp->contract_value ) ); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ( ! empty( $pp->scope_summary ) ): ?>
                            <div style="font-size:13px; color:var(--fig-ink);"><?php echo esc_html( $pp->scope_summary ); ?></div>
                        <?php endif; ?>
                        <?php if ( $is_dir_adm ): ?>
                            <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'management' ) ); ?>" style="display:flex; gap:8px; margin:0;">
                                <input type="hidden" name="sgd_action" value="sgd_ops_approve_project">
                                <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                                <input type="hidden" name="return_page" value="management">
                                <input type="hidden" name="project_id" value="<?php echo (int) $pp->id; ?>">
                                <button type="submit" name="decision" value="approved" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">✅ Setujui Proyek</button>
                                <button type="submit" name="decision" value="changes_requested" class="sgd-btn sgd-btn-sm sgd-btn-amber">↩️ Minta Perbaikan</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <!-- AJUKAN PERUBAHAN LINGKUP / PENUTUPAN PROYEK -->
    <section>
        <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">+ Ajukan Perubahan Lingkup / Penutupan</h2>
        <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'management' ) ); ?>" class="sgd-fig-form-card">
            <input type="hidden" name="sgd_action" value="sgd_ops_create_scope_change">
            <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
            <input type="hidden" name="return_page" value="management">
            <div class="sgd-fig-form-grid-2">
                <div>
                    <label class="sgd-form-label">Proyek</label>
                    <select name="project_id" class="sgd-form-select">
                        <option value="0">Umum / Perusahaan</option>
                        <?php foreach ( $all_projs as $pr ): ?>
                            <option value="<?php echo (int) $pr->id; ?>"><?php echo esc_html( $pr->name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="sgd-form-label">Jenis Pengajuan</label>
                    <select name="change_type" class="sgd-form-select">
                        <option value="scope">Perubahan lingkup</option>
                        <option value="budget">Penyesuaian anggaran</option>
                        <option value="schedule">Perubahan jadwal</option>
                        <option value="closure">Tinjauan penutupan proyek</option>
                    </select>
                </div>
            </div>
            <div class="sgd-fig-form-grid-2">
                <div>
                    <label class="sgd-form-label">Judul pengajuan *</label>
                    <input type="text" name="change_title" class="sgd-form-input" placeholder="Contoh: Tambah kerja penggantian pipa AC lantai 3" required>
                </div>
                <div>
                    <label class="sgd-form-label">Dampak biaya (Rp, opsional)</label>
                    <input type="number" name="cost_delta" class="sgd-form-input" value="0" step="100000">
                </div>
            </div>
            <div>
                <label class="sgd-form-label">Alasan &amp; rekomendasi</label>
                <textarea name="change_reason" rows="2" class="sgd-form-textarea" placeholder="Jelaskan alasan operasional atau permintaan klien..."></textarea>
            </div>
            <div style="display:flex; justify-content:flex-end;">
                <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Kirim ke antrean keputusan</button>
            </div>
        </form>
    </section>

    <!-- TINJAU PERUBAHAN (PENDING QUEUE) -->
    <section>
        <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">Tinjau Perubahan (<?php echo count( $pending_changes ); ?>)</h2>
        <?php if ( empty( $pending_changes ) ): ?>
            <div class="sgd-fig-card"><span style="font-size:13px; color:var(--fig-muted);">Tidak ada pengajuan menunggu keputusan Management.</span></div>
        <?php else: ?>
            <div style="display:flex; flex-direction:column; gap:10px;">
                <?php foreach ( $pending_changes as $pc ):
                    $req_u = ! empty( $pc->requested_by ) ? get_user_by( 'id', (int) $pc->requested_by ) : null;
                ?>
                    <div class="sgd-fig-card" style="display:flex; flex-direction:column; gap:10px;">
                        <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                            <div>
                                <span class="sgd-fig-pill is-amber" style="margin-bottom:4px;"><?php echo esc_html( ucfirst( $pc->change_type ) ); ?></span>
                                <div style="font-size:15.5px; font-weight:700; color:var(--fig-ink);"><?php echo esc_html( $pc->title ); ?></div>
                                <div style="font-size:12.5px; color:var(--fig-muted);"><?php echo esc_html( $pc->project_name ?: 'Umum' ); ?> &middot; Diajukan oleh <?php echo esc_html( $req_u ? $req_u->display_name : 'Tim' ); ?></div>
                            </div>
                            <?php if ( (int) $pc->cost_delta !== 0 ): ?>
                                <span class="sgd-fig-pill is-gold"><?php echo esc_html( $fmt_rp( $pc->cost_delta ) ); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ( ! empty( $pc->reason ) ): ?>
                            <div style="font-size:13px; color:var(--fig-ink);"><?php echo esc_html( $pc->reason ); ?></div>
                        <?php endif; ?>
                        <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'management' ) ); ?>" style="display:flex; flex-direction:column; gap:8px; margin:0;">
                            <input type="hidden" name="sgd_action" value="sgd_ops_review_scope_change">
                            <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                            <input type="hidden" name="return_page" value="management">
                            <input type="hidden" name="change_id" value="<?php echo (int) $pc->id; ?>">
                            <input type="text" name="review_notes" class="sgd-form-input" placeholder="Catatan keputusan Management (opsional)...">
                            <div style="display:flex; gap:8px;">
                                <button type="submit" name="decision" value="approved" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Setujui perubahan</button>
                                <button type="submit" name="decision" value="rejected" class="sgd-btn sgd-btn-sm sgd-btn-red">Tolak</button>
                            </div>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php if ( ! empty( $decided_changes ) ): ?>
        <section>
            <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">Riwayat Keputusan</h2>
            <div class="sgd-fig-list-card">
                <?php foreach ( array_slice( $decided_changes, 0, 10 ) as $dc ): ?>
                    <div class="sgd-fig-list-row">
                        <div style="min-width:0;">
                            <div class="sgd-fig-row-title"><?php echo esc_html( $dc->title ); ?></div>
                            <div class="sgd-fig-row-sub">
                                <?php echo esc_html( $dc->project_name ?: 'Umum' ); ?>
                                <?php if ( ! empty( $dc->review_notes ) ): ?> &middot; <?php echo esc_html( $dc->review_notes ); ?><?php endif; ?>
                            </div>
                        </div>
                        <span class="sgd-fig-pill <?php echo $dc->status === 'approved' ? 'is-green' : 'is-red'; ?>">
                            <?php echo $dc->status === 'approved' ? 'Disetujui' : 'Ditolak'; ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

<?php endif; ?>
</div>
