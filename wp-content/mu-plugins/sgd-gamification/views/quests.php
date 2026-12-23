<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// Security Guard: Quests is accessible by Administrator and Team Managers
$current_user = wp_get_current_user();
$current_user_id = $current_user->ID;
if ( ! current_user_can( 'administrator' ) && ! ( function_exists('sgd_user_can_access_quests') && sgd_user_can_access_quests( $current_user_id ) ) ) {
    echo '<div class="sgd-flash-banner sgd-flash-error">⛔ Akses Ditolak: Halaman Quests (Kanban) hanya dapat diakses oleh Administrator dan Manager Tim.</div>';
    return;
}

global $wpdb;
$active_theme = function_exists( 'sgd_get_current_theme' ) ? sgd_get_current_theme() : 'wow';

// Get parameters
$team_id = (int) ( $_GET['team_id'] ?? 0 );
$filter_type = sanitize_text_field( $_GET['filter_type'] ?? '' );
$open_task_id = (int) ( $_GET['open_task'] ?? 0 );
$users = get_users();

// If team_id is specified, load that team's Kanban board
$current_team = null;
$can_manage_team = false;

// Auto-resolve team_id if open_task or filter_rank is requested without explicit team_id
if ( $team_id <= 0 && $open_task_id > 0 ) {
    $t_task = $wpdb->get_row( $wpdb->prepare( "SELECT team_id FROM {$wpdb->prefix}sgd_quest_tasks WHERE id = %d", $open_task_id ) );
    if ( $t_task && $t_task->team_id ) {
        $team_id = (int) $t_task->team_id;
    }
}
if ( $team_id <= 0 && ( ! empty( $_GET['filter_rank'] ) || ! empty( $_GET['filter'] ) ) ) {
    $found_team_id = (int) $wpdb->get_var( "SELECT id FROM {$wpdb->prefix}sgd_quest_teams ORDER BY id ASC LIMIT 1" );
    if ( $found_team_id > 0 ) {
        $team_id = $found_team_id;
    }
}

if ( $team_id > 0 ) {
    $current_team = sgd_get_quest_team( $team_id );
    if ( $current_team ) {
        $can_manage_team = sgd_user_can_manage_quest( $current_team, $current_user_id );
    }
} else {
    $can_manage_team = current_user_can( 'administrator' );
}

// Columns definition (Submitted != Done; Blocked shown separately with Reason & Owner)
$kanban_columns = [
    'To do list' => [
        'title' => 'To do list',
        'icon'  => '📝',
        'color' => '#2D3430',
        'bg'    => 'rgba(45, 52, 48, 0.06)',
        'border'=> 'rgba(45, 52, 48, 0.25)',
    ],
    'Dikerjakan' => [
        'title' => 'Dikerjakan',
        'icon'  => '🔧',
        'color' => '#1F4E3D',
        'bg'    => 'rgba(31, 78, 61, 0.06)',
        'border'=> 'rgba(31, 78, 61, 0.30)',
    ],
    'Submitted' => [
        'title' => 'Submitted (Verifikasi)',
        'icon'  => '📤',
        'color' => '#B4690E',
        'bg'    => 'rgba(180, 105, 14, 0.08)',
        'border'=> 'rgba(180, 105, 14, 0.40)',
    ],
    'Blocked' => [
        'title' => 'Blocked (Terblokir)',
        'icon'  => '🚧',
        'color' => '#B4690E',
        'bg'    => 'rgba(180, 105, 14, 0.10)',
        'border'=> 'rgba(180, 105, 14, 0.45)',
    ],
    'Selesai' => [
        'title' => 'Selesai (Done)',
        'icon'  => '✅',
        'color' => '#1F4E3D',
        'bg'    => 'rgba(31, 78, 61, 0.08)',
        'border'=> 'rgba(31, 78, 61, 0.40)',
    ],
    'Batal' => [
        'title' => 'Batal',
        'icon'  => '🚫',
        'color' => '#B42318',
        'bg'    => 'rgba(180, 35, 24, 0.07)',
        'border'=> 'rgba(180, 35, 24, 0.30)',
    ],
];
?>

