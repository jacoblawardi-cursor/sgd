<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! is_user_logged_in() ) {
    echo '<div class="sgd-flash-banner sgd-flash-error">⚠️ Silakan masuk untuk melihat daftar tugas Anda.</div>';
    return;
}

$current_user    = wp_get_current_user();
$current_user_id = (int) $current_user->ID;
$current_user_lv = function_exists( 'sgd_get_todo_user_level' ) ? sgd_get_todo_user_level( $current_user_id ) : 1;
$can_manage      = function_exists( 'sgd_user_can_manage_todo_list' ) ? sgd_user_can_manage_todo_list( $current_user_id ) : current_user_can( 'administrator' );
$all_projects    = function_exists( 'sgd_get_projects' ) ? sgd_get_projects( false ) : [];
$projects_by_id  = [];
foreach ( $all_projects as $pr ) {
    $projects_by_id[ (int) $pr->id ] = $pr;
}
$all_guilds      = function_exists( 'sgd_get_guilds' ) ? sgd_get_guilds() : [];
$guilds_by_id    = [];
foreach ( $all_guilds as $gl ) {
    $guilds_by_id[ (int) $gl->id ] = $gl;
}

// Fetch To Do List items assigned to the current user (directly or All Heroes)
$my_items = function_exists( 'sgd_get_todo_list_items' )
    ? sgd_get_todo_list_items( [ 'assigned_for' => $current_user_id ] )
    : [];

usort( $my_items, function( $a, $b ) use ( $current_user_id ) {
    $a_open = ( $a->status !== 'closed' ) ? 1 : 0;
    $b_open = ( $b->status !== 'closed' ) ? 1 : 0;
    if ( $a_open !== $b_open ) {
        return $b_open - $a_open;
    }
    $a_direct = ( (int) $a->assigned_to === $current_user_id ) ? 1 : 0;
    $b_direct = ( (int) $b->assigned_to === $current_user_id ) ? 1 : 0;
    if ( $a_direct !== $b_direct ) {
        return $b_direct - $a_direct;
    }
    $a_dl = ! empty( $a->deadline ) && $a->deadline !== '0000-00-00' ? $a->deadline : '9999-12-31';
    $b_dl = ! empty( $b->deadline ) && $b->deadline !== '0000-00-00' ? $b->deadline : '9999-12-31';
    if ( $a_dl !== $b_dl ) {
        return strcmp( $a_dl, $b_dl );
    }
    return (int) $b->id - (int) $a->id;
} );

$open_cnt    = 0;
$pending_cnt = 0;
$closed_cnt  = 0;
$overdue_cnt = 0;
$urgent_cnt  = 0;
foreach ( $my_items as $mi ) {
    $mi_st = (string) ( $mi->status ?? 'open' );
    if ( $mi_st === 'closed' ) {
        $closed_cnt++;
    } elseif ( $mi_st === 'pending_verification' ) {
        $pending_cnt++;
    } else {
        $open_cnt++;
    }
    if ( ! empty( $mi->is_urgent ) && $mi_st !== 'closed' ) {
        $urgent_cnt++;
    }
    if ( in_array( $mi_st, [ 'open', 'needs_revision' ], true ) ) {
        $dl_chk = function_exists( 'sgd_get_todo_deadline_meta' ) ? sgd_get_todo_deadline_meta( $mi->deadline ?? '', $mi->status ) : [ 'is_overdue' => false ];
        if ( ! empty( $dl_chk['is_overdue'] ) ) {
            $overdue_cnt++;
        }
    }
}

// Fetch assigned Daily Tasks (Tugas Harian from wp_sgd_tasks)
global $wpdb;
$today_ymd         = current_time( 'Y-m-d' );
$table_dt          = $wpdb->prefix . 'sgd_tasks';
$my_daily_tasks    = [];
$daily_open_cnt    = 0;
$daily_pending_cnt = 0;
$daily_done_cnt    = 0;
if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_dt'" ) === $table_dt ) {
    $my_daily_tasks = (array) $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM `$table_dt`
         WHERE type = 'daily'
           AND (assigned_to = %d OR assigned_to = 0)
         ORDER BY (status IN ('open', 'in_progress', 'needs_revision')) DESC, (status IN ('submitted', 'pending_verification')) DESC, (assigned_to = %d) DESC, id DESC",
        $current_user_id,
        $current_user_id
    ) );
    foreach ( $my_daily_tasks as $dt_it ) {
        $dt_st = (string) ( $dt_it->status ?? 'open' );
        if ( $dt_st === 'completed' ) {
            $daily_done_cnt++;
            $closed_cnt++;
        } elseif ( in_array( $dt_st, [ 'submitted', 'pending_verification' ], true ) ) {
            $daily_pending_cnt++;
            $pending_cnt++;
        } else {
            $daily_open_cnt++;
            $open_cnt++;
        }
    }
}
$total_all_tasks = count( $my_items ) + count( $my_daily_tasks );

// Default to Aktif when there are active tasks (so newly assigned work appears immediately at top); fall back to Semua if 0 active
$default_filter = ( $open_cnt > 0 ) ? 'open' : 'all';

// Daily Spin Wheel (Bonus Harian) status
$has_spun_today_task = ( get_user_meta( $current_user_id, 'sgd_last_wheel_spin', true ) === $today_ymd );
$wheel_elig_task     = function_exists( 'sgd_get_user_wheel_eligibility' )
    ? sgd_get_user_wheel_eligibility( $current_user_id )
    : [ 'unlocked' => false, 'completed_today' => 0, 'required_today' => 1, 'reason' => '' ];
$wheel_url = function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( 'wheel' ) : home_url( '/?sgd_page=wheel' );

$todo_nonce = wp_create_nonce( 'sgd_todo_list_action' );
$task_url   = function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( 'task' ) : home_url( '/?sgd_page=task' );
$todo_url   = function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( 'todo-list' ) : home_url( '/?sgd_page=todo-list' );
$ico        = function_exists( 'sgd_figma_icon' ) ? 'sgd_figma_icon' : null;
?>

