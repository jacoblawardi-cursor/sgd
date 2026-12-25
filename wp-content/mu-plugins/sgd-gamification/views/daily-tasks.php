<?php
if ( ! defined( 'ABSPATH' ) ) exit;

global $wpdb;
$table_tasks = $wpdb->prefix . 'sgd_tasks';
$current_user_id = get_current_user_id();
$is_admin = current_user_can( 'administrator' );
$can_assign_daily = function_exists( 'sgd_user_can_assign_daily_task' ) ? sgd_user_can_assign_daily_task( $current_user_id ) : $is_admin;
$assign_role_badge = $is_admin ? 'ADMINISTRATOR' : ( function_exists( 'sgd_get_user_role_tier' ) ? strtoupper( sgd_get_user_role_tier( $current_user_id ) ) : 'MANAGER' );
$all_users = get_users( [ 'orderby' => 'display_name', 'order' => 'ASC' ] );

// Filter: all vs personal (respect scheduled_date so future tasks appear automatically on their scheduled date)
$filter = sanitize_text_field( $_GET['filter'] ?? ( $can_assign_daily ? 'all' : 'mine' ) );
$today_ymd = current_time( 'Y-m-d' );
$req_date = isset( $_GET['sgd_date'] ) && function_exists( 'sgd_sanitize_scheduled_date' )
    ? sgd_sanitize_scheduled_date( $_GET['sgd_date'] )
    : null;
$view_date = $req_date ?: $today_ymd;
$view_ts = strtotime( $view_date );
$prev_date = date( 'Y-m-d', strtotime( '-1 day', $view_ts ) );
$next_date = date( 'Y-m-d', strtotime( '+1 day', $view_ts ) );
$is_viewing_today = ( $view_date === $today_ymd );
$can_verify_daily = function_exists( 'sgd_is_supervisor_or_above' ) ? sgd_is_supervisor_or_above( $current_user_id ) : $is_admin;

if ( $can_assign_daily && $filter === 'all' ) {
    $daily_tasks = $wpdb->get_results( "SELECT * FROM $table_tasks WHERE type = 'daily' ORDER BY status ASC, (scheduled_date IS NULL) ASC, scheduled_date ASC, id DESC" );
} elseif ( $filter === 'mine' ) {
    $daily_tasks = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM $table_tasks WHERE type = 'daily' AND (assigned_to = %d OR assigned_to = 0) AND (scheduled_date IS NULL OR scheduled_date = '0000-00-00' OR scheduled_date <= %s) ORDER BY (scheduled_date = %s) DESC, status ASC, id DESC",
        $current_user_id, $view_date, $view_date
    ) );
} else {
    $daily_tasks = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM $table_tasks WHERE type = 'daily' AND (scheduled_date IS NULL OR scheduled_date = '0000-00-00' OR scheduled_date <= %s) ORDER BY (scheduled_date = %s) DESC, status ASC, id DESC",
        $view_date, $view_date
    ) );
}

// Fetch assigned Kanban / Work Tasks that need to be worked on by the user on $view_date
$table_quest_tasks = $wpdb->prefix . 'sgd_quest_tasks';
$table_quest_teams = $wpdb->prefix . 'sgd_quest_teams';
$table_quest_att   = $wpdb->prefix . 'sgd_quest_attachments';

$raw_work_tasks = $wpdb->get_results(
    "SELECT t.*, tm.name AS team_name, tm.type AS team_type
     FROM $table_quest_tasks t
     LEFT JOIN $table_quest_teams tm ON t.team_id = tm.id
     WHERE t.column_name NOT IN ('Selesai', 'Batal')
     ORDER BY (t.verification_status = 'needs_revision') DESC, (t.scheduled_date = '{$view_date}') DESC, (t.deadline IS NULL OR t.deadline = '0000-00-00 00:00:00') ASC, t.deadline ASC, t.id DESC"
);

$assigned_work_tasks = [];
$submitted_work_tasks = [];
$upcoming_work_tasks = [];
foreach ( (array) $raw_work_tasks as $wt ) {
    if ( function_exists( 'sgd_hydrate_task_workflow_meta' ) ) {
        sgd_hydrate_task_workflow_meta( $wt );
    }
    $assigned_ids = array_filter( array_map( 'intval', explode( ',', $wt->assigned_members ?? '' ) ) );
    $is_assigned_to_user = $current_user_id && in_array( (int) $current_user_id, $assigned_ids, true );

    // Respect secret tasks
    if ( ! empty( $wt->is_secret ) && ! $is_admin && ! $is_assigned_to_user && (int) $wt->created_by !== (int) $current_user_id ) {
        continue;
    }

    // Filter by assigned user unless viewing 'all'
    if ( $filter === 'mine' && ! $is_assigned_to_user ) {
        continue;
    }
    // Even on 'all' for non-admins, only show tasks assigned to them or open team tasks assigned to someone
    if ( ! $is_admin && ! $is_assigned_to_user && $filter !== 'all' ) {
        continue;
    }

    $wt->att_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table_quest_att WHERE task_id = %d", $wt->id ) );
    $chk_decoded = json_decode( $wt->checklist ?? '[]', true );
    $wt->chk_items = is_array( $chk_decoded ) ? $chk_decoded : [];
    $wt->is_mine = $is_assigned_to_user;
    $wt->assignee_names = [];
    foreach ( $assigned_ids as $aid ) {
        $au = get_user_by( 'id', $aid );
        if ( $au ) $wt->assignee_names[] = $au->display_name;
    }

    $sched_ymd = ! empty( $wt->scheduled_date ) && $wt->scheduled_date !== '0000-00-00' ? $wt->scheduled_date : '';
    if ( $sched_ymd !== '' && $sched_ymd > $view_date ) {
        $upcoming_work_tasks[] = $wt;
        continue;
    }

    if ( $wt->column_name === 'Submitted' && empty( $wt->work_verified ) ) {
        $submitted_work_tasks[] = $wt;
        continue;
    }

    $assigned_work_tasks[] = $wt;
}

$active_daily_tasks    = [];
$submitted_daily_tasks = [];
foreach ( (array) $daily_tasks as $dt_row ) {
    if ( ( $dt_row->status ?? '' ) === 'submitted' ) {
        $submitted_daily_tasks[] = $dt_row;
    } else {
        $active_daily_tasks[] = $dt_row;
    }
}
$total_submitted_count = count( $submitted_work_tasks ) + count( $submitted_daily_tasks );
?>

