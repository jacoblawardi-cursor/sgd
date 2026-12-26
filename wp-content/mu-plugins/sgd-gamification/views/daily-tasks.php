<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! is_user_logged_in() ) {
    echo '<div class="sgd-flash-banner sgd-flash-error">⚠️ Silakan masuk untuk melihat halaman Daily Quest &amp; Tugas Harian.</div>';
    return;
}

if ( function_exists( 'sgd_ensure_daily_quest_schema' ) ) {
    sgd_ensure_daily_quest_schema();
}

global $wpdb;
$table_tasks      = $wpdb->prefix . 'sgd_tasks';
$current_user     = wp_get_current_user();
$current_user_id  = (int) $current_user->ID;
$is_admin         = current_user_can( 'administrator' );
$can_assign_daily = function_exists( 'sgd_user_can_assign_daily_task' ) ? sgd_user_can_assign_daily_task( $current_user_id ) : $is_admin;
$can_verify_daily = function_exists( 'sgd_is_supervisor_or_above' ) ? sgd_is_supervisor_or_above( $current_user_id ) : $is_admin;
$all_users        = get_users( [ 'orderby' => 'display_name', 'order' => 'ASC' ] );
$ico              = function_exists( 'sgd_figma_icon' ) ? 'sgd_figma_icon' : null;
$daily_url        = sgd_get_portal_url( 'daily' );
$wheel_url        = sgd_get_portal_url( 'wheel' );
$dq_nonce         = wp_create_nonce( 'sgd_dq_action' );
$today_ymd        = current_time( 'Y-m-d' );
$has_spun_today   = ( get_user_meta( $current_user_id, 'sgd_last_wheel_spin', true ) === $today_ymd );

// Format today's Indonesian date (e.g. "26 Desember 2026")
$bulan_full_id = [ 1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember' ];
$ts_now        = current_time( 'timestamp' );
$today_id_fmt  = date( 'j', $ts_now ) . ' ' . $bulan_full_id[ (int) date( 'n', $ts_now ) ] . ' ' . date( 'Y', $ts_now );

// 1. Live 4-of-7 Daily Quest summary for the current user
$dq_summary = function_exists( 'sgd_get_user_daily_quest_summary' )
    ? sgd_get_user_daily_quest_summary( $current_user_id, $today_ymd )
    : [ 'activity_date' => $today_ymd, 'verified_count' => 0, 'pending_count' => 0, 'revision_count' => 0, 'target' => 4, 'is_complete' => false, 'categories' => [] ];
$dq_ver_cnt  = (int) $dq_summary['verified_count'];
$dq_pend_cnt = (int) $dq_summary['pending_count'];
$dq_complete = ! empty( $dq_summary['is_complete'] );
$dq_cats     = (array) ( $dq_summary['categories'] ?? [] );

// Related tasks list for the optional "Pekerjaan terkait" selector in Bukti Daily Quest
$my_related_tasks = [];
if ( function_exists( 'sgd_get_todo_list_items' ) ) {
    foreach ( sgd_get_todo_list_items( [ 'assigned_for' => $current_user_id ] ) as $rt ) {
        $my_related_tasks[] = (string) $rt->title;
    }
}

// 2. Pending Daily Quest category submissions for Supervisor Review Queue (Figma 61:2717)
$pending_dq_entries = $can_verify_daily && function_exists( 'sgd_get_pending_daily_quest_entries' )
    ? sgd_get_pending_daily_quest_entries( 30 )
    : [];
$dq_cat_defs = function_exists( 'sgd_get_daily_quest_categories' ) ? sgd_get_daily_quest_categories() : [];

// 3. Repeatable Daily Tasks (wp_sgd_tasks, type='daily')
$edit_daily_id = $can_assign_daily ? (int) ( $_GET['edit_daily'] ?? 0 ) : 0;
$edit_daily    = null;

if ( $can_assign_daily ) {
    $all_daily = (array) $wpdb->get_results(
        "SELECT * FROM `$table_tasks`
         WHERE type = 'daily' AND (category IS NULL OR category != 'Promotion Evaluation')
         ORDER BY (status = 'submitted') DESC, (status = 'needs_revision') DESC, (status = 'open') DESC, assigned_to ASC, id DESC"
    );
} else {
    $all_daily = (array) $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM `$table_tasks`
         WHERE type = 'daily'
           AND (category IS NULL OR category != 'Promotion Evaluation')
           AND (assigned_to = %d OR assigned_to = 0)
         ORDER BY (status = 'needs_revision') DESC, (status = 'open') DESC, (status = 'submitted') DESC, id DESC",
        $current_user_id
    ) );
}

if ( $edit_daily_id > 0 ) {
    foreach ( $all_daily as $row_chk ) {
        if ( (int) $row_chk->id === $edit_daily_id ) {
            $edit_daily = $row_chk;
            break;
        }
    }
}

$cnt_all     = count( $all_daily );
$cnt_mine    = 0;
$cnt_pending = 0;
$cnt_done    = 0;
foreach ( $all_daily as $r ) {
    if ( (int) $r->assigned_to === $current_user_id || (int) $r->assigned_to === 0 ) {
        $cnt_mine++;
    }
    if ( in_array( (string) $r->status, [ 'submitted', 'pending_verification' ], true ) ) {
        $cnt_pending++;
    } elseif ( (string) $r->status === 'completed' ) {
        $cnt_done++;
    }
}

$default_filter = $can_assign_daily ? 'all' : 'mine';
$req_filter     = sanitize_key( $_GET['filter'] ?? $default_filter );
$active_filter  = in_array( $req_filter, [ 'all', 'mine', 'pending', 'done' ], true ) ? $req_filter : $default_filter;
$page_streak    = function_exists( 'sgd_get_user_streak' ) ? sgd_get_user_streak( $current_user_id ) : [ 'current' => 0, 'bonus_percent' => 0, 'is_active_today' => false ];
?>

