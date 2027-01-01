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
$open_reg_contract = ! empty( $_GET['register_contract'] ) || ( isset( $_GET['pattern'] ) && sanitize_key( $_GET['pattern'] ) === 'recurring' );
$open_reg_form     = ! empty( $_GET['register_project'] ) || $open_reg_contract;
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

        // Evaluate multi-condition prerequisite rules & task readiness across project checklist
        $vp_todo_by_id     = [];
        $vp_todo_num_by_id = [];
        foreach ( $vp_todos as $idx_num => $vt_row ) {
            $vp_todo_by_id[ (int) $vt_row->id ]     = $vt_row;
            $vp_todo_num_by_id[ (int) $vt_row->id ] = (int) ( $idx_num + 1 );
        }

        $vp_rule_type_labels = [
            'done_required'     => 'Tugas selesai',
            'verified_required' => 'Tugas terverifikasi',
            'material_ready'    => 'Material / peralatan',
            'authorization'     => 'Otorisasi',
            'schedule_ready'    => 'Waktu / jadwal',
        ];

        $vp_total_c       = count( $vp_todos );
        $vp_done_c        = 0;
        $vp_blk_c         = 0;
        $vp_prereq_c      = 0;
        $vp_ready_c       = 0;
        $vp_wait_c        = 0;
        $vp_steps         = [];
        $vp_has_in_out    = [ 'in' => false, 'out' => false ];
        $vp_def_prereq_id = 0;
        $vp_def_assign_id = 0;

        foreach ( $vp_todos as $s_idx => $vt_row ) {
            $vt_id   = (int) $vt_row->id;
            $vt_num  = (int) ( $s_idx + 1 );
            $vt_st   = (string) ( $vt_row->status ?? 'open' );
            $vt_rank = function_exists( 'sgd_todo_level_to_rank_letter' )
                ? sgd_todo_level_to_rank_letter( $vt_row->min_level ?? 1 )
                : 'F';
            $vt_u    = ! empty( $vt_row->assigned_to ) ? get_user_by( 'id', (int) $vt_row->assigned_to ) : null;
            $vt_pic  = $vt_u ? (string) $vt_u->display_name : '';

            if ( stripos( (string) $vt_row->title, 'indoor' ) !== false ) {
                $vp_has_in_out['in'] = true;
            }
            if ( stripos( (string) $vt_row->title, 'outdoor' ) !== false ) {
                $vp_has_in_out['out'] = true;
            }

            $lk = function_exists( 'sgd_get_todo_prerequisite_lock' )
                ? sgd_get_todo_prerequisite_lock( $vt_row )
                : [ 'locked' => false, 'logic' => 'and', 'rule_type' => 'done_required', 'conditions' => [] ];

            $conds     = (array) ( $lk['conditions'] ?? [] );
            $r_logic   = ( ( $lk['logic'] ?? 'and' ) === 'or' ) ? 'or' : 'and';
            $r_type    = (string) ( $lk['rule_type'] ?? 'done_required' );
            $is_locked = ! empty( $lk['locked'] );

            if ( ! empty( $conds ) ) {
                $vp_prereq_c++;
                if ( $vp_def_prereq_id === 0 || count( $conds ) >= 2 || stripos( (string) $vt_row->title, 'uji fungsi' ) !== false ) {
                    $vp_def_prereq_id = $vt_id;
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
                if ( $vp_def_assign_id === 0 ) {
                    $vp_def_assign_id = $vt_id;
                }
            }

            // Build Figma 61:3639 2nd-line checklist detail text ("Siap · Tanpa prasyarat · Level E" / "Menunggu #2 dan #3 terverifikasi · Level E")
            $row_tone   = 'is-ready';
            $status_lbl = 'Siap';
            if ( $vt_st === 'closed' ) {
                $row_tone   = 'is-ready';
                $status_lbl = 'Terverifikasi';
                $row_detail = 'Terverifikasi' . ( $vt_pic !== '' ? ' · ' . $vt_pic : '' ) . ' · Level ' . $vt_rank;
            } elseif ( $vt_st === 'pending_verification' ) {
                $row_tone   = 'is-blocked';
                $status_lbl = 'Menunggu verifikasi';
                $row_detail = 'Menunggu verifikasi bukti · Level ' . $vt_rank;
            } elseif ( $vt_st === 'needs_revision' ) {
                $row_tone   = 'is-blocked';
                $status_lbl = 'Perlu revisi';
                $row_detail = 'Perlu revisi bukti · Level ' . $vt_rank;
            } elseif ( $vt_st === 'blocked' ) {
                $row_tone   = 'is-blocked';
                $status_lbl = 'Terblokir';
                $row_detail = 'Terblokir di lapangan · Level ' . $vt_rank;
            } elseif ( $is_locked ) {
                $row_tone     = 'is-blocked';
                $status_lbl   = 'Menunggu';
                $unmet_nums_v = [];
                $unmet_nums_d = [];
                $unmet_exts   = [];
                foreach ( $conds as $ec ) {
                    if ( ! empty( $ec['is_met'] ) ) {
                        continue;
                    }
                    $ec_ref = (int) ( $ec['ref_todo_id'] ?? 0 );
                    $ec_num = $vp_todo_num_by_id[ $ec_ref ] ?? 0;
                    if ( $ec['type'] === 'verified_required' && $ec_num > 0 ) {
                        $unmet_nums_v[] = '#' . $ec_num;
                    } elseif ( $ec['type'] === 'done_required' && $ec_num > 0 ) {
                        $unmet_nums_d[] = '#' . $ec_num;
                    } else {
                        $unmet_exts[] = ! empty( $ec['note'] ) ? $ec['note'] : ( $vp_rule_type_labels[ $ec['type'] ] ?? 'syarat' );
                    }
                }
                $joiner     = ( $r_logic === 'or' ) ? ' atau ' : ' dan ';
                $wait_parts = [];
                if ( ! empty( $unmet_nums_v ) ) {
                    $wait_parts[] = implode( $joiner, $unmet_nums_v ) . ' terverifikasi';
                }
                if ( ! empty( $unmet_nums_d ) ) {
                    $wait_parts[] = implode( $joiner, $unmet_nums_d ) . ' selesai';
                }
                if ( ! empty( $unmet_exts ) ) {
                    $wait_parts[] = implode( ', ', $unmet_exts );
                }
                $wait_summary = ! empty( $wait_parts ) ? implode( ' + ', $wait_parts ) : 'prasyarat';
                $row_detail   = 'Menunggu ' . $wait_summary . ' · Level ' . $vt_rank;
            } else {
                $row_tone   = 'is-ready';
                $status_lbl = 'Siap';
                $mid_part   = empty( $conds ) ? 'Tanpa prasyarat' : 'Prasyarat terpenuhi';
                if ( $vt_pic !== '' ) {
                    $mid_part .= ' · PIC ' . $vt_pic;
                }
                $row_detail = 'Siap · ' . $mid_part . ' · Level ' . $vt_rank;
            }

            // Enrich conditions with step numbers for JS editor
            $js_conds = [];
            foreach ( $conds as $ec ) {
                $ec_ref     = (int) ( $ec['ref_todo_id'] ?? 0 );
                $js_conds[] = [
                    'type'        => (string) $ec['type'],
                    'ref_todo_id' => $ec_ref,
                    'ref_num'     => (int) ( $vp_todo_num_by_id[ $ec_ref ] ?? 0 ),
                    'ref_title'   => (string) ( $ec['ref_title'] ?? '' ),
                    'pic'         => (string) ( $ec['pic'] ?? '' ),
                    'note'        => (string) ( $ec['note'] ?? '' ),
                    'met'         => ! empty( $ec['met'] ),
                    'is_met'      => ! empty( $ec['is_met'] ),
                ];
            }

            $dl_raw = ( ! empty( $vt_row->deadline ) && $vt_row->deadline !== '0000-00-00' ) ? (string) $vt_row->deadline : '';
            $dl_fmt = $dl_raw !== '' ? date_i18n( 'd M Y', strtotime( $dl_raw ) ) : 'Sesuai jadwal proyek';

            $vp_steps[] = [
                'item'       => $vt_row,
                'num'        => $vt_num,
                'status'     => $vt_st,
                'status_lbl' => $status_lbl,
                'rank'       => $vt_rank,
                'pic_id'     => (int) ( $vt_row->assigned_to ?? 0 ),
                'pic_name'   => $vt_pic !== '' ? $vt_pic : 'Semua Tim',
                'dl_raw'     => $dl_raw,
                'dl_fmt'     => $dl_fmt,
                'row_tone'   => $row_tone,
                'row_detail' => $row_detail,
                'prereq_id'  => (int) ( $vt_row->prerequisite_todo_id ?? 0 ),
                'is_locked'  => $is_locked,
                'rule_logic' => $r_logic,
                'rule_type'  => $r_type,
                'conditions' => $js_conds,
            ];
        }

        if ( $vp_def_prereq_id === 0 && ! empty( $vp_steps ) ) {
            $vp_def_prereq_id = isset( $vp_steps[1] ) ? (int) $vp_steps[1]['item']->id : (int) $vp_steps[0]['item']->id;
        }
        if ( $vp_def_assign_id === 0 && ! empty( $vp_steps ) ) {
            $vp_def_assign_id = (int) $vp_steps[0]['item']->id;
        }

        $vp_def_prereq_lbl = 'Atur prasyarat tugas';
        $vp_def_assign_lbl = 'Penugasan tugas';
        foreach ( $vp_steps as $sm ) {
            if ( (int) $sm['item']->id === $vp_def_prereq_id ) {
                $vp_def_prereq_lbl = 'Atur prasyarat ' . mb_strtolower( mb_strimwidth( (string) $sm['item']->title, 0, 22, '…' ) );
            }
            if ( (int) $sm['item']->id === $vp_def_assign_id ) {
                $first_word        = preg_split( '/\s+/', trim( (string) $sm['item']->title ) )[0] ?? 'tugas';
                $vp_def_assign_lbl = 'Penugasan ' . mb_strtolower( $first_word );
            }
        }

        $vp_prereq_json = [];
        foreach ( $vp_steps as $sm ) {
            $vt_j             = $sm['item'];
            $vp_prereq_json[] = [
                'id'         => (int) $vt_j->id,
                'num'        => (int) $sm['num'],
                'code'       => sprintf( 'TUGAS-%02d', (int) $sm['num'] ),
                'title'      => (string) $vt_j->title,
                'status'     => (string) $sm['status'],
                'statusLbl'  => (string) $sm['status_lbl'],
                'rank'       => (string) $sm['rank'],
                'picId'      => (int) $sm['pic_id'],
                'picName'    => (string) $sm['pic_name'],
                'dlRaw'      => (string) $sm['dl_raw'],
                'dlFmt'      => (string) $sm['dl_fmt'],
                'isLocked'   => (bool) $sm['is_locked'],
                'prereqId'   => (int) $sm['prereq_id'],
                'logic'      => (string) $sm['rule_logic'],
                'ruleType'   => (string) $sm['rule_type'],
                'conditions' => $sm['conditions'],
            ];
        }

        $vp_is_appr   = ( $vp_ap === '' || $vp_ap === 'approved' );
        $vp_is_annual = ( (string) ( $view_proj->project_mode ?? '' ) === 'annual_contract' || $vp_patt === 'recurring' );
        $vp_ws_url    = add_query_arg( [ 'sgd_page' => 'work-setup', 'project_id' => $vp_id ], home_url( '/' ) );
        $vp_td_url    = add_query_arg( [ 'sgd_page' => 'todo-list', 'project_id' => $vp_id ], home_url( '/' ) );
        $vp_code      = ! empty( $view_proj->project_code )
            ? (string) $view_proj->project_code
            : sprintf( $vp_is_annual ? 'CTR-%02d' : 'PRJ-%02d', $vp_id );
        $vp_axes_str  = ( $purpose_labels[ $vp_purp ] ?? 'Klien' ) . ' / ' . ( $vp_is_adv ? 'Advanced' : 'Simple' ) . ' / ' . ( $pattern_labels[ $vp_patt ] ?? 'Satu kali' );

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
        $vp_req_view      = isset( $_GET['view'] ) ? sanitize_key( $_GET['view'] ) : '';
        $vp_auto_open_chk = ( $vp_req_view === 'checklist' );
        $vp_auto_open_asg = ( $vp_req_view === 'assign' );
        $vp_auto_open_rec = ( $vp_req_view === 'recurring' );
        $vp_assign_tid    = isset( $_GET['assign_todo'] ) ? max( 0, (int) $_GET['assign_todo'] ) : $vp_def_assign_id;
        $vp_my_tasks_url  = function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( 'my-tasks' ) : home_url( '/?sgd_page=my-tasks' );
        $vp_dots_axes     = ( $purpose_labels[ $vp_purp ] ?? 'Klien' ) . ' · ' . ( $vp_is_adv ? 'Advanced' : 'Simple' ) . ' · ' . ( $pattern_labels[ $vp_patt ] ?? 'Satu kali' );
        $vp_period_str    = function_exists( 'sgd_format_contract_period_str' )
            ? sgd_format_contract_period_str( $view_proj->start_date ?? '', $view_proj->target_date ?? '' )
            : ( $vp_sched !== '' ? $vp_sched : '01 Jan–31 Des ' . date_i18n( 'Y' ) );
        $vp_bill_raw      = trim( (string) ( $view_proj->billing_basis ?? '' ) );
        if ( stripos( $vp_bill_raw, 'bulan' ) !== false || ( $vp_is_annual && $vp_bill_raw === '' ) ) {
            $vp_bill_short = 'Bulanan';
        } elseif ( stripos( $vp_bill_raw, 'kuartal' ) !== false || stripos( $vp_bill_raw, 'triwulan' ) !== false ) {
            $vp_bill_short = 'Kuartalan';
        } elseif ( stripos( $vp_bill_raw, 'termin' ) !== false ) {
            $vp_bill_short = 'Termin';
        } elseif ( stripos( $vp_bill_raw, 'tahun' ) !== false ) {
            $vp_bill_short = 'Tahunan';
        } else {
            $vp_bill_short = $vp_bill_raw !== '' ? mb_strimwidth( $vp_bill_raw, 0, 22, '…' ) : 'Bulanan';
        }
        $vp_rec_schedules = ( $vp_is_annual && $vp_is_appr && function_exists( 'sgd_get_project_recurring_schedules' ) )
            ? sgd_get_project_recurring_schedules( $vp_id, true, $view_proj )
            : [];
        $vp_rec_json      = [];
        foreach ( $vp_rec_schedules as $rs_obj ) {
            $vp_rec_json[] = [
                'id'            => (int) $rs_obj->id,
                'schedule_name' => (string) $rs_obj->schedule_name,
                'template_id'   => (int) $rs_obj->template_id,
                'asset_group'   => (string) ( $rs_obj->asset_group ?? '' ),
                'frequency'     => (string) ( $rs_obj->frequency ?? 'Setiap bulan' ),
                'active_period' => (string) ( $rs_obj->active_period ?? $vp_period_str ),
                'lead_rule'     => (string) ( $rs_obj->lead_rule ?? '' ),
            ];
        }
?>
        <?php if ( ! $vp_is_appr && $vp_ap !== 'closed' ) : ?>
            <?php if ( $vp_is_annual ) : ?>
                <!-- ========================================================= -->
                <!-- FIGMA 61:3990 — PERSETUJUAN KONTRAK (ANNUAL CONTRACT)     -->
                <!-- ========================================================= -->
                <div class="sgd-fig-proj-workspace">
                    <header class="sgd-fig-proj-appbar">
                        <a href="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-proj-back" aria-label="Kembali ke Portofolio">
                            <span class="sgd-fig-back-glyph" aria-hidden="true">‹</span>
                        </a>
                        <div class="sgd-fig-proj-appbar-titles">
                            <span class="sgd-fig-proj-appbar-title">Persetujuan kontrak</span>
                            <span class="sgd-fig-proj-appbar-sub">Management &middot; Otorisasi</span>
                        </div>
                    </header>

                    <div class="sgd-fig-proj-hero">
                        <h1 class="sgd-fig-proj-h1">Tinjau sebelum aktivasi</h1>
                        <p class="sgd-fig-proj-code-line">Otorisasi &middot; <?php echo esc_html( $vp_axes_str ); ?></p>
                    </div>

                    <div class="sgd-fig-proj-status-card">
                        <h2 class="sgd-fig-proj-status-title"><?php echo esc_html( $view_proj->name ); ?></h2>
                        <p class="sgd-fig-proj-status-line"><?php echo esc_html( ( $vp_loc_str !== '' ? $vp_loc_str . ' · ' : '' ) . $vp_code ); ?></p>
                        <p class="sgd-fig-proj-status-line">PIC <?php echo esc_html( $vp_pic ? $vp_pic->display_name : 'Belum ditetapkan' ); ?></p>
                    </div>

                    <div class="sgd-fig-field-card">
                        <span class="sgd-fig-field-lbl">Periode kontrak</span>
                        <p class="sgd-fig-field-val"><?php echo esc_html( $vp_period_str ); ?></p>
                    </div>

                    <div class="sgd-fig-field-card is-long">
                        <span class="sgd-fig-field-lbl">Lingkup / hasil</span>
                        <p class="sgd-fig-field-val"><?php echo esc_html( $vp_raw_scope !== '' ? $vp_raw_scope : 'Preventif dan korektif sesuai kontrak untuk aset terdaftar.' ); ?></p>
                    </div>

                    <div class="sgd-fig-field-card">
                        <span class="sgd-fig-field-lbl">Dasar penagihan</span>
                        <p class="sgd-fig-field-val"><?php echo esc_html( $vp_bill_raw !== '' ? $vp_bill_raw : 'Penagihan periodik bulanan' ); ?></p>
                    </div>

                    <div class="sgd-fig-proj-billing-note is-ready">
                        <p class="sgd-fig-proj-billing-title">Aturan aktivasi</p>
                        <p class="sgd-fig-proj-billing-desc">Simpan satu kontrak induk. Kelompok aset, kalender dan checklist berulang dikelola setelah aktivasi.</p>
                    </div>

                    <div class="sgd-fig-proj-billing-note">
                        <p class="sgd-fig-proj-billing-title">Menunggu persetujuan</p>
                        <p class="sgd-fig-proj-billing-desc">Draf tidak aktif sebelum pihak berwenang menyetujui. Persetujuan tercatat pada histori.</p>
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
            <!-- ========================================================= -->
            <!-- FIGMA 61:3560 — PERSETUJUAN PROYEK (TINJAU SEBELUM AKTIVASI) -->
            <!-- ========================================================= -->
            <div class="sgd-fig-proj-workspace">
                <header class="sgd-fig-proj-appbar">
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-proj-back" aria-label="Kembali ke Portofolio">
                        <span class="sgd-fig-back-glyph" aria-hidden="true">‹</span>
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
            <?php endif; ?>
        <?php elseif ( $vp_is_annual ) : ?>
        <!-- ================================================================= -->
        <!-- FIGMA 61:4025 — KONTRAK TAHUNAN WORKSPACE                         -->
        <!-- ================================================================= -->
        <div class="sgd-fig-proj-workspace">
            <header class="sgd-fig-proj-appbar">
                <a href="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-proj-back" aria-label="Kembali ke Portofolio">
                    <span class="sgd-fig-back-glyph" aria-hidden="true">‹</span>
                </a>
                <div class="sgd-fig-proj-appbar-titles">
                    <span class="sgd-fig-proj-appbar-title">Kontrak tahunan</span>
                    <span class="sgd-fig-proj-appbar-sub">Manager / PMO &middot; Workspace</span>
                </div>
            </header>

            <div class="sgd-fig-proj-hero">
                <h1 class="sgd-fig-proj-h1"><?php echo esc_html( $view_proj->name ); ?></h1>
                <p class="sgd-fig-proj-code-line"><?php echo esc_html( $vp_code . ' · ' . $vp_axes_str ); ?></p>
            </div>

            <!-- PANEL · MASA KONTRAK (FIGMA 61:4034) -->
            <div class="sgd-fig-proj-status-card">
                <h2 class="sgd-fig-proj-status-title"><?php echo esc_html( $vp_is_appr ? 'Masa kontrak' : 'Kontrak ditutup' ); ?></h2>
                <p class="sgd-fig-proj-status-line">
                    <?php echo esc_html( $vp_period_str . ( $vp_loc_str !== '' ? ' · ' . $vp_loc_str : '' ) ); ?>
                </p>
                <p class="sgd-fig-proj-status-line">
                    <?php echo esc_html( $vp_raw_scope !== '' ? mb_strimwidth( $vp_raw_scope, 0, 56, '…' ) : 'Pemeliharaan preventif & korektif' ); ?>
                </p>
            </div>

            <?php if ( $vp_is_appr ) : ?>
                <!-- SECTION 1: PEKERJAAN BERULANG (FIGMA 61:4037) -->
                <section class="sgd-fig-proj-section">
                    <h2 class="sgd-fig-proj-sec-head">Pekerjaan berulang</h2>

                    <?php foreach ( $vp_rec_schedules as $rs_card ) :
                        $rs_title_disp = str_replace( '—', '·', (string) $rs_card->schedule_name );
                        $rs_cls_line   = ( ! empty( $rs_card->template_label ) ? $rs_card->template_label : 'Templat checklist per aset' ) . ' · ' . ( ! empty( $rs_card->frequency ) ? $rs_card->frequency : 'Setiap bulan' );
                        $rs_st_line    = 'Jadwal aktif · ' . ( ! empty( $rs_card->asset_group ) ? $rs_card->asset_group : 'Aset terdaftar' );
                    ?>
                        <button type="button"
                                class="sgd-fig-proj-checklist-card"
                                data-open-recurring-sched="<?php echo (int) $rs_card->id; ?>"
                                aria-label="Atur jadwal <?php echo esc_attr( $rs_card->schedule_name ); ?>">
                            <span class="sgd-fig-proj-checklist-body">
                                <span class="sgd-fig-proj-checklist-title"><?php echo esc_html( $rs_title_disp ); ?></span>
                                <span class="sgd-fig-proj-checklist-meta"><?php echo esc_html( $rs_cls_line ); ?></span>
                                <span class="sgd-fig-proj-checklist-ready"><?php echo esc_html( $rs_st_line ); ?></span>
                            </span>
                            <span class="sgd-fig-proj-checklist-chev" aria-hidden="true">›</span>
                        </button>
                    <?php endforeach; ?>

                    <!-- PANEL · KOREKTIF (FIGMA 61:4040 — CLICKABLE TO ADD ON-DEMAND SERVICE TASK) -->
                    <div class="sgd-fig-prereq-panel"
                         role="button"
                         tabindex="0"
                         data-open-proj-sheet="sgd-proj-sheet-add-task"
                         style="cursor:pointer;"
                         title="Ketuk untuk membuat pekerjaan korektif dalam kontrak ini">
                        <strong>Korektif</strong>
                        <span>Pekerjaan berdasarkan permintaan servis. Tetap di dalam kontrak jika lingkup mengizinkan.</span>
                    </div>

                    <?php if ( $vp_total_c > 0 ) : ?>
                        <button type="button"
                                class="sgd-fig-proj-checklist-card"
                                data-open-proj-sheet="sgd-proj-sheet-checklist"
                                aria-label="Buka checklist kontrak">
                            <span class="sgd-fig-proj-checklist-body">
                                <span class="sgd-fig-proj-checklist-title">Checklist &middot; <?php echo esc_html( $vp_chk_name ); ?></span>
                                <span class="sgd-fig-proj-checklist-meta">
                                    <?php echo (int) $vp_total_c; ?> tugas &middot; <?php echo (int) $vp_prereq_c; ?> prasyarat
                                </span>
                                <span class="sgd-fig-proj-checklist-ready">
                                    <?php echo ( $vp_done_c === $vp_total_c )
                                        ? 'Semua tugas periode ini terverifikasi'
                                        : ( (int) $vp_ready_c . ' siap · ' . (int) $vp_wait_c . ' menunggu' ); ?>
                                </span>
                            </span>
                            <span class="sgd-fig-proj-checklist-chev" aria-hidden="true">›</span>
                        </button>
                    <?php endif; ?>
                </section>

                <!-- SECTION 2: KONTROL KONTRAK (FIGMA 61:4043) -->
                <section class="sgd-fig-proj-section">
                    <h2 class="sgd-fig-proj-sec-head">Kontrol kontrak</h2>

                    <div class="sgd-fig-summary-row">
                        <span class="sgd-fig-summary-lbl">Periode tagihan</span>
                        <span class="sgd-fig-summary-val"><?php echo esc_html( $vp_bill_short ); ?></span>
                    </div>

                    <div class="sgd-fig-summary-row">
                        <span class="sgd-fig-summary-lbl">SLA &amp; histori aset</span>
                        <span class="sgd-fig-summary-val">Rencana modul</span>
                    </div>

                    <!-- NOTE · KONTRAK TETAP SATU INDUK (FIGMA 61:4050) -->
                    <div class="sgd-fig-proj-billing-note is-ready">
                        <p class="sgd-fig-proj-billing-title">Kontrak tetap satu induk</p>
                        <p class="sgd-fig-proj-billing-desc">Pekerjaan dibuat per jadwal atau permintaan, bukan membuat proyek baru setiap kunjungan.</p>
                    </div>
                </section>

                <!-- FIXED ACTIONS FOOTER: ATUR PEKERJAAN BERULANG (FIGMA 61:4053) -->
                <div class="sgd-fig-proj-footer">
                    <button type="button"
                            class="sgd-fig-cta-lg"
                            data-open-recurring-sched="<?php echo ! empty( $vp_rec_schedules ) ? (int) $vp_rec_schedules[0]->id : 0; ?>">
                        Atur pekerjaan berulang
                    </button>
                </div>
            <?php endif; ?>
        </div>
        <?php else : ?>
        <div class="sgd-fig-proj-workspace">
            <!-- TOP FOREST GREEN WORKSPACE BAR (FIGMA 61:3596) -->
            <header class="sgd-fig-proj-appbar">
                <a href="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-proj-back" aria-label="Kembali ke Portofolio">
                    <span class="sgd-fig-back-glyph" aria-hidden="true">‹</span>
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

            <!-- STATUS & SCOPE APPROVAL CARD ("Aktif  ·  Lingkup disetujui") -->
            <div class="sgd-fig-proj-status-card">
                <h2 class="sgd-fig-proj-status-title"><?php echo esc_html( $vp_is_appr ? 'Aktif  ·  Lingkup disetujui' : 'Ditutup  ·  Proyek selesai' ); ?></h2>
                <p class="sgd-fig-proj-status-line"><?php echo esc_html( $vp_line2_str ); ?></p>
                <p class="sgd-fig-proj-status-line">
                    PIC <?php echo esc_html( $vp_pic ? $vp_pic->display_name : 'Belum ditetapkan' ); ?> &middot; <?php echo (int) $vp_done_c; ?>/<?php echo (int) $vp_total_c; ?> tugas terverifikasi
                </p>
            </div>

            <?php if ( $vp_is_appr ) : ?>
                <!-- SECTION 1: TUGAS & CHECKLIST (FIGMA 61:3608) -->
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
                        <span class="sgd-fig-proj-checklist-chev" aria-hidden="true">›</span>
                    </button>

                    <button type="button" class="sgd-fig-proj-outline-btn" data-open-proj-sheet="sgd-proj-sheet-add-task">
                        ＋ Buat tugas
                    </button>

                    <button type="button" class="sgd-fig-proj-outline-btn" data-open-proj-sheet="sgd-proj-sheet-template">
                        ＋ Checklist / templat
                    </button>

                    <?php if ( $vp_is_adv ) : ?>
                        <a href="<?php echo esc_url( $vp_ws_url ); ?>" class="sgd-fig-proj-outline-btn">
                            ＋ Impor Excel / CSV (Batch)
                        </a>
                    <?php endif; ?>
                </section>

                <!-- SECTION 2: KENDALI PROYEK (FIGMA 61:3615) -->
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
                            <p class="sgd-fig-proj-billing-desc">Layanan telah terverifikasi dan paket bukti lengkap. Tidak membuat invoice otomatis.</p>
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
            <!-- SHEET 1: CHECKLIST PEKERJAAN (FIGMA 61:3639)                  -->
            <!-- ============================================================= -->
            <div class="sgd-fig-detail-overlay<?php echo $vp_auto_open_chk ? ' open' : ''; ?>"
                 id="sgd-proj-sheet-checklist"
                 aria-hidden="<?php echo $vp_auto_open_chk ? 'false' : 'true'; ?>"
                 role="dialog"
                 aria-modal="true">
                <div class="sgd-fig-detail-shell">
                    <header class="sgd-fig-detail-appbar">
                        <button type="button" class="sgd-fig-detail-back" data-close-proj-sheet aria-label="Kembali">
                            <span class="sgd-fig-back-glyph" aria-hidden="true">‹</span>
                        </button>
                        <div class="sgd-fig-proj-appbar-titles">
                            <span class="sgd-fig-detail-appbar-title">Checklist pekerjaan</span>
                            <span class="sgd-fig-proj-appbar-sub">Supervisor / Manager &middot; Penyusunan</span>
                        </div>
                    </header>

                    <div class="sgd-fig-detail-scroll" style="gap:8px;">
                        <div>
                            <h2 class="sgd-fig-proj-h1">
                                <?php echo esc_html( stripos( (string) $view_proj->name, 'servis ac' ) !== false ? 'Checklist servis AC' : ( 'Checklist · ' . $vp_chk_name ) ); ?>
                            </h2>
                            <p class="sgd-fig-proj-code-line">
                                <?php echo esc_html( $view_proj->name ); ?> &middot; <?php echo (int) $vp_total_c; ?> tugas
                            </p>
                        </div>

                        <!-- NOTE · ATURAN PEKERJAAN (FIGMA 61:3648) -->
                        <div class="sgd-fig-proj-billing-note is-ready">
                            <p class="sgd-fig-proj-billing-title">Aturan pekerjaan</p>
                            <p class="sgd-fig-proj-billing-desc">Tambah tugas tanpa membuat job baru. Prasyarat dan bukti hanya diatur jika diperlukan.</p>
                        </div>

                        <?php if ( empty( $vp_steps ) ) : ?>
                            <div class="sgd-fig-chk-row">
                                <p class="sgd-fig-chk-row-title">Belum ada tugas dalam checklist</p>
                                <p class="sgd-fig-chk-row-detail">Ketuk ＋ Tambah tugas untuk menyusun langkah pekerjaan.</p>
                            </div>
                        <?php else : ?>
                            <?php foreach ( $vp_steps as $step_meta ) :
                                $vt          = $step_meta['item'];
                                $has_prereqs = ! empty( $step_meta['conditions'] );
                                $click_attr  = ( ! $has_prereqs && $step_meta['row_tone'] === 'is-ready' )
                                    ? 'data-open-assign-task="' . (int) $vt->id . '"'
                                    : 'data-open-prereq-task="' . (int) $vt->id . '"';
                            ?>
                                <div class="sgd-fig-chk-row <?php echo esc_attr( $step_meta['row_tone'] ); ?> is-clickable"
                                     role="button"
                                     tabindex="0"
                                     <?php echo $click_attr; ?>
                                     aria-label="<?php echo esc_attr( $step_meta['num'] . '. ' . $vt->title ); ?>">
                                    <p class="sgd-fig-chk-row-title"><?php echo (int) $step_meta['num'] . '. ' . esc_html( $vt->title ); ?></p>
                                    <p class="sgd-fig-chk-row-detail"><?php echo esc_html( $step_meta['row_detail'] ); ?></p>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <p style="font-size:13px; line-height:18px; color:#515C51; margin:2px 0;">
                            <?php echo ( $vp_has_in_out['in'] && $vp_has_in_out['out'] )
                                ? 'Indoor dan outdoor boleh dilakukan paralel setelah inspeksi terverifikasi.'
                                : 'Tugas dengan pendahulu yang sama boleh dilakukan paralel setelah prasyaratnya terverifikasi.'; ?>
                        </p>

                        <button type="button" class="sgd-fig-proj-outline-btn" data-switch-proj-sheet="sgd-proj-sheet-add-task">
                            ＋ Tambah tugas
                        </button>
                    </div>

                    <div class="sgd-fig-detail-footer" style="display:flex; flex-direction:column; gap:8px;">
                        <button type="button" class="sgd-fig-cta-lg" data-open-prereq-default="<?php echo (int) $vp_def_prereq_id; ?>">
                            <?php echo esc_html( $vp_def_prereq_lbl ); ?>
                        </button>
                        <button type="button" class="sgd-fig-proj-outline-btn" data-open-assign-default="<?php echo (int) $vp_def_assign_id; ?>">
                            <?php echo esc_html( $vp_def_assign_lbl ); ?>
                        </button>
                    </div>
                </div>
            </div>

            <!-- ============================================================= -->
            <!-- SHEET 1B: PRASYARAT TUGAS & TIGA KONDISI (FIGMA 61:3680 & 61:3755) -->
            <!-- ============================================================= -->
            <div class="sgd-fig-detail-overlay" id="sgd-proj-sheet-prereq" aria-hidden="true" role="dialog" aria-modal="true">
                <div class="sgd-fig-detail-shell">
                    <header class="sgd-fig-detail-appbar">
                        <button type="button" class="sgd-fig-detail-back" data-switch-proj-sheet="sgd-proj-sheet-checklist" aria-label="Kembali ke Checklist">
                            <span class="sgd-fig-back-glyph" aria-hidden="true">‹</span>
                        </button>
                        <div class="sgd-fig-proj-appbar-titles">
                            <span class="sgd-fig-detail-appbar-title" id="sgd-prereq-appbar-title">Prasyarat tugas</span>
                            <span class="sgd-fig-proj-appbar-sub">Supervisor / Manager &middot; Aturan</span>
                        </div>
                    </header>

                    <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" id="sgd-prereq-form" style="display:flex; flex-direction:column; flex:1; min-height:0; margin:0;">
                        <input type="hidden" name="sgd_action" value="sgd_ops_save_prerequisite_rule">
                        <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                        <input type="hidden" name="return_page" value="pmo">
                        <input type="hidden" name="return_project_id" value="<?php echo $vp_id; ?>">
                        <input type="hidden" name="prereq_logic" id="sgd-prereq-logic-input" value="and">
                        <input type="hidden" name="conditions_json" id="sgd-prereq-conditions-json" value="[]">

                        <div class="sgd-fig-detail-scroll" style="gap:8px;">
                            <div>
                                <h2 class="sgd-fig-proj-h1" id="sgd-prereq-heading">Prasyarat &middot; Tugas</h2>
                                <p class="sgd-fig-proj-code-line" id="sgd-prereq-context">JOB-01 / TUGAS-01 &middot; Draf aturan</p>
                            </div>

                            <div class="sgd-fig-field-card">
                                <label class="sgd-fig-field-lbl" for="sgd-prereq-target-task">Tugas yang diatur</label>
                                <select id="sgd-prereq-target-task" name="todo_id" class="sgd-fig-field-ctrl" required>
                                    <?php foreach ( $vp_steps as $sm ) :
                                        $vt_opt = $sm['item'];
                                    ?>
                                        <option value="<?php echo (int) $vt_opt->id; ?>">
                                            <?php echo (int) $sm['num'] . '. ' . esc_html( $vt_opt->title ); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- KAPAN TUGAS BOLEH DIMULAI? (FIGMA 61:3689 & 61:3690) -->
                            <div class="sgd-fig-proj-section">
                                <h3 class="sgd-fig-proj-sec-head">Kapan tugas boleh dimulai?</h3>
                                <div class="sgd-fig-logic-toggle" id="sgd-prereq-logic-toggle">
                                    <button type="button" class="sgd-fig-logic-opt is-active" data-logic="and">SEMUA (AND)</button>
                                    <button type="button" class="sgd-fig-logic-opt" data-logic="or">SALAH SATU (OR)</button>
                                </div>
                            </div>

                            <!-- MULTI-CONDITION LIST (FIGMA 61:3680 & 61:3755) -->
                            <div id="sgd-prereq-cond-list" style="display:flex; flex-direction:column; gap:8px;"></div>

                            <!-- NOTE · DIBLOKIR (FIGMA 61:3767 — SHOWN WHEN UNMET CONDITIONS EXIST) -->
                            <div class="sgd-fig-proj-billing-note" id="sgd-prereq-blocked-note" style="display:none;">
                                <p class="sgd-fig-proj-billing-title">Diblokir</p>
                                <p class="sgd-fig-proj-billing-desc" id="sgd-prereq-blocked-desc">Penuhi semua kondisi untuk membuka tugas. UI teknisi hanya menampilkan alasan dan PIC, bukan struktur aturan internal.</p>
                            </div>

                            <!-- JENIS SYARAT YANG TERSEDIA (FIGMA 61:3698 & 61:3701) -->
                            <div class="sgd-fig-proj-section">
                                <h3 class="sgd-fig-proj-sec-head">Jenis syarat yang tersedia</h3>
                                <div class="sgd-fig-prereq-panel">
                                    <strong>Tugas &amp; verifikasi</strong>
                                    <span>Selesai / Terverifikasi &middot; Pilih tugas pendahulu.</span>
                                </div>
                                <div class="sgd-fig-prereq-panel">
                                    <strong>Eksternal &amp; waktu</strong>
                                    <span>Material tersedia &middot; Persetujuan &middot; Waktu/jadwal. Syarat memiliki PIC dan bukti bila diperlukan.</span>
                                </div>
                            </div>

                            <!-- NOTE · VALIDASI DEPENDENSI (FIGMA 61:3704) -->
                            <div class="sgd-fig-proj-billing-note">
                                <p class="sgd-fig-proj-billing-title">Validasi dependensi</p>
                                <p class="sgd-fig-proj-billing-desc">Tugas tidak boleh bergantung pada dirinya sendiri atau membentuk siklus. Jika syarat gagal, tampilkan alasan blokir.</p>
                            </div>

                            <button type="button" class="sgd-fig-proj-outline-btn" id="sgd-btn-open-add-cond">
                                ＋ Tambah kondisi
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
                            <span class="sgd-fig-back-glyph" aria-hidden="true">‹</span>
                        </button>
                        <div class="sgd-fig-proj-appbar-titles">
                            <span class="sgd-fig-detail-appbar-title">Tambah prasyarat</span>
                            <span class="sgd-fig-proj-appbar-sub">Supervisor / Manager &middot; Aturan</span>
                        </div>
                    </header>

                    <div class="sgd-fig-detail-scroll" style="gap:8px;">
                        <div>
                            <h2 class="sgd-fig-proj-h1">Tambah kondisi</h2>
                            <p class="sgd-fig-proj-code-line" id="sgd-add-cond-context">JOB-01 / TUGAS-01</p>
                        </div>

                        <h3 class="sgd-fig-proj-sec-head">Jenis kondisi</h3>

                        <button type="button" class="sgd-fig-chk-row is-clickable" data-cond-row="done_required" data-base-detail="Syarat: tugas pendahulu selesai">
                            <span class="sgd-fig-chk-row-title">Tugas selesai</span>
                            <span class="sgd-fig-chk-row-detail">Syarat: tugas pendahulu selesai</span>
                        </button>
                        <button type="button" class="sgd-fig-chk-row is-ready is-clickable" data-cond-row="verified_required" data-base-detail="Syarat: bukti pendahulu disetujui">
                            <span class="sgd-fig-chk-row-title">Tugas terverifikasi</span>
                            <span class="sgd-fig-chk-row-detail">Terpilih &middot; Syarat: bukti pendahulu disetujui</span>
                        </button>
                        <button type="button" class="sgd-fig-chk-row is-clickable" data-cond-row="material_ready" data-base-detail="Alat uji tersedia">
                            <span class="sgd-fig-chk-row-title">Material / peralatan</span>
                            <span class="sgd-fig-chk-row-detail">Alat uji tersedia</span>
                        </button>
                        <button type="button" class="sgd-fig-chk-row is-clickable" data-cond-row="authorization" data-base-detail="Persetujuan pihak berwenang / klien">
                            <span class="sgd-fig-chk-row-title">Otorisasi</span>
                            <span class="sgd-fig-chk-row-detail">Persetujuan pihak berwenang / klien</span>
                        </button>
                        <button type="button" class="sgd-fig-chk-row is-clickable" data-cond-row="schedule_ready" data-base-detail="Tanggal atau jeda minimum">
                            <span class="sgd-fig-chk-row-title">Waktu / jadwal</span>
                            <span class="sgd-fig-chk-row-detail">Tanggal atau jeda minimum</span>
                        </button>

                        <div class="sgd-fig-field-card" id="sgd-tmp-ref-wrap">
                            <label class="sgd-fig-field-lbl" for="sgd-tmp-cond-ref">Tugas pendahulu</label>
                            <select id="sgd-tmp-cond-ref" class="sgd-fig-field-ctrl">
                                <?php foreach ( $vp_steps as $sm ) :
                                    $vt_ref = $sm['item'];
                                ?>
                                    <option value="<?php echo (int) $vt_ref->id; ?>">
                                        <?php echo (int) $sm['num'] . '. ' . esc_html( $vt_ref->title ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="sgd-fig-field-card">
                            <label class="sgd-fig-field-lbl" for="sgd-tmp-cond-pic">PIC kondisi</label>
                            <select id="sgd-tmp-cond-pic" class="sgd-fig-field-ctrl">
                                <option value="<?php echo esc_attr( $vp_pic ? $vp_pic->display_name : 'Supervisor' ); ?>">
                                    <?php echo esc_html( $vp_pic ? $vp_pic->display_name : 'Supervisor' ); ?>
                                </option>
                                <?php foreach ( $all_users as $u ) : ?>
                                    <?php if ( ! $vp_pic || (int) $u->ID !== (int) $vp_pic->ID ) : ?>
                                        <option value="<?php echo esc_attr( $u->display_name ); ?>"><?php echo esc_html( $u->display_name ); ?></option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="sgd-fig-field-card">
                            <label class="sgd-fig-field-lbl" for="sgd-tmp-cond-note">Konfirmasi yang diperlukan</label>
                            <input type="text" id="sgd-tmp-cond-note" class="sgd-fig-field-ctrl" placeholder="Alat uji siap pakai (bukti/konfirmasi)">
                        </div>
                    </div>

                    <div class="sgd-fig-detail-footer">
                        <button type="button" class="sgd-fig-cta-lg" id="sgd-btn-apply-cond">Tambah kondisi</button>
                    </div>
                </div>
            </div>

            <!-- ============================================================= -->
            <!-- SHEET 1D: PENUGASAN DIKONFIRMASI (FIGMA 61:3784)              -->
            <!-- ============================================================= -->
            <div class="sgd-fig-detail-overlay<?php echo $vp_auto_open_asg ? ' open' : ''; ?>"
                 id="sgd-proj-sheet-assign"
                 aria-hidden="<?php echo $vp_auto_open_asg ? 'false' : 'true'; ?>"
                 role="dialog"
                 aria-modal="true">
                <div class="sgd-fig-detail-shell">
                    <header class="sgd-fig-detail-appbar">
                        <button type="button" class="sgd-fig-detail-back" data-switch-proj-sheet="sgd-proj-sheet-checklist" aria-label="Kembali ke Checklist">
                            <span class="sgd-fig-back-glyph" aria-hidden="true">‹</span>
                        </button>
                        <div class="sgd-fig-proj-appbar-titles">
                            <span class="sgd-fig-detail-appbar-title">Penugasan dikonfirmasi</span>
                            <span class="sgd-fig-proj-appbar-sub">Supervisor &middot; Handoff</span>
                        </div>
                    </header>

                    <div class="sgd-fig-detail-scroll" style="gap:8px;">
                        <div>
                            <h2 class="sgd-fig-proj-h1" id="sgd-assign-heading">Inspeksi awal</h2>
                            <p class="sgd-fig-proj-code-line" id="sgd-assign-context"><?php echo esc_html( $vp_code . ' / JOB-01 / TUGAS-01' ); ?></p>
                        </div>

                        <!-- NOTE · PENUGASAN TERCATAT (FIGMA 61:3793) -->
                        <div class="sgd-fig-proj-billing-note is-ready">
                            <p class="sgd-fig-proj-billing-title">Penugasan tercatat</p>
                            <p class="sgd-fig-proj-billing-desc" id="sgd-assign-note-desc">Tugas siap dikerjakan oleh Semua Tim. Tidak memberi EXP sebelum hasil diverifikasi.</p>
                        </div>

                        <!-- 4 SUMMARY ROWS (FIGMA 61:3796 - 61:3805) -->
                        <div class="sgd-fig-summary-row">
                            <span class="sgd-fig-summary-lbl">PIC</span>
                            <span class="sgd-fig-summary-val" id="sgd-assign-sum-pic">Semua Tim</span>
                        </div>
                        <div class="sgd-fig-summary-row">
                            <span class="sgd-fig-summary-lbl">Status</span>
                            <span class="sgd-fig-summary-val" id="sgd-assign-sum-status">Siap</span>
                        </div>
                        <div class="sgd-fig-summary-row">
                            <span class="sgd-fig-summary-lbl">Level</span>
                            <span class="sgd-fig-summary-val" id="sgd-assign-sum-level">E</span>
                        </div>
                        <div class="sgd-fig-summary-row">
                            <span class="sgd-fig-summary-lbl">Deadline</span>
                            <span class="sgd-fig-summary-val" id="sgd-assign-sum-deadline">—</span>
                        </div>

                        <!-- INLINE HANDOFF ASSIGNMENT EDITOR -->
                        <?php if ( ! empty( $vp_steps ) ) : ?>
                            <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" style="display:flex; flex-direction:column; gap:8px; margin:2px 0 0;">
                                <input type="hidden" name="sgd_action" value="sgd_ops_assign_checklist_task">
                                <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                                <input type="hidden" name="return_page" value="pmo">
                                <input type="hidden" name="return_project_id" value="<?php echo $vp_id; ?>">

                                <div class="sgd-fig-field-card">
                                    <label class="sgd-fig-field-lbl" for="sgd-assign-todo-select">Tugas checklist</label>
                                    <select id="sgd-assign-todo-select" name="todo_id" class="sgd-fig-field-ctrl">
                                        <?php foreach ( $vp_steps as $sm ) :
                                            $vt_a = $sm['item'];
                                        ?>
                                            <option value="<?php echo (int) $vt_a->id; ?>">
                                                <?php echo (int) $sm['num'] . '. ' . esc_html( $vt_a->title ); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="sgd-fig-field-card">
                                    <label class="sgd-fig-field-lbl" for="sgd-assign-pic-select">PIC teknisi</label>
                                    <select id="sgd-assign-pic-select" name="assigned_to" class="sgd-fig-field-ctrl">
                                        <option value="0">Semua Tim</option>
                                        <?php foreach ( $all_users as $u ) : ?>
                                            <option value="<?php echo (int) $u->ID; ?>"><?php echo esc_html( $u->display_name ); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="sgd-fig-form-grid-2">
                                    <div class="sgd-fig-field-card">
                                        <label class="sgd-fig-field-lbl" for="sgd-assign-rank-select">Level</label>
                                        <select id="sgd-assign-rank-select" name="rank_letter" class="sgd-fig-field-ctrl">
                                            <?php foreach ( [ 'F', 'E', 'D', 'C', 'B', 'A', 'S' ] as $rk_l ) : ?>
                                                <option value="<?php echo esc_attr( $rk_l ); ?>">Level <?php echo esc_html( $rk_l ); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="sgd-fig-field-card">
                                        <label class="sgd-fig-field-lbl" for="sgd-assign-dl-input">Deadline</label>
                                        <input type="date" id="sgd-assign-dl-input" name="deadline" class="sgd-fig-field-ctrl">
                                    </div>
                                </div>

                                <button type="submit" class="sgd-fig-proj-outline-btn">Simpan penugasan</button>
                            </form>
                        <?php endif; ?>

                        <!-- PANEL · TUGAS SAYA (FIGMA 61:3808) -->
                        <div class="sgd-fig-prereq-panel">
                            <strong>Tugas Saya</strong>
                            <span>Teknisi menerima tugas dalam UI universal, beserta instruksi, target, bukti dan prasyarat; tidak memerlukan menu proyek manajemen.</span>
                        </div>
                    </div>

                        <div class="sgd-fig-detail-footer" style="display:flex; flex-direction:column; gap:8px;">
                        <button type="button" class="sgd-fig-cta-lg" data-switch-proj-sheet="sgd-proj-sheet-checklist">
                            Kembali ke checklist
                        </button>
                        <a href="<?php echo esc_url( $vp_my_tasks_url ); ?>" class="sgd-fig-proj-outline-btn">
                            Buka Tugas Saya
                        </a>
                    </div>
                </div>
            </div>

            <!-- ============================================================= -->
            <!-- SHEET 1E: PEKERJAAN BERULANG — ANNUAL CONTRACT (FIGMA 61:4062) -->
            <!-- ============================================================= -->
            <div class="sgd-fig-detail-overlay<?php echo $vp_auto_open_rec ? ' open' : ''; ?>"
                 id="sgd-proj-sheet-recurring"
                 aria-hidden="<?php echo $vp_auto_open_rec ? 'false' : 'true'; ?>"
                 role="dialog"
                 aria-modal="true">
                <div class="sgd-fig-detail-shell">
                    <header class="sgd-fig-detail-appbar">
                        <button type="button" class="sgd-fig-detail-back" data-close-proj-sheet aria-label="Kembali ke Kontrak tahunan">
                            <span class="sgd-fig-back-glyph" aria-hidden="true">‹</span>
                        </button>
                        <div class="sgd-fig-proj-appbar-titles">
                            <span class="sgd-fig-detail-appbar-title">Pekerjaan berulang</span>
                            <span class="sgd-fig-proj-appbar-sub">Manager / PMO &middot; Jadwal</span>
                        </div>
                    </header>

                    <?php
                    $def_rec = ! empty( $vp_rec_schedules ) ? $vp_rec_schedules[0] : null;
                    $def_rec_lead = $def_rec && ! empty( $def_rec->lead_rule )
                        ? (string) $def_rec->lead_rule
                        : ( '7 hari sebelum jadwal · PIC ' . ( $vp_pic ? $vp_pic->display_name : 'Manager' ) );
                    ?>
                    <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" style="display:flex; flex-direction:column; flex:1; min-height:0; margin:0;">
                        <input type="hidden" name="sgd_action" value="sgd_ops_save_recurring_schedule">
                        <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                        <input type="hidden" name="return_page" value="pmo">
                        <input type="hidden" name="return_project_id" value="<?php echo $vp_id; ?>">
                        <input type="hidden" name="project_id" value="<?php echo $vp_id; ?>">
                        <input type="hidden" name="schedule_id" id="sgd-rec-schedule-id" value="<?php echo $def_rec ? (int) $def_rec->id : 0; ?>">

                        <div class="sgd-fig-detail-scroll" style="gap:8px;">
                            <div>
                                <h2 class="sgd-fig-proj-h1">Jadwal pekerjaan berulang</h2>
                                <p class="sgd-fig-proj-code-line">
                                    <?php echo esc_html( ( $vp_loc_str !== '' ? $vp_loc_str : $view_proj->name ) . ' · ' . $vp_code ); ?>
                                </p>
                            </div>

                            <div class="sgd-fig-field-card">
                                <label class="sgd-fig-field-lbl" for="sgd-rec-name">Nama jadwal</label>
                                <input type="text" id="sgd-rec-name" name="schedule_name" class="sgd-fig-field-ctrl" value="<?php echo esc_attr( $def_rec ? $def_rec->schedule_name : 'Preventif — grup bulanan' ); ?>" required>
                            </div>

                            <div class="sgd-fig-field-card">
                                <label class="sgd-fig-field-lbl" for="sgd-rec-tpl">Templat pekerjaan</label>
                                <select id="sgd-rec-tpl" name="template_id" class="sgd-fig-field-ctrl">
                                    <?php foreach ( $templates as $tpl_opt ) :
                                        $tpl_disp = stripos( (string) $tpl_opt->name, 'JOB-01' ) !== false
                                            ? 'Maintenance AC · Checklist'
                                            : (string) $tpl_opt->name;
                                    ?>
                                        <option value="<?php echo (int) $tpl_opt->id; ?>" <?php selected( $def_rec ? (int) $def_rec->template_id : 0, (int) $tpl_opt->id ); ?>>
                                            <?php echo esc_html( $tpl_disp ); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="sgd-fig-field-card">
                                <label class="sgd-fig-field-lbl" for="sgd-rec-asset">Aset / kelompok</label>
                                <input type="text" id="sgd-rec-asset" name="asset_group" class="sgd-fig-field-ctrl" value="<?php echo esc_attr( $def_rec ? $def_rec->asset_group : 'Grup A · aset terpilih' ); ?>">
                            </div>

                            <div class="sgd-fig-field-card">
                                <label class="sgd-fig-field-lbl" for="sgd-rec-freq">Frekuensi</label>
                                <select id="sgd-rec-freq" name="frequency" class="sgd-fig-field-ctrl">
                                    <?php foreach ( [ 'Setiap bulan', 'Setiap minggu', 'Setiap 2 minggu', 'Setiap kuartal', 'Setiap semester', 'Setiap tahun' ] as $fq ) : ?>
                                        <option value="<?php echo esc_attr( $fq ); ?>" <?php selected( $def_rec ? (string) $def_rec->frequency : 'Setiap bulan', $fq ); ?>>
                                            <?php echo esc_html( $fq ); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="sgd-fig-field-card">
                                <label class="sgd-fig-field-lbl" for="sgd-rec-period">Periode aktif</label>
                                <input type="text" id="sgd-rec-period" name="active_period" class="sgd-fig-field-ctrl" value="<?php echo esc_attr( $def_rec && ! empty( $def_rec->active_period ) ? $def_rec->active_period : $vp_period_str ); ?>">
                            </div>

                            <div class="sgd-fig-field-card">
                                <label class="sgd-fig-field-lbl" for="sgd-rec-lead">Pembuatan pekerjaan</label>
                                <input type="text" id="sgd-rec-lead" name="lead_rule" class="sgd-fig-field-ctrl" value="<?php echo esc_attr( $def_rec_lead ); ?>">
                            </div>

                            <label style="display:flex; align-items:center; gap:8px; font-size:12.5px; color:#242923; cursor:pointer; padding:2px 2px 0;">
                                <input type="checkbox" name="generate_occurrence_now" value="1" <?php checked( $vp_total_c === 0 ); ?> style="accent-color:#194E3C;">
                                <span>Terapkan checklist untuk periode aktif sekarang</span>
                            </label>

                            <!-- NOTE · PRASYARAT & PENGULANGAN (FIGMA 61:4077) -->
                            <div class="sgd-fig-proj-billing-note is-ready">
                                <p class="sgd-fig-proj-billing-title">Prasyarat &amp; pengulangan</p>
                                <p class="sgd-fig-proj-billing-desc">Terapkan checklist templat pada tiap kejadian. Cegah duplikasi berdasarkan jadwal/aset/periode; perubahan tidak mengubah pekerjaan historis.</p>
                            </div>
                        </div>

                        <div class="sgd-fig-detail-footer">
                            <button type="submit" class="sgd-fig-cta-lg">Simpan jadwal</button>
                        </div>
                    </form>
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
                                <label class="sgd-form-label">Pola pelaksanaan</label>
                                <select name="execution_pattern" class="sgd-form-select">
                                    <option value="one_time" <?php selected( $vp_patt, 'one_time' ); ?>>Satu kali (Proyek)</option>
                                    <option value="recurring" <?php selected( $vp_patt, 'recurring' ); ?>>Berulang (Kontrak tahunan)</option>
                                    <option value="continuous" <?php selected( $vp_patt, 'continuous' ); ?>>Kontinu (Operasi berkelanjutan)</option>
                                </select>
                            </div>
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
                var projCode = <?php echo wp_json_encode( $vp_code ); ?>;
                var projTasks = <?php echo wp_json_encode( $vp_prereq_json ); ?>;
                var recSchedules = <?php echo wp_json_encode( $vp_rec_json ?? [] ); ?>;
                var typeLabels = <?php echo wp_json_encode( $vp_rule_type_labels ); ?>;
                var initialAssignTid = <?php echo (int) $vp_assign_tid; ?>;
                var activeConditions = [];
                var selectedNewType = 'verified_required';
                var countWords = { 1: 'Satu kondisi', 2: 'Dua kondisi', 3: 'Tiga kondisi', 4: 'Empat kondisi', 5: 'Lima kondisi' };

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
                function isCondMet(c) {
                    if (c.type === 'done_required' || c.type === 'verified_required') {
                        var ref = getTaskMeta(c.ref_todo_id);
                        if (!ref) return true;
                        if (c.type === 'verified_required') return ref.status === 'closed';
                        return ref.status === 'closed' || ref.status === 'pending_verification';
                    }
                    return !!c.met;
                }
                function syncPrereqUI() {
                    var tSel = document.getElementById('sgd-prereq-target-task');
                    var lgInp = document.getElementById('sgd-prereq-logic-input');
                    var jsonInp = document.getElementById('sgd-prereq-conditions-json');
                    var listEl = document.getElementById('sgd-prereq-cond-list');
                    var appTitle = document.getElementById('sgd-prereq-appbar-title');
                    var headEl = document.getElementById('sgd-prereq-heading');
                    var ctxEl = document.getElementById('sgd-prereq-context');
                    var blkNote = document.getElementById('sgd-prereq-blocked-note');
                    var blkDesc = document.getElementById('sgd-prereq-blocked-desc');
                    if (!tSel || !lgInp || !jsonInp || !listEl) return;

                    var meta = getTaskMeta(tSel.value) || projTasks[0];
                    var lg = lgInp.value === 'or' ? 'or' : 'and';
                    var cnt = activeConditions.length;

                    jsonInp.value = JSON.stringify(activeConditions.map(function(c){
                        return {
                            type: c.type,
                            ref_todo_id: parseInt(c.ref_todo_id, 10) || 0,
                            pic: c.pic || '',
                            note: c.note || '',
                            met: !!c.met
                        };
                    }));

                    if (appTitle) {
                        appTitle.textContent = cnt >= 3 ? ('Prasyarat · ' + (countWords[cnt] || (cnt + ' kondisi'))) : 'Prasyarat tugas';
                    }
                    if (headEl && meta) {
                        headEl.textContent = (cnt >= 3 ? 'Aturan · ' : 'Prasyarat · ') + meta.title;
                    }
                    if (ctxEl && meta) {
                        if (cnt >= 2) {
                            var cw = countWords[cnt] || (cnt + ' kondisi');
                            ctxEl.textContent = 'JOB-01 / ' + meta.code + ' · ' + cw + ' · ' + (lg === 'or' ? 'SALAH SATU harus terpenuhi' : 'SEMUA harus terpenuhi');
                        } else {
                            ctxEl.textContent = 'JOB-01 / ' + meta.code + ' · Draf aturan';
                        }
                    }

                    listEl.innerHTML = '';
                    var metCount = 0;

                    if (!cnt) {
                        var emptyCard = document.createElement('div');
                        emptyCard.className = 'sgd-fig-chk-row is-ready';
                        emptyCard.innerHTML = '<p class="sgd-fig-chk-row-title">Tanpa prasyarat</p><p class="sgd-fig-chk-row-detail">Siap dikerjakan langsung · Ketuk ＋ Tambah kondisi jika diperlukan</p>';
                        listEl.appendChild(emptyCard);
                    } else {
                        activeConditions.forEach(function(c, idx){
                            var numStr = (idx + 1) < 10 ? ('0' + (idx + 1)) : String(idx + 1);
                            var met = isCondMet(c);
                            if (met) metCount++;
                            var isTaskCond = (c.type === 'done_required' || c.type === 'verified_required');
                            var tpLbl = typeLabels[c.type] || 'Tugas selesai';
                            var rowTitle = (cnt >= 3 ? numStr : ('Kondisi ' + numStr)) + ' · ' + (isTaskCond && cnt < 3 ? 'Tugas' : tpLbl);
                            var rowDetail = '';

                            if (isTaskCond) {
                                var refObj = getTaskMeta(c.ref_todo_id);
                                var rName = refObj ? refObj.title : ('Tugas #' + c.ref_todo_id);
                                if (cnt >= 3) {
                                    rowDetail = rName + ' · ' + (met ? 'terpenuhi' : 'belum terpenuhi');
                                } else {
                                    rowDetail = rName + ' → ' + (c.type === 'verified_required' ? 'Terverifikasi' : 'Selesai') + (met ? ' (terpenuhi)' : '');
                                }
                            } else {
                                var noteTxt = c.note || (c.type === 'material_ready' ? 'Alat uji tersedia' : tpLbl);
                                rowDetail = noteTxt + (c.pic ? (' · PIC ' + c.pic) : '') + (met ? ' · terpenuhi' : '');
                            }

                            var card = document.createElement('div');
                            var toneCls = cnt >= 3 ? (met ? 'is-ready' : 'is-blocked') : (met ? 'is-ready' : '');
                            card.className = 'sgd-fig-chk-row has-actions' + (toneCls ? (' ' + toneCls) : '');

                            var mainDiv = document.createElement('div');
                            mainDiv.className = 'sgd-fig-chk-row-main';
                            var pTitle = document.createElement('p');
                            pTitle.className = 'sgd-fig-chk-row-title';
                            pTitle.textContent = rowTitle;
                            var pDet = document.createElement('p');
                            pDet.className = 'sgd-fig-chk-row-detail';
                            pDet.textContent = rowDetail;
                            mainDiv.appendChild(pTitle);
                            mainDiv.appendChild(pDet);

                            var actDiv = document.createElement('div');
                            actDiv.className = 'sgd-fig-chk-row-actions';
                            if (!isTaskCond) {
                                var toggleBtn = document.createElement('button');
                                toggleBtn.type = 'button';
                                toggleBtn.className = 'sgd-fig-cond-chip-btn';
                                toggleBtn.textContent = c.met ? 'Siap ✓' : 'Tandai siap';
                                toggleBtn.addEventListener('click', function(){
                                    activeConditions[idx].met = !activeConditions[idx].met;
                                    syncPrereqUI();
                                });
                                actDiv.appendChild(toggleBtn);
                            }
                            var delBtn = document.createElement('button');
                            delBtn.type = 'button';
                            delBtn.className = 'sgd-fig-cond-del-btn';
                            delBtn.setAttribute('aria-label', 'Hapus kondisi');
                            delBtn.textContent = '×';
                            delBtn.addEventListener('click', function(){
                                activeConditions.splice(idx, 1);
                                syncPrereqUI();
                            });
                            actDiv.appendChild(delBtn);

                            card.appendChild(mainDiv);
                            card.appendChild(actDiv);
                            listEl.appendChild(card);
                        });
                    }

                    var isBlockedNow = cnt > 0 && (lg === 'or' ? (metCount === 0) : (metCount < cnt));
                    if (blkNote) {
                        blkNote.style.display = isBlockedNow ? '' : 'none';
                        if (blkDesc) {
                            blkDesc.textContent = (lg === 'or' ? 'Penuhi salah satu kondisi' : 'Penuhi semua kondisi') +
                                ' untuk membuka tugas. UI teknisi hanya menampilkan alasan dan PIC, bukan struktur aturan internal.';
                        }
                    }
                }

                function loadPrereqForTask(taskId) {
                    var tSel = document.getElementById('sgd-prereq-target-task');
                    var lgInp = document.getElementById('sgd-prereq-logic-input');
                    if (!tSel || !projTasks.length) {
                        openProjSheet('sgd-proj-sheet-add-task');
                        return;
                    }
                    var meta = getTaskMeta(taskId) || projTasks[0];
                    tSel.value = String(meta.id);
                    var lg = (meta.logic === 'or') ? 'or' : 'and';
                    if (lgInp) lgInp.value = lg;
                    document.querySelectorAll('#sgd-prereq-logic-toggle .sgd-fig-logic-opt').forEach(function(b){
                        b.classList.toggle('is-active', b.getAttribute('data-logic') === lg);
                    });
                    activeConditions = Array.isArray(meta.conditions) ? meta.conditions.map(function(c){
                        return {
                            type: c.type || 'verified_required',
                            ref_todo_id: parseInt(c.ref_todo_id, 10) || 0,
                            pic: c.pic || '',
                            note: c.note || '',
                            met: !!c.met
                        };
                    }) : [];
                    syncPrereqUI();
                    openProjSheet('sgd-proj-sheet-prereq');
                }

                function syncAddCondModal() {
                    var tSel = document.getElementById('sgd-prereq-target-task');
                    var meta = tSel ? (getTaskMeta(tSel.value) || projTasks[0]) : projTasks[0];
                    var ctx = document.getElementById('sgd-add-cond-context');
                    if (ctx && meta) {
                        ctx.textContent = 'JOB-01 / ' + meta.code + ' · ' + meta.title;
                    }
                    var isTask = (selectedNewType === 'done_required' || selectedNewType === 'verified_required');
                    var refWrap = document.getElementById('sgd-tmp-ref-wrap');
                    var refSel = document.getElementById('sgd-tmp-cond-ref');
                    if (refWrap) refWrap.style.display = isTask ? '' : 'none';
                    if (refSel && meta) {
                        var firstValid = 0;
                        Array.prototype.forEach.call(refSel.options, function(opt){
                            var oid = parseInt(opt.value, 10) || 0;
                            opt.disabled = (oid === meta.id);
                            if (!opt.disabled && !firstValid) firstValid = oid;
                        });
                        if (parseInt(refSel.value, 10) === meta.id && firstValid) {
                            refSel.value = String(firstValid);
                        }
                    }
                    document.querySelectorAll('[data-cond-row]').forEach(function(row){
                        var tp = row.getAttribute('data-cond-row');
                        var baseDet = row.getAttribute('data-base-detail') || '';
                        var detEl = row.querySelector('.sgd-fig-chk-row-detail');
                        var active = (tp === selectedNewType);
                        row.classList.toggle('is-ready', active);
                        if (detEl) {
                            detEl.textContent = active ? ('Terpilih · ' + baseDet) : baseDet;
                        }
                    });
                }

                function loadAssignForTask(taskId) {
                    if (!projTasks.length) {
                        openProjSheet('sgd-proj-sheet-add-task');
                        return;
                    }
                    var meta = getTaskMeta(taskId) || projTasks[0];
                    var head = document.getElementById('sgd-assign-heading');
                    var ctx = document.getElementById('sgd-assign-context');
                    var note = document.getElementById('sgd-assign-note-desc');
                    var sPic = document.getElementById('sgd-assign-sum-pic');
                    var sSt = document.getElementById('sgd-assign-sum-status');
                    var sLv = document.getElementById('sgd-assign-sum-level');
                    var sDl = document.getElementById('sgd-assign-sum-deadline');
                    var selTodo = document.getElementById('sgd-assign-todo-select');
                    var selPic = document.getElementById('sgd-assign-pic-select');
                    var selRank = document.getElementById('sgd-assign-rank-select');
                    var inpDl = document.getElementById('sgd-assign-dl-input');

                    if (head) head.textContent = meta.title;
                    if (ctx) ctx.textContent = projCode + ' / JOB-01 / ' + meta.code;
                    if (note) {
                        note.textContent = meta.isLocked
                            ? ('Penugasan untuk ' + meta.picName + ' tercatat. Tugas terbuka setelah prasyarat terpenuhi; tidak memberi EXP sebelum hasil diverifikasi.')
                            : ('Tugas siap dikerjakan oleh ' + meta.picName + '. Tidak memberi EXP sebelum hasil diverifikasi.');
                    }
                    if (sPic) sPic.textContent = meta.picName;
                    if (sSt) sSt.textContent = meta.statusLbl;
                    if (sLv) sLv.textContent = meta.rank;
                    if (sDl) sDl.textContent = meta.dlFmt;
                    if (selTodo) selTodo.value = String(meta.id);
                    if (selPic) selPic.value = String(meta.picId || 0);
                    if (selRank) selRank.value = meta.rank || 'E';
                    if (inpDl) inpDl.value = meta.dlRaw || '';
                }

                if (initialAssignTid && projTasks.length) {
                    loadAssignForTask(initialAssignTid);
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
                document.querySelectorAll('[data-open-assign-task]').forEach(function(card){
                    card.addEventListener('click', function(){
                        loadAssignForTask(card.getAttribute('data-open-assign-task'));
                        openProjSheet('sgd-proj-sheet-assign');
                    });
                    card.addEventListener('keydown', function(e){
                        if (e.key === 'Enter' || e.key === ' ') {
                            e.preventDefault();
                            loadAssignForTask(card.getAttribute('data-open-assign-task'));
                            openProjSheet('sgd-proj-sheet-assign');
                        }
                    });
                });
                document.querySelectorAll('[data-open-prereq-default]').forEach(function(btn){
                    btn.addEventListener('click', function(){
                        var tid = parseInt(btn.getAttribute('data-open-prereq-default'), 10) || (projTasks[0] ? projTasks[0].id : 0);
                        loadPrereqForTask(tid);
                    });
                });
                document.querySelectorAll('[data-open-assign-default]').forEach(function(btn){
                    btn.addEventListener('click', function(){
                        var tid = parseInt(btn.getAttribute('data-open-assign-default'), 10) || (projTasks[0] ? projTasks[0].id : 0);
                        loadAssignForTask(tid);
                        openProjSheet('sgd-proj-sheet-assign');
                    });
                });
                document.querySelectorAll('[data-open-recurring-sched]').forEach(function(btn){
                    btn.addEventListener('click', function(){
                        var sid = parseInt(btn.getAttribute('data-open-recurring-sched'), 10) || 0;
                        var found = null;
                        for (var i = 0; i < recSchedules.length; i++) {
                            if (recSchedules[i].id === sid) { found = recSchedules[i]; break; }
                        }
                        if (!found && recSchedules.length) found = recSchedules[0];
                        if (found) {
                            var elId = document.getElementById('sgd-rec-schedule-id');
                            var elNm = document.getElementById('sgd-rec-name');
                            var elTp = document.getElementById('sgd-rec-tpl');
                            var elAs = document.getElementById('sgd-rec-asset');
                            var elFq = document.getElementById('sgd-rec-freq');
                            var elPr = document.getElementById('sgd-rec-period');
                            var elLd = document.getElementById('sgd-rec-lead');
                            if (elId) elId.value = String(found.id);
                            if (elNm) elNm.value = found.schedule_name;
                            if (elTp && found.template_id) elTp.value = String(found.template_id);
                            if (elAs) elAs.value = found.asset_group;
                            if (elFq) elFq.value = found.frequency;
                            if (elPr) elPr.value = found.active_period;
                            if (elLd) elLd.value = found.lead_rule;
                        }
                        openProjSheet('sgd-proj-sheet-recurring');
                    });
                });

                var asgTodoSel = document.getElementById('sgd-assign-todo-select');
                if (asgTodoSel) {
                    asgTodoSel.addEventListener('change', function(){
                        loadAssignForTask(asgTodoSel.value);
                    });
                }

                var tSelMain = document.getElementById('sgd-prereq-target-task');
                if (tSelMain) {
                    tSelMain.addEventListener('change', function(){
                        loadPrereqForTask(tSelMain.value);
                    });
                }
                document.querySelectorAll('#sgd-prereq-logic-toggle .sgd-fig-logic-opt').forEach(function(btn){
                    btn.addEventListener('click', function(){
                        var lg = btn.getAttribute('data-logic') === 'or' ? 'or' : 'and';
                        var lgInp = document.getElementById('sgd-prereq-logic-input');
                        if (lgInp) lgInp.value = lg;
                        document.querySelectorAll('#sgd-prereq-logic-toggle .sgd-fig-logic-opt').forEach(function(b){
                            b.classList.toggle('is-active', b === btn);
                        });
                        syncPrereqUI();
                    });
                });

                var openAddCondBtn = document.getElementById('sgd-btn-open-add-cond');
                if (openAddCondBtn) {
                    openAddCondBtn.addEventListener('click', function(){
                        syncAddCondModal();
                        openProjSheet('sgd-proj-sheet-add-prereq');
                    });
                }
                document.querySelectorAll('[data-cond-row]').forEach(function(row){
                    row.addEventListener('click', function(){
                        selectedNewType = row.getAttribute('data-cond-row') || 'verified_required';
                        syncAddCondModal();
                    });
                });
                var applyCondBtn = document.getElementById('sgd-btn-apply-cond');
                if (applyCondBtn) {
                    applyCondBtn.addEventListener('click', function(){
                        var tSel = document.getElementById('sgd-prereq-target-task');
                        var targetMeta = tSel ? getTaskMeta(tSel.value) : null;
                        var refSel = document.getElementById('sgd-tmp-cond-ref');
                        var picEl = document.getElementById('sgd-tmp-cond-pic');
                        var noteEl = document.getElementById('sgd-tmp-cond-note');
                        var isTask = (selectedNewType === 'done_required' || selectedNewType === 'verified_required');
                        var refId = isTask && refSel ? (parseInt(refSel.value, 10) || 0) : 0;
                        if (isTask) {
                            if (!refId || (targetMeta && refId === targetMeta.id)) {
                                alert('Pilih tugas pendahulu yang berbeda dari tugas yang sedang diatur.');
                                return;
                            }
                        }
                        activeConditions.push({
                            type: selectedNewType,
                            ref_todo_id: refId,
                            pic: picEl ? picEl.value : '',
                            note: noteEl ? noteEl.value.trim() : '',
                            met: false
                        });
                        if (noteEl) noteEl.value = '';
                        syncPrereqUI();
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
            <input type="hidden" name="execution_pattern" id="sgd-reg-inp-pattern" value="<?php echo $open_reg_contract ? 'recurring' : 'one_time'; ?>">
            <input type="hidden" name="seed_default_job01" value="1">
            <input type="hidden" name="manager_id" id="sgd-reg-proj-mgr" value="<?php echo (int) $user_id; ?>">

            <!-- ============================================================= -->
            <!-- SCREEN 1 (FIGMA 61:3481): KLASIFIKASI PEKERJAAN               -->
            <!-- ============================================================= -->
            <div id="sgd-reg-step-1" style="display:flex; flex-direction:column; gap:8px;">
                <header class="sgd-fig-proj-appbar">
                    <button type="button" class="sgd-fig-proj-back" id="sgd-reg-close-to-port" aria-label="Kembali ke Portofolio">
                        <span class="sgd-fig-back-glyph" aria-hidden="true">‹</span>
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
            <!-- SCREEN 2 (FIGMA 61:3525 & 61:3954): LINGKUP / KONTRAK TAHUNAN -->
            <!-- ============================================================= -->
            <div id="sgd-reg-step-2" style="display:none; flex-direction:column; gap:8px;">
                <header class="sgd-fig-proj-appbar">
                    <button type="button" class="sgd-fig-proj-back" id="sgd-reg-back-to-step-1" aria-label="Kembali ke Klasifikasi pekerjaan">
                        <span class="sgd-fig-back-glyph" aria-hidden="true">‹</span>
                    </button>
                    <div class="sgd-fig-proj-appbar-titles">
                        <span class="sgd-fig-proj-appbar-title" id="sgd-reg-step2-appbar-title">Lingkup &amp; penanggung jawab</span>
                        <span class="sgd-fig-proj-appbar-sub">Management &middot; Registrasi</span>
                    </div>
                </header>

                <div class="sgd-fig-proj-hero">
                    <h1 class="sgd-fig-proj-h1" id="sgd-reg-step2-h1">Definisikan lingkup</h1>
                    <p class="sgd-fig-proj-code-line" id="sgd-reg-step2-ctx">Langkah 2 dari 2 &middot; Klien / Simple / Satu kali</p>
                    <p class="sgd-fig-proj-status-line" id="sgd-reg-step2-annual-sub" style="display:none; margin-top:4px;">Annual contract &middot; maintenance</p>
                </div>

                <div class="sgd-fig-field-card">
                    <label class="sgd-fig-field-lbl" for="sgd-reg-proj-name" id="sgd-reg-lbl-name">Nama proyek &middot; wajib</label>
                    <input type="text" id="sgd-reg-proj-name" name="project_name" class="sgd-fig-field-ctrl" placeholder="Servis AC Apartemen" required>
                </div>

                <div class="sgd-fig-field-card">
                    <label class="sgd-fig-field-lbl" for="sgd-reg-proj-client" id="sgd-reg-lbl-client">Klien / properti &middot; wajib</label>
                    <input type="text" id="sgd-reg-proj-client" name="project_address" class="sgd-fig-field-ctrl" placeholder="Apartemen Demo · Unit 203" required>
                </div>

                <div class="sgd-fig-field-card is-long">
                    <label class="sgd-fig-field-lbl" for="sgd-reg-proj-scope" id="sgd-reg-lbl-scope">Lingkup &amp; hasil yang disetujui</label>
                    <textarea id="sgd-reg-proj-scope" name="scope_summary" rows="2" class="sgd-fig-field-ctrl" placeholder="Inspeksi, cuci indoor/outdoor, uji fungsi dan laporan 1 unit AC." required></textarea>
                </div>

                <div class="sgd-fig-field-card">
                    <label class="sgd-fig-field-lbl" for="sgd-reg-proj-pic" id="sgd-reg-lbl-pic">Pemilik proyek &middot; wajib</label>
                    <select id="sgd-reg-proj-pic" name="pic_user_id" class="sgd-fig-field-ctrl">
                        <?php foreach ( $all_users as $u ) : ?>
                            <option value="<?php echo (int) $u->ID; ?>" data-uname="<?php echo esc_attr( $u->display_name ); ?>" <?php selected( (int) $u->ID, $user_id ); ?>>
                                <?php echo esc_html( $u->display_name ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="sgd-fig-field-card">
                    <label class="sgd-fig-field-lbl" for="sgd-reg-start" id="sgd-reg-lbl-dates">Mulai &ndash; target</label>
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
                        <option value="Penagihan periodik bulanan">Penagihan periodik bulanan</option>
                        <option value="Termin / progres bertahap">Termin / progres bertahap</option>
                        <option value="Tanpa penagihan (Internal)">Tanpa penagihan (Internal)</option>
                    </select>
                </div>

                <!-- NOTE · CHECKLIST AWAL (61:3540) OR TIPE DAN POLA INDEPENDEN (61:3970) -->
                <div class="sgd-fig-green-note">
                    <p class="sgd-fig-green-note-title" id="sgd-reg-step2-note-title">Checklist awal</p>
                    <p class="sgd-fig-green-note-desc" id="sgd-reg-step2-note-desc">Sistem membuat JOB-01 default dari templat maintenance. Tugas baru tetap berada dalam pekerjaan.</p>
                </div>

                <div class="sgd-fig-proj-footer">
                    <button type="button" class="sgd-fig-cta-lg" id="sgd-reg-to-step-3">
                        Ajukan persetujuan
                    </button>
                </div>
            </div>

            <!-- ============================================================= -->
            <!-- SCREEN 3 (FIGMA 61:3560 & 61:3990): PERSETUJUAN PROYEK/KONTRAK -->
            <!-- ============================================================= -->
            <div id="sgd-reg-step-3" style="display:none; flex-direction:column; gap:8px;">
                <header class="sgd-fig-proj-appbar">
                    <button type="button" class="sgd-fig-proj-back" id="sgd-reg-back-to-step-2" aria-label="Kembali">
                        <span class="sgd-fig-back-glyph" aria-hidden="true">‹</span>
                    </button>
                    <div class="sgd-fig-proj-appbar-titles">
                        <span class="sgd-fig-proj-appbar-title" id="sgd-reg-step3-appbar-title">Persetujuan proyek</span>
                        <span class="sgd-fig-proj-appbar-sub">Management &middot; Otorisasi</span>
                    </div>
                </header>

                <div class="sgd-fig-proj-hero">
                    <h1 class="sgd-fig-proj-h1">Tinjau sebelum aktivasi</h1>
                    <p class="sgd-fig-proj-code-line" id="sgd-reg-step3-ctx">Otorisasi &middot; Reviewer berwenang</p>
                </div>

                <!-- PROJECT / CONTRACT PREVIEW PANEL (FIGMA 61:3569 & 61:3999) -->
                <div class="sgd-fig-proj-status-card">
                    <h2 class="sgd-fig-proj-status-title" id="sgd-reg-rev-name">Servis AC Apartemen</h2>
                    <p class="sgd-fig-proj-status-line" id="sgd-reg-rev-meta">Klien &middot; Simple &middot; Satu kali</p>
                    <p class="sgd-fig-proj-status-line" id="sgd-reg-rev-sched">Jadwal fleksibel</p>
                </div>

                <!-- ONE-TIME PROJECT APPROVAL SUMMARY (FIGMA 61:3572 - 61:3582) -->
                <div id="sgd-reg-rev-onetime-wrap" style="display:flex; flex-direction:column; gap:8px;">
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

                    <div class="sgd-fig-prereq-panel">
                        <strong>Batas pekerjaan</strong>
                        <span id="sgd-reg-rev-boundary">Perbaikan tambahan memerlukan perubahan lingkup.</span>
                    </div>
                </div>

                <!-- ANNUAL CONTRACT APPROVAL FIELDS & ATURAN AKTIVASI (FIGMA 61:4002 - 61:4007) -->
                <div id="sgd-reg-rev-annual-wrap" style="display:none; flex-direction:column; gap:8px;">
                    <div class="sgd-fig-field-card">
                        <span class="sgd-fig-field-lbl">Periode kontrak</span>
                        <p class="sgd-fig-field-val" id="sgd-reg-ann-period">01 Jan&ndash;31 Des <?php echo esc_html( date_i18n( 'Y' ) ); ?></p>
                    </div>
                    <div class="sgd-fig-field-card is-long">
                        <span class="sgd-fig-field-lbl">Lingkup / hasil</span>
                        <p class="sgd-fig-field-val" id="sgd-reg-ann-scope">&mdash;</p>
                    </div>
                    <div class="sgd-fig-field-card">
                        <span class="sgd-fig-field-lbl">Dasar penagihan</span>
                        <p class="sgd-fig-field-val" id="sgd-reg-ann-bill">Penagihan periodik bulanan</p>
                    </div>
                    <div class="sgd-fig-proj-billing-note is-ready">
                        <p class="sgd-fig-proj-billing-title">Aturan aktivasi</p>
                        <p class="sgd-fig-proj-billing-desc">Simpan satu kontrak induk. Kelompok aset, kalender dan checklist berulang dikelola setelah aktivasi.</p>
                    </div>
                </div>

                <!-- NOTE · MENUNGGU PERSETUJUAN (FIGMA 61:3585 & 61:4008) -->
                <div class="sgd-fig-proj-billing-note">
                    <p class="sgd-fig-proj-billing-title">Menunggu persetujuan</p>
                    <p class="sgd-fig-proj-billing-desc" id="sgd-reg-rev-wait-desc">Draf tidak dapat ditugaskan. Sistem membuat catatan persetujuan dan mengaktifkan lingkup saat disetujui.</p>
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
                <span class="sgd-fig-back-glyph" aria-hidden="true">‹</span>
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
                    } elseif ( $p_patt === 'recurring' ) {
                        $p_st_cls = $st_row['blocked'] > 0 ? ' is-amber' : '';
                        $p_st_txt = 'Aktif · Jadwal berulang' . ( $st_row['tot'] > 0 ? ( ' (' . (int) $st_row['done'] . '/' . (int) $st_row['tot'] . ' terverifikasi)' ) : '' );
                    } elseif ( $st_row['tot'] > 0 ) {
                        $p_st_cls = $st_row['blocked'] > 0 ? ' is-amber' : '';
                        $p_st_txt = 'Aktif · JOB-01, ' . (int) $st_row['done'] . '/' . (int) $st_row['tot'] . ' terverifikasi' . ( $st_row['blocked'] > 0 ? ' (' . (int) $st_row['blocked'] . ' kendala)' : '' );
                    } else {
                        $p_st_cls = '';
                        $p_st_txt = 'Aktif · ' . ( $p_patt === 'continuous' ? 'Pekerjaan rutin' : 'Lingkup disetujui' );
                    }
                ?>
                    <a href="<?php echo esc_url( $open_p_url ); ?>"
                       class="sgd-fig-port-item sgd-port-card"
                       data-purpose="<?php echo esc_attr( $p_purp ); ?>"
                       data-search="<?php echo esc_attr( $p_search ); ?>">
                        <span class="sgd-fig-port-item-top">
                            <span class="sgd-fig-port-item-name"><?php echo esc_html( $pr->name ); ?></span>
                            <span class="sgd-fig-proj-checklist-chev" aria-hidden="true">›</span>
                        </span>
                        <span class="sgd-fig-port-item-axes"><?php echo esc_html( $p_axes_txt ); ?></span>
                        <span class="sgd-fig-port-item-status<?php echo esc_attr( $p_st_cls ); ?>"><?php echo esc_html( $p_st_txt ); ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- FIXED ACTIONS FOOTER: ＋ BUAT PROYEK / OPERASI (FIGMA 61:3456) -->
        <div class="sgd-fig-proj-footer">
            <button type="button" class="sgd-fig-cta-lg" id="sgd-open-reg-wizard-btn">
                ＋ Buat proyek / operasi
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

        var openAnnualDirect = <?php echo $open_reg_contract ? 'true' : 'false'; ?>;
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

        function isAnnualMode() {
            return (inpPatt && inpPatt.value === 'recurring');
        }

        function syncStep2Labels() {
            var annual = isAnnualMode();
            var appTitle = document.getElementById('sgd-reg-step2-appbar-title');
            var h1El = document.getElementById('sgd-reg-step2-h1');
            var ctx2 = document.getElementById('sgd-reg-step2-ctx');
            var annSub = document.getElementById('sgd-reg-step2-annual-sub');
            var catInp = document.getElementById('sgd-reg-biz-cat');
            var nameInp = document.getElementById('sgd-reg-proj-name');
            var cliInp = document.getElementById('sgd-reg-proj-client');
            var scpInp = document.getElementById('sgd-reg-proj-scope');
            var lblName = document.getElementById('sgd-reg-lbl-name');
            var lblCli = document.getElementById('sgd-reg-lbl-client');
            var lblScp = document.getElementById('sgd-reg-lbl-scope');
            var lblPic = document.getElementById('sgd-reg-lbl-pic');
            var lblDates = document.getElementById('sgd-reg-lbl-dates');
            var ntTitle = document.getElementById('sgd-reg-step2-note-title');
            var ntDesc = document.getElementById('sgd-reg-step2-note-desc');
            var sd = document.getElementById('sgd-reg-start');
            var td = document.getElementById('sgd-reg-target');

            if (annual) {
                if (appTitle) appTitle.textContent = 'Daftar kontrak tahunan';
                if (h1El) h1El.textContent = (nameInp && nameInp.value.trim()) ? nameInp.value.trim() : 'Daftar kontrak tahunan';
                if (ctx2) ctx2.textContent = getAxesSlash();
                if (annSub) {
                    var catLower = (catInp && catInp.value.trim()) ? catInp.value.trim().toLowerCase() : 'maintenance';
                    annSub.textContent = 'Annual contract · ' + catLower;
                    annSub.style.display = '';
                }
                if (lblName) lblName.textContent = 'Nama proyek / operasi';
                if (lblCli) lblCli.textContent = 'Klien / kontrak';
                if (lblScp) lblScp.textContent = 'Lingkup / hasil';
                if (lblPic) lblPic.textContent = 'Pemilik';
                if (lblDates) lblDates.textContent = 'Periode kontrak';
                if (nameInp) nameInp.placeholder = 'RSU Bella — Kontrak AC';
                if (cliInp) cliInp.placeholder = 'RSU Bella · CTR-01';
                if (scpInp) scpInp.placeholder = 'Preventif dan korektif sesuai kontrak untuk aset AC terdaftar (contoh: 200).';
                if (ntTitle) ntTitle.textContent = 'Tipe dan pola independen';
                if (ntDesc) ntDesc.textContent = 'Pilih mode berdasarkan kompleksitas, bukan kategori bisnis. Tetap satu mesin tugas.';
                if (sd && td && !sd.value && !td.value) {
                    var yr = new Date().getFullYear();
                    sd.value = yr + '-01-01';
                    td.value = yr + '-12-31';
                }
            } else {
                if (appTitle) appTitle.textContent = 'Lingkup & penanggung jawab';
                if (h1El) h1El.textContent = 'Definisikan lingkup';
                if (ctx2) ctx2.textContent = 'Langkah 2 dari 2 · ' + getAxesSlash();
                if (annSub) annSub.style.display = 'none';
                if (lblName) lblName.textContent = 'Nama proyek · wajib';
                if (lblCli) lblCli.textContent = 'Klien / properti · wajib';
                if (lblScp) lblScp.textContent = 'Lingkup & hasil yang disetujui';
                if (lblPic) lblPic.textContent = 'Pemilik proyek · wajib';
                if (lblDates) lblDates.textContent = 'Mulai – target';
                if (nameInp) nameInp.placeholder = 'Servis AC Apartemen';
                if (cliInp) cliInp.placeholder = 'Apartemen Demo · Unit 203';
                if (scpInp) scpInp.placeholder = 'Inspeksi, cuci indoor/outdoor, uji fungsi dan laporan 1 unit AC.';
                if (ntTitle) ntTitle.textContent = 'Checklist awal';
                if (ntDesc) ntDesc.textContent = 'Sistem membuat JOB-01 default dari templat maintenance. Tugas baru tetap berada dalam pekerjaan.';
            }
        }

        function showWizardStep(n) {
            if (!step1 || !step2 || !step3) return;
            step1.style.display = (n === 1) ? 'flex' : 'none';
            step2.style.display = (n === 2) ? 'flex' : 'none';
            step3.style.display = (n === 3) ? 'flex' : 'none';
            if (n === 2) syncStep2Labels();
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
                if (ntTitle) ntTitle.textContent = (v === 'recurring') ? 'Berulang · Kontrak tahunan' : (pattLabels[v] || 'Satu kali');
                var step2BtnLbl = document.getElementById('sgd-reg-to-step-2');
                if (step2BtnLbl) {
                    step2BtnLbl.textContent = (v === 'recurring') ? 'Daftar kontrak tahunan' : 'Lanjut ke lingkup';
                }
                var billSel = document.getElementById('sgd-reg-bill-basis');
                if (billSel) {
                    if (v === 'recurring') {
                        billSel.value = 'Penagihan periodik bulanan';
                    } else if (inpPurp && inpPurp.value === 'internal') {
                        billSel.value = 'Tanpa penagihan (Internal)';
                    } else {
                        billSel.value = 'Sesudah layanan terverifikasi + bukti lengkap';
                    }
                }
                // Match Figma 61:3481 prototype interaction (Option · Berulang -> NAVIGATE_TO 61:3954 Daftar kontrak tahunan)
                if (v === 'recurring') {
                    showWizardStep(2);
                }
            });
        });

        if (openAnnualDirect) {
            document.querySelectorAll('#sgd-reg-seg-pattern .sgd-fig-seg3-opt').forEach(function(b){
                b.classList.toggle('is-active', b.getAttribute('data-val') === 'recurring');
            });
            var billSelInit = document.getElementById('sgd-reg-bill-basis');
            if (billSelInit) billSelInit.value = 'Penagihan periodik bulanan';
            var step2BtnInit = document.getElementById('sgd-reg-to-step-2');
            if (step2BtnInit) step2BtnInit.textContent = 'Daftar kontrak tahunan';
            showWizardStep(2);
        }

        var regNameMirror = document.getElementById('sgd-reg-proj-name');
        if (regNameMirror) {
            regNameMirror.addEventListener('input', function(){
                if (isAnnualMode()) {
                    var h1El = document.getElementById('sgd-reg-step2-h1');
                    if (h1El) h1El.textContent = regNameMirror.value.trim() || 'Daftar kontrak tahunan';
                }
            });
        }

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

                var annual = isAnnualMode();
                var appTitle3 = document.getElementById('sgd-reg-step3-appbar-title');
                var ctx3 = document.getElementById('sgd-reg-step3-ctx');
                var onetimeWrap = document.getElementById('sgd-reg-rev-onetime-wrap');
                var annualWrap = document.getElementById('sgd-reg-rev-annual-wrap');
                var waitDesc = document.getElementById('sgd-reg-rev-wait-desc');

                var revName = document.getElementById('sgd-reg-rev-name');
                var revMeta = document.getElementById('sgd-reg-rev-meta');
                var revSched = document.getElementById('sgd-reg-rev-sched');
                var revScope = document.getElementById('sgd-reg-rev-scope');
                var revPic = document.getElementById('sgd-reg-rev-pic');
                var revWork = document.getElementById('sgd-reg-rev-work');
                var revBound = document.getElementById('sgd-reg-rev-boundary');
                var catInp = document.getElementById('sgd-reg-biz-cat');
                var billSel = document.getElementById('sgd-reg-bill-basis');
                var picSel = document.getElementById('sgd-reg-proj-pic');
                var picTxt = (picSel && picSel.options[picSel.selectedIndex]) ? picSel.options[picSel.selectedIndex].text.trim() : 'Manager';

                var sd = document.getElementById('sgd-reg-start');
                var td = document.getElementById('sgd-reg-target');
                var rangeTxt = formatCompactRange(sd ? sd.value : '', td ? td.value : '');
                var cliTxt = cliInp ? cliInp.value.trim() : '';
                var rawScope = scpInp ? scpInp.value.trim() : '';

                if (revName && nameInp) revName.textContent = nameInp.value.trim();

                if (annual) {
                    if (appTitle3) appTitle3.textContent = 'Persetujuan kontrak';
                    if (ctx3) ctx3.textContent = 'Otorisasi · ' + getAxesSlash();
                    if (revMeta) revMeta.textContent = cliTxt || getAxesDots();
                    if (revSched) revSched.textContent = 'PIC ' + picTxt;
                    if (onetimeWrap) onetimeWrap.style.display = 'none';
                    if (annualWrap) annualWrap.style.display = 'flex';
                    var annPer = document.getElementById('sgd-reg-ann-period');
                    var annScp = document.getElementById('sgd-reg-ann-scope');
                    var annBil = document.getElementById('sgd-reg-ann-bill');
                    if (annPer) annPer.textContent = rangeTxt || ('01 Jan–31 Des ' + new Date().getFullYear());
                    if (annScp) annScp.textContent = rawScope || '—';
                    if (annBil) annBil.textContent = billSel ? billSel.value : 'Penagihan periodik bulanan';
                    if (waitDesc) waitDesc.textContent = 'Draf tidak aktif sebelum pihak berwenang menyetujui. Persetujuan tercatat pada histori.';
                } else {
                    if (appTitle3) appTitle3.textContent = 'Persetujuan proyek';
                    if (ctx3) ctx3.textContent = 'Otorisasi · Reviewer berwenang';
                    if (revMeta) revMeta.textContent = getAxesDots();
                    var line2Arr = [];
                    if (cliTxt) line2Arr.push(cliTxt);
                    if (rangeTxt) line2Arr.push(rangeTxt);
                    if (revSched) revSched.textContent = line2Arr.length ? line2Arr.join(' · ') : 'Jadwal fleksibel';
                    if (onetimeWrap) onetimeWrap.style.display = 'flex';
                    if (annualWrap) annualWrap.style.display = 'none';
                    if (revScope) {
                        revScope.textContent = rawScope.length > 28 ? rawScope.slice(0, 28) + '…' : (rawScope || '—');
                    }
                    if (revBound) {
                        var cleanScp = rawScope ? (rawScope.replace(/\.\s*$/, '') + '. ') : '';
                        revBound.textContent = cleanScp + 'Perbaikan tambahan memerlukan perubahan lingkup.';
                    }
                    if (revPic) revPic.textContent = picTxt;
                    if (revWork) {
                        var catVal = (catInp && catInp.value.trim()) ? catInp.value.trim() : 'Maintenance';
                        revWork.textContent = (inpComp && inpComp.value === 'advanced')
                            ? ('Rencana draf · ' + catVal)
                            : ('JOB-01 · ' + catVal);
                    }
                    if (waitDesc) waitDesc.textContent = 'Draf tidak dapat ditugaskan. Sistem membuat catatan persetujuan dan mengaktifkan lingkup saat disetujui.';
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
