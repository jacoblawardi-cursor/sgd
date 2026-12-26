<?php
/**
 * SGD Heroes 1.0 — Supervisor Antrean Verifikasi (Figma 4:86 / 61:2173)
 *
 * Dedicated Supervisor/Manager/Direktur verification queue matching Figma:
 *  - Search & Scope Filter card (Cari tugas atau teknisi, Tim/Teknisi, Proyek)
 *  - 2-Tab Segmented Switch: Pekerjaan | Daily Quest
 *  - Status counts (X menunggu · Y tindak lanjut) & Sort (Tertua dulu / Terbaru dulu)
 *  - Pekerjaan cards -> Tinjau Bukti Pekerjaan modal (Before/After photos, 3 checklist items, Verifikasi / Minta revisi)
 *  - Daily Quest cards (categories 3-7 + repeatable daily tasks) -> Tinjau Daily Quest modal (Verifikasi / Minta revisi)
 */
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! is_user_logged_in() ) {
    echo '<div class="sgd-flash-banner sgd-flash-error">⚠️ Silakan masuk terlebih dahulu.</div>';
    return;
}

$current_user    = wp_get_current_user();
$current_user_id = (int) $current_user->ID;
$can_verify      = function_exists( 'sgd_is_supervisor_or_above' ) ? sgd_is_supervisor_or_above( $current_user_id ) : current_user_can( 'administrator' );

if ( ! $can_verify ) {
    echo '<div class="sgd-fig-ops-wrap"><div class="sgd-fig-card"><strong>Akses Terbatas</strong><p style="margin:6px 0 0; color:var(--fig-muted); font-size:13px;">Antrean Verifikasi hanya tersedia untuk Supervisor, Manager, dan Direktur.</p></div></div>';
    return;
}

if ( function_exists( 'sgd_ensure_todo_list_schema' ) ) {
    sgd_ensure_todo_list_schema();
}
if ( function_exists( 'sgd_ensure_daily_quest_schema' ) ) {
    sgd_ensure_daily_quest_schema();
}

global $wpdb;
$t_todo     = $wpdb->prefix . 'sgd_todo_list';
$t_tasks    = $wpdb->prefix . 'sgd_tasks';
$t_proj     = $wpdb->prefix . 'sgd_projects';
$ico        = function_exists( 'sgd_figma_icon' ) ? 'sgd_figma_icon' : null;
$verif_url  = sgd_get_portal_url( 'verifikasi' );
$todo_nonce = wp_create_nonce( 'sgd_todo_list_action' );
$dq_nonce   = wp_create_nonce( 'sgd_dq_action' );
$req_tab    = sanitize_key( $_GET['tab'] ?? 'pekerjaan' );
$init_tab   = ( $req_tab === 'daily' || $req_tab === 'daily-quest' ) ? 'daily' : 'pekerjaan';

$all_users    = get_users( [ 'orderby' => 'display_name', 'order' => 'ASC' ] );
$all_projects = function_exists( 'sgd_get_projects' ) ? sgd_get_projects( false ) : [];
$dq_cat_defs  = function_exists( 'sgd_get_daily_quest_categories' ) ? sgd_get_daily_quest_categories() : [];

// 1. PEKERJAAN QUEUE: pending_verification + needs_revision (tindak lanjut) from wp_sgd_todo_list
$work_pending = [];
$work_followup = [];
if ( $wpdb->get_var( "SHOW TABLES LIKE '$t_todo'" ) === $t_todo ) {
    $work_pending = (array) $wpdb->get_results(
        "SELECT t.*, p.name AS project_name
         FROM `$t_todo` t
         LEFT JOIN `$t_proj` p ON t.project_id = p.id
         WHERE t.status = 'pending_verification'
         ORDER BY COALESCE(t.completed_at, t.updated_at) ASC, t.id ASC"
    );
    $work_followup = (array) $wpdb->get_results(
        "SELECT t.*, p.name AS project_name
         FROM `$t_todo` t
         LEFT JOIN `$t_proj` p ON t.project_id = p.id
         WHERE t.status = 'needs_revision'
         ORDER BY t.updated_at ASC, t.id ASC"
    );
}
$work_all = array_merge( $work_pending, $work_followup );

// 2. DAILY QUEST QUEUE: pending 4-of-7 category entries + pending repeatable daily tasks
$dq_entries_pending = function_exists( 'sgd_get_pending_daily_quest_entries' ) ? sgd_get_pending_daily_quest_entries( 50 ) : [];
$daily_tasks_pending = [];
if ( $wpdb->get_var( "SHOW TABLES LIKE '$t_tasks'" ) === $t_tasks ) {
    $daily_tasks_pending = (array) $wpdb->get_results(
        "SELECT * FROM `$t_tasks`
         WHERE type = 'daily' AND status IN ('submitted', 'pending_verification')
         ORDER BY completed_time ASC, id ASC"
    );
}
$dq_total_pending = count( $dq_entries_pending ) + count( $daily_tasks_pending );
$role_tier_lbl    = function_exists( 'sgd_get_user_role_tier' ) ? ucfirst( sgd_get_user_role_tier( $current_user_id ) ) : 'Supervisor';
?>