<div class="sgd-fig-ops-wrap">
    <!-- PAGE HEADER -->
    <div class="sgd-fig-page-head" style="margin-bottom:0;">
        <div>
            <h1 class="sgd-fig-h1">Daily Quest</h1>
            <p class="sgd-fig-sub">Selesaikan minimal 4 dari 7 kategori terverifikasi untuk membuka Bonus Harian.</p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="<?php echo esc_url( sgd_get_portal_url( 'task' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">
                <?php echo $ico ? $ico( 'tasks', 15 ) : ''; ?> Tugas Saya
            </a>
            <?php if ( $can_assign_daily ): ?>
                <button type="button"
                        class="sgd-btn sgd-btn-sm sgd-fig-btn-primary"
                        onclick="(function(){var el=document.getElementById('sgd-daily-editor-card');if(el){el.style.display=(el.style.display==='none'?'':'none');el.scrollIntoView({behavior:'smooth',block:'nearest'});}})();">
                    <?php echo $edit_daily ? 'Edit Tugas Harian #' . (int) $edit_daily->id : '+ Tambah Tugas Harian'; ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- 0. SUPERVISOR QUEUE AT TOP WHEN PENDING ITEMS EXIST (FIGMA 61:2717 & 61:2793) -->
    <?php if ( $can_verify_daily ): ?>
        <section id="sgd-dq-supervisor-queue" style="scroll-margin-top:124px;">
            <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:8px;">
                <h2 class="sgd-fig-section-title">Ulasan Daily Quest (<?php echo count( $pending_dq_entries ); ?>)</h2>
                <span style="font-size:12px; color:var(--fig-muted);">Tertua didahulukan</span>
            </div>

            <?php if ( empty( $pending_dq_entries ) ): ?>
                <div class="sgd-fig-card" style="font-size:13px; color:var(--fig-muted);">
                    Tidak ada kiriman kategori Daily Quest (Kerja sama, Inisiatif, Efisiensi, Komunikasi, Kepedulian) yang menunggu tinjauan saat ini.
                </div>
            <?php else: ?>
                <div style="display:flex; flex-direction:column; gap:10px;">
                    <?php foreach ( $pending_dq_entries as $pe ):
                        $pe_u      = get_user_by( 'id', (int) $pe->user_id );
                        $pe_uname  = $pe_u ? $pe_u->display_name : 'Teknisi';
                        $pe_cat    = $dq_cat_defs[ $pe->category_key ]['label'] ?? ucfirst( $pe->category_key );
                        $pe_sum    = function_exists( 'sgd_get_user_daily_quest_summary' ) ? sgd_get_user_daily_quest_summary( (int) $pe->user_id, (string) $pe->activity_date ) : [ 'verified_count' => 0, 'pending_count' => 1 ];
                        $pe_date_f = date_i18n( 'j F Y', strtotime( $pe->activity_date ) );
                        $pe_json   = [
                            'id'          => (int) $pe->id,
                            'userName'    => $pe_uname,
                            'category'    => $pe_cat,
                            'dateLabel'   => $pe_date_f,
                            'related'     => (string) ( $pe->related_task_label ?? '' ),
                            'description' => (string) ( $pe->description ?? '' ),
                            'extraNotes'  => (string) ( $pe->extra_notes ?? '' ),
                            'photo'       => (string) ( $pe->proof_photo_url ?? '' ),
                            'verCount'    => (int) ( $pe_sum['verified_count'] ?? 0 ),
                            'pendCount'   => (int) ( $pe_sum['pending_count'] ?? 0 ),
                        ];
                    ?>
                        <div class="sgd-fig-card" style="display:flex; flex-direction:column; gap:8px; border-left:3px solid var(--fig-amber-ink);">
                            <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                                <div style="min-width:0; flex:1;">
                                    <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-bottom:4px;">
                                        <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> <?php echo esc_html( $pe_cat ); ?></span>
                                        <span style="font-size:11.5px; color:var(--fig-muted);">Aktivitas: <?php echo esc_html( $pe_date_f ); ?></span>
                                    </div>
                                    <div style="font-size:15px; font-weight:700; color:var(--fig-ink);"><?php echo esc_html( $pe_uname ); ?></div>
                                    <div style="font-size:13px; color:var(--fig-ink); margin-top:2px;"><?php echo esc_html( $pe->description ); ?></div>
                                    <?php if ( ! empty( $pe->related_task_label ) ): ?>
                                        <div style="font-size:12px; color:var(--fig-muted); margin-top:2px;">Tugas terkait: <?php echo esc_html( $pe->related_task_label ); ?></div>
                                    <?php endif; ?>
                                </div>
                                <?php if ( ! empty( $pe->proof_photo_url ) ): ?>
                                    <img src="<?php echo esc_url( $pe->proof_photo_url ); ?>" alt="Bukti Daily Quest" style="width:62px; height:62px; object-fit:cover; border-radius:9px; border:1px solid var(--fig-border);">
                                <?php endif; ?>
                            </div>
                            <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                                <span style="font-size:12px; color:var(--fig-muted);">Progres tanggal tersebut: <strong><?php echo min( 4, (int) $pe_sum['verified_count'] ); ?>/4</strong> terverifikasi</span>
                                <button type="button"
                                        class="sgd-btn sgd-btn-sm sgd-fig-btn-primary sgd-dq-review-trigger"
                                        data-dq-review="<?php echo esc_attr( wp_json_encode( $pe_json ) ); ?>">
                                    Tinjau kategori ›
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <!-- 1. FIGMA 61:1489 / 61:1720 — RINGKASAN PROGRES DAILY QUEST (4 DARI 7 KATEGORI) -->
    <section class="sgd-fig-card" style="display:flex; flex-direction:column; gap:10px;">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; font-size:12.5px; color:var(--fig-muted);">
            <strong><?php echo esc_html( $today_id_fmt ); ?></strong>
            <span><?php echo esc_html( $current_user->display_name ); ?> · Streak <?php echo (int) $page_streak['current']; ?> hari</span>
        </div>

        <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;">
            <div style="display:flex; align-items:baseline; gap:8px;">
                <span style="font-size:30px; font-weight:800; line-height:1; letter-spacing:-0.8px; color:var(--fig-ink);">
                    <?php echo min( 4, $dq_ver_cnt ); ?>/4
                </span>
                <span style="font-size:15px; font-weight:600; color:var(--fig-muted);">terverifikasi</span>
            </div>
            <?php if ( $dq_complete ): ?>
                <span class="sgd-fig-pill is-green"><span class="sgd-fig-dot"></span> Daily Complete tercapai</span>
            <?php elseif ( $dq_pend_cnt > 0 ): ?>
                <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> <?php echo (int) $dq_pend_cnt; ?> menunggu verifikasi</span>
            <?php else: ?>
                <span class="sgd-fig-pill is-neutral">Target 4 dari 7 kategori</span>
            <?php endif; ?>
        </div>

        <!-- 4-SEGMENT PROGRESS INDICATOR (FIGMA 2:906) -->
        <div class="sgd-fig-dq-segments" aria-label="Progres <?php echo min( 4, $dq_ver_cnt ); ?> dari 4 kategori terverifikasi">
            <?php for ( $seg = 1; $seg <= 4; $seg++ ):
                $seg_cls = '';
                if ( $seg <= $dq_ver_cnt ) {
                    $seg_cls = 'is-verified';
                } elseif ( $seg <= ( $dq_ver_cnt + $dq_pend_cnt ) ) {
                    $seg_cls = 'is-pending';
                }
            ?>
                <span class="sgd-fig-dq-seg <?php echo esc_attr( $seg_cls ); ?>"></span>
            <?php endfor; ?>
        </div>

        <p style="margin:0; font-size:12.5px; color:var(--fig-muted); line-height:1.45;">
            <?php if ( $dq_complete ): ?>
                <?php echo (int) $dq_ver_cnt; ?> dari 7 kategori terverifikasi. Bonus Harian kini terbuka! Kategori lainnya tetap opsional.
            <?php else: ?>
                Daily Complete tercapai jika minimal <strong>4 dari 7 kategori terverifikasi</strong> (bukan sekadar kirim). Kategori 1–2 otomatis dari tugas, kategori 3–7 dilaporkan dengan bukti foto.
            <?php endif; ?>
        </p>

        <?php if ( $dq_complete ): ?>
            <a href="<?php echo esc_url( $wheel_url ); ?>" class="sgd-fig-cta-lg" style="margin-top:2px;">
                <?php echo $ico ? $ico( 'gift', 18 ) : '🎰'; ?>
                <span><?php echo $has_spun_today ? 'Lihat Bonus Harian Hari Ini' : 'Klaim Bonus Harian (Putar Roda)'; ?></span>
            </a>
        <?php else: ?>
            <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; padding:8px 10px; border-radius:10px; background:var(--fig-bg); border:1px solid var(--fig-border); font-size:12px; color:var(--fig-muted);">
                <span>🔒 Bonus Harian terbuka setelah <strong>4/4 kategori terverifikasi</strong></span>
                <strong style="color:var(--fig-ink);"><?php echo max( 0, 4 - $dq_ver_cnt ); ?> lagi</strong>
            </div>
        <?php endif; ?>
    </section>

    <!-- 2. FIGMA 61:1489 — TUJUH KATEGORI DAILY QUEST (1-2 AUTO, 3-7 USER-REPORTED) -->
    <section>
        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:8px;">
            <h2 class="sgd-fig-section-title">Tujuh kategori Daily Quest</h2>
            <span style="font-size:12px; color:var(--fig-muted);">Ketuk 3–7 untuk lapor</span>
        </div>

        <div class="sgd-fig-list-card">
            <?php
            $cat_num = 0;
            foreach ( $dq_cats as $cat ):
                $cat_num++;
                $c_key   = (string) $cat['key'];
                $c_mode  = (string) $cat['mode'];
                $c_st    = (string) $cat['status'];
                $c_entry = $cat['entry'];
                $can_tap = ( $c_mode === 'report' );
                $entry_payload = [
                    'key'         => $c_key,
                    'label'       => (string) $cat['label'],
                    'prompt'      => (string) ( $cat['prompt'] ?? $cat['desc'] ),
                    'placeholder' => (string) ( $cat['placeholder'] ?? 'Jelaskan aktivitas atau temuan Anda...' ),
                    'status'      => $c_st,
                    'date'        => $today_ymd,
                    'dateLabel'   => $today_id_fmt,
                    'desc'        => $c_entry ? (string) ( $c_entry->description ?? '' ) : '',
                    'extra'       => $c_entry ? (string) ( $c_entry->extra_notes ?? '' ) : '',
                    'related'     => $c_entry ? (string) ( $c_entry->related_task_label ?? '' ) : '',
                    'photo'       => $c_entry ? (string) ( $c_entry->proof_photo_url ?? '' ) : '',
                    'revReason'   => $c_entry ? (string) ( $c_entry->revision_reason ?? '' ) : '',
                    'revNotes'    => $c_entry ? (string) ( $c_entry->revision_notes ?? '' ) : '',
                    'sentAt'      => ( $c_entry && ! empty( $c_entry->updated_at ) && function_exists( 'sgd_format_todo_completed_at' ) ) ? sgd_format_todo_completed_at( $c_entry->updated_at ) : '',
                ];
            ?>
                <div class="sgd-fig-dq-row <?php echo $can_tap ? 'is-tappable' : ''; ?>"
                     <?php if ( $can_tap ): ?>
                         role="button"
                         tabindex="0"
                         data-dq-cat="<?php echo esc_attr( wp_json_encode( $entry_payload ) ); ?>"
                     <?php endif; ?>>
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; width:100%;">
                        <div style="min-width:0; flex:1;">
                            <div class="sgd-fig-row-title" style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                <span><?php echo (int) $cat_num . '. ' . esc_html( $cat['label'] ); ?></span>
                                <?php if ( $c_mode === 'auto' ): ?>
                                    <span style="font-size:10.5px; font-weight:600; color:var(--fig-forest); background:var(--fig-green-soft); padding:1px 6px; border-radius:999px;">Otomatis</span>
                                <?php endif; ?>
                            </div>
                            <div class="sgd-fig-row-sub"><?php echo esc_html( $cat['desc'] ); ?></div>
                        </div>

                        <div style="display:inline-flex; align-items:center; gap:6px; flex-shrink:0;">
                            <?php if ( $c_st === 'verified' ): ?>
                                <span class="sgd-fig-pill is-green"><span class="sgd-fig-dot"></span> Terverifikasi</span>
                            <?php elseif ( $c_st === 'pending' ): ?>
                                <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Menunggu verifikasi</span>
                            <?php elseif ( $c_st === 'needs_revision' ): ?>
                                <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Perlu revisi</span>
                            <?php else: ?>
                                <span class="sgd-fig-pill is-neutral">Belum</span>
                            <?php endif; ?>
                            <?php if ( $can_tap ): ?>
                                <span style="color:var(--fig-muted); display:inline-flex;"><?php echo $ico ? $ico( 'chevron', 15 ) : '›'; ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ( $c_st === 'needs_revision' && $c_entry && ! empty( $c_entry->revision_notes ) ): ?>
                        <div class="sgd-fig-rev-note" style="margin-top:8px; width:100%;">
                            <div class="sgd-fig-rev-title">Catatan supervisor<?php echo ! empty( $c_entry->revision_reason ) ? ' · ' . esc_html( $c_entry->revision_reason ) : ''; ?></div>
                            <div class="sgd-fig-rev-body"><?php echo esc_html( $c_entry->revision_notes ); ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="sgd-fig-dt-callout is-green" style="margin-top:10px;">
            <span style="display:inline-flex; margin-top:1px;"><?php echo $ico ? $ico( 'shield', 17 ) : 'ℹ️'; ?></span>
            <div>
                <strong>Bukti tetap tercatat</strong>
                <span>Bukti tidak hilang saat hari berganti. Verifikasi tanggal sebelumnya tetap tercatat pada tanggal aktivitasnya.</span>
            </div>
        </div>
    </section>

    <!-- 4. TUGAS HARIAN BERULANG (OTOMATIS RESET 00.00 WIB -> MEMICU PRODUKTIVITAS & KUALITAS) -->
    <section>
        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:8px; flex-wrap:wrap;">
            <div>
                <h2 class="sgd-fig-section-title">Tugas Harian Berulang (<?php echo (int) $cnt_all; ?>)</h2>
                <p style="margin:2px 0 0; font-size:12px; color:var(--fig-muted);">Otomatis reset setiap 00.00 WIB. Menyelesaikan tanpa revisi langsung memenuhi kategori Produktivitas &amp; Kualitas.</p>
            </div>
        </div>

        <?php if ( $can_assign_daily ): ?>
            <div class="sgd-fig-form-card" id="sgd-daily-editor-card" style="margin-bottom:12px; <?php echo ( $edit_daily || empty( $all_daily ) ) ? '' : 'display:none;'; ?>">
                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                    <strong style="font-size:14.5px; color:var(--fig-ink);">
                        <?php echo $edit_daily ? 'Edit Tugas Harian Berulang #' . (int) $edit_daily->id : '+ Tugaskan Tugas Harian Berulang'; ?>
                    </strong>
                    <span class="sgd-fig-pill is-green">🔄 Berulang setiap hari</span>
                </div>

                <form method="post" action="<?php echo esc_url( $daily_url ); ?>" style="display:flex; flex-direction:column; gap:10px; margin:0;">
                    <input type="hidden" name="sgd_action" value="sgd_admin_save_task">
                    <input type="hidden" name="task_type" value="daily">
                    <input type="hidden" name="is_recurring" value="1">
                    <input type="hidden" name="redirect_to" value="daily">
                    <?php if ( $edit_daily ): ?>
                        <input type="hidden" name="task_id" value="<?php echo (int) $edit_daily->id; ?>">
                    <?php endif; ?>

                    <div class="sgd-fig-form-grid-2">
                        <div class="sgd-form-group" style="margin:0;">
                            <label class="sgd-form-label" for="sgd-daily-title">Judul Tugas Harian *</label>
                            <input type="text" id="sgd-daily-title" name="title" class="sgd-form-input" placeholder="Contoh: Cek panel distribusi pagi & foto meteran" value="<?php echo esc_attr( $edit_daily ? $edit_daily->title : '' ); ?>" required>
                        </div>
                        <div class="sgd-form-group" style="margin:0;">
                            <label class="sgd-form-label" for="sgd-daily-assignee">Ditugaskan ke Karyawan *</label>
                            <select id="sgd-daily-assignee" name="assigned_to" class="sgd-form-select" required>
                                <?php foreach ( $all_users as $u ):
                                    $u_tier = function_exists( 'sgd_get_user_role_tier' ) ? ucfirst( sgd_get_user_role_tier( $u->ID ) ) : 'Staff';
                                ?>
                                    <option value="<?php echo (int) $u->ID; ?>" <?php selected( $edit_daily ? (int) $edit_daily->assigned_to : 0, (int) $u->ID ); ?>>
                                        <?php echo esc_html( $u->display_name . ' (' . $u_tier . ')' ); ?>
                                    </option>
                                <?php endforeach; ?>
                                <option value="0" <?php selected( $edit_daily ? (int) $edit_daily->assigned_to : -1, 0 ); ?>>Semua Karyawan (Umum)</option>
                            </select>
                        </div>
                        <div class="sgd-form-group" style="margin:0;">
                            <label class="sgd-form-label" for="sgd-daily-category">Kategori / Area</label>
                            <input type="text" id="sgd-daily-category" name="category" class="sgd-form-input" value="<?php echo esc_attr( $edit_daily ? $edit_daily->category : 'Rutin Harian' ); ?>">
                        </div>
                        <div class="sgd-form-group" style="margin:0;">
                            <label class="sgd-form-label" for="sgd-daily-xp">Reward XP</label>
                            <input type="number" id="sgd-daily-xp" name="reward_xp" class="sgd-form-input" min="0" step="50" value="<?php echo esc_attr( $edit_daily ? (int) ( $edit_daily->reward_xp ?: 200 ) : 200 ); ?>">
                        </div>
                    </div>

                    <div class="sgd-form-group" style="margin:0;">
                        <label class="sgd-form-label" for="sgd-daily-desc">Instruksi &amp; Bukti Foto (Opsional)</label>
                        <textarea id="sgd-daily-desc" name="description" rows="2" class="sgd-form-textarea" placeholder="Jelaskan langkah rutin dan foto bukti yang diharapkan setiap hari..."><?php echo esc_textarea( $edit_daily ? $edit_daily->description : '' ); ?></textarea>
                    </div>

                    <div style="display:flex; justify-content:flex-end; gap:8px;">
                        <?php if ( $edit_daily ): ?>
                            <a href="<?php echo esc_url( $daily_url ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">Batal</a>
                        <?php else: ?>
                            <button type="button" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary" onclick="document.getElementById('sgd-daily-editor-card').style.display='none';">Tutup</button>
                        <?php endif; ?>
                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">
                            <?php echo $edit_daily ? 'Simpan Perubahan' : 'Simpan Tugas Harian'; ?>
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <!-- FILTER PILLS FOR REPEATABLE DAILY TASKS -->
        <div class="sgd-todo-filter-pills" id="sgd-daily-filter-pills" style="margin-bottom:10px;">
            <?php if ( $can_assign_daily ): ?>
                <button type="button" class="sgd-todo-pill <?php echo $active_filter === 'all' ? 'is-active' : ''; ?>" data-dfilter="all">
                    Semua <span><?php echo (int) $cnt_all; ?></span>
                </button>
            <?php endif; ?>
            <button type="button" class="sgd-todo-pill <?php echo $active_filter === 'mine' ? 'is-active' : ''; ?>" data-dfilter="mine">
                Tugas Saya <span><?php echo (int) $cnt_mine; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill <?php echo $active_filter === 'pending' ? 'is-active' : ''; ?>" data-dfilter="pending">
                Verifikasi <span><?php echo (int) $cnt_pending; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill <?php echo $active_filter === 'done' ? 'is-active' : ''; ?>" data-dfilter="done">
                Selesai Hari Ini <span><?php echo (int) $cnt_done; ?></span>
            </button>
        </div>

        <div style="display:flex; flex-direction:column; gap:10px;" id="sgd-daily-cards-list">
            <?php if ( empty( $all_daily ) ): ?>
                <div class="sgd-fig-card" style="text-align:center; padding:22px 16px;">
                    <strong style="display:block; font-size:14.5px; color:var(--fig-ink);">Belum ada tugas harian berulang</strong>
                    <p style="font-size:12.5px; color:var(--fig-muted); margin:4px 0 0;">Tugas harian rutin yang ditugaskan kepada Anda akan muncul di sini setiap pagi.</p>
                </div>
            <?php else: ?>
                <?php foreach ( $all_daily as $task ):
                    $st                = (string) ( $task->status ?? 'open' );
                    $is_completed      = ( $st === 'completed' );
                    $is_submitted      = in_array( $st, [ 'submitted', 'pending_verification' ], true );
                    $is_needs_revision = ( $st === 'needs_revision' );
                    $reward_xp         = ! empty( $task->reward_xp ) ? (int) $task->reward_xp : ( ! empty( $task->reward_diamonds ) ? (int) $task->reward_diamonds : 200 );
                    $assigned_uid      = (int) ( $task->assigned_to ?? 0 );
                    $assigned_user     = $assigned_uid > 0 ? get_user_by( 'id', $assigned_uid ) : null;
                    $is_mine           = ( $assigned_uid === $current_user_id || $assigned_uid === 0 );
                    $can_work_on_it    = ( $is_mine || $is_admin );
                    $comp_user         = ! empty( $task->completed_by ) ? get_user_by( 'id', (int) $task->completed_by ) : null;
                    $comp_at_fmt       = ( ! empty( $task->completed_time ) && function_exists( 'sgd_format_todo_completed_at' ) ) ? sgd_format_todo_completed_at( $task->completed_time ) : '';
                    $dstatus_attr      = $is_completed ? 'done' : ( $is_submitted ? 'pending' : 'open' );
                ?>
                    <article class="sgd-fig-card sgd-daily-item-card"
                             data-mine="<?php echo $is_mine ? '1' : '0'; ?>"
                             data-dstatus="<?php echo esc_attr( $dstatus_attr ); ?>"
                             style="display:flex; flex-direction:column; gap:10px;">
                        <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:10px;">
                            <div style="min-width:0; flex:1;">
                                <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-bottom:4px;">
                                    <span class="sgd-fig-pill is-green">🔄 Rutin Harian</span>
                                    <span class="sgd-fig-pill is-neutral">👤 <?php echo esc_html( $assigned_user ? $assigned_user->display_name : 'Semua Karyawan' ); ?></span>
                                </div>
                                <h3 style="margin:0; font-size:15.5px; font-weight:700; color:var(--fig-ink);"><?php echo esc_html( $task->title ); ?></h3>
                                <?php if ( ! empty( $task->description ) ): ?>
                                    <p style="margin:4px 0 0; font-size:13px; color:var(--fig-muted);"><?php echo nl2br( esc_html( $task->description ) ); ?></p>
                                <?php endif; ?>
                            </div>
                            <span class="sgd-fig-pill is-gold">+<?php echo number_format( $reward_xp ); ?> XP</span>
                        </div>

                        <?php if ( $is_needs_revision && ! empty( $task->verification_notes ) ): ?>
                            <div class="sgd-fig-rev-note">
                                <div class="sgd-fig-rev-title">Catatan supervisor</div>
                                <div class="sgd-fig-rev-body"><?php echo esc_html( $task->verification_notes ); ?></div>
                            </div>
                        <?php endif; ?>

                        <?php if ( ( $is_completed || $is_submitted ) && ( ! empty( $task->proof_image_url ) || ! empty( $task->proof_notes ) ) ): ?>
                            <div style="display:flex; align-items:center; gap:10px; padding:10px; border-radius:10px; background:var(--fig-bg); border:1px solid var(--fig-border);">
                                <?php if ( ! empty( $task->proof_image_url ) ): ?>
                                    <a href="<?php echo esc_url( $task->proof_image_url ); ?>" target="_blank" rel="noopener noreferrer" style="flex-shrink:0;">
                                        <img src="<?php echo esc_url( $task->proof_image_url ); ?>" alt="Bukti foto" style="width:54px; height:54px; object-fit:cover; border-radius:8px; border:1px solid var(--fig-border); display:block;">
                                    </a>
                                <?php endif; ?>
                                <div style="min-width:0; flex:1; font-size:12.5px;">
                                    <div style="font-weight:700; color:<?php echo $is_completed ? 'var(--fig-forest)' : 'var(--fig-amber-ink)'; ?>;">
                                        <?php echo $is_completed ? 'Terverifikasi hari ini' : 'Bukti terkirim · Menunggu verifikasi'; ?>
                                    </div>
                                    <div style="color:var(--fig-muted);"><?php echo esc_html( $comp_user ? $comp_user->display_name : 'Karyawan' ); ?><?php echo $comp_at_fmt !== '' ? ' · ' . esc_html( $comp_at_fmt ) : ''; ?></div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="sgd-fig-task-sep"></div>

                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                            <div>
                                <?php if ( $is_completed ): ?>
                                    <span class="sgd-fig-pill is-green"><span class="sgd-fig-dot"></span> Terverifikasi (reset 00.00)</span>
                                <?php elseif ( $is_submitted ): ?>
                                    <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Menunggu verifikasi</span>
                                <?php elseif ( $is_needs_revision ): ?>
                                    <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Perlu revisi</span>
                                <?php else: ?>
                                    <span class="sgd-fig-pill is-green">Aktif hari ini</span>
                                <?php endif; ?>
                            </div>
                            <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                <?php if ( $is_submitted && $can_verify_daily ): ?>
                                    <form method="post" action="<?php echo esc_url( $daily_url ); ?>" style="display:inline;">
                                        <input type="hidden" name="sgd_action" value="sgd_verify_daily_task">
                                        <input type="hidden" name="task_id" value="<?php echo (int) $task->id; ?>">
                                        <input type="hidden" name="redirect_to" value="daily">
                                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">✅ Verifikasi</button>
                                    </form>
                                    <form method="post" action="<?php echo esc_url( $daily_url ); ?>" style="display:inline-flex; gap:5px; align-items:center; flex-wrap:wrap;">
                                        <input type="hidden" name="sgd_action" value="sgd_revise_daily_task">
                                        <input type="hidden" name="task_id" value="<?php echo (int) $task->id; ?>">
                                        <input type="hidden" name="redirect_to" value="daily">
                                        <input type="text" name="revision_notes" class="sgd-form-input" placeholder="Catatan revisi..." style="padding:5px 8px; font-size:12px; width:145px;" required>
                                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-amber">↩️ Revisi</button>
                                    </form>
                                <?php elseif ( ! $is_completed && ! $is_submitted && $can_work_on_it ): ?>
                                    <button type="button"
                                            class="sgd-btn sgd-btn-sm sgd-fig-btn-primary sgd-btn-finish-trigger"
                                            data-task-id="<?php echo (int) $task->id; ?>"
                                            data-task-title="<?php echo esc_attr( $task->title ); ?>"
                                            data-task-reward="+<?php echo (int) $reward_xp; ?> XP">
                                        <?php echo $is_needs_revision ? 'Kirim ulang bukti' : 'Kirim bukti'; ?>
                                    </button>
                                <?php endif; ?>

                                <?php if ( $can_assign_daily ): ?>
                                    <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'daily', 'edit_daily' => (int) $task->id ], home_url( '/' ) ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">Edit</a>
                                    <form method="post" action="<?php echo esc_url( $daily_url ); ?>" style="display:inline;" onsubmit="return confirm('Hapus tugas harian berulang ini?');">
                                        <input type="hidden" name="sgd_action" value="sgd_delete_daily_task">
                                        <input type="hidden" name="task_id" value="<?php echo (int) $task->id; ?>">
                                        <input type="hidden" name="redirect_to" value="daily">
                                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-red">Hapus</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