<!-- ADMIN / DIREKTUR / MANAGER QUICK CREATOR FOR CUSTOM EMPLOYEE DAILY TASK -->
<?php if ( $can_assign_daily ): ?>
    <div class="sgd-admin-dispatch-box sgd-add-task-sgd-theme" style="background:var(--sgd-surface, #FFFFFF); border:1.5px solid var(--sgd-forest-border, #B8D4C8); border-left:4px solid var(--sgd-forest, #1F4E3D); border-radius:12px; padding:20px; margin-bottom:25px; box-shadow:0 4px 16px rgba(31,36,33,0.06);">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
            <div>
                <div style="font-size:11px; font-weight:800; color:var(--sgd-forest, #1F4E3D); letter-spacing:0.8px;">
                    📋 PENUGASAN TUGAS HARIAN
                </div>
                <h3 style="font-size:18px; font-weight:800; color:var(--sgd-charcoal, #1F2421); margin:2px 0 0 0;">
                    🎯 Tugaskan Tugas Harian ke Karyawan
                </h3>
            </div>
            <span style="font-size:11px; font-weight:800; padding:4px 10px; border-radius:999px; background:var(--sgd-forest-tint, #EAF3EF); border:1px solid var(--sgd-forest-border, #B8D4C8); color:var(--sgd-forest, #1F4E3D);">
                <?php echo esc_html( $assign_role_badge ); ?> MODE
            </span>
        </div>

        <details class="sgd-add-task-sgd-theme sgd-add-task-details-box" open>
            <summary style="font-size:12px; font-weight:800; color:var(--sgd-forest, #1F4E3D); cursor:pointer;">
                ➕ Buka / Tutup Form Tambah Tugas Harian
            </summary>

            <form method="post" style="margin-top:15px;">
                <input type="hidden" name="sgd_action" value="sgd_admin_save_task">
                <input type="hidden" name="task_type" value="daily">
                <input type="hidden" name="redirect_to" value="daily">

                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:15px;">
                    
                    <!-- TARGET EMPLOYEE SELECTOR -->
                    <div class="sgd-form-group">
                        <label class="sgd-form-label">🎯 Target Karyawan (Assignee) *</label>
                        <select name="assigned_to" class="sgd-form-select" required>
                            <option value="0">🌐 Terbuka untuk Semua Karyawan</option>
                            <?php foreach ( $all_users as $u ):
                                $u_tier = function_exists( 'sgd_get_user_role_tier' ) ? ucfirst( sgd_get_user_role_tier( $u->ID ) ) : 'Staff';
                            ?>
                                <option value="<?php echo (int) $u->ID; ?>">
                                    👤 <?php echo esc_html( $u->display_name . ' [' . $u_tier . ']' ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label">📅 Tanggal Dikerjakan (Work Date)</label>
                        <input type="date" name="scheduled_date" class="sgd-form-input" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label">Division / Category</label>
                        <input type="text" name="category" class="sgd-form-input" value="Custom Assignment" required>
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label">XP Reward (e.g. 200)</label>
                        <input type="number" name="reward_xp" class="sgd-form-input" value="200" required>
                    </div>
                </div>

                <div class="sgd-form-group">
                    <label class="sgd-form-label">Quest Title *</label>
                    <input type="text" name="title" class="sgd-form-input" placeholder="e.g. Audit Q3 Security Logs & Close Stale Pull Requests" required>
                </div>

                <?php if ( function_exists( 'sgd_render_pixel_icon_picker' ) ): ?>
                <div class="sgd-form-group">
                    <label class="sgd-form-label">🎨 16-Bit Quest / Avatar Icon (Chrono Trigger Style)</label>
                    <?php echo sgd_render_pixel_icon_picker( 'task_icon', '', 'daily-task-icon-picker', false ); ?>
                </div>
                <?php endif; ?>

                <div class="sgd-form-group">
                    <label class="sgd-form-label">Detailed Job Instructions & Proof Requirements *</label>
                    <textarea name="description" rows="2" class="sgd-form-textarea" placeholder="Detail the exact job this employee must execute. Remember: they will need to upload a photo proof upon finishing!" required></textarea>
                </div>

                <div class="sgd-form-group" style="display:flex; align-items:center; gap:8px;">
                    <input type="checkbox" name="is_recurring" id="daily_is_recurring" value="1" checked style="width:18px; height:18px; cursor:pointer;">
                    <label for="daily_is_recurring" style="color:var(--sgd-forest, #1F4E3D); font-size:12.5px; cursor:pointer; font-weight:700;">
                        🔄 Tugas Harian Berulang (Otomatis reset setiap tengah malam)
                    </label>
                </div>

                <button type="submit" class="sgd-btn sgd-btn-green">
                    🎯 Tugaskan Tugas Harian
                </button>
            </form>
        </details>
    </div>
<?php endif; ?>

<div class="sgd-section-header">
    <div>
        <h1 class="sgd-section-title">
            <span>📜</span> 
            <span class="sgd-theme-text-wow">Daily Assigned Tasks</span>
            <span class="sgd-theme-text-genshin">Daily Commissions (Katheryne's Guild)</span>
            <span class="sgd-theme-text-hearthstone">Tavern Quest Log & Innkeeper's Duties</span>
        </h1>
        <p style="color:#9cb3c9; font-size:13px; margin-top:4px;">
            <span class="sgd-theme-text-wow">Complete your assigned daily duties to level up your hero! Each completed daily task rewards <strong style="color:#ffd700;">+200 XP ⭐</strong> toward rank promotion.</span>
            <span class="sgd-theme-text-genshin">Ad Astra Abyssosque! Complete your Adventurers' Guild commissions across Teyvat to earn <strong style="color:#ffd700;">+200 Adventure EXP ⭐</strong>.</span>
            <span class="sgd-theme-text-hearthstone">Pull up a chair by the hearth! Complete your daily tavern duties to earn <strong style="color:#ffd700;">+200 Tavern XP ⭐</strong>.</span>
        </p>
    </div>
    
    <div class="sgd-section-controls" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
        <!-- DATE SWITCHER -->
        <div style="display:inline-flex; align-items:center; gap:4px; background:var(--sgd-surface); border:1.5px solid var(--sgd-border-strong); border-radius:8px; padding:3px 6px;">
            <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'daily', 'filter' => $filter, 'sgd_date' => $prev_date ], home_url( '/' ) ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue" style="padding:3px 7px; border:none; box-shadow:none;" title="Hari sebelumnya">◀</a>
            <input type="date" value="<?php echo esc_attr( $view_date ); ?>" onchange="if(this.value) window.location.href='<?php echo esc_js( add_query_arg( [ 'sgd_page' => 'daily', 'filter' => $filter ], home_url( '/' ) ) ); ?>&sgd_date=' + encodeURIComponent(this.value);" style="border:none; background:transparent; font-family:var(--sgd-font-sans); font-size:12px; font-weight:700; color:var(--sgd-charcoal); cursor:pointer;">
            <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'daily', 'filter' => $filter, 'sgd_date' => $next_date ], home_url( '/' ) ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue" style="padding:3px 7px; border:none; box-shadow:none;" title="Hari berikutnya">▶</a>
        </div>
        <?php if ( ! $is_viewing_today ): ?>
            <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'daily', 'filter' => $filter ], home_url( '/' ) ) ); ?>" class="sgd-pill sgd-pill-amber" style="text-decoration:none;">
                ↩️ Hari Ini
            </a>
        <?php endif; ?>

        <!-- FILTER PILLS -->
        <?php if ( is_user_logged_in() ): ?>
            <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'daily', 'filter' => 'mine', 'sgd_date' => $view_date ], home_url( '/' ) ) ); ?>" class="sgd-btn sgd-btn-sm <?php echo ( $filter === 'mine' ) ? 'sgd-btn-green' : 'sgd-btn-blue'; ?>">
                👤 Tugas Saya
            </a>
        <?php endif; ?>
        <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'daily', 'filter' => 'all', 'sgd_date' => $view_date ], home_url( '/' ) ) ); ?>" class="sgd-btn sgd-btn-sm <?php echo ( $filter === 'all' ) ? 'sgd-btn-green' : 'sgd-btn-blue'; ?>">
            🌐 Semua Tugas
        </a>

        <div class="sgd-reward-rate-pill" style="background:var(--sgd-gold-tint); border:1.5px solid var(--sgd-gold-border); padding:5px 12px; border-radius:8px;">
            <span style="font-size:10px; font-weight:700; color:#7D5D14;">APRESIASI:</span>
            <strong style="color:#6B4E0C; font-size:12px; margin-left:4px;">
                +200 XP ⭐
            </strong>
        </div>
    </div>
