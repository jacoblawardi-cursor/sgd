<?php
if ( ! defined( 'ABSPATH' ) ) exit;

global $wpdb;

$user_id      = get_current_user_id();
$is_logged_in = is_user_logged_in();
$current_user = wp_get_current_user();
$is_admin     = current_user_can( 'administrator' );
$diamonds     = sgd_get_diamonds( $user_id );
$home_xp      = sgd_get_user_xp_data( $user_id );
$home_streak  = sgd_get_user_streak( $user_id );
$home_job     = sgd_get_user_job_class( $user_id );
$home_avatar  = sgd_get_user_avatar( $user_id );

// Operational Lens: 'executive' (You/Admin) | 'coordinator' (Coordinator/Supervisor) | 'technician' (Technician/Staff)
$lens      = function_exists( 'sgd_get_user_operational_lens' ) ? sgd_get_user_operational_lens( $user_id ) : 'technician';
$lens_meta = function_exists( 'sgd_get_operational_lens_meta' ) ? sgd_get_operational_lens_meta( $lens ) : [
    'badge'    => 'Teknisi',
    'headline' => 'Tugas Berikutnya & Yang Harus Disubmit',
    'subline'  => 'Fokus pada pekerjaan lapangan hari ini.',
];

$table_quest_tasks   = $wpdb->prefix . 'sgd_quest_tasks';
$table_quest_teams   = $wpdb->prefix . 'sgd_quest_teams';
$table_tasks         = $wpdb->prefix . 'sgd_tasks';
$table_daily_reports = $wpdb->prefix . 'sgd_daily_reports';
$table_attachments   = $wpdb->prefix . 'sgd_quest_attachments';

$today = current_time( 'Y-m-d' );
$requested_date = isset( $_GET['sgd_date'] ) && function_exists( 'sgd_sanitize_scheduled_date' )
    ? sgd_sanitize_scheduled_date( $_GET['sgd_date'] )
    : null;
$view_date = $requested_date ?: $today;
$is_viewing_today = ( $view_date === $today );
$view_ts = strtotime( $view_date );
$prev_date = date( 'Y-m-d', strtotime( '-1 day', $view_ts ) );
$next_date = date( 'Y-m-d', strtotime( '+1 day', $view_ts ) );

$now_ts = current_time( 'timestamp' );
$days_id = [ 'Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu' ];
$months_id = [ 1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des' ];
$today_label = $days_id[ (int) date( 'w', $view_ts ) ] . ', ' . date( 'd', $view_ts ) . ' ' . $months_id[ (int) date( 'n', $view_ts ) ] . ' ' . date( 'Y', $view_ts );
$all_users_list = get_users();
$all_teams_list = function_exists( 'sgd_get_quest_teams' ) ? sgd_get_quest_teams() : [];

// Fetch all active non-cancelled Kanban tasks visible to current user
$raw_kanban_tasks = $wpdb->get_results(
    "SELECT t.*, tm.name AS team_name, tm.type AS team_type
     FROM $table_quest_tasks t
     LEFT JOIN $table_quest_teams tm ON t.team_id = tm.id
     WHERE t.column_name != 'Batal'
     ORDER BY (t.scheduled_date = '{$view_date}') DESC, (t.deadline IS NULL OR t.deadline = '0000-00-00 00:00:00') ASC, t.deadline ASC, t.updated_at DESC"
);

$all_open_tasks        = [];
$my_next_jobs          = [];
$my_upcoming_jobs      = [];
$my_revision_jobs      = [];
$my_submitted_jobs     = [];
$my_blocked_jobs       = [];
$all_blocked_jobs      = [];
$all_submitted_jobs    = [];
$all_open_dep_jobs     = [];
$critical_overdue_jobs = [];
$decisions_for_me      = [];
$all_upcoming_jobs     = [];

foreach ( (array) $raw_kanban_tasks as $kt ) {
    if ( function_exists( 'sgd_hydrate_task_workflow_meta' ) ) {
        sgd_hydrate_task_workflow_meta( $kt );
    }
    $assigned_ids = array_filter( array_map( 'intval', explode( ',', $kt->assigned_members ?? '' ) ) );
    $is_mine = $user_id && ( in_array( (int) $user_id, $assigned_ids, true ) || ( (int) $kt->created_by === (int) $user_id && empty( $assigned_ids ) ) );

    // Respect secret tasks
    if ( ! empty( $kt->is_secret ) && ! $is_admin && ! $is_mine ) {
        continue;
    }

    $kt->att_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table_attachments WHERE task_id = %d", $kt->id ) );
    $chk_arr = json_decode( $kt->checklist ?? '[]', true );
    $kt->chk_total = is_array( $chk_arr ) ? count( $chk_arr ) : 0;
    $kt->chk_done  = is_array( $chk_arr ) ? count( array_filter( $chk_arr, fn( $c ) => ! empty( $c['completed'] ) ) ) : 0;

    $is_done = ( $kt->column_name === 'Selesai' );
    if ( $is_done ) {
        continue;
    }

    // Scheduled Work Date gating:
    // If scheduled_date is in the future relative to $view_date, do NOT show in active work queue yet;
    // keep it in upcoming schedule so it automatically appears on the assigned person's tasks on that date!
    $sched_ymd = ! empty( $kt->scheduled_date ) && $kt->scheduled_date !== '0000-00-00' ? $kt->scheduled_date : '';
    $kt->is_scheduled_for_view_date = ( $sched_ymd !== '' && $sched_ymd === $view_date );
    if ( $sched_ymd !== '' && $sched_ymd > $view_date ) {
        $all_upcoming_jobs[] = $kt;
        if ( $is_mine ) {
            $my_upcoming_jobs[] = $kt;
        }
        continue;
    }

    $all_open_tasks[] = $kt;

    $is_overdue = ( ! empty( $kt->deadline ) && $kt->deadline !== '0000-00-00 00:00:00' && strtotime( $kt->deadline ) < $now_ts );
    $kt->is_overdue = $is_overdue;
    if ( $is_overdue ) {
        $critical_overdue_jobs[] = $kt;
    }

    $is_blocked = ( $kt->column_name === 'Blocked' || ! empty( $kt->is_blocked ) );
    $has_open_dep = ( ! empty( $kt->has_open_dependency ) && ( $kt->dependency_status ?? '' ) === 'open' );
    $is_submitted = ( $kt->column_name === 'Submitted' && empty( $kt->work_verified ) );
    $is_revision  = ( ( $kt->verification_status ?? '' ) === 'needs_revision' );

    if ( $is_blocked ) {
        $all_blocked_jobs[] = $kt;
    }
    if ( $has_open_dep ) {
        $all_open_dep_jobs[] = $kt;
    }
    if ( $is_submitted ) {
        $all_submitted_jobs[] = $kt;
    }

    if ( $is_mine ) {
        if ( $is_revision ) {
            $my_revision_jobs[] = $kt;
        } elseif ( $is_blocked ) {
            $my_blocked_jobs[] = $kt;
        } elseif ( $is_submitted ) {
            $my_submitted_jobs[] = $kt;
        } else {
            $my_next_jobs[] = $kt;
        }
    }

    // Decisions waiting on current user (Executive / Admin or Blocker Owner)
    if ( ( $is_blocked && (int) $kt->blocker_owner_id === (int) $user_id ) || ( $has_open_dep && (int) $kt->dependency_owner_id === (int) $user_id ) ) {
        $decisions_for_me[] = $kt;
    }
}

// Daily & Urgent classic tasks (filtered by $view_date so future scheduled tasks appear on their scheduled date)
$my_open_daily_tasks = $wpdb->get_results( $wpdb->prepare(
    "SELECT * FROM $table_tasks
     WHERE type = 'daily'
       AND status IN ('open', 'in_progress', 'needs_revision')
       AND (assigned_to = 0 OR assigned_to = %d)
       AND (scheduled_date IS NULL OR scheduled_date = '0000-00-00' OR scheduled_date <= %s)
     ORDER BY (scheduled_date = %s) DESC, (status = 'needs_revision') DESC, id DESC LIMIT 5",
    $user_id, $view_date, $view_date
) );
$submitted_daily_tasks = $wpdb->get_results(
    "SELECT * FROM $table_tasks WHERE status = 'submitted' ORDER BY completed_time DESC LIMIT 6"
);
$sos_requests = $wpdb->get_results( "SELECT * FROM $table_tasks WHERE help_status = 'requested' ORDER BY need_help_time DESC" );
$pending_orders_count = $is_admin ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sgd_redemptions WHERE status = 'pending'" ) : 0;
$lvl30_candidates = $is_admin ? sgd_get_level_30_candidates() : [];

$has_daily_report_today = (bool) $wpdb->get_var( $wpdb->prepare(
    "SELECT id FROM $table_daily_reports WHERE user_id = %d AND report_date = %s LIMIT 1",
    $user_id, $today
) );
$has_spun_wheel_today = ( get_user_meta( $user_id, 'sgd_last_wheel_spin', true ) === $today );

// Rankings & Rewards data (rendered explicitly BELOW the work)
$leaderboard_all = function_exists( 'sgd_get_leaderboard_data' ) ? sgd_get_leaderboard_data() : [];
$leaderboard_top = array_slice( $leaderboard_all, 0, 3 );
$my_rank = 1;
foreach ( $leaderboard_all as $idx => $lb_user ) {
    if ( (int) ( $lb_user['user_id'] ?? 0 ) === (int) $user_id ) {
        $my_rank = $idx + 1;
        break;
    }
}

// Helper for task link
$task_url = function( $t ) {
    return add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $t->team_id, 'open_task' => $t->id ], home_url( '/' ) );
};