<div class="sgd-quests-wrapper">

    <!-- TOP HEADER BAR -->
    <div class="sgd-quests-top-bar">
        <div class="sgd-quests-header-left">
            <span class="sgd-quests-icon">🎯</span>
            <div>
                <h1 class="sgd-quests-title">
                    KANBAN OPERASIONAL & VERIFIKASI
                </h1>
                <p class="sgd-quests-subtitle">
                    Alur kerja SGD: To Do → Dikerjakan → Submitted → Verified / Needs Revision → Selesai • Blokir & Dependensi Part/Vendor dilacak terpisah
                </p>
            </div>
        </div>

        <div class="sgd-quests-header-actions">
            <a href="<?php echo esc_url( sgd_get_portal_url( 'todo-list' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-green" title="Buka tampilan daftar tugas sederhana (To Do List)">
                ✅ To Do List
            </a>
            <?php if ( $current_team ): ?>
                <a href="<?php echo esc_url( sgd_get_portal_url( 'quests' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">
                    ◀ Semua Task Group
                </a>
            <?php endif; ?>
            <?php if ( function_exists( 'sgd_user_can_create_project' ) ? sgd_user_can_create_project( $current_user_id ) : current_user_can( 'administrator' ) ): ?>
                <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-gold" id="sgd-btn-open-create-team">
                    + Buat Tim Baru
                </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ( ! $current_team ): ?>
        <!-- ======================================================== -->
        <!-- VIEW 1: OVERVIEW DAFTAR TASK GROUP (HQ, TIM, PROYEK) -->
        <!-- ======================================================== -->
        
        <!-- Filter Tabs for Task Group Types -->
        <div class="sgd-quests-filters-bar">
            <div class="sgd-quests-filter-pills">
                <a href="<?php echo esc_url( sgd_get_portal_url( 'quests' ) ); ?>" class="sgd-filter-pill <?php echo ( $filter_type === '' ) ? 'active' : ''; ?>">
                    ⭐ Semua Task Group
                </a>
                <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'quests', 'filter_type' => 'hq' ], home_url( '/' ) ) ); ?>" class="sgd-filter-pill <?php echo ( $filter_type === 'hq' ) ? 'active' : ''; ?>">
                    🏢 HQ (Markas Besar)
                </a>
                <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'quests', 'filter_type' => 'tim' ], home_url( '/' ) ) ); ?>" class="sgd-filter-pill <?php echo ( $filter_type === 'tim' ) ? 'active' : ''; ?>">
                    👥 Tim (Regu Kerja)
                </a>
                <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'quests', 'filter_type' => 'proyek' ], home_url( '/' ) ) ); ?>" class="sgd-filter-pill <?php echo ( $filter_type === 'proyek' ) ? 'active' : ''; ?>">
                    🚀 Proyek (Inisiatif)
                </a>
            </div>
        </div>

        <?php 
        $teams_list = sgd_get_quest_teams( $filter_type );
        // Fetch active tasks assigned to current user across teams for overview indicators
        global $wpdb;
        $table_tasks = $wpdb->prefix . 'sgd_quest_tasks';
        $my_team_task_counts = [];
        if ( $current_user_id ) {
            $my_tasks_by_team = $wpdb->get_results( $wpdb->prepare(
                "SELECT team_id, COUNT(*) as cnt 
                 FROM $table_tasks 
                 WHERE column_name != 'Selesai' AND column_name != 'Batal' 
                 AND (FIND_IN_SET(%d, assigned_members) OR assigned_members LIKE %s OR created_by = %d)
                 GROUP BY team_id",
                $current_user_id, '%' . $wpdb->esc_like( (string) $current_user_id ) . '%', $current_user_id
            ), OBJECT_K );
            foreach ( $my_tasks_by_team as $t_id => $row ) {
                $my_team_task_counts[ $t_id ] = (int) $row->cnt;
            }
        }
        ?>

        <?php if ( empty( $teams_list ) ): ?>
            <div class="sgd-quests-empty-box">
                <span style="font-size:42px; display:block; margin-bottom:12px;">📋</span>
                <h3 style="color:#ffd700; font-family:var(--font-title); font-size:18px;">Belum Ada Task Group</h3>
                <p style="color:#8fa0bd; font-size:13px; max-width:500px; margin:8px auto 18px auto;">
                    Mulai dengan membuat task group baru. Anda dapat memilih tipe HQ, Tim, atau Proyek serta menentukan Manager dan anggota!
                </p>
                <button type="button" class="sgd-btn sgd-btn-gold" id="sgd-btn-open-create-team-empty">
                    + Buat Task Group Baru Sekarang
                </button>
            </div>
        <?php else: ?>
            <div class="sgd-teams-grid">
                <?php foreach ( $teams_list as $t ): 
                    $badge_class = 'type-' . esc_attr( $t->type );
                    $type_icons = [ 'hq' => '🏢 HQ', 'tim' => '👥 Tim', 'proyek' => '🚀 Proyek' ];
                    $type_label = $type_icons[ $t->type ] ?? '👥 Tim';
                    $total = $t->counts['total'];
                    $done = $t->counts['Selesai'];
                    $progress_percent = $total > 0 ? round( ( $done / $total ) * 100 ) : 0;
                    $my_count_in_team = $my_team_task_counts[ $t->id ] ?? 0;
                ?>
                    <div class="sgd-team-card <?php echo $my_count_in_team > 0 ? 'sgd-team-card-has-my-tasks' : ''; ?>">
                        <div class="sgd-team-card-header">
                            <div style="display:flex; align-items:center; gap:6px;">
                                <span class="sgd-team-type-badge <?php echo esc_attr( $badge_class ); ?>">
                                    <?php echo esc_html( $type_label ); ?>
                                </span>
                                <?php if ( $my_count_in_team > 0 ): ?>
                                    <span class="sgd-my-team-badge" title="Anda memiliki <?php echo $my_count_in_team; ?> tugas aktif di grup ini">
                                        👤 <?php echo $my_count_in_team; ?> Tugas Saya
                                    </span>
                                <?php endif; ?>
                            </div>
                            <?php
                                $card_is_dir = function_exists( 'sgd_user_can_create_project' ) ? sgd_user_can_create_project( $current_user_id ) : current_user_can( 'administrator' );
                                $card_can_manage = function_exists( 'sgd_user_can_manage_quest' ) ? sgd_user_can_manage_quest( $t, $current_user_id ) : $card_is_dir;
                            ?>
                            <div class="sgd-team-card-actions">
                                <?php if ( $card_can_manage ): ?>
                                    <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $t->id, 'open_members' => 1 ], home_url( '/' ) ) ); ?>" class="sgd-team-edit-btn" title="Kelola Anggota Tim Proyek (Tambah / Hapus Anggota)" style="text-decoration:none;">
                                        👥
                                    </a>
                                <?php endif; ?>
                                <?php if ( $card_is_dir ): ?>
                                    <button type="button" class="sgd-team-edit-btn" data-team-id="<?php echo esc_attr( $t->id ); ?>" data-team-name="<?php echo esc_attr( $t->name ); ?>" data-team-type="<?php echo esc_attr( $t->type ); ?>" data-team-desc="<?php echo esc_attr( $t->description ); ?>" data-team-mgr="<?php echo esc_attr( $t->manager_id ); ?>" data-team-members="<?php echo esc_attr( $t->member_ids ); ?>" title="Edit Pengaturan Tim (Direktur/Admin)">
                                        ⚙️
                                    </button>
                                    <form method="post" style="display:inline;" onsubmit="return confirm('Apakah Anda yakin ingin menghapus Task Group \'<?php echo esc_js( $t->name ); ?>\' beserta seluruh tugas di dalamnya?');">
                                        <input type="hidden" name="sgd_action" value="sgd_delete_quest_team">
                                        <input type="hidden" name="team_id" value="<?php echo esc_attr( $t->id ); ?>">
                                        <button type="submit" class="sgd-team-del-btn" title="Hapus Task Group">🗑️</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>

                        <h3 class="sgd-team-title">
                            <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $t->id ], home_url( '/' ) ) ); ?>">
                                <?php echo esc_html( $t->name ); ?>
                            </a>
                        </h3>

                        <?php if ( ! empty( $t->description ) ): ?>
                            <p class="sgd-team-desc">
                                <?php echo esc_html( wp_trim_words( $t->description, 18 ) ); ?>
                            </p>
                        <?php endif; ?>

                        <!-- Manager & Members Showcase -->
                        <div class="sgd-team-members-block">
                            <div class="sgd-team-mgr-pill" title="Manager Task Group: <?php echo esc_attr( $t->manager_name ); ?>">
                                <span class="sgd-mgr-icon sgd-pixel-portrait-wrap"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $t->manager_avatar, 22 ) : $t->manager_avatar; ?></span>
                                <span class="sgd-mgr-name">Manager: <strong><?php echo esc_html( $t->manager_name ); ?></strong></span>
                            </div>

                            <div class="sgd-team-member-avatars">
                                <?php 
                                $shown_count = 0;
                                foreach ( $t->members as $mb ): 
                                    if ( $shown_count < 5 ):
                                ?>
                                    <span class="sgd-member-chip sgd-pixel-portrait-wrap" title="<?php echo esc_attr( $mb['display_name'] . ' (' . $mb['job_class'] . ')' ); ?>">
                                        <?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $mb['avatar'], 24 ) : $mb['avatar']; ?>
                                    </span>
                                <?php 
                                    $shown_count++;
                                    endif;
                                endforeach; 
                                if ( count( $t->members ) > 5 ):
                                ?>
                                    <span class="sgd-member-more">+<?php echo ( count( $t->members ) - 5 ); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Mini Kanban Stats Summary -->
                        <div class="sgd-team-stats-row">
                            <span class="sgd-stat-chip todo" title="To do list: <?php echo $t->counts['To do list']; ?>">
                                📝 <?php echo $t->counts['To do list']; ?>
                            </span>
                            <span class="sgd-stat-chip inprog" title="Dikerjakan: <?php echo $t->counts['Dikerjakan']; ?>">
                                🔧 <?php echo $t->counts['Dikerjakan']; ?>
                            </span>
                            <span class="sgd-stat-chip" style="background:var(--sgd-amber-tint); color:var(--sgd-amber); border:1px solid var(--sgd-amber-border);" title="Submitted (Menunggu Verifikasi): <?php echo (int) ( $t->counts['Submitted'] ?? 0 ); ?>">
                                📤 <?php echo (int) ( $t->counts['Submitted'] ?? 0 ); ?>
                            </span>
                            <span class="sgd-stat-chip" style="background:var(--sgd-amber-tint); color:var(--sgd-amber); border:1px solid var(--sgd-amber-border);" title="Blocked (Terblokir): <?php echo (int) ( $t->counts['Blocked'] ?? 0 ); ?>">
                                🚧 <?php echo (int) ( $t->counts['Blocked'] ?? 0 ); ?>
                            </span>
                            <span class="sgd-stat-chip done" title="Selesai: <?php echo $t->counts['Selesai']; ?>">
                                ✅ <?php echo $t->counts['Selesai']; ?>
                            </span>
                            <span class="sgd-stat-total">
                                Total: <strong><?php echo $total; ?></strong>
                            </span>
                        </div>

                        <!-- Progress Bar -->
                        <div class="sgd-team-progress-bar-wrap" title="<?php echo $progress_percent; ?>% tugas selesai">
                            <div class="sgd-team-progress-fill" style="width:<?php echo $progress_percent; ?>%;"></div>
                        </div>

                        <!-- Open Board CTA -->
                        <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $t->id ], home_url( '/' ) ) ); ?>" class="sgd-team-open-btn">
                            Buka Kanban Board ➔
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    <?php else: ?>
        <!-- ======================================================== -->
        <!-- VIEW 2: KANBAN BOARD 4 KOLOM UNTUK TIM TERPILIH -->
        <!-- ======================================================== -->
        <?php
        $type_icons = [ 'hq' => '🏢 HQ', 'tim' => '👥 Tim', 'proyek' => '🚀 Proyek' ];
        $type_label = $type_icons[ $current_team->type ] ?? '👥 Tim';
        $badge_class = 'type-' . esc_attr( $current_team->type );
        $all_teams = sgd_get_quest_teams();
        ?>

        <!-- Active Board Header Banner -->
        <div class="sgd-board-header-banner">
            <div class="sgd-board-header-info">
                <div class="sgd-board-title-line">
                    <span class="sgd-team-type-badge <?php echo esc_attr( $badge_class ); ?>">
                        <?php echo esc_html( $type_label ); ?>
                    </span>
                    <h2 class="sgd-board-title"><?php echo esc_html( $current_team->name ); ?></h2>
                </div>
                <?php if ( ! empty( $current_team->description ) ): ?>
                    <p class="sgd-board-desc"><?php echo esc_html( $current_team->description ); ?></p>
                <?php endif; ?>

                <div class="sgd-board-meta-row">
                    <span class="sgd-board-meta-item">
                        ⭐ Manager: <strong><?php echo esc_html( $current_team->manager_name ); ?></strong>
                    </span>
                    <span class="sgd-board-meta-item">
                        👥 Anggota (<?php echo count( $current_team->members ); ?>): 
                        <span class="sgd-board-member-avatars">
                            <?php foreach ( $current_team->members as $m ): ?>
                                <span class="sgd-board-avatar sgd-pixel-portrait-wrap" title="<?php echo esc_attr( $m['display_name'] . ' (' . $m['job_class'] . ')' ); ?>"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $m['avatar'], 24 ) : $m['avatar']; ?></span>
                            <?php endforeach; ?>
                        </span>
                    </span>
                </div>
            </div>

            <div class="sgd-board-header-ctrls">
                <!-- Quick Switcher Dropdown -->
                <div class="sgd-board-switcher">
                    <label for="sgd-team-switch-select">Ganti Tim:</label>
                    <select id="sgd-team-switch-select" class="sgd-form-select" onchange="if(this.value) window.location.href=this.value;">
                        <?php foreach ( $all_teams as $alt ): ?>
                            <option value="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $alt->id ], home_url( '/' ) ) ); ?>" <?php selected( $alt->id, $current_team->id ); ?>>
                                [<?php echo strtoupper( $alt->type ); ?>] <?php echo esc_html( $alt->name ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ( $can_manage_team ): ?>
                    <button type="button"
                            class="sgd-btn sgd-btn-sm sgd-btn-green"
                            onclick="(function(){var m=document.getElementById('sgd-modal-batch-import-quests'); if(m) m.classList.add('open');})();"
                            style="background:#1F4E3D !important; border-color:#163A2D !important; color:#fff !important; font-family:var(--sgd-font-sans) !important;"
                            title="Batch import beberapa quest sekaligus dari file Excel (.xlsx / .csv)">
                        📊 Import Excel
                    </button>
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-green" onclick="document.getElementById('sgd-kanban-members-modal').classList.add('open');" title="Tambah atau hapus anggota tim untuk proyek ini">
                        👥 Kelola Anggota
                    </button>
                <?php endif; ?>
                <?php if ( function_exists( 'sgd_user_can_create_project' ) ? sgd_user_can_create_project( $current_user_id ) : current_user_can( 'administrator' ) ): ?>
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" id="sgd-btn-edit-current-team" data-team-id="<?php echo esc_attr( $current_team->id ); ?>" data-team-name="<?php echo esc_attr( $current_team->name ); ?>" data-team-type="<?php echo esc_attr( $current_team->type ); ?>" data-team-desc="<?php echo esc_attr( $current_team->description ); ?>" data-team-mgr="<?php echo esc_attr( $current_team->manager_id ); ?>" data-team-members="<?php echo esc_attr( $current_team->member_ids ); ?>">
                        ⚙️ Pengaturan Tim
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <?php if ( ! $can_manage_team && function_exists( 'sgd_get_user_role_tier' ) && sgd_get_user_role_tier( $current_user_id ) === 'manager' ): ?>
            <div class="sgd-flash-banner sgd-flash-error" style="margin-bottom:14px;">
                🔒 Proyek/Tim ini dikelola oleh Manager: <strong><?php echo esc_html( $current_team->manager_name ?: 'Belum Ditugaskan' ); ?></strong>. Anda hanya dapat mengelola anggota, tugas, dan persetujuan pada proyek yang ditugaskan kepada Anda.
            </div>
        <?php endif; ?>

        <?php if ( $can_manage_team ):
            $km_cur_ids = array_values( array_unique( array_filter( array_map( 'intval', explode( ',', (string) ( $current_team->member_ids ?? '' ) ) ) ) ) );
            $km_all_users = get_users( [ 'orderby' => 'display_name', 'order' => 'ASC' ] );
            $km_addable = array_filter( $km_all_users, function( $u ) use ( $km_cur_ids ) {
                return ! in_array( (int) $u->ID, $km_cur_ids, true );
            } );
        ?>
            <!-- MODAL: KELOLA ANGGOTA TIM PROYEK (ASSIGNED MANAGER & DIREKTUR) -->
            <div class="sgd-modal-backdrop <?php echo ! empty( $_GET['open_members'] ) ? 'open' : ''; ?>" id="sgd-kanban-members-modal" onclick="if(event.target===this)this.classList.remove('open');">
                <div class="sgd-modal-box" style="max-width:520px;">
                    <div class="sgd-modal-header">
                        <h3 class="sgd-modal-title">👥 Kelola Anggota Tim — <?php echo esc_html( $current_team->name ); ?></h3>
                        <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-kanban-members-modal').classList.remove('open');">&times;</button>
                    </div>
                    <div class="sgd-modal-body">
                        <div style="font-size:12px; color:#cbd5e1; margin-bottom:12px;">
                            💼 Manager Ditugaskan: <strong style="color:#fde047;"><?php echo esc_html( $current_team->manager_name ?: 'Belum Ditugaskan' ); ?></strong>
                        </div>
                        <div class="sgd-pm-team-chips" style="margin-bottom:14px;">
                            <?php foreach ( (array) ( $current_team->members ?? [] ) as $km ):
                                $km_is_mgr = ( (int) $km['id'] === (int) $current_team->manager_id );
                            ?>
                                <span class="sgd-pm-team-chip <?php echo $km_is_mgr ? 'is-mgr' : ''; ?>">
                                    <span class="sgd-pixel-portrait-wrap"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $km['avatar'], 20 ) : $km['avatar']; ?></span>
                                    <span><?php echo esc_html( $km['display_name'] ); ?></span>
                                    <?php if ( $km_is_mgr ): ?>
                                        <small class="sgd-pm-chip-role">MGR</small>
                                    <?php else: ?>
                                        <form method="post" style="display:inline;" onsubmit="return confirm('Hapus <?php echo esc_js( $km['display_name'] ); ?> dari tim proyek ini?');">
                                            <input type="hidden" name="sgd_action" value="sgd_remove_project_member">
                                            <input type="hidden" name="team_id" value="<?php echo (int) $current_team->id; ?>">
                                            <input type="hidden" name="member_id" value="<?php echo (int) $km['id']; ?>">
                                            <input type="hidden" name="redirect_to" value="quests">
                                            <button type="submit" class="sgd-pm-chip-remove" title="Hapus dari tim">✕</button>
                                        </form>
                                    <?php endif; ?>
                                </span>
                            <?php endforeach; ?>
                        </div>

                        <?php if ( ! empty( $km_addable ) ): ?>
                            <form method="post" class="sgd-pm-add-member-form">
                                <input type="hidden" name="sgd_action" value="sgd_add_project_member">
                                <input type="hidden" name="team_id" value="<?php echo (int) $current_team->id; ?>">
                                <input type="hidden" name="redirect_to" value="quests">
                                <select name="member_id" class="sgd-form-select" required style="flex:1;">
                                    <option value="">+ Pilih anggota untuk ditambahkan...</option>
                                    <?php foreach ( $km_addable as $ka ):
                                        $ka_tier = function_exists( 'sgd_get_user_role_tier' ) ? ucfirst( sgd_get_user_role_tier( $ka->ID ) ) : 'Teknisi';
                                    ?>
                                        <option value="<?php echo (int) $ka->ID; ?>">
                                            <?php echo esc_html( $ka->display_name . ' [' . $ka_tier . ']' ); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">+ Tambah</button>
                            </form>
                        <?php else: ?>
                            <div style="font-size:12px; color:#94a3b8;">✅ Semua pengguna sudah tergabung di tim proyek ini.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php
        $team_members_pool = $current_team ? ( $current_team->members ?? [] ) : [];
        if ( empty( $team_members_pool ) ) {
            $all_users = get_users();
            foreach ( $all_users as $u ) {
                $team_members_pool[] = [
                    'id'           => $u->ID,
                    'display_name' => $u->display_name,
                    'avatar'       => function_exists('sgd_get_user_avatar') ? sgd_get_user_avatar( $u->ID ) : '👤',
                    'job_class'    => function_exists('sgd_get_user_job_class') ? sgd_get_user_job_class( $u->ID ) : 'Staff',
                ];
            }
        }

        // Collect all tasks and distinct tags for quick filters
        $all_team_tasks = sgd_get_quest_tasks( $current_team->id );
        $distinct_tags = [];
        foreach ( $all_team_tasks as $at ) {
            if ( ! empty( $at->tags ) && is_array( $at->tags ) ) {
                foreach ( $at->tags as $t_item ) {
                    $t_name = trim( $t_item['name'] ?? '' );
                    if ( $t_name && ! isset( $distinct_tags[ $t_name ] ) ) {
                        $distinct_tags[ $t_name ] = $t_item['color'] ?? '#00e5ff';
                    }
                }
            }
        }
        ?>

        <!-- KANBAN BOARD QUICK FILTERS & LIVE SEARCH TOOLBAR -->
        <div class="sgd-board-toolbar">
            <div class="sgd-toolbar-left">
                <div class="sgd-search-box">
                    <span class="sgd-search-icon">🔍</span>
                    <input type="text" id="sgd-kanban-search" class="sgd-search-input" placeholder="Cari judul tugas, checklist, atau tag..." autocomplete="off">
                    <button type="button" id="sgd-search-clear" class="sgd-search-clear" style="display:none;" title="Bersihkan pencarian">✕</button>
                </div>

                <div class="sgd-quick-filter-pills">
                    <button type="button" class="sgd-filter-pill active" data-filter="all">
                        🌐 Semua <span class="sgd-filter-badge" id="pill-count-all"><?php echo count( $all_team_tasks ); ?></span>
                    </button>
                    <button type="button" class="sgd-filter-pill" data-filter="my-tasks" title="Hanya tugas yang ditugaskan kepada saya">
                        👤 Tugas Saya <span class="sgd-filter-badge" id="pill-count-my">0</span>
                    </button>
                    <button type="button" class="sgd-filter-pill" data-filter="urgent" title="Tugas dengan tenggat waktu mendesak (<= 3 hari / hari ini / lewat)">
                        🚨 Deadline Mendesak <span class="sgd-filter-badge" id="pill-count-urgent">0</span>
                    </button>
                    <button type="button" class="sgd-filter-pill" data-filter="has-files" title="Tugas yang memiliki lampiran file dokumen/gambar">
                        📎 Ada File <span class="sgd-filter-badge" id="pill-count-files">0</span>
                    </button>
                </div>
            </div>

            <div class="sgd-toolbar-right">
                <!-- Tag Filter Dropdown -->
                <select id="sgd-filter-tag" class="sgd-toolbar-select">
                    <option value="">🏷️ Semua Label/Tag</option>
                    <?php foreach ( $distinct_tags as $d_tag_name => $d_tag_color ): ?>
                        <option value="<?php echo esc_attr( strtolower( $d_tag_name ) ); ?>"><?php echo esc_html( $d_tag_name ); ?></option>
                    <?php endforeach; ?>
                </select>

                <!-- Member Filter Dropdown -->
                <select id="sgd-filter-member" class="sgd-toolbar-select">
                    <option value="">👥 Semua Anggota</option>
                    <?php foreach ( $team_members_pool as $tm ): ?>
                        <option value="<?php echo esc_attr( $tm['id'] ); ?>"><?php echo esc_html( $tm['display_name'] ); ?></option>
                    <?php endforeach; ?>
                </select>

                <!-- Rank Filter Dropdown (S / A / B / C / D / E / F) -->
                <select id="sgd-filter-rank" class="sgd-toolbar-select" title="Filter tugas berdasarkan Tier Rank">
                    <option value="">⚔️ Semua Rank (S - F)</option>
                    <?php foreach ( sgd_get_quest_ranks() as $rk => $rdata ): ?>
                        <option value="<?php echo esc_attr( $rk ); ?>">
                            <?php echo esc_html( $rdata['icon'] . ' Rank ' . $rk . ' (Lv.' . $rdata['level_gate'] . '+)' ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <!-- Reset Filters Button -->
                <button type="button" id="sgd-btn-reset-filters" class="sgd-btn-reset-filters" title="Reset semua filter">
                    🔄 Reset
                </button>

                <?php if ( $can_manage_team ): ?>
                    <button type="button"
                            class="sgd-btn sgd-btn-sm sgd-btn-green"
                            id="sgd-kanban-open-excel-import"
                            onclick="var m=document.getElementById('sgd-modal-batch-import-quests'); if(m) m.classList.add('open');"
                            style="background:#1F4E3D !important; border-color:#163A2D !important; color:#fff !important; font-family:var(--sgd-font-sans) !important;"
                            title="Batch import beberapa quest sekaligus dari file Excel (.xlsx / .csv)">
                        📊 Import Excel
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- THE 4 KANBAN COLUMNS CONTAINER -->
        <div class="sgd-kanban-board-container" id="sgd-kanban-board" data-team-id="<?php echo esc_attr( $current_team->id ); ?>">
            <?php 
            foreach ( $kanban_columns as $col_key => $col_meta ): 
                $tasks_in_col = sgd_get_quest_tasks( $current_team->id, $col_key );
                $task_count = count( $tasks_in_col );
            ?>
                <div class="sgd-kanban-column" data-column-name="<?php echo esc_attr( $col_key ); ?>" style="--col-accent:<?php echo esc_attr( $col_meta['color'] ); ?>; --col-bg:<?php echo esc_attr( $col_meta['bg'] ); ?>; --col-border:<?php echo esc_attr( $col_meta['border'] ); ?>;">
                    
                    <!-- Column Header -->
                    <div class="sgd-column-header">
                        <div class="sgd-column-header-title">
                            <span class="sgd-column-icon"><?php echo $col_meta['icon']; ?></span>
                            <span class="sgd-column-title-text"><?php echo esc_html( $col_meta['title'] ); ?></span>
                            <span class="sgd-column-count-badge" id="count-<?php echo sanitize_title( $col_key ); ?>">
                                <?php echo $task_count; ?>
                            </span>
                        </div>
                    </div>

                    <!-- Add New Tugas Trigger Button (Assigned Manager of this Project/Team & Direktur only) -->
                    <?php if ( $can_manage_team ): ?>
                    <div class="sgd-add-tugas-wrapper sgd-add-task-sgd-theme">
                        <button type="button" class="sgd-btn-add-tugas-toggle" data-column="<?php echo esc_attr( $col_key ); ?>" title="Tambah tugas baru ke kolom <?php echo esc_attr( $col_key ); ?>">
                            <span class="sgd-add-plus">+</span> Tambah tugas
                        </button>

                        <!-- Inline Form to ask name and submit "Buat tugas" -->
                        <div class="sgd-inline-task-form" id="inline-form-<?php echo sanitize_title( $col_key ); ?>" style="display:none;">
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:6px; margin-bottom:8px; padding-bottom:7px; border-bottom:1px solid var(--sgd-border, #DCD3C1);">
                                <span style="font-size:11px; font-weight:800; color:var(--sgd-charcoal, #1F2421);">✏️ Tambah 1 Tugas</span>
                                <button type="button"
                                        class="sgd-btn sgd-btn-sm sgd-btn-green"
                                        style="font-size:10.5px; padding:4px 8px;"
                                        onclick="(function(col){var m=document.getElementById('sgd-modal-batch-import-quests'); if(!m) return; var inp=m.querySelector('input[name=default_column]'); if(inp) inp.value=col; m.classList.add('open');})('<?php echo esc_js( $col_key ); ?>');">
                                    📊 Import Excel (.xlsx)
                                </button>
                            </div>
                            <form method="post" class="sgd-form-create-task" data-column="<?php echo esc_attr( $col_key ); ?>">
                                <input type="hidden" name="sgd_action" value="sgd_create_quest_task">
                                <input type="hidden" name="team_id" value="<?php echo (int) ( $current_team ? $current_team->id : $team_id ); ?>">
                                <input type="hidden" name="column_name" value="<?php echo esc_attr( $col_key ); ?>">
                                <div class="sgd-form-group" style="margin-bottom:8px;">
                                    <input type="text" name="task_title" class="sgd-form-input sgd-input-task-name" placeholder="Ketik nama tugas..." required maxlength="255" autocomplete="off">
                                </div>
                                <div class="sgd-inline-meta-row" style="display:flex; gap:8px; margin-bottom:8px; flex-wrap:wrap;">
                                    <div style="flex:1.4; min-width:140px;">
                                        <label style="font-size:10px; color:#ffd700; display:block; margin-bottom:2px; font-weight:bold;">⚔️ Rank Quest (S-F):</label>
                                        <select name="quest_level" class="sgd-form-select" style="font-size:11px; padding:4px 6px;">
                                            <?php foreach ( sgd_get_quest_ranks() as $rk => $rdata ): ?>
                                                <option value="<?php echo esc_attr( $rk ); ?>" <?php selected( $rk, 'F' ); ?>>
                                                    <?php echo esc_html( $rdata['icon'] . ' Rank ' . $rk . ' (' . $rdata['scope'] . ' - Gate Lv.' . $rdata['level_gate'] . ')' ); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div style="flex:1.4;">
                                        <label style="font-size:10px; color:#00e5ff; display:block; margin-bottom:2px; font-weight:bold;">🎁 Pilihan Hadiah:</label>
                                        <select name="reward_type" class="sgd-form-select" style="font-size:11px; padding:4px 6px;">
                                            <option value="both">👑 XP & Gold</option>
                                            <option value="xp">⭐ Hanya XP</option>
                                            <option value="gold">💎 Hanya Gold</option>
                                            <option value="none">⚪ Tanpa Hadiah</option>
                                        </select>
                                    </div>
                                    <div style="flex:1.3;">
                                        <label style="font-size:10px; color:#2ecc71; display:block; margin-bottom:2px; font-weight:bold;">🏷️ Label / Tag:</label>
                                        <select name="task_tag" class="sgd-form-select" style="font-size:11px; padding:4px 6px;">
                                            <option value="">⚪ Tanpa Tag</option>
                                            <option value="Fitur">✨ Fitur</option>
                                            <option value="Bug">🐛 Bug</option>
                                            <option value="UI/UX">🎨 UI/UX</option>
                                            <option value="Review">📋 Review</option>
                                            <option value="Urgent">🔴 Urgent</option>
                                            <option value="Optimasi">⚡ Optimasi</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="sgd-form-group" style="margin-bottom:8px;">
                                    <label style="font-size:10px; color:var(--sgd-forest, #a55eea); display:flex; justify-content:space-between; align-items:center; margin-bottom:4px; font-weight:bold;">
                                        <span>👥 Tugaskan Anggota Tim (Bisa Pilih Banyak):</span>
                                        <span class="sgd-kanban-member-count-lbl" style="font-size:9.5px; opacity:0.85;">1 dipilih</span>
                                    </label>
                                    <div class="sgd-kanban-member-picker">
                                        <?php
                                        $inline_members_list = [];
                                        $seen_inline_ids = [];
                                        // Put current user first so they are easy to toggle
                                        $cu_obj = wp_get_current_user();
                                        if ( $current_user_id && $cu_obj && $cu_obj->ID ) {
                                            $inline_members_list[] = [
                                                'id'           => (int) $current_user_id,
                                                'display_name' => $cu_obj->display_name . ' (Saya)',
                                                'avatar'       => function_exists( 'sgd_get_user_avatar' ) ? sgd_get_user_avatar( $current_user_id ) : '⚔️',
                                            ];
                                            $seen_inline_ids[ (int) $current_user_id ] = true;
                                        }
                                        foreach ( $team_members_pool as $tmb ) {
                                            $tid_m = (int) $tmb['id'];
                                            if ( ! $tid_m || isset( $seen_inline_ids[ $tid_m ] ) ) {
                                                continue;
                                            }
                                            $inline_members_list[] = [
                                                'id'           => $tid_m,
                                                'display_name' => $tmb['display_name'],
                                                'avatar'       => $tmb['avatar'] ?? '⚔️',
                                            ];
                                            $seen_inline_ids[ $tid_m ] = true;
                                        }
                                        foreach ( $inline_members_list as $im_idx => $im ):
                                            $is_def_chk = ( $im_idx === 0 );
                                        ?>
                                            <label class="sgd-kanban-member-chip <?php echo $is_def_chk ? 'is-checked' : ''; ?>">
                                                <input type="checkbox" name="assigned_user_ids[]" value="<?php echo (int) $im['id']; ?>" <?php checked( $is_def_chk ); ?>>
                                                <span class="sgd-pixel-portrait-wrap"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $im['avatar'], 18 ) : $im['avatar']; ?></span>
                                                <span><?php echo esc_html( $im['display_name'] ); ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <div class="sgd-inline-meta-row" style="display:flex; gap:8px; margin-bottom:10px; flex-wrap:wrap;">
                                    <div style="flex:1; min-width:130px;">
                                        <label style="font-size:10px; color:var(--sgd-forest, #00e5ff); display:block; margin-bottom:2px; font-weight:bold;">📅 Tanggal Dikerjakan:</label>
                                        <input type="date" name="scheduled_date" class="sgd-form-input" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" style="font-size:11px; padding:4px 6px;" title="Tanggal tugas ini mulai dikerjakan dan muncul di Hari Ini">
                                    </div>
                                    <div style="flex:1.1; min-width:140px;">
                                        <label style="font-size:10px; color:var(--sgd-red, #ff6b6b); display:block; margin-bottom:2px; font-weight:bold;">⏰ Deadline (Opsional):</label>
                                        <input type="datetime-local" name="deadline" class="sgd-form-input" style="font-size:11px; padding:4px 6px;" title="Batas waktu akhir penyelesaian tugas">
                                    </div>
                                </div>
                                <?php if ( current_user_can( 'administrator' ) && function_exists( 'sgd_render_pixel_icon_picker' ) ): ?>
                                    <div class="sgd-inline-icon-picker-box" style="margin-bottom:10px;">
                                        <label style="font-size:10px; color:#ffd700; display:block; margin-bottom:4px; font-weight:bold;">🎨 Ikon Quest 16-Bit (Admin):</label>
                                        <?php echo sgd_render_pixel_icon_picker( 'task_icon', '', 'inline-qicon-' . sanitize_title( $col_key ), true ); ?>
                                    </div>
                                <?php endif; ?>
                                <!-- EXPLICIT PROMINENT SECRET TASK TOGGLE ROW -->
                                <div class="sgd-inline-secret-box" style="margin-bottom:10px;">
                                    <label class="sgd-secret-toggle-banner">
                                        <input type="checkbox" name="is_secret" value="1" class="sgd-secret-checkbox">
                                        <span class="sgd-secret-custom-checkbox"></span>
                                        <span class="sgd-secret-banner-text">
                                            <strong>🔒 Kunci sebagai Tugas Rahasia (Secret Task)</strong>
                                            <small>Jika dicentang, tugas ini disembunyikan dari siapapun kecuali anggota tugas & pembuat.</small>
                                        </span>
                                    </label>
                                </div>
                                <div class="sgd-form-group" style="margin-bottom:8px;">
                                    <label style="font-size:10px; color:var(--sgd-forest, #2ecc71); display:block; margin-bottom:2px; font-weight:bold;">☑️ Checklist Awal (Opsional, 1 item/baris):</label>
                                    <textarea name="checklist_lines" rows="2" class="sgd-form-textarea" placeholder="Item checklist 1&#10;Item checklist 2" style="font-size:11px; padding:4px 6px;"></textarea>
                                </div>
                                <div class="sgd-inline-form-actions">
                                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green sgd-btn-buat-tugas">
                                        Buat tugas
                                    </button>
                                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue sgd-btn-cancel-inline" data-column="<?php echo esc_attr( $col_key ); ?>">
                                        Batal
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Column Cards Dropzone List -->
                    <div class="sgd-column-cards-list" id="cards-list-<?php echo sanitize_title( $col_key ); ?>" data-column="<?php echo esc_attr( $col_key ); ?>">
                        <?php if ( empty( $tasks_in_col ) ): ?>
                            <div class="sgd-column-empty-placeholder">
                                Belum ada tugas di kolom ini.
                            </div>
                        <?php else: ?>
                            <?php foreach ( $tasks_in_col as $task ): ?>
                                <?php 
                                $has_deadline = ( ! empty( $task->deadline ) && $task->deadline !== '0000-00-00 00:00:00' );
                                $dl_status = 'safe';
                                $dl_icon = '📅';
                                $dl_display = '';
                                $card_deadline_class = '';
                                $deadline_badge = '';

                                if ( $has_deadline ) {
                                    $d_ts = strtotime( $task->deadline );
                                    $now_ts = current_time( 'timestamp' );

                                    $today_start = strtotime( 'today', $now_ts );
                                    $deadline_day_start = strtotime( 'today', $d_ts );
                                    $calendar_diff_days = (int) round( ( $deadline_day_start - $today_start ) / 86400 );

                                    $is_completed = ( ( $task->column_name ?? '' ) === 'Selesai' );
                                    $is_cancelled = ( ( $task->column_name ?? '' ) === 'Batal' );

                                    if ( $is_completed ) {
                                        $dl_status = 'completed';
                                        $dl_icon = '✅';
                                        $dl_display = 'Selesai (' . date( 'd M Y', $d_ts ) . ')';
                                        $deadline_badge = '<span class="sgd-task-deadline-pill completed">✅ Selesai</span>';
                                    } elseif ( $is_cancelled ) {
                                        $dl_status = 'cancelled';
                                        $dl_icon = '🚫';
                                        $dl_display = 'Batal (' . date( 'd M Y', $d_ts ) . ')';
                                        $deadline_badge = '<span class="sgd-task-deadline-pill cancelled">🚫 Batal</span>';
                                    } elseif ( $d_ts < $now_ts && $calendar_diff_days < 0 ) {
                                        $dl_status = 'overdue';
                                        $dl_icon = '⚠️';
                                        $dl_display = 'Lewat: ' . date( 'd M Y', $d_ts );
                                        $card_deadline_class = 'sgd-card-deadline-urgent';
                                        $deadline_badge = '<span class="sgd-task-deadline-pill overdue" title="Lewat tenggat: ' . esc_attr( date( 'd M Y', $d_ts ) ) . '">⚠️ Lewat</span>';
                                    } elseif ( $calendar_diff_days <= 0 ) {
                                        $dl_status = 'today';
                                        $dl_icon = '🚨';
                                        $dl_display = 'Hari Ini (' . date( 'H:i', $d_ts ) . ')';
                                        $card_deadline_class = 'sgd-card-deadline-urgent';
                                        $deadline_badge = '<span class="sgd-task-deadline-pill today" title="Tenggat hari ini: ' . esc_attr( date( 'd M Y', $d_ts ) ) . '">🚨 Hari Ini</span>';
                                    } elseif ( $calendar_diff_days <= 3 ) {
                                        $dl_status = 'urgent-3days';
                                        $dl_icon = '⏰';
                                        if ( $calendar_diff_days === 1 ) {
                                            $dl_display = 'Besok (' . date( 'd M', $d_ts ) . ')';
                                        } else {
                                            $dl_display = $calendar_diff_days . ' Hari Lagi (' . date( 'd M', $d_ts ) . ')';
                                        }
                                        $card_deadline_class = 'sgd-card-deadline-urgent';
                                        $deadline_badge = '<span class="sgd-task-deadline-pill urgent-3days" title="Tenggat: ' . esc_attr( date( 'd M Y', $d_ts ) ) . '">⏰ ' . $calendar_diff_days . ' Hari</span>';
                                    } elseif ( $calendar_diff_days <= 7 ) {
                                        $dl_status = 'upcoming';
                                        $dl_icon = '⏳';
                                        $dl_display = $calendar_diff_days . ' Hari Lagi (' . date( 'd M', $d_ts ) . ')';
                                        $deadline_badge = '<span class="sgd-task-deadline-pill upcoming" title="Tenggat: ' . esc_attr( date( 'd M Y', $d_ts ) ) . '">⏳ ' . $calendar_diff_days . ' Hari</span>';
                                    } else {
                                        $dl_status = 'safe';
                                        $dl_icon = '📅';
                                        $dl_display = date( 'd M Y', $d_ts );
                                        $deadline_badge = '<span class="sgd-task-deadline-pill" title="Tenggat: ' . esc_attr( date( 'd M Y', $d_ts ) ) . '">📅 ' . esc_html( date( 'd M', $d_ts ) ) . '</span>';
                                    }
                                }
                                $assigned_member_ids = array_column( $task->members ?? [], 'id' );
                                $tag_names_str = strtolower( implode( ' ', array_column( $task->tags ?? [], 'name' ) ) );
                                $has_cover = ( ! empty( $task->cover_image ) && $task->cover_image !== 'none' );
                                $is_my_task = $current_user_id && in_array( (int) $current_user_id, array_map('intval', $assigned_member_ids), true );
                                $is_secret_task = ! empty( $task->is_secret );
                                $my_task_class = $is_my_task ? 'sgd-card-is-mine' : '';
                                $secret_task_class = $is_secret_task ? 'sgd-card-is-secret' : '';
                                $card_rank_code = sgd_normalize_quest_rank( $task->quest_level ?? 'F' );
                                ?>
                                <div class="sgd-kanban-card <?php echo esc_attr( $card_deadline_class ); ?> <?php echo esc_attr( $my_task_class ); ?> <?php echo esc_attr( $secret_task_class ); ?> sgd-card-manager-draggable"
                                     draggable="true"
                                     data-task-id="<?php echo esc_attr( $task->id ); ?>"
                                     data-column="<?php echo esc_attr( $task->column_name ); ?>"
                                     data-title="<?php echo esc_attr( strtolower( $task->title ) ); ?>"
                                     data-assigned="<?php echo esc_attr( implode( ',', $assigned_member_ids ) ); ?>"
                                     data-is-mine="<?php echo $is_my_task ? 'true' : 'false'; ?>"
                                     data-is-secret="<?php echo $is_secret_task ? 'true' : 'false'; ?>"
                                     data-deadline-status="<?php echo esc_attr( $dl_status ); ?>"
                                     data-has-files="<?php echo ( $task->attachment_count > 0 ) ? 'true' : 'false'; ?>"
                                     data-rank="<?php echo esc_attr( $card_rank_code ); ?>"
                                     data-tags="<?php echo esc_attr( $tag_names_str ); ?>">

                                    <?php if ( $is_my_task ): ?>
                                        <div class="sgd-card-mine-ribbon">
                                            <span class="sgd-ribbon-text">★ TUGAS SAYA</span>
                                        </div>
                                    <?php endif; ?>

                                    <!-- CARD COVER IMAGE -->
                                    <div class="sgd-card-cover-wrap" id="card-cover-wrap-<?php echo esc_attr( $task->id ); ?>" style="<?php echo $has_cover ? '' : 'display:none;'; ?>">
                                        <img src="<?php echo $has_cover ? esc_url( $task->cover_image ) : ''; ?>" class="sgd-card-cover-img" id="card-cover-img-<?php echo esc_attr( $task->id ); ?>" alt="Cover" loading="lazy">
                                    </div>
                                    
                                    <!-- TAGS / LABELS ROW ON CARD -->
                                    <div class="sgd-card-tags-list">
                                        <?php if ( ! empty( $task->tags ) ): ?>
                                            <?php foreach ( $task->tags as $tg ): 
                                                $tg_color = esc_attr( $tg['color'] ?? '#00e5ff' );
                                                $tg_name = esc_html( $tg['name'] ?? '' );
                                            ?>
                                                <span class="sgd-card-tag-pill" style="--tag-color:<?php echo $tg_color; ?>; background:<?php echo $tg_color; ?>26; border-color:<?php echo $tg_color; ?>; color:<?php echo $tg_color; ?>;" title="Label: <?php echo $tg_name; ?>">
                                                    <span class="sgd-tag-dot" style="background:<?php echo $tg_color; ?>; box-shadow:0 0 6px <?php echo $tg_color; ?>;"></span>
                                                    <?php echo $tg_name; ?>
                                                </span>
                                            <?php endforeach; ?>
                                        <?php elseif ( $can_manage_team ): ?>
                                            <span class="sgd-card-tag-pill sgd-card-tag-pill-add" title="Klik kartu untuk menambahkan label/tag">
                                                <span class="sgd-tag-dot" style="background:#8fa0bd;"></span>
                                                + Tag
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="sgd-card-top">
                                        <div style="display:flex; align-items:center; gap:6px; flex:1; flex-wrap:wrap;">
                                            <span class="sgd-card-drag-handle" title="⭐ Drag kartu untuk memindahkan status tugas">⠿</span>
                                            <?php if ( ! empty( $task->icon ) && function_exists( 'sgd_render_pixel_quest_icon' ) && sgd_sanitize_quest_icon( $task->icon ) !== '' ): ?>
                                                <span class="sgd-card-quest-pixel-icon sgd-pixel-portrait-wrap" title="16-Bit Quest Icon">
                                                    <?php echo sgd_render_pixel_quest_icon( $task->icon, 28 ); ?>
                                                </span>
                                            <?php endif; ?>
                                            <h4 class="sgd-card-title"><?php echo esc_html( $task->title ); ?></h4>
                                            <?php if ( $is_secret_task ): ?>
                                                <span class="sgd-card-secret-badge" title="Tugas Rahasia: Hanya terlihat oleh anggota tugas">🔒 Rahasia</span>
                                            <?php endif; ?>
                                            <?php if ( $is_my_task ): ?>
                                                <span class="sgd-card-my-badge" title="Tugas ini ditugaskan kepada Anda">👤 Tugas Saya</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="sgd-card-quick-actions">
                                            <label class="sgd-card-quick-btn sgd-btn-quick-cover" title="Unggah Foto Sampul (Cover Image)" onclick="event.stopPropagation();">
                                                🖼️
                                                <input type="file" class="sgd-card-cover-upload-input" data-task-id="<?php echo esc_attr( $task->id ); ?>" accept="image/*" style="display:none;" onclick="event.stopPropagation();">
                                            </label>
                                            <label class="sgd-card-quick-btn sgd-btn-quick-upload" title="Unggah File ke Tugas Ini (Multi-File)" onclick="event.stopPropagation();">
                                                📎
                                                <input type="file" class="sgd-card-multiple-upload-input" data-task-id="<?php echo esc_attr( $task->id ); ?>" multiple style="display:none;" onclick="event.stopPropagation();">
                                            </label>
                                            <button type="button" class="sgd-card-quick-btn sgd-btn-clone-task" data-task-id="<?php echo esc_attr( $task->id ); ?>" title="Duplikat Tugas (Clone Task)">
                                                📋
                                            </button>
                                            <button type="button" class="sgd-card-quick-btn sgd-btn-del-task" data-task-id="<?php echo esc_attr( $task->id ); ?>" data-task-title="<?php echo esc_attr( $task->title ); ?>" title="Hapus Tugas">
                                                🗑️
                                            </button>
                                        </div>
                                    </div>

                                    <!-- QUEST RANK (S/A/B/C/D/E/F) & REWARD PILLS -->
                                    <?php 
                                    $rank_code = sgd_normalize_quest_rank( $task->quest_level ?? 'F' );
                                    $rank_info = sgd_get_quest_rank_info( $rank_code );
                                    $rt = $task->reward_type ?? 'both';
                                    $rxp = (int) ( $task->reward_xp ?? 200 );
                                    $rgold = (int) ( $task->reward_gold ?? 50 );
                                    $is_awarded = ! empty( $task->reward_awarded );

                                    // Scaling info for logged-in user
                                    $user_scaling = null;
                                    if ( $current_user_id && function_exists('sgd_calculate_quest_reward_ratio') && function_exists('sgd_get_user_xp_data') ) {
                                        $my_xp_data = sgd_get_user_xp_data( $current_user_id );
                                        $my_lvl = max( 1, (int) $my_xp_data['level'] );
                                        $user_scaling = sgd_calculate_quest_reward_ratio( $rank_code, $my_lvl );
                                    }
                                    ?>
                                    <div class="sgd-card-quest-meta-row">
                                        <span class="sgd-quest-rank-badge rank-<?php echo esc_attr( strtolower( $rank_code ) ); ?> <?php echo $user_scaling ? 'diff-' . esc_attr($user_scaling['difficulty']) : ''; ?>" 
                                              onclick="sgdFilterByRank('<?php echo esc_js( $rank_code ); ?>', event);"
                                              style="cursor:pointer; background:<?php echo esc_attr( $rank_info['badge_bg'] ); ?>; border:1px solid <?php echo esc_attr( $rank_info['badge_border'] ); ?>; color:<?php echo esc_attr( $rank_info['color'] ); ?>; box-shadow:<?php echo esc_attr( $rank_info['glow'] ); ?>; font-size:10px; padding:2px 7px; border-radius:4px; font-weight:bold; display:inline-flex; align-items:center; gap:4px;"
                                              title="<?php echo esc_attr( $rank_info['name'] . ': ' . $rank_info['definition'] . ' (' . $rank_info['scope'] . ') • Gate: Lv.' . $rank_info['level_gate'] . ($user_scaling ? ' • Porsi Hadiah: ' . $user_scaling['percent'] . '%' : '') . ' • Klik untuk filter Rank ' . $rank_code ); ?>">
                                            <span style="pointer-events:none;"><?php echo $rank_info['icon']; ?></span>
                                            <span style="pointer-events:none;"><?php echo esc_html( $rank_info['name'] ); ?></span>
                                        </span>

                                        <?php if ( $rt === 'xp' || $rt === 'both' ): ?>
                                            <span class="sgd-card-reward-pill reward-xp" title="Hadiah XP: <?php echo number_format($rxp); ?> XP<?php echo $user_scaling && $user_scaling['percent'] < 100 ? ' (Porsi kamu: ' . round($rxp * $user_scaling['ratio']) . ' XP)' : ''; ?>">
                                                ⭐ +<?php echo number_format( $rxp ); ?> XP
                                            </span>
                                        <?php endif; ?>

                                        <?php if ( $rt === 'gold' || $rt === 'both' ): ?>
                                            <span class="sgd-card-reward-pill reward-gold" title="Hadiah Gold/Diamonds: <?php echo number_format($rgold); ?> 💎<?php echo $user_scaling && $user_scaling['percent'] < 100 ? ' (Porsi kamu: ' . round($rgold * $user_scaling['ratio']) . ' 💎)' : ''; ?>">
                                                💎 +<?php echo number_format( $rgold ); ?>
                                            </span>
                                        <?php endif; ?>

                                        <?php if ( $user_scaling && $user_scaling['percent'] < 100 && ! $is_awarded ): ?>
                                            <span class="sgd-card-scaling-pill" title="Level Anda (Lv.<?php echo $my_lvl; ?>) lebih tinggi dari Quest (Lv.<?php echo $ql; ?>): Anda mendapat <?php echo $user_scaling['percent']; ?>% porsi hadiah.">
                                                ⚡ <?php echo $user_scaling['percent']; ?>% Porsi
                                            </span>
                                        <?php endif; ?>

                                        <?php if ( $is_awarded ): ?>
                                            <span class="sgd-card-reward-pill reward-claimed" title="Hadiah tugas ini sudah dibagikan kepada anggota tim!">
                                                🏆 Diklaim
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ( ! empty( $task->description ) ): ?>
                                        <div class="sgd-card-desc-snippet">
                                            <?php echo wp_trim_words( wp_strip_all_tags( $task->description ), 14 ); ?>
                                        </div>
                                    <?php endif; ?>

                                    <!-- WORKFLOW STATUS CALLOUTS: Submitted / Verified / Needs Revision / Blocked (Reason + Owner) -->
                                    <?php
                                    $wf_status = $task->verification_status ?? 'none';
                                    $wf_verified = ! empty( $task->work_verified );
                                    $wf_blocked = ( $task->column_name === 'Blocked' || ! empty( $task->is_blocked ) );
                                    $wf_open_dep = ( ! empty( $task->has_open_dependency ) && ( $task->dependency_status ?? '' ) === 'open' );
                                    ?>
                                    <?php if ( $wf_verified && ( $wf_blocked || $wf_open_dep || $task->column_name !== 'Selesai' ) ): ?>
                                        <div class="sgd-card-workflow-banner wf-verified">
                                            <strong>✓ Kerja Teknisi Terverifikasi</strong>
                                            <span>Oleh: <?php echo esc_html( $task->verified_by_name ?: 'Supervisor' ); ?><?php echo $wf_open_dep ? ' · Menunggu Part/Vendor selesai' : ''; ?></span>
                                        </div>
                                    <?php elseif ( $wf_status === 'submitted' && $task->column_name === 'Submitted' ): ?>
                                        <div class="sgd-card-workflow-banner wf-submitted">
                                            <strong>📤 Submitted · Menunggu Verifikasi (Belum Selesai)</strong>
                                            <?php if ( ! empty( $task->submitted_by_name ) ): ?>
                                                <span>Disubmit oleh: <?php echo esc_html( $task->submitted_by_name ); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php elseif ( $wf_status === 'needs_revision' ): ?>
                                        <div class="sgd-card-workflow-banner wf-revision">
                                            <strong>↩️ Needs Revision (Perlu Perbaikan)</strong>
                                            <?php if ( ! empty( $task->verification_notes ) ): ?>
                                                <span><?php echo esc_html( wp_trim_words( $task->verification_notes, 18 ) ); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ( $wf_blocked || $wf_open_dep ): ?>
                                        <div class="sgd-card-workflow-banner wf-blocked">
                                            <strong>🚧 <?php echo $wf_open_dep ? 'Dependensi ' . strtoupper( esc_html( $task->dependency_type ?: 'Part/Vendor' ) ) . ' Terbuka' : 'Terblokir (Blocked)'; ?></strong>
                                            <span><strong>Alasan:</strong> <?php echo esc_html( wp_trim_words( $task->blocker_reason ?: $task->dependency_note ?: 'Menunggu tindak lanjut', 20 ) ); ?></span>
                                            <span><strong>👤 PIC / Owner:</strong> <?php echo esc_html( $task->blocker_owner_name ?: $task->dependency_owner_name ?: 'Koordinator' ); ?></span>
                                        </div>
                                    <?php endif; ?>

                                    <!-- CLEAR WORK DATE & DEADLINE STRIP (ALWAYS VISIBLE ON EVERY CARD) -->
                                    <?php
                                    $has_sched = ( ! empty( $task->scheduled_date ) && $task->scheduled_date !== '0000-00-00' );
                                    $today_ymd = current_time( 'Y-m-d' );
                                    $tomorrow_ymd = date( 'Y-m-d', strtotime( '+1 day', current_time( 'timestamp' ) ) );

                                    $sched_date_text = 'Belum diatur';
                                    $sched_tag_text = '';
                                    $sched_tone = 'tone-empty';
                                    if ( $has_sched ) {
                                        $sched_date_text = date( 'd M Y', strtotime( $task->scheduled_date ) );
                                        if ( $task->scheduled_date === $today_ymd ) {
                                            $sched_tag_text = 'Hari Ini';
                                            $sched_tone = 'tone-forest';
                                        } elseif ( $task->scheduled_date === $tomorrow_ymd ) {
                                            $sched_tag_text = 'Besok';
                                            $sched_tone = 'tone-charcoal';
                                        } elseif ( $task->scheduled_date > $today_ymd ) {
                                            $sched_tag_text = 'Terjadwal';
                                            $sched_tone = 'tone-charcoal';
                                        } else {
                                            $sched_tag_text = 'Aktif';
                                            $sched_tone = 'tone-forest';
                                        }
                                    }

                                    $dl_exact_text = 'Belum diatur';
                                    $dl_tag_text = '';
                                    $dl_tone = 'tone-empty';
                                    if ( $has_deadline ) {
                                        $dl_exact_text = date( 'd M Y, H:i', $d_ts );
                                        if ( $dl_status === 'completed' ) {
                                            $dl_tag_text = 'Selesai';
                                            $dl_tone = 'tone-forest';
                                        } elseif ( $dl_status === 'cancelled' ) {
                                            $dl_tag_text = 'Batal';
                                            $dl_tone = 'tone-charcoal';
                                        } elseif ( $dl_status === 'overdue' ) {
                                            $dl_tag_text = 'Lewat Tenggat';
                                            $dl_tone = 'tone-red';
                                        } elseif ( $dl_status === 'today' ) {
                                            $dl_tag_text = 'Jatuh Tempo Hari Ini';
                                            $dl_tone = 'tone-red';
                                        } elseif ( $dl_status === 'urgent-3days' ) {
                                            $dl_tag_text = ( $calendar_diff_days === 1 ) ? 'Besok' : $calendar_diff_days . ' Hari Lagi';
                                            $dl_tone = 'tone-amber';
                                        } elseif ( $dl_status === 'upcoming' ) {
                                            $dl_tag_text = $calendar_diff_days . ' Hari Lagi';
                                            $dl_tone = 'tone-amber';
                                        } else {
                                            $dl_tag_text = 'Aman';
                                            $dl_tone = 'tone-charcoal';
                                        }
                                    }
                                    ?>
                                    <div class="sgd-card-schedule-box" onclick="event.stopPropagation(); sgdQuickEditTaskDates(<?php echo (int) $task->id; ?>);" style="cursor:pointer;" title="Klik untuk atur Tanggal Dikerjakan & Deadline">
                                        <div class="sgd-card-sched-row <?php echo esc_attr( $sched_tone ); ?>">
                                            <span class="sgd-sched-lbl">📅 Kerjakan:</span>
                                            <strong class="sgd-sched-val"><?php echo esc_html( $sched_date_text ); ?></strong>
                                            <?php if ( $sched_tag_text ): ?>
                                                <span class="sgd-sched-tag"><?php echo esc_html( $sched_tag_text ); ?></span>
                                            <?php else: ?>
                                                <span class="sgd-sched-set-link">+ Atur</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="sgd-card-sched-row <?php echo esc_attr( $dl_tone ); ?>">
                                            <span class="sgd-sched-lbl">⏰ Deadline:</span>
                                            <strong class="sgd-sched-val"><?php echo esc_html( $dl_exact_text ); ?></strong>
                                            <?php if ( $dl_tag_text ): ?>
                                                <span class="sgd-sched-tag"><?php echo esc_html( $dl_tag_text ); ?></span>
                                            <?php else: ?>
                                                <span class="sgd-sched-set-link">+ Atur</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <!-- CHECKLIST / SUBTASKS WIDGET ON CARD -->
                                    <?php
                                    $chk_items = ! empty( $task->checklist ) && is_array( $task->checklist ) ? $task->checklist : [];
                                    $chk_total = count( $chk_items );
                                    $chk_done = count( array_filter( $chk_items, function( $ci ) { return ! empty( $ci['completed'] ); } ) );
                                    $chk_pct = $chk_total > 0 ? round( ( $chk_done / $chk_total ) * 100 ) : 0;
                                    ?>
                                    <div class="sgd-card-checklist-box" data-task-id="<?php echo esc_attr( $task->id ); ?>" onclick="event.stopPropagation();">
                                        <div class="sgd-card-chk-header">
                                            <div class="sgd-card-chk-header-title">
                                                <span class="sgd-card-chk-icon">☑️</span>
                                                <span class="sgd-card-chk-label">Checklist:</span>
                                                <span class="sgd-card-chk-counter" id="chk-counter-<?php echo esc_attr( $task->id ); ?>"><?php echo "{$chk_done}/{$chk_total}"; ?></span>
                                            </div>
                                            <?php if ( $can_manage_team ): ?>
                                                <button type="button" class="sgd-btn-card-add-chk-toggle" data-task-id="<?php echo esc_attr( $task->id ); ?>" title="Tambah item checklist verifikasi manager">+ Item</button>
                                            <?php endif; ?>
                                        </div>

                                        <!-- Mini Progress Bar -->
                                        <div class="sgd-card-chk-progress-wrap" id="chk-progress-wrap-<?php echo esc_attr( $task->id ); ?>" style="<?php echo $chk_total > 0 ? '' : 'display:none;'; ?>">
                                            <div class="sgd-card-chk-progress-bar <?php echo $chk_pct === 100 ? 'done' : ''; ?>" id="chk-progress-bar-<?php echo esc_attr( $task->id ); ?>" style="width:<?php echo $chk_pct; ?>%;"></div>
                                        </div>

                                        <!-- Checklist Items List -->
                                        <div class="sgd-card-chk-items" id="chk-items-<?php echo esc_attr( $task->id ); ?>">
                                            <?php foreach ( $chk_items as $c_idx => $item ): 
                                                $is_c = ! empty( $item['completed'] );
                                                $c_id = esc_attr( $item['id'] ?? '' );
                                            ?>
                                                <label class="sgd-card-chk-item <?php echo $is_c ? 'completed' : ''; ?>" id="chk-item-row-<?php echo $c_id !== '' ? $c_id : $c_idx; ?>">
                                                    <input type="checkbox" class="sgd-card-chk-box" data-task-id="<?php echo esc_attr( $task->id ); ?>" data-item-id="<?php echo $c_id; ?>" <?php checked( $is_c ); ?> <?php echo $can_manage_team ? '' : 'disabled title="Hanya Manager Tim atau Administrator yang berhak memverifikasi checklist"'; ?>>
                                                    <span class="sgd-card-chk-text"><?php echo esc_html( $item['text'] ?? '' ); ?></span>
                                                    <?php if ( $can_manage_team ): ?>
                                                        <button type="button" class="sgd-card-chk-del-btn" data-task-id="<?php echo esc_attr( $task->id ); ?>" data-item-id="<?php echo $c_id; ?>" data-item-index="<?php echo (int) $c_idx; ?>" title="Hapus item checklist">✕</button>
                                                    <?php endif; ?>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>

                                        <!-- Quick Add Item Row for Manager -->
                                        <?php if ( $can_manage_team ): ?>
                                            <div class="sgd-card-chk-add-row" id="chk-add-row-<?php echo esc_attr( $task->id ); ?>" style="<?php echo $chk_total === 0 ? 'display:flex;' : 'display:none;'; ?>">
                                                <input type="text" class="sgd-card-chk-add-input" id="chk-add-input-<?php echo esc_attr( $task->id ); ?>" placeholder="Ketik checklist verifikasi..." maxlength="255">
                                                <button type="button" class="sgd-btn-card-add-chk-submit" data-task-id="<?php echo esc_attr( $task->id ); ?>" title="Tambahkan item">+</button>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="sgd-card-footer">
                                        <div class="sgd-card-footer-left">
                                            <?php if ( $task->comment_count > 0 ): ?>
                                                <span class="sgd-card-indicator" title="<?php echo $task->comment_count; ?> Komentar">
                                                    💬 <?php echo $task->comment_count; ?>
                                                </span>
                                            <?php endif; ?>
                                            <label class="sgd-card-upload-pill" id="card-upload-pill-<?php echo esc_attr( $task->id ); ?>" title="Klik untuk unggah file dokumen/gambar (multi-file)" onclick="event.stopPropagation();">
                                                📎 <span class="sgd-card-att-count" id="card-att-count-<?php echo esc_attr( $task->id ); ?>"><?php echo (int) $task->attachment_count; ?></span>
                                                <span class="sgd-card-att-add">+ File</span>
                                                <input type="file" class="sgd-card-multiple-upload-input" data-task-id="<?php echo esc_attr( $task->id ); ?>" multiple style="display:none;" onclick="event.stopPropagation();">
                                            </label>
                                        </div>

                                        <div class="sgd-card-footer-right">
                                            <!-- Assigned Member Avatars -->
                                            <div class="sgd-card-member-chips" onclick="event.stopPropagation(); sgdQuickEditTaskMembers(<?php echo esc_attr( $task->id ); ?>);" style="cursor:pointer;" title="<?php echo ! empty( $task->members ) ? esc_attr( 'Anggota: ' . implode( ', ', array_column( $task->members, 'display_name' ) ) . ' • Klik untuk edit anggota' ) : 'Belum ada anggota ditugaskan. Klik untuk menugaskan anggota.'; ?>">
                                                <?php if ( ! empty( $task->members ) ): ?>
                                                    <?php foreach ( $task->members as $idx => $tm ): 
                                                        $tm_job = function_exists('sgd_get_user_job_class') ? sgd_get_user_job_class( $tm['id'] ) : 'Staff';
                                                    ?>
                                                        <span class="sgd-card-avatar <?php echo ( (int)$tm['id'] === (int)$current_user_id ) ? 'sgd-card-avatar-me' : ''; ?>" title="<?php echo esc_attr( $tm['display_name'] . ' (' . $tm_job . ')' . ( (int)$tm['id'] === (int)$current_user_id ? ' - Anda' : '' ) ); ?>" style="z-index:<?php echo 10 - $idx; ?>;">
                                                            <span class="sgd-avatar-icon sgd-pixel-portrait-wrap"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $tm['avatar'], 22 ) : $tm['avatar']; ?></span>
                                                        </span>
                                                    <?php endforeach; ?>
                                                <?php elseif ( $can_manage_team ): ?>
                                                    <span class="sgd-card-avatar sgd-card-avatar-unassigned" title="Belum ada anggota yang ditugaskan. Klik kartu untuk menugaskan anggota.">
                                                        👤+
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Quick Move Column Selector -->
                                    <div class="sgd-card-move-bar" onclick="event.stopPropagation();">
                                        <span style="font-size:9px; color:var(--sgd-text-muted, #8fa0bd);">Pindah:</span>
                                        <?php
                                        $quick_move_cols = $can_manage_team
                                            ? [ 'To do list', 'Dikerjakan', 'Submitted', 'Blocked', 'Selesai' ]
                                            : [ 'To do list', 'Dikerjakan', 'Submitted', 'Blocked' ];
                                        foreach ( $quick_move_cols as $target_c ):
                                            if ( $target_c !== $task->column_name ):
                                        ?>
                                            <button type="button" class="sgd-quick-move-pill" data-task-id="<?php echo esc_attr( $task->id ); ?>" data-target-column="<?php echo esc_attr( $target_c ); ?>" title="Pindahkan ke <?php echo esc_attr( $target_c ); ?>">
                                                ➔ <?php echo esc_html( $target_c ); ?>
                                            </button>
                                        <?php 
                                            endif;
                                        endforeach; ?>
                                    </div>

                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                </div>
            <?php endforeach; ?>
        </div>

    <?php endif; ?>