<div class="sgd-mytask-wrap">

    <!-- PAGE HEADER (FIGMA 60:711 — TUGAS SAYA) -->
    <div class="sgd-fig-page-head">
        <div>
            <h1 class="sgd-fig-h1">Tugas Saya</h1>
            <p class="sgd-fig-sub">
                <?php echo (int) $open_cnt; ?> aktif dari <?php echo (int) $total_all_tasks; ?> tugas
            </p>
        </div>
        <?php if ( $can_manage ): ?>
            <div class="sgd-mytask-header-actions">
                <a href="<?php echo esc_url( $todo_url ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">
                    <?php echo $ico ? $ico( 'shield', 15 ) : ''; ?> Semua To Do List
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- SEARCH & 5 EXACT FIGMA FILTER PILLS: Semua, Aktif, Mendesak, Terlambat, Selesai -->
    <div class="sgd-todo-toolbar">
        <div class="sgd-fig-search-box">
            <span class="sgd-fig-search-ico"><?php echo $ico ? $ico( 'search', 18 ) : ''; ?></span>
            <input type="text"
                   id="sgd-mytask-search"
                   class="sgd-fig-search-input"
                   placeholder="Cari tugas atau proyek"
                   autocomplete="off">
        </div>

        <div class="sgd-todo-filter-pills sgd-fig-five-pills" id="sgd-mytask-filter-pills">
            <button type="button" class="sgd-todo-pill <?php echo $default_filter === 'all' ? 'is-active' : ''; ?>" data-filter="all">
                Semua <span><?php echo (int) $total_all_tasks; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill <?php echo $default_filter === 'open' ? 'is-active' : ''; ?>" data-filter="open">
                Aktif <span><?php echo (int) $open_cnt; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill" data-filter="urgent">
                Mendesak <span><?php echo (int) $urgent_cnt; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill" data-filter="overdue">
                Terlambat <span><?php echo (int) $overdue_cnt; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill" data-filter="closed">
                Selesai <span><?php echo (int) $closed_cnt; ?></span>
            </button>
        </div>
    </div>

    <!-- COMPACT BONUS HARIAN STRIP (ONLY WHEN UNLOCKED & UNCLAIMED TODAY) -->
    <?php if ( ! $has_spun_today_task && ! empty( $wheel_elig_task['unlocked'] ) ): ?>
        <a href="<?php echo esc_url( $wheel_url ); ?>" class="sgd-fig-daily-strip" style="margin-top:0; margin-bottom:14px;">
            <?php echo $ico ? $ico( 'gift', 18 ) : '🎰'; ?>
            <span>Bonus Harian terbuka &middot; Putar roda hadiah</span>
            <?php echo $ico ? $ico( 'chevron', 17 ) : '›'; ?>
        </a>
    <?php endif; ?>

    <!-- STACKED TASK GROUPS (DAILY & PROJECT) -->
    <div class="sgd-mytask-groups" id="sgd-mytask-list">
        <?php if ( empty( $my_items ) && empty( $my_daily_tasks ) ): ?>
            <div class="sgd-fig-card" style="text-align:center; padding:28px 16px;">
                <strong style="display:block; font-size:15px; color:var(--fig-ink); margin-bottom:4px;">Belum ada tugas yang ditugaskan</strong>
                <p style="font-size:13px; color:var(--fig-muted); margin:0;">Semua tugas harian dan To Do List yang diberikan oleh Direktur atau Manager akan muncul di sini.</p>
            </div>
        <?php else: ?>

            <?php if ( ! empty( $my_daily_tasks ) ): ?>
                <section class="sgd-mytask-project-group is-daily-group" data-project-id="daily">
                    <button type="button"
                            class="sgd-mytask-group-header"
                            aria-expanded="true"
                            onclick="(function(btn){var sec=btn.closest('.sgd-mytask-project-group');if(!sec)return;var closed=sec.classList.toggle('is-collapsed');btn.setAttribute('aria-expanded',closed?'false':'true');})(this);">
                        <span class="sgd-mytask-group-name">TUGAS HARIAN</span>
                        <span class="sgd-mytask-group-context">
                            <?php echo $ico ? $ico( 'clock', 13 ) : ''; ?>
                            <span>reset 00.00</span>
                        </span>
                    </button>

                    <div class="sgd-mytask-list">
                        <?php foreach ( $my_daily_tasks as $dt ):
                            $dt_st        = (string) ( $dt->status ?? 'open' );
                            $dt_is_sub    = in_array( $dt_st, [ 'submitted', 'pending_verification' ], true );
                            $dt_is_comp   = ( $dt_st === 'completed' );
                            $dt_is_done   = ( $dt_is_comp || $dt_is_sub );
                            $dt_data_st   = $dt_is_comp ? 'closed' : ( $dt_is_sub ? 'pending' : 'open' );
                            $dt_is_rev    = ( $dt_st === 'needs_revision' );
                            $dt_xp        = ! empty( $dt->reward_xp ) ? (int) $dt->reward_xp : ( ! empty( $dt->reward_diamonds ) ? (int) $dt->reward_diamonds : 200 );
                            $dt_help_st   = (string) ( $dt->help_status ?: 'none' );
                            $dt_proof     = trim( (string) ( $dt->proof_image_url ?? '' ) );
                            $dt_notes     = trim( (string) ( $dt->proof_notes ?? '' ) );
                            $dt_comp_u    = ! empty( $dt->completed_by ) ? get_user_by( 'id', (int) $dt->completed_by ) : null;
                            $dt_comp_fmt  = ( ! empty( $dt->completed_time ) && function_exists( 'sgd_format_todo_completed_at' ) ) ? sgd_format_todo_completed_at( $dt->completed_time ) : '';
                            $dt_has_evid  = ( $dt_proof !== '' || $dt_notes !== '' );
                            $dt_ver_u     = ! empty( $dt->verified_by ) ? get_user_by( 'id', (int) $dt->verified_by ) : null;
                            $dt_ver_raw   = ! empty( $dt->verified_time ) ? $dt->verified_time : ( ! empty( $dt->verified_at ) ? $dt->verified_at : '' );
                            $dt_ver_at    = ( $dt_ver_raw !== '' && function_exists( 'sgd_format_todo_completed_at' ) ) ? sgd_format_todo_completed_at( $dt_ver_raw ) : $dt_comp_fmt;
                            $dt_is_ver    = ( $dt_is_comp && ( $dt_ver_u || $dt_ver_raw !== '' || $dt_has_evid ) );
                            $dt_search    = strtolower( $dt->title . ' tugas harian rutin berulang ' . ( $dt->category ?? '' ) . ' ' . ( $dt->description ?? '' ) . ' ' . $dt_notes );
                            $dt_asgn_u    = ! empty( $dt->assigned_to ) ? get_user_by( 'id', (int) $dt->assigned_to ) : null;
                            $dt_detail    = [
                                'kind'        => 'daily',
                                'id'          => (int) $dt->id,
                                'title'       => (string) $dt->title,
                                'project'     => 'Tugas Harian · Berulang setiap hari',
                                'statusKey'   => $dt_is_comp ? 'closed' : ( $dt_is_sub ? 'pending' : ( $dt_is_rev ? 'revision' : 'open' ) ),
                                'statusLabel' => $dt_is_ver ? 'Terverifikasi' : ( $dt_is_comp ? 'Selesai' : ( $dt_is_sub ? 'Menunggu verifikasi' : ( $dt_is_rev ? 'Perlu revisi' : 'Aktif' ) ) ),
                                'isVerified'  => (bool) $dt_is_ver,
                                'verifiedBy'  => $dt_ver_u ? $dt_ver_u->display_name : 'Supervisor',
                                'verifiedAt'  => $dt_ver_at,
                                'rewardLabel' => '+' . number_format( $dt_xp ) . ' XP',
                                'rewardVal'   => (int) $dt_xp,
                                'assignee'    => $dt_asgn_u ? $dt_asgn_u->display_name : 'Semua Tim',
                                'deadline'    => 'Berulang setiap hari · reset 00.00',
                                'metaLabel'   => 'Jadwal',
                                'metaValue'   => 'Rutin Harian' . ( ! empty( $dt->category ) ? ' · ' . (string) $dt->category : '' ),
                                'scope'       => trim( (string) ( $dt->description ?? '' ) ),
                                'opNote'      => 'Tugas rutin ini otomatis muncul kembali setiap hari pukul 00.00 WIB. Kirim foto bukti penyelesaian hari ini untuk menjaga streak harian.',
                                'revNote'     => $dt_is_rev ? trim( (string) ( $dt->verification_notes ?? '' ) ) : '',
                                'helpStatus'  => $dt_help_st,
                                'helpNotes'   => trim( (string) ( $dt->help_notes ?? '' ) ),
                                'canFinish'   => ! $dt_is_done,
                                'minLevel'    => 1,
                                'isUrgent'    => false,
                                'proofSrc'    => $dt_proof,
                                'proofBy'     => $dt_comp_u ? $dt_comp_u->display_name : '',
                                'proofAt'     => $dt_comp_fmt,
                                'proofComment'=> $dt_notes,
                            ];
                        ?>
                            <div class="sgd-mytask-card sgd-fig-clickable-card <?php echo $dt_is_comp ? 'is-closed is-compact-done' : ( $dt_is_sub ? 'is-pending' : '' ); ?>"
                                 data-status="<?php echo esc_attr( $dt_data_st ); ?>"
                                 data-urgent="0"
                                 data-overdue="0"
                                 data-search="<?php echo esc_attr( $dt_search ); ?>"
                                 data-detail="<?php echo esc_attr( wp_json_encode( $dt_detail ) ); ?>"
                                 role="button"
                                 tabindex="0"
                                 aria-label="Lihat detail tugas: <?php echo esc_attr( $dt->title ); ?>">

                                <?php if ( $dt_is_comp ): ?>
                                    <!-- COMPACT COMPLETED CARD (MATCHING FIGMA TaskRowCompletedCollapsed) -->
                                    <div class="sgd-fig-done-row">
                                        <h3 class="sgd-fig-task-title"><?php echo esc_html( $dt->title ); ?></h3>
                                        <div class="sgd-fig-done-right">
                                            <span class="sgd-fig-pill is-green"><?php echo $ico ? $ico( 'check', 13 ) : '✓'; ?> <?php echo $dt_is_ver ? 'Terverifikasi' : 'Selesai'; ?></span>
                                        </div>
                                    </div>
                                    <?php if ( $dt_has_evid || $dt_help_st === 'dispatched' ): ?>
                                        <div class="sgd-fig-done-subrow">
                                            <span style="font-size:12.5px; color:var(--fig-muted);">
                                                <?php echo $dt_help_st === 'dispatched' ? 'Bantuan dikirim' : ( $dt_comp_fmt !== '' ? esc_html( $dt_comp_fmt ) : 'Terverifikasi' ); ?>
                                            </span>
                                            <?php if ( $dt_has_evid ): ?>
                                                <button type="button"
                                                        class="sgd-fig-link-cta sgd-proof-lightbox-trigger"
                                                        data-proof-src="<?php echo esc_url( $dt_proof ); ?>"
                                                        data-proof-title="<?php echo esc_attr( $dt->title ); ?>"
                                                        data-proof-by="<?php echo esc_attr( $dt_comp_u ? $dt_comp_u->display_name : '' ); ?>"
                                                        data-proof-at="<?php echo esc_attr( $dt_comp_fmt ); ?>"
                                                        data-proof-comment="<?php echo esc_attr( $dt_notes ); ?>">
                                                    <?php echo $ico ? $ico( 'doc', 15 ) : ''; ?>
                                                    <span>Detail bukti</span>
                                                    <?php echo $ico ? $ico( 'chevron', 15 ) : '›'; ?>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <!-- ACTIVE OR PENDING VERIFICATION CARD (MATCHING FIGMA TaskRowPendingVerification) -->
                                    <div class="sgd-fig-task-top">
                                        <div class="sgd-fig-task-title-col">
                                            <h3 class="sgd-fig-task-title"><?php echo esc_html( $dt->title ); ?></h3>
                                            <?php if ( ! empty( $dt->description ) ): ?>
                                                <div class="sgd-fig-task-desc"><?php echo esc_html( $dt->description ); ?></div>
                                            <?php endif; ?>
                                        </div>
                                        <span class="sgd-fig-pill is-gold">+<?php echo number_format( $dt_xp ); ?> XP</span>
                                    </div>

                                    <?php if ( $dt_is_rev && ! empty( $dt->verification_notes ) ): ?>
                                        <div class="sgd-fig-rev-note">
                                            <div class="sgd-fig-rev-title">Catatan supervisor</div>
                                            <div class="sgd-fig-rev-body"><?php echo esc_html( $dt->verification_notes ); ?></div>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ( $dt_help_st !== 'none' && ! empty( $dt->help_notes ) ): ?>
                                        <div class="sgd-todo-help-note-inline is-<?php echo esc_attr( $dt_help_st ); ?>" style="margin:0;">
                                            Kendala: <?php echo esc_html( $dt->help_notes ); ?>
                                        </div>
                                    <?php endif; ?>

                                    <div class="sgd-fig-task-sep"></div>

                                    <div class="sgd-fig-task-footer">
                                        <?php if ( $dt_is_sub ): ?>
                                            <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Menunggu verifikasi</span>
                                            <?php if ( $dt_has_evid ): ?>
                                                <button type="button"
                                                        class="sgd-fig-link-cta sgd-proof-lightbox-trigger"
                                                        data-proof-src="<?php echo esc_url( $dt_proof ); ?>"
                                                        data-proof-title="<?php echo esc_attr( $dt->title ); ?>"
                                                        data-proof-by="<?php echo esc_attr( $dt_comp_u ? $dt_comp_u->display_name : '' ); ?>"
                                                        data-proof-at="<?php echo esc_attr( $dt_comp_fmt ); ?>"
                                                        data-proof-comment="<?php echo esc_attr( $dt_notes ); ?>">
                                                    <?php echo $ico ? $ico( 'doc', 15 ) : ''; ?>
                                                    <span>Detail bukti</span>
                                                    <?php echo $ico ? $ico( 'chevron', 15 ) : '›'; ?>
                                                </button>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <?php if ( $dt_is_rev ): ?>
                                                <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Perlu revisi</span>
                                            <?php else: ?>
                                                <span class="sgd-fig-pill is-green">Aktif</span>
                                            <?php endif; ?>
                                            <div class="sgd-fig-task-actions">
                                                <button type="button"
                                                        class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary sgd-mytask-daily-help-btn"
                                                        data-task-id="<?php echo (int) $dt->id; ?>"
                                                        data-task-title="<?php echo esc_attr( $dt->title ); ?>"
                                                        data-help-notes="<?php echo esc_attr( (string) ( $dt->help_notes ?? '' ) ); ?>">
                                                    <?php echo $dt_help_st === 'requested' ? 'Ubah kendala' : 'Bantuan'; ?>
                                                </button>
                                                <button type="button"
                                                        class="sgd-btn sgd-btn-sm sgd-fig-btn-primary sgd-mytask-daily-finish-trigger"
                                                        data-task-id="<?php echo (int) $dt->id; ?>"
                                                        data-task-title="<?php echo esc_attr( $dt->title ); ?>"
                                                        data-task-xp="<?php echo (int) $dt_xp; ?>">
                                                    <?php echo $dt_is_rev ? 'Kirim ulang' : 'Kirim bukti'; ?>
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php
            $project_groups = [];
            foreach ( $my_items as $item ) {
                $pid = (int) ( $item->project_id ?? 0 );
                if ( $pid > 0 && ! isset( $projects_by_id[ $pid ] ) ) {
                    $pid = 0;
                }
                if ( ! isset( $project_groups[ $pid ] ) ) {
                    $p_obj = ( $pid > 0 ) ? $projects_by_id[ $pid ] : null;
                    $project_groups[ $pid ] = [
                        'project_id'  => $pid,
                        'name'        => $p_obj ? $p_obj->name : 'Umum / Tanpa Proyek',
                        'region'      => $p_obj && ! empty( $p_obj->region_label ) ? (string) $p_obj->region_label : '',
                        'open_cnt'    => 0,
                        'urgent_cnt'  => 0,
                        'overdue_cnt' => 0,
                        'items'       => [],
                    ];
                }
                $project_groups[ $pid ]['items'][] = $item;
                if ( $item->status !== 'closed' ) {
                    $project_groups[ $pid ]['open_cnt']++;
                    if ( ! empty( $item->is_urgent ) ) {
                        $project_groups[ $pid ]['urgent_cnt']++;
                    }
                    $dl_g = function_exists( 'sgd_get_todo_deadline_meta' ) ? sgd_get_todo_deadline_meta( $item->deadline ?? '', $item->status ) : [ 'is_overdue' => false ];
                    if ( ! empty( $dl_g['is_overdue'] ) ) {
                        $project_groups[ $pid ]['overdue_cnt']++;
                    }
                }
            }

            uasort( $project_groups, function( $a, $b ) {
                // Always prioritize groups that have active/open tasks at the top
                $a_has_open = $a['open_cnt'] > 0 ? 1 : 0;
                $b_has_open = $b['open_cnt'] > 0 ? 1 : 0;
                if ( $a_has_open !== $b_has_open ) return $b_has_open - $a_has_open;
                if ( $a['urgent_cnt'] !== $b['urgent_cnt'] ) return $b['urgent_cnt'] - $a['urgent_cnt'];
                $a_has_proj = $a['project_id'] > 0 ? 1 : 0;
                $b_has_proj = $b['project_id'] > 0 ? 1 : 0;
                if ( $a_has_proj !== $b_has_proj ) return $b_has_proj - $a_has_proj;
                return strcasecmp( $a['name'], $b['name'] );
            } );
            ?>

            <?php foreach ( $project_groups as $grp ): ?>
                <section class="sgd-mytask-project-group" data-project-id="<?php echo (int) $grp['project_id']; ?>">
                    <button type="button"
                            class="sgd-mytask-group-header"
                            aria-expanded="true"
                            onclick="(function(btn){var sec=btn.closest('.sgd-mytask-project-group');if(!sec)return;var closed=sec.classList.toggle('is-collapsed');btn.setAttribute('aria-expanded',closed?'false':'true');})(this);">
                        <span class="sgd-mytask-group-name"><?php echo esc_html( $grp['name'] ); ?></span>
                        <?php if ( $grp['region'] !== '' ): ?>
                            <span class="sgd-mytask-group-context">
                                <?php echo $ico ? $ico( 'pin', 13 ) : ''; ?>
                                <span><?php echo esc_html( $grp['region'] ); ?></span>
                            </span>
                        <?php endif; ?>
                    </button>

                    <div class="sgd-mytask-list">
                        <?php foreach ( $grp['items'] as $item ):
                            $item_st      = (string) ( $item->status ?? 'open' );
                            $is_pending   = ( $item_st === 'pending_verification' );
                            $is_closed    = ( $item_st === 'closed' );
                            $is_revision  = ( $item_st === 'needs_revision' );
                            $is_blocked   = ( $item_st === 'blocked' );
                            $is_open      = in_array( $item_st, [ 'open', 'needs_revision' ], true );
                            $data_status  = $is_closed ? 'closed' : ( $is_pending ? 'pending' : 'open' );
                            $is_direct    = ( (int) $item->assigned_to === $current_user_id );
                            $is_urgent    = ! empty( $item->is_urgent );
                            $min_level    = max( 1, (int) ( $item->min_level ?? 1 ) );
                            $guild_id     = (int) ( $item->guild_id ?? 0 );
                            $guild_obj    = ( $guild_id > 0 && isset( $guilds_by_id[ $guild_id ] ) ) ? $guilds_by_id[ $guild_id ] : null;
                            $guild_ok     = function_exists( 'sgd_user_matches_todo_guild' ) ? sgd_user_matches_todo_guild( $guild_id, $current_user_id ) : true;
                            $can_finish_u = $is_open && $is_urgent && $guild_ok && ( $current_user_lv >= $min_level );
                            $can_finish   = function_exists( 'sgd_user_can_finish_todo' ) ? sgd_user_can_finish_todo( $item, $current_user_id ) : ( $is_open && ( $can_finish_u || ( ! $is_urgent && ( $can_manage || $is_direct || (int) $item->assigned_to === 0 ) ) ) );
                            $completed_u  = ( ! empty( $item->completed_by ) ) ? get_user_by( 'id', (int) $item->completed_by ) : null;
                            $comp_at_fmt  = ( ! empty( $item->completed_at ) && function_exists( 'sgd_format_todo_completed_at' ) ) ? sgd_format_todo_completed_at( $item->completed_at ) : '';
                            $proof_photo  = trim( (string) ( $item->proof_photo_url ?? '' ) );
                            $proof_before = trim( (string) ( $item->proof_before_url ?? '' ) );
                            $prereq_lock  = function_exists( 'sgd_get_todo_prerequisite_lock' ) ? sgd_get_todo_prerequisite_lock( $item ) : [ 'locked' => false, 'prereq_title' => '', 'reason' => '' ];
                            $is_prereq_lk = ! empty( $prereq_lock['locked'] ) && ! $can_manage;
                            if ( $is_prereq_lk ) {
                                $can_finish = false;
                            }
                            $comp_comment = trim( (string) ( $item->completion_comment ?? '' ) );
                            $ver_notes    = trim( (string) ( $item->verification_notes ?? '' ) );
                            $help_st      = (string) ( $item->help_status ?: 'none' );
                            $blocker_cat  = trim( (string) ( $item->blocker_category ?? '' ) );
                            $blocker_imp  = trim( (string) ( $item->blocker_impact ?? '' ) );
                            $blocker_pic_u= ! empty( $item->blocker_pic ) ? get_user_by( 'id', (int) $item->blocker_pic ) : null;
                            $blocked_at_f = ( ! empty( $item->blocked_at ) && function_exists( 'sgd_format_todo_completed_at' ) ) ? sgd_format_todo_completed_at( $item->blocked_at ) : '';
                            $has_evid     = ( $proof_photo !== '' || $comp_comment !== '' );
                            $dl_meta      = function_exists( 'sgd_get_todo_deadline_meta' ) ? sgd_get_todo_deadline_meta( $item->deadline ?? '', $is_open ? 'open' : 'closed' ) : [ 'formatted' => '', 'tone' => 'none', 'tag' => '', 'is_overdue' => false ];
                            $item_ver_u   = ! empty( $item->verified_by ) ? get_user_by( 'id', (int) $item->verified_by ) : null;
                            $item_ver_at  = ( ! empty( $item->verified_at ) && function_exists( 'sgd_format_todo_completed_at' ) ) ? sgd_format_todo_completed_at( $item->verified_at ) : $comp_at_fmt;
                            $item_is_ver  = ( $is_closed && ( $item_ver_u || ! empty( $item->verified_at ) || $has_evid ) );
                            $search_str   = strtolower( $item->title . ' ' . $grp['name'] . ' ' . ( $is_urgent ? 'urgent mendesak' : '' ) . ' ' . ( $is_blocked ? 'terblokir blocked kendala' : '' ) . ' ' . $blocker_cat . ' ' . ( $dl_meta['formatted'] ?? '' ) . ' ' . ( $item->help_notes ?? '' ) . ' ' . $comp_comment . ' ' . $ver_notes );
                            $item_asgn_u  = ! empty( $item->assigned_to ) ? get_user_by( 'id', (int) $item->assigned_to ) : null;
                            $item_detail  = [
                                'kind'            => 'todo',
                                'id'              => (int) $item->id,
                                'title'           => (string) $item->title,
                                'project'         => $grp['name'] . ( $grp['region'] !== '' ? ' · ' . $grp['region'] : '' ),
                                'statusKey'       => $is_closed ? 'closed' : ( $is_pending ? 'pending' : ( $is_blocked ? 'blocked' : ( $is_revision ? 'revision' : 'open' ) ) ),
                                'statusLabel'     => $item_is_ver ? 'Terverifikasi' : ( $is_closed ? 'Selesai' : ( $is_pending ? 'Menunggu verifikasi' : ( $is_blocked ? 'Terblokir' : ( $is_revision ? 'Perlu revisi' : 'Aktif' ) ) ) ),
                                'isVerified'      => (bool) $item_is_ver,
                                'verifiedBy'      => $item_ver_u ? $item_ver_u->display_name : 'Supervisor',
                                'verifiedAt'      => $item_ver_at,
                                'isBlocked'       => (bool) $is_blocked,
                                'blockerCategory' => $blocker_cat !== '' ? $blocker_cat : 'Kendala lapangan',
                                'blockerImpact'   => $blocker_imp,
                                'blockerPic'      => $blocker_pic_u ? $blocker_pic_u->display_name : 'Koordinator / Supervisor',
                                'blockedAt'       => $blocked_at_f,
                                'rewardLabel'     => ( (int) $item->reward > 0 ) ? '+' . number_format( (int) $item->reward ) . ' Gems' : 'Tugas proyek',
                                'rewardVal'       => (int) $item->reward,
                                'assignee'        => $is_urgent ? 'Terbuka (Lv.' . $min_level . '+)' : ( $item_asgn_u ? $item_asgn_u->display_name : 'Semua Tim' ),
                                'deadline'        => ! empty( $dl_meta['formatted'] ) ? $dl_meta['formatted'] : 'Tanpa tenggat',
                                'metaLabel'       => $guild_obj ? 'Guild' : ( $is_urgent ? 'Syarat Level' : 'Prioritas' ),
                                'metaValue'       => $guild_obj ? $guild_obj->title : ( $is_urgent ? 'Min. Lv.' . $min_level : 'Standar' ),
                                'scope'           => trim( (string) ( $item->description ?? '' ) ),
                                'opNote'          => $guild_obj
                                    ? 'Khusus anggota guild ' . $guild_obj->title . '. Pastikan foto bukti jelas sebelum dikirim ke supervisor.'
                                    : ( $is_urgent
                                        ? 'Tugas mendesak terbuka untuk semua teknisi dengan minimal Level ' . $min_level . '.'
                                        : 'Pastikan hasil pekerjaan terdokumentasi dengan foto bukti sebelum dikirim untuk verifikasi.' ),
                                'revNote'         => $is_revision ? $ver_notes : '',
                                'helpStatus'      => $help_st,
                                'helpNotes'       => trim( (string) ( $item->help_notes ?? '' ) ),
                                'canFinish'       => (bool) $can_finish,
                                'minLevel'        => (int) $min_level,
                                'isUrgent'        => (bool) $is_urgent,
                                'proofSrc'        => $proof_photo,
                                'proofBeforeSrc'  => $proof_before,
                                'prereqLocked'    => (bool) $is_prereq_lk,
                                'prereqReason'    => (string) ( $prereq_lock['reason'] ?? '' ),
                                'proofBy'         => $completed_u ? $completed_u->display_name : '',
                                'proofAt'         => $comp_at_fmt,
                                'proofComment'    => $comp_comment,
                            ];
                        ?>
                            <div class="sgd-mytask-card sgd-fig-clickable-card <?php echo $is_closed ? 'is-closed is-compact-done' : ( $is_pending ? 'is-pending' : '' ); ?> <?php echo ( $is_open && $is_urgent ) ? 'is-urgent' : ''; ?> <?php echo ( $is_open && ! empty( $dl_meta['is_overdue'] ) ) ? 'is-overdue' : ''; ?>"
                                 data-status="<?php echo esc_attr( $data_status ); ?>"
                                 data-urgent="<?php echo ( $is_urgent && ! $is_closed ) ? '1' : '0'; ?>"
                                 data-overdue="<?php echo ( $is_open && ! empty( $dl_meta['is_overdue'] ) ) ? '1' : '0'; ?>"
                                 data-search="<?php echo esc_attr( $search_str ); ?>"
                                 data-detail="<?php echo esc_attr( wp_json_encode( $item_detail ) ); ?>"
                                 role="button"
                                 tabindex="0"
                                 aria-label="Lihat detail tugas: <?php echo esc_attr( $item->title ); ?>">

                                <?php if ( $is_closed ): ?>
                                    <!-- COMPACT COMPLETED CARD (FIGMA 60:711 cek bocor / cuci ac) -->
                                    <div class="sgd-fig-done-row">
                                        <h3 class="sgd-fig-task-title"><?php echo esc_html( $item->title ); ?></h3>
                                        <div class="sgd-fig-done-right">
                                            <span class="sgd-fig-pill is-green"><?php echo $ico ? $ico( 'check', 13 ) : '✓'; ?> <?php echo $item_is_ver ? 'Terverifikasi' : 'Selesai'; ?></span>
                                        </div>
                                    </div>
                                    <?php if ( $has_evid || $help_st === 'dispatched' || $can_manage ): ?>
                                        <div class="sgd-fig-done-subrow">
                                            <span style="font-size:12.5px; color:var(--fig-muted);">
                                                <?php
                                                if ( $help_st === 'dispatched' ) {
                                                    echo 'Bantuan dikirim';
                                                } elseif ( $comp_at_fmt !== '' ) {
                                                    echo esc_html( $comp_at_fmt );
                                                } else {
                                                    echo 'Terverifikasi';
                                                }
                                                ?>
                                            </span>
                                            <div class="sgd-fig-task-actions">
                                                <?php if ( $has_evid ): ?>
                                                    <button type="button"
                                                            class="sgd-fig-link-cta sgd-proof-lightbox-trigger"
                                                            data-proof-src="<?php echo esc_url( $proof_photo ); ?>"
                                                            data-proof-title="<?php echo esc_attr( $item->title ); ?>"
                                                            data-proof-by="<?php echo esc_attr( $completed_u ? $completed_u->display_name : '' ); ?>"
                                                            data-proof-at="<?php echo esc_attr( $comp_at_fmt ); ?>"
                                                            data-proof-comment="<?php echo esc_attr( $comp_comment ); ?>">
                                                        <?php echo $ico ? $ico( 'doc', 15 ) : ''; ?>
                                                        <span>Detail bukti</span>
                                                        <?php echo $ico ? $ico( 'chevron', 15 ) : '›'; ?>
                                                    </button>
                                                <?php endif; ?>
                                                <?php if ( $can_manage ): ?>
                                                    <form method="post" action="<?php echo esc_url( $task_url ); ?>" style="margin:0;">
                                                        <input type="hidden" name="sgd_action" value="sgd_todo_toggle_status">
                                                        <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                                                        <input type="hidden" name="return_page" value="task">
                                                        <input type="hidden" name="todo_id" value="<?php echo (int) $item->id; ?>">
                                                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">Buka lagi</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <!-- ACTIVE OR PENDING CARD -->
                                    <div class="sgd-fig-task-top">
                                        <div class="sgd-fig-task-title-col">
                                            <?php if ( $is_urgent || $guild_obj ): ?>
                                                <div style="display:flex; flex-wrap:wrap; align-items:center; gap:6px; margin-bottom:4px;">
                                                    <?php if ( $is_urgent ): ?>
                                                        <span class="sgd-fig-pill is-red">Mendesak · Lv.<?php echo (int) $min_level; ?>+</span>
                                                    <?php endif; ?>
                                                    <?php if ( $guild_obj ): ?>
                                                        <span class="sgd-fig-pill is-neutral"><?php echo esc_html( $guild_obj->title ); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                            <h3 class="sgd-fig-task-title"><?php echo esc_html( $item->title ); ?></h3>
                                            <?php if ( ! empty( $dl_meta['formatted'] ) || $help_st === 'requested' ): ?>
                                                <div class="sgd-fig-task-meta-line">
                                                    <?php if ( ! empty( $dl_meta['formatted'] ) ): ?>
                                                        <span style="<?php echo ! empty( $dl_meta['is_overdue'] ) ? 'color:var(--fig-red-ink); font-weight:600;' : ''; ?>">
                                                            Tenggat <?php echo esc_html( $dl_meta['formatted'] ); ?>
                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if ( $help_st === 'requested' ): ?>
                                                        <span class="sgd-fig-pill is-red"><span class="sgd-fig-dot"></span> Butuh bantuan</span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <?php if ( (int) $item->reward > 0 ): ?>
                                            <span class="sgd-fig-pill is-gold">+<?php echo number_format( (int) $item->reward ); ?> Gems</span>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ( $is_revision && $ver_notes !== '' ): ?>
                                        <div class="sgd-fig-rev-note">
                                            <div class="sgd-fig-rev-title">Catatan supervisor</div>
                                            <div class="sgd-fig-rev-body"><?php echo esc_html( $ver_notes ); ?></div>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ( $is_blocked ): ?>
                                        <div class="sgd-fig-rev-note">
                                            <div class="sgd-fig-rev-title">Kendala dikonfirmasi<?php echo $blocker_cat !== '' ? ' · ' . esc_html( $blocker_cat ) : ''; ?></div>
                                            <div class="sgd-fig-rev-body"><?php echo esc_html( ! empty( $item->help_notes ) ? $item->help_notes : 'Menunggu tindak lanjut koordinator.' ); ?></div>
                                        </div>
                                    <?php elseif ( $help_st !== 'none' && ! empty( $item->help_notes ) ): ?>
                                        <div class="sgd-fig-rev-note">
                                            <div class="sgd-fig-rev-title"><?php echo $blocker_cat !== '' ? 'Kendala dilaporkan · ' . esc_html( $blocker_cat ) : 'Bantuan / kendala'; ?></div>
                                            <div class="sgd-fig-rev-body"><?php echo esc_html( $item->help_notes ); ?></div>
                                        </div>
                                    <?php endif; ?>

                                    <div class="sgd-fig-task-sep"></div>

                                    <div class="sgd-fig-task-footer">
                                        <?php if ( $is_blocked ): ?>
                                            <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Terblokir</span>
                                            <span class="sgd-fig-link-cta" style="pointer-events:none;">
                                                <span>Detail terblokir</span>
                                                <?php echo $ico ? $ico( 'chevron', 15 ) : '›'; ?>
                                            </span>
                                        <?php elseif ( $is_pending ): ?>
                                            <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Menunggu verifikasi</span>
                                            <?php if ( $has_evid ): ?>
                                                <button type="button"
                                                        class="sgd-fig-link-cta sgd-proof-lightbox-trigger"
                                                        data-proof-src="<?php echo esc_url( $proof_photo ); ?>"
                                                        data-proof-title="<?php echo esc_attr( $item->title ); ?>"
                                                        data-proof-by="<?php echo esc_attr( $completed_u ? $completed_u->display_name : '' ); ?>"
                                                        data-proof-at="<?php echo esc_attr( $comp_at_fmt ); ?>"
                                                        data-proof-comment="<?php echo esc_attr( $comp_comment ); ?>">
                                                    <?php echo $ico ? $ico( 'doc', 15 ) : ''; ?>
                                                    <span>Detail bukti</span>
                                                    <?php echo $ico ? $ico( 'chevron', 15 ) : '›'; ?>
                                                </button>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <?php if ( $is_revision ): ?>
                                                <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Perlu revisi</span>
                                            <?php else: ?>
                                                <span class="sgd-fig-pill is-green">Aktif</span>
                                            <?php endif; ?>

                                            <div class="sgd-fig-task-actions">
                                                <button type="button"
                                                        class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary sgd-mytask-help-btn"
                                                        data-todo-id="<?php echo (int) $item->id; ?>"
                                                        data-todo-title="<?php echo esc_attr( $item->title ); ?>"
                                                        data-help-notes="<?php echo esc_attr( (string) ( $item->help_notes ?? '' ) ); ?>">
                                                    <?php echo $help_st === 'requested' ? 'Ubah kendala' : 'Bantuan'; ?>
                                                </button>

                                                <?php if ( $is_prereq_lk ): ?>
                                                    <span class="sgd-fig-pill is-neutral" title="<?php echo esc_attr( $prereq_lock['reason'] ); ?>">
                                                        <?php echo $ico ? $ico( 'lock', 12 ) : '🔒'; ?> Prasyarat belum selesai
                                                    </span>
                                                <?php elseif ( $can_finish ): ?>
                                                    <button type="button"
                                                            class="sgd-btn sgd-btn-sm sgd-fig-btn-primary sgd-mytask-finish-trigger"
                                                            data-todo-id="<?php echo (int) $item->id; ?>"
                                                            data-todo-title="<?php echo esc_attr( $item->title ); ?>"
                                                            data-todo-reward="<?php echo (int) $item->reward; ?>"
                                                            data-is-urgent="<?php echo $is_urgent ? '1' : '0'; ?>">
                                                        <?php echo $is_revision ? 'Kirim ulang' : 'Kirim bukti'; ?>
                                                    </button>
                                                <?php elseif ( $is_urgent ): ?>
                                                    <span class="sgd-fig-pill is-neutral">
                                                        <?php echo $ico ? $ico( 'lock', 12 ) : '🔒'; ?> Min. Lv.<?php echo (int) $min_level; ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>

            <div class="sgd-fig-card" id="sgd-mytask-filter-empty" style="display:none; text-align:center; padding:26px 16px;">
                <strong style="display:block; font-size:15px; color:var(--fig-ink); margin-bottom:4px;">Tidak ada tugas pada filter ini</strong>
                <p style="font-size:13px; color:var(--fig-muted); margin:0;">Pilih filter lain seperti Semua atau Selesai.</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- BOTTOM DAILY QUEST (4 OF 7) & BONUS HARIAN STRIPS (MATCHING FIGMA 60:711) -->
    <?php
    $my_dq_sum = function_exists( 'sgd_get_user_daily_quest_summary' )
        ? sgd_get_user_daily_quest_summary( $current_user_id, $today_ymd )
        : [ 'verified_count' => 0, 'pending_count' => 0, 'target' => 4, 'is_complete' => false ];
    $my_dq_ver  = (int) ( $my_dq_sum['verified_count'] ?? 0 );
    $my_dq_pend = (int) ( $my_dq_sum['pending_count'] ?? 0 );
    ?>
    <a href="<?php echo esc_url( sgd_get_portal_url( 'daily' ) ); ?>" class="sgd-fig-daily-strip">
        <?php echo $ico ? $ico( 'tasks', 19 ) : ''; ?>
        <span>Daily Quest &middot; <?php echo min( 4, $my_dq_ver ); ?>/4 terverifikasi<?php echo $my_dq_pend > 0 ? ' · ' . (int) $my_dq_pend . ' menunggu' : ''; ?></span>
        <?php echo $ico ? $ico( 'chevron', 18 ) : '›'; ?>
    </a>

    <?php if ( $has_spun_today_task ):
        $today_wheel_prize = get_user_meta( $current_user_id, 'sgd_last_wheel_reward', true ) ?: 'Hadiah Harian';
    ?>
        <a href="<?php echo esc_url( $wheel_url ); ?>" class="sgd-fig-daily-strip" style="margin-top:8px; background:var(--fig-surface); border:1px solid var(--fig-border); color:var(--fig-ink);">
            <?php echo $ico ? $ico( 'gift', 18 ) : '🎉'; ?>
            <span style="font-weight:600;">Bonus Harian diklaim &middot; <?php echo esc_html( $today_wheel_prize ); ?></span>
            <?php echo $ico ? $ico( 'chevron', 17 ) : '›'; ?>
        </a>
    <?php endif; ?>
