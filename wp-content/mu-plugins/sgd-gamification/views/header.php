<?php
if ( ! defined( 'ABSPATH' ) ) exit;

$current_user = wp_get_current_user();
$is_logged_in = is_user_logged_in();
$user_id = $current_user->ID;
$user_diamonds = sgd_get_diamonds( $user_id );
$is_admin = current_user_can( 'administrator' );
$user_role_tier = ( $is_logged_in && function_exists( 'sgd_get_user_role_tier' ) ) ? sgd_get_user_role_tier( $user_id ) : 'teknisi';
$is_teknisi_nav = ( $is_logged_in && $user_role_tier === 'teknisi' );
$default_tab = $is_logged_in ? ( $is_teknisi_nav ? 'task' : 'daily' ) : 'home';
$active_tab = sanitize_text_field( $_GET['sgd_page'] ?? $default_tab );
if ( $active_tab === 'hari-ini' ) $active_tab = 'home';
$active_theme = function_exists( 'sgd_get_current_theme' ) ? sgd_get_current_theme() : 'sgd';
if ( $active_theme === 'wow' ) $active_theme = 'sgd';
$op_lens = function_exists( 'sgd_get_user_operational_lens' ) ? sgd_get_user_operational_lens( $user_id ) : 'technician';
$op_lens_meta = function_exists( 'sgd_get_operational_lens_meta' ) ? sgd_get_operational_lens_meta( $op_lens ) : [ 'badge' => 'Teknisi' ];

global $wpdb;
$table_tasks = $wpdb->prefix . 'sgd_tasks';
$table_quest_tasks = $wpdb->prefix . 'sgd_quest_tasks';
$today_hdr = current_time( 'Y-m-d' );
if ( $is_admin ) {
    $daily_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table_tasks WHERE type = 'daily' AND status != 'completed'" );
    $assigned_kanban_daily_count = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM $table_quest_tasks WHERE column_name NOT IN ('Selesai', 'Batal') AND (scheduled_date IS NULL OR scheduled_date = '0000-00-00' OR scheduled_date <= %s)",
        $today_hdr
    ) );
} else {
    $daily_count = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM $table_tasks WHERE type = 'daily' AND status != 'completed' AND (assigned_to = 0 OR assigned_to = %d) AND (scheduled_date IS NULL OR scheduled_date = '0000-00-00' OR scheduled_date <= %s)",
        $user_id, $today_hdr
    ) );
    $assigned_kanban_daily_count = $user_id ? (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM $table_quest_tasks WHERE column_name NOT IN ('Selesai', 'Batal') AND FIND_IN_SET(%d, assigned_members) AND (scheduled_date IS NULL OR scheduled_date = '0000-00-00' OR scheduled_date <= %s)",
        $user_id, $today_hdr
    ) ) : 0;
}
$daily_total_badge = $daily_count + $assigned_kanban_daily_count;
$urgent_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table_tasks WHERE type = 'urgent' AND status != 'completed'" );
$sos_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table_tasks WHERE help_status = 'requested'" );
$pending_orders_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sgd_redemptions WHERE status = 'pending'" );
$submitted_kanban_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table_quest_tasks WHERE column_name = 'Submitted' AND work_verified = 0" );
$blocked_kanban_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table_quest_tasks WHERE column_name = 'Blocked' OR is_blocked = 1" );
$table_projects_hdr = $wpdb->prefix . 'sgd_projects';
$projects_count_hdr = ( $wpdb->get_var( "SHOW TABLES LIKE '$table_projects_hdr'" ) === $table_projects_hdr )
    ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table_projects_hdr" )
    : 0;
$todo_counts_hdr = function_exists( 'sgd_get_todo_list_counts' ) ? sgd_get_todo_list_counts() : [ 'open' => 0, 'sos' => 0 ];
$my_task_counts_hdr = ( $is_logged_in && function_exists( 'sgd_get_user_assigned_todo_counts' ) )
    ? sgd_get_user_assigned_todo_counts( $user_id )
    : [ 'open' => 0, 'overdue' => 0, 'total' => 0 ];
$can_manage_guilds_hdr = ( $is_logged_in && function_exists( 'sgd_user_can_manage_guilds' ) )
    ? sgd_user_can_manage_guilds( $user_id )
    : false;
$can_access_guild_hdr = ( $is_logged_in && function_exists( 'sgd_user_can_access_guild_page' ) )
    ? sgd_user_can_access_guild_page( $user_id )
    : $can_manage_guilds_hdr;
$guilds_count_hdr = ( $can_manage_guilds_hdr && function_exists( 'sgd_get_guilds_count' ) )
    ? sgd_get_guilds_count()
    : ( ( $can_access_guild_hdr && function_exists( 'sgd_get_guilds_led_by_user' ) ) ? count( sgd_get_guilds_led_by_user( $user_id ) ) : 0 );