</div><!-- .sgd-quests-wrapper -->


<!-- ======================================================== -->
<!-- MODAL 1: BUAT TASK GROUP BARU (HQ, TIM, PROYEK) -->
<!-- ======================================================== -->
<div class="sgd-modal-backdrop" id="sgd-modal-create-team">
    <div class="sgd-modal-box" style="max-width:620px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title">👥 Buat Task Group Baru (Tim)</h3>
            <button type="button" class="sgd-modal-close" data-close-modal="sgd-modal-create-team">&times;</button>
        </div>
        <form method="post" action="">
            <input type="hidden" name="sgd_action" value="sgd_create_quest_team">
            <div class="sgd-modal-body">
                
                <!-- 3 Option Types: HQ, Tim, Proyek -->
                <div class="sgd-form-group">
                    <label class="sgd-form-label">Pilih Tipe Task Group (3 Pilihan):</label>
                    <div class="sgd-type-radio-selector">
                        <label class="sgd-type-radio-card">
                            <input type="radio" name="team_type" value="hq">
                            <div class="sgd-radio-card-content">
                                <span class="sgd-radio-card-icon">🏢</span>
                                <strong class="sgd-radio-card-title">HQ</strong>
                                <span class="sgd-radio-card-desc">Markas Pusat & Koordinasi Operasional Utama</span>
                            </div>
                        </label>
                        <label class="sgd-type-radio-card active">
                            <input type="radio" name="team_type" value="tim" checked>
                            <div class="sgd-radio-card-content">
                                <span class="sgd-radio-card-icon">👥</span>
                                <strong class="sgd-radio-card-title">Tim</strong>
                                <span class="sgd-radio-card-desc">Departemen & Regu Kerja Harian</span>
                            </div>
                        </label>
                        <label class="sgd-type-radio-card">
                            <input type="radio" name="team_type" value="proyek">
                            <div class="sgd-radio-card-content">
                                <span class="sgd-radio-card-icon">🚀</span>
                                <strong class="sgd-radio-card-title">Proyek</strong>
                                <span class="sgd-radio-card-desc">Proyek Khusus & Inisiatif Lapangan</span>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- TimName field -->
                <div class="sgd-form-group">
                    <label class="sgd-form-label" for="sgd-input-timname">Nama Tim (TimName) <span style="color:#ff5252;">*</span>:</label>
                    <input type="text" name="team_name" id="sgd-input-timname" class="sgd-form-input" placeholder="Contoh: Tim Frontend Dev, HQ Operasional, Proyek Gedung A" required maxlength="255">
                </div>

                <!-- Description field -->
                <div class="sgd-form-group">
                    <label class="sgd-form-label" for="sgd-input-timdesc">Deskripsi Task Group (Opsional):</label>
                    <textarea name="team_description" id="sgd-input-timdesc" class="sgd-form-textarea" rows="2" placeholder="Tuliskan tujuan atau fokus task group ini..."></textarea>
                </div>

                <!-- Manager Assignment -->
                <div class="sgd-form-group">
                    <label class="sgd-form-label" for="sgd-select-manager">Tugaskan Manager Tim (Manager):</label>
                    <select name="manager_id" id="sgd-select-manager" class="sgd-form-select">
                        <?php foreach ( $users as $u ): 
                            $u_class = function_exists('sgd_get_user_job_class') ? sgd_get_user_job_class( $u->ID ) : 'Staff';
                            $u_avatar = function_exists('sgd_get_user_avatar') ? sgd_get_user_avatar( $u->ID ) : '👤';
                        ?>
                            <option value="<?php echo esc_attr( $u->ID ); ?>" <?php selected( $u->ID, $current_user_id ); ?>>
                                <?php echo $u_avatar . ' ' . esc_html( $u->display_name ) . ' (' . esc_html( $u_class ) . ')'; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Members Assignment -->
                <div class="sgd-form-group">
                    <label class="sgd-form-label">Tugaskan Anggota Tim (Members):</label>
                    <div class="sgd-members-checklist-grid">
                        <?php foreach ( $users as $u ): 
                            $u_class = function_exists('sgd_get_user_job_class') ? sgd_get_user_job_class( $u->ID ) : 'Staff';
                            $u_avatar = function_exists('sgd_get_user_avatar') ? sgd_get_user_avatar( $u->ID ) : '👤';
                        ?>
                            <label class="sgd-member-check-item">
                                <input type="checkbox" name="member_ids[]" value="<?php echo esc_attr( $u->ID ); ?>" checked>
                                <span class="sgd-check-avatar sgd-pixel-portrait-wrap"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $u_avatar, 24 ) : $u_avatar; ?></span>
                                <span class="sgd-check-info">
                                    <strong><?php echo esc_html( $u->display_name ); ?></strong>
                                    <small><?php echo esc_html( $u_class ); ?></small>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

            </div>
            <div class="sgd-modal-footer">
                <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" data-close-modal="sgd-modal-create-team">Batal</button>
                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-gold">👥 Buat Tim</button>
            </div>
        </form>
    </div>