</div>

<!-- 16-BIT FIERY STREAK & CONSISTENCY MULTIPLIER TRACKER -->
<?php 
$page_streak = sgd_get_user_streak( $current_user_id );
?>
<div class="sgd-streak-tracker-board">
    <div class="sgd-streak-tracker-header">
        <div class="sgd-streak-tracker-left">
            <span class="sgd-streak-tracker-flame">🔥</span>
            <div>
                <div class="sgd-streak-tracker-sub">
                    <span class="sgd-theme-text-wow">DAILY QUEST CONSISTENCY MULTIPLIER</span>
                    <span class="sgd-theme-text-genshin">COMMISSION STREAK & CONSISTENCY MULTIPLIER</span>
                    <span class="sgd-theme-text-hearthstone">TAVERN WIN STREAK & MANA MULTIPLIER</span>
                </div>
                <h3 class="sgd-streak-tracker-title">
                    <?php if ( $page_streak['current'] > 0 ): ?>
                        🔥 <?php echo $page_streak['current']; ?>-Day Quest Streak Active! (+<?php echo $page_streak['bonus_percent']; ?>% Bonus)
                    <?php else: ?>
                        🔥 Start Your Daily Streak Today!
                    <?php endif; ?>
                </h3>
            </div>
        </div>
        <div class="sgd-streak-tracker-right">
            <?php if ( $page_streak['is_active_today'] ): ?>
                <span class="sgd-streak-status-pill status-secured">✅ Today's Quest Done! Streak Secured.</span>
            <?php else: ?>
                <span class="sgd-streak-status-pill status-pending">⏳ Complete a daily task today to extend streak!</span>
            <?php endif; ?>
        </div>
    </div>

    <!-- 5-STEP STREAK MILESTONES -->
    <div class="sgd-streak-milestones">
        <?php 
        $milestones = [
            1 => [ 'label' => 'Day 1', 'bonus' => 'Base (+200 XP ⭐)', 'desc' => 'Ignite Flame' ],
            2 => [ 'label' => 'Day 2', 'bonus' => '+10% Bonus (+220 XP ⭐)', 'desc' => 'Kindle' ],
            3 => [ 'label' => 'Day 3', 'bonus' => '+20% Bonus (+240 XP ⭐)', 'desc' => 'Blaze' ],
            4 => [ 'label' => 'Day 4', 'bonus' => '+30% Bonus (+260 XP ⭐)', 'desc' => 'Inferno' ],
            5 => [ 'label' => 'Day 5+', 'bonus' => '+50% Bonus (+300 XP ⭐)', 'desc' => '🔥 MAX FIRE' ],
        ];
        foreach ( $milestones as $step => $m ): 
            $is_active_step = ( $page_streak['current'] >= $step );
            $is_current_step = ( $page_streak['current'] == $step || ( $step == 5 && $page_streak['current'] >= 5 ) );
        ?>
            <div class="sgd-milestone-step <?php echo $is_active_step ? 'step-active' : ''; ?> <?php echo $is_current_step ? 'step-current' : ''; ?>">
                <div class="sgd-step-badge"><?php echo ( $step == 5 ) ? '🔥' : ( $is_active_step ? '★' : '☆' ); ?></div>
                <div class="sgd-step-label"><?php echo esc_html( $m['label'] ); ?></div>
                <div class="sgd-step-bonus"><?php echo esc_html( $m['bonus'] ); ?></div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- ASSIGNED WORK / KANBAN TASKS DUE TO BE WORKED ON -->