$flash = sgd_get_flash();
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo( 'charset' ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <?php
    $page_titles = [
        'sgd'         => 'Sunggiardi Construction (SGD) — Portal Operasional & Kinerja',
        'hearthstone' => 'SGD — Hearthstone Tavern Theme',
        'genshin'     => 'SGD — Teyvat Theme',
    ];
    $title_display = $page_titles[ $active_theme ] ?? $page_titles['sgd'];
    ?>
    <title><?php echo esc_html( $title_display ); ?></title>
    <script>
    (function(){
        try {
            var DEF_VER = 'sgd_bright_default_v2';
            var ver = localStorage.getItem('sgd_theme_v');
            var t = 'sgd';
            if (ver === DEF_VER) {
                var m = document.cookie.match(/(^|; )sgd_theme=([^;]+)/);
                var cTheme = m ? decodeURIComponent(m[2]) : null;
                var lTheme = localStorage.getItem('sgd_active_theme');
                t = lTheme || cTheme || '<?php echo esc_js( $active_theme ); ?>' || 'sgd';
            }
            if (t === 'wow') t = 'sgd';
            if (t !== 'sgd' && t !== 'genshin' && t !== 'hearthstone') t = 'sgd';
            document.documentElement.setAttribute('data-sgd-theme', t);
        } catch(e) {}
    })();
    </script>
    <link rel="stylesheet" href="<?php echo esc_url( SGD_PLUGIN_URL . '/assets/style.css' ); ?>?v=<?php echo time(); ?>">
    <?php wp_head(); ?>
</head>
<body class="sgd-wow-body sgd-body-theme sgd-theme-<?php echo esc_attr( $active_theme ); ?>">

<!-- TOP STATUS HUD BAR -->
<?php
$xp_data = sgd_get_user_xp_data( $user_id );
$user_hp_data = function_exists( 'sgd_get_user_hp_data' ) ? sgd_get_user_hp_data( $user_id ) : [ 'hp' => 100, 'max_hp' => 100, 'percent' => 100, 'status' => 'healthy', 'is_ko' => false ];
$manager_ko_alerts = ( $is_logged_in && function_exists( 'sgd_get_unread_manager_alerts' ) ) ? sgd_get_unread_manager_alerts( $user_id ) : [];
$user_login = $current_user ? $current_user->user_login : '';
$user_avatar = sgd_get_user_avatar( $user_id );
$job_class = sgd_get_user_job_class( $user_id );
$is_lvl30_plus = ( $xp_data['level'] >= 30 );
$lvl30_candidates = $is_admin ? sgd_get_level_30_candidates() : [];
$streak_info = sgd_get_user_streak( $user_id );
$mobile_admin_alert_count = ( $is_admin ? ( $sos_count + $pending_orders_count + count( $lvl30_candidates ) ) : 0 ) + count( $manager_ko_alerts );
?>
<header class="sgd-top-hud" id="sgd-top-hud">
    <div class="sgd-container">

        <!-- COMPACT MOBILE HUD BAR (<= 900px) -->
        <div class="sgd-hud-mobile-bar">
            <div class="sgd-hud-mobile-identity">
                <a href="<?php echo esc_url( sgd_get_portal_url( 'character' ) ); ?>" class="sgd-mobile-portrait <?php echo $is_lvl30_plus ? 'sgd-portrait-lvl30' : ''; ?>" title="Character Armory">
                    <span class="sgd-pixel-portrait-wrap"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $user_avatar, 30 ) : $user_avatar; ?></span>
                    <span class="sgd-mobile-level-badge <?php echo $is_lvl30_plus ? 'sgd-level-gold-crest' : ''; ?>"><?php echo (int) $xp_data['level']; ?></span>
                </a>
                <div class="sgd-mobile-hero-meta">
                    <div class="sgd-mobile-hero-name"><?php echo $is_logged_in ? esc_html( $current_user->display_name ) : 'Guest Wanderer'; ?></div>
                    <div class="sgd-mobile-xp-row" title="<?php echo number_format($xp_data['xp_in_level']); ?> / <?php echo number_format($xp_data['xp_needed']); ?> XP (<?php echo $xp_data['percent']; ?>%)">
                        <div class="sgd-mobile-xp-track">
                            <div class="sgd-mobile-xp-fill" style="width:<?php echo (int) $xp_data['percent']; ?>%;"></div>
                        </div>
                        <span class="sgd-mobile-xp-pct"><?php echo (int) $xp_data['percent']; ?>%</span>
                    </div>
                </div>
            </div>

            <div class="sgd-hud-mobile-quick">
                <?php if ( $is_logged_in ): ?>
                    <span class="sgd-mobile-stat-chip sgd-mobile-chip-hp is-<?php echo esc_attr( $user_hp_data['status'] ); ?>" title="Hero HP: <?php echo (int) $user_hp_data['hp']; ?> / <?php echo (int) $user_hp_data['max_hp']; ?> HP (Berkurang setiap hari tugas belum selesai sesuai Rank: F -5 s/d S -50 HP/hari)">
                        <span><?php echo $user_hp_data['is_ko'] ? '💀' : '❤️'; ?></span>
                        <span><?php echo (int) $user_hp_data['hp']; ?></span>
                    </span>
                <?php endif; ?>
                <a href="<?php echo esc_url( sgd_get_portal_url( 'shop' ) ); ?>" class="sgd-mobile-stat-chip sgd-mobile-chip-gem" title="Treasury Balance">
                    <span class="sgd-theme-text-wow">💎</span>
                    <span class="sgd-theme-text-genshin">✦</span>
                    <span class="sgd-theme-text-hearthstone">💠</span>
                    <span><?php echo number_format( $user_diamonds ); ?></span>
                </a>
                <a href="<?php echo esc_url( sgd_get_portal_url( 'daily' ) ); ?>" class="sgd-mobile-stat-chip sgd-mobile-chip-streak <?php echo ( $streak_info['current'] >= 5 ) ? 'sgd-streak-on-fire' : ''; ?>" title="Daily Quest Streak">
                    <span>🔥</span>
                    <span><?php echo (int) $streak_info['current']; ?>d</span>
                </a>
                <button type="button" class="sgd-mobile-hud-toggle" id="sgd-mobile-hud-toggle" aria-expanded="false" aria-controls="sgd-hud-drawer" title="Hero Stats, Realm, Sound & Demo Switcher">
                    <span class="sgd-mobile-toggle-icon" aria-hidden="true">☰</span>
                    <?php if ( $mobile_admin_alert_count > 0 ): ?>
                        <span class="sgd-mobile-toggle-dot"><?php echo (int) $mobile_admin_alert_count; ?></span>
                    <?php endif; ?>
                </button>
            </div>
        </div>

        <div class="sgd-hud-inner" id="sgd-hud-drawer">

            <!-- MOBILE BURGER NAVIGATION MENU (<= 900px ONLY) -->
            <div class="sgd-mobile-burger-menu" aria-label="Menu Navigasi Mobile">
                <div class="sgd-mobile-burger-heading">MENU CEPAT</div>
                <div class="sgd-mobile-burger-grid">
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'home' ) ); ?>" class="sgd-mobile-burger-link <?php echo ( $active_tab === 'home' ) ? 'active' : ''; ?>">
                        <span class="sgd-mb-ico">🌿</span>
                        <span class="sgd-mb-lbl">Hari Ini</span>
                    </a>
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'bounties' ) ); ?>" class="sgd-mobile-burger-link <?php echo ( $active_tab === 'bounties' ) ? 'active' : ''; ?>">
                        <span class="sgd-mb-ico">🤝</span>
                        <span class="sgd-mb-lbl">Bantuan Tim</span>
                    </a>
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'leaderboard' ) ); ?>" class="sgd-mobile-burger-link is-gold <?php echo ( $active_tab === 'leaderboard' ) ? 'active' : ''; ?>">
                        <span class="sgd-mb-ico">👑</span>
                        <span class="sgd-mb-lbl">Peringkat</span>
                    </a>
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'achievements' ) ); ?>" class="sgd-mobile-burger-link is-gold <?php echo ( $active_tab === 'achievements' ) ? 'active' : ''; ?>">
                        <span class="sgd-mb-ico">🏆</span>
                        <span class="sgd-mb-lbl">Pencapaian</span>
                    </a>
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'shop' ) ); ?>" class="sgd-mobile-burger-link is-gold <?php echo ( $active_tab === 'shop' ) ? 'active' : ''; ?>">
                        <span class="sgd-mb-ico">🎁</span>
                        <span class="sgd-mb-lbl">Rewards</span>
                    </a>
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'wheel' ) ); ?>" class="sgd-mobile-burger-link is-gold <?php echo ( $active_tab === 'wheel' ) ? 'active' : ''; ?>">
                        <span class="sgd-mb-ico">🎰</span>
                        <span class="sgd-mb-lbl">Bonus Harian</span>
                    </a>
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'character' ) ); ?>" class="sgd-mobile-burger-link <?php echo ( $active_tab === 'character' ) ? 'active' : ''; ?>">
                        <span class="sgd-mb-ico">🪪</span>
                        <span class="sgd-mb-lbl">Profil</span>
                    </a>
                </div>
            </div>

            <!-- Character Unit Frame -->
            <div class="sgd-unit-frame">
                <div class="sgd-portrait sgd-fancy-portrait <?php echo $is_lvl30_plus ? 'sgd-portrait-lvl30' : ''; ?>" title="<?php echo $is_logged_in ? 'Click to open Character Armory' : ''; ?>">
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'character' ) ); ?>" class="sgd-portrait-icon-link" style="text-decoration:none; display:flex; align-items:center; justify-content:center; width:100%; height:100%;" title="Buka Lembar Karakter (Armory)">
                        <span class="sgd-portrait-icon sgd-pixel-portrait-wrap"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $user_avatar, 42 ) : $user_avatar; ?></span>
                    </a>
                    <?php $avatar_change_locked = apply_filters( 'sgd_lock_avatar_change', true ); ?>
                    <?php if ( $is_logged_in && ! $avatar_change_locked ): ?>
                        <button type="button" class="sgd-avatar-modal-trigger" title="Change Hero Avatar">✎</button>
                    <?php endif; ?>
                    <span class="sgd-unit-level <?php echo $is_lvl30_plus ? 'sgd-level-gold-crest' : ''; ?>" title="Hero Level: <?php echo $xp_data['level']; ?><?php echo $is_lvl30_plus ? ' (Mythic Level 30+ Paragon!)' : ''; ?>">
                        <?php echo $xp_data['level']; ?>
                    </span>
                </div>
                <div class="sgd-unit-info">
                    <div class="sgd-unit-header-line">
                        <span class="sgd-unit-name">
                            <?php echo $is_logged_in ? esc_html( $current_user->display_name ) : 'Guest Wanderer'; ?>
                        </span>
                        <span class="sgd-job-class-pill <?php echo strtolower($job_class) === 'manager' ? 'sgd-job-class-manager' : 'sgd-job-class-staff'; ?>" title="Employee Job Class: <?php echo esc_attr( $job_class ); ?>">
                            <?php echo ( strtolower($job_class) === 'manager' ? '⭐ ' : '🎖️ ' ) . esc_html( $job_class ); ?>
                        </span>
                    </div>
                    <span class="sgd-unit-role" title="Squad: <?php echo esc_attr( $xp_data['faction'] ); ?>">
                        <?php if ( $is_logged_in ): ?>
                            <button type="button" class="sgd-title-badge-btn sgd-title-modal-trigger" title="Click to equip or customize your Hero Title">
                                👑 <?php echo esc_html( $xp_data['title'] ); ?> <span class="sgd-title-arrow">▾</span>
                            </button>
                        <?php else: ?>
                            <?php echo esc_html( $xp_data['title'] ); ?>
                        <?php endif; ?>
                        • <span style="color:#c69b3a;"><?php echo esc_html( $xp_data['faction'] ); ?></span>
                    </span>
                    <!-- USER HP BAR (DROPS IF TASK DEADLINE MISSED; 0 HP ALERTS MANAGER!) -->
                    <?php if ( $is_logged_in ): ?>
                        <div class="sgd-user-hp-hud is-<?php echo esc_attr( $user_hp_data['status'] ); ?>" title="HP Anda: <?php echo (int) $user_hp_data['hp']; ?> / <?php echo (int) $user_hp_data['max_hp']; ?> HP • Tugas yang belum dikerjakan/diselesaikan mengurangi HP setiap hari sesuai Rank (F: -5, E: -10, D: -15, C: -20, B: -30, A: -40, S: -50 HP/hari)!">
                            <div class="sgd-user-hp-track">
                                <div class="sgd-user-hp-fill" style="width:<?php echo (int) $user_hp_data['percent']; ?>%;"></div>
                            </div>
                            <div class="sgd-user-hp-text">
                                <span><?php echo $user_hp_data['is_ko'] ? '💀 KO!' : '❤️ HP'; ?></span>
                                <strong><?php echo (int) $user_hp_data['hp']; ?> / <?php echo (int) $user_hp_data['max_hp']; ?></strong>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- FANCY EMPLOYEE XP PROGRESS BAR -->
                    <div class="sgd-fancy-xp-wrap" title="Experience: <?php echo number_format($xp_data['total_xp']); ?> Total XP • <?php echo number_format($xp_data['xp_in_level']); ?> / <?php echo number_format($xp_data['xp_needed']); ?> XP (<?php echo $xp_data['percent']; ?>%) to Level <?php echo min(60, $xp_data['level'] + 1); ?>">
                        <div class="sgd-fancy-xp-bar">
                            <div class="sgd-fancy-xp-fill" style="width:<?php echo $xp_data['percent']; ?>%;">
                                <span class="sgd-fancy-xp-gloss"></span>
                                <span class="sgd-fancy-xp-light-sweep"></span>
                                <span class="sgd-fancy-xp-spark">
                                    <span class="sgd-spark-star">✦</span>
                                </span>
                            </div>
                        </div>
                        <div class="sgd-fancy-xp-text">
                            <span class="sgd-fancy-xp-lvl">👑 LVL <?php echo $xp_data['level']; ?></span>
                            <span class="sgd-fancy-xp-mid"><?php echo number_format($xp_data['xp_in_level']); ?> / <?php echo number_format($xp_data['xp_needed']); ?> XP <strong style="color:#ffd700;">(<?php echo $xp_data['percent']; ?>%)</strong></span>
                            <span class="sgd-fancy-xp-next">NEXT: LVL <?php echo min(60, $xp_data['level'] + 1); ?> ➔</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Diamond / Primogem / Mana Crystal Wallet Badge -->
            <div class="sgd-diamond-wallet" title="Your Total Treasury Balance">
                <span class="sgd-diamond-icon">
                    <span class="sgd-theme-text-wow">💎</span>
                    <span class="sgd-theme-text-genshin">✦</span>
                    <span class="sgd-theme-text-hearthstone">💠</span>
                </span>
                <div class="sgd-diamond-details">
                    <span class="sgd-diamond-label">
                        <span class="sgd-theme-text-wow">Total Diamonds</span>
                        <span class="sgd-theme-text-genshin">Primogems</span>
                        <span class="sgd-theme-text-hearthstone">Arcane Mana</span>
                    </span>
                    <span class="sgd-diamond-count">
                        <?php echo number_format( $user_diamonds ); ?> 
                        <span class="sgd-theme-text-wow">💎</span>
                        <span class="sgd-theme-text-genshin">✦</span>
                        <span class="sgd-theme-text-hearthstone">💠</span>
                    </span>
                </div>
            </div>

            <!-- Daily Quest Streak HUD Badge -->
            <a href="<?php echo esc_url( sgd_get_portal_url( 'daily' ) ); ?>" class="sgd-streak-hud-link" style="text-decoration:none;" title="Daily Streak: <?php echo $streak_info['current']; ?> Days. <?php echo $streak_info['is_active_today'] ? '✅ Completed for today!' : '⏳ Complete a daily task today to extend streak!'; ?>">
                <div class="sgd-streak-hud-badge <?php echo ( $streak_info['current'] >= 5 ) ? 'sgd-streak-on-fire' : ''; ?>">
                    <span class="sgd-streak-flame-icon">🔥</span>
                    <div class="sgd-streak-hud-details">
                        <span class="sgd-streak-hud-label">Daily Streak</span>
                        <span class="sgd-streak-hud-val">
                            <?php echo $streak_info['current']; ?> <?php echo $streak_info['current'] === 1 ? 'Day' : 'Days'; ?>
                            <?php if ( $streak_info['bonus_percent'] > 0 ): ?>
                                <span class="sgd-streak-bonus-pill">+<?php echo $streak_info['bonus_percent']; ?>% XP ⭐</span>
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
            </a>

            <!-- MANAGER / DIRECTOR LIVE USER KO (0 HP) ALERT BADGE -->
            <?php if ( ! empty( $manager_ko_alerts ) ): ?>
                <a href="#sgd-manager-ko-alerts" style="text-decoration:none;" title="Ada anggota tim dengan 0 HP (KO) karena deadline tugas terlewat!">
                    <div class="sgd-ko-hud-alert">
                        <span style="font-size:20px;">💀</span>
                        <div>
                            <div style="font-family:var(--font-pixel); font-size:7px; color:#fca5a5; letter-spacing:1px;">HP ZERO ALERT</div>
                            <div style="font-family:var(--font-pixel); font-size:10px; color:#fff; font-weight:bold;"><?php echo count( $manager_ko_alerts ); ?> ANGGOTA KO!</div>
                        </div>
                    </div>
                </a>
            <?php endif; ?>

            <!-- ADMIN LIVE SOS HELP BEACON ALERT (If any employee needs help) -->
            <?php if ( $is_admin && $sos_count > 0 ): ?>
                <a href="<?php echo esc_url( sgd_get_portal_url( 'admin' ) ); ?>" style="text-decoration:none;" title="Click to open SOS Help Dispatch Board">
                    <div class="sgd-sos-active-alert" style="background:radial-gradient(circle, #5e1616 0%, #290808 100%); border:2px solid #ff4444; border-radius:6px; padding:6px 14px; display:flex; align-items:center; gap:10px; animation:pulse-urgent 1.2s infinite; box-shadow:0 0 15px rgba(255,68,68,0.5);">
                        <span style="font-size:20px;">🚨</span>
                        <div>
                            <div style="font-family:var(--font-pixel); font-size:7px; color:#ff9999; letter-spacing:1px;">SOS ALERT</div>
                            <div style="font-family:var(--font-pixel); font-size:10px; color:#fff; font-weight:bold;"><?php echo $sos_count; ?> NEED HELP ➔</div>
                        </div>
                    </div>
                </a>
            <?php endif; ?>

            <!-- ADMIN CASH SHOP REDEMPTION ORDERS BADGE -->
            <?php if ( $is_admin && $pending_orders_count > 0 ): ?>
                <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'admin', 'tab' => 'orders' ], home_url( '/' ) ) ); ?>" style="text-decoration:none;" title="Click to review pending Cash Shop orders">
                    <div class="sgd-hud-orders-badge">
                        <span style="font-size:18px;">🎁</span>
                        <div>
                            <div class="sgd-hud-orders-label">SHOP ORDERS</div>
                            <div class="sgd-hud-orders-val"><?php echo $pending_orders_count; ?> PENDING ➔</div>
                        </div>
                    </div>
                </a>
            <?php endif; ?>

            <!-- Quick Character Switcher & Tools -->
            <div class="sgd-hud-actions">
                <!-- Theme Switcher (Bright SGD Corporate Identity default) -->
                <div class="sgd-theme-switcher-pill" id="sgd-theme-switcher" title="Pilih Tampilan Portal">
                    <span class="sgd-theme-switcher-tag">TEMA:</span>
                    <button type="button" class="sgd-theme-btn <?php echo ( $active_theme === 'sgd' ) ? 'active' : ''; ?>" data-theme="sgd" title="Identitas SGD — Bright Warm Ivory, Charcoal & Forest Green (Default)">
                        <span class="sgd-theme-icon">🌿</span>
                        <span class="sgd-theme-name">SGD</span>
                    </button>
                    <button type="button" class="sgd-theme-btn <?php echo ( $active_theme === 'genshin' ) ? 'active' : ''; ?>" data-theme="genshin" title="Genshin Theme">
                        <span class="sgd-theme-icon">✦</span>
                        <span class="sgd-theme-name">Genshin</span>
                    </button>
                    <button type="button" class="sgd-theme-btn <?php echo ( $active_theme === 'hearthstone' ) ? 'active' : ''; ?>" data-theme="hearthstone" title="Tavern Theme">
                        <span class="sgd-theme-icon">🎴</span>
                        <span class="sgd-theme-name">Tavern</span>
                    </button>
                </div>

                <div class="sgd-sound-ctrl-wrap">
                    <button type="button" class="sgd-sfx-btn" id="sgd-sfx-toggle" title="Click to mute/unmute, or adjust volume">
                        <span id="sgd-sfx-icon">🔊</span>
                        <span id="sgd-sfx-text">SFX: 70%</span>
                    </button>
                    <div class="sgd-sound-popover" id="sgd-sound-popover">
                        <div class="sgd-sound-popover-title">
                            <span>VOLUME CONTROL</span>
                            <span id="sgd-vol-display" style="color:var(--wow-gold-light);">70%</span>
                        </div>
                        <input type="range" id="sgd-volume-slider" min="0" max="100" value="70" class="sgd-range-input">
                        <div class="sgd-sound-presets">
                            <button type="button" class="sgd-sound-preset-btn" data-vol="0">🔇 Mute</button>
                            <button type="button" class="sgd-sound-preset-btn" data-vol="50">🔉 50%</button>
                            <button type="button" class="sgd-sound-preset-btn" data-vol="100">🔊 100%</button>
                        </div>
                    </div>
                </div>
                
                <?php if ( $is_admin && ! empty( $lvl30_candidates ) ): ?>
                    <!-- LEVEL 30 PROMOTION ALERT BEACON FOR ADMIN -->
                    <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'admin', 'admin_tab' => 'promotion' ], home_url( '/' ) ) ); ?>" class="sgd-lvl30-top-beacon" title="Evaluasi Promosi Karyawan Level 30">
                        <span class="sgd-lvl30-beacon-pulse"></span>
                        👑 <strong>PROMOSI LV.30:</strong> <?php echo count($lvl30_candidates); ?> Siap Evaluasi ➔
                    </a>
                <?php endif; ?>

                <div class="sgd-switch-pill" title="Ganti Peran Operasional (Sample Accounts)">
                    <span>PERAN:</span>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="sgd_action" value="sgd_switch_user">
                        <input type="hidden" name="target_user" value="direktur">
                        <button type="submit" class="sgd-switch-btn <?php echo ( $is_logged_in && $user_login === 'direktur' ) ? 'active' : ''; ?>" title="Direktur — Buat Proyek & Kelola Tugas (direktur / Direktur123!)">👑 Direktur</button>
                    </form>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="sgd_action" value="sgd_switch_user">
                        <input type="hidden" name="target_user" value="manager">
                        <button type="submit" class="sgd-switch-btn <?php echo ( $is_logged_in && $user_login === 'manager' ) ? 'active' : ''; ?>" title="Manager — Buat Tugas & Verifikasi (manager / Manager123!)">💼 Manager</button>
                    </form>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="sgd_action" value="sgd_switch_user">
                        <input type="hidden" name="target_user" value="teknisi">
                        <button type="submit" class="sgd-switch-btn <?php echo ( $is_logged_in && $user_login === 'teknisi' ) ? 'active' : ''; ?>" title="Teknisi — Eksekusi Lapangan & Boss Raid (teknisi / Teknisi123!)">🔧 Teknisi</button>
                    </form>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="sgd_action" value="sgd_switch_user">
                        <input type="hidden" name="target_user" value="admin">
                        <button type="submit" class="sgd-switch-btn <?php echo ( $is_admin ) ? 'active' : ''; ?>" title="Admin Sistem (admin / Admin123!)">🛡️ Admin</button>
                    </form>
                </div>

                <?php if ( $is_logged_in ): ?>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="sgd_action" value="sgd_logout">
                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-red" style="font-size:10px;">
                            <span class="sgd-theme-text-wow">Keluar</span>
                            <span class="sgd-theme-text-genshin">Waypoint (Keluar)</span>
                            <span class="sgd-theme-text-hearthstone">Leave Table (Keluar)</span>
                        </button>
                    </form>
                <?php else: ?>
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'login' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">Masuk</a>
                <?php endif; ?>
            </div>

        </div>
    </div>