// Compute the 4 unified status strip tiles tailored to current operational lens
if ( $lens === 'technician' ) {
    $strip_metrics = [
        [
            'label' => 'Tugas Berikutnya',
            'value' => count( $my_next_jobs ) + count( $my_open_daily_tasks ),
            'hint'  => 'Siap dikerjakan & disubmit',
            'tone'  => 'tone-forest',
            'url'   => sgd_get_portal_url( 'quests' ),
        ],
        [
            'label' => 'Perlu Revisi',
            'value' => count( $my_revision_jobs ),
            'hint'  => count( $my_revision_jobs ) > 0 ? 'Perbaiki & submit ulang' : 'Tidak ada revisi',
            'tone'  => count( $my_revision_jobs ) > 0 ? 'tone-amber' : 'tone-charcoal',
            'url'   => sgd_get_portal_url( 'quests' ),
        ],
        [
            'label' => 'Submitted (Menunggu)',
            'value' => count( $my_submitted_jobs ),
            'hint'  => count( $my_submitted_jobs ) > 0 ? 'Klik untuk lihat arsip submit' : 'Belum ada yang disubmit',
            'tone'  => 'tone-muted',
            'url'   => count( $my_submitted_jobs ) > 0 ? '#sgd-submitted-drawer' : sgd_get_portal_url( 'quests' ),
            'opens_submitted' => count( $my_submitted_jobs ) > 0,
        ],
        [
            'label' => 'Terblokir',
            'value' => count( $my_blocked_jobs ),
            'hint'  => 'Menunggu PIC / Part / Vendor',
            'tone'  => count( $my_blocked_jobs ) > 0 ? 'tone-amber' : 'tone-charcoal',
            'url'   => sgd_get_portal_url( 'quests' ),
        ],
    ];
} elseif ( $lens === 'coordinator' ) {
    $strip_metrics = [
        [
            'label' => 'Pekerjaan Terblokir',
            'value' => count( $all_blocked_jobs ),
            'hint'  => 'Perlu tindak lanjut PIC',
            'tone'  => count( $all_blocked_jobs ) > 0 ? 'tone-amber' : 'tone-forest',
            'url'   => sgd_get_portal_url( 'quests' ),
        ],
        [
            'label' => 'Menunggu Verifikasi',
            'value' => count( $all_submitted_jobs ) + count( $submitted_daily_tasks ),
            'hint'  => 'Submitted — belum Done',
            'tone'  => ( count( $all_submitted_jobs ) + count( $submitted_daily_tasks ) ) > 0 ? 'tone-amber' : 'tone-forest',
            'url'   => sgd_get_portal_url( 'quests' ),
        ],
        [
            'label' => 'Dependensi Part/Vendor',
            'value' => count( $all_open_dep_jobs ),
            'hint'  => 'Masih terbuka di lapangan',
            'tone'  => count( $all_open_dep_jobs ) > 0 ? 'tone-amber' : 'tone-charcoal',
            'url'   => sgd_get_portal_url( 'quests' ),
        ],
        [
            'label' => 'Lewat Tenggat (Kritis)',
            'value' => count( $critical_overdue_jobs ),
            'hint'  => 'Segera eskalasi / atur ulang',
            'tone'  => count( $critical_overdue_jobs ) > 0 ? 'tone-red' : 'tone-forest',
            'url'   => sgd_get_portal_url( 'quests' ),
        ],
    ];
} else {
    $decisions_total = count( $decisions_for_me ) + $pending_orders_count + count( $lvl30_candidates ) + count( $all_submitted_jobs );
    $critical_total  = count( $sos_requests ) + count( $critical_overdue_jobs );
    $strip_metrics = [
        [
            'label' => 'Pengecualian Kritis',
            'value' => $critical_total,
            'hint'  => count( $sos_requests ) . ' SOS · ' . count( $critical_overdue_jobs ) . ' lewat tenggat',
            'tone'  => $critical_total > 0 ? 'tone-red' : 'tone-forest',
            'url'   => sgd_get_portal_url( 'quests' ),
        ],
        [
            'label' => 'Menunggu Keputusan Anda',
            'value' => $decisions_total,
            'hint'  => 'Blokir PIC Anda, verifikasi & persetujuan',
            'tone'  => $decisions_total > 0 ? 'tone-amber' : 'tone-forest',
            'url'   => sgd_get_portal_url( 'quests' ),
        ],
        [
            'label' => 'Terblokir (Semua Tim)',
            'value' => count( $all_blocked_jobs ),
            'hint'  => count( $all_open_dep_jobs ) . ' dependensi Part/Vendor terbuka',
            'tone'  => count( $all_blocked_jobs ) > 0 ? 'tone-amber' : 'tone-charcoal',
            'url'   => sgd_get_portal_url( 'quests' ),
        ],
        [
            'label' => 'Submitted (Belum Selesai)',
            'value' => count( $all_submitted_jobs ) + count( $submitted_daily_tasks ),
            'hint'  => 'Menunggu verifikasi supervisor',
            'tone'  => ( count( $all_submitted_jobs ) + count( $submitted_daily_tasks ) ) > 0 ? 'tone-amber' : 'tone-forest',
            'url'   => sgd_get_portal_url( 'quests' ),
        ],
    ];
}
?>

<?php
// Live Supervisor / Team Verification & Blocker metrics from To Do List + Daily Tasks
$table_todo_home = $wpdb->prefix . 'sgd_todo_list';
$todo_pending_rows = [];
$todo_sos_rows     = [];
$todo_rev_cnt      = 0;
if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_todo_home'" ) === $table_todo_home ) {
    $todo_pending_rows = (array) $wpdb->get_results(
        "SELECT t.*, p.name AS project_name
         FROM `$table_todo_home` t
         LEFT JOIN `{$wpdb->prefix}sgd_projects` p ON t.project_id = p.id
         WHERE t.status = 'pending_verification'
         ORDER BY t.completed_at ASC, t.id ASC
         LIMIT 6"
    );
    $todo_sos_rows = (array) $wpdb->get_results(
        "SELECT t.*, p.name AS project_name
         FROM `$table_todo_home` t
         LEFT JOIN `{$wpdb->prefix}sgd_projects` p ON t.project_id = p.id
         WHERE t.status = 'blocked' OR (t.status IN ('open', 'needs_revision') AND t.help_status = 'requested')
         ORDER BY (t.status = 'blocked') DESC, t.updated_at ASC, t.id ASC
         LIMIT 4"
    );
    $todo_rev_cnt = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM `$table_todo_home` WHERE status = 'needs_revision'"
    );
}
$fig_verif_total   = count( $todo_pending_rows ) + count( $submitted_daily_tasks ) + count( $all_submitted_jobs );
$fig_followup_tot  = $todo_rev_cnt + count( $critical_overdue_jobs );
$fig_blocked_total = count( $todo_sos_rows ) + count( $sos_requests ) + count( $all_blocked_jobs );
$ico_home          = function_exists( 'sgd_figma_icon' ) ? 'sgd_figma_icon' : null;
$verif_queue_url   = add_query_arg( [ 'sgd_page' => 'todo-list', 'filter' => 'pending' ], home_url( '/' ) );
$sos_queue_url     = sgd_get_portal_url( 'bantuan-kendala' );
$overdue_queue_url = add_query_arg( [ 'sgd_page' => 'todo-list', 'filter' => 'overdue' ], home_url( '/' ) );
?>