</div>

<!-- MODAL 1: FIGMA 61:1592 BUKTI DAILY QUEST (REPORT / STATUS FOR CATEGORIES 3-7) -->
<div class="sgd-modal-backdrop sgd-add-task-sgd-theme" id="sgd-dq-report-modal" onclick="if(event.target===this)this.classList.remove('open');">
    <div class="sgd-modal-box" style="max-width:520px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title" id="sgd-dq-m-heading">Bukti Daily Quest</h3>
            <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-dq-report-modal').classList.remove('open');">&times;</button>
        </div>
        <div class="sgd-modal-body" style="display:flex; flex-direction:column; gap:12px;">
            <div class="sgd-fig-card" style="padding:12px 14px; display:flex; flex-direction:column; gap:6px;">
                <div style="display:flex; justify-content:space-between; font-size:12px; color:var(--fig-muted);">
                    <span>Tanggal aktivitas asli: <strong id="sgd-dq-m-date"></strong></span>
                    <span id="sgd-dq-m-status-pill" class="sgd-fig-pill is-neutral">Belum</span>
                </div>
                <strong id="sgd-dq-m-cat" style="font-size:18px; color:var(--fig-ink);">Inisiatif</strong>
                <p id="sgd-dq-m-prompt" style="margin:0; font-size:13px; color:var(--fig-muted);"></p>
            </div>

            <div class="sgd-fig-rev-note" id="sgd-dq-m-rev-box" style="display:none;">
                <div class="sgd-fig-rev-title" id="sgd-dq-m-rev-title">Catatan supervisor</div>
                <div class="sgd-fig-rev-body" id="sgd-dq-m-rev-body"></div>
            </div>

            <!-- Read-only view when Pending or Verified -->
            <div id="sgd-dq-m-readonly" style="display:none; flex-direction:column; gap:10px;">
                <div class="sgd-fig-card" style="padding:12px 14px; display:flex; flex-direction:column; gap:8px;">
                    <div style="font-size:12px; font-weight:700; color:var(--fig-muted);">BUKTI YANG DIKIRIM</div>
                    <div id="sgd-dq-m-ro-desc" style="font-size:13.5px; color:var(--fig-ink);"></div>
                    <div id="sgd-dq-m-ro-related" style="font-size:12px; color:var(--fig-muted);"></div>
                    <a id="sgd-dq-m-ro-photo-link" href="#" target="_blank" rel="noopener noreferrer" style="display:none;">
                        <img id="sgd-dq-m-ro-photo" src="" alt="Bukti foto" style="width:100%; max-height:220px; object-fit:cover; border-radius:10px; border:1px solid var(--fig-border);">
                    </a>
                    <div id="sgd-dq-m-ro-extra" style="font-size:12.5px; color:var(--fig-muted); display:none;"></div>
                </div>
                <div class="sgd-fig-dt-callout is-amber" id="sgd-dq-m-ro-wait" style="display:none;">
                    <div>
                        <strong>Menunggu tinjauan supervisor</strong>
                        <span>Pengiriman tidak langsung menambah capaian atau Bonus Harian sampai diverifikasi supervisor.</span>
                    </div>
                </div>
                <button type="button" class="sgd-fig-cta-lg" onclick="document.getElementById('sgd-dq-report-modal').classList.remove('open');">Kembali ke Daily Quest</button>
            </div>

            <!-- Submission form when Belum or Perlu Revisi -->
            <form method="post" action="<?php echo esc_url( $daily_url ); ?>" enctype="multipart/form-data" id="sgd-dq-m-form" style="display:flex; flex-direction:column; gap:10px; margin:0;">
                <input type="hidden" name="sgd_action" value="sgd_dq_submit_entry">
                <input type="hidden" name="sgd_dq_nonce" value="<?php echo esc_attr( $dq_nonce ); ?>">
                <input type="hidden" name="return_page" value="daily">
                <input type="hidden" name="category_key" id="sgd-dq-f-key" value="">
                <input type="hidden" name="activity_date" id="sgd-dq-f-date" value="<?php echo esc_attr( $today_ymd ); ?>">

                <?php if ( ! empty( $my_related_tasks ) ): ?>
                    <div class="sgd-form-group" style="margin:0;">
                        <label class="sgd-form-label" for="sgd-dq-f-related">Pekerjaan terkait (Opsional)</label>
                        <select id="sgd-dq-f-related" name="related_task_label" class="sgd-form-select">
                            <option value="">— Pilih tugas terkait (opsional) —</option>
                            <?php foreach ( array_slice( array_unique( $my_related_tasks ), 0, 20 ) as $rtl ): ?>
                                <option value="<?php echo esc_attr( $rtl ); ?>"><?php echo esc_html( $rtl ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="sgd-form-group" style="margin:0;">
                    <label class="sgd-form-label" for="sgd-dq-f-desc">Deskripsi bukti / temuan *</label>
                    <textarea id="sgd-dq-f-desc" name="description" rows="3" class="sgd-form-textarea" placeholder="Jelaskan aktivitas atau temuan Anda..." required></textarea>
                </div>

                <div class="sgd-form-group" style="margin:0;">
                    <label class="sgd-form-label" for="sgd-dq-f-photo">Foto bukti *</label>
                    <label class="sgd-proof-upload-box" for="sgd-dq-f-photo" style="padding:14px;">
                        <input type="file" id="sgd-dq-f-photo" name="dq_proof_photo" accept="image/*" class="sgd-proof-file-input" required>
                        <div class="sgd-proof-upload-placeholder" id="sgd-dq-f-ph">
                            <span style="color:var(--fig-forest);"><?php echo $ico ? $ico( 'camera', 22 ) : '📷'; ?></span>
                            <strong>Tambah foto bukti</strong>
                            <small>JPG, PNG, WEBP</small>
                        </div>
                        <div class="sgd-proof-preview-wrap" id="sgd-dq-f-prev-wrap" style="display:none;">
                            <img id="sgd-dq-f-prev-img" src="" alt="Preview" class="sgd-proof-preview-img">
                            <span class="sgd-proof-preview-name" id="sgd-dq-f-prev-name"></span>
                        </div>
                    </label>
                </div>

                <div class="sgd-form-group" style="margin:0;">
                    <label class="sgd-form-label" for="sgd-dq-f-extra">Catatan tambahan (Opsional)</label>
                    <input type="text" id="sgd-dq-f-extra" name="extra_notes" class="sgd-form-input" placeholder="Tambahkan keterangan bila perlu.">
                </div>

                <div class="sgd-fig-dt-callout is-green">
                    <span style="display:inline-flex;"><?php echo $ico ? $ico( 'shield', 16 ) : 'ℹ️'; ?></span>
                    <span>Bukti dikirim ke supervisor. Pengiriman tidak langsung menambah capaian sampai diverifikasi.</span>
                </div>

                <div style="display:flex; justify-content:flex-end; gap:8px;">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary" onclick="document.getElementById('sgd-dq-report-modal').classList.remove('open');">Batal</button>
                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Kirim untuk verifikasi</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL 2: FIGMA 61:2717 / 61:2793 SUPERVISOR TINJAU & REVISI DAILY QUEST -->
<?php if ( $can_verify_daily ): ?>
<div class="sgd-modal-backdrop sgd-add-task-sgd-theme" id="sgd-dq-review-modal" onclick="if(event.target===this)this.classList.remove('open');">
    <div class="sgd-modal-box" style="max-width:560px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title">Tinjau Daily Quest</h3>
            <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-dq-review-modal').classList.remove('open');">&times;</button>
        </div>
        <div class="sgd-modal-body" style="display:flex; flex-direction:column; gap:12px;">
            <div class="sgd-fig-card" style="padding:12px 14px;">
                <div style="display:flex; justify-content:space-between; gap:8px; font-size:12px; color:var(--fig-muted);">
                    <span>Aktivitas: <strong id="sgd-dqr-date"></strong></span>
                    <span id="sgd-dqr-progress" style="font-weight:700; color:var(--fig-forest);"></span>
                </div>
                <div style="display:flex; justify-content:space-between; align-items:baseline; margin-top:4px;">
                    <strong id="sgd-dqr-cat" style="font-size:18px; color:var(--fig-ink);"></strong>
                    <span id="sgd-dqr-user" style="font-size:13px; color:var(--fig-muted);"></span>
                </div>
                <div id="sgd-dqr-related" style="font-size:12px; color:var(--fig-muted); margin-top:4px;"></div>
            </div>

            <div class="sgd-fig-card" style="padding:12px 14px; display:flex; flex-direction:column; gap:8px;">
                <div style="font-size:11.5px; font-weight:700; color:var(--fig-muted);">RINGKASAN BUKTI</div>
                <div id="sgd-dqr-desc" style="font-size:13.5px; color:var(--fig-ink);"></div>
                <div id="sgd-dqr-extra" style="font-size:12.5px; color:var(--fig-muted); display:none;"></div>
                <a id="sgd-dqr-photo-link" href="#" target="_blank" rel="noopener noreferrer" style="display:none;">
                    <img id="sgd-dqr-photo" src="" alt="Bukti foto" style="width:100%; max-height:240px; object-fit:cover; border-radius:10px; border:1px solid var(--fig-border);">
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

            <!-- Revision reason selector (shown when supervisor clicks Minta revisi) -->
            <div id="sgd-dqr-rev-panel" class="sgd-fig-card" style="padding:12px 14px; display:none; flex-direction:column; gap:8px; border-left:3px solid var(--fig-amber-ink);">
                <div style="font-size:12px; font-weight:700; color:var(--fig-amber-ink);">Alasan revisi (Wajib · pilih satu)</div>
                <div style="display:flex; flex-direction:column; gap:6px; font-size:13px;">
                    <label style="display:flex; align-items:center; gap:7px;"><input type="radio" name="dqr_reason_ui" value="Bukti belum cukup" checked style="accent-color:var(--fig-forest);"> Bukti belum cukup</label>
                    <label style="display:flex; align-items:center; gap:7px;"><input type="radio" name="dqr_reason_ui" value="Tidak terkait pekerjaan" style="accent-color:var(--fig-forest);"> Tidak terkait pekerjaan</label>
                    <label style="display:flex; align-items:center; gap:7px;"><input type="radio" name="dqr_reason_ui" value="Duplikat" style="accent-color:var(--fig-forest);"> Duplikat</label>
                    <label style="display:flex; align-items:center; gap:7px;"><input type="radio" name="dqr_reason_ui" value="Lainnya" style="accent-color:var(--fig-forest);"> Lainnya</label>
                </div>
                <textarea id="sgd-dqr-rev-notes" rows="2" class="sgd-form-textarea" placeholder="Catatan umpan balik konstruktif untuk teknisi (wajib)..."></textarea>
            </div>

            <form method="post" action="<?php echo esc_url( $daily_url ); ?>" id="sgd-dqr-form" style="margin:0;">
                <input type="hidden" name="sgd_action" id="sgd-dqr-action" value="sgd_dq_verify_entry">
                <input type="hidden" name="sgd_dq_nonce" value="<?php echo esc_attr( $dq_nonce ); ?>">
                <input type="hidden" name="return_page" value="daily">
                <input type="hidden" name="entry_id" id="sgd-dqr-entry-id" value="">
                <input type="hidden" name="revision_reason" id="sgd-dqr-reason-hidden" value="Bukti belum cukup">
                <input type="hidden" name="revision_notes" id="sgd-dqr-notes-hidden" value="">
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-amber" id="sgd-dqr-btn-revise" style="min-height:42px;">↩️ Minta revisi</button>
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary" id="sgd-dqr-btn-verify" style="min-height:42px;">✅ Verifikasi kategori</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
(function(){
    // 1. Repeatable Daily Tasks filter pills
    var activeF = '<?php echo esc_js( $active_filter ); ?>';
    var pills = document.querySelectorAll('#sgd-daily-filter-pills .sgd-todo-pill');
    var cards = document.querySelectorAll('#sgd-daily-cards-list .sgd-daily-item-card');

    function applyDailyFilter() {
        cards.forEach(function(c){
            var mine = c.getAttribute('data-mine') === '1';
            var st = c.getAttribute('data-dstatus') || 'open';
            var ok = true;
            if (activeF === 'mine' && !mine) ok = false;
            else if (activeF === 'pending' && st !== 'pending') ok = false;
            else if (activeF === 'done' && st !== 'done') ok = false;
            c.classList.toggle('is-filtered-out', !ok);
            c.style.display = ok ? '' : 'none';
        });
    }
    pills.forEach(function(p){
        p.addEventListener('click', function(){
            activeF = p.getAttribute('data-dfilter') || 'all';
            pills.forEach(function(x){ x.classList.toggle('is-active', x === p); });
            applyDailyFilter();
        });
    });
    applyDailyFilter();

    // 2. Category 3-7 Report / Detail Modal (Figma 61:1592 & 61:1653)
    var rModal = document.getElementById('sgd-dq-report-modal');
    var rHead = document.getElementById('sgd-dq-m-heading');
    var rDate = document.getElementById('sgd-dq-m-date');
    var rPill = document.getElementById('sgd-dq-m-status-pill');
    var rCat = document.getElementById('sgd-dq-m-cat');
    var rPrompt = document.getElementById('sgd-dq-m-prompt');
    var rRevBox = document.getElementById('sgd-dq-m-rev-box');
    var rRevTitle = document.getElementById('sgd-dq-m-rev-title');
    var rRevBody = document.getElementById('sgd-dq-m-rev-body');
    var rRo = document.getElementById('sgd-dq-m-readonly');
    var rRoDesc = document.getElementById('sgd-dq-m-ro-desc');
    var rRoRel = document.getElementById('sgd-dq-m-ro-related');
    var rRoPhotoLink = document.getElementById('sgd-dq-m-ro-photo-link');
    var rRoPhoto = document.getElementById('sgd-dq-m-ro-photo');
    var rRoExtra = document.getElementById('sgd-dq-m-ro-extra');
    var rRoWait = document.getElementById('sgd-dq-m-ro-wait');
    var rForm = document.getElementById('sgd-dq-m-form');
    var fKey = document.getElementById('sgd-dq-f-key');
    var fDate = document.getElementById('sgd-dq-f-date');
    var fRel = document.getElementById('sgd-dq-f-related');
    var fDesc = document.getElementById('sgd-dq-f-desc');
    var fExtra = document.getElementById('sgd-dq-f-extra');
    var fPhoto = document.getElementById('sgd-dq-f-photo');
    var fPh = document.getElementById('sgd-dq-f-ph');
    var fPrevWrap = document.getElementById('sgd-dq-f-prev-wrap');
    var fPrevImg = document.getElementById('sgd-dq-f-prev-img');
    var fPrevName = document.getElementById('sgd-dq-f-prev-name');

    function openCatModal(d) {
        if (!rModal || !d) return;
        if (rDate) rDate.textContent = d.dateLabel || d.date || '';
        if (rCat) rCat.textContent = d.label || '';
        if (rPrompt) rPrompt.textContent = d.prompt || '';

        var isReadOnly = (d.status === 'pending' || d.status === 'verified');
        if (rHead) rHead.textContent = d.status === 'pending' ? 'Daily Quest Dikirim' : (d.status === 'verified' ? 'Kategori Terverifikasi' : 'Bukti Daily Quest');
        if (rPill) {
            rPill.textContent = d.status === 'verified' ? 'Terverifikasi' : (d.status === 'pending' ? 'Menunggu verifikasi' : (d.status === 'needs_revision' ? 'Perlu revisi' : 'Belum'));
            rPill.className = 'sgd-fig-pill ' + (d.status === 'verified' ? 'is-green' : ((d.status === 'pending' || d.status === 'needs_revision') ? 'is-amber' : 'is-neutral'));
        }
        if (rRevBox) {
            var showRev = (d.status === 'needs_revision' && d.revNotes);
            rRevBox.style.display = showRev ? '' : 'none';
            if (rRevTitle) rRevTitle.textContent = 'Catatan supervisor' + (d.revReason ? ' · ' + d.revReason : '');
            if (rRevBody) rRevBody.textContent = d.revNotes || '';
        }

        if (rRo) rRo.style.display = isReadOnly ? 'flex' : 'none';
        if (rForm) rForm.style.display = isReadOnly ? 'none' : 'flex';

        if (isReadOnly) {
            if (rRoDesc) rRoDesc.textContent = d.desc || '';
            if (rRoRel) {
                rRoRel.textContent = d.related ? ('Pekerjaan terkait: ' + d.related) : '';
                rRoRel.style.display = d.related ? '' : 'none';
            }
            if (rRoPhotoLink && rRoPhoto) {
                rRoPhotoLink.style.display = d.photo ? 'block' : 'none';
                rRoPhotoLink.href = d.photo || '#';
                rRoPhoto.src = d.photo || '';
            }
            if (rRoExtra) {
                rRoExtra.textContent = d.extra ? ('Catatan: ' + d.extra) : '';
                rRoExtra.style.display = d.extra ? '' : 'none';
            }
            if (rRoWait) rRoWait.style.display = (d.status === 'pending') ? '' : 'none';
        } else {
            if (fKey) fKey.value = d.key || '';
            if (fDate) fDate.value = d.date || '';
            if (fRel) fRel.value = d.related || '';
            if (fDesc) {
                fDesc.value = d.desc || '';
                fDesc.placeholder = d.placeholder || 'Jelaskan aktivitas atau temuan Anda...';
            }
            if (fExtra) fExtra.value = d.extra || '';
            if (fPhoto) {
                fPhoto.value = '';
                fPhoto.required = !d.photo;
            }
            if (fPrevImg) fPrevImg.src = d.photo || '';
            if (fPrevName) fPrevName.textContent = d.photo ? 'Foto sebelumnya terlampir (pilih foto baru untuk mengganti)' : '';
            if (fPrevWrap) fPrevWrap.style.display = d.photo ? '' : 'none';
            if (fPh) fPh.style.display = d.photo ? 'none' : '';
        }
        rModal.classList.add('open');
    }

    document.querySelectorAll('.sgd-fig-dq-row.is-tappable').forEach(function(row){
        function trigger() {
            try { openCatModal(JSON.parse(row.getAttribute('data-dq-cat') || '{}')); } catch(e) {}
        }
        row.addEventListener('click', trigger);
        row.addEventListener('keydown', function(e){
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); trigger(); }
        });
    });

    if (fPhoto) {
        fPhoto.addEventListener('change', function(){
            var file = fPhoto.files && fPhoto.files[0];
            if (!file) return;
            if (fPrevName) fPrevName.textContent = file.name;
            var rdr = new FileReader();
            rdr.onload = function(ev){
                if (fPrevImg) fPrevImg.src = ev.target.result;
                if (fPh) fPh.style.display = 'none';
                if (fPrevWrap) fPrevWrap.style.display = '';
            };
            rdr.readAsDataURL(file);
        });
    }

    // 3. Supervisor Review Daily Quest Modal (Figma 61:2717 & 61:2793)
    var revModal = document.getElementById('sgd-dq-review-modal');
    var dqrDate = document.getElementById('sgd-dqr-date');
    var dqrProg = document.getElementById('sgd-dqr-progress');
    var dqrCat = document.getElementById('sgd-dqr-cat');
    var dqrUser = document.getElementById('sgd-dqr-user');
    var dqrRel = document.getElementById('sgd-dqr-related');
    var dqrDesc = document.getElementById('sgd-dqr-desc');
    var dqrExtra = document.getElementById('sgd-dqr-extra');
    var dqrPhotoLink = document.getElementById('sgd-dqr-photo-link');
    var dqrPhoto = document.getElementById('sgd-dqr-photo');
    var dqrRevPanel = document.getElementById('sgd-dqr-rev-panel');
    var dqrRevNotes = document.getElementById('sgd-dqr-rev-notes');
    var dqrForm = document.getElementById('sgd-dqr-form');
    var dqrAction = document.getElementById('sgd-dqr-action');
    var dqrEntryId = document.getElementById('sgd-dqr-entry-id');
    var dqrReasonHidden = document.getElementById('sgd-dqr-reason-hidden');
    var dqrNotesHidden = document.getElementById('sgd-dqr-notes-hidden');
    var dqrBtnVerify = document.getElementById('sgd-dqr-btn-verify');
    var dqrBtnRevise = document.getElementById('sgd-dqr-btn-revise');

    document.querySelectorAll('.sgd-dq-review-trigger').forEach(function(btn){
        btn.addEventListener('click', function(){
            if (!revModal) return;
            var d = {};
            try { d = JSON.parse(btn.getAttribute('data-dq-review') || '{}'); } catch(e) {}
            if (dqrDate) dqrDate.textContent = d.dateLabel || '';
            if (dqrProg) dqrProg.textContent = Math.min(4, d.verCount || 0) + '/4 terverifikasi · ' + (d.pendCount || 0) + ' menunggu';
            if (dqrCat) dqrCat.textContent = d.category || '';
            if (dqrUser) dqrUser.textContent = d.userName || '';
            if (dqrRel) {
                dqrRel.textContent = d.related ? ('Tugas terkait: ' + d.related) : '';
                dqrRel.style.display = d.related ? '' : 'none';
            }
            if (dqrDesc) dqrDesc.textContent = d.description || '';
            if (dqrExtra) {
                dqrExtra.textContent = d.extraNotes ? ('Catatan tambahan: ' + d.extraNotes) : '';
                dqrExtra.style.display = d.extraNotes ? '' : 'none';
            }
            if (dqrPhotoLink && dqrPhoto) {
                dqrPhotoLink.style.display = d.photo ? 'block' : 'none';
                dqrPhotoLink.href = d.photo || '#';
                dqrPhoto.src = d.photo || '';
            }
            if (dqrEntryId) dqrEntryId.value = String(d.id || '');
            if (dqrRevPanel) dqrRevPanel.style.display = 'none';
            if (dqrRevNotes) dqrRevNotes.value = '';
            revModal.classList.add('open');
        });
    });

    if (dqrBtnVerify && dqrForm) {
        dqrBtnVerify.addEventListener('click', function(){
            if (dqrAction) dqrAction.value = 'sgd_dq_verify_entry';
            dqrForm.submit();
        });
    }
    if (dqrBtnRevise && dqrForm) {
        dqrBtnRevise.addEventListener('click', function(){
            if (dqrRevPanel && dqrRevPanel.style.display === 'none') {
                dqrRevPanel.style.display = 'flex';
                if (dqrRevNotes) dqrRevNotes.focus();
                return;
            }
            var note = dqrRevNotes ? dqrRevNotes.value.trim() : '';
            if (!note) {
                if (dqrRevNotes) dqrRevNotes.focus();
                return;
            }
            var checkedRad = document.querySelector('input[name="dqr_reason_ui"]:checked');
            if (dqrReasonHidden) dqrReasonHidden.value = checkedRad ? checkedRad.value : 'Bukti belum cukup';
            if (dqrNotesHidden) dqrNotesHidden.value = note;
            if (dqrAction) dqrAction.value = 'sgd_dq_revise_entry';
            dqrForm.submit();
        });
    }
})();
</script>
