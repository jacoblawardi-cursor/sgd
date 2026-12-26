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
$open_reg_form  = ! empty( $_GET['register_project'] ) || empty( $all_projs );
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

// Shared sub-navigation across the 4 operational suites
?>
<div class="sgd-fig-ops-wrap">
    <div class="sgd-fig-ops-tabs">
        <a href="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-ops-tab <?php echo $page_mode === 'pmo' ? 'is-active' : ''; ?>">Portofolio Proyek</a>
        <a href="<?php echo esc_url( sgd_get_portal_url( 'work-setup' ) ); ?>" class="sgd-fig-ops-tab <?php echo $page_mode === 'work-setup' ? 'is-active' : ''; ?>">Work Setup &amp; Templat</a>
        <a href="<?php echo esc_url( sgd_get_portal_url( 'finance' ) ); ?>" class="sgd-fig-ops-tab <?php echo $page_mode === 'finance' ? 'is-active' : ''; ?>">Finance &amp; Piutang</a>
        <a href="<?php echo esc_url( sgd_get_portal_url( 'management' ) ); ?>" class="sgd-fig-ops-tab <?php echo $page_mode === 'management' ? 'is-active' : ''; ?>">Management</a>
    </div>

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
        // DETAIL PROYEK: PERSETUJUAN / PROYEK SEDERHANA (SIMPLE) / PROYEK LANJUTAN (ADVANCED)
        // =====================================================================
        $vp_ap      = (string) ( $view_proj->approval_status ?? 'approved' );
        $vp_comp    = (string) ( $view_proj->complexity_mode ?? ( ( (string) ( $view_proj->project_mode ?? 'simple' ) ) === 'advanced' ? 'advanced' : 'simple' ) );
        $vp_is_adv  = ( $vp_comp === 'advanced' );
        $vp_purp    = (string) ( $view_proj->business_purpose ?? ( ( (string) ( $view_proj->project_mode ?? '' ) ) === 'internal' ? 'internal' : ( ( (string) ( $view_proj->project_mode ?? '' ) ) === 'continuous_ops' ? 'operasi' : 'klien' ) ) );
        $vp_patt    = (string) ( $view_proj->execution_pattern ?? ( ( (string) ( $view_proj->project_mode ?? '' ) ) === 'annual_contract' ? 'recurring' : ( ( (string) ( $view_proj->project_mode ?? '' ) ) === 'continuous_ops' ? 'continuous' : 'one_time' ) ) );
        $vp_pic     = ! empty( $view_proj->pic_user_id ) ? get_user_by( 'id', (int) $view_proj->pic_user_id ) : ( ! empty( $view_proj->manager_id ) ? get_user_by( 'id', (int) $view_proj->manager_id ) : null );
        $vp_todos   = (array) $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM `$t_todo` WHERE project_id = %d ORDER BY FIELD(status, 'blocked', 'needs_revision', 'open', 'pending_verification', 'closed') ASC, id DESC",
            (int) $view_proj->id
        ) );
        $vp_done_c  = count( array_filter( $vp_todos, fn( $t ) => $t->status === 'closed' ) );
        $vp_blk_c   = count( array_filter( $vp_todos, fn( $t ) => $t->status === 'blocked' ) );
        $vp_is_appr = ( $vp_ap === '' || $vp_ap === 'approved' );
        $vp_ws_url  = add_query_arg( [ 'sgd_page' => 'work-setup', 'project_id' => (int) $view_proj->id ], home_url( '/' ) );
        $vp_td_url  = add_query_arg( [ 'sgd_page' => 'todo-list', 'project_id' => (int) $view_proj->id ], home_url( '/' ) );
