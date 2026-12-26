<?php
if ( ! defined( 'ABSPATH' ) ) exit;

$current_user    = wp_get_current_user();
$current_user_id = (int) $current_user->ID;
$role_tier       = function_exists( 'sgd_get_user_role_tier' ) ? sgd_get_user_role_tier( $current_user_id ) : 'teknisi';
$op_lens         = function_exists( 'sgd_get_user_operational_lens' ) ? sgd_get_user_operational_lens( $current_user_id ) : 'technician';
$can_manage_proj = function_exists( 'sgd_user_can_manage_projects' ) ? sgd_user_can_manage_projects( $current_user_id ) : current_user_can( 'administrator' );
$can_create_task = function_exists( 'sgd_user_can_create_task' ) ? sgd_user_can_create_task( $current_user_id ) : $can_manage_proj;
$is_teknisi_view = ( $role_tier === 'teknisi' );

$projects        = function_exists( 'sgd_get_projects' ) ? sgd_get_projects( true ) : [];
$boss_options    = function_exists( 'sgd_get_project_boss_options' ) ? sgd_get_project_boss_options() : [];
$quest_ranks     = function_exists( 'sgd_get_quest_ranks' ) ? sgd_get_quest_ranks() : [];
$hp_map          = function_exists( 'sgd_get_task_boss_hp_map' ) ? sgd_get_task_boss_hp_map() : [ 'F' => 100, 'E' => 200, 'D' => 350, 'C' => 550, 'B' => 800, 'A' => 1200, 'S' => 2000 ];
$all_users       = get_users( [ 'orderby' => 'display_name', 'order' => 'ASC' ] );
$manager_users   = function_exists( 'sgd_get_users_by_role_tier' ) ? sgd_get_users_by_role_tier( 'manager' ) : [];
$director_users  = function_exists( 'sgd_get_users_by_role_tier' ) ? sgd_get_users_by_role_tier( 'direktur' ) : [];

// Resolve selected project
$requested_pid   = (int) ( $_GET['project_id'] ?? 0 );
$selected_proj   = null;
foreach ( $projects as $p ) {
    if ( (int) $p->id === $requested_pid ) {
        $selected_proj = $p;
        break;
    }
}
if ( ! $selected_proj && ! empty( $projects ) ) {
    // For teknisi, prioritize first project where they have an active task
    if ( $is_teknisi_view ) {
        foreach ( $projects as $p ) {
            foreach ( (array) ( $p->tasks ?? [] ) as $tk ) {
                if ( ! in_array( $tk->column_name, [ 'Selesai', 'Submitted', 'Batal' ], true ) && in_array( $current_user_id, (array) ( $tk->assigned_ids ?? [] ), true ) ) {
                    $selected_proj = $p;
                    break 2;
                }
            }
        }
    }
    if ( ! $selected_proj ) {
        $selected_proj = $projects[0];
    }
}

// Compute summary KPIs
$total_projects    = count( $projects );
$completed_projs   = 0;
$total_boss_hp_rem = 0;
$total_boss_hp_max = 0;
$my_active_raids   = 0;

foreach ( $projects as $p ) {
    if ( ! empty( $p->boss_defeated ) ) {
        $completed_projs++;
    }
    $total_boss_hp_rem += (int) $p->current_hp;
    $total_boss_hp_max += (int) $p->max_hp;
    $p->has_my_active_task = false;
    foreach ( (array) ( $p->tasks ?? [] ) as $tk ) {
        if ( ! in_array( $tk->column_name, [ 'Selesai', 'Submitted', 'Batal' ], true ) && in_array( $current_user_id, (array) ( $tk->assigned_ids ?? [] ), true ) ) {
            $p->has_my_active_task = true;
            $my_active_raids++;
        }
    }
}

// Prepare rich JSON payload for interactive geographic map markers + instant Detail & Edit Modal
$sprite_bank_json = [
    'buildings' => [],
    'bosses'    => [],
];
for ( $st_i = 0; $st_i <= 4; $st_i++ ) {
    $sprite_bank_json['buildings'][ (string) $st_i ] = function_exists( 'sgd_render_rts_building_svg' )
        ? sgd_render_rts_building_svg( $st_i, 64 )
        : '';
}
foreach ( array_keys( $boss_options ) as $bk ) {
    $sprite_bank_json['bosses'][ $bk ] = function_exists( 'sgd_render_project_boss_svg' )
        ? sgd_render_project_boss_svg( $bk, 64 )
        : '';
}

$map_projects_json = [];
foreach ( $projects as $p ) {
    $p_can_manage = function_exists( 'sgd_user_can_manage_project_team' )
        ? sgd_user_can_manage_project_team( $p, $current_user_id )
        : $can_manage_proj;

    $p_tasks_payload = [];
    foreach ( (array) ( $p->tasks ?? [] ) as $tk ) {
        $is_asgn = in_array( $current_user_id, (array) ( $tk->assigned_ids ?? [] ), true );
        if ( $is_teknisi_view && ! $is_asgn ) {
            continue;
        }
        $tk_rank = function_exists( 'sgd_normalize_quest_rank' ) ? sgd_normalize_quest_rank( $tk->quest_level ?? 'F' ) : 'F';
        $tk_hp   = (int) ( $tk->boss_hp ?? sgd_get_task_boss_hp( $tk_rank ) );
        $is_done = ( $tk->column_name === 'Selesai' );
        $is_sub  = ( $tk->column_name === 'Submitted' );
        $is_hit  = ( $is_done || $is_sub );
        $m_names = [];
        foreach ( (array) ( $tk->members_detail ?? [] ) as $md ) {
            $m_names[] = $md['display_name'];
        }
        $p_tasks_payload[] = [
            'id'                  => (int) $tk->id,
            'title'               => (string) $tk->title,
            'rank'                => (string) $tk_rank,
            'boss_hp'             => $tk_hp,
            'column'              => (string) $tk->column_name,
            'is_done'             => $is_done,
            'is_sub'              => $is_sub,
            'is_hit'              => $is_hit,
            'can_attack'          => ! $is_hit && ( $is_asgn || $p_can_manage ),
            'can_approve'         => $is_sub && $p_can_manage,
            'can_delete'          => $p_can_manage,
            'members'             => $m_names,
            'reward_xp'           => (int) ( $tk->reward_xp ?: 200 ),
            'proof_attachments'   => array_values( (array) ( $tk->proof_attachments ?? [] ) ),
            'submission_notes'    => (string) ( $tk->submission_notes ?? '' ),
            'submitted_by_name'   => (string) ( $tk->submitted_by_name ?? '' ),
            'submitted_at'        => (string) ( $tk->submitted_at ?? '' ),
            'verification_status' => (string) ( $tk->verification_status ?? '' ),
            'verification_notes'  => (string) ( $tk->verification_notes ?? '' ),
        ];
    }

    $p_team_names = [];
    $p_team_members_json = [];
    $p_member_id_list = (array) ( $p->team_member_ids ?? [] );
    foreach ( (array) ( $p->team_members ?? [] ) as $tm_p ) {
        $p_team_names[] = $tm_p['display_name'] . ( ! empty( $tm_p['is_manager'] ) ? ' (Manager)' : '' );
        $p_team_members_json[] = [
            'id'           => (int) $tm_p['id'],
            'display_name' => (string) $tm_p['display_name'],
            'role_tier'    => (string) ( $tm_p['role_tier'] ?? 'teknisi' ),
            'is_manager'   => ! empty( $tm_p['is_manager'] ),
        ];
    }
    $p_addable_json = [];
    foreach ( $all_users as $au_m ) {
        if ( ! in_array( (int) $au_m->ID, $p_member_id_list, true ) ) {
            $p_addable_json[] = [
                'id'           => (int) $au_m->ID,
                'display_name' => (string) $au_m->display_name,
                'role_tier'    => function_exists( 'sgd_get_user_role_tier' ) ? ucfirst( sgd_get_user_role_tier( $au_m->ID ) ) : 'Teknisi',
            ];
        }
    }

    $map_projects_json[] = [
        'id'              => (int) $p->id,
        'team_id'         => (int) $p->team_id,
        'manager_id'      => (int) ( $p->manager_id ?? 0 ),
        'manager_name'    => (string) ( $p->manager_name ?? 'Belum Ditugaskan' ),
        'is_my_managed'   => ( (int) ( $p->manager_id ?? 0 ) === $current_user_id ),
        'can_manage_this' => $p_can_manage,
        'team_names'      => $p_team_names,
        'team_members'    => $p_team_members_json,
        'addable_users'   => $p_addable_json,
        'name'            => (string) $p->name,
        'address'         => (string) $p->address,
        'description'     => (string) ( $p->description ?? '' ),
        'region'          => (string) $p->region_label,
        'creator_name'    => (string) ( $p->creator_name ?? 'Pimpinan' ),
        'lat'             => (float) $p->lat,
        'lng'             => (float) $p->lng,
        'current_hp'      => (int) $p->current_hp,
        'max_hp'          => (int) $p->max_hp,
        'dealt_hp'        => (int) $p->dealt_hp,
        'hp_percent'      => (int) $p->hp_percent,
        'progress'        => (int) $p->progress_percent,
        'stage'           => (int) $p->building_stage,
        'stage_short'     => (string) ( $p->building_meta['short'] ?? 'Perancah' ),
        'stage_label'     => (string) ( $p->building_meta['label'] ?? 'Tahap 1' ),
        'stage_badge'     => (string) ( $p->building_meta['badge'] ?? '🚧 Pondasi' ),
        'boss_style'      => (string) $p->boss_style,
        'boss_name'       => (string) ( $p->boss_meta['name'] ?? 'Boss' ),
        'boss_title'      => (string) ( $p->boss_meta['title'] ?? '' ),
        'boss_accent'     => (string) ( $p->boss_meta['accent'] ?? '#f59e0b' ),
        'boss_defeated'   => ! empty( $p->boss_defeated ),
        'has_my_task'     => ! empty( $p->has_my_active_task ),
        'total_tasks'     => (int) $p->total_tasks,
        'done_tasks'      => (int) ( $p->done_tasks + $p->submitted_tasks ),
        'active_tasks'    => (int) $p->active_tasks,
        'url'             => add_query_arg( [ 'sgd_page' => 'project-manager', 'project_id' => $p->id ], home_url( '/' ) ) . '#sgd-pm-detail-section',
        'kanban_url'      => add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $p->team_id ], home_url( '/' ) ),
        'is_teknisi_view' => $is_teknisi_view,
        'tasks'           => $p_tasks_payload,
    ];
}

// Helper for projecting lat/lng onto 1200x560 Indonesian map SVG (lng 94.5..141.5, lat 6.5..-11.5)
$proj_svg_pt = function( $lat, $lng ) {
    $x = ( ( $lng - 94.5 ) / 47.0 ) * 1200.0;
    $y = ( ( 6.5 - $lat ) / 18.0 ) * 560.0;
    return [ round( $x, 1 ), round( $y, 1 ) ];
};
$poly_pts = function( array $latlngs ) use ( $proj_svg_pt ) {
    $parts = [];
    foreach ( $latlngs as $ll ) {
        $p = $proj_svg_pt( $ll[0], $ll[1] );
        $parts[] = $p[0] . ',' . $p[1];
    }
    return implode( ' ', $parts );
};