</div>

<!-- DETAIL TUGAS OVERLAY / SHEET (FIGMA 60:911 — MOBILE DETAIL TUGAS) -->
<div class="sgd-fig-detail-overlay" id="sgd-detail-tugas-modal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="sgd-dt-title">
    <div class="sgd-fig-detail-shell">
        <header class="sgd-fig-detail-appbar">
            <button type="button" class="sgd-fig-detail-back" id="sgd-dt-close" aria-label="Kembali">
                <svg class="sgd-fig-svg" width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M19 12H5M11 6l-6 6 6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </button>
            <span class="sgd-fig-detail-appbar-title" id="sgd-dt-appbar-title">Detail Tugas</span>
        </header>

        <div class="sgd-fig-detail-scroll">
            <!-- 1. RINGKASAN TUGAS -->
            <section class="sgd-fig-card sgd-fig-dt-summary">
                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                    <span class="sgd-fig-pill is-green" id="sgd-dt-status-pill">Aktif</span>
                    <span class="sgd-fig-pill is-gold" id="sgd-dt-reward-pill"><span class="sgd-fig-dot"></span> <span id="sgd-dt-reward-text">+200 XP</span></span>
                </div>
                <div style="margin-top:6px;">
                    <h2 class="sgd-fig-dt-title" id="sgd-dt-title">Judul Tugas</h2>
                    <p class="sgd-fig-dt-project" id="sgd-dt-project">Proyek</p>
                </div>
                <div class="sgd-fig-task-sep" style="margin:10px 0;"></div>
                <div class="sgd-fig-dt-meta-grid">
                    <div class="sgd-fig-dt-meta-item">
                        <span class="sgd-fig-dt-meta-lbl"><?php echo $ico ? $ico( 'profile', 13 ) : ''; ?> Ditugaskan ke</span>
                        <strong class="sgd-fig-dt-meta-val" id="sgd-dt-assignee">-</strong>
                    </div>
                    <div class="sgd-fig-dt-meta-item">
                        <span class="sgd-fig-dt-meta-lbl"><?php echo $ico ? $ico( 'home', 13 ) : ''; ?> Tenggat</span>
                        <strong class="sgd-fig-dt-meta-val" id="sgd-dt-deadline">-</strong>
                    </div>
                    <div class="sgd-fig-dt-meta-item">
                        <span class="sgd-fig-dt-meta-lbl"><?php echo $ico ? $ico( 'clock', 13 ) : ''; ?> <span id="sgd-dt-meta3-lbl">Kategori</span></span>
                        <strong class="sgd-fig-dt-meta-val" id="sgd-dt-meta3-val">-</strong>
                    </div>
                </div>
            </section>

            <!-- 2. RUANG LINGKUP (HANYA BACA) -->
            <section class="sgd-fig-card">
                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:8px;">
                    <h3 class="sgd-fig-section-title">Ruang lingkup</h3>
                    <span style="font-size:11.5px; font-weight:500; color:var(--fig-muted);">Hanya baca</span>
                </div>
                <ul class="sgd-fig-dt-scope-list" id="sgd-dt-scope-list"></ul>
            </section>

            <!-- 3. CHECKLIST -->
            <section class="sgd-fig-card" id="sgd-dt-checklist-card">
                <h3 class="sgd-fig-section-title" style="margin-bottom:8px;">Checklist</h3>
                <div class="sgd-fig-dt-checklist" id="sgd-dt-checklist"></div>
            </section>

            <!-- 4. BUKTI TERKIRIM (SHOWN WHEN PENDING / COMPLETED WITH PROOF) -->
            <section class="sgd-fig-card" id="sgd-dt-proof-card" style="display:none;">
                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:8px;">
                    <h3 class="sgd-fig-section-title">Bukti pekerjaan</h3>
                    <span style="font-size:12px; color:var(--fig-muted);" id="sgd-dt-proof-meta"></span>
                </div>
                <div id="sgd-dt-proof-grid" style="display:grid; grid-template-columns:1fr; gap:8px; margin-bottom:8px;">
                    <div id="sgd-dt-proof-before-wrap" style="display:none;">
                        <div style="font-size:11px; font-weight:700; color:var(--fig-muted); margin-bottom:4px;">SEBELUM</div>
                        <img id="sgd-dt-proof-before-img" src="" alt="Foto sebelum" style="width:100%; max-height:200px; object-fit:cover; border-radius:10px; border:1px solid var(--fig-border); cursor:pointer;">
                    </div>
                    <div id="sgd-dt-proof-img-wrap">
                        <div id="sgd-dt-proof-after-lbl" style="display:none; font-size:11px; font-weight:700; color:var(--fig-forest); margin-bottom:4px;">SESUDAH</div>
                        <img id="sgd-dt-proof-img" src="" alt="Foto bukti" style="width:100%; max-height:220px; object-fit:cover; border-radius:10px; border:1px solid var(--fig-border); cursor:pointer;">
                    </div>
                </div>
                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                    <p id="sgd-dt-proof-comment" style="font-size:13px; color:var(--fig-ink); margin:0; flex:1; min-width:0;"></p>
                    <button type="button" class="sgd-fig-link-cta" id="sgd-dt-open-full-proof" style="display:none; flex-shrink:0;">
                        <?php echo $ico ? $ico( 'camera', 14 ) : ''; ?>
                        <span>Lihat foto penuh</span>
                        <?php echo $ico ? $ico( 'chevron', 14 ) : '›'; ?>
                    </button>
                </div>
            </section>

            <!-- 5. STATUS TERVERIFIKASI (FIGMA 61:1165) / CATATAN SUPERVISOR (61:1080) / KENDALA / OPERASIONAL -->
            <section class="sgd-fig-dt-rev-card" id="sgd-dt-verified-card" style="display:none;">
                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                    <span class="sgd-fig-pill is-green"><span class="sgd-fig-dot"></span> Terverifikasi</span>
                    <span style="font-size:11.5px; color:var(--fig-muted);" id="sgd-dt-ver-time"></span>
                </div>
                <div style="display:flex; flex-direction:column; gap:2px;">
                    <div style="font-size:14.5px; font-weight:700; color:var(--fig-forest);">Bukti diterima</div>
                    <div style="font-size:12.5px; color:var(--fig-muted);" id="sgd-dt-ver-by">Ditinjau Supervisor</div>
                </div>
            </section>

            <section class="sgd-fig-card" id="sgd-dt-timeline-card" style="display:none;">
                <h3 class="sgd-fig-section-title" style="margin-bottom:10px;">Riwayat verifikasi</h3>
                <div class="sgd-fig-dt-timeline">
                    <div class="sgd-fig-dt-tl-row">
                        <span class="sgd-fig-dt-tl-dot"></span>
                        <div class="sgd-fig-dt-tl-body">
                            <div class="sgd-fig-dt-tl-top">
                                <strong>Bukti dikirim</strong>
                                <span id="sgd-dt-tl-sent-at"></span>
                            </div>
                            <div class="sgd-fig-dt-tl-sub" id="sgd-dt-tl-sent-by"></div>
                        </div>
                    </div>
                    <div class="sgd-fig-dt-tl-row">
                        <span class="sgd-fig-dt-tl-dot"></span>
                        <div class="sgd-fig-dt-tl-body">
                            <div class="sgd-fig-dt-tl-top">
                                <strong style="color:var(--fig-forest);">Bukti ditinjau</strong>
                                <span id="sgd-dt-tl-ver-at"></span>
                            </div>
                            <div class="sgd-fig-dt-tl-sub" id="sgd-dt-tl-ver-by"></div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="sgd-fig-card" id="sgd-dt-status-done-card" style="display:none;">
                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                    <strong style="font-size:14px; color:var(--fig-forest);">Status tugas: Selesai</strong>
                    <span class="sgd-fig-pill is-gold" id="sgd-dt-done-reward"></span>
                </div>
            </section>

            <!-- 5B. TUGAS TERBLOKIR CARDS (FIGMA 61:1407) -->
            <section class="sgd-fig-dt-rev-card" id="sgd-dt-blocked-card" style="display:none;">
                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                    <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Terblokir</span>
                    <span style="font-size:11.5px; color:var(--fig-muted);">Kendala dikonfirmasi</span>
                </div>
                <div>
                    <div style="font-size:10.5px; font-weight:700; letter-spacing:0.6px; color:var(--fig-muted); text-transform:uppercase;">DEPENDENSI</div>
                    <div id="sgd-dt-blocked-reason" style="font-size:15px; font-weight:700; color:var(--fig-ink); margin-top:2px; white-space:pre-line;"></div>
                    <div id="sgd-dt-blocked-impact" style="font-size:12.5px; color:var(--fig-muted); margin-top:3px;"></div>
                </div>
                <div class="sgd-fig-task-sep"></div>
                <div class="sgd-fig-two-col" style="gap:8px;">
                    <div>
                        <div style="font-size:11px; color:var(--fig-muted);">Penanggung jawab</div>
                        <strong id="sgd-dt-blocked-pic" style="font-size:13px; color:var(--fig-ink);">Koordinator</strong>
                    </div>
                    <div>
                        <div style="font-size:11px; color:var(--fig-muted);">Dikonfirmasi</div>
                        <strong id="sgd-dt-blocked-at" style="font-size:13px; color:var(--fig-ink);">-</strong>
                    </div>
                </div>
            </section>

            <div class="sgd-fig-dt-callout is-amber" id="sgd-dt-blocked-wait" style="display:none;">
                <div>
                    <strong>Tunggu konfirmasi ketersediaan</strong>
                    <span>Koordinator akan mengabari Anda setelah kendala teratasi dan blokir dibuka.</span>
                </div>
            </div>

            <section class="sgd-fig-card" id="sgd-dt-blocked-update-card" style="display:none;">
                <form method="post" action="<?php echo esc_url( $task_url ); ?>" id="sgd-dt-blocked-update-form" style="margin:0;">
                    <input type="hidden" name="sgd_action" value="sgd_todo_blocker_update">
                    <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                    <input type="hidden" name="return_page" value="task">
                    <input type="hidden" name="todo_id" id="sgd-dt-blocked-todo-id" value="">
                    <h3 class="sgd-fig-section-title" style="margin-bottom:8px;">Pembaruan untuk koordinator</h3>
                    <textarea id="sgd-dt-blocked-msg" name="update_message" rows="2" class="sgd-form-textarea sgd-fig-dt-textarea" placeholder="Tulis pembaruan singkat..." required></textarea>
                </form>
            </section>

            <section class="sgd-fig-dt-rev-card" id="sgd-dt-rev-box" style="display:none;">
                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                    <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Perlu revisi</span>
                </div>
                <div style="display:flex; flex-direction:column; gap:3px;">
                    <div class="sgd-fig-rev-title">Catatan supervisor</div>
                    <div class="sgd-fig-rev-body" id="sgd-dt-rev-text"></div>
                </div>
            </section>

            <div class="sgd-fig-dt-callout is-amber" id="sgd-dt-help-box" style="display:none;">
                <div>
                    <strong>Kendala / bantuan aktif</strong>
                    <span id="sgd-dt-help-text"></span>
                </div>
            </div>

            <div class="sgd-fig-dt-callout is-green" id="sgd-dt-op-box">
                <span style="display:inline-flex; margin-top:1px;"><?php echo $ico ? $ico( 'shield', 17 ) : 'ℹ️'; ?></span>
                <div>
                    <strong>Catatan operasional</strong>
                    <span id="sgd-dt-op-text"></span>
                </div>
            </div>

            <!-- 6. KOMENTAR & BANTUAN -->
            <section class="sgd-fig-card" id="sgd-dt-comment-card">
                <div style="display:flex; align-items:center; gap:7px; margin-bottom:9px; color:var(--fig-ink);">
                    <?php echo $ico ? $ico( 'doc', 17 ) : ''; ?>
                    <h3 class="sgd-fig-section-title">Komentar</h3>
                </div>
                <textarea id="sgd-dt-comment-input" rows="2" class="sgd-form-textarea sgd-fig-dt-textarea" placeholder="Tulis komentar untuk tim atau catatan bukti..."></textarea>
                <div class="sgd-fig-dt-help-btns" id="sgd-dt-help-actions">
                    <button type="button" class="sgd-fig-dt-outline-btn" id="sgd-dt-btn-help">
                        <?php echo $ico ? $ico( 'help', 16 ) : '?'; ?>
                        <span>Minta bantuan</span>
                    </button>
                    <button type="button" class="sgd-fig-dt-outline-btn" id="sgd-dt-btn-blocker">
                        <?php echo $ico ? $ico( 'flag', 16 ) : '⚑'; ?>
                        <span>Laporkan kendala</span>
                    </button>
                </div>
            </section>
        </div>

        <!-- STICKY BOTTOM PRIMARY ACTION (FIGMA 60:911 / 61:1165) -->
        <footer class="sgd-fig-detail-footer" id="sgd-dt-footer">
            <button type="button" class="sgd-fig-cta-lg" id="sgd-dt-primary-cta">
                <span id="sgd-dt-primary-cta-ico" style="display:inline-flex;"><?php echo $ico ? $ico( 'arrow', 18 ) : '→'; ?></span>
                <span id="sgd-dt-primary-cta-text">Kirim bukti</span>
            </button>
        </footer>
    </div>