</div>


<!-- ======================================================== -->
<!-- MODAL 2: EDIT TASK GROUP (PENGATURAN TIM) -->
<!-- ======================================================== -->
<div class="sgd-modal-backdrop" id="sgd-modal-edit-team">
    <div class="sgd-modal-box" style="max-width:620px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title">⚙️ Edit Pengaturan Task Group</h3>
            <button type="button" class="sgd-modal-close" data-close-modal="sgd-modal-edit-team">&times;</button>
        </div>
        <form method="post" action="" id="sgd-form-edit-team">
            <input type="hidden" name="sgd_action" value="sgd_update_quest_team">
            <input type="hidden" name="team_id" id="edit-team-id" value="">
            <div class="sgd-modal-body">
                
                <div class="sgd-form-group">
                    <label class="sgd-form-label">Tipe Task Group:</label>
                    <div class="sgd-type-radio-selector">
                        <label class="sgd-type-radio-card" id="edit-type-hq-card">
                            <input type="radio" name="team_type" value="hq" id="edit-type-hq">
                            <div class="sgd-radio-card-content">
                                <span class="sgd-radio-card-icon">🏢</span>
                                <strong class="sgd-radio-card-title">HQ</strong>
                            </div>
                        </label>
                        <label class="sgd-type-radio-card" id="edit-type-tim-card">
                            <input type="radio" name="team_type" value="tim" id="edit-type-tim">
                            <div class="sgd-radio-card-content">
                                <span class="sgd-radio-card-icon">👥</span>
                                <strong class="sgd-radio-card-title">Tim</strong>
                            </div>
                        </label>
                        <label class="sgd-type-radio-card" id="edit-type-proyek-card">
                            <input type="radio" name="team_type" value="proyek" id="edit-type-proyek">
                            <div class="sgd-radio-card-content">
                                <span class="sgd-radio-card-icon">🚀</span>
                                <strong class="sgd-radio-card-title">Proyek</strong>
                            </div>
                        </label>
                    </div>
                </div>

                <div class="sgd-form-group">
                    <label class="sgd-form-label" for="edit-team-name">Nama Tim (TimName):</label>
                    <input type="text" name="team_name" id="edit-team-name" class="sgd-form-input" required maxlength="255">
                </div>

                <div class="sgd-form-group">
                    <label class="sgd-form-label" for="edit-team-desc">Deskripsi Task Group:</label>
                    <textarea name="team_description" id="edit-team-desc" class="sgd-form-textarea" rows="2"></textarea>
                </div>

                <div class="sgd-form-group">
                    <label class="sgd-form-label" for="edit-team-manager">Manager Tim:</label>
                    <select name="manager_id" id="edit-team-manager" class="sgd-form-select">
                        <?php foreach ( $users as $u ): 
                            $u_class = function_exists('sgd_get_user_job_class') ? sgd_get_user_job_class( $u->ID ) : 'Staff';
                            $u_avatar = function_exists('sgd_get_user_avatar') ? sgd_get_user_avatar( $u->ID ) : '👤';
                        ?>
                            <option value="<?php echo esc_attr( $u->ID ); ?>">
                                <?php echo $u_avatar . ' ' . esc_html( $u->display_name ) . ' (' . esc_html( $u_class ) . ')'; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="sgd-form-group">
                    <label class="sgd-form-label">Anggota Tim (Members):</label>
                    <div class="sgd-members-checklist-grid" id="edit-members-grid">
                        <?php foreach ( $users as $u ): 
                            $u_class = function_exists('sgd_get_user_job_class') ? sgd_get_user_job_class( $u->ID ) : 'Staff';
                            $u_avatar = function_exists('sgd_get_user_avatar') ? sgd_get_user_avatar( $u->ID ) : '👤';
                        ?>
                            <label class="sgd-member-check-item">
                                <input type="checkbox" name="member_ids[]" value="<?php echo esc_attr( $u->ID ); ?>" class="edit-member-check" data-user-id="<?php echo esc_attr( $u->ID ); ?>">
                                <span class="sgd-check-avatar sgd-pixel-portrait-wrap"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $u_avatar, 24 ) : $u_avatar; ?></span>
                                <span class="sgd-check-info">
                                    <strong><?php echo esc_html( $u->display_name ); ?></strong>
                                    <small><?php echo esc_html( $u_class ); ?></small>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

            </div>
            <div class="sgd-modal-footer">
                <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" data-close-modal="sgd-modal-edit-team">Batal</button>
                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-gold">💾 Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>