// Simplified real-geography coastlines of the Indonesian Archipelago (lat, lng)
$islands = [
    'Sumatra'    => [ [5.6,95.3],[3.6,98.7],[1.6,101.4],[-0.5,103.5],[-2.0,104.8],[-3.8,105.9],[-5.9,105.7],[-5.4,104.4],[-3.8,102.2],[-1.0,100.3],[1.5,98.8],[3.8,96.5],[5.5,95.2] ],
    'Java'       => [ [-6.1,105.9],[-6.0,106.8],[-6.2,107.8],[-6.7,108.6],[-6.8,110.4],[-6.7,111.5],[-7.0,112.7],[-7.7,114.4],[-8.6,114.4],[-8.3,112.5],[-8.0,110.3],[-7.7,108.5],[-7.0,106.5],[-6.6,105.6] ],
    'Madura'     => [ [-6.9,112.7],[-6.9,113.9],[-7.2,113.8],[-7.2,112.8] ],
    'Bali'       => [ [-8.1,114.4],[-8.2,115.6],[-8.8,115.2],[-8.6,114.6] ],
    'Lombok'     => [ [-8.3,116.0],[-8.3,116.7],[-8.9,116.5],[-8.8,115.9] ],
    'Sumbawa'    => [ [-8.4,116.8],[-8.3,119.1],[-9.0,118.9],[-8.9,116.9] ],
    'Flores'     => [ [-8.4,119.8],[-8.2,123.0],[-8.8,122.8],[-8.9,120.0] ],
    'Sumba'      => [ [-9.4,119.0],[-9.6,120.7],[-10.3,120.4],[-9.9,119.1] ],
    'Timor'      => [ [-8.5,127.0],[-9.4,125.5],[-10.3,123.5],[-9.9,123.6],[-8.7,125.6] ],
    'Kalimantan' => [ [1.5,109.0],[2.0,112.0],[4.2,117.8],[1.0,118.9],[-1.2,116.9],[-3.8,116.1],[-4.1,114.6],[-3.4,111.7],[-2.8,110.2],[-0.5,109.1] ],
    'Sulawesi'   => [ [1.6,125.0],[0.5,123.0],[0.9,120.8],[-0.8,119.8],[-3.5,119.0],[-5.6,119.5],[-5.5,120.5],[-3.6,120.5],[-4.8,122.6],[-3.8,122.9],[-1.5,123.3],[-0.4,121.6],[0.4,120.8],[1.1,122.5],[1.5,125.1] ],
    'Halmahera'  => [ [2.1,128.0],[1.0,128.7],[-0.8,128.2],[0.1,127.5] ],
    'Seram'      => [ [-2.8,128.1],[-3.1,130.8],[-3.8,130.5],[-3.5,128.0] ],
    'Papua'      => [ [-0.8,131.0],[-1.5,134.1],[-2.4,136.5],[-2.5,140.9],[-8.5,141.0],[-8.3,138.6],[-5.5,137.8],[-4.5,135.0],[-3.2,132.5],[-1.8,131.2] ],
];

$city_refs = [
    [ 'name' => 'Medan',      'lat' => 3.5952,  'lng' => 98.6722,  'tier' => 'indo' ],
    [ 'name' => 'Palembang',  'lat' => -2.9761, 'lng' => 104.7754, 'tier' => 'indo' ],
    [ 'name' => 'Jakarta',    'lat' => -6.2088, 'lng' => 106.8456, 'tier' => 'all' ],
    [ 'name' => 'Bandung',    'lat' => -6.9175, 'lng' => 107.6191, 'tier' => 'all' ],
    [ 'name' => 'Semarang',   'lat' => -6.9667, 'lng' => 110.4167, 'tier' => 'all' ],
    [ 'name' => 'Yogyakarta', 'lat' => -7.7956, 'lng' => 110.3695, 'tier' => 'java' ],
    [ 'name' => 'Surabaya',   'lat' => -7.2575, 'lng' => 112.7521, 'tier' => 'all' ],
    [ 'name' => 'Denpasar',   'lat' => -8.6705, 'lng' => 115.2126, 'tier' => 'indo' ],
    [ 'name' => 'Balikpapan', 'lat' => -1.2379, 'lng' => 116.8529, 'tier' => 'indo' ],
    [ 'name' => 'Makassar',   'lat' => -5.1477, 'lng' => 119.4327, 'tier' => 'indo' ],
    [ 'name' => 'Manado',     'lat' => 1.4748,  'lng' => 124.8421, 'tier' => 'indo' ],
    [ 'name' => 'Jayapura',   'lat' => -2.5916, 'lng' => 140.6690, 'tier' => 'indo' ],
    [ 'name' => 'Tangerang',  'lat' => -6.1783, 'lng' => 106.6319, 'tier' => 'jabo' ],
    [ 'name' => 'Bekasi',     'lat' => -6.2383, 'lng' => 106.9756, 'tier' => 'jabo' ],
    [ 'name' => 'Cikarang',   'lat' => -6.2865, 'lng' => 107.1520, 'tier' => 'jabo' ],
    [ 'name' => 'Depok',      'lat' => -6.4025, 'lng' => 106.7942, 'tier' => 'jabo' ],
    [ 'name' => 'Bogor',      'lat' => -6.5971, 'lng' => 106.8060, 'tier' => 'jabo' ],
];
?>