?>
        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
            <a href="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">← Kembali ke Portofolio</a>
            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                <span class="sgd-fig-pill <?php echo $vp_is_adv ? 'is-gold' : 'is-green'; ?>">
                    <?php echo $vp_is_adv ? 'Advanced · Proyek Lanjutan' : 'Simple · Proyek Sederhana'; ?>
                </span>
                <span class="sgd-fig-pill is-neutral"><?php echo esc_html( $purpose_labels[ $vp_purp ] ?? 'Klien' ); ?> · <?php echo esc_html( $pattern_labels[ $vp_patt ] ?? 'Satu kali' ); ?></span>
            </div>
        </div>

        <div class="sgd-fig-card" style="display:flex; flex-direction:column; gap:10px;">
            <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:10px; flex-wrap:wrap;">
                <div>
                    <h1 class="sgd-fig-h1" style="font-size:22px;"><?php echo esc_html( $view_proj->name ); ?></h1>
                    <div style="font-size:13px; color:var(--fig-muted); margin-top:2px;">
                        <?php echo esc_html( ! empty( $view_proj->client_property ) ? $view_proj->client_property : $view_proj->address ); ?>
                        <?php if ( ! empty( $view_proj->business_category ) ): ?> &middot; <?php echo esc_html( $view_proj->business_category ); ?><?php endif; ?>
                    </div>
                </div>
                <span class="sgd-fig-pill <?php echo $vp_is_appr ? 'is-green' : ( $vp_ap === 'closed' ? 'is-neutral' : 'is-amber' ); ?>">
                    <?php echo esc_html( $vp_is_appr ? 'Aktif · Lingkup disetujui' : ( $vp_ap === 'closed' ? 'Ditutup' : 'Menunggu persetujuan' ) ); ?>
                </span>
            </div>

            <?php if ( ! empty( $view_proj->scope_summary ) ): ?>
                <div style="font-size:13px; color:var(--fig-ink); padding:10px 12px; border-radius:10px; background:var(--fig-bg); border:1px solid var(--fig-border);">
                    <strong style="display:block; font-size:11px; color:var(--fig-muted); text-transform:uppercase; margin-bottom:2px;">Lingkup &amp; hasil yang disetujui</strong>
                    <?php echo esc_html( $view_proj->scope_summary ); ?>
                </div>
            <?php endif; ?>

            <div class="sgd-fig-form-grid-2" style="font-size:12.5px;">
                <div><span style="color:var(--fig-muted);">PIC / Pemilik proyek:</span> <strong><?php echo esc_html( $vp_pic ? $vp_pic->display_name : 'Belum ditetapkan' ); ?></strong></div>
                <div><span style="color:var(--fig-muted);">Progres tugas:</span> <strong><?php echo (int) $vp_done_c; ?>/<?php echo count( $vp_todos ); ?> selesai</strong><?php echo $vp_blk_c > 0 ? ' · <span style="color:var(--fig-amber-ink);">' . (int) $vp_blk_c . ' terblokir</span>' : ''; ?></div>
                <?php if ( ! empty( $view_proj->start_date ) || ! empty( $view_proj->target_date ) ): ?>
                    <div><span style="color:var(--fig-muted);">Jadwal:</span> <strong><?php echo esc_html( ( $view_proj->start_date ?: '—' ) . ' s/d ' . ( $view_proj->target_date ?: '—' ) ); ?></strong></div>
                <?php endif; ?>
                <?php if ( ! empty( $view_proj->billing_basis ) || ! empty( $view_proj->contract_value ) ): ?>
                    <div><span style="color:var(--fig-muted);">Penagihan:</span> <strong><?php echo esc_html( ( $view_proj->billing_basis ?: 'Standar' ) . ( ! empty( $view_proj->contract_value ) ? ' · ' . $fmt_rp( $view_proj->contract_value ) : '' ) ); ?></strong></div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ( ! $vp_is_appr ): ?>
            <!-- PERSETUJUAN PROYEK GATE (FIGMA 37:240) -->
            <section class="sgd-fig-card" style="border-left:3px solid var(--fig-amber-ink); display:flex; flex-direction:column; gap:10px;">
                <div>
                    <strong style="font-size:15px; color:var(--fig-amber-ink); display:block;">Menunggu Persetujuan Proyek</strong>
                    <p style="margin:4px 0 0; font-size:13px; color:var(--fig-muted);">
                        Penambahan To Do List dan penugasan pekerjaan terkunci hingga Direktur menyetujui pendaftaran proyek ini.
                    </p>
                </div>
                <?php if ( $is_dir_adm && $vp_ap !== 'closed' ): ?>
                    <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" style="display:flex; gap:8px; flex-wrap:wrap; margin:0;">
                        <input type="hidden" name="sgd_action" value="sgd_ops_approve_project">
                        <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                        <input type="hidden" name="return_page" value="pmo">
                        <input type="hidden" name="project_id" value="<?php echo (int) $view_proj->id; ?>">
                        <button type="submit" name="decision" value="approved" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">✅ Setujui &amp; aktifkan proyek</button>
                        <button type="submit" name="decision" value="changes_requested" class="sgd-btn sgd-btn-sm sgd-btn-amber">↩️ Kembalikan ke draf</button>
                    </form>
                <?php endif; ?>
            </section>
        <?php else: ?>
            <!-- PEKERJAAN & TO DO LIST DI DALAM PROYEK (SIMPLE vs ADVANCED) -->
            <section class="sgd-fig-form-card">
                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                    <div>
                        <h2 class="sgd-fig-section-title"><?php echo $vp_is_adv ? 'Paket Pekerjaan &amp; To Do List (Mode Advanced)' : 'Daftar Tugas / To Do List (Mode Simple)'; ?></h2>
                        <p style="margin:2px 0 0; font-size:12px; color:var(--fig-muted);">
                            <?php echo $vp_is_adv ? 'Gunakan impor Excel/CSV batch, templat berurutan, atau tambah tugas dengan prasyarat langsung di proyek ini.' : 'Tambahkan tugas langsung atau gunakan templat checklist untuk proyek sederhana ini.'; ?>
                        </p>
                    </div>
                    <div style="display:flex; gap:6px; flex-wrap:wrap;">
                        <a href="<?php echo esc_url( $vp_ws_url ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">
                            <?php echo $vp_is_adv ? '+ Impor / Templat (Batch)' : '+ Checklist / Templat'; ?>
                        </a>
                        <a href="<?php echo esc_url( $vp_td_url ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">Buka di To Do List ›</a>
                    </div>
                </div>

                <!-- INLINE + TAMBAH TO DO LIST FOR THIS REGISTERED PROJECT -->
                <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'todo-list' ) ); ?>" style="display:flex; flex-direction:column; gap:10px; padding-top:8px; border-top:1px solid var(--fig-border); margin:0;">
                    <input type="hidden" name="sgd_action" value="sgd_todo_save">
                    <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce_ops ); ?>">
                    <input type="hidden" name="return_page" value="pmo">
                    <input type="hidden" name="return_project_id" value="<?php echo (int) $view_proj->id; ?>">
                    <input type="hidden" name="project_id" value="<?php echo (int) $view_proj->id; ?>">
                    <input type="hidden" name="status" value="open">

                    <div class="sgd-fig-form-grid-2">
                        <div>
                            <label class="sgd-form-label" for="sgd-vp-todo-title">+ Tambah Tugas Baru *</label>
                            <input type="text" id="sgd-vp-todo-title" name="title" class="sgd-form-input" placeholder="Contoh: Inspeksi awal &amp; bersihkan unit indoor" required>
                        </div>
                        <div>
                            <label class="sgd-form-label" for="sgd-vp-todo-asgn">Ditugaskan ke</label>
                            <select id="sgd-vp-todo-asgn" name="assigned_to" class="sgd-form-select">
                                <option value="0">Semua Tim</option>
                                <?php foreach ( $all_users as $u ): ?>
                                    <option value="<?php echo (int) $u->ID; ?>"><?php echo esc_html( $u->display_name ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="sgd-form-label" for="sgd-vp-todo-dl">Tenggat (Opsional)</label>
                            <input type="date" id="sgd-vp-todo-dl" name="deadline" class="sgd-form-input">
                        </div>
                        <div>
                            <label class="sgd-form-label" for="sgd-vp-todo-rwd">Imbalan (Gems)</label>
                            <input type="number" id="sgd-vp-todo-rwd" name="reward" class="sgd-form-input" value="200" min="0" step="50">
                        </div>
                    </div>

                    <?php if ( ! empty( $vp_todos ) ): ?>
                        <div>
                            <label class="sgd-form-label" for="sgd-vp-todo-prereq">Prasyarat tugas (Opsional — harus selesai lebih dulu)</label>
                            <select id="sgd-vp-todo-prereq" name="prerequisite_todo_id" class="sgd-form-select">
                                <option value="0">Tanpa prasyarat</option>
                                <?php foreach ( $vp_todos as $pt ): ?>
                                    <option value="<?php echo (int) $pt->id; ?>">#<?php echo (int) $pt->id . ' · ' . esc_html( $pt->title ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div style="display:flex; justify-content:flex-end;">
                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">+ Tambah ke To Do List Proyek</button>
                    </div>
                </form>

                <!-- PROJECT TASKS LIST -->
                <div class="sgd-fig-list-card" style="margin-top:4px;">
                    <?php if ( empty( $vp_todos ) ): ?>
                        <div class="sgd-fig-list-row">
                            <div class="sgd-fig-row-sub">Belum ada tugas di proyek ini. Gunakan form di atas atau klik "+ Checklist / Templat".</div>
                        </div>
                    <?php else: ?>
                        <?php foreach ( $vp_todos as $vt ):
                            $vt_u  = ! empty( $vt->assigned_to ) ? get_user_by( 'id', (int) $vt->assigned_to ) : null;
                            $vt_st = (string) ( $vt->status ?? 'open' );
                            $vt_badge_cls = $vt_st === 'closed' ? 'is-green' : ( in_array( $vt_st, [ 'blocked', 'pending_verification', 'needs_revision' ], true ) ? 'is-amber' : 'is-neutral' );
                            $vt_badge_lbl = $vt_st === 'closed' ? 'Terverifikasi' : ( $vt_st === 'blocked' ? 'Terblokir' : ( $vt_st === 'pending_verification' ? 'Verifikasi' : ( $vt_st === 'needs_revision' ? 'Perlu revisi' : 'Aktif' ) ) );
                        ?>
                            <div class="sgd-fig-list-row" style="flex-wrap:wrap;">
                                <div style="min-width:0; flex:1;">
                                    <div class="sgd-fig-row-title"><?php echo esc_html( $vt->title ); ?></div>
                                    <div class="sgd-fig-row-sub">
                                        <?php echo esc_html( $vt_u ? $vt_u->display_name : 'Semua Tim' ); ?>
                                        <?php if ( ! empty( $vt->deadline ) && $vt->deadline !== '0000-00-00' ): ?> &middot; Tenggat <?php echo esc_html( date_i18n( 'd M Y', strtotime( $vt->deadline ) ) ); ?><?php endif; ?>
                                        <?php if ( ! empty( $vt->prerequisite_todo_id ) ): ?> &middot; 🔗 Prasyarat #<?php echo (int) $vt->prerequisite_todo_id; ?><?php endif; ?>
                                    </div>
                                </div>
                                <span class="sgd-fig-pill <?php echo esc_attr( $vt_badge_cls ); ?>"><?php echo esc_html( $vt_badge_lbl ); ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <!-- KENDALI PROYEK & UBAH MODE (SIMPLE <-> ADVANCED — FIGMA 37:247 & 37:331) -->
            <section class="sgd-fig-card" style="display:flex; flex-direction:column; gap:10px;">
                <h2 class="sgd-fig-section-title">Kendali proyek &amp; mode pengelolaan</h2>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" style="margin:0;">
                        <input type="hidden" name="sgd_action" value="sgd_ops_upgrade_project_mode">
                        <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                        <input type="hidden" name="return_page" value="pmo">
                        <input type="hidden" name="project_id" value="<?php echo (int) $view_proj->id; ?>">
                        <input type="hidden" name="complexity_mode" value="<?php echo $vp_is_adv ? 'simple' : 'advanced'; ?>">
                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">
                            <?php echo $vp_is_adv ? '↩️ Kembali ke Mode Simple' : '⚡ Tingkatkan ke Mode Lanjutan (Advanced)'; ?>
                        </button>
                    </form>
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'management' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">Perubahan lingkup / Penutupan ›</a>
                    <?php if ( $vp_is_adv || $vp_purp === 'klien' ): ?>
                        <a href="<?php echo esc_url( sgd_get_portal_url( 'finance' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">Penagihan &amp; Finance ›</a>
                    <?php endif; ?>
                </div>
                <div style="font-size:12px; color:var(--fig-muted);">
                    <?php echo $vp_is_adv
                        ? 'Mode Advanced aktif: mendukung batch impor Excel/CSV, paket pekerjaan bertahap, prasyarat dependensi, dan paket penagihan.'
                        : 'Mode Simple aktif: fokus pada daftar tugas langsung & checklist cepat. Dapat ditingkatkan ke Advanced kapan saja tanpa mengulang persetujuan lingkup.'; ?>
                </div>
            </section>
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
    <div class="sgd-fig-page-head" style="margin-bottom:0;">
        <div>
            <h1 class="sgd-fig-h1">Portofolio</h1>
            <p class="sgd-fig-sub">Daftar seluruh proyek &amp; operasi. Buat proyek (Simple / Advanced) lalu buka proyek untuk menambah To Do List.</p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <button type="button"
                    class="sgd-btn sgd-btn-sm sgd-fig-btn-primary"
                    onclick="(function(){var el=document.getElementById('sgd-register-project');if(el)el.style.display=(el.style.display==='none'?'':'none');})();">
                + Buat proyek / operasi
            </button>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'project-manager' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">Peta Proyek</a>
        </div>
    </div>

    <!-- FIGMA PROJECTS v2: 3-STEP DAFTAR PROYEK / OPERASI (37:226 -> 37:233 -> 37:240) -->
    <section id="sgd-register-project" class="sgd-fig-form-card" style="<?php echo $open_reg_form ? '' : 'display:none;'; ?>">
        <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px; flex-wrap:wrap;">
            <div>
                <span class="sgd-fig-pill is-green" style="margin-bottom:6px;">Wajib sebelum membuat To Do List</span>
                <h2 class="sgd-fig-section-title" style="font-size:17px;">Daftar Proyek / Operasi Baru</h2>
                <p style="margin:2px 0 0; font-size:12.5px; color:var(--fig-muted);">Pilih Tujuan Bisnis, Kompleksitas (Simple atau Advanced), Pola Pelaksanaan, lalu isi Lingkup &amp; PIC.</p>
            </div>
            <button type="button" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary" onclick="document.getElementById('sgd-register-project').style.display='none';">Tutup</button>
        </div>

        <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" style="display:flex; flex-direction:column; gap:14px; margin:0;">
            <input type="hidden" name="sgd_action" value="sgd_ops_register_project">
            <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
            <input type="hidden" name="return_page" value="pmo">

            <!-- LANGKAH 1A: TUJUAN BISNIS (FIGMA 37:394) -->
            <div>
                <div style="font-size:11.5px; font-weight:700; letter-spacing:0.4px; color:var(--fig-forest); text-transform:uppercase; margin-bottom:6px;">1. Tujuan bisnis &amp; kompleksitas pengelolaan</div>
                <div style="display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:8px; margin-bottom:10px;">
                    <label class="sgd-fig-card" style="padding:9px 10px; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:6px; margin:0; font-size:13px; font-weight:600;">
                        <input type="radio" name="business_purpose" value="klien" checked style="accent-color:var(--fig-forest);"> Klien
                    </label>
                    <label class="sgd-fig-card" style="padding:9px 10px; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:6px; margin:0; font-size:13px; font-weight:600;">
                        <input type="radio" name="business_purpose" value="internal" style="accent-color:var(--fig-forest);"> Internal
                    </label>
                    <label class="sgd-fig-card" style="padding:9px 10px; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:6px; margin:0; font-size:13px; font-weight:600;">
                        <input type="radio" name="business_purpose" value="operasi" style="accent-color:var(--fig-forest);"> Operasi
                    </label>
                </div>

                <!-- LANGKAH 1B: SIMPLE vs ADVANCED (FIGMA 37:403) -->
                <div class="sgd-fig-form-grid-2" style="margin-bottom:10px;">
                    <label class="sgd-fig-card" style="padding:12px 14px; cursor:pointer; display:flex; align-items:flex-start; gap:9px; margin:0; border-color:var(--fig-forest);">
                        <input type="radio" name="complexity_mode" value="simple" checked style="margin-top:3px; accent-color:var(--fig-forest);">
                        <span>
                            <strong style="display:block; font-size:14px; color:var(--fig-ink);">Simple · Proyek Sederhana</strong>
                            <span style="display:block; font-size:12px; color:var(--fig-muted); line-height:1.4; margin-top:2px;">Pekerjaan ringkas dengan daftar tugas (To Do List), checklist pekerjaan, dan aturan prasyarat. Bisa ditingkatkan ke Advanced kapan saja.</span>
                        </span>
                    </label>
                    <label class="sgd-fig-card" style="padding:12px 14px; cursor:pointer; display:flex; align-items:flex-start; gap:9px; margin:0;">
                        <input type="radio" name="complexity_mode" value="advanced" style="margin-top:3px; accent-color:var(--fig-forest);">
                        <span>
                            <strong style="display:block; font-size:14px; color:var(--fig-ink);">Advanced · Proyek Lanjutan</strong>
                            <span style="display:block; font-size:12px; color:var(--fig-muted); line-height:1.4; margin-top:2px;">Paket pekerjaan bertahap, impor Excel/CSV batch, templat rencana kerja, kontrol dependensi PMO, dan penagihan bertahap.</span>
                        </span>
                    </label>
                </div>

                <!-- LANGKAH 1C: POLA PELAKSANAAN & KATEGORI BISNIS (FIGMA 37:410) -->
                <div style="display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:8px; margin-bottom:10px;">
                    <label class="sgd-fig-card" style="padding:8px 10px; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:6px; margin:0; font-size:12.5px; font-weight:600;">
                        <input type="radio" name="execution_pattern" value="one_time" checked style="accent-color:var(--fig-forest);"> Satu kali
                    </label>
                    <label class="sgd-fig-card" style="padding:8px 10px; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:6px; margin:0; font-size:12.5px; font-weight:600;">
                        <input type="radio" name="execution_pattern" value="recurring" style="accent-color:var(--fig-forest);"> Berulang
                    </label>
                    <label class="sgd-fig-card" style="padding:8px 10px; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:6px; margin:0; font-size:12.5px; font-weight:600;">
                        <input type="radio" name="execution_pattern" value="continuous" style="accent-color:var(--fig-forest);"> Kontinu
                    </label>
                </div>
                <div>
                    <label class="sgd-form-label" for="sgd-reg-biz-cat">Kategori bisnis (untuk pelaporan)</label>
                    <input type="text" id="sgd-reg-biz-cat" name="business_category" class="sgd-form-input" placeholder="Contoh: Servis &amp; Pemeliharaan AC, Renovasi Konstruksi, Kontrak MEP">
                </div>
            </div>

            <!-- LANGKAH 2: LINGKUP & PENANGGUNG JAWAB (FIGMA 37:233) -->
            <div style="display:flex; flex-direction:column; gap:10px;">
                <div style="font-size:11.5px; font-weight:700; letter-spacing:0.4px; color:var(--fig-forest); text-transform:uppercase;">2. Lingkup &amp; Penanggung Jawab</div>
                <div class="sgd-fig-form-grid-2">
                    <div>
                        <label class="sgd-form-label" for="sgd-reg-proj-name">Nama proyek *</label>
                        <input type="text" id="sgd-reg-proj-name" name="project_name" class="sgd-form-input" placeholder="Contoh: Servis AC Apartemen / Renovasi Hunian" required>
                    </div>
                    <div>
                        <label class="sgd-form-label" for="sgd-reg-proj-client">Klien / properti &amp; alamat *</label>
                        <input type="text" id="sgd-reg-proj-client" name="project_address" class="sgd-form-input" placeholder="Contoh: RSU Bella · Jl. Sudirman, Jakarta Selatan" required>
                    </div>
                    <div>
                        <label class="sgd-form-label" for="sgd-reg-proj-pic">Pemilik proyek / PIC *</label>
                        <select id="sgd-reg-proj-pic" name="pic_user_id" class="sgd-form-select">
                            <?php foreach ( $all_users as $u ): ?>
                                <option value="<?php echo (int) $u->ID; ?>" <?php selected( (int) $u->ID, $user_id ); ?>><?php echo esc_html( $u->display_name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="sgd-form-label" for="sgd-reg-proj-mgr">Manager / Koordinator Lapangan</label>
                        <select id="sgd-reg-proj-mgr" name="manager_id" class="sgd-form-select">
                            <?php foreach ( $all_users as $u ): ?>
                                <option value="<?php echo (int) $u->ID; ?>" <?php selected( (int) $u->ID, $user_id ); ?>><?php echo esc_html( $u->display_name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="sgd-form-label" for="sgd-reg-start">Tanggal mulai</label>
                        <input type="date" id="sgd-reg-start" name="start_date" class="sgd-form-input">
                    </div>
                    <div>
                        <label class="sgd-form-label" for="sgd-reg-target">Target selesai</label>
                        <input type="date" id="sgd-reg-target" name="target_date" class="sgd-form-input">
                    </div>
                    <div>
                        <label class="sgd-form-label" for="sgd-reg-bill-basis">Dasar penagihan</label>
                        <select id="sgd-reg-bill-basis" name="billing_basis" class="sgd-form-select">
                            <option value="Selesai pekerjaan">Selesai pekerjaan (100%)</option>
                            <option value="Termin / progres">Termin / progres bertahap</option>
                            <option value="Bulanan / kontrak">Bulanan / kontrak tahunan</option>
                            <option value="Tanpa penagihan (Internal)">Tanpa penagihan (Internal)</option>
                        </select>
                    </div>
                    <div>
                        <label class="sgd-form-label" for="sgd-reg-proj-val">Nilai Kontrak (Rp, opsional)</label>
                        <input type="number" id="sgd-reg-proj-val" name="contract_value" class="sgd-form-input" value="0" min="0" step="100000">
                    </div>
                </div>
                <div>
                    <label class="sgd-form-label" for="sgd-reg-proj-scope">Lingkup &amp; hasil yang disetujui *</label>
                    <textarea id="sgd-reg-proj-scope" name="scope_summary" rows="2" class="sgd-form-textarea" placeholder="Jelaskan ruang lingkup dan target hasil pekerjaan yang disetujui..." required></textarea>
                </div>
            </div>

            <!-- LANGKAH 3: PERSETUJUAN PROYEK (FIGMA 37:240) -->
            <div style="padding:12px 14px; border-radius:12px; background:<?php echo $is_dir_adm ? 'var(--fig-green-soft)' : 'var(--fig-amber-soft)'; ?>; border:1px solid var(--fig-border); display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;">
                <div style="font-size:12.5px; color:var(--fig-ink);">
                    <strong style="display:block; color:<?php echo $is_dir_adm ? 'var(--fig-forest)' : 'var(--fig-amber-ink)'; ?>;">3. Persetujuan Proyek</strong>
                    <?php if ( $is_dir_adm ): ?>
                        Sebagai Direktur/Admin, proyek langsung berstatus <strong>Aktif &amp; Disetujui</strong> dan siap ditambahkan To Do List.
                    <?php else: ?>
                        Sebagai Manager, proyek dikirim untuk <strong>Persetujuan Direktur</strong> sebelum To Do List dapat ditambahkan.
                    <?php endif; ?>
                </div>
                <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">
                    <?php echo $is_dir_adm ? '✅ Setujui &amp; Buat Proyek' : '📨 Ajukan Persetujuan'; ?>
                </button>
            </div>
        </form>
    </section>

    <!-- PORTFOLIO STATISTICS (FIGMA 37:347 — AKTIF / MENUNGGU / KENDALA) -->
    <div class="sgd-fig-kpi-grid">
        <div class="sgd-fig-kpi-card">
            <div class="sgd-fig-kpi-top"><span class="sgd-fig-kpi-num"><?php echo count( $approved_projs ); ?></span></div>
            <div class="sgd-fig-kpi-lbl">Aktif</div>
        </div>
        <div class="sgd-fig-kpi-card">
            <div class="sgd-fig-kpi-top"><span class="sgd-fig-kpi-num"><?php echo count( $pending_projs ); ?></span></div>
            <div class="sgd-fig-kpi-lbl is-amber">Menunggu</div>
        </div>
        <div class="sgd-fig-kpi-card">
            <div class="sgd-fig-kpi-top"><span class="sgd-fig-kpi-num"><?php echo (int) $cnt_blocked_projs; ?></span></div>
            <div class="sgd-fig-kpi-lbl">Kendala</div>
        </div>
    </div>

    <!-- PORTFOLIO SEARCH & CATEGORY FILTER (FIGMA 41:570 — SEMUA / KLIEN / INTERNAL / OPERASI) -->
    <section>
        <div class="sgd-todo-toolbar" style="margin-bottom:10px;">
            <div class="sgd-fig-search-box">
                <span class="sgd-fig-search-ico"><?php echo $ico ? $ico( 'search', 18 ) : ''; ?></span>
                <input type="text" id="sgd-port-search" class="sgd-fig-search-input" placeholder="Cari proyek, klien, atau lokasi..." autocomplete="off">
            </div>
            <div class="sgd-todo-filter-pills" id="sgd-port-filters">
                <button type="button" class="sgd-todo-pill is-active" data-pfilter="all">Semua <span><?php echo count( $all_projs ); ?></span></button>
                <button type="button" class="sgd-todo-pill" data-pfilter="klien">Klien</button>
                <button type="button" class="sgd-todo-pill" data-pfilter="internal">Internal</button>
                <button type="button" class="sgd-todo-pill" data-pfilter="operasi">Operasi</button>
            </div>
        </div>

        <!-- PORTFOLIO PROJECT LIST (CLICK ANY PROJECT TO OPEN SIMPLE/ADVANCED WORKSPACE) -->
        <div style="display:flex; flex-direction:column; gap:10px;" id="sgd-port-list">
            <?php if ( empty( $all_projs ) ): ?>
                <div class="sgd-fig-card" style="text-align:center; padding:24px 16px;">
                    <strong style="display:block; font-size:15px; color:var(--fig-ink);">Belum ada proyek di Portofolio</strong>
                    <p style="margin:4px 0 0; font-size:13px; color:var(--fig-muted);">Buat proyek pertama (Simple atau Advanced) sebelum menambahkan To Do List.</p>
                </div>
            <?php else: ?>
                <?php foreach ( $all_projs as $pr ):
                    $pid_r   = (int) $pr->id;
                    $pm_key  = (string) ( $pr->project_mode ?? 'simple' );
                    $p_comp  = (string) ( $pr->complexity_mode ?? ( $pm_key === 'advanced' ? 'advanced' : 'simple' ) );
                    $p_purp  = (string) ( $pr->business_purpose ?? ( $pm_key === 'internal' ? 'internal' : ( $pm_key === 'continuous_ops' ? 'operasi' : 'klien' ) ) );
                    $ap_st   = (string) ( $pr->approval_status ?? 'approved' );
                    $st_row  = $proj_stats[ $pid_r ] ?? [ 'tot' => 0, 'done' => 0, 'blocked' => 0 ];
                    $open_p_url = add_query_arg( [ 'sgd_page' => 'pmo', 'project_id' => $pid_r ], home_url( '/' ) );
                    $p_search = strtolower( $pr->name . ' ' . ( $pr->address ?? '' ) . ' ' . ( $pr->client_property ?? '' ) . ' ' . $p_comp . ' ' . $p_purp );
                ?>
                    <a href="<?php echo esc_url( $open_p_url ); ?>"
                       class="sgd-fig-nav-card sgd-port-card"
                       data-purpose="<?php echo esc_attr( $p_purp ); ?>"
                       data-search="<?php echo esc_attr( $p_search ); ?>"
                       style="flex-direction:column; align-items:stretch; gap:8px;">
                        <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px;">
                            <div style="min-width:0; flex:1;">
                                <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-bottom:4px;">
                                    <span class="sgd-fig-pill <?php echo $p_comp === 'advanced' ? 'is-gold' : 'is-green'; ?>">
                                        <?php echo $p_comp === 'advanced' ? 'Advanced' : 'Simple'; ?>
                                    </span>
                                    <span class="sgd-fig-pill is-neutral"><?php echo esc_html( $purpose_labels[ $p_purp ] ?? 'Klien' ); ?></span>
                                    <?php if ( $ap_st === 'pending_approval' || $ap_st === 'changes_requested' ): ?>
                                        <span class="sgd-fig-pill is-amber">Menunggu persetujuan</span>
                                    <?php elseif ( $ap_st === 'closed' ): ?>
                                        <span class="sgd-fig-pill is-neutral">Ditutup</span>
                                    <?php endif; ?>
                                </div>
                                <div style="font-size:15.5px; font-weight:700; color:var(--fig-ink);"><?php echo esc_html( $pr->name ); ?></div>
                                <div style="font-size:12.5px; color:var(--fig-muted); margin-top:2px;">
                                    <?php echo esc_html( ! empty( $pr->client_property ) ? $pr->client_property : ( $pr->address ?: 'Lokasi belum diisi' ) ); ?>
                                </div>
                            </div>
                            <span style="color:var(--fig-forest); flex-shrink:0;"><?php echo $ico ? $ico( 'chevron', 18 ) : '›'; ?></span>
                        </div>
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; font-size:12px; color:var(--fig-muted); padding-top:6px; border-top:1px solid var(--fig-border);">
                            <span><?php echo (int) $st_row['done']; ?>/<?php echo (int) $st_row['tot']; ?> tugas selesai<?php echo $st_row['blocked'] > 0 ? ' · <strong style="color:var(--fig-amber-ink);">' . (int) $st_row['blocked'] . ' terblokir</strong>' : ''; ?></span>
                            <strong style="color:var(--fig-forest);"><?php echo ( $ap_st === 'pending_approval' ) ? 'Tinjau persetujuan ›' : 'Buka &amp; kelola tugas ›'; ?></strong>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

    <script>
    (function(){
        var activePurp = 'all';
        var pBtns = document.querySelectorAll('#sgd-port-filters .sgd-todo-pill');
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
    })();
    </script>

    <!-- KENDALI DEPENDENSI (BLOCKED & PREREQUISITE TASKS) -->
    <section>
        <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">Kendali Dependensi</h2>
        <div class="sgd-fig-list-card">
            <?php if ( empty( $blocked_deps ) ): ?>
                <div class="sgd-fig-list-row">
                    <div>
                        <div class="sgd-fig-row-title">Tidak ada dependensi terblokir</div>
                        <div class="sgd-fig-row-sub">Tugas terblokir atau yang memiliki prasyarat tugas akan dipantau di sini.</div>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ( $blocked_deps as $bd ): ?>
                    <div class="sgd-fig-list-row">
                        <div style="min-width:0;">
                            <div class="sgd-fig-row-title"><?php echo esc_html( $bd->title ); ?></div>
                            <div class="sgd-fig-row-sub">
                                <?php echo esc_html( $bd->project_name ?: 'Umum' ); ?>
                                <?php if ( ! empty( $bd->help_notes ) ): ?> &middot; <?php echo esc_html( $bd->help_notes ); ?><?php endif; ?>
                            </div>
                        </div>
                        <span class="sgd-fig-pill <?php echo $bd->status === 'blocked' ? 'is-amber' : 'is-neutral'; ?>">
                            <?php echo $bd->status === 'blocked' ? 'Terblokir' : 'Prasyarat'; ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- PAKET PENAGIHAN (PMO -> FINANCE) -->
    <section>
        <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">Paket Penagihan</h2>
        <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-form-card" style="margin-bottom:10px;">
            <input type="hidden" name="sgd_action" value="sgd_ops_create_billing_package">
            <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
            <input type="hidden" name="return_page" value="pmo">
            <strong style="font-size:14px; color:var(--fig-ink);">+ Buat Paket Penagihan Baru</strong>
            <div class="sgd-fig-form-grid-2">
                <div>
                    <label class="sgd-form-label">Proyek</label>
                    <select name="project_id" class="sgd-form-select">
                        <option value="0">Umum / Tanpa Proyek</option>
                        <?php foreach ( $all_projs as $pr ): ?>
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
                <input type="text" name="package_title" class="sgd-form-input" placeholder="Contoh: Termin 1 — Pemeliharaan AC Desember 2026" required>
            </div>
            <div>
                <label class="sgd-form-label">Catatan Kelengkapan Bukti</label>
                <input type="text" name="package_notes" class="sgd-form-input" placeholder="Berita acara & foto bukti pekerjaan terverifikasi">
            </div>
            <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px;">
                <label style="display:inline-flex; align-items:center; gap:6px; font-size:12.5px;">
                    <input type="checkbox" name="submit_to_finance" value="1" checked style="accent-color:var(--fig-forest);">
                    <span>Langsung kirim ke Finance</span>
                </label>
                <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Buat paket penagihan</button>
            </div>
        </form>

        <div class="sgd-fig-list-card">
            <?php if ( empty( $packages ) ): ?>
                <div class="sgd-fig-list-row"><div class="sgd-fig-row-sub">Belum ada paket penagihan.</div></div>
            <?php else: ?>
                <?php foreach ( $packages as $pk ): ?>
                    <div class="sgd-fig-list-row" style="flex-wrap:wrap;">
                        <div style="min-width:0; flex:1;">
                            <div class="sgd-fig-row-title"><?php echo esc_html( $pk->package_code . ' · ' . $pk->title ); ?></div>
                            <div class="sgd-fig-row-sub"><?php echo esc_html( $pk->project_name ?: 'Umum' ); ?> &middot; <strong><?php echo esc_html( $fmt_rp( $pk->amount ) ); ?></strong></div>
                        </div>
                        <div style="display:flex; align-items:center; gap:7px;">
                            <span class="sgd-fig-pill <?php echo $pk->status === 'paid' ? 'is-green' : ( in_array( $pk->status, [ 'submitted', 'revision_needed' ], true ) ? 'is-amber' : 'is-neutral' ); ?>">
                                <?php echo esc_html( strtoupper( str_replace( '_', ' ', $pk->status ) ) ); ?>
                            </span>
                            <?php if ( in_array( $pk->status, [ 'draft', 'revision_needed' ], true ) ): ?>
                                <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" style="margin:0;">
                                    <input type="hidden" name="sgd_action" value="sgd_ops_submit_billing_package">
                                    <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                                    <input type="hidden" name="return_page" value="pmo">
                                    <input type="hidden" name="package_id" value="<?php echo (int) $pk->id; ?>">
                                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Kirim ke Finance</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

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