<!-- ======================================================== -->
<!-- MODAL 3: DETAIL TUGAS, WYSIWYG, ANGGOTA, CLONE & CHAT -->
<!-- ======================================================== -->
<div class="sgd-modal-backdrop" id="sgd-modal-task-detail">
    <div class="sgd-modal-box sgd-modal-task-box" style="max-width:980px; width:95%;">
        
        <div class="sgd-modal-header sgd-task-modal-header">
            <div class="sgd-task-modal-header-left">
                <span class="sgd-task-col-badge" id="modal-task-column-badge">📝 To do list</span>
                <span class="sgd-task-id-badge" id="modal-task-id-display">#0</span>
            </div>
            
            <div class="sgd-task-modal-header-actions">
                <!-- Add Label button (Admin Need) -->
                <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" id="modal-btn-add-label-trigger" title="Tambah Label / Tag">
                    🏷️ Tambah Label
                </button>
                <!-- Clone Task button -->
                <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-purple" id="modal-btn-clone-task" title="Duplikat tugas ini (Clone task)">
                    📋 Duplikat Tugas
                </button>
                <!-- Delete Task button -->
                <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-red" id="modal-btn-delete-task" title="Hapus tugas ini">
                    🗑️ Hapus
                </button>
                <button type="button" class="sgd-modal-close" data-close-modal="sgd-modal-task-detail">&times;</button>
            </div>
        </div>

        <form method="post" id="sgd-form-update-task" action="">
            <input type="hidden" name="sgd_action" value="sgd_update_quest_task">
            <input type="hidden" name="task_id" id="modal-task-id" value="">
            <input type="hidden" name="team_id" value="<?php echo esc_attr( $team_id ); ?>">

            <div class="sgd-modal-body sgd-task-modal-body">
                <div class="sgd-task-modal-grid">
                    
                    <!-- LEFT COLUMN: Title, WYSIWYG Editor, Attachments, Comments -->
                    <div class="sgd-task-modal-main">
                        
                        <!-- Task Title Input -->
                        <div class="sgd-form-group" style="margin-bottom:12px;">
                            <label class="sgd-form-label" for="modal-task-title">Judul Tugas (Task Title):</label>
                            <input type="text" name="task_title" id="modal-task-title" class="sgd-form-input sgd-title-input-large" required maxlength="255">
                        </div>

                        <!-- ASSIGNED MEMBERS QUICK SHOWCASE & JUMP BAR -->
                        <div class="sgd-modal-members-header-bar" style="background:#0a0f1d; border:1.5px solid rgba(0,229,255,0.4); border-radius:8px; padding:10px 14px; margin-bottom:16px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; box-shadow:0 4px 12px rgba(0,0,0,0.3);">
                            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                                <span style="font-size:11px; font-weight:bold; color:#00e5ff; text-transform:uppercase; letter-spacing:0.5px; display:flex; align-items:center; gap:5px;">
                                    👥 Anggota Bertugas:
                                </span>
                                <div id="modal-active-members-chips" style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                    <span style="font-size:11px; color:#8fa0bd; font-style:italic;">Memuat anggota...</span>
                                </div>
                            </div>
                            <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" id="modal-btn-jump-members" style="font-size:11px; padding:4px 12px; font-weight:bold; white-space:nowrap;" title="Lihat dan centang anggota yang ditugaskan di panel samping">
                                ✏️ Edit Anggota ➔
                            </button>
                        </div>

                        <!-- SECRET TASK TOGGLE BANNER -->
                        <div class="sgd-modal-secret-box">
                            <label class="sgd-secret-modal-toggle" title="Jika aktif, tugas ini tersembunyi dari siapapun kecuali anggota tugas ini">
                                <input type="checkbox" name="is_secret" id="modal-task-is-secret" value="1">
                                <span class="sgd-secret-modal-slider"></span>
                                <span class="sgd-secret-modal-text">
                                    <strong>🔒 Kunci sebagai Tugas Rahasia (Secret Task)</strong>
                                    <small>Hanya anggota tugas & pembuat yang dapat melihat dan membuka kartu ini di Kanban.</small>
                                </span>
                            </label>
                        </div>

                        <!-- WORKFLOW GOVERNANCE PANEL: Submitted -> Verified / Needs Revision + Blocked (Reason & Owner) + Open Part/Vendor Dependency -->
                        <div class="sgd-wf-control-card" id="modal-wf-governance-panel">
                            <div class="sgd-wf-section-title">
                                <span>🔄 Status Verifikasi & Hambatan Operasional</span>
                                <span class="sgd-pill sgd-pill-charcoal" id="modal-wf-status-pill">Dalam Proses</span>
                            </div>

                            <!-- Dynamic Live Banner (Populated by JS when opening card) -->
                            <div id="modal-wf-live-summary" style="font-size:12.5px; color:var(--sgd-text-muted); margin-bottom:10px;">
                                Unggah foto bukti kerja di bagian Lampiran, lalu kirim ke status <strong>Submitted</strong> untuk diverifikasi supervisor.
                            </div>

                            <!-- A. TECHNICIAN SUBMIT WORK ACTION -->
                            <div id="modal-wf-submit-box" style="padding-top:8px; border-top:1px solid var(--sgd-border); margin-top:8px;">
                                <label class="sgd-form-label" for="modal-wf-submit-photo" style="margin-bottom:4px;">📷 Foto Bukti Pekerjaan Selesai (Wajib untuk Teknisi — diperiksa Manager):</label>
                                <input type="file" id="modal-wf-submit-photo" accept="image/*" class="sgd-form-input" style="font-size:12px; margin-bottom:8px;">
                                <label class="sgd-form-label" for="modal-wf-submit-notes" style="margin-bottom:4px;">📤 Catatan Pekerjaan untuk Approval Manager (Submitted ≠ Selesai):</label>
                                <textarea id="modal-wf-submit-notes" rows="2" class="sgd-form-textarea" placeholder="Ringkasan hasil pekerjaan & kondisi lapangan..." style="font-size:12px;"></textarea>
                                <div class="sgd-wf-actions-row">
                                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-amber" id="modal-btn-submit-work">
                                        📤 Kirim Bukti ke Manager (Menunggu Approval)
                                    </button>
                                </div>
                            </div>

                            <!-- B. SUPERVISOR / COORDINATOR VERIFICATION CONTROLS (DECOUPLED FROM PART/VENDOR DEPENDENCY) -->
                            <?php if ( $can_manage_team ): ?>
                                <div id="modal-wf-supervisor-box" style="padding-top:10px; border-top:1px solid var(--sgd-border); margin-top:10px;">
                                    <label class="sgd-form-label" for="modal-wf-verify-notes" style="margin-bottom:4px;">🛡️ Verifikasi Supervisor / Catatan Revisi:</label>
                                    <textarea id="modal-wf-verify-notes" rows="2" class="sgd-form-textarea" placeholder="Catatan verifikasi hasil kerja teknisi, atau alasan revisi jika dikembalikan (Needs Revision)..." style="font-size:12px;"></textarea>

                                    <div style="margin-top:8px; padding:8px 10px; background:var(--sgd-amber-tint); border:1px solid var(--sgd-amber-border); border-radius:8px;">
                                        <label style="display:flex; align-items:flex-start; gap:8px; font-size:12px; color:#7A4607; cursor:pointer; font-weight:600;">
                                            <input type="checkbox" id="modal-wf-keep-dep-open" value="1" style="margin-top:2px;">
                                            <span>
                                                🔩 Dependensi Part / Vendor masih terbuka — verifikasi kerja teknisi <strong>TANPA</strong> menutup tiket ke Selesai
                                            </span>
                                        </label>
                                        <div id="modal-wf-dep-inline-fields" style="display:none; margin-top:8px; grid-template-columns:1fr 1fr; gap:8px;">
                                            <select id="modal-wf-dep-type" class="sgd-form-select" style="font-size:11.5px; padding:5px 8px;">
                                                <option value="part">🔩 Menunggu Spare Part</option>
                                                <option value="vendor">🏢 Menunggu Vendor</option>
                                                <option value="other">⏳ Dependensi Lainnya</option>
                                            </select>
                                            <select id="modal-wf-dep-owner" class="sgd-form-select" style="font-size:11.5px; padding:5px 8px;">
                                                <?php foreach ( $users as $u ): ?>
                                                    <option value="<?php echo (int) $u->ID; ?>">PIC: <?php echo esc_html( $u->display_name ); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <input type="text" id="modal-wf-dep-note" class="sgd-form-input" placeholder="Rincian PO / Part / Vendor yang masih ditunggu..." style="grid-column:1 / -1; font-size:11.5px; padding:6px 8px;">
                                        </div>
                                    </div>

                                    <div class="sgd-wf-actions-row">
                                        <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-green" id="modal-btn-verify-only" title="Tandai pekerjaan teknisi terverifikasi tanpa menutup dependensi part/vendor">
                                            ✓ Verifikasi Kerja Teknisi Saja
                                        </button>
                                        <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-green" id="modal-btn-verify-close" title="Verifikasi checklist & tutup tugas ke Selesai (hanya jika tidak ada dependensi terbuka)">
                                            ✅ Verifikasi & Selesaikan (Done)
                                        </button>
                                        <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-amber-soft" id="modal-btn-request-revision">
                                            ↩️ Minta Revisi (Needs Revision)
                                        </button>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <!-- C. BLOCKER & OPEN PART/VENDOR DEPENDENCY CONTROLS (SEPARATE REASON + OWNER) -->
                            <details id="modal-wf-blocker-details" style="margin-top:10px; padding-top:8px; border-top:1px solid var(--sgd-border);">
                                <summary style="font-size:12px; font-weight:700; color:var(--sgd-amber); cursor:pointer;">
                                    🚧 Kelola Status Blocked (Alasan, PIC/Owner & Dependensi Part/Vendor)
                                </summary>
                                <div style="margin-top:8px; display:flex; flex-direction:column; gap:8px;">
                                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                                        <div>
                                            <label class="sgd-form-label" for="modal-blocker-category" style="font-size:11px;">Kategori Hambatan:</label>
                                            <select name="blocker_category" id="modal-blocker-category" class="sgd-form-select" style="font-size:11.5px; padding:5px 8px;">
                                                <option value="part">🔩 Menunggu Spare Part</option>
                                                <option value="vendor">🏢 Menunggu Vendor</option>
                                                <option value="approval">📝 Menunggu Persetujuan</option>
                                                <option value="access">🔑 Akses Lokasi / Area</option>
                                                <option value="other">⏳ Hambatan Lainnya</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="sgd-form-label" for="modal-blocker-owner" style="font-size:11px;">👤 PIC / Owner Yang Harus Bertindak *:</label>
                                            <select name="blocker_owner_id" id="modal-blocker-owner" class="sgd-form-select" style="font-size:11.5px; padding:5px 8px;">
                                                <?php foreach ( $users as $u ): ?>
                                                    <option value="<?php echo (int) $u->ID; ?>"><?php echo esc_html( $u->display_name ); ?> (<?php echo esc_html( sgd_get_user_job_class( $u->ID ) ); ?>)</option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="sgd-form-label" for="modal-blocker-reason" style="font-size:11px;">Alasan Blokir (Blocker Reason) *:</label>
                                        <textarea name="blocker_reason" id="modal-blocker-reason" rows="2" class="sgd-form-textarea" placeholder="Jelaskan hambatan spesifik (misal: Menunggu PO spare part dari vendor PT X)..." style="font-size:12px;"></textarea>
                                    </div>
                                    <div class="sgd-wf-actions-row">
                                        <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-amber" id="modal-btn-set-blocked">
                                            🚧 Tandai Terblokir (Blocked)
                                        </button>
                                        <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" id="modal-btn-resolve-blocker" style="display:none;">
                                            🔓 Buka Blokir / Tutup Dependensi
                                        </button>
                                        <?php if ( $can_manage_team ): ?>
                                            <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-green" id="modal-btn-resolve-and-close" style="display:none;">
                                                ✅ Tutup Dependensi & Selesaikan (Done)
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </details>
                        </div>

                        <!-- CHECKLIST / SUBTASKS IN MODAL (PROMINENT POSITION RIGHT UNDER WORKFLOW) -->
                        <div class="sgd-task-section sgd-task-checklist-section" id="modal-checklist-section">
                            <div class="sgd-section-title-line">
                                <h4 class="sgd-section-title">☑️ Checklist Verifikasi Manager (Subtasks)</h4>
                                <span class="sgd-comment-count" id="modal-chk-counter">0/0 selesai</span>
                            </div>

                            <div class="sgd-card-chk-progress-wrap" id="modal-chk-progress-wrap" style="margin-bottom:12px;">
                                <div class="sgd-card-chk-progress-bar" id="modal-chk-progress-bar" style="width:0%;"></div>
                            </div>

                            <div class="sgd-modal-checklist-list" id="modal-checklist-items">
                                <p class="sgd-comments-empty" style="padding:10px 0;">Belum ada item checklist verifikasi.</p>
                            </div>

                            <?php if ( $can_manage_team ): ?>
                                <div class="sgd-modal-add-chk-row" style="display:flex; gap:8px; margin-top:10px;">
                                    <input type="text" id="modal-new-chk-input" class="sgd-form-input" placeholder="Ketik checklist verifikasi baru..." style="flex:1; font-size:12px;">
                                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-green" id="modal-btn-add-chk">
                                        + Tambah Item
                                    </button>
                                </div>
                            <?php else: ?>
                                <div style="margin-top:8px; font-size:11.5px; color:var(--sgd-text-muted); background:var(--sgd-surface-alt); border:1px solid var(--sgd-border); border-radius:6px; padding:6px 10px;">
                                    🔒 Hanya <strong>Pimpinan / Koordinator</strong> yang dapat menambah atau mencentang checklist verifikasi. Ganti peran di bar atas untuk mengedit checklist.
                                </div>
                            <?php endif; ?>
                            <input type="hidden" name="checklist" id="modal-task-checklist-hidden" value="[]">
                        </div>

                        <!-- BIG WYSIWYG EDITOR FOR DESCRIPTION -->
                        <div class="sgd-form-group">
                            <label class="sgd-form-label">
                                📝 Deskripsi Lengkap Tugas (Big WYSIWYG Editor):
                            </label>
                            
                            <div class="sgd-wysiwyg-container">
                                <!-- WYSIWYG Formatting Toolbar -->
                                <div class="sgd-wysiwyg-toolbar" id="sgd-wysiwyg-toolbar">
                                    <div class="sgd-toolbar-group">
                                        <button type="button" class="sgd-tool-btn" data-cmd="bold" title="Tebal (Ctrl+B)"><strong>B</strong></button>
                                        <button type="button" class="sgd-tool-btn" data-cmd="italic" title="Miring (Ctrl+I)"><em>I</em></button>
                                        <button type="button" class="sgd-tool-btn" data-cmd="underline" title="Garis Bawah (Ctrl+U)"><u>U</u></button>
                                        <button type="button" class="sgd-tool-btn" data-cmd="strikeThrough" title="Coret"><s>S</s></button>
                                    </div>
                                    <div class="sgd-toolbar-group">
                                        <button type="button" class="sgd-tool-btn" data-cmd="formatBlock" data-val="h2" title="Judul Besar">H2</button>
                                        <button type="button" class="sgd-tool-btn" data-cmd="formatBlock" data-val="h3" title="Sub Judul">H3</button>
                                        <button type="button" class="sgd-tool-btn" data-cmd="formatBlock" data-val="p" title="Paragraf Biasa">¶</button>
                                    </div>
                                    <div class="sgd-toolbar-group">
                                        <button type="button" class="sgd-tool-btn" data-cmd="insertUnorderedList" title="Daftar Bullet">• List</button>
                                        <button type="button" class="sgd-tool-btn" data-cmd="insertOrderedList" title="Daftar Bernomor">1. List</button>
                                        <button type="button" class="sgd-tool-btn" data-cmd="formatBlock" data-val="blockquote" title="Kutipan">❝ Quote</button>
                                        <button type="button" class="sgd-tool-btn" data-cmd="formatBlock" data-val="pre" title="Blok Kode">&lt;/&gt;</button>
                                    </div>
                                    <div class="sgd-toolbar-group">
                                        <button type="button" class="sgd-tool-btn" id="sgd-tool-insert-link" title="Sisipkan Tautan">🔗 Link</button>
                                        <button type="button" class="sgd-tool-btn" data-cmd="hiliteColor" data-val="#ffeb3b" style="background:#ffeb3b; color:#000;" title="Sorot Kuning">🖍️</button>
                                        <button type="button" class="sgd-tool-btn" data-cmd="hiliteColor" data-val="#00e5ff" style="background:#00e5ff; color:#000;" title="Sorot Cyan">🖍️</button>
                                        <button type="button" class="sgd-tool-btn" data-cmd="removeFormat" title="Hapus Pemformatan">🧹 Clear</button>
                                    </div>
                                </div>

                                <!-- Editable Rich-Text Area -->
                                <div class="sgd-wysiwyg-editor" id="modal-task-editor" contenteditable="true" placeholder="Tuliskan spesifikasi tugas, petunjuk pengerjaan, atau catatan detail di sini..."></div>
                                
                                <!-- Hidden textarea that syncs on submit -->
                                <textarea name="description" id="modal-task-desc-hidden" style="display:none;"></textarea>
                            </div>
                        </div>

                        <!-- FILE ATTACHMENTS & UPLOAD SECTION -->
                        <div class="sgd-task-section sgd-task-attachments-section">
                            <div class="sgd-section-title-line">
                                <h4 class="sgd-section-title">📎 Lampiran Dokumen & File</h4>
                                <span class="sgd-attachment-count" id="modal-attachment-count">0 file</span>
                            </div>

                            <!-- List of Uploaded Attachments -->
                            <div class="sgd-attachments-list" id="modal-attachments-list">
                                <p class="sgd-attachments-empty">Belum ada file terlampir.</p>
                            </div>

                            <!-- File Upload Action Form -->
                            <div class="sgd-upload-box">
                                <div class="sgd-upload-input-row">
                                    <input type="file" id="modal-file-input" name="quest_files[]" class="sgd-form-file-input" accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.zip,.rar,.txt" multiple>
                                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" id="modal-btn-upload-file">
                                        ⬆️ Unggah File (Multi)
                                    </button>
                                </div>
                                <small style="color:#8fa0bd; font-size:11px;">Mendukung unggah banyak file sekaligus (Multi-file): Gambar (JPG/PNG), PDF, Word, Excel, ZIP & Dokumen teknis.</small>
                            </div>
                        </div>

                        <!-- CHAT & COMMENTS DISCUSSION SECTION -->
                        <div class="sgd-task-section sgd-task-comments-section">
                            <div class="sgd-section-title-line">
                                <h4 class="sgd-section-title">💬 Diskusi & Obrolan Anggota (Team Chat)</h4>
                                <span class="sgd-comment-count" id="modal-comment-count">0 pesan</span>
                            </div>

                            <!-- Comments Stream -->
                            <div class="sgd-comments-stream" id="modal-comments-stream">
                                <p class="sgd-comments-empty">Belum ada obrolan. Jadilah yang pertama memberikan masukan!</p>
                            </div>

                            <!-- Add Comment Box -->
                            <div class="sgd-add-comment-box">
                                <textarea id="modal-new-comment-input" class="sgd-form-textarea" rows="2" placeholder="Tulis pesan atau komentar untuk anggota tugas ini..."></textarea>
                                <div style="display:flex; justify-content:flex-end; margin-top:8px;">
                                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-gold" id="modal-btn-send-comment">
                                        💬 Kirim Komentar
                                    </button>
                                </div>
                            </div>
                        </div>

                    </div><!-- .sgd-task-modal-main -->


                    <!-- RIGHT SIDEBAR: Status, Deadline, Assigned Members, Save Button -->
                    <div class="sgd-task-modal-sidebar">
                        
                        <!-- Primary Save Button -->
                        <div class="sgd-sidebar-widget" style="background:rgba(255, 215, 0, 0.08); border-color:#ffd700;">
                            <button type="submit" class="sgd-btn sgd-btn-gold sgd-btn-block" id="modal-btn-save-task">
                                💾 Simpan Perubahan Tugas
                            </button>
                        </div>

                        <!-- Scheduled Work Date & Deadline Pickers (PROMINENT TOP POSITION) -->
                        <div class="sgd-sidebar-widget" id="modal-dates-widget">
                            <div style="margin-bottom:10px;">
                                <label class="sgd-form-label" for="modal-task-scheduled-date">📅 Tanggal Dikerjakan (Jadwal Kerja):</label>
                                <input type="date" name="scheduled_date" id="modal-task-scheduled-date" class="sgd-form-input">
                                <div class="sgd-deadline-presets">
                                    <button type="button" class="sgd-preset-pill" onclick="sgdSetScheduledDatePreset(0);">Hari Ini</button>
                                    <button type="button" class="sgd-preset-pill" onclick="sgdSetScheduledDatePreset(1);">Besok</button>
                                    <button type="button" class="sgd-preset-pill" onclick="sgdSetScheduledDatePreset(3);">+3 Hari</button>
                                    <button type="button" class="sgd-preset-pill" onclick="document.getElementById('modal-task-scheduled-date').value='';">Hapus</button>
                                </div>
                            </div>
                            <div style="padding-top:10px; border-top:1px solid var(--sgd-border);">
                                <label class="sgd-form-label" for="modal-task-deadline">⏰ Tenggat Waktu (Deadline):</label>
                                <input type="datetime-local" name="deadline" id="modal-task-deadline" class="sgd-form-input">
                                <div class="sgd-deadline-presets">
                                    <button type="button" class="sgd-preset-pill" onclick="sgdSetDeadlinePreset(1);">Besok</button>
                                    <button type="button" class="sgd-preset-pill" onclick="sgdSetDeadlinePreset(3);">+3 Hari</button>
                                    <button type="button" class="sgd-preset-pill" onclick="sgdSetDeadlinePreset(7);">+1 Minggu</button>
                                    <button type="button" class="sgd-preset-pill" onclick="document.getElementById('modal-task-deadline').value='';">Hapus</button>
                                </div>
                            </div>
                        </div>

                        <!-- COVER IMAGE WIDGET -->
                        <div class="sgd-sidebar-widget" id="modal-cover-widget">
                            <label class="sgd-form-label" style="font-size:12px; color:#ffd700; margin-bottom:6px; display:flex; justify-content:space-between; align-items:center;">
                                <span>🖼️ Foto Sampul (Cover):</span>
                            </label>
                            <div id="modal-cover-preview-box" style="margin-bottom:8px; border-radius:6px; overflow:hidden; max-height:110px; background:#000; display:none; border:1px solid rgba(255,255,255,0.15);">
                                <img id="modal-cover-preview-img" src="" style="width:100%; height:95px; object-fit:cover; display:block;">
                            </div>
                            <div style="display:flex; gap:6px;">
                                <label class="sgd-btn sgd-btn-sm sgd-btn-blue" id="modal-lbl-upload-cover" style="flex:1; justify-content:center; cursor:pointer; margin:0;" title="Pilih foto dari komputer untuk dijadikan sampul kartu">
                                    📷 Upload Cover
                                    <input type="file" id="modal-cover-file-input" accept="image/*" style="display:none;">
                                </label>
                                <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-secondary" id="modal-btn-remove-cover" style="display:none;" title="Hapus foto sampul">
                                    🗑️ Hapus
                                </button>
                            </div>
                        </div>

                        <!-- Column / Status Selector -->
                        <div class="sgd-sidebar-widget">
                            <label class="sgd-form-label" for="modal-task-column">Status / Kolom Tugas:</label>
                            <select name="column_name" id="modal-task-column" class="sgd-form-select">
                                <option value="To do list">📝 To do list</option>
                                <option value="Dikerjakan">🔧 Dikerjakan</option>
                                <option value="Submitted">📤 Submitted (Menunggu Verifikasi)</option>
                                <option value="Blocked">🚧 Blocked (Terblokir)</option>
                                <?php if ( $can_manage_team ): ?>
                                    <option value="Selesai">✅ Selesai (Done)</option>
                                <?php else: ?>
                                    <option value="Selesai" disabled>🔒 Selesai (Butuh Verifikasi Supervisor)</option>
                                <?php endif; ?>
                                <option value="Batal">🚫 Batal</option>
                            </select>

                            <?php if ( $can_manage_team ): ?>
                                <div id="modal-manager-approval-box" style="margin-top:10px;">
                                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-green" id="modal-btn-approve-done" style="width:100%; justify-content:center; font-weight:bold; font-size:11px;" title="Verifikasi checklist dan selesaikan tugas (jika tidak ada dependensi terbuka)">
                                        ✅ Verifikasi & Selesaikan
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Assigned Members Checklist (PROMINENT TOP POSITION) -->
                        <div class="sgd-sidebar-widget" id="modal-task-members-widget" style="background:rgba(0, 229, 255, 0.06); border:1.5px solid #00e5ff; box-shadow:0 0 10px rgba(0,229,255,0.15);">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                                <label class="sgd-form-label" style="margin:0; color:#00e5ff; font-weight:bold; font-size:12px;">
                                    👥 Tugaskan Anggota Tugas:
                                </label>
                                <span style="font-size:10px; color:#8fa0bd; font-family:var(--font-pixel);" id="modal-assigned-count-label">0 Dipilih</span>
                            </div>
                            <div class="sgd-task-members-selector" id="modal-task-members-list">
                                <?php 
                                $team_members_pool = $current_team ? $current_team->members : [];
                                if ( empty( $team_members_pool ) ) {
                                    foreach ( $users as $u ) {
                                        $team_members_pool[] = [
                                            'id'           => $u->ID,
                                            'display_name' => $u->display_name,
                                            'avatar'       => function_exists('sgd_get_user_avatar') ? sgd_get_user_avatar( $u->ID ) : '👤',
                                            'job_class'    => function_exists('sgd_get_user_job_class') ? sgd_get_user_job_class( $u->ID ) : 'Staff',
                                        ];
                                    }
                                }
                                foreach ( $team_members_pool as $tmb ):
                                ?>
                                    <label class="sgd-task-member-option">
                                        <input type="checkbox" name="assigned_members[]" value="<?php echo esc_attr( $tmb['id'] ); ?>" class="modal-assigned-member-check" data-user-id="<?php echo esc_attr( $tmb['id'] ); ?>" data-user-name="<?php echo esc_attr( $tmb['display_name'] ); ?>" data-user-avatar="<?php echo esc_attr( $tmb['avatar'] ); ?>">
                                        <span class="sgd-tmb-avatar sgd-pixel-portrait-wrap"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $tmb['avatar'], 22 ) : $tmb['avatar']; ?></span>
                                        <span class="sgd-tmb-name" style="flex:1;"><?php echo esc_html( $tmb['display_name'] ); ?></span>
                                        <span style="font-size:9px; color:#8fa0bd;"><?php echo esc_html( $tmb['job_class'] ?? 'Staff' ); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- QUEST LEVEL RANK & SCALING WIDGET (S/A/B/C/D/E/F) -->
                        <?php if ( current_user_can( 'administrator' ) && function_exists( 'sgd_render_pixel_icon_picker' ) ): ?>
                        <div class="sgd-sidebar-widget" id="modal-quest-icon-widget">
                            <label class="sgd-form-label" style="font-size:12px; color:#ffd700; margin-bottom:6px;">
                                🎨 Ikon Quest 16-Bit (Admin):
                            </label>
                            <?php echo sgd_render_pixel_icon_picker( 'task_icon', '', 'modal-task-icon-picker', true ); ?>
                            <div style="font-size:10px; color:#8fa0bd; margin-top:6px;">
                                Ikon 16-bit bergaya <em>Chrono Trigger</em> tampil di kartu Kanban & siap dipakai sebagai Avatar.
                            </div>
                        </div>
                        <?php endif; ?>

                        <div class="sgd-sidebar-widget" id="modal-quest-level-widget">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                                <label class="sgd-form-label" for="modal-task-quest-level" style="margin:0; font-size:12px; color:#ffd700;">
                                    ⚔️ Rank Quest (S / A / B / C / D / E / F):
                                </label>
                                <span class="sgd-modal-rank-badge" id="modal-quest-lvl-badge" style="font-family:var(--font-pixel); font-size:9px; background:#ffd700; color:#0b1933; padding:2px 8px; border-radius:4px; font-weight:bold;">Rank F</span>
                            </div>

                            <!-- Hidden input storing selected rank -->
                            <input type="hidden" name="quest_level" id="modal-task-quest-level" value="F">

                            <!-- S / A / B / C / D / E / F Preset Buttons Grid -->
                            <div class="sgd-rank-presets-grid" style="display:grid; grid-template-columns:repeat(7, 1fr); gap:4px; margin-bottom:10px;">
                                <?php foreach ( sgd_get_quest_ranks() as $rk => $rdata ): ?>
                                    <button type="button" 
                                            class="sgd-rank-preset-btn sgd-rank-btn-<?php echo esc_attr( strtolower( $rk ) ); ?>" 
                                            data-rank="<?php echo esc_attr( $rk ); ?>"
                                            onclick="sgdSetQuestLevel('<?php echo esc_js( $rk ); ?>');"
                                            title="<?php echo esc_attr( $rdata['name'] . ': ' . $rdata['definition'] . ' (' . $rdata['scope'] . ') • Syarat Hero: Lv.' . $rdata['level_gate'] . '+' ); ?>"
                                            style="border:1px solid <?php echo esc_attr( $rdata['badge_border'] ); ?>; padding:6px 0; border-radius:4px; font-weight:bold; font-size:11px; cursor:pointer; background:rgba(0,0,0,0.5); color:<?php echo esc_attr( $rdata['color'] ); ?>;">
                                        <div style="font-size:12px; pointer-events:none;"><?php echo $rdata['icon']; ?></div>
                                        <div style="pointer-events:none;"><?php echo esc_html( $rk ); ?></div>
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <!-- Live Rank Details Box (Definition, Scope, Level Gate) -->
                            <div class="sgd-rank-info-detail-box" id="modal-rank-info-box" style="background:rgba(20, 25, 38, 0.9); border:1px solid rgba(255,215,0,0.3); border-radius:6px; padding:8px 10px; margin-bottom:8px; font-size:11px;">
                                <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
                                    <strong id="modal-rank-info-name" style="color:#ffd700; font-size:12px;">Rank F (Routine)</strong>
                                    <span id="modal-rank-info-gate" style="color:#00e5ff; font-weight:bold;">Gate: Hero Lv. 1+</span>
                                </div>
                                <div id="modal-rank-info-scope" style="color:#94a3b8; font-size:10px; margin-bottom:2px;">
                                    Scope: Routine
                                </div>
                                <div id="modal-rank-info-def" style="color:#cbd5e1; font-size:11px; font-style:italic;">
                                    "Consistency, routine execution"
                                </div>
                            </div>

                            <!-- Scaling Mechanism Box -->
                            <div class="sgd-scaling-preview-box" id="modal-scaling-preview-box" style="background:rgba(0,0,0,0.4); border:1px solid rgba(255,215,0,0.25); border-radius:6px; padding:8px 10px; font-size:11px; line-height:1.4;">
                                <div style="font-weight:bold; color:#ffd700; margin-bottom:3px; display:flex; align-items:center; justify-content:space-between;">
                                    <span>⚖️ Status Skala Hadiah:</span>
                                    <span id="modal-preview-portion-tag" style="background:#2ecc71; color:#000; font-size:9px; padding:1px 6px; border-radius:3px; font-family:var(--font-pixel);">100% Porsi</span>
                                </div>
                                <div id="modal-scaling-user-text" style="color:#c8d1e0; font-size:10px;">
                                    Karyawan yang menyelesaikan quest sesuai rank gate mendapatkan 100% hadiah penuh.
                                </div>
                            </div>
                        </div>

                        <!-- REWARD CHOICE WIDGET (XP, GOLD, OR BOTH) -->
                        <div class="sgd-sidebar-widget" id="modal-quest-rewards-widget">
                            <label class="sgd-form-label" for="modal-task-reward-type" style="font-size:12px; color:#00e5ff;">🎁 Pilihan Hadiah Tugas:</label>
                            <select name="reward_type" id="modal-task-reward-type" class="sgd-form-select" style="margin-bottom:10px;">
                                <option value="both">👑 Keduanya (XP & Gold/Diamonds)</option>
                                <option value="xp">⭐ Hanya XP</option>
                                <option value="gold">💎 Hanya Gold / Diamonds</option>
                                <option value="none">⚪ Tanpa Hadiah</option>
                            </select>

                            <div class="sgd-reward-fields-grid" style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                                <div id="modal-reward-xp-group">
                                    <label class="sgd-form-label" for="modal-task-reward-xp" style="font-size:10px; color:#00e5ff;">⭐ Jumlah XP:</label>
                                    <input type="number" name="reward_xp" id="modal-task-reward-xp" min="0" step="10" value="200" class="sgd-form-input" style="font-size:12px;">
                                </div>
                                <div id="modal-reward-gold-group">
                                    <label class="sgd-form-label" for="modal-task-reward-gold" style="font-size:10px; color:#ffd700;">💎 Jumlah Gold:</label>
                                    <input type="number" name="reward_gold" id="modal-task-reward-gold" min="0" step="5" value="50" class="sgd-form-input" style="font-size:12px;">
                                </div>
                            </div>
                        </div>

                        <!-- LABELS & TAGS WIDGET (ADMIN NEED) -->
                        <div class="sgd-sidebar-widget" id="modal-labels-widget">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                                <label class="sgd-form-label" style="margin:0;">🏷️ Label / Tag Tugas:</label>
                                <button type="button" class="sgd-btn-add-label-toggle" id="modal-btn-toggle-add-label" title="Tambah Label">+ Tambah</button>
                            </div>

                            <!-- Active Attached Labels Container -->
                            <div class="sgd-modal-labels-container" id="modal-labels-container">
                                <span class="sgd-no-labels-text" style="font-size:11px; color:#718093;">Belum ada label.</span>
                            </div>
                            <input type="hidden" name="labels" id="modal-task-labels-hidden" value="[]">

                            <!-- Add Label Interactive Popover -->
                            <div class="sgd-add-label-popover" id="modal-add-label-panel" style="display:none; background:#070b14; border:1px solid #ffd700; border-radius:6px; padding:10px; margin-top:10px;">
                                <div style="font-size:11px; color:#ffd700; margin-bottom:6px; font-weight:bold;">Nama & Warna Label:</div>
                                
                                <input type="text" id="modal-new-tag-name" class="sgd-form-input" placeholder="Ketik nama label..." style="margin-bottom:8px; font-size:12px; padding:6px 8px;">

                                <div style="font-size:10px; color:#8fa0bd; margin-bottom:4px;">Pilih Warna Label (8 Pilihan):</div>
                                <div class="sgd-color-options-swatches" id="modal-tag-color-swatches">
                                    <button type="button" class="sgd-color-swatch active" data-color="#ff4444" style="background:#ff4444;" title="Merah"></button>
                                    <button type="button" class="sgd-color-swatch" data-color="#ff9f43" style="background:#ff9f43;" title="Oranye"></button>
                                    <button type="button" class="sgd-color-swatch" data-color="#ffd700" style="background:#ffd700;" title="Kuning"></button>
                                    <button type="button" class="sgd-color-swatch" data-color="#2ecc71" style="background:#2ecc71;" title="Hijau"></button>
                                    <button type="button" class="sgd-color-swatch" data-color="#00e5ff" style="background:#00e5ff;" title="Cyan"></button>
                                    <button type="button" class="sgd-color-swatch" data-color="#3b82f6" style="background:#3b82f6;" title="Biru"></button>
                                    <button type="button" class="sgd-color-swatch" data-color="#a55eea" style="background:#a55eea;" title="Ungu"></button>
                                    <button type="button" class="sgd-color-swatch" data-color="#fd79a8" style="background:#fd79a8;" title="Pink"></button>
                                </div>

                                <div style="font-size:10px; color:#8fa0bd; margin:8px 0 4px 0;">Preset Cepat:</div>
                                <div class="sgd-tag-presets-row">
                                    <button type="button" class="sgd-tag-preset-btn" data-name="Urgent" data-color="#ff4444">🔴 Urgent</button>
                                    <button type="button" class="sgd-tag-preset-btn" data-name="Bug" data-color="#ff5252">🐛 Bug</button>
                                    <button type="button" class="sgd-tag-preset-btn" data-name="Fitur Baru" data-color="#2ecc71">✨ Fitur</button>
                                    <button type="button" class="sgd-tag-preset-btn" data-name="UI/UX" data-color="#a55eea">🎨 UI/UX</button>
                                    <button type="button" class="sgd-tag-preset-btn" data-name="Review" data-color="#ffd700">📋 Review</button>
                                </div>

                                <div style="display:flex; justify-content:flex-end; gap:6px; margin-top:10px;">
                                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" id="modal-btn-cancel-add-label" style="font-size:10px; padding:4px 8px;">Batal</button>
                                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-green" id="modal-btn-confirm-add-label" style="font-size:10px; padding:4px 10px;">+ Tambah ke Tugas</button>
                                </div>
                            </div>
                        </div>

                        <!-- SECRET TASK TOGGLE IN SIDEBAR WIDGET -->
                        <div class="sgd-sidebar-widget" id="modal-secret-task-widget" style="background:rgba(165,94,234,0.12); border:1.5px solid #a55eea;">
                            <label class="sgd-form-label" style="font-size:12px; color:#d1b8ff; margin-bottom:6px; display:flex; align-items:center; gap:6px;">
                                <span>🔒 Pengaturan Kerahasiaan Tugas:</span>
                            </label>
                            <label class="sgd-secret-modal-toggle" style="cursor:pointer;" title="Kunci tugas ini agar hanya anggota tugas yang dapat melihatnya">
                                <input type="checkbox" name="is_secret" id="modal-task-is-secret" value="1">
                                <span class="sgd-secret-modal-slider"></span>
                                <span class="sgd-secret-modal-text">
                                    <strong style="color:#ffffff; font-size:11px;">Aktifkan Tugas Rahasia</strong>
                                    <small style="color:#d1b8ff; font-size:10px;">Sembunyikan kartu dari siapapun selain anggota tugas & pembuat.</small>
                                </span>
                            </label>
                        </div>

                    </div><!-- .sgd-task-modal-sidebar -->

                </div><!-- .sgd-task-modal-grid -->
            </div><!-- .sgd-modal-body -->
        </form>

    </div>