</div>

<!-- KIRIM BUKTI MODAL (FIGMA 61:931) -->
<div class="sgd-modal-backdrop sgd-add-task-sgd-theme" id="sgd-mytask-finish-modal" onclick="if(event.target===this)this.classList.remove('open');">
    <div class="sgd-modal-box" style="max-width:500px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title" id="sgd-mytask-finish-heading">Kirim Bukti</h3>
            <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-mytask-finish-modal').classList.remove('open');">&times;</button>
        </div>
        <form method="post" action="<?php echo esc_url( $task_url ); ?>" enctype="multipart/form-data" id="sgd-mytask-finish-form">
            <input type="hidden" name="sgd_action" id="sgd-mytask-finish-action" value="sgd_todo_complete">
            <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
            <input type="hidden" name="return_page" value="task">
            <input type="hidden" name="redirect_to" value="task">
            <input type="hidden" name="todo_id" id="sgd-mytask-finish-id" value="">
            <input type="hidden" name="task_id" id="sgd-mytask-finish-daily-id" value="">
            <div class="sgd-modal-body" style="display:flex; flex-direction:column; gap:12px;">
                <div class="sgd-fig-card" style="padding:12px 14px; display:flex; align-items:center; justify-content:space-between; gap:10px;">
                    <div style="min-width:0;">
                        <div style="font-size:10.5px; font-weight:700; letter-spacing:0.6px; color:var(--fig-forest); text-transform:uppercase;">BUKTI PEKERJAAN</div>
                        <strong id="sgd-mytask-finish-title-display" style="display:block; font-size:15px; color:var(--fig-ink); margin-top:2px;"></strong>
                    </div>
                    <span class="sgd-fig-pill is-gold" id="sgd-mytask-finish-reward-display">+0 Gems</span>
                </div>

                <div class="sgd-fig-card" style="padding:13px 14px;">
                    <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:6px;">
                        <label class="sgd-form-label" style="margin:0; font-weight:700; color:var(--fig-ink);">Foto pekerjaan</label>
                        <span class="sgd-fig-pill is-amber">Sesudah wajib</span>
                    </div>
                    <p style="font-size:12px; color:var(--fig-muted); margin:0 0 10px;">Ambil foto sebelum (opsional) dan sesudah dari sudut yang sama.</p>

                    <div class="sgd-fig-dual-upload">
                        <div id="sgd-mytask-before-col">
                            <div style="display:flex; justify-content:space-between; font-size:11.5px; margin-bottom:4px;">
                                <strong style="color:var(--fig-ink);">Sebelum</strong>
                                <span style="color:var(--fig-muted);">Opsional</span>
                            </div>
                            <label class="sgd-proof-upload-box" for="sgd-mytask-proof-before" style="padding:14px 8px !important;">
                                <input type="file"
                                       id="sgd-mytask-proof-before"
                                       name="proof_before"
                                       accept="image/*"
                                       class="sgd-proof-file-input">
                                <div class="sgd-proof-upload-placeholder" id="sgd-mytask-before-placeholder">
                                    <span style="display:inline-flex; width:34px; height:34px; border-radius:9px; background:var(--fig-forest-tint); color:var(--fig-forest); align-items:center; justify-content:center; margin-bottom:3px;">
                                        <?php echo $ico ? $ico( 'camera', 18 ) : '📷'; ?>
                                    </span>
                                    <strong style="color:var(--fig-forest); font-size:12.5px;">Tambah foto</strong>
                                    <small style="color:var(--fig-muted); font-size:10.5px;">Kamera / galeri</small>
                                </div>
                                <div class="sgd-proof-preview-wrap" id="sgd-mytask-before-preview-wrap" style="display:none;">
                                    <img id="sgd-mytask-before-preview-img" src="" alt="Foto sebelum" class="sgd-proof-preview-img" style="max-height:95px;">
                                    <span class="sgd-proof-preview-name" id="sgd-mytask-before-preview-name"></span>
                                </div>
                            </label>
                        </div>

                        <div>
                            <div style="display:flex; justify-content:space-between; font-size:11.5px; margin-bottom:4px;">
                                <strong style="color:var(--fig-ink);">Sesudah</strong>
                                <span style="color:#774A0C; font-weight:600;">Wajib</span>
                            </div>
                            <label class="sgd-proof-upload-box" for="sgd-mytask-proof-photo" id="sgd-mytask-proof-dropzone" style="padding:14px 8px !important;">
                                <input type="file"
                                       id="sgd-mytask-proof-photo"
                                       name="proof_photo"
                                       accept="image/*"
                                       class="sgd-proof-file-input"
                                       required>
                                <div class="sgd-proof-upload-placeholder" id="sgd-mytask-proof-placeholder">
                                    <span style="display:inline-flex; width:34px; height:34px; border-radius:9px; background:var(--fig-forest-tint); color:var(--fig-forest); align-items:center; justify-content:center; margin-bottom:3px;">
                                        <?php echo $ico ? $ico( 'camera', 18 ) : '📷'; ?>
                                    </span>
                                    <strong style="color:var(--fig-forest); font-size:12.5px;">Tambah foto</strong>
                                    <small style="color:var(--fig-muted); font-size:10.5px;">Kamera / galeri</small>
                                </div>
                                <div class="sgd-proof-preview-wrap" id="sgd-mytask-proof-preview-wrap" style="display:none;">
                                    <img id="sgd-mytask-proof-preview-img" src="" alt="Foto sesudah" class="sgd-proof-preview-img" style="max-height:95px;">
                                    <span class="sgd-proof-preview-name" id="sgd-mytask-proof-preview-name"></span>
                                </div>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="sgd-fig-card" style="padding:13px 14px;">
                    <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:6px;">
                        <label class="sgd-form-label" for="sgd-mytask-completion-comment" style="margin:0; font-weight:700; color:var(--fig-ink);">Catatan pekerjaan</label>
                        <span style="font-size:12px; color:var(--fig-muted);">Opsional</span>
                    </div>
                    <textarea id="sgd-mytask-completion-comment"
                              name="completion_comment"
                              rows="3"
                              class="sgd-form-textarea"
                              placeholder="Jelaskan pekerjaan yang dilakukan atau temuan tambahan (opsional)..."></textarea>
                    <input type="hidden" name="proof_notes" id="sgd-mytask-proof-notes-mirror" value="">
                </div>

                <div class="sgd-fig-info-callout">
                    <?php echo $ico ? $ico( 'shield', 18 ) : '🛡️'; ?>
                    <div>
                        <strong>Bukti akan diperiksa supervisor</strong>
                        Setelah bukti dikirim, status menjadi Menunggu verifikasi, bukan Selesai.
                    </div>
                </div>

                <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:4px;">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary" onclick="document.getElementById('sgd-mytask-finish-modal').classList.remove('open');">Batal</button>
                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary" id="sgd-mytask-finish-submit-btn">
                        Kirim untuk verifikasi
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- PHOTO PROOF LIGHTBOX MODAL -->
<div class="sgd-modal-backdrop sgd-add-task-sgd-theme" id="sgd-mytask-proof-lightbox" onclick="if(event.target===this)this.classList.remove('open');">
    <div class="sgd-modal-box" style="max-width:620px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title" id="sgd-mytask-lightbox-title">Detail Bukti Pekerjaan</h3>
            <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-mytask-proof-lightbox').classList.remove('open');">&times;</button>
        </div>
        <div class="sgd-modal-body">
            <div class="sgd-proof-lightbox-frame">
                <img id="sgd-mytask-lightbox-img" src="" alt="Bukti penyelesaian" class="sgd-proof-lightbox-img">
            </div>
            <div class="sgd-proof-lightbox-meta" id="sgd-mytask-lightbox-meta"></div>
            <div class="sgd-proof-lightbox-comment" id="sgd-mytask-lightbox-comment"></div>
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-top:12px;">
                <a id="sgd-mytask-lightbox-open" href="#" target="_blank" rel="noopener noreferrer" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">Buka Gambar Penuh</a>
                <button type="button" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary" onclick="document.getElementById('sgd-mytask-proof-lightbox').classList.remove('open');">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- LAPORKAN KENDALA MODAL (FIGMA 61:1325) -->