</header>

<div class="sgd-container">

    <!-- Flash Notifications -->
    <?php if ( $flash ): ?>
        <div class="sgd-flash-banner sgd-flash-<?php echo esc_attr( $flash['type'] ); ?>">
            <?php 
            if ( $flash['type'] === 'celebration' ) echo '🎉 ';
            elseif ( $flash['type'] === 'error' ) echo '⚠️ ';
            else echo '⚔️ ';
            echo esc_html( $flash['msg'] ); 
            ?>
        </div>
    <?php endif; ?>

    <!-- SELF LOW HP / CRITICAL HP / KO WARNING & PRIORITY TASK REMINDER BANNER -->
    <?php
    $hp_status      = (string) ( $user_hp_data['status'] ?? 'healthy' );
    $show_hp_alert  = $is_logged_in && in_array( $hp_status, [ 'warning', 'critical', 'ko' ], true );
    if ( $show_hp_alert ):
        $hp_urgent_bundle = function_exists( 'sgd_get_user_urgent_hp_tasks' )
            ? sgd_get_user_urgent_hp_tasks( $user_id, 4 )
            : [ 'tasks' => [], 'total_unfinished' => 0, 'draining_count' => 0, 'total_daily_drain' => 0 ];
        $hp_urgent_tasks  = (array) ( $hp_urgent_bundle['tasks'] ?? [] );
        $hp_total_unfin   = (int) ( $hp_urgent_bundle['total_unfinished'] ?? 0 );
        $hp_draining_cnt  = (int) ( $hp_urgent_bundle['draining_count'] ?? 0 );
        $hp_daily_drain   = (int) ( $hp_urgent_bundle['total_daily_drain'] ?? 0 );
        $hp_cur           = (int) ( $user_hp_data['hp'] ?? 0 );
        $hp_max           = max( 1, (int) ( $user_hp_data['max_hp'] ?? 100 ) );
        $hp_pct           = (int) ( $user_hp_data['percent'] ?? 0 );
        $days_to_ko       = ( $hp_cur > 0 && $hp_daily_drain > 0 ) ? (int) ceil( $hp_cur / $hp_daily_drain ) : 0;
        $hp_rank_catalog  = function_exists( 'sgd_get_quest_ranks' ) ? sgd_get_quest_ranks() : [];
    ?>
        <div class="sgd-hp-alert-banner is-<?php echo esc_attr( $hp_status ); ?>" id="sgd-low-hp-warning-banner" role="alert">
            <div class="sgd-hp-alert-head">
                <div class="sgd-hp-alert-head-left">
                    <span class="sgd-hp-alert-icon">
                        <?php echo $hp_status === 'ko' ? '💀' : ( $hp_status === 'critical' ? '🚨' : '⚠️' ); ?>
                    </span>
                    <div class="sgd-hp-alert-copy">
                        <strong class="sgd-hp-alert-title">
                            <?php if ( $hp_status === 'ko' ): ?>
                                HP ANDA 0 / <?php echo $hp_max; ?> (KO)!
                            <?php elseif ( $hp_status === 'critical' ): ?>
                                BAHAYA! HP KRITIS (<?php echo $hp_cur; ?> / <?php echo $hp_max; ?> HP) — HAMPIR KO!
                            <?php else: ?>
                                PERINGATAN: HP ANDA RENDAH (<?php echo $hp_cur; ?> / <?php echo $hp_max; ?> HP)
                            <?php endif; ?>
                        </strong>
                        <span class="sgd-hp-alert-sub">
                            <?php if ( $hp_status === 'ko' ): ?>
                                HP Anda habis karena tugas belum diselesaikan. <strong>Manager Anda telah menerima notifikasi</strong> — segera selesaikan tugas di bawah atau minta Manager memulihkan HP Anda.
                            <?php elseif ( $hp_daily_drain > 0 ): ?>
                                Anda memiliki <strong><?php echo $hp_draining_cnt; ?> tugas aktif yang mengurangi -<?php echo $hp_daily_drain; ?> HP/hari</strong><?php echo $days_to_ko > 0 ? ' — HP bisa mencapai <strong>0 (KO) dalam ' . ( $days_to_ko === 1 ? '1 hari' : $days_to_ko . ' hari' ) . '</strong> jika tidak segera diselesaikan!' : '!'; ?>
                            <?php elseif ( $hp_total_unfin > 0 ): ?>
                                Segera selesaikan tugas prioritas Anda di bawah sebelum melewati batas waktu agar HP tidak turun hingga 0 (KO).
                            <?php else: ?>
                                HP Anda sedang rendah. Selesaikan tugas tepat waktu atau minta Manager memulihkan HP Anda jika perlu.
                            <?php endif; ?>
                        </span>
                    </div>
                </div>

                <div class="sgd-hp-alert-head-right">
                    <div class="sgd-hp-alert-meter" title="Sisa HP Anda: <?php echo $hp_cur; ?> / <?php echo $hp_max; ?> HP">
                        <div class="sgd-hp-alert-meter-track">
                            <div class="sgd-hp-alert-meter-fill" style="width:<?php echo $hp_pct; ?>%;"></div>
                        </div>
                        <span class="sgd-hp-alert-meter-lbl"><?php echo $hp_cur; ?>/<?php echo $hp_max; ?> HP</span>
                    </div>
                    <?php if ( ! empty( $hp_urgent_tasks ) ): ?>
                        <button type="button"
                                class="sgd-hp-alert-toggle-btn"
                                id="sgd-hp-alert-toggle-btn"
                                aria-expanded="true"
                                onclick="(function(btn){var body=document.getElementById('sgd-hp-alert-tasks');if(!body)return;var hidden=body.style.display==='none';body.style.display=hidden?'':'none';btn.setAttribute('aria-expanded',hidden?'true':'false');btn.textContent=hidden?'▾ Sembunyikan Tugas':'▸ Lihat <?php echo count( $hp_urgent_tasks ); ?> Tugas Cepat';})(this);">
                            ▾ Sembunyikan Tugas
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ( ! empty( $hp_urgent_tasks ) ): ?>
                <div class="sgd-hp-alert-tasks-wrap" id="sgd-hp-alert-tasks">
                    <div class="sgd-hp-alert-tasks-caption">
                        <span>⚡ Tugas yang perlu segera diselesaikan untuk menghentikan / mencegah pengurangan HP:</span>
                        <div class="sgd-hp-alert-quick-links">
                            <a href="<?php echo esc_url( sgd_get_portal_url( 'daily' ) ); ?>">📋 Semua Tugas (<?php echo $hp_total_unfin; ?>)</a>
                            <a href="<?php echo esc_url( sgd_get_portal_url( 'project-manager' ) ); ?>">🗺️ Peta Proyek</a>
                        </div>
                    </div>
                    <div class="sgd-hp-reminder-list">
                        <?php foreach ( $hp_urgent_tasks as $ut ):
                            $ut_rk      = $ut['quest_rank'] ?? 'F';
                            $ut_rk_meta = $hp_rank_catalog[ $ut_rk ] ?? [ 'icon' => '⚔️', 'color' => '#fbbf24' ];
                            $ut_is_dr   = ! empty( $ut['is_draining'] );
                        ?>
                            <a href="<?php echo esc_url( $ut['action_url'] ); ?>" class="sgd-hp-reminder-item <?php echo $ut_is_dr ? 'is-draining' : ''; ?>">
                                <div class="sgd-hp-reminder-main">
                                    <div class="sgd-hp-reminder-badges">
                                        <span class="sgd-hp-rem-rank" style="border-color:<?php echo esc_attr( $ut_rk_meta['color'] ); ?>; color:<?php echo esc_attr( $ut_rk_meta['color'] ); ?>;">
                                            <?php echo esc_html( ( $ut_rk_meta['icon'] ?? '⚔️' ) . ' Rank ' . $ut_rk ); ?>
                                        </span>
                                        <span class="sgd-hp-rem-drain <?php echo $ut_is_dr ? 'is-active' : ''; ?>">
                                            <?php echo $ut_is_dr ? '👹' : '💔'; ?> -<?php echo (int) $ut['daily_damage']; ?> HP/hari
                                        </span>
                                        <span class="sgd-hp-rem-status">
                                            <?php echo esc_html( $ut['status_label'] ); ?>
                                        </span>
                                    </div>
                                    <div class="sgd-hp-reminder-title">
                                        <?php echo esc_html( wp_html_excerpt( $ut['title'], 72, '…' ) ); ?>
                                    </div>
                                    <div class="sgd-hp-reminder-meta">
                                        🏢 <?php echo esc_html( wp_html_excerpt( $ut['context_name'], 36, '…' ) ); ?> • Status: <?php echo esc_html( $ut['column_name'] ); ?>
                                    </div>
                                </div>
                                <span class="sgd-hp-reminder-cta">
                                    ⚡ Kerjakan →
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="sgd-hp-alert-empty-cta">
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'daily' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-gold">📋 Cek Tugas Harian</a>
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'project-manager' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">🗺️ Buka Peta Proyek</a>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- MANAGER / DIRECTOR PERSISTENT KO (0 HP) ALERT BANNER -->
    <?php if ( ! empty( $manager_ko_alerts ) ): ?>
        <div class="sgd-mgr-ko-banner-stack" id="sgd-manager-ko-alerts">
            <?php foreach ( $manager_ko_alerts as $ka ): ?>
                <div class="sgd-mgr-ko-banner">
                    <div class="sgd-mgr-ko-left">
                        <span class="sgd-pixel-portrait-wrap">
                            <?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $ka->target_avatar ?? '⚔️', 36 ) : '💀'; ?>
                        </span>
                        <div>
                            <div class="sgd-mgr-ko-title">🚨 NOTIFIKASI MANAGER: <?php echo esc_html( $ka->title ); ?></div>
                            <div class="sgd-mgr-ko-msg"><?php echo esc_html( $ka->message ); ?></div>
                        </div>
                    </div>
                    <div class="sgd-mgr-ko-actions">
                        <form method="post" style="display:inline;">
                            <input type="hidden" name="sgd_action" value="sgd_revive_user_hp">
                            <input type="hidden" name="target_user_id" value="<?php echo (int) $ka->user_id; ?>">
                            <input type="hidden" name="alert_id" value="<?php echo (int) $ka->id; ?>">
                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">💊 Pulihkan HP (100%)</button>
                        </form>
                        <form method="post" style="display:inline;">
                            <input type="hidden" name="sgd_action" value="sgd_dismiss_manager_alert">
                            <input type="hidden" name="alert_id" value="<?php echo (int) $ka->id; ?>">
                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-blue" title="Tandai sudah dibaca">✓ Tutup</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Main Navigation Bar (Desktop top bar; Mobile sticky bottom app bar) -->
    <nav class="sgd-nav-tabs <?php echo $is_teknisi_nav ? 'sgd-nav-tabs-compact' : ''; ?>" aria-label="Main Navigation">
        <?php if ( ! $is_teknisi_nav ): ?>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'home' ) ); ?>" class="sgd-tab-btn <?php echo ( $active_tab === 'home' ) ? 'active' : ''; ?>">
                <span class="sgd-nav-ico">🌿</span><span class="sgd-nav-lbl">HARI INI</span>
            </a>
            <?php if ( false ): // Temporarily hidden: Kanban ?>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'quests' ) ); ?>" class="sgd-tab-btn <?php echo ( $active_tab === 'quests' ) ? 'active' : ''; ?>">
                <span class="sgd-nav-ico">🎯</span><span class="sgd-nav-lbl">KANBAN</span>
                <?php if ( $submitted_kanban_count > 0 || $blocked_kanban_count > 0 ): ?>
                    <span class="sgd-badge-count sgd-badge-amber"><?php echo (int) ( $submitted_kanban_count + $blocked_kanban_count ); ?></span>
                <?php endif; ?>
            </a>
            <?php endif; ?>
        <?php endif; ?>

        <a href="<?php echo esc_url( sgd_get_portal_url( 'task' ) ); ?>" class="sgd-tab-btn <?php echo ( $active_tab === 'task' || $active_tab === 'my-tasks' ) ? 'active' : ''; ?>">
            <span class="sgd-nav-ico">📌</span><span class="sgd-nav-lbl"><?php echo $is_teknisi_nav ? 'TUGAS' : 'TASK'; ?></span>
            <?php if ( ! empty( $my_task_counts_hdr['overdue'] ) ): ?>
                <span class="sgd-badge-count sgd-badge-red"><?php echo (int) $my_task_counts_hdr['open']; ?></span>
            <?php elseif ( ! empty( $my_task_counts_hdr['open'] ) ): ?>
                <span class="sgd-badge-count"><?php echo (int) $my_task_counts_hdr['open']; ?></span>
            <?php endif; ?>
        </a>

        <?php if ( ! $is_teknisi_nav ): ?>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'todo-list' ) ); ?>" class="sgd-tab-btn <?php echo ( $active_tab === 'todo-list' || $active_tab === 'todo' ) ? 'active' : ''; ?>">
                <span class="sgd-nav-ico">✅</span><span class="sgd-nav-lbl">TO DO LIST</span>
                <?php if ( ! empty( $todo_counts_hdr['sos'] ) ): ?>
                    <span class="sgd-badge-count sgd-badge-red">SOS: <?php echo (int) $todo_counts_hdr['sos']; ?></span>
                <?php elseif ( ! empty( $todo_counts_hdr['open'] ) ): ?>
                    <span class="sgd-badge-count"><?php echo (int) $todo_counts_hdr['open']; ?></span>
                <?php endif; ?>
            </a>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'project-manager' ) ); ?>" class="sgd-tab-btn <?php echo ( $active_tab === 'project-manager' || $active_tab === 'projects' ) ? 'active' : ''; ?>">
                <span class="sgd-nav-ico">🏗️</span><span class="sgd-nav-lbl">PROJECT</span>
                <?php if ( $projects_count_hdr > 0 ): ?>
                    <span class="sgd-badge-count"><?php echo (int) $projects_count_hdr; ?></span>
                <?php endif; ?>
            </a>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'daily' ) ); ?>" class="sgd-tab-btn <?php echo ( $active_tab === 'daily' ) ? 'active' : ''; ?>">
                <span class="sgd-nav-ico">📜</span><span class="sgd-nav-lbl">TUGAS HARIAN</span>
                <?php if ( $daily_total_badge > 0 ): ?>
                    <span class="sgd-badge-count"><?php echo $daily_total_badge; ?></span>
                <?php endif; ?>
            </a>
            <?php if ( false ): // Temporarily hidden: Laporan Harian ?>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'laporan-harian' ) ); ?>" class="sgd-tab-btn <?php echo ( $active_tab === 'laporan-harian' ) ? 'active' : ''; ?>">
                <span class="sgd-nav-ico">📋</span><span class="sgd-nav-lbl">LAPORAN HARIAN</span>
            </a>
            <?php endif; ?>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'urgent' ) ); ?>" class="sgd-tab-btn <?php echo ( $active_tab === 'urgent' ) ? 'active' : ''; ?>">
                <span class="sgd-nav-ico">⚡</span><span class="sgd-nav-lbl">KRITIS</span>
                <?php if ( $urgent_count > 0 ): ?>
                    <span class="sgd-badge-count sgd-badge-red"><?php echo $urgent_count; ?></span>
                <?php endif; ?>
            </a>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'bounties' ) ); ?>" class="sgd-tab-btn <?php echo ( $active_tab === 'bounties' ) ? 'active' : ''; ?>">
                <span class="sgd-nav-ico">🤝</span><span class="sgd-nav-lbl">BANTUAN TIM</span>
            </a>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'leaderboard' ) ); ?>" class="sgd-tab-btn sgd-tab-gold <?php echo ( $active_tab === 'leaderboard' ) ? 'active' : ''; ?>">
                <span class="sgd-nav-ico">👑</span><span class="sgd-nav-lbl">PERINGKAT</span>
            </a>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'achievements' ) ); ?>" class="sgd-tab-btn sgd-tab-gold <?php echo ( $active_tab === 'achievements' ) ? 'active' : ''; ?>">
                <span class="sgd-nav-ico">🏆</span><span class="sgd-nav-lbl">PENCAPAIAN</span>
            </a>
        <?php endif; ?>

        <a href="<?php echo esc_url( sgd_get_portal_url( 'shop' ) ); ?>" class="sgd-tab-btn sgd-tab-gold <?php echo ( $active_tab === 'shop' ) ? 'active' : ''; ?>">
            <span class="sgd-nav-ico">🎁</span><span class="sgd-nav-lbl">REWARDS</span>
        </a>
        <a href="<?php echo esc_url( sgd_get_portal_url( 'character' ) ); ?>" class="sgd-tab-btn <?php echo ( $active_tab === 'character' ) ? 'active' : ''; ?>">
            <span class="sgd-nav-ico">🪪</span><span class="sgd-nav-lbl">PROFIL</span>
        </a>

        <?php if ( ! $is_teknisi_nav ): ?>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'wheel' ) ); ?>" class="sgd-tab-btn sgd-tab-gold <?php echo ( $active_tab === 'wheel' ) ? 'active' : ''; ?>">
                <span class="sgd-nav-ico">🎰</span><span class="sgd-nav-lbl">BONUS</span>
            </a>
        <?php endif; ?>

        <?php if ( $can_access_guild_hdr ): ?>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'guild' ) ); ?>" class="sgd-tab-btn <?php echo ( $active_tab === 'guild' || $active_tab === 'guilds' ) ? 'active' : ''; ?>">
                <span class="sgd-nav-ico">🛡️</span><span class="sgd-nav-lbl">GUILD</span>
                <?php if ( $guilds_count_hdr > 0 ): ?>
                    <span class="sgd-badge-count"><?php echo (int) $guilds_count_hdr; ?></span>
                <?php endif; ?>
            </a>
        <?php endif; ?>
        <?php if ( $is_admin ): ?>
            <a href="<?php echo esc_url( sgd_get_portal_url( 'admin' ) ); ?>" class="sgd-tab-btn <?php echo ( $active_tab === 'admin' ) ? 'active' : ''; ?>">
                <span class="sgd-nav-ico">🛡️</span><span class="sgd-nav-lbl">ADMIN</span>
                <?php if ( $sos_count > 0 ): ?>
                    <span class="sgd-badge-count sgd-badge-red">SOS: <?php echo $sos_count; ?></span>
                <?php endif; ?>
            </a>
        <?php endif; ?>

        <!-- MOBILE STICKY BOTTOM BAR BURGER MENU BUTTON (<= 768px ONLY) -->
        <button type="button"
                class="sgd-tab-btn sgd-bottom-burger-btn"
                id="sgd-bottom-burger-toggle"
                aria-expanded="false"
                aria-controls="sgd-hud-drawer"
                title="Menu Cepat &amp; Profil">
            <span class="sgd-nav-ico sgd-mobile-toggle-icon" aria-hidden="true">☰</span>
            <span class="sgd-nav-lbl">MENU</span>
            <?php if ( $mobile_admin_alert_count > 0 ): ?>
                <span class="sgd-badge-count sgd-badge-red"><?php echo (int) $mobile_admin_alert_count; ?></span>
            <?php endif; ?>
        </button>
    </nav>

    <!-- HERO TITLE ARMORY MODAL -->
    <?php if ( $is_logged_in ): ?>
        <div class="sgd-modal-backdrop" id="sgd-title-modal">
            <div class="sgd-modal-box" style="max-width:480px;">
                <div class="sgd-modal-header">
                    <h3 class="sgd-modal-title">👑 Hero Title Armory</h3>
                    <button type="button" class="sgd-modal-close" id="sgd-title-modal-close">&times;</button>
                </div>
                <form method="post">
                    <input type="hidden" name="sgd_action" value="sgd_change_title">
                    <div class="sgd-modal-body">
                        <p style="font-size:13px; color:#c8d1e0; line-height:1.5; margin-bottom:14px;">
                            Equip any title earned through leveling, daily wheel spins, streak feats, or type an approved custom role title!
                        </p>

                        <div class="sgd-form-group">
                            <label class="sgd-form-label">Select from Your Earned Titles:</label>
                            <select name="hero_title" id="sgd-title-select" class="sgd-form-select">
                                <?php 
                                $unlocked_titles = sgd_get_user_unlocked_titles( $user_id );
                                $current_title = $xp_data['title'];
                                foreach ( $unlocked_titles as $ut ): 
                                ?>
                                    <option value="<?php echo esc_attr($ut); ?>" <?php selected( $current_title, $ut ); ?>>
                                        👑 <?php echo esc_html($ut); ?> <?php echo ($current_title === $ut) ? '★ (Currently Equipped)' : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div style="text-align:center; font-family:var(--font-pixel); font-size:8px; color:#ffd700; margin:14px 0 10px 0; letter-spacing:1px;">
                            — OR FORGE CUSTOM ROLE TITLE —
                        </div>

                        <div class="sgd-form-group">
                            <label class="sgd-form-label">Custom Title (Max 40 chars):</label>
                            <input type="text" name="custom_title" id="sgd-custom-title-input" class="sgd-form-input" placeholder="e.g. Master of Code, Bug Slayer, Sprint Paladin" maxlength="40">
                            <small style="color:#8fa0bd; font-size:10px; margin-top:4px; display:block;">Leave blank to use the selected title above.</small>
                        </div>
                    </div>
                    <div class="sgd-modal-footer">
                        <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" id="sgd-title-modal-cancel">Cancel</button>
                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-gold">👑 Equip Hero Title</button>
                    </div>
                </form>
            </div>
        </div>

        <?php if ( empty( $avatar_change_locked ) ): ?>
        <!-- HERO AVATAR WARDROBE MODAL (FOR EMPLOYEES) -->
        <div id="sgd-avatar-modal" class="sgd-modal" style="display:none;">
            <div class="sgd-modal-dialog" style="max-width:480px;">
                <div class="sgd-modal-header">
                    <h3 class="sgd-modal-title">🎨 Hero Avatar Wardrobe</h3>
                    <button type="button" class="sgd-modal-close" id="sgd-avatar-modal-close">&times;</button>
                </div>
                <form method="post">
                    <input type="hidden" name="sgd_action" value="sgd_change_avatar">
                    <div class="sgd-modal-body">
                        <p style="font-size:13px; color:#c8d1e0; line-height:1.5; margin-bottom:14px;">
                            Choose your signature RPG hero portrait and crest to represent you on the quest board and leaderboard:
                        </p>

                        <div class="sgd-avatar-grid">
                            <?php 
                            $avatar_options = sgd_get_avatar_options();
                            $cur_avatar = sgd_get_user_avatar( $user_id );
                            foreach ( $avatar_options as $av_icon => $av_label ):
                                $is_active_av = ( $cur_avatar === $av_icon );
                            ?>
                                <label class="sgd-avatar-option-card <?php echo $is_active_av ? 'active' : ''; ?>">
                                    <input type="radio" name="avatar_icon" value="<?php echo esc_attr( $av_icon ); ?>" <?php checked( $is_active_av ); ?> style="display:none;">
                                    <span class="sgd-avatar-big-icon sgd-pixel-portrait-wrap"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $av_icon, 54 ) : $av_icon; ?></span>
                                    <span class="sgd-avatar-opt-title"><?php echo esc_html( $av_label ); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="sgd-modal-footer">
                        <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" id="sgd-avatar-modal-cancel">Cancel</button>
                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-gold">🎨 Equip Hero Avatar</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Avatar Modal Controls
            var avTriggers = document.querySelectorAll('.sgd-avatar-modal-trigger, .sgd-fancy-portrait');
            var avModal = document.getElementById('sgd-avatar-modal');
            var avClose = document.getElementById('sgd-avatar-modal-close');
            var avCancel = document.getElementById('sgd-avatar-modal-cancel');
            
            if (avModal) {
                avTriggers.forEach(function(btn) {
                    btn.addEventListener('click', function(e) {
                        e.preventDefault();
                        avModal.style.display = 'flex';
                    });
                });
                if (avClose) avClose.addEventListener('click', function() { avModal.style.display = 'none'; });
                if (avCancel) avCancel.addEventListener('click', function() { avModal.style.display = 'none'; });
                avModal.addEventListener('click', function(e) {
                    if (e.target === avModal) avModal.style.display = 'none';
                });
                // Highlight selected card
                var avCards = document.querySelectorAll('.sgd-avatar-option-card');
                avCards.forEach(function(card) {
                    card.addEventListener('click', function() {
                        avCards.forEach(function(c) { c.classList.remove('active'); });
                        card.classList.add('active');
                        var rad = card.querySelector('input[type="radio"]');
                        if (rad) rad.checked = true;
                    });
                });
            }
        });
        </script>
        <?php endif; ?>
    <?php endif; ?>