<div class="sgd-pm-wrapper">

    <!-- PAGE HEADER BANNER -->
    <div class="sgd-pm-header">
        <div class="sgd-pm-header-left">
            <div class="sgd-pm-kicker">
                <?php if ( $is_teknisi_view ): ?>
                    ⚔️ MODE TEKNISI • PROJECT BOSS RAID ARENA
                <?php elseif ( $can_manage_proj ): ?>
                    👑 MODE DIREKTUR • BUAT PROYEK, PETA &amp; BOSS COMMAND
                <?php else: ?>
                    💼 MODE MANAGER • BUAT &amp; KELOLA TUGAS PROYEK
                <?php endif; ?>
            </div>
            <h1 class="sgd-pm-title">
                <?php echo $is_teknisi_view ? '⚔️ Project Boss Arena' : '🗺️ Project Manager'; ?>
            </h1>
            <p class="sgd-pm-subtitle">
                <?php if ( $is_teknisi_view ): ?>
                    Setiap proyek konstruksi adalah <strong>Boss 16-Bit</strong> Anda! Selesaikan tugas proyek bersama anggota tim untuk mengepung &amp; menebas Boss, menurunkan HP-nya, dan membangun gedung dari perancah hingga selesai 100%.
                <?php else: ?>
                    Peta proyek geografis dengan <strong>Boss Avatar 16-Bit (Chrono Trigger Style)</strong> &amp; grafik konstruksi ala <strong>RTS Game</strong>. Setiap tugas baru menambah HP Boss (Rank lebih tinggi = HP lebih besar), dan penyelesaian tugas mengembangkan bangunan dari perancah hingga gedung jadi.
                <?php endif; ?>
            </p>
        </div>

        <div class="sgd-pm-header-actions">
            <div class="sgd-pm-kpi-strip">
                <div class="sgd-pm-kpi-chip">
                    <span class="sgd-pm-kpi-lbl">Proyek</span>
                    <strong class="sgd-pm-kpi-val"><?php echo $total_projects; ?></strong>
                </div>
                <div class="sgd-pm-kpi-chip">
                    <span class="sgd-pm-kpi-lbl">Selesai 100%</span>
                    <strong class="sgd-pm-kpi-val" style="color:#16a34a;"><?php echo $completed_projs; ?></strong>
                </div>
                <div class="sgd-pm-kpi-chip">
                    <span class="sgd-pm-kpi-lbl">Sisa Boss HP</span>
                    <strong class="sgd-pm-kpi-val" style="color:#dc2626;"><?php echo number_format( $total_boss_hp_rem ); ?></strong>
                </div>
                <?php if ( $is_teknisi_view ): ?>
                    <div class="sgd-pm-kpi-chip">
                        <span class="sgd-pm-kpi-lbl">Tugas Raid Saya</span>
                        <strong class="sgd-pm-kpi-val" style="color:#d97706;"><?php echo $my_active_raids; ?></strong>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ( $can_create_task || $can_manage_proj ): ?>
                <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'pmo', 'register_project' => '1' ], home_url( '/' ) ) . '#sgd-register-project' ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">
                    ➕ Daftar Proyek / Operasi
                </a>
            <?php endif; ?>
            <?php if ( $can_manage_proj ): ?>
                <button type="button" class="sgd-btn sgd-btn-gold" id="sgd-pm-open-create-btn">
                    🗺️ Buat Proyek di Peta
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- ============================================================ -->
    <!-- BIG INTERACTIVE 16-BIT REAL-GEOGRAPHY PROJECT WORLD MAP      -->
    <!-- ============================================================ -->
    <section class="sgd-pm-map-card">
        <div class="sgd-pm-map-toolbar">
            <div class="sgd-pm-map-toolbar-left">
                <span class="sgd-pm-map-title">🗺️ PETA OVERWORLD PROYEK (POSISI GEOGRAFIS)</span>
                <div class="sgd-pm-map-presets">
                    <button type="button" class="sgd-pm-map-btn active" data-map-preset="fit" title="Sesuaikan tampilan ke semua proyek">🎯 Fit Proyek</button>
                    <button type="button" class="sgd-pm-map-btn" data-map-preset="jabodetabek" title="Zoom ke area Jabodetabek">📍 Jabodetabek</button>
                    <button type="button" class="sgd-pm-map-btn" data-map-preset="java" title="Zoom ke Pulau Jawa">🏙️ Pulau Jawa</button>
                    <button type="button" class="sgd-pm-map-btn" data-map-preset="indonesia" title="Lihat seluruh Indonesia">🇮🇩 Indonesia</button>
                </div>
            </div>
            <div class="sgd-pm-map-toolbar-right">
                <div class="sgd-pm-zoom-ctrls">
                    <button type="button" class="sgd-pm-map-btn" id="sgd-pm-zoom-in" title="Perbesar Peta">＋</button>
                    <button type="button" class="sgd-pm-map-btn" id="sgd-pm-zoom-out" title="Perkecil Peta">－</button>
                </div>
                <span class="sgd-pm-map-hint">Seret untuk geser • Scroll untuk zoom • Klik bangunan untuk buka Boss</span>
            </div>
        </div>

        <div class="sgd-pm-map-viewport" id="sgd-pm-map-viewport" data-selected-project="<?php echo $selected_proj ? (int) $selected_proj->id : 0; ?>">
            <!-- Pan/Zoom SVG Geography Layer (Chrono Trigger 16-bit SNES Overworld aesthetic) -->
            <div class="sgd-pm-map-canvas" id="sgd-pm-map-canvas">
                <svg class="sgd-pm-map-svg" viewBox="0 0 1200 560" preserveAspectRatio="xMidYMid meet" aria-label="Peta Proyek Geografis Indonesia">
                    <defs>
                        <pattern id="sgdOceanWaves" width="32" height="16" patternUnits="userSpaceOnUse">
                            <rect width="32" height="16" fill="#0d2b4e"/>
                            <rect x="2" y="4" width="8" height="2" fill="#133d6b"/>
                            <rect x="18" y="11" width="10" height="2" fill="#133d6b"/>
                            <rect x="11" y="3" width="3" height="2" fill="#194f87"/>
                        </pattern>
                        <pattern id="sgdLandGrid" width="12" height="12" patternUnits="userSpaceOnUse">
                            <rect width="12" height="12" fill="#3a6e43"/>
                            <rect x="0" y="0" width="6" height="6" fill="#417a4a"/>
                            <rect x="6" y="6" width="6" height="6" fill="#36663e"/>
                        </pattern>
                        <filter id="sgdIslandGlow" x="-5%" y="-5%" width="110%" height="110%">
                            <feDropShadow dx="0" dy="2" stdDeviation="1.2" flood-color="#041224" flood-opacity="0.7"/>
                        </filter>
                    </defs>

                    <!-- Retro SNES Ocean Background -->
                    <rect x="0" y="0" width="1200" height="560" fill="url(#sgdOceanWaves)"/>

                    <!-- Latitude / Longitude Retro Navigation Grid -->
                    <g stroke="rgba(147, 197, 253, 0.14)" stroke-width="1" stroke-dasharray="4 4">
                        <?php for ( $gx = 100; $gx < 1200; $gx += 100 ): ?>
                            <line x1="<?php echo $gx; ?>" y1="0" x2="<?php echo $gx; ?>" y2="560"/>
                        <?php endfor; ?>
                        <?php for ( $gy = 80; $gy < 560; $gy += 80 ): ?>
                            <line x1="0" y1="<?php echo $gy; ?>" x2="1200" y2="<?php echo $gy; ?>"/>
                        <?php endfor; ?>
                    </g>

                    <!-- Equator Line (0° Lat) -->
                    <?php $eq_pt = $proj_svg_pt( 0, 100 ); ?>
                    <line x1="0" y1="<?php echo $eq_pt[1]; ?>" x2="1200" y2="<?php echo $eq_pt[1]; ?>" stroke="rgba(253, 224, 71, 0.22)" stroke-width="1.2" stroke-dasharray="6 6"/>
                    <text x="14" y="<?php echo $eq_pt[1] - 5; ?>" fill="rgba(253, 224, 71, 0.48)" font-size="9" font-family="monospace" font-weight="bold">KHATULISTIWA 0°</text>

                    <!-- Shallow Coastal Shelf Halo -->
                    <g fill="none" stroke="#1e6091" stroke-width="7" stroke-linejoin="round" opacity="0.65">
                        <?php foreach ( $islands as $iname => $pts ): ?>
                            <polygon points="<?php echo esc_attr( $poly_pts( $pts ) ); ?>"/>
                        <?php endforeach; ?>
                    </g>

                    <!-- Archipelago Landmasses -->
                    <g fill="url(#sgdLandGrid)" stroke="#b8d88e" stroke-width="1.6" stroke-linejoin="round" filter="url(#sgdIslandGlow)">
                        <?php foreach ( $islands as $iname => $pts ): ?>
                            <polygon points="<?php echo esc_attr( $poly_pts( $pts ) ); ?>"/>
                        <?php endforeach; ?>
                    </g>

                    <!-- City Reference Labels -->
                    <g class="sgd-pm-map-cities">
                        <?php foreach ( $city_refs as $cr ):
                            $cpt = $proj_svg_pt( $cr['lat'], $cr['lng'] );
                        ?>
                            <g class="sgd-map-city-ref tier-<?php echo esc_attr( $cr['tier'] ); ?>" data-tier="<?php echo esc_attr( $cr['tier'] ); ?>">
                                <circle cx="<?php echo $cpt[0]; ?>" cy="<?php echo $cpt[1]; ?>" r="2.2" fill="#fde047" stroke="#0f172a" stroke-width="0.9"/>
                                <text x="<?php echo $cpt[0] + 4; ?>" y="<?php echo $cpt[1] + 2.5; ?>" fill="#e2e8f0" stroke="#071324" stroke-width="2.4" paint-order="stroke" font-size="8.5" font-family="sans-serif" font-weight="700">
                                    <?php echo esc_html( $cr['name'] ); ?>
                                </text>
                            </g>
                        <?php endforeach; ?>
                    </g>
                </svg>
            </div>

            <!-- Crisp Unscaled Project Markers Overlay (Positioned dynamically by JS from real lat/lng!) -->
            <div class="sgd-pm-markers-layer" id="sgd-pm-markers-layer"></div>

            <!-- Bottom-right Compass & Stage Legend -->
            <div class="sgd-pm-map-legend">
                <span>🚧 Pondasi</span>
                <span>🏗️ Rangka</span>
                <span>🧱 Struktur</span>
                <span>🏢 Finishing</span>
                <span>🏛️ Selesai</span>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- SELECTED PROJECT BOSS COMMAND & TASK RAID DECK               -->
    <!-- ============================================================ -->
    <?php if ( $selected_proj ):
        $sp = $selected_proj;
        $sp_stage = (int) $sp->building_stage;
        $sp_all_tasks = (array) ( $sp->tasks ?? [] );
        $sp_tasks = $is_teknisi_view
            ? array_values( array_filter( $sp_all_tasks, function( $tk_item ) use ( $current_user_id ) {
                return in_array( $current_user_id, (array) ( $tk_item->assigned_ids ?? [] ), true );
            } ) )
            : $sp_all_tasks;
        $sp_can_manage = function_exists( 'sgd_user_can_manage_project_team' )
            ? sgd_user_can_manage_project_team( $sp, $current_user_id )
            : $can_manage_proj;
        $sp_is_assigned_mgr = ( (int) ( $sp->manager_id ?? 0 ) === $current_user_id );
        $sp_team_members    = (array) ( $sp->team_members ?? [] );
        $sp_team_member_ids = (array) ( $sp->team_member_ids ?? [] );
    ?>
        <section class="sgd-pm-detail-grid" id="sgd-pm-detail-section">

            <!-- LEFT COLUMN: 16-BIT PROJECT BOSS & RTS BUILDING EVOLUTION -->
            <div class="sgd-pm-boss-card">
                <div class="sgd-pm-boss-card-top">
                    <div>
                        <span class="sgd-pm-region-pill">📍 <?php echo esc_html( $sp->region_label ?: 'Indonesia' ); ?></span>
                        <?php if ( ! empty( $sp->boss_defeated ) ): ?>
                            <span class="sgd-pm-status-pill is-done">🏆 BOSS DIKALAHKAN • GEDUNG SELESAI</span>
                        <?php elseif ( $is_teknisi_view ): ?>
                            <span class="sgd-pm-status-pill is-boss">⚔️ TARGET BOSS ANDA</span>
                        <?php else: ?>
                            <span class="sgd-pm-status-pill is-active"><?php echo esc_html( $sp->building_meta['badge'] ?? '🚧 Konstruksi' ); ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ( $can_manage_proj ): ?>
                        <div class="sgd-pm-boss-card-ctrls">
                            <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue sgd-pm-open-project-modal" data-project-id="<?php echo (int) $sp->id; ?>" data-modal-tab="edit" title="Edit Proyek">✏️ Edit Proyek</button>
                            <form method="post" style="display:inline;" onsubmit="return confirm('Hapus proyek \'<?php echo esc_js( $sp->name ); ?>\' beserta seluruh tugas di dalamnya?');">
                                <input type="hidden" name="sgd_action" value="sgd_delete_project">
                                <input type="hidden" name="project_id" value="<?php echo (int) $sp->id; ?>">
                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-red" title="Hapus Proyek">🗑️</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>

                <h2 class="sgd-pm-project-name sgd-pm-clickable-title sgd-pm-open-project-modal" data-project-id="<?php echo (int) $sp->id; ?>" data-modal-tab="detail" title="Klik untuk melihat detail lengkap & edit proyek">
                    <?php echo esc_html( $sp->name ); ?>
                    <span class="sgd-pm-title-hint">🔍 Detail<?php echo $can_manage_proj ? ' / ✏️ Edit' : ''; ?></span>
                </h2>
                <div class="sgd-pm-project-addr">
                    <span>🗺️</span>
                    <span><?php echo esc_html( $sp->address ); ?></span>
                    <small class="sgd-pm-coords">(<?php echo number_format( (float) $sp->lat, 4 ); ?>, <?php echo number_format( (float) $sp->lng, 4 ); ?>)</small>
                </div>
                <?php if ( ! empty( $sp->description ) ): ?>
                    <p class="sgd-pm-project-desc"><?php echo esc_html( $sp->description ); ?></p>
                <?php endif; ?>

                <!-- ASSIGNED MANAGER & TEAM MEMBER MANAGEMENT PANEL -->
                <div class="sgd-pm-team-panel">
                    <div class="sgd-pm-team-mgr-row">
                        <div class="sgd-pm-team-mgr-info">
                            <span class="sgd-pixel-portrait-wrap"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $sp->manager_avatar ?? '💼', 28 ) : '💼'; ?></span>
                            <div>
                                <div class="sgd-pm-team-mgr-kicker">💼 MANAGER PROYEK</div>
                                <strong class="sgd-pm-team-mgr-name">
                                    <?php echo esc_html( $sp->manager_name ?? 'Belum Ditugaskan' ); ?>
                                    <?php if ( $sp_is_assigned_mgr ): ?>
                                        <span class="sgd-pill sgd-pill-forest" style="margin-left:4px;">Anda</span>
                                    <?php endif; ?>
                                </strong>
                            </div>
                        </div>
                        <?php if ( $can_manage_proj ): ?>
                            <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue sgd-pm-open-project-modal" data-project-id="<?php echo (int) $sp->id; ?>" data-modal-tab="edit" title="Ubah Manager Proyek (Khusus Direktur)">
                                👑 Ganti Manager
                            </button>
                        <?php endif; ?>
                    </div>

                    <div class="sgd-pm-team-members-head">
                        <span>👥 Anggota Tim Proyek (<?php echo count( $sp_team_members ); ?>)</span>
                        <?php if ( $sp_can_manage ): ?>
                            <span style="font-size:10.5px; color:#15803d; font-weight:800;">✓ Dapat Tambah / Hapus Anggota</span>
                        <?php elseif ( $role_tier === 'manager' ): ?>
                            <span style="font-size:10.5px; color:#b45309; font-weight:700;">🔒 Dikelola Manager Lain</span>
                        <?php endif; ?>
                    </div>

                    <div class="sgd-pm-team-chips">
                        <?php foreach ( $sp_team_members as $tm ):
                            $tm_hp = $tm['hp_data'] ?? [ 'hp' => 100, 'max_hp' => 100, 'status' => 'healthy', 'is_ko' => false ];
                        ?>
                            <span class="sgd-pm-team-chip <?php echo ! empty( $tm['is_manager'] ) ? 'is-mgr' : ''; ?> <?php echo ! empty( $tm_hp['is_ko'] ) ? 'is-ko' : ''; ?>">
                                <span class="sgd-pixel-portrait-wrap"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $tm['avatar'], 20 ) : $tm['avatar']; ?></span>
                                <span><?php echo esc_html( $tm['display_name'] ); ?></span>
                                <small class="sgd-pm-chip-hp is-<?php echo esc_attr( $tm_hp['status'] ); ?>" title="HP: <?php echo (int) $tm_hp['hp']; ?> / <?php echo (int) $tm_hp['max_hp']; ?>">
                                    <?php echo ! empty( $tm_hp['is_ko'] ) ? '💀0' : '❤️' . (int) $tm_hp['hp']; ?>
                                </small>
                                <?php if ( $sp_can_manage && (int) $tm_hp['hp'] < (int) $tm_hp['max_hp'] ): ?>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="sgd_action" value="sgd_revive_user_hp">
                                        <input type="hidden" name="target_user_id" value="<?php echo (int) $tm['id']; ?>">
                                        <button type="submit" class="sgd-pm-chip-heal" title="Pulihkan HP <?php echo esc_attr( $tm['display_name'] ); ?> ke 100%">💊</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ( ! empty( $tm['is_manager'] ) ): ?>
                                    <small class="sgd-pm-chip-role">MGR</small>
                                <?php elseif ( $sp_can_manage ): ?>
                                    <form method="post" style="display:inline;" onsubmit="return confirm('Hapus <?php echo esc_js( $tm['display_name'] ); ?> dari tim proyek ini?');">
                                        <input type="hidden" name="sgd_action" value="sgd_remove_project_member">
                                        <input type="hidden" name="project_id" value="<?php echo (int) $sp->id; ?>">
                                        <input type="hidden" name="member_id" value="<?php echo (int) $tm['id']; ?>">
                                        <input type="hidden" name="redirect_to" value="project-manager">
                                        <button type="submit" class="sgd-pm-chip-remove" title="Hapus anggota dari proyek">✕</button>
                                    </form>
                                <?php endif; ?>
                            </span>
                        <?php endforeach; ?>
                    </div>

                    <?php if ( $sp_can_manage ):
                        $available_to_add = array_filter( $all_users, function( $u ) use ( $sp_team_member_ids ) {
                            return ! in_array( (int) $u->ID, $sp_team_member_ids, true );
                        } );
                    ?>
                        <?php if ( ! empty( $available_to_add ) ): ?>
                            <form method="post" class="sgd-pm-add-member-form">
                                <input type="hidden" name="sgd_action" value="sgd_add_project_member">
                                <input type="hidden" name="project_id" value="<?php echo (int) $sp->id; ?>">
                                <input type="hidden" name="redirect_to" value="project-manager">
                                <select name="member_id" class="sgd-form-select" required style="flex:1; font-size:11.5px; padding:5px 8px;">
                                    <option value="">+ Pilih anggota untuk ditambahkan ke proyek...</option>
                                    <?php foreach ( $available_to_add as $au ):
                                        $au_tier = function_exists( 'sgd_get_user_role_tier' ) ? ucfirst( sgd_get_user_role_tier( $au->ID ) ) : 'Teknisi';
                                    ?>
                                        <option value="<?php echo (int) $au->ID; ?>">
                                            <?php echo esc_html( $au->display_name . ' [' . $au_tier . ']' ); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">+ Tambah</button>
                            </form>
                        <?php else: ?>
                            <div class="sgd-pm-all-members-note">
                                ✅ Semua pengguna terdaftar sudah tergabung di tim proyek ini. Klik <strong>✕</strong> pada anggota di atas untuk menghapus dari tim.
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <!-- 16-BIT CHRONO TRIGGER BOSS STAGE + RTS BUILDING SIDE-BY-SIDE -->
                <div class="sgd-pm-arena-showcase" style="--boss-accent: <?php echo esc_attr( $sp->boss_meta['accent'] ?? '#f59e0b' ); ?>;">
                    <div class="sgd-pm-arena-stars"></div>

                    <!-- Project Boss Avatar -->
                    <div class="sgd-pm-showcase-unit <?php echo ! empty( $sp->boss_defeated ) ? 'is-defeated' : ''; ?>">
                        <div class="sgd-pm-unit-tag">👹 BOSS AVATAR (16-BIT)</div>
                        <div class="sgd-pm-sprite-stage">
                            <div class="sgd-pm-boss-aura"></div>
                            <?php echo function_exists( 'sgd_render_project_boss_svg' ) ? sgd_render_project_boss_svg( $sp->boss_style, 118 ) : ''; ?>
                            <?php if ( ! empty( $sp->boss_defeated ) ): ?>
                                <span class="sgd-pm-defeated-stamp">VANQUISHED!</span>
                            <?php endif; ?>
                        </div>
                        <div class="sgd-pm-unit-name"><?php echo esc_html( $sp->boss_meta['name'] ?? 'Boss Proyek' ); ?></div>
                        <div class="sgd-pm-unit-sub"><?php echo esc_html( $sp->boss_meta['title'] ?? '' ); ?></div>
                    </div>

                    <div class="sgd-pm-arena-vs">⚡</div>

                    <!-- RTS Construction Building Graphic -->
                    <div class="sgd-pm-showcase-unit">
                        <div class="sgd-pm-unit-tag">🏗️ KONSTRUKSI RTS (<?php echo (int) $sp->progress_percent; ?>%)</div>
                        <div class="sgd-pm-sprite-stage">
                            <?php echo function_exists( 'sgd_render_rts_building_svg' ) ? sgd_render_rts_building_svg( $sp_stage, 118 ) : ''; ?>
                        </div>
                        <div class="sgd-pm-unit-name"><?php echo esc_html( $sp->building_meta['short'] ?? 'Perancah' ); ?></div>
                        <div class="sgd-pm-unit-sub"><?php echo esc_html( $sp->building_meta['label'] ?? '' ); ?></div>
                    </div>
                </div>

                <!-- BIG SNES BOSS HP BAR -->
                <div class="sgd-pm-hp-panel">
                    <div class="sgd-pm-hp-header">
                        <span class="sgd-pm-hp-label">❤️ BOSS HP PROYEK</span>
                        <span class="sgd-pm-hp-numbers">
                            <strong><?php echo number_format( (int) $sp->current_hp ); ?></strong> / <?php echo number_format( (int) $sp->max_hp ); ?> HP
                            <small>(<?php echo (int) $sp->hp_percent; ?>% tersisa)</small>
                        </span>
                    </div>
                    <div class="sgd-pm-hp-track">
                        <div class="sgd-pm-hp-fill <?php echo $sp->hp_percent <= 25 ? 'is-low' : ( $sp->hp_percent <= 60 ? 'is-mid' : '' ); ?>" style="width: <?php echo (int) $sp->hp_percent; ?>%;"></div>
                    </div>
                    <div class="sgd-pm-hp-subrow">
                        <span>💥 Total Damage: <strong><?php echo number_format( (int) $sp->dealt_hp ); ?> HP</strong></span>
                        <span>📋 Tugas: <strong><?php echo (int) ( $sp->done_tasks + $sp->submitted_tasks ); ?>/<?php echo (int) $sp->total_tasks; ?></strong> dikerjakan</span>
                    </div>
                    <?php if ( (int) $sp->total_tasks === 0 ): ?>
                        <div class="sgd-pm-hp-empty-note">
                            ℹ️ Proyek baru dimulai dari perancah awal (0 HP). Tambahkan tugas untuk meningkatkan HP Boss sesuai Rank tugas!
                        </div>
                    <?php endif; ?>
                </div>

                <!-- 5-STAGE RTS BUILDING EVOLUTION TIMELINE -->
                <div class="sgd-pm-evolution-box">
                    <div class="sgd-pm-evolution-title">🏗️ EVOLUSI BANGUNAN RTS (OTOMATIS SEIRING TUGAS SELESAI)</div>
                    <div class="sgd-pm-evolution-steps">
                        <?php for ( $st = 0; $st <= 4; $st++ ):
                            $st_meta = function_exists( 'sgd_get_building_stage_meta' ) ? sgd_get_building_stage_meta( $st ) : [ 'short' => 'Tahap ' . ( $st + 1 ) ];
                            $is_cur  = ( $sp_stage === $st );
                            $is_pass = ( $sp_stage > $st );
                        ?>
                            <div class="sgd-pm-evo-step <?php echo $is_cur ? 'is-current' : ( $is_pass ? 'is-passed' : '' ); ?>" title="<?php echo esc_attr( $st_meta['label'] ?? '' ); ?>">
                                <div class="sgd-pm-evo-icon">
                                    <?php echo function_exists( 'sgd_render_rts_building_svg' ) ? sgd_render_rts_building_svg( $st, 42 ) : ''; ?>
                                </div>
                                <span class="sgd-pm-evo-lbl"><?php echo esc_html( $st_meta['short'] ); ?></span>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>

                <div class="sgd-pm-boss-footer-links">
                    <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'quests', 'team_id' => $sp->team_id ], home_url( '/' ) ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue" style="width:100%; justify-content:center;">
                        🎯 Buka Papan Kanban Proyek Ini ➔
                    </a>
                </div>
            </div>

            <!-- RIGHT COLUMN: PROJECT TASKS (HP CONTRIBUTORS & BOSS RAID TARGETS) -->
            <div class="sgd-pm-tasks-card">
                <div class="sgd-pm-tasks-header">
                    <div>
                        <h3 class="sgd-pm-tasks-title">
                            <?php echo $is_teknisi_view ? '⚔️ Tugas Proyek yang Ditugaskan kepada Anda' : '📋 Tugas Proyek & Kontribusi HP Boss'; ?>
                        </h3>
                        <p class="sgd-pm-tasks-sub">
                            <?php if ( $is_teknisi_view ): ?>
                                Anda hanya melihat tugas yang ditugaskan kepada Anda. Unggah <strong>foto bukti pekerjaan selesai</strong> untuk menebas Boss &amp; menunggu persetujuan (approval) Manager.
                            <?php else: ?>
                                Setiap tugas baru menambah HP Boss sesuai Rank. Periksa <strong>foto bukti kerja</strong> dari Teknisi lalu setujui (Approve) atau minta revisi.
                            <?php endif; ?>
                        </p>
                    </div>
                    <?php if ( $is_teknisi_view ): ?>
                        <span class="sgd-pm-teknisi-scope-pill">
                            🔧 <?php echo count( $sp_tasks ); ?> Tugas Anda
                        </span>
                    <?php elseif ( $sp_can_manage ): ?>
                        <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-green" id="sgd-pm-toggle-add-task">
                            ➕ Tambah Tugas (+HP Boss)
                        </button>
                    <?php elseif ( $role_tier === 'manager' ): ?>
                        <span class="sgd-pill sgd-pill-amber" title="Anda bukan Manager yang ditugaskan untuk proyek ini">
                            🔒 Dikelola Manager: <?php echo esc_html( $sp->manager_name ?? 'Lainnya' ); ?>
                        </span>
                    <?php endif; ?>
                </div>

                <!-- HP PER RANK LEGEND (BOSS HP + DAILY USER PENALTY) -->
                <div class="sgd-pm-rank-hp-strip">
                    <span class="sgd-pm-rank-hp-caption">👹 Skala Boss HP &amp; Penalti HP User/Hari:</span>
                    <?php foreach ( $hp_map as $rk_code => $rk_hp ):
                        $rk_info = $quest_ranks[ $rk_code ] ?? [ 'icon' => '⚔️', 'color' => '#94a3b8' ];
                        $rk_pen  = function_exists( 'sgd_get_deadline_penalty_damage' ) ? sgd_get_deadline_penalty_damage( $rk_code ) : 10;
                    ?>
                        <span class="sgd-pm-rank-hp-pill" style="border-color:<?php echo esc_attr( $rk_info['color'] ); ?>;" title="Rank <?php echo esc_attr( $rk_code ); ?>: +<?php echo number_format( $rk_hp ); ?> HP Boss • Jika belum selesai, kurangi -<?php echo (int) $rk_pen; ?> HP user setiap hari">
                            <?php echo esc_html( $rk_info['icon'] . ' ' . $rk_code ); ?>: <strong>+<?php echo number_format( $rk_hp ); ?> Boss</strong> · <span style="color:#dc2626; font-weight:800;">-<?php echo (int) $rk_pen; ?>/hari</span>
                        </span>
                    <?php endforeach; ?>
                </div>

                <!-- INLINE ADD TASK FORM (ASSIGNED MANAGER OF THIS PROJECT & DIREKTUR) -->
                <?php if ( $sp_can_manage ):
                    $pm_picker_pool = ! empty( $sp_team_members ) ? $sp_team_members : array_map( function( $u ) {
                        return [
                            'id'           => (int) $u->ID,
                            'display_name' => $u->display_name,
                            'user_login'   => $u->user_login,
                            'avatar'       => function_exists( 'sgd_get_user_avatar' ) ? sgd_get_user_avatar( $u->ID ) : '⚔️',
                            'job_class'    => function_exists( 'sgd_get_user_job_class' ) ? sgd_get_user_job_class( $u->ID ) : 'Teknisi',
                        ];
                    }, $all_users );
                    $tpl_xlsx_url = add_query_arg( [ 'sgd_download_quest_template' => 'xlsx' ], home_url( '/' ) );
                    $tpl_csv_url  = add_query_arg( [ 'sgd_download_quest_template' => 'csv' ], home_url( '/' ) );
                ?>
                    <div class="sgd-pm-add-task-panel sgd-add-task-sgd-theme" id="sgd-pm-add-task-panel" style="<?php echo empty( $sp_tasks ) ? '' : 'display:none;'; ?>">
                        <!-- Mode Switcher: Manual 1 Quest vs Batch Import Excel -->
                        <div class="sgd-add-task-mode-tabs" role="tablist">
                            <button type="button" class="sgd-add-task-mode-tab is-active" data-mode="single" onclick="(function(b){var p=b.closest('#sgd-pm-add-task-panel');p.querySelectorAll('.sgd-add-task-mode-tab').forEach(function(x){x.classList.toggle('is-active',x===b);});p.querySelector('.sgd-pm-add-task-form').style.display='';p.querySelector('.sgd-pm-batch-import-form').style.display='none';})(this);">
                                ✏️ 1 Tugas Manual
                            </button>
                            <button type="button" class="sgd-add-task-mode-tab" data-mode="excel" onclick="(function(b){var p=b.closest('#sgd-pm-add-task-panel');p.querySelectorAll('.sgd-add-task-mode-tab').forEach(function(x){x.classList.toggle('is-active',x===b);});p.querySelector('.sgd-pm-add-task-form').style.display='none';p.querySelector('.sgd-pm-batch-import-form').style.display='';})(this);">
                                📊 Batch Import Excel (.xlsx / .csv)
                            </button>
                        </div>

                        <form method="post" class="sgd-pm-add-task-form">
                            <input type="hidden" name="sgd_action" value="sgd_create_quest_task">
                            <input type="hidden" name="team_id" value="<?php echo (int) $sp->team_id; ?>">
                            <input type="hidden" name="project_id" value="<?php echo (int) $sp->id; ?>">
                            <input type="hidden" name="column_name" value="Dikerjakan">
                            <input type="hidden" name="redirect_to" value="project-manager">

                            <div class="sgd-pm-form-row-2">
                                <div class="sgd-form-group" style="margin-bottom:10px;">
                                    <label class="sgd-form-label">Judul Tugas Proyek *</label>
                                    <input type="text" name="task_title" class="sgd-form-input" placeholder="Contoh: Pemasangan Panel Induk Lantai 3" required maxlength="255">
                                </div>
                                <div class="sgd-form-group" style="margin-bottom:10px;">
                                    <label class="sgd-form-label">⚔️ Level / Rank Tugas (+HP Boss &amp; Penalti HP/Hari) *</label>
                                    <select name="quest_level" class="sgd-form-select" id="sgd-pm-task-rank-select">
                                        <?php foreach ( $quest_ranks as $rk => $rdata ):
                                            $r_hp  = $hp_map[ $rk ] ?? 100;
                                            $r_pen = function_exists( 'sgd_get_deadline_penalty_damage' ) ? sgd_get_deadline_penalty_damage( $rk ) : 10;
                                        ?>
                                            <option value="<?php echo esc_attr( $rk ); ?>" data-hp="<?php echo (int) $r_hp; ?>" data-penalty="<?php echo (int) $r_pen; ?>" <?php selected( $rk, 'D' ); ?>>
                                                <?php echo esc_html( $rdata['icon'] . ' Rank ' . $rk . ' — +' . number_format( $r_hp ) . ' HP Boss | -' . $r_pen . ' HP/hari (' . $rdata['scope'] . ')' ); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="sgd-form-group" style="margin-bottom:10px;">
                                <label class="sgd-form-label">👥 Anggota Tugas dari Tim Proyek Ini (Semua avatar anggota akan mengepung Boss!)</label>
                                <div class="sgd-pm-member-picker">
                                    <?php
                                    foreach ( $pm_picker_pool as $u_p ):
                                        $default_checked = in_array( $u_p['user_login'] ?? '', [ 'teknisi', 'employee' ], true );
                                    ?>
                                        <label class="sgd-pm-member-chip-opt <?php echo $default_checked ? 'is-checked' : ''; ?>">
                                            <input type="checkbox" name="assigned_user_ids[]" value="<?php echo (int) $u_p['id']; ?>" <?php checked( $default_checked ); ?>>
                                            <span class="sgd-pixel-portrait-wrap"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $u_p['avatar'], 24 ) : $u_p['avatar']; ?></span>
                                            <span>
                                                <strong><?php echo esc_html( $u_p['display_name'] ); ?></strong>
                                                <small><?php echo esc_html( $u_p['job_class'] ); ?></small>
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="sgd-pm-form-row-2">
                                <div class="sgd-form-group" style="margin-bottom:10px;">
                                    <label class="sgd-form-label">📅 Tanggal Dikerjakan</label>
                                    <input type="date" name="scheduled_date" class="sgd-form-input" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
                                </div>
                                <div class="sgd-form-group" style="margin-bottom:10px;">
                                    <label class="sgd-form-label">⏰ Deadline (Lewat = Kurangi HP User Setiap Hari sesuai Rank!)</label>
                                    <input type="datetime-local" name="deadline" class="sgd-form-input" value="<?php echo esc_attr( date( 'Y-m-d\T17:00', strtotime( '+2 days', current_time( 'timestamp' ) ) ) ); ?>">
                                </div>
                            </div>

                            <div class="sgd-pm-form-row-2">
                                <div class="sgd-form-group" style="margin-bottom:10px;">
                                    <label class="sgd-form-label">⭐ Hadiah XP</label>
                                    <input type="number" name="reward_xp" class="sgd-form-input" value="300" min="50" step="50">
                                </div>
                                <div class="sgd-form-group" style="margin-bottom:10px;">
                                    <label class="sgd-form-label">💎 Hadiah Diamonds</label>
                                    <input type="number" name="reward_gold" class="sgd-form-input" value="100" min="0" step="10">
                                </div>
                            </div>

                            <div class="sgd-pm-add-task-footer">
                                <span class="sgd-pm-hp-preview-badge" id="sgd-pm-hp-preview-badge">👹 Menambah +350 HP ke Boss Proyek</span>
                                <div style="display:flex; gap:8px;">
                                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" id="sgd-pm-cancel-add-task">Batal</button>
                                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-gold">⚔️ Simpan Tugas &amp; Tambah HP Boss</button>
                                </div>
                            </div>
                        </form>

                        <!-- BATCH IMPORT EXCEL FORM (FOR EARLY PROJECT QUEST TEMPLATES) -->
                        <form method="post" enctype="multipart/form-data" class="sgd-pm-batch-import-form" style="display:none;">
                            <input type="hidden" name="sgd_action" value="sgd_batch_import_quests">
                            <input type="hidden" name="team_id" value="<?php echo (int) $sp->team_id; ?>">
                            <input type="hidden" name="project_id" value="<?php echo (int) $sp->id; ?>">
                            <input type="hidden" name="default_column" value="Dikerjakan">
                            <input type="hidden" name="redirect_to" value="project-manager">

                            <div class="sgd-excel-template-bar">
                                <div>
                                    <strong>📥 Template Standar Early Quests Proyek Baru</strong>
                                    <small>Sudah berisi 8 contoh quest awal proyek (Kick-Off, Survey BM, K3, Mobilisasi, Listrik Kerja, Bouwplank, Approval Material, Foto 0%) + sheet Panduan Format.</small>
                                </div>
                                <div class="sgd-excel-template-links">
                                    <a href="<?php echo esc_url( $tpl_xlsx_url ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-green">📥 Download Excel (.xlsx)</a>
                                    <a href="<?php echo esc_url( $tpl_csv_url ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">📄 Download CSV</a>
                                </div>
                            </div>

                            <div class="sgd-pm-form-row-2" style="margin-top:10px;">
                                <div class="sgd-form-group" style="margin-bottom:10px;">
                                    <label class="sgd-form-label">📂 Pilih File Excel (.xlsx) atau CSV (.csv) *</label>
                                    <input type="file" name="quest_excel_file" accept=".xlsx,.csv" class="sgd-form-input sgd-excel-file-input" required>
                                    <small class="sgd-excel-hint">Maks 5 MB • Baris 1 = header kolom (`title`, `quest_level`, `deadline`, dll).</small>
                                </div>
                                <div class="sgd-form-group" style="margin-bottom:10px;">
                                    <label class="sgd-form-label">📅 Tanggal Mulai Proyek (Base Date untuk +0, +2, +5)</label>
                                    <input type="date" name="import_base_date" class="sgd-form-input" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
                                    <small class="sgd-excel-hint">Offset relatif seperti <code>+0</code>, <code>+2</code>, <code>+5</code> di Excel otomatis dihitung dari tanggal ini!</small>
                                </div>
                            </div>

                            <div class="sgd-form-group" style="margin-bottom:10px;">
                                <label class="sgd-form-label">👥 Default Anggota Tim (dipakai jika kolom <code>assigned_members</code> di Excel kosong)</label>
                                <div class="sgd-pm-member-picker">
                                    <?php foreach ( $pm_picker_pool as $u_p ):
                                        $default_checked = in_array( $u_p['user_login'] ?? '', [ 'teknisi', 'employee' ], true );
                                    ?>
                                        <label class="sgd-pm-member-chip-opt <?php echo $default_checked ? 'is-checked' : ''; ?>">
                                            <input type="checkbox" name="default_assigned_user_ids[]" value="<?php echo (int) $u_p['id']; ?>" <?php checked( $default_checked ); ?>>
                                            <span class="sgd-pixel-portrait-wrap"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $u_p['avatar'], 22 ) : $u_p['avatar']; ?></span>
                                            <span>
                                                <strong><?php echo esc_html( $u_p['display_name'] ); ?></strong>
                                                <small>@<?php echo esc_html( $u_p['user_login'] ); ?></small>
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="sgd-excel-format-mini">
                                <strong>📋 Kolom Excel yang Didukung:</strong>
                                <code>title*</code> · <code>quest_level</code> (S–F) · <code>description</code> · <code>column_name</code> · <code>scheduled_date</code> (YYYY-MM-DD / +N) · <code>deadline</code> (YYYY-MM-DD HH:MM / +N) · <code>assigned_members</code> (username/nama, pisah koma) · <code>reward_xp</code> · <code>reward_gold</code> · <code>tag</code> · <code>checklist</code> (pisah <code>|</code>)
                            </div>

                            <div class="sgd-pm-add-task-footer">
                                <span class="sgd-excel-hint">👹 Setiap quest yang diimpor otomatis menambah HP Boss Proyek sesuai Quest Rank!</span>
                                <div style="display:flex; gap:8px;">
                                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" onclick="document.getElementById('sgd-pm-add-task-panel').style.display='none';">Batal</button>
                                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">🚀 Import Batch Quests ke Proyek</button>
                                </div>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <!-- TASK LIST -->
                <?php if ( empty( $sp_tasks ) ): ?>
                    <div class="sgd-pm-empty-tasks">
                        <div style="font-size:36px; margin-bottom:8px;"><?php echo $is_teknisi_view ? '🔧' : '🚧'; ?></div>
                        <strong><?php echo $is_teknisi_view ? 'Belum ada tugas yang ditugaskan kepada Anda di proyek ini.' : 'Belum ada tugas pada proyek ini.'; ?></strong>
                        <p><?php echo $is_teknisi_view ? 'Pilih proyek lain di peta atau tunggu Manager menugaskan pekerjaan lapangan kepada Anda.' : 'Tambahkan tugas proyek untuk memunculkan HP Boss dan memulai tahap pembangunan dari perancah!'; ?></p>
                    </div>
                <?php else: ?>
                    <div class="sgd-pm-task-list">
                        <?php foreach ( $sp_tasks as $tk ):
                            $tk_rank     = function_exists( 'sgd_normalize_quest_rank' ) ? sgd_normalize_quest_rank( $tk->quest_level ?? 'F' ) : 'F';
                            $tk_rk_info  = $quest_ranks[ $tk_rank ] ?? [ 'icon' => '⚔️', 'color' => '#94a3b8' ];
                            $tk_hp       = (int) ( $tk->boss_hp ?? sgd_get_task_boss_hp( $tk_rank ) );
                            $is_done     = ( $tk->column_name === 'Selesai' );
                            $is_sub      = ( $tk->column_name === 'Submitted' );
                            $is_hit      = ( $is_done || $is_sub );
                            $is_assigned = in_array( $current_user_id, (array) ( $tk->assigned_ids ?? [] ), true );
                            $can_attack  = ! $is_hit && ( $is_assigned || $sp_can_manage );
                            $ver_status  = (string) ( $tk->verification_status ?? '' );
                            $ver_notes   = trim( (string) ( $tk->verification_notes ?? '' ) );
                            $sub_notes   = trim( (string) ( $tk->submission_notes ?? '' ) );
                            $sub_by      = (string) ( $tk->submitted_by_name ?? '' );
                            $sub_at      = (string) ( $tk->submitted_at ?? '' );
                            $proofs      = (array) ( $tk->proof_attachments ?? [] );
                            $is_needs_rev = ( ! $is_hit && $ver_status === 'needs_revision' );
                        ?>
                            <div class="sgd-pm-task-item <?php echo $is_hit ? 'is-completed' : 'is-active'; ?> <?php echo $is_assigned && ! $is_hit ? 'is-mine' : ''; ?> <?php echo $is_sub ? 'is-pending-approval' : ''; ?>">
                                <div class="sgd-pm-task-top">
                                    <div class="sgd-pm-task-badges">
                                        <span class="sgd-pm-task-rank" style="border-color:<?php echo esc_attr( $tk_rk_info['color'] ); ?>; color:<?php echo esc_attr( $tk_rk_info['color'] ); ?>;">
                                            <?php echo esc_html( $tk_rk_info['icon'] . ' Rank ' . $tk_rank ); ?>
                                        </span>
                                        <?php if ( $is_hit ): ?>
                                            <span class="sgd-pm-task-hp-chip is-dealt">💥 -<?php echo number_format( $tk_hp ); ?> HP DEALT</span>
                                        <?php else: ?>
                                            <span class="sgd-pm-task-hp-chip is-alive">❤️ +<?php echo number_format( $tk_hp ); ?> HP Boss</span>
                                        <?php endif; ?>

                                        <?php if ( $is_done ): ?>
                                            <span class="sgd-pill sgd-pill-forest">✅ Selesai (Disetujui Manager)</span>
                                        <?php elseif ( $is_sub ): ?>
                                            <span class="sgd-pill sgd-pill-amber">⏳ Bukti Terkirim — Menunggu Approval Manager</span>
                                        <?php elseif ( $is_needs_rev ): ?>
                                            <span class="sgd-pill sgd-pill-amber">↩️ Perlu Revisi Manager</span>
                                        <?php else: ?>
                                            <span class="sgd-pill sgd-pill-charcoal"><?php echo esc_html( $tk->column_name ); ?></span>
                                        <?php endif; ?>

                                        <?php if ( $is_assigned && ! $is_hit ): ?>
                                            <span class="sgd-pill sgd-pill-forest">👤 Tugas Anda</span>
                                        <?php endif; ?>

                                        <?php
                                            $dl_raw        = (string) ( $tk->deadline ?? '' );
                                            $has_dl        = ( $dl_raw !== '' && $dl_raw !== '0000-00-00 00:00:00' );
                                            $pen_info      = function_exists( 'sgd_get_task_daily_penalty_info' )
                                                ? sgd_get_task_daily_penalty_info( $tk, $is_assigned ? $current_user_id : 0 )
                                                : [ 'daily_damage' => 15, 'is_draining_daily' => false, 'days_penalized' => 0 ];
                                            $tk_daily_pen  = (int) ( $pen_info['daily_damage'] ?? 15 );
                                            $is_draining   = ! $is_hit && ! empty( $pen_info['is_draining_daily'] );
                                            $days_pen      = (int) ( $pen_info['days_penalized'] ?? 0 );
                                            $is_overdue_tk = $has_dl && ! $is_hit && ( strtotime( $dl_raw ) < current_time( 'timestamp' ) );
                                        ?>
                                        <?php if ( $is_draining ): ?>
                                            <span class="sgd-pm-deadline-chip is-overdue" title="Tugas Rank <?php echo esc_attr( $tk_rank ); ?> belum selesai! Mengurangi -<?php echo $tk_daily_pen; ?> HP/hari setiap hari sampai selesai.">
                                                👹 -<?php echo $tk_daily_pen; ?> HP/hari<?php echo $days_pen > 0 ? ' (Hari ke-' . $days_pen . ')' : ''; ?><?php echo $has_dl ? ' • ' . esc_html( date_i18n( 'd M H:i', strtotime( $dl_raw ) ) ) : ''; ?>
                                            </span>
                                        <?php elseif ( $has_dl ): ?>
                                            <span class="sgd-pm-deadline-chip" title="Batas waktu penyelesaian tugas • Jika lewat, penalti Rank <?php echo esc_attr( $tk_rank ); ?>: -<?php echo $tk_daily_pen; ?> HP/hari">
                                                ⏰ <?php echo esc_html( date_i18n( 'd M H:i', strtotime( $dl_raw ) ) ); ?> · 💔 -<?php echo $tk_daily_pen; ?> HP/hari
                                            </span>
                                        <?php elseif ( ! $is_hit ): ?>
                                            <span class="sgd-pm-deadline-chip" title="Jika tidak diselesaikan, penalti Rank <?php echo esc_attr( $tk_rank ); ?>: -<?php echo $tk_daily_pen; ?> HP setiap hari">
                                                💔 Rank <?php echo esc_html( $tk_rank ); ?>: -<?php echo $tk_daily_pen; ?> HP/hari
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <span class="sgd-pm-task-xp">+<?php echo (int) ( $tk->reward_xp ?: 200 ); ?> XP ⭐</span>
                                </div>

                                <div class="sgd-pm-task-title-row">
                                    <h4 class="sgd-pm-task-name"><?php echo esc_html( $tk->title ); ?></h4>
                                </div>

                                <?php if ( $is_needs_rev && $ver_notes !== '' ): ?>
                                    <div class="sgd-pm-revision-callout">
                                        <strong>↩️ Catatan Revisi Manager:</strong>
                                        <span><?php echo esc_html( $ver_notes ); ?></span>
                                    </div>
                                <?php endif; ?>

                                <?php if ( ( $is_sub || $is_done ) && ( ! empty( $proofs ) || $sub_notes !== '' ) ): ?>
                                    <div class="sgd-pm-proof-box <?php echo $is_sub ? 'is-awaiting' : 'is-approved'; ?>">
                                        <div class="sgd-pm-proof-head">
                                            <span>📷 Bukti Pekerjaan Teknisi</span>
                                            <?php if ( $is_sub ): ?>
                                                <span class="sgd-pm-proof-pending-tag">⏳ Menunggu Approval Manager</span>
                                            <?php else: ?>
                                                <span class="sgd-pm-proof-ok-tag">✅ Terverifikasi</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ( $sub_by !== '' || $sub_at !== '' ): ?>
                                            <div class="sgd-pm-proof-meta">
                                                Dikirim oleh <strong><?php echo esc_html( $sub_by ?: 'Teknisi' ); ?></strong>
                                                <?php if ( $sub_at !== '' ): ?>
                                                    • <?php echo esc_html( date_i18n( 'd M Y H:i', strtotime( $sub_at ) ) ); ?>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ( ! empty( $proofs ) ): ?>
                                            <div class="sgd-pm-proof-thumbs">
                                                <?php foreach ( $proofs as $pf ):
                                                    $pf_url  = (string) ( $pf['file_url'] ?? '' );
                                                    $pf_name = (string) ( $pf['file_name'] ?? 'Bukti Foto' );
                                                    $pf_type = (string) ( $pf['file_type'] ?? '' );
                                                    $is_img  = ( strpos( $pf_type, 'image/' ) === 0 ) || preg_match( '/\.(jpe?g|png|gif|webp)$/i', $pf_url );
                                                ?>
                                                    <?php if ( $pf_url !== '' && $is_img ): ?>
                                                        <a href="<?php echo esc_url( $pf_url ); ?>" target="_blank" rel="noopener" class="sgd-pm-proof-thumb-link" title="Klik untuk melihat foto bukti penuh: <?php echo esc_attr( $pf_name ); ?>">
                                                            <img src="<?php echo esc_url( $pf_url ); ?>" alt="<?php echo esc_attr( $pf_name ); ?>" class="sgd-pm-proof-thumb">
                                                        </a>
                                                    <?php elseif ( $pf_url !== '' ): ?>
                                                        <a href="<?php echo esc_url( $pf_url ); ?>" target="_blank" rel="noopener" class="sgd-pm-proof-file-pill">📎 <?php echo esc_html( $pf_name ); ?></a>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ( $sub_notes !== '' ): ?>
                                            <div class="sgd-pm-proof-notes">📝 <?php echo esc_html( $sub_notes ); ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <div class="sgd-pm-task-bottom">
                                    <!-- Assigned Party Members who will surround the Boss -->
                                    <div class="sgd-pm-task-party">
                                        <span class="sgd-pm-party-lbl">Tim Raid (<?php echo count( (array) ( $tk->members_detail ?? [] ) ); ?>):</span>
                                        <div class="sgd-pm-party-avatars">
                                            <?php foreach ( (array) ( $tk->members_detail ?? [] ) as $md ): ?>
                                                <span class="sgd-pm-party-pill" title="<?php echo esc_attr( $md['display_name'] . ' • ' . $md['job_class'] . ' (Lv.' . $md['level'] . ')' ); ?>">
                                                    <span class="sgd-pixel-portrait-wrap"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $md['avatar'], 22 ) : $md['avatar']; ?></span>
                                                    <span><?php echo esc_html( $md['display_name'] ); ?></span>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>

                                    <div class="sgd-pm-task-actions">
                                        <?php if ( $can_attack ): ?>
                                            <button type="button"
                                                    class="sgd-btn sgd-btn-sm sgd-btn-gold sgd-pm-attack-btn"
                                                    data-task-id="<?php echo (int) $tk->id; ?>"
                                                    data-project-id="<?php echo (int) $sp->id; ?>"
                                                    data-task-title="<?php echo esc_attr( $tk->title ); ?>"
                                                    data-boss-dmg="<?php echo (int) $tk_hp; ?>"
                                                    data-boss-name="<?php echo esc_attr( $sp->name ); ?>">
                                                <?php if ( $is_teknisi_view ): ?>
                                                    <?php echo $is_needs_rev ? '📤 Perbaiki &amp; Kirim Bukti Ulang' : '📤 Kirim Bukti &amp; Tebas Boss'; ?> (-<?php echo number_format( $tk_hp ); ?> HP)
                                                <?php else: ?>
                                                    ⚔️ Selesaikan &amp; Tebas Boss (-<?php echo number_format( $tk_hp ); ?> HP)
                                                <?php endif; ?>
                                            </button>
                                        <?php elseif ( $is_sub && $sp_can_manage ): ?>
                                            <form method="post" style="display:inline;">
                                                <input type="hidden" name="sgd_action" value="sgd_verify_quest_work">
                                                <input type="hidden" name="task_id" value="<?php echo (int) $tk->id; ?>">
                                                <input type="hidden" name="project_id" value="<?php echo (int) $sp->id; ?>">
                                                <input type="hidden" name="verify_mode" value="verify_and_close">
                                                <input type="hidden" name="redirect_to" value="project-manager">
                                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">✅ Setujui Bukti (Approve)</button>
                                            </form>
                                            <form method="post" style="display:inline;" onsubmit="var n=prompt('Catatan revisi untuk teknisi:','Mohon perbaiki dan lengkapi foto bukti pekerjaan.'); if(!n){return false;} this.querySelector('[name=revision_notes]').value=n;">
                                                <input type="hidden" name="sgd_action" value="sgd_request_quest_revision">
                                                <input type="hidden" name="task_id" value="<?php echo (int) $tk->id; ?>">
                                                <input type="hidden" name="project_id" value="<?php echo (int) $sp->id; ?>">
                                                <input type="hidden" name="revision_notes" value="">
                                                <input type="hidden" name="redirect_to" value="project-manager">
                                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-blue" title="Kembalikan untuk revisi">↩️ Minta Revisi</button>
                                            </form>
                                        <?php endif; ?>

                                        <!-- Replay / Preview Boss Slash Demo button -->
                                        <form method="post" style="display:inline;">
                                            <input type="hidden" name="sgd_action" value="sgd_preview_boss_raid">
                                            <input type="hidden" name="task_id" value="<?php echo (int) $tk->id; ?>">
                                            <input type="hidden" name="project_id" value="<?php echo (int) $sp->id; ?>">
                                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-blue" title="Lihat animasi 16-bit tim mengepung &amp; menebas Boss">
                                                🎬 Preview Slash
                                            </button>
                                        </form>

                                        <!-- Preview Boss Counter-Attack (Deadline Penalty) Demo button -->
                                        <form method="post" style="display:inline;">
                                            <input type="hidden" name="sgd_action" value="sgd_preview_boss_attack">
                                            <input type="hidden" name="task_id" value="<?php echo (int) $tk->id; ?>">
                                            <input type="hidden" name="project_id" value="<?php echo (int) $sp->id; ?>">
                                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-red" title="Lihat animasi 16-bit Boss Proyek menyerang avatar Anda (penalti deadline)">
                                                👹 Boss Attack
                                            </button>
                                        </form>

                                        <?php if ( $sp_can_manage ): ?>
                                            <form method="post" style="display:inline;" onsubmit="return confirm('Hapus tugas \'<?php echo esc_js( $tk->title ); ?>\' dari proyek ini?');">
                                                <input type="hidden" name="sgd_action" value="sgd_delete_quest_task">
                                                <input type="hidden" name="task_id" value="<?php echo (int) $tk->id; ?>">
                                                <input type="hidden" name="project_id" value="<?php echo (int) $sp->id; ?>">
                                                <input type="hidden" name="redirect_to" value="project-manager">
                                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-red" title="Hapus tugas proyek">🗑️</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <!-- ============================================================ -->
    <!-- ALL PROJECTS ROSTER GRID                                     -->
    <!-- ============================================================ -->
    <section class="sgd-pm-roster-section">
        <div class="sgd-pm-roster-head">
            <h3>🏘️ Semua Proyek di Peta (<?php echo $total_projects; ?>)</h3>
            <?php if ( $can_manage_proj ): ?>
                <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-gold sgd-pm-open-create-trigger">➕ Tambah Proyek</button>
            <?php endif; ?>
        </div>

        <?php if ( empty( $projects ) ): ?>
            <div class="sgd-pm-empty-tasks">
                <div style="font-size:40px; margin-bottom:10px;">🗺️</div>
                <strong>Belum ada proyek terdaftar.</strong>
                <p>Koordinator atau Pimpinan dapat membuat proyek baru dengan mengisi Nama Proyek &amp; Alamat.</p>
            </div>
        <?php else: ?>
            <div class="sgd-pm-roster-grid">
                <?php foreach ( $projects as $p ):
                    $is_sel = ( $selected_proj && (int) $selected_proj->id === (int) $p->id );
                    $p_url  = add_query_arg( [ 'sgd_page' => 'project-manager', 'project_id' => $p->id ], home_url( '/' ) ) . '#sgd-pm-detail-section';
                ?>
                    <div class="sgd-pm-roster-card sgd-pm-open-project-modal <?php echo $is_sel ? 'is-selected' : ''; ?> <?php echo ! empty( $p->boss_defeated ) ? 'is-defeated' : ''; ?>"
                         role="button"
                         tabindex="0"
                         data-project-id="<?php echo (int) $p->id; ?>"
                         data-modal-tab="detail"
                         title="Klik untuk melihat detail<?php echo $can_manage_proj ? ' & mengedit' : ''; ?> proyek <?php echo esc_attr( $p->name ); ?>">
                        <div class="sgd-pm-roster-sprites">
                            <span title="<?php echo esc_attr( $p->building_meta['label'] ?? '' ); ?>">
                                <?php echo function_exists( 'sgd_render_rts_building_svg' ) ? sgd_render_rts_building_svg( $p->building_stage, 56 ) : ''; ?>
                            </span>
                            <span class="sgd-pm-roster-boss-mini" title="Boss: <?php echo esc_attr( $p->boss_meta['name'] ?? '' ); ?>">
                                <?php echo function_exists( 'sgd_render_project_boss_svg' ) ? sgd_render_project_boss_svg( $p->boss_style, 42 ) : ''; ?>
                            </span>
                        </div>
                        <div class="sgd-pm-roster-body">
                            <div class="sgd-pm-roster-top">
                                <span class="sgd-pm-roster-region">📍 <?php echo esc_html( $p->region_label ); ?></span>
                                <span class="sgd-pm-roster-pct"><?php echo (int) $p->progress_percent; ?>%</span>
                            </div>
                            <div class="sgd-pm-roster-name"><?php echo esc_html( $p->name ); ?></div>
                            <div class="sgd-pm-roster-addr"><?php echo esc_html( wp_trim_words( $p->address, 8 ) ); ?></div>
                            <div class="sgd-pm-roster-mgr">
                                💼 Manager: <strong><?php echo esc_html( $p->manager_name ?? 'Belum Ditugaskan' ); ?></strong>
                                <?php if ( (int) ( $p->manager_id ?? 0 ) === $current_user_id ): ?>
                                    <span class="sgd-pm-mine-mgr-tag">★ Proyek Anda</span>
                                <?php endif; ?>
                            </div>
                            <div class="sgd-pm-mini-hp-track">
                                <div class="sgd-pm-mini-hp-fill" style="width:<?php echo (int) $p->hp_percent; ?>%;"></div>
                            </div>
                            <div class="sgd-pm-roster-meta">
                                <span>❤️ <?php echo number_format( (int) $p->current_hp ); ?>/<?php echo number_format( (int) $p->max_hp ); ?> HP</span>
                                <span><?php echo esc_html( $p->building_meta['badge'] ?? '' ); ?></span>
                            </div>
                            <div class="sgd-pm-roster-actions">
                                <button type="button" class="sgd-pm-card-action-btn sgd-pm-open-project-modal" data-project-id="<?php echo (int) $p->id; ?>" data-modal-tab="detail">
                                    🔍 Detail
                                </button>
                                <?php if ( $can_manage_proj ): ?>
                                    <button type="button" class="sgd-pm-card-action-btn is-edit sgd-pm-open-project-modal" data-project-id="<?php echo (int) $p->id; ?>" data-modal-tab="edit">
                                        ✏️ Edit
                                    </button>
                                <?php endif; ?>
                                <a href="<?php echo esc_url( $p_url ); ?>" class="sgd-pm-card-action-btn is-focus" onclick="event.stopPropagation();">
                                    📌 Papan
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

