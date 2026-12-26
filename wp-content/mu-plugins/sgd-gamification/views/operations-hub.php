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
$ops_nonce  = wp_create_nonce( 'sgd_ops_action' );
$ico        = function_exists( 'sgd_figma_icon' ) ? 'sgd_figma_icon' : null;
$all_users  = get_users( [ 'orderby' => 'display_name', 'order' => 'ASC' ] );
$all_projs  = function_exists( 'sgd_get_projects' ) ? sgd_get_projects( false ) : [];
$approved_projs = function_exists( 'sgd_get_approved_projects' ) ? sgd_get_approved_projects() : $all_projs;
$pending_projs  = array_values( array_filter( $all_projs, fn( $p ) => in_array( (string) ( $p->approval_status ?? 'approved' ), [ 'pending_approval', 'changes_requested' ], true ) ) );
$is_dir_adm     = current_user_can( 'administrator' ) || ( function_exists( 'sgd_get_user_role_tier' ) && sgd_get_user_role_tier( $user_id ) === 'direktur' );
$open_reg_form  = ! empty( $_GET['register_project'] ) || empty( $all_projs );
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
        <a href="<?php echo esc_url( sgd_get_portal_url( 'work-setup' ) ); ?>" class="sgd-fig-ops-tab <?php echo $page_mode === 'work-setup' ? 'is-active' : ''; ?>">Work Setup &amp; Templat</a>
        <a href="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-ops-tab <?php echo $page_mode === 'pmo' ? 'is-active' : ''; ?>">PMO &amp; Projects v2</a>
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
                                    <option value="<?php echo (int) $pr->id; ?>"><?php echo esc_html( $pr->name ); ?></option>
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
                            <option value="<?php echo (int) $pr->id; ?>"><?php echo esc_html( $pr->name ); ?></option>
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
    // 05 — PMO: HARI INI, PROJECTS v2, KENDALI DEPENDENSI & PAKET PENAGIHAN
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
?>
    <div class="sgd-fig-page-head" style="margin-bottom:0;">
        <div>
            <h1 class="sgd-fig-h1">PMO &amp; Portofolio</h1>
            <p class="sgd-fig-sub">Pendaftaran proyek (Projects v2), persetujuan, dependensi lapangan, dan paket penagihan</p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <button type="button"
                    class="sgd-btn sgd-btn-sm sgd-fig-btn-primary"
                    onclick="(function(){var el=document.getElementById('sgd-register-project');if(el)el.style.display=(el.style.display==='none'?'':'none');})();">
                + Daftar Proyek / Operasi
            </button>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'project-manager' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">Peta Proyek</a>
        </div>
    </div>

    <!-- FIGMA PROJECTS v2: 3-STEP PROJECT REGISTRATION (61:3481 -> 61:3525 -> 61:3560) -->
    <section id="sgd-register-project" class="sgd-fig-form-card" style="<?php echo $open_reg_form ? '' : 'display:none;'; ?>">
        <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px; flex-wrap:wrap;">
            <div>
                <span class="sgd-fig-pill is-green" style="margin-bottom:6px;">Wajib sebelum membuat tugas</span>
                <h2 class="sgd-fig-section-title" style="font-size:17px;">Daftar Proyek / Operasi Baru</h2>
                <p style="margin:2px 0 0; font-size:12.5px; color:var(--fig-muted);">Lengkapi 3 langkah: Pilih mode, Lingkup &amp; Penanggung Jawab, lalu Persetujuan Proyek.</p>
            </div>
            <button type="button" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary" onclick="document.getElementById('sgd-register-project').style.display='none';">Tutup</button>
        </div>

        <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" style="display:flex; flex-direction:column; gap:14px; margin:0;">
            <input type="hidden" name="sgd_action" value="sgd_ops_register_project">
            <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
            <input type="hidden" name="return_page" value="pmo">

            <!-- LANGKAH 1: PILIH MODE PROYEK / OPERASI (FIGMA 61:3481) -->
            <div>
                <div style="font-size:11.5px; font-weight:700; letter-spacing:0.4px; color:var(--fig-forest); text-transform:uppercase; margin-bottom:6px;">1. Pilih Mode Proyek / Operasi</div>
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(175px, 1fr)); gap:8px;">
                    <?php
                    $mode_idx = 0;
                    foreach ( $proj_modes as $mk => $mv ):
                        $mode_idx++;
                    ?>
                        <label class="sgd-fig-card" style="padding:10px 12px; cursor:pointer; display:flex; align-items:flex-start; gap:8px; margin:0;">
                            <input type="radio" name="project_mode" value="<?php echo esc_attr( $mk ); ?>" <?php checked( $mode_idx === 1 ); ?> style="margin-top:3px; accent-color:var(--fig-forest);">
                            <span style="min-width:0;">
                                <strong style="display:block; font-size:13px; color:var(--fig-ink);"><?php echo esc_html( $mv['label'] ); ?></strong>
                                <span style="display:block; font-size:11.5px; color:var(--fig-muted); line-height:1.35;"><?php echo esc_html( $mv['desc'] ); ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- LANGKAH 2: LINGKUP & PENANGGUNG JAWAB (FIGMA 61:3525) -->
            <div style="display:flex; flex-direction:column; gap:10px;">
                <div style="font-size:11.5px; font-weight:700; letter-spacing:0.4px; color:var(--fig-forest); text-transform:uppercase;">2. Lingkup &amp; Penanggung Jawab</div>
                <div class="sgd-fig-form-grid-2">
                    <div>
                        <label class="sgd-form-label" for="sgd-reg-proj-name">Nama Proyek / Operasi *</label>
                        <input type="text" id="sgd-reg-proj-name" name="project_name" class="sgd-form-input" placeholder="Contoh: Renovasi MEP Gedung Menara B" required>
                    </div>
                    <div>
                        <label class="sgd-form-label" for="sgd-reg-proj-addr">Alamat / Lokasi *</label>
                        <input type="text" id="sgd-reg-proj-addr" name="project_address" class="sgd-form-input" placeholder="Contoh: Jl. Sudirman Kav. 21, Jakarta Selatan" required>
                    </div>
                    <div>
                        <label class="sgd-form-label" for="sgd-reg-proj-pic">Penanggung Jawab (PIC)</label>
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
                </div>
                <div class="sgd-fig-form-grid-2">
                    <div>
                        <label class="sgd-form-label" for="sgd-reg-proj-val">Nilai Kontrak (Rp, opsional)</label>
                        <input type="number" id="sgd-reg-proj-val" name="contract_value" class="sgd-form-input" value="0" min="0" step="100000">
                    </div>
                    <div>
                        <label class="sgd-form-label" for="sgd-reg-proj-scope">Ringkasan Ruang Lingkup *</label>
                        <input type="text" id="sgd-reg-proj-scope" name="scope_summary" class="sgd-form-input" placeholder="Contoh: Pemeliharaan HVAC, panel listrik, dan uji fungsi berkala" required>
                    </div>
                </div>
            </div>

            <!-- LANGKAH 3: PERSETUJUAN PROYEK (FIGMA 61:3560) -->
            <div style="padding:12px 14px; border-radius:12px; background:<?php echo $is_dir_adm ? 'var(--fig-green-soft)' : 'var(--fig-amber-soft)'; ?>; border:1px solid var(--fig-border); display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;">
                <div style="font-size:12.5px; color:var(--fig-ink);">
                    <strong style="display:block; color:<?php echo $is_dir_adm ? 'var(--fig-forest)' : 'var(--fig-amber-ink)'; ?>;">3. Persetujuan Proyek</strong>
                    <?php if ( $is_dir_adm ): ?>
                        Sebagai Direktur/Admin, proyek yang didaftarkan langsung berstatus <strong>Disetujui</strong> dan siap menerima tugas.
                    <?php else: ?>
                        Sebagai Manager, proyek akan dikirim ke antrean <strong>Persetujuan Direktur</strong> sebelum tugas dapat dibuat.
                    <?php endif; ?>
                </div>
                <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">
                    <?php echo $is_dir_adm ? '✅ Setujui & Daftarkan Proyek' : '📨 Ajukan Pendaftaran Proyek'; ?>
                </button>
            </div>
        </form>
    </section>

    <div class="sgd-fig-kpi-grid">
        <div class="sgd-fig-kpi-card">
            <div class="sgd-fig-kpi-top"><span class="sgd-fig-kpi-num"><?php echo count( $approved_projs ); ?></span></div>
            <div class="sgd-fig-kpi-lbl">Proyek disetujui</div>
        </div>
        <div class="sgd-fig-kpi-card">
            <div class="sgd-fig-kpi-top"><span class="sgd-fig-kpi-num"><?php echo count( $pending_projs ); ?></span></div>
            <div class="sgd-fig-kpi-lbl is-amber">Menunggu persetujuan</div>
        </div>
        <div class="sgd-fig-kpi-card">
            <div class="sgd-fig-kpi-top"><span class="sgd-fig-kpi-num"><?php echo count( $blocked_deps ); ?></span></div>
            <div class="sgd-fig-kpi-lbl">Dependensi &amp; blokir</div>
        </div>
    </div>

    <?php if ( ! empty( $pending_projs ) ): ?>
        <!-- PERSETUJUAN PROYEK QUEUE (FIGMA 61:3560 / 61:3855 / 61:3990 / 61:4133 / 61:4237) -->
        <section>
            <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">Persetujuan Proyek (<?php echo count( $pending_projs ); ?>)</h2>
            <div style="display:flex; flex-direction:column; gap:10px;">
                <?php foreach ( $pending_projs as $pp ):
                    $pp_mode = $proj_modes[ (string) ( $pp->project_mode ?? 'simple' ) ]['label'] ?? 'Proyek sederhana';
                    $pp_creator = ! empty( $pp->created_by ) ? get_user_by( 'id', (int) $pp->created_by ) : null;
                ?>
                    <div class="sgd-fig-card" style="display:flex; flex-direction:column; gap:8px; border-left:3px solid var(--fig-amber-ink);">
                        <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                            <div>
                                <span class="sgd-fig-pill is-amber" style="margin-bottom:4px;">
                                    <?php echo ( $pp->approval_status === 'changes_requested' ) ? 'Perlu perbaikan' : 'Menunggu persetujuan Direktur'; ?>
                                </span>
                                <div style="font-size:15.5px; font-weight:700; color:var(--fig-ink);"><?php echo esc_html( $pp->name ); ?></div>
                                <div style="font-size:12.5px; color:var(--fig-muted);">
                                    <?php echo esc_html( $pp_mode ); ?> &middot; <?php echo esc_html( $pp->address ?: 'Lokasi belum diisi' ); ?>
                                    <?php if ( $pp_creator ): ?> &middot; Diajukan <?php echo esc_html( $pp_creator->display_name ); ?><?php endif; ?>
                                </div>
                            </div>
                            <?php if ( ! empty( $pp->contract_value ) ): ?>
                                <span class="sgd-fig-pill is-gold"><?php echo esc_html( $fmt_rp( $pp->contract_value ) ); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ( ! empty( $pp->scope_summary ) ): ?>
                            <div style="font-size:13px; color:var(--fig-ink);"><?php echo esc_html( $pp->scope_summary ); ?></div>
                        <?php endif; ?>
                        <?php if ( $is_dir_adm ): ?>
                            <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" style="display:flex; gap:8px; flex-wrap:wrap; margin:0;">
                                <input type="hidden" name="sgd_action" value="sgd_ops_approve_project">
                                <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                                <input type="hidden" name="return_page" value="pmo">
                                <input type="hidden" name="project_id" value="<?php echo (int) $pp->id; ?>">
                                <button type="submit" name="decision" value="approved" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">✅ Setujui Proyek</button>
                                <button type="submit" name="decision" value="changes_requested" class="sgd-btn sgd-btn-sm sgd-btn-amber">↩️ Minta Perbaikan</button>
                            </form>
                        <?php else: ?>
                            <div style="font-size:12px; color:var(--fig-amber-ink); font-weight:600;">Tugas untuk proyek ini baru dapat dibuat setelah Direktur menyetujui pendaftaran.</div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <!-- PROJECTS v2 MODE & SCOPE CONFIGURATION -->
    <section>
        <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">Portofolio Proyek (Projects v2)</h2>
        <div style="display:flex; flex-direction:column; gap:10px;">
            <?php foreach ( $all_projs as $pr ):
                $pm_key  = (string) ( $pr->project_mode ?? 'simple' );
                $pm_meta = $proj_modes[ $pm_key ] ?? [ 'label' => 'Proyek sederhana', 'short' => 'Sederhana' ];
                $ap_st   = (string) ( $pr->approval_status ?? 'approved' );
                $done_c  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$t_todo` WHERE project_id = %d AND status = 'closed'", (int) $pr->id ) );
                $tot_c   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$t_todo` WHERE project_id = %d", (int) $pr->id ) );
            ?>
                <div class="sgd-fig-card" style="display:flex; flex-direction:column; gap:10px;">
                    <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                        <div>
                            <div style="font-size:15.5px; font-weight:700; color:var(--fig-ink);"><?php echo esc_html( $pr->name ); ?></div>
                            <div style="font-size:12.5px; color:var(--fig-muted);">
                                <?php echo esc_html( $pm_meta['label'] ); ?> &middot; <?php echo (int) $done_c; ?>/<?php echo (int) $tot_c; ?> tugas selesai
                                <?php if ( ! empty( $pr->contract_value ) ): ?> &middot; <strong><?php echo esc_html( $fmt_rp( $pr->contract_value ) ); ?></strong><?php endif; ?>
                            </div>
                        </div>
                        <span class="sgd-fig-pill <?php echo $ap_st === 'closed' ? 'is-neutral' : ( $ap_st === 'pending_approval' ? 'is-amber' : 'is-green' ); ?>">
                            <?php echo esc_html( $ap_st === 'closed' ? 'Ditutup' : ( $ap_st === 'pending_approval' ? 'Menunggu persetujuan' : 'Disetujui' ) ); ?>
                        </span>
                    </div>

                    <details>
                        <summary style="cursor:pointer; font-size:12.5px; font-weight:600; color:var(--fig-forest);">Atur mode proyek, nilai kontrak &amp; lingkup ›</summary>
                        <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" style="display:flex; flex-direction:column; gap:8px; margin-top:10px;">
                            <input type="hidden" name="sgd_action" value="sgd_ops_update_project_v2">
                            <input type="hidden" name="sgd_ops_nonce" value="<?php echo esc_attr( $ops_nonce ); ?>">
                            <input type="hidden" name="return_page" value="pmo">
                            <input type="hidden" name="project_id" value="<?php echo (int) $pr->id; ?>">
                            <div class="sgd-fig-form-grid-2">
                                <div>
                                    <label class="sgd-form-label">Mode Proyek</label>
                                    <select name="project_mode" class="sgd-form-select">
                                        <?php foreach ( $proj_modes as $mk => $mv ): ?>
                                            <option value="<?php echo esc_attr( $mk ); ?>" <?php selected( $pm_key, $mk ); ?>><?php echo esc_html( $mv['label'] ); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="sgd-form-label">Nilai Kontrak (Rp)</label>
                                    <input type="number" name="contract_value" class="sgd-form-input" value="<?php echo (int) ( $pr->contract_value ?? 0 ); ?>" min="0" step="100000">
                                </div>
                                <div>
                                    <label class="sgd-form-label">Penanggung Jawab (PIC)</label>
                                    <select name="pic_user_id" class="sgd-form-select">
                                        <option value="0">— Pilih PIC —</option>
                                        <?php foreach ( $all_users as $u ): ?>
                                            <option value="<?php echo (int) $u->ID; ?>" <?php selected( (int) ( $pr->pic_user_id ?? 0 ), (int) $u->ID ); ?>><?php echo esc_html( $u->display_name ); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="sgd-form-label">Status Persetujuan</label>
                                    <select name="approval_status" class="sgd-form-select">
                                        <option value="approved" <?php selected( $ap_st, 'approved' ); ?>>Disetujui</option>
                                        <option value="pending_approval" <?php selected( $ap_st, 'pending_approval' ); ?>>Menunggu persetujuan</option>
                                        <option value="closed" <?php selected( $ap_st, 'closed' ); ?>>Ditutup</option>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="sgd-form-label">Ringkasan Lingkup</label>
                                <textarea name="scope_summary" rows="2" class="sgd-form-textarea"><?php echo esc_textarea( (string) ( $pr->scope_summary ?? '' ) ); ?></textarea>
                            </div>
                            <div style="display:flex; justify-content:flex-end;">
                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Simpan pengaturan proyek</button>
                            </div>
                        </form>
                    </details>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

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