<div style="margin-bottom:24px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:12px;">
        <h2 style="font-size:16px; font-weight:800; color:var(--sgd-charcoal); margin:0; display:flex; align-items:center; gap:8px;">
            <span>🎯 Tugas Proyek & Kanban Yang Ditugaskan</span>
            <span class="sgd-pill sgd-pill-forest"><?php echo count( $assigned_work_tasks ); ?> Aktif</span>
        </h2>
        <a href="<?php echo esc_url( sgd_get_portal_url( 'quests' ) ); ?>" style="font-size:12px; font-weight:700; color:var(--sgd-forest); text-decoration:none;">
            Buka Papan Kanban ➔
        </a>
    </div>

    <?php if ( empty( $assigned_work_tasks ) ): ?>
        <div class="sgd-empty-state" style="margin-bottom:14px;">
            ✅ Tidak ada tugas proyek/Kanban yang perlu dikerjakan pada tanggal <strong><?php echo esc_html( date( 'd M Y', $view_ts ) ); ?></strong>.
        </div>
    <?php else: ?>
        <div class="sgd-task-grid" style="margin-top:0;">
            <?php foreach ( $assigned_work_tasks as $wt ):
                $wt_submitted = ( $wt->column_name === 'Submitted' && empty( $wt->work_verified ) );
                $wt_blocked   = ( $wt->column_name === 'Blocked' || ! empty( $wt->is_blocked ) );
                $wt_revision  = ( ( $wt->verification_status ?? '' ) === 'needs_revision' );
                $wt_verified  = ! empty( $wt->work_verified );
                $wt_open_dep  = ( ! empty( $wt->has_open_dependency ) && ( $wt->dependency_status ?? '' ) === 'open' );
                $wt_has_sched = ( ! empty( $wt->scheduled_date ) && $wt->scheduled_date !== '0000-00-00' );
                $wt_has_dl    = ( ! empty( $wt->deadline ) && $wt->deadline !== '0000-00-00 00:00:00' );
                $wt_dl_ts     = $wt_has_dl ? strtotime( $wt->deadline ) : null;
                $wt_overdue   = $wt_dl_ts && ( $wt_dl_ts < current_time( 'timestamp' ) );
                $wt_rank      = function_exists( 'sgd_normalize_quest_rank' ) ? sgd_normalize_quest_rank( $wt->quest_level ?? 'F' ) : 'F';
                $wt_pen_info  = function_exists( 'sgd_get_task_daily_penalty_info' )
                    ? sgd_get_task_daily_penalty_info( $wt, $wt->is_mine ? $current_user_id : 0 )
                    : [ 'daily_damage' => 5, 'is_draining_daily' => false, 'days_penalized' => 0 ];
                $wt_daily_pen = (int) ( $wt_pen_info['daily_damage'] ?? 5 );
                $wt_draining  = ! $wt_submitted && ! $wt_verified && ! empty( $wt_pen_info['is_draining_daily'] );
                $wt_days_pen  = (int) ( $wt_pen_info['days_penalized'] ?? 0 );
                $wt_chk_total = count( $wt->chk_items );
                $wt_chk_done  = count( array_filter( $wt->chk_items, fn( $c ) => ! empty( $c['completed'] ) ) );
                $wt_kanban_url = add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $wt->team_id, 'open_task' => $wt->id ], home_url( '/' ) );
            ?>
                <div class="sgd-quest-card <?php echo $wt_overdue ? 'urgent-border' : ''; ?>" style="<?php echo $wt->is_mine ? 'border-left:4px solid var(--sgd-forest) !important;' : ''; ?>">
                    <div class="sgd-quest-top">
                        <div class="sgd-quest-header-left" style="flex:1;">
                            <div style="flex:1;">
                                <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-bottom:6px;">
                                    <span class="sgd-pill sgd-pill-charcoal">🏢 <?php echo esc_html( $wt->team_name ?: 'Kanban' ); ?></span>
                                    <?php if ( $wt_revision ): ?>
                                        <span class="sgd-pill sgd-pill-amber">↩️ Needs Revision</span>
                                    <?php elseif ( $wt_submitted ): ?>
                                        <span class="sgd-pill sgd-pill-amber">📤 Submitted · Menunggu Verifikasi</span>
                                    <?php elseif ( $wt_blocked ): ?>
                                        <span class="sgd-pill sgd-pill-amber">🚧 Blocked</span>
                                    <?php else: ?>
                                        <span class="sgd-pill sgd-pill-forest"><?php echo esc_html( $wt->column_name ); ?></span>
                                    <?php endif; ?>
                                    <?php if ( $wt_verified ): ?>
                                        <span class="sgd-pill sgd-pill-forest">✓ Kerja Teknisi Terverifikasi</span>
                                    <?php endif; ?>
                                    <?php if ( $wt->is_mine ): ?>
                                        <span class="sgd-pill sgd-pill-forest">👤 Ditugaskan ke Anda</span>
                                    <?php elseif ( ! empty( $wt->assignee_names ) ): ?>
                                        <span class="sgd-pill sgd-pill-charcoal">👤 <?php echo esc_html( implode( ', ', $wt->assignee_names ) ); ?></span>
                                    <?php endif; ?>
                                    <?php if ( $wt_draining ): ?>
                                        <span class="sgd-pill" style="background:#fee2e2; color:#991b1b; border:1px solid #ef4444; font-weight:800;" title="Tugas Rank <?php echo esc_attr( $wt_rank ); ?> belum selesai — HP berkurang -<?php echo $wt_daily_pen; ?> setiap hari sampai diselesaikan!">
                                            👹 Rank <?php echo esc_html( $wt_rank ); ?> · -<?php echo $wt_daily_pen; ?> HP/hari<?php echo $wt_days_pen > 0 ? ' (Hari ke-' . $wt_days_pen . ')' : ''; ?>
                                        </span>
                                    <?php elseif ( ! $wt_submitted && ! $wt_verified ): ?>
                                        <span class="sgd-pill sgd-pill-charcoal" title="Penalti HP harian jika tugas Rank <?php echo esc_attr( $wt_rank ); ?> tidak diselesaikan: -<?php echo $wt_daily_pen; ?> HP/hari">
                                            ⚔️ Rank <?php echo esc_html( $wt_rank ); ?> · 💔 -<?php echo $wt_daily_pen; ?> HP/hari
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <h3 class="sgd-quest-title">
                                    <a href="<?php echo esc_url( $wt_kanban_url ); ?>" style="color:inherit; text-decoration:none;">
                                        <?php echo esc_html( $wt->title ); ?>
                                    </a>
                                </h3>
                            </div>
                        </div>
                        <div class="sgd-quest-reward-box">
                            <span>APRESIASI</span>
                            <span class="sgd-quest-reward-num">+<?php echo (int) ( $wt->reward_xp ?: 200 ); ?> XP ⭐</span>
                        </div>
                    </div>

                    <!-- Work Date & Deadline Strip -->
                    <div class="sgd-card-schedule-box" style="margin-top:0;">
                        <div class="sgd-card-sched-row <?php echo $wt_has_sched ? 'tone-forest' : 'tone-empty'; ?>">
                            <span class="sgd-sched-lbl">📅 Kerjakan:</span>
                            <strong class="sgd-sched-val"><?php echo $wt_has_sched ? esc_html( date( 'd M Y', strtotime( $wt->scheduled_date ) ) ) : 'Aktif Sekarang'; ?></strong>
                            <?php if ( $wt_has_sched && $wt->scheduled_date === $view_date ): ?>
                                <span class="sgd-sched-tag">Dijadwalkan Tanggal Ini</span>
                            <?php endif; ?>
                        </div>
                        <?php if ( $wt_has_dl ): ?>
                            <div class="sgd-card-sched-row <?php echo $wt_overdue ? 'tone-red' : 'tone-amber'; ?>">
                                <span class="sgd-sched-lbl">⏰ Deadline:</span>
                                <strong class="sgd-sched-val"><?php echo esc_html( date( 'd M Y, H:i', $wt_dl_ts ) ); ?></strong>
                                <span class="sgd-sched-tag"><?php echo $wt_overdue ? 'Lewat Tenggat' : 'Tenggat Aktif'; ?></span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ( ! empty( $wt->description ) ): ?>
                        <div class="sgd-quest-desc" style="margin-bottom:10px;">
                            <?php echo wp_kses_post( wp_trim_words( wp_strip_all_tags( $wt->description ), 30 ) ); ?>
                        </div>
                    <?php endif; ?>

                    <?php if ( $wt_revision && ! empty( $wt->verification_notes ) ): ?>
                        <div class="sgd-work-item-callout callout-amber" style="margin-bottom:10px;">
                            <strong style="display:block; margin-bottom:2px;">Catatan Supervisor<?php echo ! empty( $wt->verified_by_name ) ? ' (' . esc_html( $wt->verified_by_name ) . ')' : ''; ?></strong>
                            <?php echo esc_html( $wt->verification_notes ); ?>
                        </div>
                    <?php endif; ?>

                    <?php if ( $wt_blocked || $wt_open_dep ): ?>
                        <div class="sgd-work-item-callout callout-amber" style="margin-bottom:10px;">
                            <div><strong>🚧 Alasan Blokir / Dependensi:</strong> <?php echo esc_html( $wt->blocker_reason ?: $wt->dependency_note ?: 'Menunggu tindak lanjut' ); ?></div>
                            <div><strong>👤 PIC / Owner:</strong> <?php echo esc_html( $wt->blocker_owner_name ?: $wt->dependency_owner_name ?: 'Koordinator' ); ?></div>
                        </div>
                    <?php endif; ?>

                    <?php if ( $wt_chk_total > 0 ): ?>
                        <div style="background:var(--sgd-ivory); border:1px solid var(--sgd-border); border-radius:8px; padding:8px 12px; margin-bottom:12px;">
                            <div style="font-size:11.5px; font-weight:700; color:var(--sgd-charcoal); margin-bottom:5px;">
                                ☑️ Checklist Verifikasi (<?php echo $wt_chk_done; ?>/<?php echo $wt_chk_total; ?> selesai)
                            </div>
                            <ul style="margin:0; padding-left:18px; font-size:12px; color:var(--sgd-text-muted); display:flex; flex-direction:column; gap:2px;">
                                <?php foreach ( $wt->chk_items as $ci ): ?>
                                    <li style="<?php echo ! empty( $ci['completed'] ) ? 'text-decoration:line-through; color:var(--sgd-forest);' : ''; ?>">
                                        <?php echo ! empty( $ci['completed'] ) ? '✅ ' : '⬜ '; ?><?php echo esc_html( $ci['text'] ?? '' ); ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <div class="sgd-quest-actions">
                        <?php if ( $wt_submitted ): ?>
                            <span class="sgd-pill sgd-pill-amber">📤 Submitted · Menunggu Verifikasi</span>
                            <?php if ( $can_verify_daily ): ?>
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="sgd_action" value="sgd_verify_quest_work">
                                    <input type="hidden" name="task_id" value="<?php echo (int) $wt->id; ?>">
                                    <input type="hidden" name="verify_mode" value="verify_and_close">
                                    <input type="hidden" name="auto_check_checklist" value="1">
                                    <input type="hidden" name="redirect_to" value="daily">
                                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">✅ Verifikasi & Selesaikan</button>
                                </form>
                                <form method="post" style="display:inline-flex; gap:6px; align-items:center; flex-wrap:wrap;">
                                    <input type="hidden" name="sgd_action" value="sgd_request_quest_revision">
                                    <input type="hidden" name="task_id" value="<?php echo (int) $wt->id; ?>">
                                    <input type="hidden" name="redirect_to" value="daily">
                                    <input type="text" name="revision_notes" class="sgd-form-input" placeholder="Catatan revisi..." style="padding:5px 8px; font-size:11px; width:160px;" required>
                                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-amber-soft">↩️ Minta Revisi</button>
                                </form>
                            <?php endif; ?>
                        <?php elseif ( ! $wt_blocked && ( $wt->is_mine || $is_admin ) ): ?>
                            <button type="button"
                                    class="sgd-btn sgd-btn-green"
                                    onclick="document.getElementById('sgd-qsub-task-id').value='<?php echo (int) $wt->id; ?>'; document.getElementById('sgd-qsub-task-title').textContent='<?php echo esc_js( $wt->title ); ?>'; document.getElementById('sgd-kanban-submit-modal').classList.add('open');">
                                <?php echo $wt_revision ? '📤 Perbaiki & Submit Ulang (Foto Bukti)' : '📤 Submit Pekerjaan (Unggah Foto Bukti)'; ?>
                            </button>
                        <?php endif; ?>
                        <a href="<?php echo esc_url( $wt_kanban_url ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">
                            🎯 Buka Detail & Checklist ➔
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ( ! empty( $upcoming_work_tasks ) ):
        usort( $upcoming_work_tasks, fn( $a, $b ) => strcmp( $a->scheduled_date, $b->scheduled_date ) );
    ?>
        <details class="sgd-work-panel" style="margin-top:12px;">
            <summary class="sgd-work-panel-header" style="cursor:pointer; list-style:none;">
                <span class="sgd-work-panel-title">📅 Tugas Terjadwal Mendatang (Akan Muncul Otomatis pada Tanggalnya)</span>
                <span class="sgd-pill sgd-pill-charcoal"><?php echo count( $upcoming_work_tasks ); ?> Terjadwal</span>
            </summary>
            <div class="sgd-work-panel-body">
                <?php foreach ( $upcoming_work_tasks as $upw ): ?>
                    <div class="sgd-work-item">
                        <div class="sgd-work-item-top">
                            <span class="sgd-work-item-title"><?php echo esc_html( $upw->title ); ?></span>
                            <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'daily', 'filter' => $filter, 'sgd_date' => $upw->scheduled_date ], home_url( '/' ) ) ); ?>" class="sgd-pill sgd-pill-forest" style="text-decoration:none;">
                                📅 <?php echo esc_html( date( 'd M Y', strtotime( $upw->scheduled_date ) ) ); ?> ➔
                            </a>
                        </div>
                        <div class="sgd-work-item-meta">
                            <span>🏢 <?php echo esc_html( $upw->team_name ?: 'Kanban' ); ?></span>
                            <?php if ( ! empty( $upw->assignee_names ) ): ?>
                                <span>• 👤 <?php echo esc_html( implode( ', ', $upw->assignee_names ) ); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </details>
    <?php endif; ?>