<div class="sgd-fig-ops-wrap">
    <!-- PAGE HEADER (FIGMA 4:205) -->
    <div class="sgd-fig-page-head" style="margin-bottom:0;">
        <div>
            <h1 class="sgd-fig-h1">Antrean Verifikasi</h1>
            <p class="sgd-fig-sub"><?php echo esc_html( $role_tier_lbl . ' · ' . $current_user->display_name ); ?></p>
        </div>
        <a href="<?php echo esc_url( sgd_get_portal_url( 'home' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">Hari Ini</a>
    </div>

    <!-- SEARCH & SCOPE CARD (FIGMA 4:208) -->
    <section class="sgd-fig-card" style="display:flex; flex-direction:column; gap:10px;">
        <div class="sgd-fig-search-box">
            <span class="sgd-fig-search-ico"><?php echo $ico ? $ico( 'search', 18 ) : ''; ?></span>
            <input type="text" id="sgd-av-search" class="sgd-fig-search-input" placeholder="Cari tugas atau teknisi" autocomplete="off">
        </div>
        <div class="sgd-fig-form-grid-2">
            <select id="sgd-av-user-filter" class="sgd-form-select">
                <option value="">Tim saya (Semua teknisi)</option>
                <?php foreach ( $all_users as $u ): ?>
                    <option value="<?php echo (int) $u->ID; ?>"><?php echo esc_html( $u->display_name ); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="sgd-av-proj-filter" class="sgd-form-select">
                <option value="">Semua proyek</option>
                <?php foreach ( $all_projects as $pr ): ?>
                    <option value="<?php echo (int) $pr->id; ?>"><?php echo esc_html( $pr->name ); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="font-size:11.5px; color:var(--fig-muted); display:flex; align-items:center; gap:5px;">
            <?php echo $ico ? $ico( 'lock', 13 ) : '🔒'; ?>
            <span>Hanya tim dan proyek yang ditugaskan</span>
        </div>
    </section>

    <!-- 2-TAB SEGMENTED SWITCH: PEKERJAAN | DAILY QUEST (FIGMA 4:231) -->
    <div class="sgd-fig-seg-switch" id="sgd-av-tabs">
        <button type="button" class="sgd-fig-seg-btn <?php echo $init_tab === 'pekerjaan' ? 'is-active' : ''; ?>" data-av-tab="pekerjaan">
            Pekerjaan (<?php echo count( $work_pending ); ?>)
        </button>
        <button type="button" class="sgd-fig-seg-btn <?php echo $init_tab === 'daily' ? 'is-active' : ''; ?>" data-av-tab="daily">
            Daily Quest (<?php echo (int) $dq_total_pending; ?>)
        </button>
    </div>

    <!-- ===================================================================== -->
    <!-- TAB 1: ANTREAN PEKERJAAN (FIGMA 4:230)                                -->
    <!-- ===================================================================== -->
    <section id="sgd-av-panel-pekerjaan" style="<?php echo $init_tab === 'pekerjaan' ? '' : 'display:none;'; ?> display:flex; flex-direction:column; gap:10px;">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
            <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> <?php echo count( $work_pending ); ?> menunggu</span>
                <span class="sgd-fig-pill is-neutral"><?php echo count( $work_followup ); ?> tindak lanjut</span>
            </div>
            <select id="sgd-av-work-sort" class="sgd-form-select" style="width:auto; min-height:32px; padding:4px 10px; font-size:12px;">
                <option value="oldest">Tertua dulu</option>
                <option value="newest">Terbaru dulu</option>
            </select>
        </div>

        <div id="sgd-av-work-list" style="display:flex; flex-direction:column; gap:10px;">
            <?php if ( empty( $work_all ) ): ?>
                <div class="sgd-fig-card" style="text-align:center; padding:26px 16px;">
                    <strong style="display:block; font-size:15px; color:var(--fig-ink);">Tidak ada pekerjaan menunggu verifikasi</strong>
                    <p style="margin:4px 0 0; font-size:13px; color:var(--fig-muted);">Semua kiriman bukti pekerjaan tim sudah ditinjau.</p>
                </div>
            <?php else: ?>
                <?php
                $oldest_marked = false;
                foreach ( $work_all as $wk ):
                    $is_pend     = ( $wk->status === 'pending_verification' );
                    $is_oldest   = ( $is_pend && ! $oldest_marked );
                    if ( $is_oldest ) {
                        $oldest_marked = true;
                    }
                    $worker_uid  = (int) ( $wk->completed_by ?: $wk->assigned_to );
                    $worker_u    = $worker_uid > 0 ? get_user_by( 'id', $worker_uid ) : null;
                    $worker_name = $worker_u ? $worker_u->display_name : 'Teknisi';
                    $proj_name   = ! empty( $wk->project_name ) ? (string) $wk->project_name : 'Proyek';
                    $proof_after = trim( (string) ( $wk->proof_photo_url ?? '' ) );
                    $proof_bef   = trim( (string) ( $wk->proof_before_url ?? '' ) );
                    $photo_cnt   = ( $proof_after !== '' ? 1 : 0 ) + ( $proof_bef !== '' ? 1 : 0 );
                    $sent_raw    = ! empty( $wk->completed_at ) ? $wk->completed_at : $wk->updated_at;
                    $sent_ts     = $sent_raw ? strtotime( $sent_raw ) : 0;
                    $sent_fmt    = $sent_ts ? date_i18n( 'j M · H.i', $sent_ts ) . ' WIB' : '';
                    $comment_txt = trim( (string) ( $wk->completion_comment ?? '' ) );
                    $search_blob = strtolower( $wk->title . ' ' . $worker_name . ' ' . $proj_name . ' ' . $comment_txt );
                ?>
                    <article class="sgd-fig-card sgd-av-item"
                             data-user-id="<?php echo (int) $worker_uid; ?>"
                             data-project-id="<?php echo (int) ( $wk->project_id ?? 0 ); ?>"
                             data-ts="<?php echo (int) $sent_ts; ?>"
                             data-search="<?php echo esc_attr( $search_blob ); ?>"
                             style="display:flex; flex-direction:column; gap:8px;">
                        <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px;">
                            <strong style="font-size:15.5px; color:var(--fig-ink); line-height:1.3;"><?php echo esc_html( $wk->title ); ?></strong>
                            <?php if ( $is_oldest ): ?>
                                <span class="sgd-fig-pill is-amber" style="flex-shrink:0;">Paling lama</span>
                            <?php endif; ?>
                        </div>
                        <div style="font-size:13px; color:var(--fig-muted);">
                            <?php echo esc_html( $worker_name . ' · ' . $proj_name ); ?>
                        </div>
                        <div style="font-size:12px; color:var(--fig-muted);">
                            <?php if ( $sent_fmt !== '' ): ?>Dikirim <?php echo esc_html( $sent_fmt ); ?> &middot; <?php endif; ?>
                            <?php echo (int) $photo_cnt; ?>/2 foto terlampir
                        </div>

                        <?php if ( ! $is_pend && ! empty( $wk->verification_notes ) ): ?>
                            <div class="sgd-fig-rev-note">
                                <div class="sgd-fig-rev-title">Catatan supervisor</div>
                                <div class="sgd-fig-rev-body"><?php echo esc_html( $wk->verification_notes ); ?></div>
                            </div>
                        <?php endif; ?>

                        <div class="sgd-fig-task-sep"></div>

                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                            <?php if ( $is_pend ): ?>
                                <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Menunggu verifikasi</span>
                                <button type="button"
                                        class="sgd-fig-link-cta sgd-av-work-review-trigger"
                                        data-kind="todo"
                                        data-id="<?php echo (int) $wk->id; ?>"
                                        data-title="<?php echo esc_attr( $wk->title ); ?>"
                                        data-project="<?php echo esc_attr( $proj_name ); ?>"
                                        data-by="<?php echo esc_attr( $worker_name ); ?>"
                                        data-at="<?php echo esc_attr( $sent_fmt ); ?>"
                                        data-reward="+<?php echo (int) $wk->reward; ?> Gems"
                                        data-proof-before="<?php echo esc_url( $proof_bef ); ?>"
                                        data-proof-after="<?php echo esc_url( $proof_after ); ?>"
                                        data-comment="<?php echo esc_attr( $comment_txt ); ?>">
                                    <span>Tinjau bukti</span>
                                    <?php echo $ico ? $ico( 'chevron', 15 ) : '›'; ?>
                                </button>
                            <?php else: ?>
                                <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Perlu tindak lanjut</span>
                                <span style="font-size:12.5px; color:var(--fig-muted);">Menunggu kiriman ulang</span>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

    <!-- ===================================================================== -->
    <!-- TAB 2: ANTREAN DAILY QUEST (FIGMA 4:285 — 4-OF-7 + DAILY TASKS)       -->
    <!-- ===================================================================== -->
    <section id="sgd-av-panel-daily" style="<?php echo $init_tab === 'daily' ? '' : 'display:none;'; ?> display:flex; flex-direction:column; gap:10px;">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
            <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> <?php echo (int) $dq_total_pending; ?> menunggu</span>
            <span style="font-size:12px; color:var(--fig-muted);">Tertua dulu</span>
        </div>

        <div id="sgd-av-daily-list" style="display:flex; flex-direction:column; gap:10px;">
            <?php if ( empty( $dq_entries_pending ) && empty( $daily_tasks_pending ) ): ?>
                <div class="sgd-fig-card" style="text-align:center; padding:26px 16px;">
                    <strong style="display:block; font-size:15px; color:var(--fig-ink);">Tidak ada kiriman Daily Quest menunggu</strong>
                    <p style="margin:4px 0 0; font-size:13px; color:var(--fig-muted);">Laporan kategori (Kerja sama, Inisiatif, Efisiensi, Komunikasi, Kepedulian) &amp; tugas harian akan tampil di sini.</p>
                </div>
            <?php else: ?>
                <?php foreach ( $dq_entries_pending as $pe ):
                    $pe_u      = get_user_by( 'id', (int) $pe->user_id );
                    $pe_uname  = $pe_u ? $pe_u->display_name : 'Teknisi';
                    $pe_cat    = $dq_cat_defs[ $pe->category_key ]['label'] ?? ucfirst( $pe->category_key );
                    $pe_sum    = function_exists( 'sgd_get_user_daily_quest_summary' ) ? sgd_get_user_daily_quest_summary( (int) $pe->user_id, (string) $pe->activity_date ) : [ 'verified_count' => 0, 'pending_count' => 1 ];
                    $pe_date_f = date_i18n( 'j F Y', strtotime( $pe->activity_date ) );
                    $pe_sent_f = ! empty( $pe->created_at ) ? date_i18n( 'j M · H.i', strtotime( $pe->created_at ) ) . ' WIB' : '';
                    $pe_photo  = trim( (string) ( $pe->proof_photo_url ?? '' ) );
                    $pe_search = strtolower( $pe_cat . ' ' . $pe_uname . ' ' . $pe->description . ' ' . ( $pe->related_task_label ?? '' ) );
                    $pe_json   = [
                        'id'          => (int) $pe->id,
                        'userName'    => $pe_uname,
                        'category'    => $pe_cat,
                        'dateLabel'   => $pe_date_f,
                        'related'     => (string) ( $pe->related_task_label ?? '' ),
                        'description' => (string) ( $pe->description ?? '' ),
                        'extraNotes'  => (string) ( $pe->extra_notes ?? '' ),
                        'photo'       => $pe_photo,
                        'verCount'    => (int) ( $pe_sum['verified_count'] ?? 0 ),
                        'pendCount'   => (int) ( $pe_sum['pending_count'] ?? 0 ),
                    ];
                ?>
                    <article class="sgd-fig-card sgd-av-item"
                             data-user-id="<?php echo (int) $pe->user_id; ?>"
                             data-project-id="0"
                             data-search="<?php echo esc_attr( $pe_search ); ?>"
                             style="display:flex; flex-direction:column; gap:7px;">
                        <strong style="font-size:15.5px; color:var(--fig-ink);">
                            <?php echo esc_html( $pe_cat . ' · ' . mb_strimwidth( (string) $pe->description, 0, 56, '…' ) ); ?>
                        </strong>
                        <div style="font-size:13px; color:var(--fig-muted);">
                            <?php echo esc_html( $pe_uname . ( ! empty( $pe->related_task_label ) ? ' · ' . $pe->related_task_label : '' ) ); ?>
                        </div>
                        <div style="font-size:12.5px; color:var(--fig-ink);">Tanggal aktivitas: <?php echo esc_html( $pe_date_f ); ?></div>
                        <div style="font-size:12px; color:var(--fig-muted);">
                            <?php if ( $pe_sent_f !== '' ): ?>Dikirim <?php echo esc_html( $pe_sent_f ); ?> &middot; <?php endif; ?>
                            <?php echo $pe_photo !== '' ? '1/1 foto terlampir' : 'Tanpa foto'; ?>
                        </div>
                        <div class="sgd-fig-task-sep"></div>
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                            <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Menunggu verifikasi</span>
                            <button type="button"
                                    class="sgd-fig-link-cta sgd-av-dq-review-trigger"
                                    data-dq-review="<?php echo esc_attr( wp_json_encode( $pe_json ) ); ?>">
                                <span>Tinjau kategori</span>
                                <?php echo $ico ? $ico( 'chevron', 15 ) : '›'; ?>
                            </button>
                        </div>
                    </article>
                <?php endforeach; ?>

                <?php foreach ( $daily_tasks_pending as $dt ):
                    $dt_uid   = (int) ( $dt->completed_by ?: $dt->assigned_to );
                    $dt_u     = $dt_uid > 0 ? get_user_by( 'id', $dt_uid ) : null;
                    $dt_uname = $dt_u ? $dt_u->display_name : 'Teknisi';
                    $dt_sent  = ! empty( $dt->completed_time ) ? date_i18n( 'j M · H.i', strtotime( $dt->completed_time ) ) . ' WIB' : '';
                    $dt_proof = trim( (string) ( $dt->proof_image_url ?? '' ) );
                    $dt_notes = trim( (string) ( $dt->proof_notes ?? '' ) );
                    $dt_xp    = ! empty( $dt->reward_xp ) ? (int) $dt->reward_xp : 200;
                    $dt_search = strtolower( $dt->title . ' ' . $dt_uname . ' ' . $dt_notes );
                ?>
                    <article class="sgd-fig-card sgd-av-item"
                             data-user-id="<?php echo (int) $dt_uid; ?>"
                             data-project-id="0"
                             data-search="<?php echo esc_attr( $dt_search ); ?>"
                             style="display:flex; flex-direction:column; gap:7px;">
                        <strong style="font-size:15.5px; color:var(--fig-ink);">
                            Tugas Harian · <?php echo esc_html( $dt->title ); ?>
                        </strong>
                        <div style="font-size:13px; color:var(--fig-muted);"><?php echo esc_html( $dt_uname ); ?></div>
                        <div style="font-size:12px; color:var(--fig-muted);">
                            <?php if ( $dt_sent !== '' ): ?>Dikirim <?php echo esc_html( $dt_sent ); ?> &middot; <?php endif; ?>
                            <?php echo $dt_proof !== '' ? '1/1 foto terlampir' : 'Tanpa foto'; ?>
                        </div>
                        <div class="sgd-fig-task-sep"></div>
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                            <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Menunggu verifikasi</span>
                            <button type="button"
                                    class="sgd-fig-link-cta sgd-av-work-review-trigger"
                                    data-kind="daily"
                                    data-id="<?php echo (int) $dt->id; ?>"
                                    data-title="<?php echo esc_attr( $dt->title ); ?>"
                                    data-project="Tugas Harian"
                                    data-by="<?php echo esc_attr( $dt_uname ); ?>"
                                    data-at="<?php echo esc_attr( $dt_sent ); ?>"
                                    data-reward="+<?php echo (int) $dt_xp; ?> XP"
                                    data-proof-before=""
                                    data-proof-after="<?php echo esc_url( $dt_proof ); ?>"
                                    data-comment="<?php echo esc_attr( $dt_notes ); ?>">
                                <span>Tinjau bukti</span>
                                <?php echo $ico ? $ico( 'chevron', 15 ) : '›'; ?>
                            </button>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