<div class="sgd-modal-backdrop sgd-add-task-sgd-theme" id="sgd-mytask-blocker-modal" onclick="if(event.target===this)this.classList.remove('open');">
    <div class="sgd-modal-box" style="max-width:500px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title">Laporkan Kendala</h3>
            <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-mytask-blocker-modal').classList.remove('open');">&times;</button>
        </div>
        <form method="post" action="<?php echo esc_url( $task_url ); ?>" id="sgd-mytask-blocker-form">
            <input type="hidden" name="sgd_action" value="sgd_todo_report_blocker">
            <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
            <input type="hidden" name="return_page" value="task">
            <input type="hidden" name="todo_id" id="sgd-blocker-todo-id" value="">
            <input type="hidden" name="blocker_category" id="sgd-blocker-category-input" value="Material/alat">
            <div class="sgd-modal-body" style="display:flex; flex-direction:column; gap:12px;">
                <div class="sgd-fig-card" style="padding:12px 14px;">
                    <div style="font-size:10.5px; font-weight:700; letter-spacing:0.6px; color:var(--fig-forest); text-transform:uppercase;">TUGAS TERKAIT</div>
                    <strong id="sgd-blocker-title-display" style="display:block; font-size:16px; color:var(--fig-ink); margin-top:2px;"></strong>
                    <span id="sgd-blocker-project-display" style="font-size:12.5px; color:var(--fig-muted);"></span>
                </div>

                <div class="sgd-fig-card" style="padding:12px 14px;">
                    <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:9px;">
                        <strong style="font-size:14px; color:var(--fig-ink);">Jenis kendala</strong>
                        <span style="font-size:11.5px; color:var(--fig-muted);">Pilih satu</span>
                    </div>
                    <div class="sgd-fig-blocker-chips" id="sgd-blocker-chips">
                        <button type="button" class="sgd-fig-blocker-chip is-active" data-cat="Material/alat">Material/alat</button>
                        <button type="button" class="sgd-fig-blocker-chip" data-cat="Vendor">Vendor</button>
                        <button type="button" class="sgd-fig-blocker-chip" data-cat="Akses">Akses</button>
                        <button type="button" class="sgd-fig-blocker-chip" data-cat="Persetujuan">Persetujuan</button>
                        <button type="button" class="sgd-fig-blocker-chip" data-cat="Keselamatan">Keselamatan</button>
                        <button type="button" class="sgd-fig-blocker-chip" data-cat="Lainnya">Lainnya</button>
                    </div>
                </div>

                <div class="sgd-fig-card" style="padding:12px 14px; display:flex; flex-direction:column; gap:10px;">
                    <div>
                        <div style="display:flex; justify-content:space-between; margin-bottom:5px;">
                            <label class="sgd-form-label" for="sgd-blocker-reason" style="margin:0; font-weight:700; color:var(--fig-ink);">Alasan faktual</label>
                            <span style="font-size:11.5px; font-weight:600; color:#774A0C;">Wajib</span>
                        </div>
                        <textarea id="sgd-blocker-reason" name="blocker_reason" rows="2" class="sgd-form-textarea sgd-fig-dt-textarea" placeholder="Contoh: Pompa cuci AC belum tersedia di lokasi." required></textarea>
                    </div>
                    <div>
                        <div style="display:flex; justify-content:space-between; margin-bottom:5px;">
                            <label class="sgd-form-label" for="sgd-blocker-impact" style="margin:0; font-weight:700; color:var(--fig-ink);">Dampak operasional</label>
                            <span style="font-size:11.5px; color:var(--fig-muted);">Opsional</span>
                        </div>
                        <textarea id="sgd-blocker-impact" name="blocker_impact" rows="2" class="sgd-form-textarea sgd-fig-dt-textarea" placeholder="Contoh: Pekerjaan unit outdoor belum bisa dimulai."></textarea>
                    </div>
                </div>

                <div class="sgd-fig-dt-callout is-amber" style="font-size:12.5px;">
                    <span>Jika tidak aman, hentikan pekerjaan dan segera hubungi supervisor.</span>
                </div>

                <div style="font-size:12px; color:var(--fig-muted); text-align:center;">
                    ⓘ Terblokir setelah supervisor menilai dan mengonfirmasi.
                </div>

                <div style="display:flex; justify-content:flex-end; gap:8px;">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary" onclick="document.getElementById('sgd-mytask-blocker-modal').classList.remove('open');">Batal</button>
                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Laporkan kendala</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- MINTA BANTUAN MODAL (FIGMA 61:1248) -->