</div>


<?php if ( ! empty( $can_manage_team ) && ! empty( $current_team ) ):
    $q_tpl_xlsx = add_query_arg( [ 'sgd_download_quest_template' => 'xlsx' ], home_url( '/' ) );
    $q_tpl_csv  = add_query_arg( [ 'sgd_download_quest_template' => 'csv' ], home_url( '/' ) );
?>
<!-- BATCH IMPORT QUESTS FROM EXCEL MODAL (SGD THEME) -->
<div class="sgd-modal-backdrop sgd-add-task-sgd-theme" id="sgd-modal-batch-import-quests" onclick="if(event.target===this) this.classList.remove('open');">
    <div class="sgd-modal-box" style="max-width:640px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title">📊 Batch Import Quests dari Excel — <?php echo esc_html( $current_team->name ); ?></h3>
            <button type="button" class="sgd-modal-close" onclick="document.getElementById('sgd-modal-batch-import-quests').classList.remove('open');">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="sgd_action" value="sgd_batch_import_quests">
            <input type="hidden" name="team_id" value="<?php echo (int) $current_team->id; ?>">
            <input type="hidden" name="default_column" value="To do list">
            <input type="hidden" name="redirect_to" value="quests">
            <div class="sgd-modal-body">
                <div class="sgd-excel-template-bar">
                    <div>
                        <strong>📥 Template Standar Early Quests</strong>
                        <small>Unduh file Excel (.xlsx) berisi 8 contoh quest awal proyek + panduan kolom, edit seperlunya, lalu unggah kembali.</small>
                    </div>
                    <div class="sgd-excel-template-links">
                        <a href="<?php echo esc_url( $q_tpl_xlsx ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-green">📥 Excel (.xlsx)</a>
                        <a href="<?php echo esc_url( $q_tpl_csv ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">📄 CSV</a>
                    </div>
                </div>

                <div class="sgd-form-group" style="margin-top:12px;">
                    <label class="sgd-form-label">📂 Pilih File Excel (.xlsx) atau CSV (.csv) *</label>
                    <input type="file" name="quest_excel_file" accept=".xlsx,.csv" class="sgd-form-input sgd-excel-file-input" required>
                </div>

                <div class="sgd-form-group">
                    <label class="sgd-form-label">📅 Tanggal Mulai Proyek / Base Date (untuk offset +0, +2, +5)</label>
                    <input type="date" name="import_base_date" class="sgd-form-input" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
                </div>

                <div class="sgd-form-group">
                    <label class="sgd-form-label">👥 Default Anggota Tim (jika kolom <code>assigned_members</code> kosong)</label>
                    <div class="sgd-kanban-member-picker">
                        <?php foreach ( (array) $team_members_pool as $idx_bm => $tmb ):
                            $is_bm_def = ( $idx_bm === 0 );
                        ?>
                            <label class="sgd-kanban-member-chip <?php echo $is_bm_def ? 'is-checked' : ''; ?>">
                                <input type="checkbox" name="default_assigned_user_ids[]" value="<?php echo (int) $tmb['id']; ?>" <?php checked( $is_bm_def ); ?>>
                                <span class="sgd-pixel-portrait-wrap"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $tmb['avatar'] ?? '⚔️', 18 ) : ( $tmb['avatar'] ?? '⚔️' ); ?></span>
                                <span><?php echo esc_html( $tmb['display_name'] ); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="sgd-excel-format-mini">
                    <strong>📋 Kolom Excel:</strong>
                    <code>title*</code> · <code>quest_level</code> (S–F) · <code>description</code> · <code>column_name</code> · <code>scheduled_date</code> (+0 / YYYY-MM-DD) · <code>deadline</code> (+3 / YYYY-MM-DD HH:MM) · <code>assigned_members</code> · <code>reward_xp</code> · <code>reward_gold</code> · <code>tag</code> · <code>checklist</code> (pisah <code>|</code>)
                </div>

                <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:14px;">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" onclick="document.getElementById('sgd-modal-batch-import-quests').classList.remove('open');">Batal</button>
                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">🚀 Import Batch Quests</button>
                </div>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Hidden helper forms for clone and delete -->