</div>

<!-- MODAL 1: TINJAU BUKTI PEKERJAAN (FIGMA 4:90 / 61:2305) -->
<div class="sgd-modal-backdrop sgd-add-task-sgd-theme" id="sgd-av-work-modal" onclick="if(event.target===this)this.classList.remove('open');">
    <div class="sgd-modal-box" style="max-width:560px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title">Tinjau Bukti Pekerjaan</h3>
            <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-av-work-modal').classList.remove('open');">&times;</button>
        </div>
        <div class="sgd-modal-body" style="display:flex; flex-direction:column; gap:12px;">
            <div class="sgd-fig-card" style="padding:12px 14px;">
                <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px;">
                    <div>
                        <strong id="sgd-avw-title" style="display:block; font-size:15.5px; color:var(--fig-ink);"></strong>
                        <span id="sgd-avw-sub" style="font-size:12.5px; color:var(--fig-muted);"></span>
                    </div>
                    <span class="sgd-fig-pill is-gold" id="sgd-avw-reward"></span>
                </div>
            </div>

            <div id="sgd-avw-photos" style="display:grid; grid-template-columns:1fr; gap:8px;">
                <div id="sgd-avw-before-wrap" style="display:none;">
                    <div style="font-size:11px; font-weight:700; color:var(--fig-muted); margin-bottom:4px;">SEBELUM</div>
                    <a id="sgd-avw-before-link" href="#" target="_blank" rel="noopener noreferrer">
                        <img id="sgd-avw-before-img" src="" alt="Foto sebelum" style="width:100%; max-height:200px; object-fit:cover; border-radius:10px; border:1px solid var(--fig-border);">
                    </a>
                </div>
                <div id="sgd-avw-after-wrap">
                    <div style="font-size:11px; font-weight:700; color:var(--fig-forest); margin-bottom:4px;" id="sgd-avw-after-lbl">SESUDAH</div>
                    <a id="sgd-avw-after-link" href="#" target="_blank" rel="noopener noreferrer">
                        <img id="sgd-avw-after-img" src="" alt="Foto sesudah" style="width:100%; max-height:240px; object-fit:cover; border-radius:10px; border:1px solid var(--fig-border);">
                    </a>
                </div>
            </div>

            <div id="sgd-avw-comment-box" class="sgd-fig-card" style="padding:10px 12px; display:none;">
                <div style="font-size:11px; font-weight:700; color:var(--fig-muted); margin-bottom:2px;">CATATAN TEKNISI</div>
                <div id="sgd-avw-comment" style="font-size:13px; color:var(--fig-ink);"></div>
            </div>

            <div class="sgd-fig-card" style="padding:12px 14px;">
                <div style="font-size:12px; font-weight:700; color:var(--fig-ink); margin-bottom:8px;">Checklist verifikasi</div>
                <div class="sgd-fig-dt-checklist">
                    <label class="sgd-fig-dt-check-item"><input type="checkbox" checked> <span>Lingkup pekerjaan lengkap</span></label>
                    <label class="sgd-fig-dt-check-item"><input type="checkbox" checked> <span>Bukti foto valid &amp; jelas</span></label>
                    <label class="sgd-fig-dt-check-item"><input type="checkbox" checked> <span>Fungsi dan kualitas diperiksa</span></label>
                </div>
            </div>

            <div class="sgd-form-group" style="margin:0;">
                <label class="sgd-form-label" for="sgd-avw-note">Catatan peninjau (wajib jika minta revisi)</label>
                <textarea id="sgd-avw-note" rows="2" class="sgd-form-textarea" placeholder="Tambahkan catatan persetujuan atau instruksi revisi untuk teknisi..."></textarea>
            </div>

            <form method="post" action="<?php echo esc_url( $verif_url ); ?>" id="sgd-avw-form" style="margin:0;">
                <input type="hidden" name="sgd_action" id="sgd-avw-action" value="sgd_todo_verify">
                <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                <input type="hidden" name="return_page" value="verifikasi">
                <input type="hidden" name="redirect_to" value="verifikasi">
                <input type="hidden" name="todo_id" id="sgd-avw-todo-id" value="">
                <input type="hidden" name="task_id" id="sgd-avw-task-id" value="">
                <input type="hidden" name="revision_notes" id="sgd-avw-notes-hidden" value="">
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-amber" id="sgd-avw-btn-revise" style="min-height:44px;">↩️ Minta revisi</button>
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary" id="sgd-avw-btn-verify" style="min-height:44px;">✅ Verifikasi pekerjaan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL 2: TINJAU DAILY QUEST (FIGMA 8:88 / 61:2717 & 8:92 REVISI) -->
<div class="sgd-modal-backdrop sgd-add-task-sgd-theme" id="sgd-av-dq-modal" onclick="if(event.target===this)this.classList.remove('open');">
    <div class="sgd-modal-box" style="max-width:560px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title">Tinjau Daily Quest</h3>
            <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-av-dq-modal').classList.remove('open');">&times;</button>
        </div>
        <div class="sgd-modal-body" style="display:flex; flex-direction:column; gap:12px;">
            <div class="sgd-fig-card" style="padding:12px 14px;">
                <div style="display:flex; justify-content:space-between; gap:8px; font-size:12px; color:var(--fig-muted);">
                    <span>Aktivitas: <strong id="sgd-avdq-date"></strong></span>
                    <span id="sgd-avdq-progress" style="font-weight:700; color:var(--fig-forest);"></span>
                </div>
                <div style="display:flex; justify-content:space-between; align-items:baseline; margin-top:4px;">
                    <strong id="sgd-avdq-cat" style="font-size:18px; color:var(--fig-ink);"></strong>
                    <span id="sgd-avdq-user" style="font-size:13px; color:var(--fig-muted);"></span>
                </div>
                <div id="sgd-avdq-related" style="font-size:12px; color:var(--fig-muted); margin-top:4px;"></div>
            </div>

            <div class="sgd-fig-card" style="padding:12px 14px; display:flex; flex-direction:column; gap:8px;">
                <div style="font-size:11.5px; font-weight:700; color:var(--fig-muted);">RINGKASAN BUKTI</div>
                <div id="sgd-avdq-desc" style="font-size:13.5px; color:var(--fig-ink);"></div>
                <div id="sgd-avdq-extra" style="font-size:12.5px; color:var(--fig-muted); display:none;"></div>
                <a id="sgd-avdq-photo-link" href="#" target="_blank" rel="noopener noreferrer" style="display:none;">
                    <img id="sgd-avdq-photo" src="" alt="Bukti foto" style="width:100%; max-height:240px; object-fit:cover; border-radius:10px; border:1px solid var(--fig-border);">
                </a>
            </div>

            <div class="sgd-fig-card" style="padding:12px 14px;">
                <div style="font-size:12px; font-weight:700; color:var(--fig-ink); margin-bottom:8px;">Kriteria verifikasi</div>
                <div class="sgd-fig-dt-checklist">
                    <label class="sgd-fig-dt-check-item"><input type="checkbox" checked> <span>Terkait pekerjaan</span></label>
                    <label class="sgd-fig-dt-check-item"><input type="checkbox" checked> <span>Bukti cukup</span></label>
                    <label class="sgd-fig-dt-check-item"><input type="checkbox" checked> <span>Tidak duplikat pada kategori/tanggal</span></label>
                </div>
            </div>

            <div id="sgd-avdq-rev-panel" class="sgd-fig-card" style="padding:12px 14px; display:none; flex-direction:column; gap:8px; border-left:3px solid var(--fig-amber-ink);">
                <div style="font-size:12px; font-weight:700; color:var(--fig-amber-ink);">Alasan revisi (Wajib · pilih satu)</div>
                <div style="display:flex; flex-direction:column; gap:6px; font-size:13px;">
                    <label style="display:flex; align-items:center; gap:7px;"><input type="radio" name="avdq_reason_ui" value="Bukti belum cukup" checked style="accent-color:var(--fig-forest);"> Bukti belum cukup</label>
                    <label style="display:flex; align-items:center; gap:7px;"><input type="radio" name="avdq_reason_ui" value="Tidak terkait pekerjaan" style="accent-color:var(--fig-forest);"> Tidak terkait pekerjaan</label>
                    <label style="display:flex; align-items:center; gap:7px;"><input type="radio" name="avdq_reason_ui" value="Duplikat" style="accent-color:var(--fig-forest);"> Duplikat</label>
                    <label style="display:flex; align-items:center; gap:7px;"><input type="radio" name="avdq_reason_ui" value="Lainnya" style="accent-color:var(--fig-forest);"> Lainnya</label>
                </div>
                <textarea id="sgd-avdq-rev-notes" rows="2" class="sgd-form-textarea" placeholder="Catatan umpan balik konstruktif untuk teknisi (wajib)..."></textarea>
            </div>

            <form method="post" action="<?php echo esc_url( $verif_url ); ?>" id="sgd-avdq-form" style="margin:0;">
                <input type="hidden" name="sgd_action" id="sgd-avdq-action" value="sgd_dq_verify_entry">
                <input type="hidden" name="sgd_dq_nonce" value="<?php echo esc_attr( $dq_nonce ); ?>">
                <input type="hidden" name="return_page" value="verifikasi">
                <input type="hidden" name="entry_id" id="sgd-avdq-entry-id" value="">
                <input type="hidden" name="revision_reason" id="sgd-avdq-reason-hidden" value="Bukti belum cukup">
                <input type="hidden" name="revision_notes" id="sgd-avdq-notes-hidden" value="">
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-amber" id="sgd-avdq-btn-revise" style="min-height:44px;">↩️ Minta revisi</button>
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary" id="sgd-avdq-btn-verify" style="min-height:44px;">✅ Verifikasi kategori</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function(){
    // Tab switch: Pekerjaan | Daily Quest
    var tabBtns = document.querySelectorAll('#sgd-av-tabs .sgd-fig-seg-btn');
    var pWork = document.getElementById('sgd-av-panel-pekerjaan');
    var pDaily = document.getElementById('sgd-av-panel-daily');
    function setTab(t) {
        tabBtns.forEach(function(b){ b.classList.toggle('is-active', b.getAttribute('data-av-tab') === t); });
        if (pWork) pWork.style.display = (t === 'pekerjaan') ? 'flex' : 'none';
        if (pDaily) pDaily.style.display = (t === 'daily') ? 'flex' : 'none';
    }
    tabBtns.forEach(function(b){
        b.addEventListener('click', function(){ setTab(b.getAttribute('data-av-tab') || 'pekerjaan'); });
    });

    // Search + User + Project filters
    var searchInp = document.getElementById('sgd-av-search');
    var userSel = document.getElementById('sgd-av-user-filter');
    var projSel = document.getElementById('sgd-av-proj-filter');
    function applyFilters() {
        var q = searchInp ? searchInp.value.trim().toLowerCase() : '';
        var u = userSel ? userSel.value : '';
        var p = projSel ? projSel.value : '';
        document.querySelectorAll('.sgd-av-item').forEach(function(el){
            var ok = true;
            if (u && el.getAttribute('data-user-id') !== u) ok = false;
            if (ok && p && el.getAttribute('data-project-id') !== p) ok = false;
            if (ok && q && (el.getAttribute('data-search') || '').indexOf(q) === -1) ok = false;
            el.style.display = ok ? 'flex' : 'none';
        });
    }
    if (searchInp) searchInp.addEventListener('input', applyFilters);
    if (userSel) userSel.addEventListener('change', applyFilters);
    if (projSel) projSel.addEventListener('change', applyFilters);

    // Sort Pekerjaan (Tertua dulu / Terbaru dulu)
    var sortSel = document.getElementById('sgd-av-work-sort');
    var workList = document.getElementById('sgd-av-work-list');
    if (sortSel && workList) {
        sortSel.addEventListener('change', function(){
            var items = Array.prototype.slice.call(workList.querySelectorAll('.sgd-av-item'));
            var asc = sortSel.value === 'oldest';
            items.sort(function(a, b){
                var ta = parseInt(a.getAttribute('data-ts') || '0', 10);
                var tb = parseInt(b.getAttribute('data-ts') || '0', 10);
                return asc ? (ta - tb) : (tb - ta);
            });
            items.forEach(function(it){ workList.appendChild(it); });
        });
    }

    // Work proof review modal
    var wModal = document.getElementById('sgd-av-work-modal');
    var wTitle = document.getElementById('sgd-avw-title');
    var wSub = document.getElementById('sgd-avw-sub');
    var wReward = document.getElementById('sgd-avw-reward');
    var wPhotos = document.getElementById('sgd-avw-photos');
    var wBefWrap = document.getElementById('sgd-avw-before-wrap');
    var wBefImg = document.getElementById('sgd-avw-before-img');
    var wBefLink = document.getElementById('sgd-avw-before-link');
    var wAftWrap = document.getElementById('sgd-avw-after-wrap');
    var wAftLbl = document.getElementById('sgd-avw-after-lbl');
    var wAftImg = document.getElementById('sgd-avw-after-img');
    var wAftLink = document.getElementById('sgd-avw-after-link');
    var wCmtBox = document.getElementById('sgd-avw-comment-box');
    var wCmt = document.getElementById('sgd-avw-comment');
    var wNote = document.getElementById('sgd-avw-note');
    var wForm = document.getElementById('sgd-avw-form');
    var wAction = document.getElementById('sgd-avw-action');
    var wTodoId = document.getElementById('sgd-avw-todo-id');
    var wTaskId = document.getElementById('sgd-avw-task-id');
    var wNotesHidden = document.getElementById('sgd-avw-notes-hidden');
    var wBtnVerify = document.getElementById('sgd-avw-btn-verify');
    var wBtnRevise = document.getElementById('sgd-avw-btn-revise');
    var wKind = 'todo';

    document.querySelectorAll('.sgd-av-work-review-trigger').forEach(function(btn){
        btn.addEventListener('click', function(){
            if (!wModal) return;
            wKind = btn.getAttribute('data-kind') || 'todo';
            var idVal = btn.getAttribute('data-id') || '';
            var bef = btn.getAttribute('data-proof-before') || '';
            var aft = btn.getAttribute('data-proof-after') || '';
            var cmt = btn.getAttribute('data-comment') || '';
            if (wTitle) wTitle.textContent = btn.getAttribute('data-title') || '';
            if (wSub) wSub.textContent = [btn.getAttribute('data-by'), btn.getAttribute('data-project'), btn.getAttribute('data-at')].filter(Boolean).join(' · ');
            if (wReward) wReward.textContent = btn.getAttribute('data-reward') || '';
            if (wTodoId) wTodoId.value = wKind === 'todo' ? idVal : '';
            if (wTaskId) wTaskId.value = wKind === 'daily' ? idVal : '';
            if (wNote) wNote.value = '';
            var both = !!(bef && aft);
            if (wPhotos) wPhotos.style.gridTemplateColumns = both ? '1fr 1fr' : '1fr';
            if (wBefWrap) wBefWrap.style.display = bef ? '' : 'none';
            if (wBefImg) wBefImg.src = bef;
            if (wBefLink) wBefLink.href = bef || '#';
            if (wAftWrap) wAftWrap.style.display = aft ? '' : 'none';
            if (wAftLbl) wAftLbl.textContent = both ? 'SESUDAH' : 'FOTO BUKTI';
            if (wAftImg) wAftImg.src = aft;
            if (wAftLink) wAftLink.href = aft || '#';
            if (wCmtBox) wCmtBox.style.display = cmt ? '' : 'none';
            if (wCmt) wCmt.textContent = cmt;
            wModal.classList.add('open');
        });
    });

    if (wBtnVerify && wForm) {
        wBtnVerify.addEventListener('click', function(){
            if (wAction) wAction.value = (wKind === 'daily') ? 'sgd_verify_daily_task' : 'sgd_todo_verify';
            if (wNotesHidden && wNote) wNotesHidden.value = wNote.value.trim();
            wForm.submit();
        });
    }
    if (wBtnRevise && wForm) {
        wBtnRevise.addEventListener('click', function(){
            var noteVal = wNote ? wNote.value.trim() : '';
            if (!noteVal) {
                if (wNote) { wNote.focus(); wNote.placeholder = 'Harap isi alasan revisi terlebih dahulu...'; }
                return;
            }
            if (wAction) wAction.value = (wKind === 'daily') ? 'sgd_revise_daily_task' : 'sgd_todo_request_revision';
            if (wNotesHidden) wNotesHidden.value = noteVal;
            wForm.submit();
        });
    }

    // Daily Quest category review modal
    var dqModal = document.getElementById('sgd-av-dq-modal');
    var dqDate = document.getElementById('sgd-avdq-date');
    var dqProg = document.getElementById('sgd-avdq-progress');
    var dqCat = document.getElementById('sgd-avdq-cat');
    var dqUser = document.getElementById('sgd-avdq-user');
    var dqRel = document.getElementById('sgd-avdq-related');
    var dqDesc = document.getElementById('sgd-avdq-desc');
    var dqExtra = document.getElementById('sgd-avdq-extra');
    var dqPhotoLink = document.getElementById('sgd-avdq-photo-link');
    var dqPhoto = document.getElementById('sgd-avdq-photo');
    var dqRevPanel = document.getElementById('sgd-avdq-rev-panel');
    var dqRevNotes = document.getElementById('sgd-avdq-rev-notes');
    var dqForm = document.getElementById('sgd-avdq-form');
    var dqAction = document.getElementById('sgd-avdq-action');
    var dqEntryId = document.getElementById('sgd-avdq-entry-id');
    var dqReasonHidden = document.getElementById('sgd-avdq-reason-hidden');
    var dqNotesHidden = document.getElementById('sgd-avdq-notes-hidden');
    var dqBtnVerify = document.getElementById('sgd-avdq-btn-verify');
    var dqBtnRevise = document.getElementById('sgd-avdq-btn-revise');

    document.querySelectorAll('.sgd-av-dq-review-trigger').forEach(function(btn){
        btn.addEventListener('click', function(){
            if (!dqModal) return;
            var d = {};
            try { d = JSON.parse(btn.getAttribute('data-dq-review') || '{}'); } catch(e) {}
            if (dqDate) dqDate.textContent = d.dateLabel || '';
            if (dqProg) dqProg.textContent = Math.min(4, d.verCount || 0) + '/4 terverifikasi · ' + (d.pendCount || 0) + ' menunggu';
            if (dqCat) dqCat.textContent = d.category || '';
            if (dqUser) dqUser.textContent = d.userName || '';
            if (dqRel) {
                dqRel.textContent = d.related ? ('Tugas terkait: ' + d.related) : '';
                dqRel.style.display = d.related ? '' : 'none';
            }
            if (dqDesc) dqDesc.textContent = d.description || '';
            if (dqExtra) {
                dqExtra.textContent = d.extraNotes ? ('Catatan tambahan: ' + d.extraNotes) : '';
                dqExtra.style.display = d.extraNotes ? '' : 'none';
            }
            if (dqPhotoLink && dqPhoto) {
                dqPhotoLink.style.display = d.photo ? 'block' : 'none';
                dqPhotoLink.href = d.photo || '#';
                dqPhoto.src = d.photo || '';
            }
            if (dqEntryId) dqEntryId.value = String(d.id || '');
            if (dqRevPanel) dqRevPanel.style.display = 'none';
            if (dqRevNotes) dqRevNotes.value = '';
            dqModal.classList.add('open');
        });
    });

    if (dqBtnVerify && dqForm) {
        dqBtnVerify.addEventListener('click', function(){
            if (dqAction) dqAction.value = 'sgd_dq_verify_entry';
            dqForm.submit();
        });
    }
    if (dqBtnRevise && dqForm) {
        dqBtnRevise.addEventListener('click', function(){
            if (dqRevPanel && dqRevPanel.style.display === 'none') {
                dqRevPanel.style.display = 'flex';
                if (dqRevNotes) dqRevNotes.focus();
                return;
            }
            var note = dqRevNotes ? dqRevNotes.value.trim() : '';
            if (!note) { if (dqRevNotes) dqRevNotes.focus(); return; }
            var rad = document.querySelector('input[name="avdq_reason_ui"]:checked');
            if (dqReasonHidden) dqReasonHidden.value = rad ? rad.value : 'Bukti belum cukup';
            if (dqNotesHidden) dqNotesHidden.value = note;
            if (dqAction) dqAction.value = 'sgd_dq_revise_entry';
            dqForm.submit();
        });
    }
})();
</script>