<div class="sgd-modal-backdrop sgd-add-task-sgd-theme" id="sgd-mytask-help-modal" onclick="if(event.target===this)this.classList.remove('open');">
    <div class="sgd-modal-box" style="max-width:480px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title">Minta Bantuan</h3>
            <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-mytask-help-modal').classList.remove('open');">&times;</button>
        </div>
        <form method="post" action="<?php echo esc_url( $task_url ); ?>" id="sgd-mytask-help-form">
            <input type="hidden" name="sgd_action" id="sgd-mytask-help-action" value="sgd_todo_ask_help">
            <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
            <input type="hidden" name="return_page" value="task">
            <input type="hidden" name="redirect_to" value="task">
            <input type="hidden" name="todo_id" id="sgd-mytask-help-id" value="">
            <input type="hidden" name="task_id" id="sgd-mytask-help-daily-id" value="">
            <div class="sgd-modal-body" style="display:flex; flex-direction:column; gap:12px;">
                <div class="sgd-fig-card" style="padding:11px 13px; background:var(--fig-amber-tint); border-color:#E8C995; color:var(--fig-amber-ink); font-size:13px;">
                    Tugas: <strong id="sgd-mytask-help-title-display"></strong>
                </div>
                <div class="sgd-fig-card" style="padding:13px 14px;">
                    <label class="sgd-form-label" for="sgd-mytask-help-notes" style="font-weight:700; color:var(--fig-ink);">Alasan butuh bantuan *</label>
                    <textarea id="sgd-mytask-help-notes" name="help_notes" rows="3" class="sgd-form-textarea" placeholder="Jelaskan kendala di lapangan atau bantuan yang dibutuhkan dari supervisor..." required></textarea>
                    <input type="hidden" name="help_note" id="sgd-mytask-help-note-mirror" value="">
                </div>
                <div style="display:flex; justify-content:flex-end; gap:8px;">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary" onclick="document.getElementById('sgd-mytask-help-modal').classList.remove('open');">Batal</button>
                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-red">Kirim permintaan bantuan</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
