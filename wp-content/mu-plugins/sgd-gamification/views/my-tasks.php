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
$is_id_lang      = ( function_exists( 'sgd_get_user_role_tier' ) && sgd_get_user_role_tier( $current_user_id ) === 'teknisi' );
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
$direct_cnt  = 0;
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
    if ( ! empty( $mi->is_urgent ) ) {
        $urgent_cnt++;
    }
    if ( (int) $mi->assigned_to === $current_user_id ) {
        $direct_cnt++;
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
           AND (scheduled_date IS NULL OR scheduled_date = '0000-00-00' OR scheduled_date <= %s)
         ORDER BY (status IN ('open', 'in_progress', 'needs_revision')) DESC, (status IN ('submitted', 'pending_verification')) DESC, (assigned_to = %d) DESC, id DESC",
        $current_user_id,
        $today_ymd,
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

// Daily Spin Wheel (Bonus Harian) status banner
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
                <?php echo (int) $open_cnt; ?> aktif dari <?php echo (int) $total_all_tasks; ?> tugas<?php if ( $overdue_cnt > 0 ): ?> &middot; <span style="color:var(--fig-red-ink); font-weight:600;"><?php echo (int) $overdue_cnt; ?> terlambat</span><?php endif; ?>
            </p>
        </div>
        <?php if ( $can_manage ): ?>
            <div class="sgd-mytask-header-actions">
                <a href="<?php echo esc_url( $todo_url ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">
                    <?php echo $ico ? $ico( 'shield', 15 ) : '✅'; ?> Semua To Do List
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- BONUS HARIAN (DAILY SPIN WHEEL) BANNER — SHOWN ONCE DAILY TASK IS COMPLETED -->
    <?php if ( $has_spun_today_task ):
        $today_wheel_prize = get_user_meta( $current_user_id, 'sgd_last_wheel_reward', true ) ?: 'Hadiah Harian';
    ?>
        <div class="sgd-mytask-wheel-banner is-claimed">
            <div class="sgd-mytask-wheel-banner-text">
                <span class="sgd-mytask-wheel-ico">🎉</span>
                <div>
                    <strong>Bonus Harian Hari Ini Sudah Diklaim</strong>
                    <p>Hadiah hari ini: <strong><?php echo esc_html( $today_wheel_prize ); ?></strong> · Reset pukul 00.00.</p>
                </div>
            </div>
            <a href="<?php echo esc_url( $wheel_url ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">
                Lihat Bonus
            </a>
        </div>
    <?php elseif ( ! empty( $wheel_elig_task['unlocked'] ) ): ?>
        <div class="sgd-mytask-wheel-banner is-unlocked">
            <div class="sgd-mytask-wheel-banner-text">
                <span class="sgd-mytask-wheel-ico">🎰</span>
                <div>
                    <strong>Bonus Harian (Spin Wheel) Terbuka!</strong>
                    <p>Tugas harian hari ini sudah selesai. Putar roda sekarang untuk klaim hadiah gratis.</p>
                </div>
            </div>
            <a href="<?php echo esc_url( $wheel_url ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">
                Putar Bonus
            </a>
        </div>
    <?php endif; ?>

    <!-- SEARCH & FILTER PILLS (FIGMA 60:711) -->
    <div class="sgd-todo-toolbar">
        <div class="sgd-fig-search-box">
            <span class="sgd-fig-search-ico"><?php echo $ico ? $ico( 'search', 18 ) : '🔍'; ?></span>
            <input type="text"
                   id="sgd-mytask-search"
                   class="sgd-fig-search-input"
                   placeholder="Cari tugas atau proyek"
                   autocomplete="off">
        </div>

        <div class="sgd-todo-filter-pills" id="sgd-mytask-filter-pills">
            <button type="button" class="sgd-todo-pill is-active" data-filter="open">
                Aktif <span><?php echo (int) $open_cnt; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill <?php echo $pending_cnt > 0 ? 'is-pending-pill' : ''; ?>" data-filter="pending">
                Menunggu Verifikasi <span><?php echo (int) $pending_cnt; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill" data-filter="all">
                Semua <span><?php echo (int) $total_all_tasks; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill <?php echo $urgent_cnt > 0 ? 'has-sos' : ''; ?>" data-filter="urgent">
                Mendesak <span><?php echo (int) $urgent_cnt; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill <?php echo $overdue_cnt > 0 ? 'has-sos' : ''; ?>" data-filter="overdue">
                Terlambat <span><?php echo (int) $overdue_cnt; ?></span>
            </button>
            <button type="button" class="sgd-todo-pill" data-filter="closed">
                Selesai <span><?php echo (int) $closed_cnt; ?></span>
            </button>
        </div>
    </div>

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
                            <?php echo $ico ? $ico( 'clock', 13 ) : '🕒'; ?>
                            <span>reset 00.00</span>
                            <span class="sgd-mytask-group-count" style="display:none;"><?php echo count( $my_daily_tasks ); ?> Tugas</span>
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
                            $dt_is_direct = ( (int) ( $dt->assigned_to ?? 0 ) === $current_user_id );
                            $dt_xp        = ! empty( $dt->reward_xp ) ? (int) $dt->reward_xp : ( ! empty( $dt->reward_diamonds ) ? (int) $dt->reward_diamonds : 200 );
                            $dt_help_st   = (string) ( $dt->help_status ?: 'none' );
                            $dt_proof     = trim( (string) ( $dt->proof_image_url ?? '' ) );
                            $dt_notes     = trim( (string) ( $dt->proof_notes ?? '' ) );
                            $dt_comp_u    = ! empty( $dt->completed_by ) ? get_user_by( 'id', (int) $dt->completed_by ) : null;
                            $dt_comp_fmt  = ( ! empty( $dt->completed_time ) && function_exists( 'sgd_format_todo_completed_at' ) ) ? sgd_format_todo_completed_at( $dt->completed_time ) : '';
                            $dt_src_lbl   = $dt_is_direct ? 'Ditugaskan ke Anda' : 'Semua Tim';
                            $dt_search    = strtolower( $dt->title . ' tugas harian ' . ( $dt->category ?? '' ) . ' ' . ( $dt->description ?? '' ) . ' ' . $dt_notes );
                        ?>
                            <div class="sgd-mytask-card <?php echo $dt_is_comp ? 'is-closed' : ( $dt_is_sub ? 'is-pending' : '' ); ?> <?php echo ( ! $dt_is_done && $dt_help_st === 'requested' ) ? 'is-sos' : ''; ?>"
                                 data-status="<?php echo esc_attr( $dt_data_st ); ?>"
                                 data-urgent="0"
                                 data-overdue="0"
                                 data-search="<?php echo esc_attr( $dt_search ); ?>">

                                <div class="sgd-fig-task-top">
                                    <div class="sgd-fig-task-title-col">
                                        <h3 class="sgd-fig-task-title"><?php echo esc_html( $dt->title ); ?></h3>
                                        <?php if ( ! empty( $dt->description ) ): ?>
                                            <div class="sgd-fig-task-desc"><?php echo esc_html( $dt->description ); ?></div>
                                        <?php endif; ?>
                                        <div class="sgd-fig-task-meta-line">
                                            <span><?php echo esc_html( $dt_src_lbl ); ?></span>
                                            <?php if ( ! empty( $dt->is_recurring ) ): ?>
                                                <span>&middot;</span>
                                                <span>Rutin harian</span>
                                            <?php endif; ?>
                                            <?php if ( ! empty( $dt->category ) ): ?>
                                                <span>&middot;</span>
                                                <span><?php echo esc_html( $dt->category ); ?></span>
                                            <?php endif; ?>
                                            <?php if ( $dt_help_st === 'requested' ): ?>
                                                <span class="sgd-fig-pill is-red"><span class="sgd-fig-dot"></span> Butuh bantuan</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php if ( $dt_is_comp ): ?>
                                        <span class="sgd-fig-pill is-green"><?php echo $ico ? $ico( 'check', 13 ) : '✓'; ?> Selesai</span>
                                    <?php else: ?>
                                        <span class="sgd-fig-pill is-gold">+<?php echo number_format( $dt_xp ); ?> XP</span>
                                    <?php endif; ?>
                                </div>

                                <?php if ( $dt_is_rev && ! empty( $dt->verification_notes ) ): ?>
                                    <div class="sgd-todo-help-note-inline is-requested" style="margin:0;">
                                        Catatan revisi: <?php echo esc_html( $dt->verification_notes ); ?>
                                    </div>
                                <?php endif; ?>

                                <?php if ( $dt_help_st !== 'none' && ! empty( $dt->help_notes ) ): ?>
                                    <div class="sgd-todo-help-note-inline is-<?php echo esc_attr( $dt_help_st ); ?>" style="margin:0;">
                                        Kendala: <?php echo esc_html( $dt->help_notes ); ?>
                                    </div>
                                <?php endif; ?>

                                <div class="sgd-fig-task-sep"></div>

                                <div class="sgd-fig-task-footer">
                                    <?php if ( ! $dt_is_done ): ?>
                                        <?php if ( $dt_is_rev ): ?>
                                            <span class="sgd-fig-pill is-red"><span class="sgd-fig-dot"></span> Perlu revisi</span>
                                        <?php else: ?>
                                            <span class="sgd-fig-pill is-green">Aktif</span>
                                        <?php endif; ?>

                                        <div class="sgd-fig-task-actions">
                                            <button type="button"
                                                    class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary sgd-mytask-daily-help-btn"
                                                    data-task-id="<?php echo (int) $dt->id; ?>"
                                                    data-task-title="<?php echo esc_attr( $dt->title ); ?>"
                                                    data-help-notes="<?php echo esc_attr( (string) ( $dt->help_notes ?? '' ) ); ?>">
                                                <?php echo $ico ? $ico( 'help', 14 ) : ''; ?>
                                                <?php echo $dt_help_st === 'requested' ? 'Ubah kendala' : 'Minta bantuan'; ?>
                                            </button>
                                            <button type="button"
                                                    class="sgd-btn sgd-btn-sm sgd-fig-btn-primary sgd-mytask-daily-finish-trigger"
                                                    data-task-id="<?php echo (int) $dt->id; ?>"
                                                    data-task-title="<?php echo esc_attr( $dt->title ); ?>"
                                                    data-task-xp="<?php echo (int) $dt_xp; ?>">
                                                <?php echo $ico ? $ico( 'camera', 14 ) : ''; ?>
                                                <?php echo $dt_is_rev ? 'Kirim ulang bukti' : 'Kirim bukti'; ?>
                                            </button>
                                        </div>
                                    <?php elseif ( $dt_is_sub ): ?>
                                        <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Menunggu verifikasi</span>
                                        <?php if ( $dt_proof !== '' || $dt_notes !== '' ): ?>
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
                                        <span style="font-size:12.5px; color:var(--fig-muted);">
                                            <?php echo $dt_comp_fmt !== '' ? 'Terverifikasi · ' . esc_html( $dt_comp_fmt ) : 'Selesai hari ini'; ?>
                                        </span>
                                        <?php if ( $dt_proof !== '' || $dt_notes !== '' ): ?>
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
                                    <?php endif; ?>
                                </div>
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
                $a_has_proj = $a['project_id'] > 0 ? 1 : 0;
                $b_has_proj = $b['project_id'] > 0 ? 1 : 0;
                if ( $a_has_proj !== $b_has_proj ) return $b_has_proj - $a_has_proj;
                $a_has_open = $a['open_cnt'] > 0 ? 1 : 0;
                $b_has_open = $b['open_cnt'] > 0 ? 1 : 0;
                if ( $a_has_open !== $b_has_open ) return $b_has_open - $a_has_open;
                if ( $a['urgent_cnt'] !== $b['urgent_cnt'] ) return $b['urgent_cnt'] - $a['urgent_cnt'];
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
                        <span class="sgd-mytask-group-context">
                            <?php if ( $grp['region'] !== '' ): ?>
                                <?php echo $ico ? $ico( 'pin', 13 ) : '📍'; ?>
                                <span><?php echo esc_html( $grp['region'] ); ?></span>
                            <?php endif; ?>
                            <span class="sgd-mytask-group-count"><?php echo count( $grp['items'] ); ?> Tugas</span>
                        </span>
                    </button>

                    <div class="sgd-mytask-list">
                        <?php foreach ( $grp['items'] as $item ):
                            $item_st      = (string) ( $item->status ?? 'open' );
                            $is_pending   = ( $item_st === 'pending_verification' );
                            $is_closed    = ( $item_st === 'closed' );
                            $is_revision  = ( $item_st === 'needs_revision' );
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
                            $comp_comment = trim( (string) ( $item->completion_comment ?? '' ) );
                            $ver_notes    = trim( (string) ( $item->verification_notes ?? '' ) );
                            $help_st      = (string) ( $item->help_status ?: 'none' );
                            $dl_meta      = function_exists( 'sgd_get_todo_deadline_meta' ) ? sgd_get_todo_deadline_meta( $item->deadline ?? '', $is_open ? 'open' : 'closed' ) : [ 'formatted' => '', 'tone' => 'none', 'tag' => '', 'is_overdue' => false ];
                            $source_lbl   = $is_urgent
                                ? 'Tugas Mendesak · Min. Lv.' . $min_level
                                : ( $is_direct ? 'Ditugaskan ke Anda' : 'Semua Tim' );
                            $search_str   = strtolower( $item->title . ' ' . $grp['name'] . ' ' . $source_lbl . ' ' . ( $is_urgent ? 'urgent mendesak' : '' ) . ' ' . ( $dl_meta['formatted'] ?? '' ) . ' ' . ( $item->help_notes ?? '' ) . ' ' . $comp_comment . ' ' . $ver_notes );
                        ?>
                            <div class="sgd-mytask-card <?php echo $is_closed ? 'is-closed' : ( $is_pending ? 'is-pending' : '' ); ?> <?php echo ( $is_open && $is_urgent ) ? 'is-urgent' : ''; ?> <?php echo ( $is_open && ! empty( $dl_meta['is_overdue'] ) ) ? 'is-overdue' : ''; ?> <?php echo ( $is_open && $help_st === 'requested' ) ? 'is-sos' : ''; ?>"
                                 data-status="<?php echo esc_attr( $data_status ); ?>"
                                 data-urgent="<?php echo $is_urgent ? '1' : '0'; ?>"
                                 data-overdue="<?php echo ( $is_open && ! empty( $dl_meta['is_overdue'] ) ) ? '1' : '0'; ?>"
                                 data-search="<?php echo esc_attr( $search_str ); ?>">

                                <div class="sgd-fig-task-top">
                                    <div class="sgd-fig-task-title-col">
                                        <div style="display:flex; flex-wrap:wrap; align-items:center; gap:6px; margin-bottom:2px;">
                                            <?php if ( $is_urgent ): ?>
                                                <span class="sgd-fig-pill is-red">Mendesak · Lv.<?php echo (int) $min_level; ?>+</span>
                                            <?php endif; ?>
                                            <?php if ( $guild_obj ): ?>
                                                <span class="sgd-fig-pill is-neutral"><?php echo esc_html( $guild_obj->title ); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <h3 class="sgd-fig-task-title"><?php echo esc_html( $item->title ); ?></h3>
                                        <div class="sgd-fig-task-meta-line">
                                            <span><?php echo esc_html( $source_lbl ); ?></span>
                                            <?php if ( ! empty( $dl_meta['formatted'] ) ): ?>
                                                <span>&middot;</span>
                                                <span style="<?php echo ! empty( $dl_meta['is_overdue'] ) ? 'color:var(--fig-red-ink); font-weight:600;' : ''; ?>">
                                                    Tenggat <?php echo esc_html( $dl_meta['formatted'] ); ?><?php if ( ! empty( $dl_meta['tag'] ) ): ?> (<?php echo esc_html( $dl_meta['tag'] ); ?>)<?php endif; ?>
                                                </span>
                                            <?php endif; ?>
                                            <?php if ( $help_st === 'requested' ): ?>
                                                <span class="sgd-fig-pill is-red"><span class="sgd-fig-dot"></span> Butuh bantuan</span>
                                            <?php elseif ( $help_st === 'dispatched' ): ?>
                                                <span class="sgd-fig-pill is-amber">Bantuan dikirim</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <?php if ( $is_closed ): ?>
                                        <span class="sgd-fig-pill is-green"><?php echo $ico ? $ico( 'check', 13 ) : '✓'; ?> Selesai</span>
                                    <?php elseif ( (int) $item->reward > 0 ): ?>
                                        <span class="sgd-fig-pill is-gold">+<?php echo number_format( (int) $item->reward ); ?> Gems</span>
                                    <?php endif; ?>
                                </div>

                                <?php if ( $is_revision && $ver_notes !== '' ): ?>
                                    <div class="sgd-todo-help-note-inline is-requested" style="margin:0;">
                                        Catatan revisi: <?php echo esc_html( $ver_notes ); ?>
                                    </div>
                                <?php endif; ?>

                                <?php if ( $help_st !== 'none' && ! empty( $item->help_notes ) ): ?>
                                    <div class="sgd-todo-help-note-inline is-<?php echo esc_attr( $help_st ); ?>" style="margin:0;">
                                        Kendala: <?php echo esc_html( $item->help_notes ); ?>
                                    </div>
                                <?php endif; ?>

                                <div class="sgd-fig-task-sep"></div>

                                <div class="sgd-fig-task-footer">
                                    <?php if ( $is_open ): ?>
                                        <?php if ( $is_revision ): ?>
                                            <span class="sgd-fig-pill is-red"><span class="sgd-fig-dot"></span> Perlu revisi</span>
                                        <?php else: ?>
                                            <span class="sgd-fig-pill is-green">Aktif</span>
                                        <?php endif; ?>

                                        <div class="sgd-fig-task-actions">
                                            <button type="button"
                                                    class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary sgd-mytask-help-btn"
                                                    data-todo-id="<?php echo (int) $item->id; ?>"
                                                    data-todo-title="<?php echo esc_attr( $item->title ); ?>"
                                                    data-help-notes="<?php echo esc_attr( (string) ( $item->help_notes ?? '' ) ); ?>">
                                                <?php echo $ico ? $ico( 'help', 14 ) : ''; ?>
                                                <?php echo $help_st === 'requested' ? 'Ubah kendala' : 'Minta bantuan'; ?>
                                            </button>

                                            <?php if ( $can_finish ): ?>
                                                <button type="button"
                                                        class="sgd-btn sgd-btn-sm sgd-fig-btn-primary sgd-mytask-finish-trigger"
                                                        data-todo-id="<?php echo (int) $item->id; ?>"
                                                        data-todo-title="<?php echo esc_attr( $item->title ); ?>"
                                                        data-todo-reward="<?php echo (int) $item->reward; ?>"
                                                        data-is-urgent="<?php echo $is_urgent ? '1' : '0'; ?>">
                                                    <?php echo $ico ? $ico( 'camera', 14 ) : ''; ?>
                                                    <?php echo $is_revision ? 'Kirim ulang bukti' : 'Kirim bukti'; ?>
                                                </button>
                                            <?php elseif ( $is_urgent ): ?>
                                                <span class="sgd-fig-pill is-neutral">
                                                    <?php echo $ico ? $ico( 'lock', 12 ) : '🔒'; ?> Min. Lv.<?php echo (int) $min_level; ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    <?php elseif ( $is_pending ): ?>
                                        <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Menunggu verifikasi</span>
                                        <?php if ( $proof_photo !== '' || $comp_comment !== '' ): ?>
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
                                        <span style="font-size:12.5px; color:var(--fig-muted);">
                                            <?php
                                            if ( $help_st === 'dispatched' ) {
                                                echo 'Bantuan dikirim';
                                            } elseif ( $comp_at_fmt !== '' ) {
                                                echo 'Selesai · ' . esc_html( $comp_at_fmt );
                                            } else {
                                                echo 'Terverifikasi';
                                            }
                                            ?>
                                        </span>
                                        <div class="sgd-fig-task-actions">
                                            <?php if ( $proof_photo !== '' || $comp_comment !== '' ): ?>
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
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>

            <div class="sgd-fig-card" id="sgd-mytask-filter-empty" style="display:none; text-align:center; padding:26px 16px;">
                <strong style="display:block; font-size:15px; color:var(--fig-ink); margin-bottom:4px;">Tidak ada tugas pada filter ini</strong>
                <p style="font-size:13px; color:var(--fig-muted); margin:0;">Pilih filter lain seperti Menunggu Verifikasi, Semua, atau Selesai.</p>
            </div>
        <?php endif; ?>
    </div>

    <?php if ( ! empty( $my_daily_tasks ) ): ?>
        <a href="<?php echo esc_url( sgd_get_portal_url( 'daily' ) ); ?>" class="sgd-fig-daily-strip">
            <?php echo $ico ? $ico( 'tasks', 20 ) : '📋'; ?>
            <span>Daily Quest &middot; <?php echo (int) $daily_done_cnt; ?>/<?php echo count( $my_daily_tasks ); ?> terverifikasi</span>
            <?php echo $ico ? $ico( 'chevron', 18 ) : '›'; ?>
        </a>
    <?php endif; ?>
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
                    <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
                        <label class="sgd-form-label" for="sgd-mytask-proof-photo" style="margin:0; font-weight:700; color:var(--fig-ink);">Foto pekerjaan</label>
                        <span class="sgd-fig-pill is-amber">Wajib</span>
                    </div>
                    <label class="sgd-proof-upload-box" for="sgd-mytask-proof-photo" id="sgd-mytask-proof-dropzone">
                        <input type="file"
                               id="sgd-mytask-proof-photo"
                               name="proof_photo"
                               accept="image/*"
                               class="sgd-proof-file-input"
                               required>
                        <div class="sgd-proof-upload-placeholder" id="sgd-mytask-proof-placeholder">
                            <span style="display:inline-flex; width:40px; height:40px; border-radius:10px; background:var(--fig-forest-tint); color:var(--fig-forest); align-items:center; justify-content:center; margin-bottom:4px;">
                                <?php echo $ico ? $ico( 'camera', 20 ) : '📷'; ?>
                            </span>
                            <strong style="color:var(--fig-forest);">Tambah foto</strong>
                            <small style="color:var(--fig-muted);">Kamera atau galeri (JPG, PNG, WEBP)</small>
                        </div>
                        <div class="sgd-proof-preview-wrap" id="sgd-mytask-proof-preview-wrap" style="display:none;">
                            <img id="sgd-mytask-proof-preview-img" src="" alt="Preview bukti foto" class="sgd-proof-preview-img">
                            <span class="sgd-proof-preview-name" id="sgd-mytask-proof-preview-name"></span>
                        </div>
                    </label>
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
    var activeFilter = 'open';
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
                else if (activeFilter === 'pending' && st !== 'pending') ok = false;
                else if (activeFilter === 'closed' && st !== 'closed') ok = false;
                else if (activeFilter === 'urgent' && !urgent) ok = false;
                else if (activeFilter === 'overdue' && !overdue) ok = false;
                if (ok && q && txt.indexOf(q) === -1) ok = false;
                card.style.display = ok ? '' : 'none';
                if (ok) visibleInGroup++;
            });

            group.style.display = visibleInGroup > 0 ? '' : 'none';
            var cntBadge = group.querySelector('.sgd-mytask-group-count');
            if (cntBadge) {
                cntBadge.textContent = visibleInGroup + ' Tugas';
            }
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
    var finishComment = document.getElementById('sgd-mytask-completion-comment');
    var finishNotesMirror = document.getElementById('sgd-mytask-proof-notes-mirror');
    var finishSubmit = document.getElementById('sgd-mytask-finish-submit-btn');

    function resetFinishPhotoPreview() {
        if (finishPhoto) finishPhoto.value = '';
        if (finishPreviewImg) finishPreviewImg.src = '';
        if (finishPreviewName) finishPreviewName.textContent = '';
        if (finishPreviewWrap) finishPreviewWrap.style.display = 'none';
        if (finishPlaceholder) finishPlaceholder.style.display = '';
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
})();
</script>
