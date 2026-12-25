<?php
if ( ! defined( 'ABSPATH' ) ) exit;

global $wpdb;
$user_id      = get_current_user_id();
$current_user = wp_get_current_user();
$is_logged_in = is_user_logged_in();
$display_name = $is_logged_in ? $current_user->display_name : 'Tamu SGD';

$xp_data = sgd_get_user_xp_data( $user_id );
$user_hp_data = ( $is_logged_in && function_exists( 'sgd_get_user_hp_data' ) )
    ? sgd_get_user_hp_data( $user_id )
    : [ 'hp' => 100, 'max_hp' => 100, 'percent' => 100, 'status' => 'healthy', 'is_ko' => false ];
$user_diamonds    = sgd_get_diamonds( $user_id );
$job_class        = sgd_get_user_job_class( $user_id );
$streak_info      = sgd_get_user_streak( $user_id );
$active_rpg_class = sgd_get_user_rpg_class( $user_id );
$char_rank_stats  = function_exists( 'sgd_get_user_quest_rank_stats' ) ? sgd_get_user_quest_rank_stats( $user_id ) : [ 'total' => 0, 'ranks' => [] ];
$char_ranks_def   = function_exists( 'sgd_get_quest_ranks' ) ? sgd_get_quest_ranks() : [];
$ico              = function_exists( 'sgd_figma_icon' ) ? 'sgd_figma_icon' : null;

$hp_status     = (string) ( $user_hp_data['status'] ?? 'healthy' );
$show_hp_alert = $is_logged_in && in_array( $hp_status, [ 'warning', 'critical', 'ko' ], true );
$hp_cur        = (int) ( $user_hp_data['hp'] ?? 100 );
$hp_max        = max( 1, (int) ( $user_hp_data['max_hp'] ?? 100 ) );
$hp_pct        = (int) ( $user_hp_data['percent'] ?? 100 );

$hp_status_label = 'Sehat';
if ( $hp_status === 'ko' ) $hp_status_label = 'KO (0 HP)';
elseif ( $hp_status === 'critical' ) $hp_status_label = 'Kritis';
elseif ( $hp_status === 'warning' ) $hp_status_label = 'Rendah';

// Daily Quest summary for today
$today_ymd = current_time( 'Y-m-d' );
$table_dt  = $wpdb->prefix . 'sgd_tasks';
$dq_total  = 0;
$dq_done   = 0;
$recent_work = [];
if ( $is_logged_in && $wpdb->get_var( "SHOW TABLES LIKE '$table_dt'" ) === $table_dt ) {
    $dq_all = (array) $wpdb->get_results( $wpdb->prepare(
        "SELECT id, title, status, completed_time FROM `$table_dt`
         WHERE type = 'daily' AND (assigned_to = %d OR assigned_to = 0)
           AND (scheduled_date IS NULL OR scheduled_date = '0000-00-00' OR scheduled_date <= %s)",
        $user_id,
        $today_ymd
    ) );
    $dq_total = count( $dq_all );
    foreach ( $dq_all as $d ) {
        if ( $d->status === 'completed' ) $dq_done++;
    }
}

// Recent completed work history (To Do List + Daily Tasks)
$table_todo = $wpdb->prefix . 'sgd_todo_list';
if ( $is_logged_in && $wpdb->get_var( "SHOW TABLES LIKE '$table_todo'" ) === $table_todo ) {
    $done_todos = (array) $wpdb->get_results( $wpdb->prepare(
        "SELECT title, reward, completed_at FROM `$table_todo`
         WHERE status = 'closed' AND (completed_by = %d OR assigned_to = %d)
         ORDER BY completed_at DESC, id DESC LIMIT 6",
        $user_id,
        $user_id
    ) );
    foreach ( $done_todos as $dt_item ) {
        $recent_work[] = [
            'title' => $dt_item->title,
            'meta'  => ! empty( $dt_item->completed_at ) ? date_i18n( 'd M Y · H:i', strtotime( $dt_item->completed_at ) ) : 'Terverifikasi',
            'badge' => ( (int) $dt_item->reward > 0 ) ? '+' . number_format( (int) $dt_item->reward ) . ' Gems' : 'Selesai',
        ];
    }
}
?>