</div>

<!-- SUBMIT MODAL FOR ASSIGNED KANBAN WORK TASKS DIRECTLY FROM TUGAS HARIAN -->
<div class="sgd-modal-backdrop" id="sgd-kanban-submit-modal" onclick="if(event.target===this) this.classList.remove('open');">
    <div class="sgd-modal-box" style="max-width:520px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title">📤 Submit Pekerjaan (Menunggu Verifikasi)</h3>
            <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-kanban-submit-modal').classList.remove('open');">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="sgd_action" value="sgd_submit_quest_task">
            <input type="hidden" name="task_id" id="sgd-qsub-task-id" value="0">
            <input type="hidden" name="redirect_to" value="daily">
            <div class="sgd-modal-body">
                <div class="sgd-submit-summary-card">
                    <div style="font-size:11px; font-weight:700; text-transform:uppercase; color:var(--sgd-amber);">PEKERJAAN YANG DISUBMIT:</div>
                    <div id="sgd-qsub-task-title" style="font-size:15px; font-weight:700; margin-top:3px;">Judul Tugas</div>
                    <div style="font-size:11.5px; color:var(--sgd-text-muted); margin-top:4px;">
                        ℹ️ Status akan berubah menjadi <strong>Submitted</strong> (menunggu verifikasi supervisor — belum dihitung selesai).
                    </div>
                </div>
                <?php $is_teknisi_daily = ( function_exists( 'sgd_get_user_role_tier' ) ? sgd_get_user_role_tier( $current_user_id ) : 'teknisi' ) === 'teknisi'; ?>
                <div class="sgd-form-group">
                    <label class="sgd-form-label" for="sgd-qsub-photo">
                        📷 Foto Bukti Pengerjaan <?php echo $is_teknisi_daily ? '<span style="color:#dc2626;">* (Wajib untuk Teknisi — akan diperiksa Manager)</span>' : '(Opsional / Dianjurkan)'; ?>
                    </label>
                    <input type="file" name="evidence_photo" id="sgd-qsub-photo" class="sgd-form-input" accept="image/*" <?php echo $is_teknisi_daily ? 'required' : ''; ?>>
                </div>
                <div class="sgd-form-group">
                    <label class="sgd-form-label" for="sgd-qsub-notes">📝 Catatan Hasil Pekerjaan</label>
                    <textarea name="submission_notes" id="sgd-qsub-notes" rows="3" class="sgd-form-textarea" placeholder="Jelaskan pekerjaan yang sudah dilakukan atau kondisi lapangan..." required></textarea>
                </div>
                <div style="display:flex; justify-content:flex-end; gap:8px;">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" onclick="document.getElementById('sgd-kanban-submit-modal').classList.remove('open');">Batal</button>
                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">📤 Kirim untuk Verifikasi (Submit)</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- RECURRING / BULLETIN DAILY TASKS SECTION -->