(function() {
    var activeFilter = '<?php echo esc_js( $default_filter ); ?>';
    var searchInput = document.getElementById('sgd-mytask-search');
    var groups = document.querySelectorAll('#sgd-mytask-list .sgd-mytask-project-group');
    var filterEmpty = document.getElementById('sgd-mytask-filter-empty');
    var pills = document.querySelectorAll('#sgd-mytask-filter-pills .sgd-todo-pill');

    function applyFilters() {
        var q = searchInput ? searchInput.value.trim().toLowerCase() : '';
        var totalVisible = 0;

        groups.forEach(function(group) {
            var groupCards = group.querySelectorAll('.sgd-mytask-card');
            var visibleInGroup = 0;

            groupCards.forEach(function(card) {
                var st = card.getAttribute('data-status');
                var urgent = card.getAttribute('data-urgent') === '1';
                var overdue = card.getAttribute('data-overdue') === '1';
                var txt = card.getAttribute('data-search') || '';
                var ok = true;
                if (activeFilter === 'open' && st !== 'open') ok = false;
                else if (activeFilter === 'closed' && st !== 'closed') ok = false;
                else if (activeFilter === 'urgent' && !urgent) ok = false;
                else if (activeFilter === 'overdue' && !overdue) ok = false;
                if (ok && q && txt.indexOf(q) === -1) ok = false;
                card.classList.toggle('is-filtered-out', !ok);
                card.style.display = ok ? '' : 'none';
                if (ok) visibleInGroup++;
            });

            group.classList.toggle('is-filtered-out', visibleInGroup === 0);
            group.style.display = visibleInGroup > 0 ? '' : 'none';
            totalVisible += visibleInGroup;
        });

        if (filterEmpty) {
            filterEmpty.style.display = (groups.length > 0 && totalVisible === 0) ? '' : 'none';
        }
    }

    pills.forEach(function(pill) {
        pill.addEventListener('click', function() {
            pills.forEach(function(p) { p.classList.remove('is-active'); });
            pill.classList.add('is-active');
            activeFilter = pill.getAttribute('data-filter') || 'all';
            applyFilters();
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', applyFilters);
    }
    applyFilters();

    var helpModal = document.getElementById('sgd-mytask-help-modal');
    var helpForm = document.getElementById('sgd-mytask-help-form');
    var helpAction = document.getElementById('sgd-mytask-help-action');
    var helpId = document.getElementById('sgd-mytask-help-id');
    var helpDailyId = document.getElementById('sgd-mytask-help-daily-id');
    var helpTitle = document.getElementById('sgd-mytask-help-title-display');
    var helpNotes = document.getElementById('sgd-mytask-help-notes');
    var helpNoteMirror = document.getElementById('sgd-mytask-help-note-mirror');

    document.querySelectorAll('.sgd-mytask-help-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!helpModal) return;
            if (helpAction) helpAction.value = 'sgd_todo_ask_help';
            helpId.value = btn.getAttribute('data-todo-id') || '';
            if (helpDailyId) helpDailyId.value = '';
            helpTitle.textContent = btn.getAttribute('data-todo-title') || '';
            helpNotes.value = btn.getAttribute('data-help-notes') || '';
            helpModal.classList.add('open');
        });
    });

    document.querySelectorAll('.sgd-mytask-daily-help-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!helpModal) return;
            if (helpAction) helpAction.value = 'sgd_need_help';
            helpId.value = '';
            if (helpDailyId) helpDailyId.value = btn.getAttribute('data-task-id') || '';
            helpTitle.textContent = btn.getAttribute('data-task-title') || '';
            helpNotes.value = btn.getAttribute('data-help-notes') || '';
            helpModal.classList.add('open');
        });
    });

    if (helpForm) {
        helpForm.addEventListener('submit', function() {
            if (helpNoteMirror && helpNotes) helpNoteMirror.value = helpNotes.value;
        });
    }

    var finishModal = document.getElementById('sgd-mytask-finish-modal');
    var finishForm = document.getElementById('sgd-mytask-finish-form');
    var finishAction = document.getElementById('sgd-mytask-finish-action');
    var finishId = document.getElementById('sgd-mytask-finish-id');
    var finishDailyId = document.getElementById('sgd-mytask-finish-daily-id');
    var finishTitle = document.getElementById('sgd-mytask-finish-title-display');
    var finishReward = document.getElementById('sgd-mytask-finish-reward-display');
    var finishPhoto = document.getElementById('sgd-mytask-proof-photo');
    var finishPlaceholder = document.getElementById('sgd-mytask-proof-placeholder');
    var finishPreviewWrap = document.getElementById('sgd-mytask-proof-preview-wrap');
    var finishPreviewImg = document.getElementById('sgd-mytask-proof-preview-img');
    var finishPreviewName = document.getElementById('sgd-mytask-proof-preview-name');
    var finishBeforePhoto = document.getElementById('sgd-mytask-proof-before');
    var finishBeforePh = document.getElementById('sgd-mytask-before-placeholder');
    var finishBeforeWrap = document.getElementById('sgd-mytask-before-preview-wrap');
    var finishBeforeImg = document.getElementById('sgd-mytask-before-preview-img');
    var finishBeforeName = document.getElementById('sgd-mytask-before-preview-name');
    var finishComment = document.getElementById('sgd-mytask-completion-comment');
    var finishNotesMirror = document.getElementById('sgd-mytask-proof-notes-mirror');
    var finishSubmit = document.getElementById('sgd-mytask-finish-submit-btn');

    function resetFinishPhotoPreview() {
        if (finishPhoto) finishPhoto.value = '';
        if (finishPreviewImg) finishPreviewImg.src = '';
        if (finishPreviewName) finishPreviewName.textContent = '';
        if (finishPreviewWrap) finishPreviewWrap.style.display = 'none';
        if (finishPlaceholder) finishPlaceholder.style.display = '';
        if (finishBeforePhoto) finishBeforePhoto.value = '';
        if (finishBeforeImg) finishBeforeImg.src = '';
        if (finishBeforeName) finishBeforeName.textContent = '';
        if (finishBeforeWrap) finishBeforeWrap.style.display = 'none';
        if (finishBeforePh) finishBeforePh.style.display = '';
    }

    document.querySelectorAll('.sgd-mytask-finish-trigger').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!finishModal) return;
            var rwd = parseInt(btn.getAttribute('data-todo-reward') || '0', 10) || 0;
            if (finishAction) finishAction.value = 'sgd_todo_complete';
            finishId.value = btn.getAttribute('data-todo-id') || '';
            if (finishDailyId) finishDailyId.value = '';
            finishTitle.textContent = btn.getAttribute('data-todo-title') || '';
            if (finishReward) {
                finishReward.textContent = '+' + rwd.toLocaleString() + ' Gems';
                finishReward.style.display = rwd > 0 ? '' : 'none';
            }
            if (finishComment) finishComment.value = '';
            resetFinishPhotoPreview();
            if (finishSubmit) {
                finishSubmit.disabled = false;
                finishSubmit.textContent = 'Kirim untuk verifikasi';
            }
            finishModal.classList.add('open');
        });
    });

    document.querySelectorAll('.sgd-mytask-daily-finish-trigger').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!finishModal) return;
            var xp = parseInt(btn.getAttribute('data-task-xp') || '200', 10) || 200;
            if (finishAction) finishAction.value = 'sgd_finish_job';
            finishId.value = '';
            if (finishDailyId) finishDailyId.value = btn.getAttribute('data-task-id') || '';
            finishTitle.textContent = btn.getAttribute('data-task-title') || '';
            if (finishReward) {
                finishReward.textContent = '+' + xp.toLocaleString() + ' XP';
                finishReward.style.display = '';
            }
            if (finishComment) finishComment.value = '';
            resetFinishPhotoPreview();
            if (finishSubmit) {
                finishSubmit.disabled = false;
                finishSubmit.textContent = 'Kirim untuk verifikasi';
            }
            finishModal.classList.add('open');
        });
    });

    if (finishPhoto) {
        finishPhoto.addEventListener('change', function() {
            var file = finishPhoto.files && finishPhoto.files[0];
            if (!file) {
                resetFinishPhotoPreview();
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

    if (finishBeforePhoto) {
        finishBeforePhoto.addEventListener('change', function() {
            var file = finishBeforePhoto.files && finishBeforePhoto.files[0];
            if (!file) {
                if (finishBeforeImg) finishBeforeImg.src = '';
                if (finishBeforeName) finishBeforeName.textContent = '';
                if (finishBeforeWrap) finishBeforeWrap.style.display = 'none';
                if (finishBeforePh) finishBeforePh.style.display = '';
                return;
            }
            if (finishBeforeName) finishBeforeName.textContent = file.name;
            var rdr = new FileReader();
            rdr.onload = function(ev) {
                if (finishBeforeImg) finishBeforeImg.src = ev.target.result;
                if (finishBeforePh) finishBeforePh.style.display = 'none';
                if (finishBeforeWrap) finishBeforeWrap.style.display = '';
            };
            rdr.readAsDataURL(file);
        });
    }

    if (finishForm) {
        finishForm.addEventListener('submit', function() {
            if (finishNotesMirror && finishComment) finishNotesMirror.value = finishComment.value;
            if (finishSubmit) {
                finishSubmit.disabled = true;
                finishSubmit.textContent = 'Mengunggah bukti...';
            }
        });
    }

    var lightbox = document.getElementById('sgd-mytask-proof-lightbox');
    var lbTitle = document.getElementById('sgd-mytask-lightbox-title');
    var lbImg = document.getElementById('sgd-mytask-lightbox-img');
    var lbMeta = document.getElementById('sgd-mytask-lightbox-meta');
    var lbComment = document.getElementById('sgd-mytask-lightbox-comment');
    var lbOpen = document.getElementById('sgd-mytask-lightbox-open');

    document.querySelectorAll('.sgd-proof-lightbox-trigger').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!lightbox) return;
            var src = btn.getAttribute('data-proof-src') || '';
            var title = btn.getAttribute('data-proof-title') || 'Detail Bukti Pekerjaan';
            var by = btn.getAttribute('data-proof-by') || '';
            var at = btn.getAttribute('data-proof-at') || '';
            var cmt = btn.getAttribute('data-proof-comment') || '';
            if (lbTitle) lbTitle.textContent = title;
            if (lbImg) {
                lbImg.src = src;
                lbImg.style.display = src ? '' : 'none';
            }
            if (lbOpen) {
                lbOpen.href = src || '#';
                lbOpen.style.display = src ? '' : 'none';
            }
            if (lbMeta) {
                lbMeta.textContent = by ? ('Dikirim oleh ' + by + (at ? ' · ' + at : '')) : at;
                lbMeta.style.display = lbMeta.textContent ? '' : 'none';
            }
            if (lbComment) {
                lbComment.textContent = cmt ? ('Catatan: ' + cmt) : '';
                lbComment.style.display = cmt ? '' : 'none';
            }
            lightbox.classList.add('open');
        });
    });

    // =========================================================
    // DETAIL TUGAS SHEET (FIGMA 60:911) — CLICK ANY TASK CARD
    // =========================================================
    var dtModal = document.getElementById('sgd-detail-tugas-modal');
    var dtAppbarTitle = document.getElementById('sgd-dt-appbar-title');
    var dtClose = document.getElementById('sgd-dt-close');
    var dtBlockedCard = document.getElementById('sgd-dt-blocked-card');
    var dtBlockedReason = document.getElementById('sgd-dt-blocked-reason');
    var dtBlockedImpact = document.getElementById('sgd-dt-blocked-impact');
    var dtBlockedPic = document.getElementById('sgd-dt-blocked-pic');
    var dtBlockedAt = document.getElementById('sgd-dt-blocked-at');
    var dtBlockedWait = document.getElementById('sgd-dt-blocked-wait');
    var dtBlockedUpdateCard = document.getElementById('sgd-dt-blocked-update-card');
    var dtBlockedUpdateForm = document.getElementById('sgd-dt-blocked-update-form');
    var dtBlockedTodoId = document.getElementById('sgd-dt-blocked-todo-id');
    var dtBlockedMsg = document.getElementById('sgd-dt-blocked-msg');
    var dtChecklistCard = document.getElementById('sgd-dt-checklist-card');
    var dtOpBox = document.getElementById('sgd-dt-op-box');
    var dtStatusPill = document.getElementById('sgd-dt-status-pill');
    var dtRewardText = document.getElementById('sgd-dt-reward-text');
    var dtTitle = document.getElementById('sgd-dt-title');
    var dtProject = document.getElementById('sgd-dt-project');
    var dtAssignee = document.getElementById('sgd-dt-assignee');
    var dtDeadline = document.getElementById('sgd-dt-deadline');
    var dtMeta3Lbl = document.getElementById('sgd-dt-meta3-lbl');
    var dtMeta3Val = document.getElementById('sgd-dt-meta3-val');
    var dtScopeList = document.getElementById('sgd-dt-scope-list');
    var dtChecklist = document.getElementById('sgd-dt-checklist');
    var dtProofCard = document.getElementById('sgd-dt-proof-card');
    var dtProofMeta = document.getElementById('sgd-dt-proof-meta');
    var dtProofGrid = document.getElementById('sgd-dt-proof-grid');
    var dtProofBeforeWrap = document.getElementById('sgd-dt-proof-before-wrap');
    var dtProofBeforeImg = document.getElementById('sgd-dt-proof-before-img');
    var dtProofAfterLbl = document.getElementById('sgd-dt-proof-after-lbl');
    var dtProofImgWrap = document.getElementById('sgd-dt-proof-img-wrap');
    var dtProofImg = document.getElementById('sgd-dt-proof-img');
    var dtProofComment = document.getElementById('sgd-dt-proof-comment');
    var dtOpenFullProof = document.getElementById('sgd-dt-open-full-proof');
    var dtRevBox = document.getElementById('sgd-dt-rev-box');
    var dtRevText = document.getElementById('sgd-dt-rev-text');
    var dtVerCard = document.getElementById('sgd-dt-verified-card');
    var dtVerTime = document.getElementById('sgd-dt-ver-time');
    var dtVerBy = document.getElementById('sgd-dt-ver-by');
    var dtTlCard = document.getElementById('sgd-dt-timeline-card');
    var dtTlSentAt = document.getElementById('sgd-dt-tl-sent-at');
    var dtTlSentBy = document.getElementById('sgd-dt-tl-sent-by');
    var dtTlVerAt = document.getElementById('sgd-dt-tl-ver-at');
    var dtTlVerBy = document.getElementById('sgd-dt-tl-ver-by');
    var dtDoneCard = document.getElementById('sgd-dt-status-done-card');
    var dtDoneReward = document.getElementById('sgd-dt-done-reward');
    var dtHelpBox = document.getElementById('sgd-dt-help-box');
    var dtHelpText = document.getElementById('sgd-dt-help-text');
    var dtOpText = document.getElementById('sgd-dt-op-text');
    var dtCommentCard = document.getElementById('sgd-dt-comment-card');
    var dtCommentInput = document.getElementById('sgd-dt-comment-input');
    var dtHelpActions = document.getElementById('sgd-dt-help-actions');
    var dtBtnHelp = document.getElementById('sgd-dt-btn-help');
    var dtBtnBlocker = document.getElementById('sgd-dt-btn-blocker');
    var dtPrimaryCta = document.getElementById('sgd-dt-primary-cta');
    var dtPrimaryCtaIco = document.getElementById('sgd-dt-primary-cta-ico');
    var dtPrimaryCtaText = document.getElementById('sgd-dt-primary-cta-text');
    var activeDetail = null;

    function closeDetailModal() {
        if (!dtModal) return;
        dtModal.classList.remove('open');
        dtModal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }

    function openDetailModal(d) {
        if (!dtModal || !d) return;
        activeDetail = d;

        if (dtStatusPill) {
            dtStatusPill.textContent = d.statusLabel || 'Aktif';
            dtStatusPill.className = 'sgd-fig-pill ' + (
                (d.statusKey === 'pending' || d.statusKey === 'revision' || d.statusKey === 'blocked') ? 'is-amber' : 'is-green'
            );
        }
        if (dtAppbarTitle) {
            dtAppbarTitle.textContent = d.isBlocked ? 'Tugas Terblokir' : 'Detail Tugas';
        }
        if (dtRewardText) dtRewardText.textContent = d.rewardLabel || '';
        if (dtTitle) dtTitle.textContent = d.title || '';
        if (dtProject) dtProject.textContent = d.project || '';
        if (dtAssignee) dtAssignee.textContent = d.assignee || '-';
        if (dtDeadline) dtDeadline.textContent = d.deadline || '-';
        if (dtMeta3Lbl) dtMeta3Lbl.textContent = d.metaLabel || 'Kategori';
        if (dtMeta3Val) dtMeta3Val.textContent = d.metaValue || '-';

        // Scope bullets
        if (dtScopeList) {
            dtScopeList.innerHTML = '';
            var lines = (d.scope || '').split(/\r?\n/).map(function(s) { return s.trim(); }).filter(Boolean);
            if (!lines.length) {
                lines = [
                    'Kerjakan tugas "' + (d.title || '') + '" sesuai standar operasional SGD.',
                    'Dokumentasikan hasil pekerjaan dengan foto bukti yang jelas sebelum dikirim ke supervisor.'
                ];
            }
            lines.forEach(function(line) {
                var li = document.createElement('li');
                li.textContent = line.replace(/^[-•*]\s*/, '');
                dtScopeList.appendChild(li);
            });
        }

        // Interactive local checklist (remembered per task)
        if (dtChecklist) {
            dtChecklist.innerHTML = '';
            var ckKey = 'sgd_dt_ck_' + d.kind + '_' + d.id;
            var savedCk = {};
            try { savedCk = JSON.parse(localStorage.getItem(ckKey) || '{}') || {}; } catch (e) {}
            var steps = [
                'Cek lokasi & kesiapan kerja sebelum mulai',
                'Selesaikan pekerjaan sesuai ruang lingkup tugas',
                'Ambil foto bukti hasil kerja dan kirim untuk verifikasi'
            ];
            var isDoneState = (d.statusKey === 'closed' || d.statusKey === 'pending');
            steps.forEach(function(stText, idx) {
                var lbl = document.createElement('label');
                lbl.className = 'sgd-fig-dt-check-item';
                var cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.checked = isDoneState ? true : !!savedCk[idx];
                cb.disabled = isDoneState;
                cb.addEventListener('change', function() {
                    savedCk[idx] = cb.checked;
                    try { localStorage.setItem(ckKey, JSON.stringify(savedCk)); } catch (e) {}
                });
                var span = document.createElement('span');
                span.textContent = stText;
                lbl.appendChild(cb);
                lbl.appendChild(span);
                dtChecklist.appendChild(lbl);
            });
        }

        // Submitted / completed proof preview (dual Sebelum + Sesudah when available)
        var hasProof = !!(d.proofSrc || d.proofBeforeSrc || d.proofComment);
        if (dtProofCard) {
            dtProofCard.style.display = hasProof ? '' : 'none';
            if (hasProof) {
                if (dtProofMeta) dtProofMeta.textContent = (d.proofBy ? d.proofBy : '') + (d.proofAt ? (d.proofBy ? ' · ' : '') + d.proofAt : '');
                if (dtProofImgWrap) dtProofImgWrap.style.display = d.proofSrc ? '' : 'none';
                var hasBothPhotos = !!(d.proofBeforeSrc && d.proofSrc);
                if (dtProofGrid) dtProofGrid.style.gridTemplateColumns = hasBothPhotos ? '1fr 1fr' : '1fr';
                if (dtProofBeforeWrap) dtProofBeforeWrap.style.display = d.proofBeforeSrc ? '' : 'none';
                if (dtProofAfterLbl) dtProofAfterLbl.style.display = hasBothPhotos ? '' : 'none';
                var openPhotoLightbox = function(imgSrc, suffix) {
                    if (!lightbox || !imgSrc) return;
                    if (lbTitle) lbTitle.textContent = (d.title || 'Detail Bukti Pekerjaan') + (suffix ? ' (' + suffix + ')' : '');
                    if (lbImg) { lbImg.src = imgSrc; lbImg.style.display = ''; }
                    if (lbOpen) { lbOpen.href = imgSrc; lbOpen.style.display = ''; }
                    if (lbMeta) { lbMeta.textContent = dtProofMeta ? dtProofMeta.textContent : ''; lbMeta.style.display = lbMeta.textContent ? '' : 'none'; }
                    if (lbComment) { lbComment.textContent = d.proofComment ? ('Catatan: ' + d.proofComment) : ''; lbComment.style.display = d.proofComment ? '' : 'none'; }
                    lightbox.classList.add('open');
                };
                if (dtProofBeforeImg) {
                    dtProofBeforeImg.src = d.proofBeforeSrc || '';
                    dtProofBeforeImg.onclick = function() { openPhotoLightbox(d.proofBeforeSrc, 'Sebelum'); };
                }
                if (dtProofImg) {
                    dtProofImg.src = d.proofSrc || '';
                    dtProofImg.onclick = function() { openPhotoLightbox(d.proofSrc, hasBothPhotos ? 'Sesudah' : ''); };
                }
                if (dtOpenFullProof) {
                    dtOpenFullProof.style.display = d.proofSrc ? '' : 'none';
                    dtOpenFullProof.onclick = function() { openPhotoLightbox(d.proofSrc, hasBothPhotos ? 'Sesudah' : ''); };
                }
                if (dtProofComment) {
                    dtProofComment.textContent = d.proofComment ? ('Catatan: ' + d.proofComment) : 'Bukti foto terlampir.';
                }
            }
        }

        if (dtRevBox) {
            dtRevBox.style.display = d.revNote ? '' : 'none';
            if (dtRevText) dtRevText.textContent = d.revNote || '';
        }
        var showVerified = (d.statusKey === 'closed' && !!d.isVerified);
        if (dtVerCard) {
            dtVerCard.style.display = showVerified ? '' : 'none';
            if (dtVerTime) dtVerTime.textContent = d.verifiedAt || d.proofAt || '';
            if (dtVerBy) dtVerBy.textContent = 'Ditinjau ' + (d.verifiedBy || 'Supervisor') + ' · Supervisor';
        }
        if (dtTlCard) {
            dtTlCard.style.display = showVerified ? '' : 'none';
            if (dtTlSentAt) dtTlSentAt.textContent = d.proofAt || '';
            if (dtTlSentBy) dtTlSentBy.textContent = (d.proofBy || d.assignee || 'Teknisi') + ' · Kiriman bukti';
            if (dtTlVerAt) dtTlVerAt.textContent = d.verifiedAt || d.proofAt || '';
            if (dtTlVerBy) dtTlVerBy.textContent = (d.verifiedBy || 'Supervisor') + ' · Bukti diterima';
        }
        if (dtDoneCard) {
            dtDoneCard.style.display = showVerified ? '' : 'none';
            if (dtDoneReward) {
                dtDoneReward.textContent = d.rewardLabel || '';
                dtDoneReward.style.display = d.rewardVal > 0 ? '' : 'none';
            }
        }
        if (dtHelpBox) {
            dtHelpBox.style.display = (!d.isBlocked && d.helpStatus && d.helpStatus !== 'none' && d.helpNotes) ? '' : 'none';
            if (dtHelpText) dtHelpText.textContent = d.helpNotes || '';
        }
        var showBlocked = !!d.isBlocked;
        if (dtBlockedCard) {
            dtBlockedCard.style.display = showBlocked ? '' : 'none';
            if (dtBlockedReason) {
                var rPrefix = d.blockerCategory ? (d.blockerCategory + ' — ') : '';
                dtBlockedReason.textContent = rPrefix + (d.helpNotes || 'Menunggu tindak lanjut koordinator');
            }
            if (dtBlockedImpact) {
                dtBlockedImpact.textContent = d.blockerImpact ? ('Dampak: ' + d.blockerImpact) : '';
                dtBlockedImpact.style.display = d.blockerImpact ? '' : 'none';
            }
            if (dtBlockedPic) dtBlockedPic.textContent = d.blockerPic || 'Koordinator / Supervisor';
            if (dtBlockedAt) dtBlockedAt.textContent = d.blockedAt || '-';
        }
        if (dtBlockedWait) dtBlockedWait.style.display = showBlocked ? '' : 'none';
        if (dtBlockedUpdateCard) dtBlockedUpdateCard.style.display = showBlocked ? '' : 'none';
        if (dtBlockedTodoId) dtBlockedTodoId.value = showBlocked ? String(d.id || '') : '';
        if (dtBlockedMsg) dtBlockedMsg.value = '';
        if (dtChecklistCard) dtChecklistCard.style.display = showBlocked ? 'none' : '';
        if (dtOpBox) dtOpBox.style.display = showBlocked ? 'none' : '';
        if (dtOpText) dtOpText.textContent = d.opNote || '';
        if (dtCommentInput) dtCommentInput.value = '';

        var isOpen = (d.statusKey === 'open' || d.statusKey === 'revision');
        if (dtCommentCard) dtCommentCard.style.display = isOpen ? '' : 'none';
        if (dtHelpActions) dtHelpActions.style.display = isOpen ? '' : 'none';

        if (dtPrimaryCta && dtPrimaryCtaText) {
            dtPrimaryCta.disabled = false;
            dtPrimaryCta.style.opacity = '';
            if (showBlocked) {
                if (dtPrimaryCtaIco) dtPrimaryCtaIco.style.display = 'inline-flex';
                dtPrimaryCtaText.textContent = 'Kirim pembaruan';
            } else if (isOpen && d.prereqLocked) {
                if (dtPrimaryCtaIco) dtPrimaryCtaIco.style.display = 'none';
                dtPrimaryCta.disabled = true;
                dtPrimaryCta.style.opacity = '0.55';
                dtPrimaryCtaText.textContent = d.prereqReason || 'Prasyarat tugas belum selesai';
            } else if (isOpen && d.canFinish) {
                if (dtPrimaryCtaIco) dtPrimaryCtaIco.style.display = 'inline-flex';
                dtPrimaryCtaText.textContent = d.statusKey === 'revision' ? 'Perbaiki bukti' : 'Kirim bukti';
            } else if (isOpen && d.isUrgent && !d.canFinish) {
                if (dtPrimaryCtaIco) dtPrimaryCtaIco.style.display = 'none';
                dtPrimaryCta.disabled = true;
                dtPrimaryCta.style.opacity = '0.55';
                dtPrimaryCtaText.textContent = 'Butuh minimal Level ' + (d.minLevel || 1);
            } else {
                if (dtPrimaryCtaIco) dtPrimaryCtaIco.style.display = 'none';
                dtPrimaryCtaText.textContent = 'Kembali ke tugas';
            }
        }

        dtModal.classList.add('open');
        dtModal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }

    document.querySelectorAll('#sgd-mytask-list .sgd-fig-clickable-card').forEach(function(card) {
        function handleOpen(e) {
            if (e.target && e.target.closest('button, a, form, input, textarea, select')) return;
            var raw = card.getAttribute('data-detail');
            if (!raw) return;
            try { openDetailModal(JSON.parse(raw)); } catch (err) {}
        }
        card.addEventListener('click', handleOpen);
        card.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                handleOpen(e);
            }
        });
    });

    if (dtClose) dtClose.addEventListener('click', closeDetailModal);
    if (dtModal) {
        dtModal.addEventListener('click', function(e) {
            if (e.target === dtModal) closeDetailModal();
        });
    }
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && dtModal && dtModal.classList.contains('open')) closeDetailModal();
    });

    function openHelpFromDetail(prefix) {
        if (!activeDetail || !helpModal) return;
        closeDetailModal();
        if (activeDetail.kind === 'daily') {
            if (helpAction) helpAction.value = 'sgd_need_help';
            if (helpId) helpId.value = '';
            if (helpDailyId) helpDailyId.value = String(activeDetail.id);
        } else {
            if (helpAction) helpAction.value = 'sgd_todo_ask_help';
            if (helpId) helpId.value = String(activeDetail.id);
            if (helpDailyId) helpDailyId.value = '';
        }
        if (helpTitle) helpTitle.textContent = activeDetail.title || '';
        var typed = dtCommentInput ? dtCommentInput.value.trim() : '';
        if (helpNotes) {
            helpNotes.value = typed ? (prefix ? prefix + typed : typed) : (activeDetail.helpNotes || '');
        }
        helpModal.classList.add('open');
    }

    // Laporkan Kendala modal (Figma 61:1325)
    var blockerModal = document.getElementById('sgd-mytask-blocker-modal');
    var blockerTodoId = document.getElementById('sgd-blocker-todo-id');
    var blockerCatInp = document.getElementById('sgd-blocker-category-input');
    var blockerTitleDisp = document.getElementById('sgd-blocker-title-display');
    var blockerProjDisp = document.getElementById('sgd-blocker-project-display');
    var blockerReason = document.getElementById('sgd-blocker-reason');
    var blockerImpact = document.getElementById('sgd-blocker-impact');
    var blockerChips = document.querySelectorAll('#sgd-blocker-chips .sgd-fig-blocker-chip');

    blockerChips.forEach(function(chip) {
        chip.addEventListener('click', function() {
            blockerChips.forEach(function(c) { c.classList.remove('is-active'); });
            chip.classList.add('is-active');
            if (blockerCatInp) blockerCatInp.value = chip.getAttribute('data-cat') || 'Material/alat';
        });
    });

    if (dtBtnHelp) dtBtnHelp.addEventListener('click', function() { openHelpFromDetail(''); });
    if (dtBtnBlocker) {
        dtBtnBlocker.addEventListener('click', function() {
            if (!activeDetail) return;
            if (activeDetail.kind !== 'todo' || !blockerModal) {
                openHelpFromDetail('[Kendala] ');
                return;
            }
            var typed = dtCommentInput ? dtCommentInput.value.trim() : '';
            closeDetailModal();
            if (blockerTodoId) blockerTodoId.value = String(activeDetail.id);
            if (blockerTitleDisp) blockerTitleDisp.textContent = activeDetail.title || '';
            if (blockerProjDisp) blockerProjDisp.textContent = activeDetail.project || '';
            if (blockerReason) blockerReason.value = typed || activeDetail.helpNotes || '';
            if (blockerImpact) blockerImpact.value = activeDetail.blockerImpact || '';
            blockerModal.classList.add('open');
        });
    }

    if (dtPrimaryCta) {
        dtPrimaryCta.addEventListener('click', function() {
            if (!activeDetail) return;
            if (activeDetail.isBlocked && dtBlockedUpdateForm) {
                if (dtBlockedMsg && !dtBlockedMsg.value.trim()) {
                    dtBlockedMsg.focus();
                    return;
                }
                dtBlockedUpdateForm.submit();
                return;
            }
            var isOpen = (activeDetail.statusKey === 'open' || activeDetail.statusKey === 'revision');
            if (isOpen && activeDetail.canFinish && finishModal) {
                var typed = dtCommentInput ? dtCommentInput.value.trim() : '';
                closeDetailModal();
                if (activeDetail.kind === 'daily') {
                    if (finishAction) finishAction.value = 'sgd_finish_job';
                    if (finishId) finishId.value = '';
                    if (finishDailyId) finishDailyId.value = String(activeDetail.id);
                } else {
                    if (finishAction) finishAction.value = 'sgd_todo_complete';
                    if (finishId) finishId.value = String(activeDetail.id);
                    if (finishDailyId) finishDailyId.value = '';
                }
                if (finishTitle) finishTitle.textContent = activeDetail.title || '';
                if (finishReward) {
                    finishReward.textContent = activeDetail.rewardLabel || '';
                    finishReward.style.display = activeDetail.rewardVal > 0 ? '' : 'none';
                }
                if (finishComment) finishComment.value = typed;
                resetFinishPhotoPreview();
                if (finishSubmit) {
                    finishSubmit.disabled = false;
                    finishSubmit.textContent = 'Kirim untuk verifikasi';
                }
                finishModal.classList.add('open');
            } else {
                closeDetailModal();
            }
        });
    }
})();
</script>