<div class="sgd-fig-profile-wrap">

    <!-- PAGE HEADER (FIGMA 61:1876 — PROFIL) -->
    <div class="sgd-fig-page-head" style="margin-bottom:0;">
        <div>
            <h1 class="sgd-fig-h1">Profil</h1>
            <p class="sgd-fig-sub">Ringkasan karakter, status HP, dan riwayat pekerjaan</p>
        </div>
        <span class="sgd-fig-pill is-neutral" title="Perubahan avatar sedang dikunci sementara">
            <?php echo $ico ? $ico( 'lock', 12 ) : '🔒'; ?> Avatar terkunci
        </span>
    </div>

    <!-- 1. KEMAJUAN KARAKTER CARD -->
    <section class="sgd-fig-level-card">
        <div class="sgd-fig-level-top">
            <div>
                <div class="sgd-fig-level-num">Level <?php echo (int) $xp_data['level']; ?></div>
                <div style="font-size:12.5px; color:var(--fig-muted); margin-top:2px;">
                    <?php echo esc_html( $display_name ); ?> &middot; <?php echo esc_html( $xp_data['title'] ); ?>
                </div>
            </div>
            <span class="sgd-fig-pill is-gold"><?php echo esc_html( $xp_data['faction'] ?: $job_class ); ?></span>
        </div>

        <div class="sgd-fig-xp-row">
            <span>XP karakter</span>
            <span class="sgd-fig-xp-pct"><?php echo (int) $xp_data['percent']; ?>%</span>
        </div>
        <div class="sgd-fig-xp-track">
            <div class="sgd-fig-xp-fill" style="width:<?php echo (int) $xp_data['percent']; ?>%;"></div>
        </div>
        <div style="font-size:12.5px; color:var(--fig-muted);">
            <?php echo number_format( (int) $xp_data['xp_in_level'], 0, ',', '.' ); ?> / <?php echo number_format( (int) $xp_data['xp_needed'], 0, ',', '.' ); ?> XP menuju Level <?php echo min( 60, (int) $xp_data['level'] + 1 ); ?>.
        </div>
    </section>

    <!-- 2. STATUS HP KARAKTER CARD + LOW HP REMINDER (PROFILE PAGE ONLY) -->
    <section class="sgd-fig-hp-card is-<?php echo esc_attr( $hp_status ); ?>" id="sgd-low-hp-warning-banner">
        <div class="sgd-fig-hp-top">
            <div class="sgd-fig-hp-val">HP <?php echo (int) $hp_cur; ?>/<?php echo (int) $hp_max; ?></div>
            <span class="sgd-fig-hp-tag"><?php echo esc_html( $hp_status_label ); ?></span>
        </div>
        <div style="width:100%; height:7px; border-radius:999px; background:rgba(36,41,35,0.1); overflow:hidden; margin:6px 0 8px;">
            <div style="width:<?php echo (int) $hp_pct; ?>%; height:100%; border-radius:999px; background:<?php echo $show_hp_alert ? '#B83D35' : '#194E3C'; ?>;"></div>
        </div>
        <p style="font-size:13px; margin:0; color:<?php echo $show_hp_alert ? 'var(--fig-red-ink)' : 'var(--fig-forest)'; ?>;">
            <?php if ( $hp_status === 'ko' ): ?>
                HP Anda habis karena tugas belum diselesaikan. Manager Anda telah menerima notifikasi — segera selesaikan tugas atau hubungi supervisor.
            <?php elseif ( $show_hp_alert ): ?>
                HP rendah. Segera selesaikan tugas aktif agar HP tidak terus berkurang, atau hubungi supervisor bila perlu.
            <?php else: ?>
                Kondisi HP sehat. Pertahankan penyelesaian tugas tepat waktu setiap hari.
            <?php endif; ?>
        </p>

        <?php if ( $show_hp_alert ):
            $hp_urgent_bundle = function_exists( 'sgd_get_user_urgent_hp_tasks' )
                ? sgd_get_user_urgent_hp_tasks( $user_id, 4 )
                : [ 'tasks' => [], 'total_unfinished' => 0, 'draining_count' => 0, 'total_daily_drain' => 0 ];
            $hp_urgent_tasks = (array) ( $hp_urgent_bundle['tasks'] ?? [] );
            $hp_daily_drain  = (int) ( $hp_urgent_bundle['total_daily_drain'] ?? 0 );
            if ( ! empty( $hp_urgent_tasks ) ):
        ?>
            <div style="margin-top:12px; padding-top:10px; border-top:1px solid rgba(144,52,47,0.18);">
                <div style="font-size:12px; font-weight:700; color:var(--fig-red-ink); margin-bottom:8px;">
                    Tugas prioritas untuk menghentikan pengurangan HP<?php echo $hp_daily_drain > 0 ? ' (-' . $hp_daily_drain . ' HP/hari)' : ''; ?>:
                </div>
                <div style="display:flex; flex-direction:column; gap:7px;">
                    <?php foreach ( $hp_urgent_tasks as $ut ): ?>
                        <a href="<?php echo esc_url( $ut['action_url'] ); ?>" style="display:flex; align-items:center; justify-content:space-between; gap:10px; background:#FFFFFF; border:1px solid #EBC3B8; border-radius:10px; padding:9px 11px; text-decoration:none; color:var(--fig-ink);">
                            <div style="min-width:0;">
                                <div style="font-size:13px; font-weight:700; color:var(--fig-ink);"><?php echo esc_html( wp_html_excerpt( $ut['title'], 64, '…' ) ); ?></div>
                                <div style="font-size:11.5px; color:var(--fig-muted);">Rank <?php echo esc_html( $ut['quest_rank'] ?? 'F' ); ?> &middot; -<?php echo (int) $ut['daily_damage']; ?> HP/hari</div>
                            </div>
                            <span style="font-size:12px; font-weight:700; color:var(--fig-forest); white-space:nowrap;">Kerjakan ›</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
        <?php endif; ?>
    </section>

    <!-- 3. TWO-COLUMN STAT TILES (SGD GEMS & STREAK) -->
    <div class="sgd-fig-two-col">
        <a href="<?php echo esc_url( sgd_get_portal_url( 'shop' ) ); ?>" class="sgd-fig-stat-tile" style="text-decoration:none;">
            <div class="sgd-fig-stat-lbl">SGD Gems</div>
            <div class="sgd-fig-stat-val is-gold"><?php echo number_format( (int) $user_diamonds, 0, ',', '.' ); ?></div>
        </a>
        <div class="sgd-fig-stat-tile">
            <div class="sgd-fig-stat-lbl">Streak</div>
            <div class="sgd-fig-stat-val"><?php echo (int) $streak_info['current']; ?> hari</div>
        </div>
    </div>

    <!-- 4. DAILY QUEST QUICK LINK CARD -->
    <a href="<?php echo esc_url( sgd_get_portal_url( 'task' ) ); ?>" class="sgd-fig-nav-card">
        <div>
            <div style="font-size:15px; font-weight:700; color:var(--fig-forest);">Daily Quest</div>
            <div style="font-size:12.5px; color:var(--fig-muted); margin-top:2px;">
                <?php echo (int) $dq_done; ?>/<?php echo (int) $dq_total; ?> terverifikasi hari ini
            </div>
        </div>
        <span style="color:var(--fig-forest);"><?php echo $ico ? $ico( 'chevron', 18 ) : '›'; ?></span>
    </a>

    <!-- 5. KOMPETENSI & PENCAPAIAN -->
    <section>
        <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
            <h2 class="sgd-fig-section-title">Kompetensi &amp; pencapaian</h2>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'achievements' ) ); ?>" class="sgd-fig-link-cta">
                Lihat semua <?php echo $ico ? $ico( 'chevron', 15 ) : '›'; ?>
            </a>
        </div>
        <div class="sgd-fig-card">
            <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; margin-bottom:10px;">
                <div>
                    <div class="sgd-fig-row-title"><?php echo (int) $xp_data['ach_count']; ?> Pencapaian Terbuka</div>
                    <div class="sgd-fig-row-sub">Total tugas selesai: <?php echo (int) ( $xp_data['daily_done'] + $xp_data['urgent_done'] + $char_rank_stats['total'] ); ?> pekerjaan</div>
                </div>
                <span class="sgd-fig-pill is-green"><?php echo esc_html( ucfirst( $active_rpg_class ) ); ?></span>
            </div>
            <?php if ( ! empty( $char_ranks_def ) ): ?>
                <div style="display:grid; grid-template-columns:repeat(7, minmax(0, 1fr)); gap:6px; padding-top:10px; border-top:1px solid var(--fig-border);">
                    <?php foreach ( $char_ranks_def as $rk => $rdata ):
                        $cnt = (int) ( $char_rank_stats['ranks'][ $rk ] ?? 0 );
                    ?>
                        <div style="background:var(--fig-surface-soft); border:1px solid var(--fig-border); border-radius:8px; padding:6px 2px; text-align:center;">
                            <div style="font-size:11px; font-weight:700; color:var(--fig-forest);"><?php echo esc_html( $rk ); ?></div>
                            <div style="font-size:13px; font-weight:700; color:var(--fig-ink); margin-top:2px;"><?php echo $cnt; ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- 6. RIWAYAT PEKERJAAN -->
    <section>
        <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">Riwayat pekerjaan</h2>
        <div class="sgd-fig-list-card">
            <?php if ( empty( $recent_work ) ): ?>
                <div class="sgd-fig-list-row">
                    <div>
                        <div class="sgd-fig-row-title">Belum ada riwayat pada profil ini</div>
                        <div class="sgd-fig-row-sub">Pekerjaan yang telah diverifikasi oleh supervisor akan tampil di sini.</div>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ( $recent_work as $rw ): ?>
                    <div class="sgd-fig-list-row">
                        <div style="min-width:0;">
                            <div class="sgd-fig-row-title"><?php echo esc_html( $rw['title'] ); ?></div>
                            <div class="sgd-fig-row-sub"><?php echo esc_html( $rw['meta'] ); ?></div>
                        </div>
                        <span class="sgd-fig-pill is-green"><?php echo esc_html( $rw['badge'] ); ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

</div>