<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin:20px 0 10px 0;">
    <h2 style="font-size:16px; font-weight:800; color:var(--sgd-charcoal); margin:0; display:flex; align-items:center; gap:8px;">
        <span>📜 Tugas Rutin Harian</span>
        <span class="sgd-pill sgd-pill-charcoal"><?php echo count( $active_daily_tasks ); ?> Item</span>
    </h2>
</div>

<div class="sgd-task-grid">
    <?php if ( empty( $active_daily_tasks ) ): ?>
        <div style="background:#141724; border:2px dashed #444; padding:35px; text-align:center; border-radius:8px;">
            <p style="color:#888; font-size:16px;">All daily tasks have been vanquished! Rest at the inn or check back tomorrow.</p>
        </div>
    <?php else: ?>
        <?php foreach ( $active_daily_tasks as $task ): 
            $is_completed = ( $task->status === 'completed' );
            $is_submitted = ( $task->status === 'submitted' );
            $is_needs_revision = ( $task->status === 'needs_revision' );
            $can_verify_daily = function_exists( 'sgd_is_supervisor_or_above' ) ? sgd_is_supervisor_or_above( $current_user_id ) : $is_admin;
            $reward_xp = ! empty( $task->reward_xp ) ? (int) $task->reward_xp : ( ! empty( $task->reward_diamonds ) ? (int) $task->reward_diamonds : 200 );
            $is_assigned = ( $task->assigned_to > 0 );
            $assigned_user = $is_assigned ? get_user_by( 'id', $task->assigned_to ) : null;
            $is_assigned_to_me = ( $is_assigned && $task->assigned_to == $current_user_id );
            $can_work_on_it = ( ! $is_assigned || $is_assigned_to_me || $is_admin );
            $is_promo = ( isset( $task->category ) && $task->category === 'Promotion Evaluation' );
        ?>
            <div class="sgd-quest-card <?php echo $is_completed ? 'completed-border' : ''; ?> <?php echo $is_promo ? 'sgd-promo-trial-card' : ''; ?>" style="<?php echo $is_assigned_to_me ? 'border:3px solid #8e44ad; box-shadow:0 0 15px rgba(142,68,173,0.3);' : ''; ?>">
                <div class="sgd-quest-top">
                    <div class="sgd-quest-header-left">
                        <?php
                        $saved_icon = ( ! empty( $task->icon ) && function_exists( 'sgd_sanitize_quest_icon' ) ) ? sgd_sanitize_quest_icon( $task->icon ) : '';
                        $display_icon = $saved_icon !== '' ? $saved_icon : ( $is_promo ? 'star_medal' : 'scroll' );
                        ?>
                        <?php if ( function_exists( 'sgd_render_pixel_quest_icon' ) ): ?>
                            <span class="sgd-task-pixel-icon-badge <?php echo $is_completed ? 'is-completed' : ''; ?> <?php echo $is_admin ? 'sgd-task-icon-editable' : ''; ?>"
                                  <?php if ( $is_admin ): ?>onclick="var d=document.getElementById('daily-icon-edit-<?php echo (int) $task->id; ?>'); if(d){ d.open = !d.open; }" title="Klik untuk ganti Ikon 16-Bit (Admin)"<?php endif; ?>>
                                <?php echo sgd_render_pixel_quest_icon( $display_icon, 46 ); ?>
                                <?php if ( $is_completed ): ?>
                                    <span class="sgd-task-pixel-done-tick" title="Completed">✓</span>
                                <?php endif; ?>
                            </span>
                        <?php else: ?>
                            <span class="sgd-quest-exclamation"><?php echo $is_completed ? '✅' : ( $is_promo ? '👑' : '❗' ); ?></span>
                        <?php endif; ?>
                        <div>
                            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                                <?php if ( $is_promo ): ?>
                                    <span class="sgd-quest-type-tag" style="background:#ffd700; color:#000; font-weight:bold;">👑 LEVEL 30 PROMOTION TRIAL</span>
                                <?php else: ?>
                                    <span class="sgd-quest-type-tag sgd-tag-daily">📜 Daily Duty</span>
                                <?php endif; ?>
                                <?php if ( ! empty( $task->is_recurring ) ): ?>
                                    <span class="sgd-status-badge" style="background:#1b3a24; border:1px solid #2ecc71; color:#2ecc71; font-size:7px;">🔄 Recurring Daily</span>
                                <?php endif; ?>
                                <?php if ( ! empty( $task->scheduled_date ) && $task->scheduled_date !== '0000-00-00' ):
                                    $is_fut_dt = ( $task->scheduled_date > $today_ymd );
                                ?>
                                    <span class="sgd-pill <?php echo $is_fut_dt ? 'sgd-pill-amber' : 'sgd-pill-forest'; ?>">
                                        📅 <?php echo $is_fut_dt ? 'Terjadwal: ' : 'Kerjakan: '; ?><?php echo esc_html( date( 'd M Y', strtotime( $task->scheduled_date ) ) ); ?>
                                    </span>
                                <?php endif; ?>
                                
                                <!-- ASSIGNMENT BADGE -->
                                <?php if ( $is_assigned ): ?>
                                    <?php if ( $is_assigned_to_me ): ?>
                                        <span class="sgd-status-badge" style="background:#8e44ad; color:#fff; animation:pulse-urgent 1.5s infinite;">
                                            ⭐ DIRECTED SPECIFICALLY TO YOU
                                        </span>
                                    <?php else: ?>
                                        <span class="sgd-status-badge" style="background:#5c3570; color:#eee;">
                                            🎯 ASSIGNED TO: <?php echo $assigned_user ? esc_html($assigned_user->display_name) : 'Employee #' . $task->assigned_to; ?>
                                        </span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="sgd-status-badge" style="background:#2c3e50; color:#bdc3c7;">
                                        🌐 OPEN TO ALL HEROES
                                    </span>
                                <?php endif; ?>
                            </div>

                            <h3 class="sgd-quest-title"><?php echo esc_html( $task->title ); ?></h3>
                            <div style="font-size:12px; color:#5c4827; margin-top:3px;">
                                Division: <strong><?php echo esc_html( $task->category ); ?></strong>
                            </div>
                        </div>
                    </div>
                    <div class="sgd-quest-reward-box">
                        <span>REWARD</span>
                        <span class="sgd-quest-reward-num">+<?php echo $reward_xp; ?> XP ⭐</span>
                    </div>
                </div>

                <?php if ( $is_admin && function_exists( 'sgd_render_pixel_icon_picker' ) ): ?>
                    <details class="sgd-inline-icon-edit-drawer" id="daily-icon-edit-<?php echo (int) $task->id; ?>">
                        <summary class="sgd-inline-icon-edit-summary">🎨 Change 16-Bit Icon (Admin)</summary>
                        <form method="post" class="sgd-inline-icon-edit-form">
                            <input type="hidden" name="sgd_action" value="sgd_admin_update_task_icon">
                            <input type="hidden" name="task_id" value="<?php echo (int) $task->id; ?>">
                            <input type="hidden" name="redirect_to" value="daily">
                            <?php echo sgd_render_pixel_icon_picker( 'task_icon', $saved_icon, 'daily-card-icon-picker-' . (int) $task->id, true ); ?>
                            <div style="margin-top:8px; display:flex; justify-content:flex-end;">
                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-gold">💾 Save 16-Bit Icon</button>
                            </div>
                        </form>
                    </details>
                <?php endif; ?>

                <div class="sgd-quest-desc">
                    <?php echo nl2br( esc_html( $task->description ) ); ?>
                    <?php if ( ! empty( $task->external_url ) ): ?>
                        <div style="margin-top:10px;">
                            <a href="<?php echo esc_url( $task->external_url ); ?>" target="_blank" class="sgd-btn sgd-btn-sm sgd-btn-purple" style="font-size:8px; padding:3px 10px; display:inline-flex; align-items:center; gap:5px; text-decoration:none;">
                                🔗 Buka Tautan Tugas ↗
                            </a>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- SOS / Help Request Notification -->
                <?php if ( $task->help_status === 'requested' ): ?>
                    <?php 
                    $help_user = get_user_by( 'id', $task->need_help_by );
                    $help_name = $help_user ? $help_user->display_name : 'An employee';
                    ?>
                    <div class="sgd-help-alert-box" style="display:flex; flex-direction:column; gap:8px;">
                        <div style="display:flex; align-items:center; gap:8px;">
                            <span>🚨</span>
                            <span><strong>SOS HELP CALL ACTIVE:</strong> <span style="text-decoration:underline;"><?php echo esc_html( $help_name ); ?></span> requested help at <?php echo esc_html( $task->need_help_time ); ?>!</span>
                        </div>
                        <?php if ( ! empty( $task->help_notes ) ): ?>
                            <div style="font-size:12px; font-style:italic; color:#5a141a; background:rgba(0,0,0,0.05); padding:4px 8px; border-radius:4px;">
                                Blocker note: "<?php echo esc_html( $task->help_notes ); ?>"
                            </div>
                        <?php endif; ?>

                        <!-- ADMIN INSTANT DISPATCH ACTION -->
                        <?php if ( $is_admin ): ?>
                            <form method="post" style="display:flex; gap:8px; align-items:center; margin-top:4px; flex-wrap:wrap;">
                                <input type="hidden" name="sgd_action" value="sgd_admin_dispatch_help">
                                <input type="hidden" name="task_id" value="<?php echo $task->id; ?>">
                                <input type="hidden" name="redirect_to" value="daily">
                                <input type="text" name="dispatch_notes" placeholder="e.g. Senior engineer dispatched to assist" class="sgd-form-input" style="padding:4px 8px; font-size:11px; width:100%; max-width:260px; flex:1; min-width:160px; background:#fff; color:#000;" required>
                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">
                                    🛡️ Dispatch Help to <?php echo esc_html( $help_name ); ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php elseif ( $task->help_status === 'dispatched' ): ?>
                    <div class="sgd-help-dispatched-box">
                        <span>🛡️</span>
                        <span><strong>HELP DISPATCHED:</strong> <?php echo esc_html( $task->help_notes ? $task->help_notes : 'Reinforcements are en route to assist you!' ); ?></span>
                    </div>
                <?php endif; ?>

                <!-- Photo Proof Preview if Completed or Submitted -->
                <?php if ( ( $is_completed || $is_submitted ) && ! empty( $task->proof_image_url ) ): ?>
                    <div class="sgd-proof-preview">
                        <a href="<?php echo esc_url( $task->proof_image_url ); ?>" target="_blank" title="Klik untuk melihat foto bukti penuh">
                            <img src="<?php echo esc_url( $task->proof_image_url ); ?>" alt="Proof" class="sgd-proof-thumb">
                        </a>
                        <div>
                            <div style="font-size:11px; font-weight:800; color:<?php echo $is_completed ? 'var(--sgd-forest, #27ae60)' : 'var(--sgd-amber, #B4690E)'; ?>;">
                                <?php echo $is_completed ? '✅ VERIFIED PROOF OF WORK' : '📤 SUBMITTED — MENUNGGU VERIFIKASI SUPERVISOR'; ?>
                            </div>
                            <div style="font-size:12px; color:var(--sgd-text-muted, #443322); margin-top:2px;">
                                Dikirim oleh <strong><?php 
                                    $cuser = get_user_by( 'id', $task->completed_by );
                                    echo $cuser ? esc_html( $cuser->display_name ) : 'Teknisi';
                                ?></strong> pada <?php echo esc_html( $task->completed_time ); ?>
                            </div>
                            <?php if ( ! empty( $task->proof_notes ) ): ?>
                                <div style="font-style:italic; font-size:12px; margin-top:3px; color:var(--sgd-charcoal, #332211);">
                                    "<?php echo esc_html( $task->proof_notes ); ?>"
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ( $is_needs_revision && ! empty( $task->verification_notes ) ): ?>
                    <div class="sgd-work-item-callout callout-amber" style="margin-bottom:12px;">
                        <strong style="display:block; margin-bottom:2px;">Catatan Supervisor</strong>
                        <?php echo esc_html( $task->verification_notes ); ?>
                    </div>
                <?php endif; ?>

                <!-- Action Buttons: Submit, Verify/Revise, Need Help -->
                <div class="sgd-quest-actions">
                    <?php if ( $is_completed ): ?>
                        <span class="sgd-pill sgd-pill-forest">✅ VERIFIED & SELESAI (+<?php echo $reward_xp; ?> XP)</span>
                    <?php elseif ( $is_submitted ): ?>
                        <span class="sgd-pill sgd-pill-amber">📤 SUBMITTED · MENUNGGU VERIFIKASI</span>
                        <?php if ( $can_verify_daily ): ?>
                            <form method="post" style="display:inline;">
                                <input type="hidden" name="sgd_action" value="sgd_verify_daily_task">
                                <input type="hidden" name="task_id" value="<?php echo (int) $task->id; ?>">
                                <input type="hidden" name="redirect_to" value="daily">
                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">✅ Verifikasi & Selesaikan</button>
                            </form>
                            <form method="post" style="display:inline-flex; gap:6px; align-items:center; flex-wrap:wrap;">
                                <input type="hidden" name="sgd_action" value="sgd_revise_daily_task">
                                <input type="hidden" name="task_id" value="<?php echo (int) $task->id; ?>">
                                <input type="hidden" name="redirect_to" value="daily">
                                <input type="text" name="revision_notes" class="sgd-form-input" placeholder="Catatan revisi..." style="padding:5px 8px; font-size:11px; width:170px;" required>
                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-amber-soft">↩️ Minta Revisi</button>
                            </form>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php if ( $can_work_on_it ): ?>
                            <!-- SUBMIT WORK (PHOTO PROOF UPLOAD -> SUBMITTED) -->
                            <button type="button" 
                                    class="sgd-btn sgd-btn-green sgd-btn-finish-trigger"
                                    data-task-id="<?php echo $task->id; ?>"
                                    data-task-title="<?php echo esc_attr( $task->title ); ?>"
                                    data-task-reward="+<?php echo $reward_xp; ?> XP">
                                <?php echo $is_needs_revision ? '📤 Perbaiki & Submit Ulang (Foto Bukti)' : '📤 Submit Pekerjaan (Unggah Foto Bukti)'; ?>
                            </button>

                            <!-- NEED HELP BUTTON -->
                            <?php if ( $task->help_status !== 'requested' ): ?>
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="sgd_action" value="sgd_need_help">
                                    <input type="hidden" name="task_id" value="<?php echo $task->id; ?>">
                                    <button type="submit" class="sgd-btn sgd-btn-blue sgd-btn-help-trigger">
                                        🆘 Need Help
                                    </button>
                                </form>
                            <?php else: ?>
                                <span class="sgd-status-badge" style="background:#c0392b; color:#fff;">⚠️ SOS SENT</span>
                            <?php endif; ?>

                        <?php else: ?>
                            <span class="sgd-status-badge" style="background:#444; color:#aaa;">
                                🔒 Assigned to <?php echo $assigned_user ? esc_html($assigned_user->display_name) : 'another hero'; ?>
                            </span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php if ( $total_submitted_count > 0 ): ?>