<div class="sgd-today-shell">

    <!-- 1. FIGMA 61:2062 — SUPERVISOR / OPERATIONAL "HARI INI" VIEW -->
    <section class="sgd-fig-sup-wrap">
        <div class="sgd-fig-page-head" style="margin-bottom:0;">
            <div>
                <h1 class="sgd-fig-h1">Hari Ini</h1>
                <p class="sgd-fig-sub"><?php echo esc_html( $today_label ); ?></p>
                <div class="sgd-fig-scope-line">
                    <?php echo $ico_home ? $ico_home( 'lock', 14 ) : '🔒'; ?>
                    <span>Tim dan proyek yang ditugaskan</span>
                </div>
            </div>

            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <div style="display:inline-flex; align-items:center; gap:4px; background:var(--fig-surface); border:1px solid var(--fig-border); border-radius:10px; padding:3px 6px;">
                    <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'home', 'sgd_date' => $prev_date ], home_url( '/' ) ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary" style="padding:4px 8px; border:none;" title="Hari sebelumnya">‹</a>
                    <input type="date" id="sgd-hari-ini-date-picker" value="<?php echo esc_attr( $view_date ); ?>" onchange="if(this.value) window.location.href='<?php echo esc_js( add_query_arg( 'sgd_page', 'home', home_url( '/' ) ) ); ?>&sgd_date=' + encodeURIComponent(this.value);" style="border:none; background:transparent; font-family:var(--fig-font); font-size:12px; font-weight:600; color:var(--fig-ink); cursor:pointer; padding:2px 4px;">
                    <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'home', 'sgd_date' => $next_date ], home_url( '/' ) ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary" style="padding:4px 8px; border:none;" title="Hari berikutnya">›</a>
                </div>
                <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'pmo', 'register_project' => '1' ], home_url( '/' ) ) . '#sgd-register-project' ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">
                    <?php echo $ico_home ? $ico_home( 'project', 14 ) : '🏗️'; ?> + Daftar proyek
                </a>
                <button type="button" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary" id="sgd-btn-open-quick-task" onclick="document.getElementById('sgd-modal-quick-create-task').classList.add('open');">
                    <?php echo $ico_home ? $ico_home( 'plus', 14 ) : '+'; ?> Buat tugas
                </button>
            </div>
        </div>

        <!-- 3 KPI CARDS (FIGMA 61:2062) -->
        <div class="sgd-fig-kpi-grid">
            <a href="<?php echo esc_url( $verif_queue_url ); ?>" class="sgd-fig-kpi-card">
                <div class="sgd-fig-kpi-top">
                    <span class="sgd-fig-kpi-num"><?php echo (int) $fig_verif_total; ?></span>
                    <?php echo $ico_home ? $ico_home( 'chevron', 16 ) : '›'; ?>
                </div>
                <div class="sgd-fig-kpi-lbl">Menunggu verifikasi</div>
            </a>

            <a href="<?php echo esc_url( $overdue_queue_url ); ?>" class="sgd-fig-kpi-card">
                <div class="sgd-fig-kpi-top">
                    <span class="sgd-fig-kpi-num"><?php echo (int) $fig_followup_tot; ?></span>
                    <?php echo $ico_home ? $ico_home( 'chevron', 16 ) : '›'; ?>
                </div>
                <div class="sgd-fig-kpi-lbl">Perlu tindak lanjut</div>
            </a>

            <a href="<?php echo esc_url( $sos_queue_url ); ?>" class="sgd-fig-kpi-card">
                <div class="sgd-fig-kpi-top">
                    <span class="sgd-fig-kpi-num"><?php echo (int) $fig_blocked_total; ?></span>
                    <span style="color:var(--fig-amber-ink);"><?php echo $ico_home ? $ico_home( 'flag', 16 ) : '⚑'; ?></span>
                </div>
                <div class="sgd-fig-kpi-lbl is-amber">Kendala terblokir</div>
            </a>
        </div>

        <!-- PRIORITAS TIM (TERTUA DIDAHULUKAN) -->
        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-top:2px;">
            <h2 class="sgd-fig-section-title">Prioritas tim</h2>
            <span style="font-size:12px; color:var(--fig-muted);">Tertua didahulukan</span>
        </div>

        <?php if ( empty( $todo_pending_rows ) && empty( $todo_sos_rows ) ): ?>
            <div class="sgd-fig-card" style="text-align:center; padding:18px 14px;">
                <strong style="display:block; font-size:14px; color:var(--fig-ink);">Tidak ada antrean prioritas saat ini</strong>
                <span style="font-size:12.5px; color:var(--fig-muted);">Semua bukti pekerjaan dan kendala tim sudah tertangani.</span>
            </div>
        <?php else: ?>
            <?php foreach ( array_slice( $todo_pending_rows, 0, 2 ) as $tp ):
                $tp_user = ! empty( $tp->completed_by ) ? get_user_by( 'id', (int) $tp->completed_by ) : ( ! empty( $tp->assigned_to ) ? get_user_by( 'id', (int) $tp->assigned_to ) : null );
                $tp_time = ! empty( $tp->completed_at ) ? date_i18n( 'd M · H.i', strtotime( $tp->completed_at ) ) . ' WIB' : '';
            ?>
                <a href="<?php echo esc_url( $verif_queue_url ); ?>" class="sgd-fig-nav-card" style="flex-direction:column; align-items:stretch; gap:8px;">
                    <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px;">
                        <div>
                            <div style="font-size:15.5px; font-weight:700; color:var(--fig-ink);"><?php echo esc_html( $tp->title ); ?></div>
                            <div style="font-size:13px; color:var(--fig-muted); margin-top:2px;">
                                <?php echo esc_html( $tp_user ? $tp_user->display_name : 'Teknisi' ); ?> &middot; <?php echo esc_html( $tp->project_name ?: 'Umum / Tanpa Proyek' ); ?>
                            </div>
                        </div>
                        <span style="color:var(--fig-forest);"><?php echo $ico_home ? $ico_home( 'chevron', 17 ) : '›'; ?></span>
                    </div>
                    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                        <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Menunggu verifikasi</span>
                        <?php if ( $tp_time !== '' ): ?>
                            <span style="font-size:12px; color:var(--fig-muted);"><?php echo esc_html( $tp_time ); ?></span>
                        <?php endif; ?>
                    </div>
                </a>
            <?php endforeach; ?>

            <?php foreach ( array_slice( $todo_sos_rows, 0, 2 ) as $ts ):
                $ts_user = ! empty( $ts->assigned_to ) ? get_user_by( 'id', (int) $ts->assigned_to ) : null;
            ?>
                <a href="<?php echo esc_url( $sos_queue_url ); ?>" class="sgd-fig-nav-card" style="flex-direction:column; align-items:stretch; gap:8px;">
                    <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px;">
                        <div>
                            <div style="font-size:15.5px; font-weight:700; color:var(--fig-ink);"><?php echo esc_html( $ts->title ); ?></div>
                            <div style="font-size:13px; color:var(--fig-muted); margin-top:2px;">
                                <?php echo esc_html( $ts->help_notes ?: ( $ts->project_name ?: 'Membutuhkan bantuan supervisor' ) ); ?>
                            </div>
                        </div>
                        <span style="color:var(--fig-amber-ink);"><?php echo $ico_home ? $ico_home( 'chevron', 17 ) : '›'; ?></span>
                    </div>
                    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                        <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Terblokir</span>
                        <span style="font-size:12px; color:var(--fig-muted);"><?php echo esc_html( $ts_user ? $ts_user->display_name : 'Tim lapangan' ); ?> · perlu tindak lanjut</span>
                    </div>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>

        <!-- ULASAN DAILY QUEST CARD (FIGMA 61:2062 — INCLUDES 4-OF-7 CATEGORY SUBMISSIONS) -->
        <?php
        $home_dq_entries = function_exists( 'sgd_get_pending_daily_quest_entries' ) ? sgd_get_pending_daily_quest_entries( 10 ) : [];
        $home_dq_cats    = function_exists( 'sgd_get_daily_quest_categories' ) ? sgd_get_daily_quest_categories() : [];
        $home_dq_wait    = count( $home_dq_entries ) + count( $submitted_daily_tasks );
        $home_dq_url     = sgd_get_portal_url( 'daily' ) . '#sgd-dq-supervisor-queue';
        ?>
        <a href="<?php echo esc_url( $home_dq_url ); ?>" class="sgd-fig-nav-card" style="flex-direction:column; align-items:stretch; gap:6px;">
            <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                <strong style="font-size:15.5px; color:var(--fig-ink);">Ulasan Daily Quest</strong>
                <div style="display:inline-flex; align-items:center; gap:6px;">
                    <span class="sgd-fig-pill <?php echo $home_dq_wait > 0 ? 'is-amber' : 'is-green'; ?>">
                        <span class="sgd-fig-dot"></span> <?php echo (int) $home_dq_wait; ?> menunggu
                    </span>
                    <span style="color:var(--fig-forest);"><?php echo $ico_home ? $ico_home( 'chevron', 17 ) : '›'; ?></span>
                </div>
            </div>
            <div style="font-size:13px; color:var(--fig-muted);">
                <?php if ( ! empty( $home_dq_entries ) ):
                    $first_dqe   = $home_dq_entries[0];
                    $first_dqe_u = get_user_by( 'id', (int) $first_dqe->user_id );
                    $first_dqe_c = $home_dq_cats[ $first_dqe->category_key ]['label'] ?? ucfirst( $first_dqe->category_key );
                ?>
                    <strong style="color:var(--fig-ink);"><?php echo esc_html( $first_dqe_c ); ?></strong>
                    <?php if ( $first_dqe_u ): ?> &middot; <?php echo esc_html( $first_dqe_u->display_name ); ?><?php endif; ?>
                <?php elseif ( ! empty( $submitted_daily_tasks ) ):
                    $first_dq = $submitted_daily_tasks[0];
                    $first_dq_u = ! empty( $first_dq->completed_by ) ? get_user_by( 'id', (int) $first_dq->completed_by ) : null;
                ?>
                    <strong style="color:var(--fig-ink);"><?php echo esc_html( $first_dq->title ); ?></strong>
                    <?php if ( $first_dq_u ): ?> &middot; <?php echo esc_html( $first_dq_u->display_name ); ?><?php endif; ?>
                <?php else: ?>
                    Tanggal aktivitas: <?php echo esc_html( $today_label ); ?>
                <?php endif; ?>
            </div>
        </a>

        <!-- PRIMARY & SECONDARY SUPERVISOR CTAS (FIGMA 61:2062) -->
        <a href="<?php echo esc_url( $verif_queue_url ); ?>" class="sgd-fig-cta-lg">
            <?php echo $ico_home ? $ico_home( 'arrow', 18 ) : '→'; ?>
            <span>Buka antrean verifikasi</span>
        </a>

        <a href="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-cta-secondary">
            <span style="display:inline-flex; align-items:center; gap:9px;">
                <?php echo $ico_home ? $ico_home( 'doc', 17 ) : '📋'; ?>
                <span>Portofolio Proyek &amp; Pekerjaan</span>
            </span>
            <?php echo $ico_home ? $ico_home( 'chevron', 17 ) : '›'; ?>
        </a>

        <?php if ( function_exists( 'sgd_user_can_manage_todo_list' ) && sgd_user_can_manage_todo_list( $user_id ) ): ?>
            <div style="display:flex; gap:6px; flex-wrap:wrap; margin-top:2px;">
                <a href="<?php echo esc_url( sgd_get_portal_url( 'bantuan-kendala' ) ); ?>" class="sgd-fig-filter-pill">⚑ Bantuan &amp; Kendala</a>
                <a href="<?php echo esc_url( sgd_get_portal_url( 'tim' ) ); ?>" class="sgd-fig-filter-pill">👥 Tim</a>
                <a href="<?php echo esc_url( sgd_get_portal_url( 'work-setup' ) ); ?>" class="sgd-fig-filter-pill">📋 Work Setup</a>
                <a href="<?php echo esc_url( sgd_get_portal_url( 'pmo' ) ); ?>" class="sgd-fig-filter-pill">🏗️ Portofolio</a>
                <a href="<?php echo esc_url( sgd_get_portal_url( 'finance' ) ); ?>" class="sgd-fig-filter-pill">💰 Finance</a>
                <a href="<?php echo esc_url( sgd_get_portal_url( 'management' ) ); ?>" class="sgd-fig-filter-pill">🏛️ Management</a>
            </div>
        <?php endif; ?>
    </section>

    <!-- 3. PRIMARY UNIFIED WORKSPACE (ADAPTIVE CONTENT IN ONE LAYOUT) -->
    <?php $is_tech_single_focus = ( $lens === 'technician' && empty( $my_blocked_jobs ) ); ?>
    <section class="sgd-today-work-grid <?php echo $is_tech_single_focus ? 'is-single-focus' : ''; ?>">

        <?php if ( $lens === 'technician' ):
            $primary_action_count = count( $my_revision_jobs ) + count( $my_next_jobs ) + count( $my_open_daily_tasks );
            $first_action_marked  = false;
        ?>
            <!-- ================= TECHNICIAN VIEW: LEFT = NEXT JOB & WHAT TO SUBMIT (PRIMARY FOCUS) ================= -->
            <div class="sgd-work-panel panel-primary-focus">
                <div class="sgd-work-panel-header">
                    <div class="sgd-primary-focus-heading">
                        <div class="sgd-primary-focus-eyebrow">
                            <span class="sgd-primary-focus-tag">⭐ FOKUS UTAMA HARI INI</span>
                            <?php if ( $primary_action_count > 0 ): ?>
                                <span class="sgd-primary-focus-count"><?php echo (int) $primary_action_count; ?> Perlu Dikerjakan</span>
                            <?php else: ?>
                                <span class="sgd-primary-focus-count is-clear">✅ Semua Beres</span>
                            <?php endif; ?>
                        </div>
                        <h2 class="sgd-work-panel-title">🔧 Tugas Berikutnya & Yang Harus Disubmit</h2>
                        <p class="sgd-primary-focus-sub">Kerjakan tugas prioritas di bawah ini, unggah bukti foto hasil kerja, lalu submit untuk verifikasi.</p>
                    </div>
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'quests' ) ); ?>" class="sgd-primary-focus-link">
                        Semua di Kanban ➔
                    </a>
                </div>
                <div class="sgd-work-panel-body">

                    <?php if ( ! empty( $my_revision_jobs ) ): ?>
                        <?php foreach ( $my_revision_jobs as $rj ):
                            $is_first_card = ! $first_action_marked;
                            $first_action_marked = true;
                        ?>
                            <div class="sgd-work-item is-amber <?php echo $is_first_card ? 'is-next-up' : ''; ?>">
                                <div class="sgd-work-item-top">
                                    <a href="<?php echo esc_url( $task_url( $rj ) ); ?>" class="sgd-work-item-title">
                                        <?php echo esc_html( $rj->title ); ?>
                                    </a>
                                    <div style="display:flex; gap:5px; flex-wrap:wrap;">
                                        <?php if ( $is_first_card ): ?>
                                            <span class="sgd-pill sgd-pill-next-up">⚡ PRIORITAS #1</span>
                                        <?php endif; ?>
                                        <span class="sgd-pill sgd-pill-amber">↩️ Needs Revision</span>
                                    </div>
                                </div>
                                <div class="sgd-work-item-callout callout-amber">
                                    <strong>Catatan Supervisor (<?php echo esc_html( $rj->verified_by_name ?: 'Supervisor' ); ?>):</strong>
                                    <?php echo esc_html( $rj->verification_notes ?: 'Mohon perbaiki dan lampirkan foto bukti ulang.' ); ?>
                                </div>
                                <div class="sgd-work-item-meta">
                                    <span>Tim: <strong><?php echo esc_html( $rj->team_name ?: 'Tim' ); ?></strong></span>
                                    <span>• Checklist: <strong><?php echo $rj->chk_done; ?>/<?php echo $rj->chk_total; ?></strong></span>
                                    <span>• Lampiran: <strong><?php echo $rj->att_count; ?> file</strong></span>
                                </div>
                                <div class="sgd-work-item-actions">
                                    <a href="<?php echo esc_url( $task_url( $rj ) ); ?>" class="sgd-btn sgd-btn-amber sgd-btn-primary-cta">
                                        📤 Perbaiki & Submit Ulang
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if ( ! empty( $my_next_jobs ) ): ?>
                        <?php foreach ( array_slice( $my_next_jobs, 0, 5 ) as $nj ):
                            $is_first_card = ! $first_action_marked;
                            $first_action_marked = true;
                        ?>
                            <div class="sgd-work-item <?php echo $nj->is_overdue ? 'is-critical' : 'is-forest'; ?> <?php echo $is_first_card ? 'is-next-up' : ''; ?>">
                                <div class="sgd-work-item-top">
                                    <a href="<?php echo esc_url( $task_url( $nj ) ); ?>" class="sgd-work-item-title">
                                        <?php echo esc_html( $nj->title ); ?>
                                    </a>
                                    <div style="display:flex; gap:5px; flex-wrap:wrap;">
                                        <?php if ( $is_first_card ): ?>
                                            <span class="sgd-pill sgd-pill-next-up">⚡ KERJAKAN BERIKUTNYA</span>
                                        <?php endif; ?>
                                        <?php if ( ! empty( $nj->is_scheduled_for_view_date ) ): ?>
                                            <span class="sgd-pill sgd-pill-forest">📅 Jadwal <?php echo esc_html( date( 'd M', strtotime( $nj->scheduled_date ) ) ); ?></span>
                                        <?php endif; ?>
                                        <span class="sgd-pill sgd-pill-charcoal"><?php echo esc_html( $nj->column_name ); ?></span>
                                        <?php if ( $nj->is_overdue ): ?>
                                            <span class="sgd-pill sgd-pill-red">⚠️ Lewat Tenggat</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="sgd-work-item-meta">
                                    <span>Tim: <strong><?php echo esc_html( $nj->team_name ?: 'Tim' ); ?></strong></span>
                                    <?php if ( ! empty( $nj->deadline ) && $nj->deadline !== '0000-00-00 00:00:00' ): ?>
                                        <span>• Tenggat: <strong><?php echo esc_html( date( 'd M, H:i', strtotime( $nj->deadline ) ) ); ?></strong></span>
                                    <?php endif; ?>
                                    <span>• Checklist: <strong><?php echo $nj->chk_done; ?>/<?php echo $nj->chk_total; ?></strong></span>
                                    <span>• Bukti: <strong><?php echo $nj->att_count; ?> file</strong></span>
                                </div>
                                <div class="sgd-work-item-actions">
                                    <a href="<?php echo esc_url( $task_url( $nj ) ); ?>" class="sgd-btn sgd-btn-green sgd-btn-primary-cta">
                                        📤 Buka & Submit Bukti Kerja
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php elseif ( empty( $my_revision_jobs ) ): ?>
                        <div class="sgd-empty-state">
                            ✅ Tidak ada tugas Kanban aktif yang perlu Anda kerjakan saat ini.
                        </div>
                    <?php endif; ?>

                    <!-- Daily Tasks / Laporan Harian due for submission -->
                    <?php if ( ! empty( $my_open_daily_tasks ) ): ?>
                        <div class="sgd-primary-daily-sublist">
                            <div class="sgd-primary-daily-sublist-hdr">
                                <span>📜 Tugas Harian Yang Perlu Disubmit</span>
                                <span class="sgd-pill sgd-pill-forest"><?php echo count( $my_open_daily_tasks ); ?> Tugas</span>
                            </div>
                            <?php foreach ( array_slice( $my_open_daily_tasks, 0, 3 ) as $dt ):
                                $dt_rev = ( $dt->status === 'needs_revision' );
                                $dt_xp = ! empty( $dt->reward_xp ) ? (int) $dt->reward_xp : 200;
                                $is_first_card = ! $first_action_marked;
                                $first_action_marked = true;
                            ?>
                                <div class="sgd-work-item <?php echo $dt_rev ? 'is-amber' : 'is-forest'; ?> <?php echo $is_first_card ? 'is-next-up' : ''; ?>" style="margin-bottom:8px;">
                                    <div class="sgd-work-item-top">
                                        <span class="sgd-work-item-title"><?php echo esc_html( $dt->title ); ?></span>
                                        <div style="display:flex; gap:5px; flex-wrap:wrap;">
                                            <?php if ( $is_first_card ): ?>
                                                <span class="sgd-pill sgd-pill-next-up">⚡ KERJAKAN BERIKUTNYA</span>
                                            <?php endif; ?>
                                            <span class="sgd-pill <?php echo $dt_rev ? 'sgd-pill-amber' : 'sgd-pill-charcoal'; ?>">
                                                <?php echo $dt_rev ? '↩️ Perlu Revisi' : 'Tugas Harian'; ?>
                                            </span>
                                        </div>
                                    </div>
                                    <?php if ( $dt_rev && ! empty( $dt->verification_notes ) ): ?>
                                        <div class="sgd-work-item-callout callout-amber">
                                            <strong>Catatan Supervisor:</strong> <?php echo esc_html( $dt->verification_notes ); ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="sgd-work-item-actions">
                                        <button type="button"
                                                class="sgd-btn sgd-btn-green sgd-btn-primary-cta sgd-btn-finish-trigger"
                                                data-task-id="<?php echo (int) $dt->id; ?>"
                                                data-task-title="<?php echo esc_attr( $dt->title ); ?>"
                                                data-task-reward="+<?php echo $dt_xp; ?> XP">
                                            📤 Unggah Bukti & Submit
                                        </button>
                                        <a href="<?php echo esc_url( sgd_get_portal_url( 'daily' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">
                                            Detail
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                </div>
            </div>

            <?php if ( ! empty( $my_blocked_jobs ) ): ?>
                <!-- ================= TECHNICIAN VIEW: RIGHT = BLOCKED ONLY ================= -->
                <div class="sgd-work-panel panel-amber">
                    <div class="sgd-work-panel-header">
                        <h2 class="sgd-work-panel-title">🚧 Pekerjaan Terblokir</h2>
                        <span class="sgd-pill sgd-pill-amber"><?php echo count( $my_blocked_jobs ); ?> Item</span>
                    </div>
                    <div class="sgd-work-panel-body">
                        <?php foreach ( $my_blocked_jobs as $bj ): ?>
                            <div class="sgd-work-item is-amber">
                                <div class="sgd-work-item-top">
                                    <a href="<?php echo esc_url( $task_url( $bj ) ); ?>" class="sgd-work-item-title">
                                        <?php echo esc_html( $bj->title ); ?>
                                    </a>
                                    <div style="display:flex; gap:5px; flex-wrap:wrap;">
                                        <span class="sgd-pill sgd-pill-amber">🚧 Blocked</span>
                                        <?php if ( ! empty( $bj->work_verified ) ): ?>
                                            <span class="sgd-pill sgd-pill-forest">✓ Kerja Anda Terverifikasi</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="sgd-work-item-callout callout-amber">
                                    <div><strong>Alasan Blokir:</strong> <?php echo esc_html( $bj->blocker_reason ?: 'Menunggu tindak lanjut.' ); ?></div>
                                    <div style="margin-top:3px;"><strong>PIC Tindak Lanjut:</strong> <?php echo esc_html( $bj->blocker_owner_name ?: 'Koordinator' ); ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ( ! empty( $my_submitted_jobs ) ): ?>
                <!-- MUTED COLLAPSIBLE DRAWER FOR SUBMITTED CARDS (TUCKED OUT OF THE WAY) -->
                <details id="sgd-submitted-drawer" class="sgd-submitted-drawer">
                    <summary class="sgd-submitted-drawer-summary">
                        <span class="sgd-submitted-drawer-label">
                            <span>📤 Sudah Disubmit (Menunggu Verifikasi Supervisor)</span>
                            <span class="sgd-pill sgd-pill-muted"><?php echo count( $my_submitted_jobs ); ?> Item</span>
                        </span>
                        <span class="sgd-submitted-drawer-caret" aria-hidden="true">Lihat ▾</span>
                    </summary>
                    <div class="sgd-submitted-drawer-body">
                        <?php foreach ( $my_submitted_jobs as $sj ): ?>
                            <div class="sgd-work-item is-muted-submitted">
                                <div class="sgd-work-item-top">
                                    <a href="<?php echo esc_url( $task_url( $sj ) ); ?>" class="sgd-work-item-title">
                                        <?php echo esc_html( $sj->title ); ?>
                                    </a>
                                    <span class="sgd-pill sgd-pill-muted">📤 Submitted · Menunggu Verifikasi</span>
                                </div>
                                <div class="sgd-work-item-meta">
                                    <span>Bukti: <strong><?php echo $sj->att_count; ?> file</strong></span>
                                    <?php if ( ! empty( $sj->team_name ) ): ?>
                                        <span>• Tim: <strong><?php echo esc_html( $sj->team_name ); ?></strong></span>
                                    <?php endif; ?>
                                </div>
                                <?php if ( ! empty( $sj->submission_notes ) ): ?>
                                    <div style="font-size:12px; color:var(--sgd-text-muted); font-style:italic;">
                                        "<?php echo esc_html( $sj->submission_notes ); ?>"
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endif; ?>

        <?php elseif ( $lens === 'coordinator' ): ?>
            <!-- ================= COORDINATOR VIEW: LEFT = BLOCKED JOBS & WHO NEEDS TO ACT ================= -->
            <div class="sgd-work-panel panel-amber">
                <div class="sgd-work-panel-header">
                    <h2 class="sgd-work-panel-title">🚧 Pekerjaan Terblokir & Siapa Yang Harus Bertindak</h2>
                    <span class="sgd-pill sgd-pill-amber"><?php echo count( $all_blocked_jobs ); ?> Terblokir</span>
                </div>
                <div class="sgd-work-panel-body">
                    <?php if ( empty( $all_blocked_jobs ) ): ?>
                        <div class="sgd-empty-state">
                            ✅ Tidak ada pekerjaan terblokir saat ini. Semua jalur operasional lancar.
                        </div>
                    <?php else: ?>
                        <?php foreach ( $all_blocked_jobs as $bj ):
                            $has_open_dep = ( ! empty( $bj->has_open_dependency ) && ( $bj->dependency_status ?? '' ) === 'open' );
                        ?>
                            <div class="sgd-work-item <?php echo $bj->is_overdue ? 'is-critical' : 'is-amber'; ?>">
                                <div class="sgd-work-item-top">
                                    <a href="<?php echo esc_url( $task_url( $bj ) ); ?>" class="sgd-work-item-title">
                                        <?php echo esc_html( $bj->title ); ?>
                                    </a>
                                    <div style="display:flex; gap:5px; flex-wrap:wrap;">
                                        <?php if ( ! empty( $bj->work_verified ) ): ?>
                                            <span class="sgd-pill sgd-pill-forest">✓ Kerja Teknisi Terverifikasi</span>
                                        <?php endif; ?>
                                        <?php if ( $has_open_dep ): ?>
                                            <span class="sgd-pill sgd-pill-amber">🔩 <?php echo strtoupper( esc_html( $bj->dependency_type ?: 'Part/Vendor' ) ); ?> Terbuka</span>
                                        <?php endif; ?>
                                        <?php if ( $bj->is_overdue ): ?>
                                            <span class="sgd-pill sgd-pill-red">⚠️ Lewat Tenggat</span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="sgd-work-item-callout callout-amber">
                                    <div><strong>Alasan Blokir:</strong> <?php echo esc_html( $bj->blocker_reason ?: 'Belum ada rincian alasan.' ); ?></div>
                                    <div style="margin-top:4px; display:flex; gap:12px; flex-wrap:wrap;">
                                        <span><strong>👤 PIC Aksi (Owner):</strong> <?php echo esc_html( $bj->blocker_owner_name ?: 'Belum ditentukan' ); ?></span>
                                        <?php if ( $has_open_dep && ! empty( $bj->dependency_note ) ): ?>
                                            <span><strong>📦 Dependensi:</strong> <?php echo esc_html( $bj->dependency_note ); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="sgd-work-item-actions">
                                    <?php if ( ! empty( $bj->work_verified ) ): ?>
                                        <form method="post" style="display:inline;">
                                            <input type="hidden" name="sgd_action" value="sgd_resolve_quest_blocker">
                                            <input type="hidden" name="task_id" value="<?php echo (int) $bj->id; ?>">
                                            <input type="hidden" name="close_if_verified" value="1">
                                            <input type="hidden" name="redirect_to" value="home">
                                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">
                                                ✅ Tutup Dependensi & Selesaikan
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post" style="display:inline;">
                                            <input type="hidden" name="sgd_action" value="sgd_verify_quest_work">
                                            <input type="hidden" name="task_id" value="<?php echo (int) $bj->id; ?>">
                                            <input type="hidden" name="verify_mode" value="verify_only">
                                            <input type="hidden" name="keep_dependency_open" value="1">
                                            <input type="hidden" name="auto_check_checklist" value="1">
                                            <input type="hidden" name="redirect_to" value="home">
                                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green" title="Verifikasi hasil kerja teknisi tanpa menutup dependensi part/vendor yang masih terbuka">
                                                ✓ Verifikasi Kerja Teknisi (Pertahankan Blokir Part/Vendor)
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <a href="<?php echo esc_url( $task_url( $bj ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">
                                        Buka Kartu ➔
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ================= COORDINATOR VIEW: RIGHT = SUBMITTED AWAITING VERIFICATION ================= -->
            <div class="sgd-work-panel">
                <div class="sgd-work-panel-header">
                    <h2 class="sgd-work-panel-title">📋 Menunggu Verifikasi (Submitted → Verified / Revisi)</h2>
                    <span class="sgd-pill sgd-pill-amber"><?php echo count( $all_submitted_jobs ) + count( $submitted_daily_tasks ); ?> Menunggu</span>
                </div>
                <div class="sgd-work-panel-body">
                    <?php if ( empty( $all_submitted_jobs ) && empty( $submitted_daily_tasks ) ): ?>
                        <div class="sgd-empty-state">
                            ✅ Semua pekerjaan yang disubmit telah diverifikasi.
                        </div>
                    <?php else: ?>
                        <?php foreach ( $all_submitted_jobs as $sj ): ?>
                            <div class="sgd-work-item is-amber">
                                <div class="sgd-work-item-top">
                                    <a href="<?php echo esc_url( $task_url( $sj ) ); ?>" class="sgd-work-item-title">
                                        <?php echo esc_html( $sj->title ); ?>
                                    </a>
                                    <span class="sgd-pill sgd-pill-amber">📤 Submitted</span>
                                </div>
                                <div class="sgd-work-item-meta">
                                    <span>Oleh: <strong><?php echo esc_html( $sj->submitted_by_name ?: 'Teknisi' ); ?></strong></span>
                                    <span>• Checklist: <strong><?php echo $sj->chk_done; ?>/<?php echo $sj->chk_total; ?></strong></span>
                                    <span>• Foto/Bukti: <strong><?php echo $sj->att_count; ?> file</strong></span>
                                </div>
                                <?php if ( ! empty( $sj->submission_notes ) ): ?>
                                    <div style="font-size:12px; color:var(--sgd-text-muted);">
                                        "<?php echo esc_html( $sj->submission_notes ); ?>"
                                    </div>
                                <?php endif; ?>
                                <div class="sgd-work-item-actions">
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="sgd_action" value="sgd_verify_quest_work">
                                        <input type="hidden" name="task_id" value="<?php echo (int) $sj->id; ?>">
                                        <input type="hidden" name="verify_mode" value="verify_and_close">
                                        <input type="hidden" name="auto_check_checklist" value="1">
                                        <input type="hidden" name="redirect_to" value="home">
                                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">✅ Verifikasi & Selesai</button>
                                    </form>
                                    <a href="<?php echo esc_url( $task_url( $sj ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-amber-soft">
                                        🔍 Cek Bukti / Revisi / Part
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <?php foreach ( $submitted_daily_tasks as $sdt ):
                            $sub_u = get_user_by( 'id', $sdt->completed_by );
                        ?>
                            <div class="sgd-work-item is-amber">
                                <div class="sgd-work-item-top">
                                    <span class="sgd-work-item-title"><?php echo esc_html( $sdt->title ); ?></span>
                                    <span class="sgd-pill sgd-pill-amber">📤 Submitted (Harian)</span>
                                </div>
                                <div class="sgd-work-item-meta">
                                    <span>Oleh: <strong><?php echo $sub_u ? esc_html( $sub_u->display_name ) : 'Teknisi'; ?></strong></span>
                                    <?php if ( ! empty( $sdt->proof_image_url ) ): ?>
                                        • <a href="<?php echo esc_url( $sdt->proof_image_url ); ?>" target="_blank" style="color:var(--sgd-forest); font-weight:700;">🖼️ Lihat Foto Bukti ↗</a>
                                    <?php endif; ?>
                                </div>
                                <div class="sgd-work-item-actions">
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="sgd_action" value="sgd_verify_daily_task">
                                        <input type="hidden" name="task_id" value="<?php echo (int) $sdt->id; ?>">
                                        <input type="hidden" name="redirect_to" value="home">
                                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">✅ Verifikasi</button>
                                    </form>
                                    <a href="<?php echo esc_url( sgd_get_portal_url( 'daily' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-amber-soft">↩️ Minta Revisi</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

        <?php else: ?>
            <!-- ================= EXECUTIVE / YOU VIEW: LEFT = EXCEPTIONS & DECISIONS WAITING ON YOU ================= -->
            <div class="sgd-work-panel <?php echo ( count( $sos_requests ) + count( $critical_overdue_jobs ) ) > 0 ? 'panel-red' : 'panel-amber'; ?>">
                <div class="sgd-work-panel-header">
                    <h2 class="sgd-work-panel-title">🚨 Pengecualian Kritis & Keputusan Menunggu Anda</h2>
                    <span class="sgd-pill <?php echo ( count( $sos_requests ) + count( $critical_overdue_jobs ) ) > 0 ? 'sgd-pill-red' : 'sgd-pill-amber'; ?>">
                        <?php echo count( $sos_requests ) + count( $critical_overdue_jobs ) + count( $decisions_for_me ) + $pending_orders_count + count( $lvl30_candidates ); ?> Perlu Tindakan
                    </span>
                </div>
                <div class="sgd-work-panel-body">

                    <!-- Critical: Active SOS Beacons -->
                    <?php foreach ( $sos_requests as $sos ):
                        $sos_u = get_user_by( 'id', $sos->need_help_by );
                    ?>
                        <div class="sgd-work-item is-critical">
                            <div class="sgd-work-item-top">
                                <span class="sgd-work-item-title">🚨 SOS Bantuan Lapangan: <?php echo esc_html( $sos->title ); ?></span>
                                <span class="sgd-pill sgd-pill-red">KRITIS · SOS</span>
                            </div>
                            <div class="sgd-work-item-callout callout-red">
                                <strong><?php echo $sos_u ? esc_html( $sos_u->display_name ) : 'Karyawan'; ?></strong> meminta dukungan segera.
                                <?php if ( ! empty( $sos->help_notes ) ) echo ' "' . esc_html( $sos->help_notes ) . '"'; ?>
                            </div>
                            <div class="sgd-work-item-actions">
                                <a href="<?php echo esc_url( sgd_get_portal_url( 'admin' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-red">
                                    Tindak Lanjuti SOS ➔
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <!-- Critical: Overdue Exceptions -->
                    <?php foreach ( $critical_overdue_jobs as $oj ): ?>
                        <div class="sgd-work-item is-critical">
                            <div class="sgd-work-item-top">
                                <a href="<?php echo esc_url( $task_url( $oj ) ); ?>" class="sgd-work-item-title">
                                    <?php echo esc_html( $oj->title ); ?>
                                </a>
                                <div style="display:flex; gap:5px; flex-wrap:wrap;">
                                    <span class="sgd-pill sgd-pill-red">⚠️ Lewat Tenggat</span>
                                    <?php if ( ! empty( $oj->is_blocked ) ): ?>
                                        <span class="sgd-pill sgd-pill-amber">🚧 Blocked</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="sgd-work-item-meta">
                                <span>Tim: <strong><?php echo esc_html( $oj->team_name ?: 'Tim' ); ?></strong></span>
                                <span>• Tenggat: <strong style="color:var(--sgd-red);"><?php echo esc_html( date( 'd M, H:i', strtotime( $oj->deadline ) ) ); ?></strong></span>
                                <?php if ( ! empty( $oj->blocker_owner_name ) ): ?>
                                    <span>• PIC Blokir: <strong><?php echo esc_html( $oj->blocker_owner_name ); ?></strong></span>
                                <?php endif; ?>
                            </div>
                            <?php if ( ! empty( $oj->blocker_reason ) ): ?>
                                <div class="sgd-work-item-callout callout-red">
                                    <strong>Hambatan:</strong> <?php echo esc_html( $oj->blocker_reason ); ?>
                                </div>
                            <?php endif; ?>
                            <div class="sgd-work-item-actions">
                                <?php if ( ! empty( $oj->is_blocked ) && (int) $oj->blocker_owner_id === (int) $user_id ): ?>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="sgd_action" value="sgd_resolve_quest_blocker">
                                        <input type="hidden" name="task_id" value="<?php echo (int) $oj->id; ?>">
                                        <input type="hidden" name="redirect_to" value="home">
                                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">🔓 Setujui & Buka Blokir</button>
                                    </form>
                                <?php endif; ?>
                                <a href="<?php echo esc_url( $task_url( $oj ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">Buka Detail ➔</a>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <!-- Decisions waiting on You: Blocked/Dependency owned by You (non-overdue) -->
                    <?php foreach ( $decisions_for_me as $dm ):
                        if ( $dm->is_overdue ) continue; // Already shown above
                    ?>
                        <div class="sgd-work-item is-amber">
                            <div class="sgd-work-item-top">
                                <a href="<?php echo esc_url( $task_url( $dm ) ); ?>" class="sgd-work-item-title">
                                    <?php echo esc_html( $dm->title ); ?>
                                </a>
                                <span class="sgd-pill sgd-pill-amber">⏳ Menunggu Keputusan Anda</span>
                            </div>
                            <div class="sgd-work-item-callout callout-amber">
                                <strong>Alasan:</strong> <?php echo esc_html( $dm->blocker_reason ?: $dm->dependency_note ); ?>
                            </div>
                            <div class="sgd-work-item-actions">
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="sgd_action" value="sgd_resolve_quest_blocker">
                                    <input type="hidden" name="task_id" value="<?php echo (int) $dm->id; ?>">
                                    <input type="hidden" name="close_if_verified" value="<?php echo ! empty( $dm->work_verified ) ? '1' : '0'; ?>">
                                    <input type="hidden" name="redirect_to" value="home">
                                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">🔓 Setujui & Buka Blokir</button>
                                </form>
                                <a href="<?php echo esc_url( $task_url( $dm ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">Lihat Kartu ➔</a>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <!-- Admin Approvals: Pending Reward Orders & Level 30 Promotions -->
                    <?php if ( $pending_orders_count > 0 ): ?>
                        <div class="sgd-work-item is-amber">
                            <div class="sgd-work-item-top">
                                <span class="sgd-work-item-title">🎁 <?php echo $pending_orders_count; ?> Penukaran Reward Menunggu Persetujuan</span>
                                <span class="sgd-pill sgd-pill-amber">Menunggu Persetujuan</span>
                            </div>
                            <div class="sgd-work-item-actions">
                                <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'admin', 'tab' => 'orders' ], home_url( '/' ) ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-amber">
                                    Tinjau Pesanan Reward ➔
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ( ! empty( $lvl30_candidates ) ): ?>
                        <div class="sgd-work-item is-amber">
                            <div class="sgd-work-item-top">
                                <span class="sgd-work-item-title">👑 Evaluasi Promosi Level 30 (<?php echo count( $lvl30_candidates ); ?> Kandidat)</span>
                                <span class="sgd-pill sgd-pill-gold">Keputusan HR / Promosi</span>
                            </div>
                            <div class="sgd-work-item-meta">
                                <?php echo esc_html( implode( ', ', array_column( $lvl30_candidates, 'display_name' ) ) ); ?> siap dievaluasi untuk kenaikan peran.
                            </div>
                            <div class="sgd-work-item-actions">
                                <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'admin', 'admin_tab' => 'promotion' ], home_url( '/' ) ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">
                                    Buka Evaluasi Promosi ➔
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ( empty( $sos_requests ) && empty( $critical_overdue_jobs ) && empty( $decisions_for_me ) && $pending_orders_count === 0 && empty( $lvl30_candidates ) ): ?>
                        <div class="sgd-empty-state">
                            ✅ Tidak ada pengecualian kritis atau keputusan mendesak yang tertunda saat ini.
                        </div>
                    <?php endif; ?>

                </div>
            </div>

            <!-- ================= EXECUTIVE / YOU VIEW: RIGHT = ORG BLOCKERS & VERIFICATION QUEUE ================= -->
            <div class="sgd-work-panel panel-amber">
                <div class="sgd-work-panel-header">
                    <h2 class="sgd-work-panel-title">🧭 Blokir Tim & Antrean Verifikasi</h2>
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'quests' ) ); ?>" style="font-size:12px; font-weight:700; color:var(--sgd-forest); text-decoration:none;">
                        Buka Kanban ➔
                    </a>
                </div>
                <div class="sgd-work-panel-body">

                    <?php if ( ! empty( $all_blocked_jobs ) ): ?>
                        <div style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; color:var(--sgd-amber);">
                            🚧 Pekerjaan Terblokir (Alasan & PIC)
                        </div>
                        <?php foreach ( array_slice( $all_blocked_jobs, 0, 4 ) as $bj ): ?>
                            <div class="sgd-work-item is-amber">
                                <div class="sgd-work-item-top">
                                    <a href="<?php echo esc_url( $task_url( $bj ) ); ?>" class="sgd-work-item-title">
                                        <?php echo esc_html( $bj->title ); ?>
                                    </a>
                                    <?php if ( ! empty( $bj->work_verified ) ): ?>
                                        <span class="sgd-pill sgd-pill-forest">✓ Kerja Terverifikasi</span>
                                    <?php endif; ?>
                                </div>
                                <div class="sgd-work-item-meta">
                                    <span><strong>PIC:</strong> <?php echo esc_html( $bj->blocker_owner_name ?: 'Belum ada PIC' ); ?></span>
                                    <span>• <?php echo esc_html( wp_trim_words( $bj->blocker_reason, 14 ) ); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if ( ! empty( $all_submitted_jobs ) || ! empty( $submitted_daily_tasks ) ): ?>
                        <div style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; color:var(--sgd-amber); margin-top:4px;">
                            📤 Submitted — Menunggu Verifikasi Supervisor
                        </div>
                        <?php foreach ( array_slice( $all_submitted_jobs, 0, 4 ) as $sj ): ?>
                            <div class="sgd-work-item is-amber">
                                <div class="sgd-work-item-top">
                                    <a href="<?php echo esc_url( $task_url( $sj ) ); ?>" class="sgd-work-item-title">
                                        <?php echo esc_html( $sj->title ); ?>
                                    </a>
                                    <span class="sgd-pill sgd-pill-amber">Submitted</span>
                                </div>
                                <div class="sgd-work-item-meta">
                                    <span>Disubmit oleh: <strong><?php echo esc_html( $sj->submitted_by_name ?: 'Teknisi' ); ?></strong> • Checklist <?php echo $sj->chk_done; ?>/<?php echo $sj->chk_total; ?></span>
                                </div>
                                <div class="sgd-work-item-actions">
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="sgd_action" value="sgd_verify_quest_work">
                                        <input type="hidden" name="task_id" value="<?php echo (int) $sj->id; ?>">
                                        <input type="hidden" name="verify_mode" value="verify_and_close">
                                        <input type="hidden" name="auto_check_checklist" value="1">
                                        <input type="hidden" name="redirect_to" value="home">
                                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">✅ Verifikasi</button>
                                    </form>
                                    <a href="<?php echo esc_url( $task_url( $sj ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">Periksa ➔</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if ( empty( $all_blocked_jobs ) && empty( $all_submitted_jobs ) && empty( $submitted_daily_tasks ) ): ?>
                        <div class="sgd-empty-state">
                            ✅ Tidak ada pekerjaan terblokir maupun antrean verifikasi yang menumpuk.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

    </section>

    <!-- UPCOMING SCHEDULED TASKS PREVIEW (Tasks scheduled for a future date > $view_date) -->
    <?php
    $upcoming_preview = ( $lens === 'technician' ) ? $my_upcoming_jobs : $all_upcoming_jobs;
    if ( ! empty( $upcoming_preview ) ):
        usort( $upcoming_preview, fn( $a, $b ) => strcmp( $a->scheduled_date, $b->scheduled_date ) );
    ?>
        <details class="sgd-work-panel" style="margin-top:-6px;">
            <summary class="sgd-work-panel-header" style="cursor:pointer; list-style:none;">
                <span class="sgd-work-panel-title">📅 Jadwal Mendatang — Akan Muncul Otomatis pada Tanggalnya</span>
                <span class="sgd-pill sgd-pill-charcoal"><?php echo count( $upcoming_preview ); ?> Tugas Terjadwal</span>
            </summary>
            <div class="sgd-work-panel-body">
                <?php foreach ( array_slice( $upcoming_preview, 0, 8 ) as $up ):
                    $up_assigned_names = [];
                    foreach ( array_filter( array_map( 'intval', explode( ',', $up->assigned_members ?? '' ) ) ) as $uid_u ) {
                        $uu = get_user_by( 'id', $uid_u );
                        if ( $uu ) $up_assigned_names[] = $uu->display_name;
                    }
                ?>
                    <div class="sgd-work-item">
                        <div class="sgd-work-item-top">
                            <a href="<?php echo esc_url( $task_url( $up ) ); ?>" class="sgd-work-item-title">
                                <?php echo esc_html( $up->title ); ?>
                            </a>
                            <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'home', 'sgd_date' => $up->scheduled_date ], home_url( '/' ) ) ); ?>" class="sgd-pill sgd-pill-forest" style="text-decoration:none;" title="Pratinjau tampilan tanggal ini">
                                📅 <?php echo esc_html( date( 'd M Y', strtotime( $up->scheduled_date ) ) ); ?> ➔
                            </a>
                        </div>
                        <div class="sgd-work-item-meta">
                            <span>👤 Ditugaskan ke: <strong><?php echo esc_html( ! empty( $up_assigned_names ) ? implode( ', ', $up_assigned_names ) : 'Tim' ); ?></strong></span>
                            <span>• Grup: <strong><?php echo esc_html( $up->team_name ?: 'Tim' ); ?></strong></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </details>
    <?php endif; ?>

    <!-- =========================================================================
         4. RANKINGS, ACHIEVEMENTS & REWARDS — EXPLICITLY BELOW THE WORK (GOLD)
         ========================================================================= -->
    <div class="sgd-rewards-divider">
        <span>🏆 Pencapaian, Peringkat & Apresiasi Tim</span>
    </div>

    <section class="sgd-rewards-below-grid">

        <!-- Gold Card 1: Personal Level & Achievements -->
        <div class="sgd-work-panel panel-gold">
            <div class="sgd-work-panel-header">
                <h3 class="sgd-work-panel-title">⭐ Pencapaian & Progres</h3>
                <a href="<?php echo esc_url( sgd_get_portal_url( 'achievements' ) ); ?>" style="font-size:12px; font-weight:700; color:#7D5D14; text-decoration:none;">
                    Lencana ➔
                </a>
            </div>
            <div class="sgd-work-panel-body">
                <div style="display:flex; justify-content:space-between; align-items:baseline;">
                    <div>
                        <span style="font-size:20px; font-weight:800; color:#7D5D14;">Level <?php echo (int) $home_xp['level']; ?></span>
                        <span style="font-size:12px; color:var(--sgd-text-muted); margin-left:6px;"><?php echo esc_html( $home_xp['title'] ); ?></span>
                    </div>
                    <span class="sgd-pill sgd-pill-gold"><?php echo (int) $home_xp['percent']; ?>%</span>
                </div>
                <div class="sgd-gold-progress-track">
                    <div class="sgd-gold-progress-fill" style="width:<?php echo (int) $home_xp['percent']; ?>%;"></div>
                </div>
                <div style="display:flex; justify-content:space-between; font-size:11.5px; color:var(--sgd-text-muted);">
                    <span><?php echo number_format( $home_xp['xp_in_level'] ); ?> / <?php echo number_format( $home_xp['xp_needed'] ); ?> XP</span>
                    <span><?php echo (int) $home_xp['ach_count']; ?> Pencapaian · Total <?php echo number_format( $home_xp['total_xp'] ); ?> XP</span>
                </div>
            </div>
        </div>

        <!-- Gold Card 2: Team Rankings (Top 3) -->
        <div class="sgd-work-panel panel-gold">
            <div class="sgd-work-panel-header">
                <h3 class="sgd-work-panel-title">👑 Peringkat Tim (Top 3)</h3>
                <a href="<?php echo esc_url( sgd_get_portal_url( 'leaderboard' ) ); ?>" style="font-size:12px; font-weight:700; color:#7D5D14; text-decoration:none;">
                    Lengkap ➔
                </a>
            </div>
            <div class="sgd-work-panel-body" style="gap:7px;">
                <?php
                $medals = [ '🥇', '🥈', '🥉' ];
                foreach ( $leaderboard_top as $idx => $lu ):
                    $is_me = ( (int) ( $lu['user_id'] ?? 0 ) === (int) $user_id );
                ?>
                    <div class="sgd-rank-mini-row <?php echo $is_me ? 'is-me' : ''; ?>">
                        <div style="display:flex; align-items:center; gap:8px; min-width:0;">
                            <span><?php echo $medals[ $idx ] ?? '#' . ( $idx + 1 ); ?></span>
                            <strong style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?php echo esc_html( $lu['display_name'] ); ?></strong>
                        </div>
                        <span style="font-weight:700; color:#7D5D14; white-space:nowrap;">
                            <?php echo number_format( $lu['total_xp'] ); ?> XP
                        </span>
                    </div>
                <?php endforeach; ?>
                <div style="font-size:11.5px; color:var(--sgd-text-muted); text-align:right; margin-top:2px;">
                    Posisi Anda: <strong style="color:#7D5D14;">#<?php echo (int) $my_rank; ?></strong> dari <?php echo count( $leaderboard_all ); ?> anggota
                </div>
            </div>
        </div>

        <!-- Gold Card 3: Rewards & Consistency -->
        <div class="sgd-work-panel panel-gold">
            <div class="sgd-work-panel-header">
                <h3 class="sgd-work-panel-title">🎁 Poin & Rewards</h3>
                <a href="<?php echo esc_url( sgd_get_portal_url( 'shop' ) ); ?>" style="font-size:12px; font-weight:700; color:#7D5D14; text-decoration:none;">
                    Tukar Reward ➔
                </a>
            </div>
            <div class="sgd-work-panel-body" style="gap:8px;">
                <div style="display:flex; justify-content:space-between; align-items:center;">
                    <span style="font-size:12.5px; color:var(--sgd-text-muted);">Saldo Poin Apresiasi</span>
                    <strong style="font-size:18px; color:#7D5D14;"><?php echo number_format( $diamonds ); ?> 💎</strong>
                </div>
                <div style="display:flex; justify-content:space-between; align-items:center; font-size:12.5px;">
                    <span style="color:var(--sgd-text-muted);">Konsistensi Harian</span>
                    <span class="sgd-pill sgd-pill-gold">🔥 <?php echo (int) $home_streak['current']; ?> Hari<?php echo $home_streak['bonus_percent'] > 0 ? ' (+' . (int) $home_streak['bonus_percent'] . '% XP)' : ''; ?></span>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:4px;">
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'shop' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-achievement">
                        🎁 Katalog Reward
                    </a>
                    <?php if ( ! $has_spun_wheel_today ):
                        $home_wheel_elig = function_exists( 'sgd_get_user_wheel_eligibility' ) ? sgd_get_user_wheel_eligibility( $user_id ) : [ 'unlocked' => true ];
                    ?>
                        <?php if ( ! empty( $home_wheel_elig['unlocked'] ) ): ?>
                            <a href="<?php echo esc_url( sgd_get_portal_url( 'wheel' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-green">
                                🎰 Bonus Harian (Siap!)
                            </a>
                        <?php else: ?>
                            <a href="<?php echo esc_url( sgd_get_portal_url( 'wheel' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue" title="<?php echo esc_attr( $home_wheel_elig['reason'] ?? 'Selesaikan tugas harian dulu' ); ?>">
                                🔒 Bonus Harian
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <a href="<?php echo esc_url( sgd_get_portal_url( 'wheel' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">
                            ✅ Bonus Harian (Diklaim)
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </section>

    <!-- QUICK CREATE TASK MODAL (Directly from Hari Ini — Requires Registered & Approved Project) -->
    <?php
    $home_approved_projs = function_exists( 'sgd_get_approved_projects' ) ? sgd_get_approved_projects() : ( function_exists( 'sgd_get_projects' ) ? sgd_get_projects( false ) : [] );
    $home_reg_proj_url   = add_query_arg( [ 'sgd_page' => 'pmo', 'register_project' => '1' ], home_url( '/' ) ) . '#sgd-register-project';
    $home_todo_nonce     = wp_create_nonce( 'sgd_todo_list_action' );
    ?>
    <div class="sgd-modal-backdrop sgd-add-task-sgd-theme" id="sgd-modal-quick-create-task" onclick="if(event.target===this) this.classList.remove('open');">
        <div class="sgd-modal-box" style="max-width:520px;">
            <div class="sgd-modal-header">
                <h3 class="sgd-modal-title">Buat Tugas Baru</h3>
                <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-modal-quick-create-task').classList.remove('open');">&times;</button>
            </div>
            <?php if ( empty( $home_approved_projs ) ): ?>
                <div class="sgd-modal-body" style="display:flex; flex-direction:column; gap:12px;">
                    <span class="sgd-fig-pill is-amber" style="align-self:flex-start;">Prasyarat Pembuatan Tugas</span>
                    <div>
                        <strong style="display:block; font-size:15px; color:var(--fig-ink);">Daftarkan proyek terlebih dahulu</strong>
                        <p style="margin:4px 0 0; font-size:13px; color:var(--fig-muted);">Manager dan Direktur wajib mendaftarkan proyek (dan disetujui Direktur) sebelum dapat membuat tugas baru.</p>
                    </div>
                    <div style="display:flex; justify-content:flex-end; gap:8px;">
                        <button type="button" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary" onclick="document.getElementById('sgd-modal-quick-create-task').classList.remove('open');">Tutup</button>
                        <a href="<?php echo esc_url( $home_reg_proj_url ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">+ Daftar Proyek / Operasi</a>
                    </div>
                </div>
            <?php else: ?>
                <form method="post" action="<?php echo esc_url( sgd_get_portal_url( 'todo-list' ) ); ?>">
                    <input type="hidden" name="sgd_action" value="sgd_todo_save">
                    <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $home_todo_nonce ); ?>">
                    <input type="hidden" name="return_page" value="todo-list">
                    <input type="hidden" name="status" value="open">
                    <div class="sgd-modal-body" style="display:flex; flex-direction:column; gap:10px;">
                        <div class="sgd-form-group" style="margin:0;">
                            <label class="sgd-form-label" for="quick-task-project">
                                Proyek Terdaftar * <a href="<?php echo esc_url( $home_reg_proj_url ); ?>" style="color:var(--fig-forest); font-weight:700; margin-left:4px;">+ Daftar baru</a>
                            </label>
                            <select name="project_id" id="quick-task-project" class="sgd-form-select" required>
                                <option value="">— Pilih Proyek Terdaftar * —</option>
                                <?php foreach ( $home_approved_projs as $hp ): ?>
                                    <option value="<?php echo (int) $hp->id; ?>"><?php echo esc_html( $hp->name ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="sgd-form-group" style="margin:0;">
                            <label class="sgd-form-label" for="quick-task-title">Judul Tugas *</label>
                            <input type="text" name="title" id="quick-task-title" class="sgd-form-input" placeholder="Contoh: Cek panel genset lantai dasar" required maxlength="255">
                        </div>

                        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                            <div class="sgd-form-group" style="margin:0;">
                                <label class="sgd-form-label" for="quick-task-assignee">Ditugaskan ke</label>
                                <select name="assigned_to" id="quick-task-assignee" class="sgd-form-select">
                                    <option value="0">Semua Tim</option>
                                    <?php foreach ( $all_users_list as $au ): ?>
                                        <option value="<?php echo (int) $au->ID; ?>"><?php echo esc_html( $au->display_name ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="sgd-form-group" style="margin:0;">
                                <label class="sgd-form-label" for="quick-task-reward">Imbalan (Gems)</label>
                                <input type="number" name="reward" id="quick-task-reward" class="sgd-form-input" value="200" min="0" step="50">
                            </div>
                        </div>

                        <div class="sgd-form-group" style="margin:0;">
                            <label class="sgd-form-label" for="quick-task-deadline">Tenggat Waktu (Opsional)</label>
                            <input type="date" name="deadline" id="quick-task-deadline" class="sgd-form-input" value="<?php echo esc_attr( $view_date ); ?>">
                        </div>

                        <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:6px;">
                            <button type="button" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary" onclick="document.getElementById('sgd-modal-quick-create-task').classList.remove('open');">Batal</button>
                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Simpan Tugas</button>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>

</div>