<form id="sgd-hidden-clone-form" method="post" style="display:none;">
    <input type="hidden" name="sgd_action" value="sgd_clone_quest_task">
    <input type="hidden" name="task_id" id="sgd-hidden-clone-task-id" value="">
</form>

<form id="sgd-hidden-del-form" method="post" style="display:none;">
    <input type="hidden" name="sgd_action" value="sgd_delete_quest_task">
    <input type="hidden" name="task_id" id="sgd-hidden-del-task-id" value="">
</form>

<form id="sgd-hidden-move-form" method="post" style="display:none;">
    <input type="hidden" name="sgd_action" value="sgd_move_quest_task">
    <input type="hidden" name="task_id" id="sgd-hidden-move-task-id" value="">
    <input type="hidden" name="target_column" id="sgd-hidden-move-target-column" value="">
</form>

<script>
window.SGD_QUESTS_CONFIG = {
    ajaxUrl: "<?php echo esc_url( home_url( '/' ) ); ?>",
    currentUserId: <?php echo (int) $current_user_id; ?>,
    currentUserLevel: <?php echo (int) ( ( $current_user_id && function_exists('sgd_get_user_xp_data') ) ? sgd_get_user_xp_data($current_user_id)['level'] : 1 ); ?>,
    currentTeamId: <?php echo (int) $team_id; ?>,
    openTaskId: <?php echo (int) $open_task_id; ?>,
    highlightTaskId: <?php echo (int) ( $_GET['highlight_task'] ?? 0 ); ?>,
    initialFilter: "<?php echo esc_js( sanitize_text_field( $_GET['filter'] ?? '' ) ); ?>",
    initialRank: "<?php echo esc_js( sanitize_text_field( $_GET['filter_rank'] ?? '' ) ); ?>",
    canManageTeam: <?php echo $can_manage_team ? 'true' : 'false'; ?>
};
</script>