<!-- MUTED COLLAPSIBLE DRAWER FOR SUBMITTED CARDS -->
<details class="sgd-submitted-drawer" style="margin-top:22px;">
    <summary class="sgd-submitted-drawer-summary">
        <span class="sgd-submitted-drawer-label">
            <span>📤 Sudah Disubmit (Menunggu Verifikasi Supervisor)</span>
            <span class="sgd-pill sgd-pill-muted"><?php echo (int) $total_submitted_count; ?> Item</span>
        </span>
        <span class="sgd-submitted-drawer-caret" aria-hidden="true">Lihat ▾</span>
    </summary>
    <div class="sgd-submitted-drawer-body">
        <?php foreach ( $submitted_work_tasks as $swt ):
            $swt_url = add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $swt->team_id, 'open_task' => $swt->id ], home_url( '/' ) );
        ?>
            <div class="sgd-work-item is-muted-submitted">
                <div class="sgd-work-item-top">
                    <a href="<?php echo esc_url( $swt_url ); ?>" class="sgd-work-item-title">
                        <?php echo esc_html( $swt->title ); ?>
                    </a>
                    <div style="display:flex; gap:5px; flex-wrap:wrap;">
                        <span class="sgd-pill sgd-pill-muted">🏢 <?php echo esc_html( $swt->team_name ?: 'Kanban' ); ?></span>
                        <span class="sgd-pill sgd-pill-muted">📤 Submitted</span>
                    </div>
                </div>
                <div class="sgd-work-item-meta">
                    <span>Bukti: <strong><?php echo (int) $swt->att_count; ?> file</strong></span>
                    <?php if ( ! empty( $swt->assignee_names ) ): ?>
                        <span>• 👤 <?php echo esc_html( implode( ', ', $swt->assignee_names ) ); ?></span>
                    <?php endif; ?>
                </div>
                <?php if ( ! empty( $swt->submission_notes ) ): ?>
                    <div style="font-size:12px; color:var(--sgd-text-muted); font-style:italic;">
                        "<?php echo esc_html( $swt->submission_notes ); ?>"
                    </div>
                <?php endif; ?>
                <?php if ( $can_verify_daily ): ?>
                    <div class="sgd-work-item-actions">
                        <form method="post" style="display:inline;">
                            <input type="hidden" name="sgd_action" value="sgd_verify_quest_work">
                            <input type="hidden" name="task_id" value="<?php echo (int) $swt->id; ?>">
                            <input type="hidden" name="verify_mode" value="verify_and_close">
                            <input type="hidden" name="auto_check_checklist" value="1">
                            <input type="hidden" name="redirect_to" value="daily">
                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">✅ Verifikasi & Selesaikan</button>
                        </form>
                        <form method="post" style="display:inline-flex; gap:6px; align-items:center; flex-wrap:wrap;">
                            <input type="hidden" name="sgd_action" value="sgd_request_quest_revision">
                            <input type="hidden" name="task_id" value="<?php echo (int) $swt->id; ?>">
                            <input type="hidden" name="redirect_to" value="daily">
                            <input type="text" name="revision_notes" class="sgd-form-input" placeholder="Catatan revisi..." style="padding:5px 8px; font-size:11px; width:160px;" required>
                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-amber-soft">↩️ Minta Revisi</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <?php foreach ( $submitted_daily_tasks as $sdt ):
            $sdt_user = get_user_by( 'id', $sdt->completed_by );
        ?>
            <div class="sgd-work-item is-muted-submitted">
                <div class="sgd-work-item-top">
                    <span class="sgd-work-item-title"><?php echo esc_html( $sdt->title ); ?></span>
                    <div style="display:flex; gap:5px; flex-wrap:wrap;">
                        <span class="sgd-pill sgd-pill-muted">📜 Tugas Harian</span>
                        <span class="sgd-pill sgd-pill-muted">📤 Submitted</span>
                    </div>
                </div>
                <div class="sgd-work-item-meta">
                    <span>Dikirim oleh <strong><?php echo $sdt_user ? esc_html( $sdt_user->display_name ) : 'Teknisi'; ?></strong></span>
                    <?php if ( ! empty( $sdt->completed_time ) ): ?>
                        <span>• <?php echo esc_html( $sdt->completed_time ); ?></span>
                    <?php endif; ?>
                    <?php if ( ! empty( $sdt->proof_image_url ) ): ?>
                        <span>• <a href="<?php echo esc_url( $sdt->proof_image_url ); ?>" target="_blank" style="color:var(--sgd-text-muted);">Lihat Foto Bukti ↗</a></span>
                    <?php endif; ?>
                </div>
                <?php if ( ! empty( $sdt->proof_notes ) ): ?>
                    <div style="font-size:12px; color:var(--sgd-text-muted); font-style:italic;">
                        "<?php echo esc_html( $sdt->proof_notes ); ?>"
                    </div>
                <?php endif; ?>
                <?php if ( $can_verify_daily ): ?>
                    <div class="sgd-work-item-actions">
                        <form method="post" style="display:inline;">
                            <input type="hidden" name="sgd_action" value="sgd_verify_daily_task">
                            <input type="hidden" name="task_id" value="<?php echo (int) $sdt->id; ?>">
                            <input type="hidden" name="redirect_to" value="daily">
                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">✅ Verifikasi & Selesaikan</button>
                        </form>
                        <form method="post" style="display:inline-flex; gap:6px; align-items:center; flex-wrap:wrap;">
                            <input type="hidden" name="sgd_action" value="sgd_revise_daily_task">
                            <input type="hidden" name="task_id" value="<?php echo (int) $sdt->id; ?>">
                            <input type="hidden" name="redirect_to" value="daily">
                            <input type="text" name="revision_notes" class="sgd-form-input" placeholder="Catatan revisi..." style="padding:5px 8px; font-size:11px; width:170px;" required>
                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-amber-soft">↩️ Minta Revisi</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</details>
<?php endif; ?>