</div>

<!-- ============================================================ -->
<!-- MODAL: CREATE NEW PROJECT (COORDINATOR & PIMPINAN ONLY)      -->
<!-- ============================================================ -->
<?php if ( $can_manage_proj ): ?>
    <div class="sgd-modal-backdrop" id="sgd-pm-create-modal">
        <div class="sgd-modal-box" style="max-width:580px;">
            <div class="sgd-modal-header">
                <h3 class="sgd-modal-title">🏗️ Buat Proyek Baru di Peta</h3>
                <button type="button" class="sgd-modal-close sgd-pm-modal-close">&times;</button>
            </div>
            <form method="post">
                <input type="hidden" name="sgd_action" value="sgd_create_project">
                <div class="sgd-modal-body">
                    <div class="sgd-form-group">
                        <label class="sgd-form-label">Nama Proyek *</label>
                        <input type="text" name="project_name" class="sgd-form-input" placeholder="Contoh: Gedung Perkantoran Sunggiardi Construction (SGD) Semarang" required maxlength="255">
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label">💼 Tugaskan Manager Proyek (Khusus Direktur) *</label>
                        <select name="manager_id" class="sgd-form-select">
                            <option value="0">— Belum Ditugaskan —</option>
                            <?php foreach ( $manager_users as $mu ): ?>
                                <option value="<?php echo (int) $mu->ID; ?>" <?php selected( $mu->user_login, 'manager' ); ?>>
                                    💼 <?php echo esc_html( $mu->display_name . ' (@' . $mu->user_login . ')' ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small style="color:var(--sgd-text-muted); font-size:11px; display:block; margin-top:4px;">
                            ℹ️ Manager yang ditugaskan berhak menambah/menghapus anggota tim, mengakses papan Kanban proyek, menambah/menghapus tugas, dan menyetujui (approve) tugas proyek ini.
                        </small>
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label">Alamat Proyek (untuk posisi otomatis di Peta) *</label>
                        <div style="display:flex; gap:8px; align-items:flex-start;">
                            <textarea name="project_address" id="sgd-pm-create-address" rows="2" class="sgd-form-textarea" placeholder="Contoh: Jl. Pemuda No. 118, Semarang, Jawa Tengah" required style="flex:1;"></textarea>
                            <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" id="sgd-pm-geocode-create-btn" title="Cari koordinat otomatis dari alamat">📍 Cek Peta</button>
                        </div>
                        <small id="sgd-pm-create-geo-status" style="color:var(--sgd-text-muted); font-size:11px; display:block; margin-top:4px;">
                            ℹ️ Sistem otomatis menempatkan proyek sesuai kota/kecamatan di alamat (Jakarta, Bandung, Surabaya, Bali, Medan, dll).
                        </small>
                    </div>

                    <div class="sgd-pm-form-row-2">
                        <div class="sgd-form-group">
                            <label class="sgd-form-label">Latitude (Opsional / Otomatis)</label>
                            <input type="text" name="project_lat" id="sgd-pm-create-lat" class="sgd-form-input" placeholder="Otomatis dari alamat">
                        </div>
                        <div class="sgd-form-group">
                            <label class="sgd-form-label">Longitude (Opsional / Otomatis)</label>
                            <input type="text" name="project_lng" id="sgd-pm-create-lng" class="sgd-form-input" placeholder="Otomatis dari alamat">
                        </div>
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label">👹 Pilih Avatar Boss 16-Bit (Chrono Trigger Style)</label>
                        <div class="sgd-pm-boss-picker">
                            <?php $bi = 0; foreach ( $boss_options as $bkey => $bopt ): ?>
                                <label class="sgd-pm-boss-choice <?php echo $bi === 0 ? 'is-selected' : ''; ?>">
                                    <input type="radio" name="boss_style" value="<?php echo esc_attr( $bkey ); ?>" <?php checked( $bi === 0 ); ?>>
                                    <span class="sgd-pm-boss-choice-sprite">
                                        <?php echo function_exists( 'sgd_render_project_boss_svg' ) ? sgd_render_project_boss_svg( $bkey, 58 ) : ''; ?>
                                    </span>
                                    <strong><?php echo esc_html( $bopt['name'] ); ?></strong>
                                    <small><?php echo esc_html( $bopt['title'] ); ?></small>
                                </label>
                            <?php $bi++; endforeach; ?>
                        </div>
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label">Deskripsi Proyek (Opsional)</label>
                        <textarea name="project_description" rows="2" class="sgd-form-textarea" placeholder="Lingkup pekerjaan konstruksi, target, atau catatan proyek..."></textarea>
                    </div>

                    <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:16px;">
                        <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue sgd-pm-modal-close">Batal</button>
                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-gold">🏗️ Buat Proyek &amp; Pasang di Peta</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

<?php endif; ?>

<!-- ============================================================ -->
<!-- UNIFIED INTERACTIVE PROJECT DETAIL & EDIT MODAL (ANY PROJECT) -->
<!-- ============================================================ -->
<div class="sgd-modal-backdrop" id="sgd-pm-detail-modal" data-can-manage="<?php echo $can_manage_proj ? '1' : '0'; ?>">
    <div class="sgd-modal-box sgd-pm-dmodal-box" style="max-width:740px;">
        <div class="sgd-modal-header">
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; min-width:0;">
                <h3 class="sgd-modal-title" id="sgd-pm-dmodal-title" style="margin:0;">🏗️ Detail Proyek</h3>
                <span class="sgd-pm-dmodal-region" id="sgd-pm-dmodal-region">📍 Indonesia</span>
            </div>
            <button type="button" class="sgd-modal-close sgd-pm-modal-close">&times;</button>
        </div>

        <!-- Tab Switcher: Detail & Tugas | Edit Proyek -->
        <div class="sgd-pm-dmodal-tabs">
            <button type="button" class="sgd-pm-dmodal-tab active" data-dmodal-tab="detail">🔍 Detail &amp; Tugas</button>
            <button type="button" class="sgd-pm-dmodal-tab" data-dmodal-tab="edit">
                ✏️ Edit Proyek <?php echo $can_manage_proj ? '' : '🔒'; ?>
            </button>
        </div>

        <!-- TAB 1: PROJECT DETAIL & TASKS -->
        <div class="sgd-modal-body sgd-pm-dmodal-pane active" id="sgd-pm-dmodal-pane-detail">
            <div class="sgd-pm-dmodal-hero">
                <div class="sgd-pm-dmodal-sprites">
                    <div class="sgd-pm-dmodal-sprite-box">
                        <span class="sgd-pm-dmodal-sprite-lbl">👹 BOSS 16-BIT</span>
                        <div id="sgd-pm-dmodal-boss-svg"></div>
                        <strong id="sgd-pm-dmodal-boss-name">Boss</strong>
                    </div>
                    <div class="sgd-pm-dmodal-sprite-box">
                        <span class="sgd-pm-dmodal-sprite-lbl">🏗️ KONSTRUKSI RTS</span>
                        <div id="sgd-pm-dmodal-bldg-svg"></div>
                        <strong id="sgd-pm-dmodal-stage-lbl">Perancah</strong>
                    </div>
                </div>
                <div class="sgd-pm-dmodal-info">
                    <div class="sgd-pm-dmodal-addr" id="sgd-pm-dmodal-address">Alamat proyek</div>
                    <div class="sgd-pm-dmodal-coords" id="sgd-pm-dmodal-coords"></div>
                    <div class="sgd-pm-dmodal-mgr-line" id="sgd-pm-dmodal-mgr-line"></div>
                    <p class="sgd-pm-dmodal-desc" id="sgd-pm-dmodal-desc"></p>

                    <div class="sgd-pm-dmodal-hp-wrap">
                        <div class="sgd-pm-dmodal-hp-row">
                            <span>❤️ BOSS HP</span>
                            <strong id="sgd-pm-dmodal-hp-text">0 / 0 HP</strong>
                        </div>
                        <div class="sgd-pm-hp-track">
                            <div class="sgd-pm-hp-fill" id="sgd-pm-dmodal-hp-fill" style="width:100%;"></div>
                        </div>
                        <div class="sgd-pm-dmodal-hp-meta">
                            <span id="sgd-pm-dmodal-progress-text">0% selesai</span>
                            <span id="sgd-pm-dmodal-tasks-count">0 tugas</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="sgd-pm-dmodal-team-box" id="sgd-pm-dmodal-team-box"></div>

            <div class="sgd-pm-dmodal-tasks-head">
                <strong>📋 Daftar Tugas Proyek</strong>
                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                    <a href="#" class="sgd-btn sgd-btn-sm sgd-btn-blue" id="sgd-pm-dmodal-board-link">📌 Fokus di Papan Utama</a>
                    <a href="#" class="sgd-btn sgd-btn-sm sgd-btn-green" id="sgd-pm-dmodal-kanban-link">🎯 Buka Kanban</a>
                    <?php if ( $can_manage_proj ): ?>
                        <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-gold" id="sgd-pm-dmodal-goto-edit">✏️ Edit Proyek</button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="sgd-pm-dmodal-task-list" id="sgd-pm-dmodal-task-list"></div>
        </div>

        <!-- TAB 2: EDIT PROJECT -->
        <div class="sgd-modal-body sgd-pm-dmodal-pane" id="sgd-pm-dmodal-pane-edit">
            <?php if ( ! $can_manage_proj ): ?>
                <div class="sgd-pm-empty-tasks" style="margin:12px 0;">
                    <div style="font-size:32px; margin-bottom:8px;">🔒</div>
                    <strong>Akses Edit Proyek Khusus Direktur</strong>
                    <p>Hanya pengguna peran <strong>Direktur</strong> (atau Admin) yang dapat membuat, mengedit, atau menghapus proyek. Peran <strong>Manager</strong> dapat menambahkan &amp; mengelola tugas proyek, sedangkan <strong>Teknisi</strong> mengeksekusi tugas &amp; menebas Boss.</p>
                </div>
            <?php else: ?>
                <form method="post" id="sgd-pm-dmodal-edit-form">
                    <input type="hidden" name="sgd_action" value="sgd_update_project">
                    <input type="hidden" name="project_id" id="sgd-pm-edit-id" value="0">

                    <div class="sgd-form-group">
                        <label class="sgd-form-label">Nama Proyek *</label>
                        <input type="text" name="project_name" id="sgd-pm-edit-name" class="sgd-form-input" required maxlength="255">
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label">💼 Manager Proyek Ditugaskan (Khusus Direktur)</label>
                        <select name="manager_id" id="sgd-pm-edit-manager" class="sgd-form-select">
                            <option value="0">— Belum Ditugaskan —</option>
                            <?php foreach ( $manager_users as $mu ): ?>
                                <option value="<?php echo (int) $mu->ID; ?>">
                                    💼 <?php echo esc_html( $mu->display_name . ' (@' . $mu->user_login . ')' ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label">Alamat Proyek *</label>
                        <div style="display:flex; gap:8px; align-items:flex-start;">
                            <textarea name="project_address" id="sgd-pm-edit-address" rows="2" class="sgd-form-textarea" required style="flex:1;"></textarea>
                            <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" id="sgd-pm-geocode-edit-btn" title="Cari koordinat baru dari alamat">📍 Cek Peta</button>
                        </div>
                        <small id="sgd-pm-edit-geo-status" style="color:#93c5fd; font-size:11px; display:block; margin-top:4px;">
                            ℹ️ Ubah alamat dan kosongkan Lat/Lng (atau klik Cek Peta) untuk memindahkan posisi proyek di peta otomatis.
                        </small>
                    </div>

                    <div class="sgd-pm-form-row-2">
                        <div class="sgd-form-group">
                            <label class="sgd-form-label">Latitude</label>
                            <input type="text" name="project_lat" id="sgd-pm-edit-lat" class="sgd-form-input" placeholder="Otomatis dari alamat">
                        </div>
                        <div class="sgd-form-group">
                            <label class="sgd-form-label">Longitude</label>
                            <input type="text" name="project_lng" id="sgd-pm-edit-lng" class="sgd-form-input" placeholder="Otomatis dari alamat">
                        </div>
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label">👹 Avatar Boss 16-Bit (Chrono Trigger Style)</label>
                        <div class="sgd-pm-boss-picker" id="sgd-pm-edit-boss-picker">
                            <?php foreach ( $boss_options as $bkey => $bopt ): ?>
                                <label class="sgd-pm-boss-choice" data-boss-key="<?php echo esc_attr( $bkey ); ?>">
                                    <input type="radio" name="boss_style" value="<?php echo esc_attr( $bkey ); ?>">
                                    <span class="sgd-pm-boss-choice-sprite">
                                        <?php echo function_exists( 'sgd_render_project_boss_svg' ) ? sgd_render_project_boss_svg( $bkey, 52 ) : ''; ?>
                                    </span>
                                    <strong><?php echo esc_html( $bopt['name'] ); ?></strong>
                                    <small><?php echo esc_html( $bopt['title'] ); ?></small>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label">Deskripsi Proyek</label>
                        <textarea name="project_description" id="sgd-pm-edit-desc" rows="2" class="sgd-form-textarea"></textarea>
                    </div>

                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-top:16px;">
                        <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-red" id="sgd-pm-edit-delete-trigger">🗑️ Hapus Proyek</button>
                        <div style="display:flex; gap:8px;">
                            <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue sgd-pm-modal-close">Batal</button>
                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-gold">💾 Simpan Perubahan</button>
                        </div>
                    </div>
                </form>

                <form method="post" id="sgd-pm-dmodal-delete-form" style="display:none;">
                    <input type="hidden" name="sgd_action" value="sgd_delete_project">
                    <input type="hidden" name="project_id" id="sgd-pm-delete-id" value="0">
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- MODAL: FINISH TASK & SLASH BOSS                              -->
<!-- ============================================================ -->
<div class="sgd-modal-backdrop" id="sgd-pm-attack-modal">
    <div class="sgd-modal-box" style="max-width:520px;">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title">
                <?php echo $is_teknisi_view ? '📤 Kirim Bukti Kerja Selesai (Approval Manager)' : '⚔️ Selesaikan Tugas &amp; Tebas Boss Proyek!'; ?>
            </h3>
            <button type="button" class="sgd-modal-close sgd-pm-modal-close">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="sgd_action" value="sgd_finish_project_task">
            <input type="hidden" name="task_id" id="sgd-pm-atk-task-id" value="0">
            <input type="hidden" name="project_id" id="sgd-pm-atk-project-id" value="0">
            <div class="sgd-modal-body">
                <div class="sgd-submit-summary-card">
                    <div style="font-size:11px; font-weight:800; color:var(--sgd-amber); letter-spacing:0.6px;">TARGET BOSS PROYEK:</div>
                    <div id="sgd-pm-atk-boss-name" style="font-size:15px; font-weight:800; margin-top:2px;">Nama Proyek</div>
                    <div id="sgd-pm-atk-task-title" style="font-size:13px; color:var(--sgd-text-muted); margin-top:4px;">Judul Tugas</div>
                    <div style="margin-top:8px; font-size:12px; font-weight:800; color:#dc2626;">
                        💥 Serangan ini akan mengurangi HP Boss sebesar <span id="sgd-pm-atk-dmg">-100 HP</span>!
                    </div>
                </div>

                <?php if ( $is_teknisi_view ): ?>
                    <div class="sgd-pm-proof-notice">
                        🛡️ <strong>Alur Approval Teknisi → Manager:</strong> Bukti foto pekerjaan Anda akan dikirim ke <strong>Manager Proyek</strong>. Tugas baru dinyatakan <em>Selesai</em> dan hadiah XP/Diamonds diberikan setelah Manager menyetujui bukti Anda.
                    </div>
                <?php endif; ?>

                <div class="sgd-form-group" style="margin-top:12px;">
                    <label class="sgd-form-label" for="sgd-pm-atk-photo">
                        📷 Foto Bukti Pekerjaan Selesai <?php echo $is_teknisi_view ? '<span style="color:#dc2626;">* (Wajib untuk Teknisi)</span>' : '(Opsional)'; ?>
                    </label>
                    <input type="file" name="evidence_photo" id="sgd-pm-atk-photo" accept="image/*" class="sgd-form-input" <?php echo $is_teknisi_view ? 'required' : ''; ?>>
                    <div class="sgd-pm-atk-preview-wrap" id="sgd-pm-atk-preview-wrap" style="display:none;">
                        <img id="sgd-pm-atk-photo-preview" alt="Preview foto bukti pekerjaan">
                    </div>
                </div>

                <div class="sgd-form-group">
                    <label class="sgd-form-label">📝 Catatan Hasil Pekerjaan <?php echo $is_teknisi_view ? '(Dianjurkan)' : '(Opsional)'; ?></label>
                    <textarea name="submission_notes" rows="2" class="sgd-form-textarea" placeholder="Contoh: Pemasangan panel selesai, uji beban normal, area bersih..."></textarea>
                </div>

                <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:16px;">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue sgd-pm-modal-close">Batal</button>
                    <button type="submit" class="sgd-btn sgd-btn-gold">
                        <?php echo $is_teknisi_view ? '📤 Kirim Bukti ke Manager &amp; Tebas Boss!' : '⚔️ Selesaikan &amp; Tebas Boss!'; ?>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Project Map Data & Shared 16-Bit Sprite Bank -->
<script id="sgd-pm-sprite-bank" type="application/json"><?php echo wp_json_encode( $sprite_bank_json ); ?></script>
<script id="sgd-pm-map-data" type="application/json"><?php echo wp_json_encode( $map_projects_json ); ?></script>
