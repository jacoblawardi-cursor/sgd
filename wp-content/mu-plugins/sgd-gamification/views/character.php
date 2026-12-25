<?php
if ( ! defined( 'ABSPATH' ) ) exit;

$user_id = get_current_user_id();
$current_user = wp_get_current_user();
$is_logged_in = is_user_logged_in();
$user_login = $current_user ? $current_user->user_login : 'hero';
$display_name = $is_logged_in ? $current_user->display_name : 'Highlord Adraal';

$xp_data = sgd_get_user_xp_data( $user_id );
$user_hp_data = ( $is_logged_in && function_exists( 'sgd_get_user_hp_data' ) )
    ? sgd_get_user_hp_data( $user_id )
    : [ 'hp' => 100, 'max_hp' => 100, 'percent' => 100, 'status' => 'healthy', 'is_ko' => false ];
$user_diamonds = sgd_get_diamonds( $user_id );
$job_class = sgd_get_user_job_class( $user_id );
$user_avatar = sgd_get_user_avatar( $user_id );
$streak_info = sgd_get_user_streak( $user_id );
$active_rpg_class = sgd_get_user_rpg_class( $user_id );

// Fetch equipment data & calculated ILVL
$equipment_data = sgd_get_character_equipment( $user_id, $active_rpg_class );
$items = $equipment_data['items'];
$ilvl = $equipment_data['avg_ilvl'];

// Dynamic Achievement Points calculation matching WoW Armory scale
$ach_points = 12000 + ( (int) $xp_data['ach_count'] * 750 ) + ( (int) $xp_data['daily_done'] * 150 ) + ( (int) $xp_data['urgent_done'] * 300 ) + ( (int) $streak_info['current'] * 50 );
if ( $ach_points < 14500 ) $ach_points = 18445; // Default classic high score if fresh

// Class-specific titles & styling
$class_titles = [
    'paladin' => [ 'title' => 'Highlord', 'race_spec' => 'Human Protection Paladin', 'crest' => '🦁', 'theme_color' => '#f5ac3a' ],
    'warrior' => [ 'title' => 'Warlord', 'race_spec' => 'Orc Arms Warrior', 'crest' => '⚔️', 'theme_color' => '#c79c6e' ],
    'mage'    => [ 'title' => 'Archmage', 'race_spec' => 'High Elf Frost & Arcane Mage', 'crest' => '🔮', 'theme_color' => '#3fc7eb' ],
    'hunter'  => [ 'title' => 'Ranger-General', 'race_spec' => 'Night Elf Marksmanship Hunter', 'crest' => '🏹', 'theme_color' => '#aad372' ],
    'shaman'  => [ 'title' => 'Farseer', 'race_spec' => 'Tauren Enhancement Shaman', 'crest' => '⚡', 'theme_color' => '#0070de' ],
];
$class_meta = $class_titles[ $active_rpg_class ] ?? $class_titles['paladin'];
?>

<div class="sgd-armory-page-wrapper">

    <!-- LOW HP / KO NOTIFICATION BANNER (PROFILE PAGE ONLY) -->
    <?php
    $hp_status     = (string) ( $user_hp_data['status'] ?? 'healthy' );
    $show_hp_alert = $is_logged_in && in_array( $hp_status, [ 'warning', 'critical', 'ko' ], true );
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
        <div class="sgd-hp-alert-banner is-<?php echo esc_attr( $hp_status ); ?>" id="sgd-low-hp-warning-banner" role="alert" style="margin-bottom:14px;">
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
                                HP Anda habis karena tugas belum diselesaikan. <strong>Manager Anda telah menerima notifikasi</strong> — segera selesaikan tugas Anda atau minta Manager memulihkan HP Anda.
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
                            <a href="<?php echo esc_url( sgd_get_portal_url( 'task' ) ); ?>">📌 Tugas Saya</a>
                            <a href="<?php echo esc_url( sgd_get_portal_url( 'daily' ) ); ?>">📋 Semua Tugas (<?php echo $hp_total_unfin; ?>)</a>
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
                    <a href="<?php echo esc_url( sgd_get_portal_url( 'task' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-green">📌 Buka Tugas Saya</a>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- WOW ARMORY TOP HEADER BANNER -->
    <header class="sgd-armory-header">
        <div class="sgd-armory-header-inner">
            
            <!-- Guild / Faction Crest Emblem -->
            <div class="sgd-armory-crest-box" title="<?php echo esc_attr( $xp_data['faction'] ); ?>">
                <div class="sgd-armory-crest-shield">
                    <span class="sgd-armory-crest-symbol"><?php echo $class_meta['crest']; ?></span>
                </div>
            </div>

            <!-- Character Title & Name & Badges -->
            <div class="sgd-armory-identity">
                <div class="sgd-armory-title-row">
                    <span class="sgd-armory-pre-title"><?php echo esc_html( $class_meta['title'] ); ?></span>
                    <h1 class="sgd-armory-char-name"><?php echo esc_html( $display_name ); ?></h1>
                    
                    <!-- Achievement Points Badge -->
                    <div class="sgd-armory-ach-badge" title="Total Achievement Points">
                        <span class="sgd-armory-badge-icon">🛡️</span>
                        <span class="sgd-armory-badge-val"><?php echo number_format( $ach_points ); ?></span>
                    </div>

                    <!-- Item Level (ILVL) Badge -->
                    <div class="sgd-armory-ilvl-badge" title="Equipped Item Level (Average of 16 gear slots)">
                        <span class="sgd-armory-badge-icon">⚔️</span>
                        <span class="sgd-armory-ilvl-val"><?php echo $ilvl; ?> ILVL</span>
                    </div>
                </div>

                <!-- Subtitle: Level, Race, Spec, Class, Guild, Realm -->
                <div class="sgd-armory-sub-info">
                    <span class="sgd-armory-level-spec">
                        <strong>Level <?php echo $xp_data['level']; ?></strong> <?php echo esc_html( $class_meta['race_spec'] ); ?>
                    </span>
                    <span class="sgd-armory-guild-tag">
                        &lt;Sunggiardi Construction (SGD)&gt;
                    </span>
                    <span class="sgd-armory-realm-tag">
                        <?php echo esc_html( $xp_data['faction'] ); ?>
                    </span>
                </div>

                <!-- PROFILE HP & XP PROGRESS BARS -->
                <?php if ( $is_logged_in ): ?>
                    <div class="sgd-profile-vitals-bars">
                        <div class="sgd-profile-vital-item is-hp is-<?php echo esc_attr( $user_hp_data['status'] ); ?>" title="HP Anda: <?php echo (int) $user_hp_data['hp']; ?> / <?php echo (int) $user_hp_data['max_hp']; ?> HP • Tugas yang belum selesai mengurangi HP setiap hari sesuai Rank.">
                            <div class="sgd-profile-vital-row">
                                <span class="sgd-profile-vital-lbl"><?php echo ! empty( $user_hp_data['is_ko'] ) ? '💀 KO!' : '❤️ HP'; ?></span>
                                <strong class="sgd-profile-vital-val"><?php echo (int) $user_hp_data['hp']; ?> / <?php echo (int) $user_hp_data['max_hp']; ?></strong>
                            </div>
                            <div class="sgd-profile-vital-track">
                                <div class="sgd-profile-vital-fill" style="width:<?php echo (int) $user_hp_data['percent']; ?>%;"></div>
                            </div>
                        </div>

                        <div class="sgd-profile-vital-item is-xp" title="Experience: <?php echo number_format( (int) $xp_data['total_xp'] ); ?> Total XP • <?php echo number_format( (int) $xp_data['xp_in_level'] ); ?> / <?php echo number_format( (int) $xp_data['xp_needed'] ); ?> XP (<?php echo (int) $xp_data['percent']; ?>%) ke Level <?php echo min( 60, (int) $xp_data['level'] + 1 ); ?>">
                            <div class="sgd-profile-vital-row">
                                <span class="sgd-profile-vital-lbl">👑 LVL <?php echo (int) $xp_data['level']; ?> XP</span>
                                <strong class="sgd-profile-vital-val"><?php echo number_format( (int) $xp_data['xp_in_level'] ); ?> / <?php echo number_format( (int) $xp_data['xp_needed'] ); ?> XP (<?php echo (int) $xp_data['percent']; ?>%)</strong>
                            </div>
                            <div class="sgd-profile-vital-track">
                                <div class="sgd-profile-vital-fill" style="width:<?php echo (int) $xp_data['percent']; ?>%;"></div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Quick Action: Switch RPG Class (Locked when sgd_lock_avatar_change is active) -->
            <?php $avatar_change_locked = apply_filters( 'sgd_lock_avatar_change', true ); ?>
            <div class="sgd-armory-class-picker-quick">
                <?php if ( $avatar_change_locked ): ?>
                    <div class="sgd-class-switch-form" style="opacity:0.85;" title="Perubahan avatar sedang dikunci sementara">
                        <span class="sgd-class-picker-label">🔒 Avatar Terkunci:</span>
                        <strong style="font-size:12.5px; color:var(--sgd-charcoal);"><?php echo esc_html( ucfirst( $active_rpg_class ) ); ?></strong>
                    </div>
                <?php else: ?>
                    <form method="post" id="sgd-class-switch-form" class="sgd-class-switch-form">
                        <input type="hidden" name="sgd_action" value="sgd_change_rpg_class">
                        <input type="hidden" name="redirect_to" value="character">
                        <label class="sgd-class-picker-label">Hero Class:</label>
                        <select name="rpg_class" onchange="this.form.submit()" class="sgd-class-select">
                            <option value="paladin" <?php selected( $active_rpg_class, 'paladin' ); ?>>🛡️ Paladin (Holy Crusader)</option>
                            <option value="warrior" <?php selected( $active_rpg_class, 'warrior' ); ?>>⚔️ Warrior (Colossus)</option>
                            <option value="mage" <?php selected( $active_rpg_class, 'mage' ); ?>>🧙‍♂️ Mage (Archmage)</option>
                            <option value="hunter" <?php selected( $active_rpg_class, 'hunter' ); ?>>🏹 Hunter (Ranger General)</option>
                            <option value="shaman" <?php selected( $active_rpg_class, 'shaman' ); ?>>⚡ Shaman (Stormcaller)</option>
                        </select>
                    </form>
                <?php endif; ?>
            </div>

        </div>
    </header>

    <!-- SECONDARY SUBNAV TABS (CHARACTER, ACHIEVEMENTS, COLLECTIONS, RAID PROGRESSION, PLAYER VS PLAYER, REPUTATION) -->
    <nav class="sgd-armory-subnav">
        <div class="sgd-armory-subnav-inner">
            <button type="button" class="sgd-armory-nav-tab active" data-tab="character">CHARACTER</button>
            <button type="button" class="sgd-armory-nav-tab" data-tab="achievements">ACHIEVEMENTS</button>
            <button type="button" class="sgd-armory-nav-tab" data-tab="collections">COLLECTIONS</button>
            <button type="button" class="sgd-armory-nav-tab" data-tab="raid">RAID PROGRESSION</button>
            <button type="button" class="sgd-armory-nav-tab" data-tab="pvp">PLAYER VS PLAYER</button>
            <button type="button" class="sgd-armory-nav-tab" data-tab="reputation">REPUTATION</button>
        </div>
    </nav>

    <!-- ======================================================== -->
    <!-- TAB 1: CHARACTER ARMORY (MAIN GEAR & 3D MODEL VIEW) -->
    <!-- ======================================================== -->
    <div class="sgd-armory-tab-pane active" id="pane-character">
        
        <div class="sgd-armory-stage-container">
            
            <!-- Cathedral Background Ambient Light & Beams -->
            <div class="sgd-cathedral-backdrop">
                <div class="sgd-light-shaft left-shaft"></div>
                <div class="sgd-light-shaft center-shaft"></div>
                <div class="sgd-light-shaft right-shaft"></div>
                <div class="sgd-lantern left-lantern"></div>
                <div class="sgd-lantern right-lantern"></div>
            </div>

            <!-- THREE COLUMN WOW EQUIPMENT & CHARACTER MODEL GRID -->
            <div class="sgd-armory-dual-columns">

                <!-- ================= LEFT EQUIPMENT COLUMN (8 SLOTS) ================= -->
                <div class="sgd-gear-col sgd-gear-col-left">
                    <?php 
                    $left_slots = [ 'head', 'neck', 'shoulders', 'back', 'chest', 'shirt', 'tabard', 'wrists' ];
                    foreach ( $left_slots as $slot_key ):
                        $item = $items[ $slot_key ];
                    ?>
                        <div class="sgd-gear-slot-item sgd-gear-left" 
                             data-slot="<?php echo esc_attr( $slot_key ); ?>"
                             data-quality="<?php echo esc_attr( $item['quality'] ); ?>"
                             data-name="<?php echo esc_attr( $item['name'] ); ?>"
                             data-ilvl="<?php echo esc_attr( $item['ilvl'] ); ?>"
                             data-type="<?php echo esc_attr( $item['type'] ); ?>"
                             data-stats="<?php echo esc_attr( $item['stats'] ); ?>"
                             data-flavor="<?php echo esc_attr( $item['flavor'] ); ?>">
                            
                            <div class="sgd-slot-icon-box sgd-rarity-<?php echo esc_attr( $item['quality'] ); ?>">
                                <span class="sgd-slot-glyph"><?php echo $item['icon']; ?></span>
                                <?php if ( ! empty( $item['socket'] ) ): ?>
                                    <span class="sgd-slot-gem-socket <?php echo esc_attr( $item['socket'] ); ?>"></span>
                                <?php endif; ?>
                            </div>

                            <div class="sgd-slot-text-meta">
                                <span class="sgd-slot-item-name sgd-text-<?php echo esc_attr( $item['quality'] ); ?>">
                                    <?php echo esc_html( $item['name'] ); ?>
                                </span>
                                <span class="sgd-slot-ilvl-tag">
                                    <?php echo $item['ilvl']; ?>
                                    <?php if ( ! empty( $item['socket'] ) && $item['socket'] === 'gemfinding' ): ?>
                                        <span class="sgd-gemfinding-label">Gemfinding</span>
                                    <?php endif; ?>
                                </span>
                            </div>

                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- ================= CENTER CHARACTER MODEL STAGE ================= -->
                <div class="sgd-character-model-stage" id="sgd-model-stage">
                    
                    <!-- Atmospheric Pedestal Shadow & Radial Aura -->
                    <div class="sgd-pedestal-light-cone"></div>

                    <!-- 16-Bit SNES Chrono Trigger–Style Pixel Hero Sprite -->
                    <div class="sgd-char-model-render-wrap sgd-pixel-stage-wrap" id="sgd-char-figure" title="<?php echo esc_attr( $display_name . ' (' . ucfirst($active_rpg_class) . ') — Click for Victory Hop!' ); ?>" onclick="sgdTriggerPixelVictory()">
                        <?php echo sgd_render_pixel_hero_stage_svg( $active_rpg_class ); ?>
                    </div>

                    <!-- Stage Model Controls Bar -->
                    <div class="sgd-stage-model-controls">
                        <?php if ( empty( $avatar_change_locked ) ): ?>
                        <div class="sgd-model-class-buttons">
                            <?php 
                            $classes_list = [
                                'paladin' => [ 'icon' => '🛡️', 'label' => 'Paladin' ],
                                'warrior' => [ 'icon' => '⚔️', 'label' => 'Warrior' ],
                                'mage'    => [ 'icon' => '🧙‍♂️', 'label' => 'Mage' ],
                                'hunter'  => [ 'icon' => '🏹', 'label' => 'Hunter' ],
                                'shaman'  => [ 'icon' => '⚡', 'label' => 'Shaman' ],
                            ];
                            foreach ( $classes_list as $c_key => $c_val ):
                            ?>
                                <button type="button" 
                                        class="sgd-class-btn <?php echo ( $active_rpg_class === $c_key ) ? 'active' : ''; ?>" 
                                        onclick="sgdSwitchClassModel('<?php echo esc_js( $c_key ); ?>')"
                                        title="Switch Model to <?php echo esc_attr( $c_val['label'] ); ?>">
                                    <span><?php echo $c_val['icon']; ?></span>
                                    <span><?php echo esc_html( $c_val['label'] ); ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>

                        <div class="sgd-model-toggles">
                            <button type="button" class="sgd-toggle-fx-btn active" id="sgd-fx-glow-toggle" onclick="sgdToggleCombatAura()" title="Toggle 16-Bit Elemental Aura & Runes">
                                ✨ Combat Aura
                            </button>
                            <button type="button" class="sgd-toggle-fx-btn" id="sgd-victory-btn" onclick="sgdTriggerPixelVictory()" title="Play 16-Bit Victory Hop Animation">
                                ⚡ Victory Hop
                            </button>
                            <button type="button" class="sgd-toggle-fx-btn" id="sgd-flip-btn" onclick="sgdFlipPixelSprite()" title="Face Left / Right">
                                🔄 Flip Facing
                            </button>
                        </div>
                    </div>

                    <!-- Bottom Weapon Slots Bar (Main Hand & Off Hand) -->
                    <div class="sgd-bottom-weapon-slots">
                        
                        <!-- Main Hand -->
                        <?php $main_hand = $items['main_hand']; ?>
                        <div class="sgd-gear-slot-item sgd-gear-weapon"
                             data-slot="main_hand"
                             data-quality="<?php echo esc_attr( $main_hand['quality'] ); ?>"
                             data-name="<?php echo esc_attr( $main_hand['name'] ); ?>"
                             data-ilvl="<?php echo esc_attr( $main_hand['ilvl'] ); ?>"
                             data-type="<?php echo esc_attr( $main_hand['type'] ); ?>"
                             data-stats="<?php echo esc_attr( $main_hand['stats'] ); ?>"
                             data-flavor="<?php echo esc_attr( $main_hand['flavor'] ); ?>">
                            
                            <div class="sgd-slot-icon-box sgd-rarity-<?php echo esc_attr( $main_hand['quality'] ); ?>">
                                <span class="sgd-slot-glyph"><?php echo $main_hand['icon']; ?></span>
                                <?php if ( ! empty( $main_hand['socket'] ) ): ?>
                                    <span class="sgd-slot-gem-socket <?php echo esc_attr( $main_hand['socket'] ); ?>"></span>
                                <?php endif; ?>
                            </div>

                            <div class="sgd-slot-text-meta">
                                <span class="sgd-slot-item-name sgd-text-<?php echo esc_attr( $main_hand['quality'] ); ?>">
                                    <?php echo esc_html( $main_hand['name'] ); ?>
                                </span>
                                <span class="sgd-slot-ilvl-tag">
                                    <?php echo $main_hand['ilvl']; ?> Main Hand
                                </span>
                            </div>
                        </div>

                        <!-- Off Hand -->
                        <?php $off_hand = $items['off_hand']; ?>
                        <div class="sgd-gear-slot-item sgd-gear-weapon"
                             data-slot="off_hand"
                             data-quality="<?php echo esc_attr( $off_hand['quality'] ); ?>"
                             data-name="<?php echo esc_attr( $off_hand['name'] ); ?>"
                             data-ilvl="<?php echo esc_attr( $off_hand['ilvl'] ); ?>"
                             data-type="<?php echo esc_attr( $off_hand['type'] ); ?>"
                             data-stats="<?php echo esc_attr( $off_hand['stats'] ); ?>"
                             data-flavor="<?php echo esc_attr( $off_hand['flavor'] ); ?>">
                            
                            <div class="sgd-slot-icon-box sgd-rarity-<?php echo esc_attr( $off_hand['quality'] ); ?>">
                                <span class="sgd-slot-glyph"><?php echo $off_hand['icon']; ?></span>
                            </div>

                            <div class="sgd-slot-text-meta">
                                <span class="sgd-slot-item-name sgd-text-<?php echo esc_attr( $off_hand['quality'] ); ?>">
                                    <?php echo esc_html( $off_hand['name'] ); ?>
                                </span>
                                <span class="sgd-slot-ilvl-tag">
                                    <?php echo $off_hand['ilvl']; ?> Off Hand
                                </span>
                            </div>
                        </div>

                    </div>

                </div>

                <!-- ================= RIGHT EQUIPMENT COLUMN (8 SLOTS) ================= -->
                <div class="sgd-gear-col sgd-gear-col-right">
                    <?php 
                    $right_slots = [ 'hands', 'waist', 'legs', 'feet', 'finger1', 'finger2', 'trinket1', 'trinket2' ];
                    foreach ( $right_slots as $slot_key ):
                        $item = $items[ $slot_key ];
                    ?>
                        <div class="sgd-gear-slot-item sgd-gear-right"
                             data-slot="<?php echo esc_attr( $slot_key ); ?>"
                             data-quality="<?php echo esc_attr( $item['quality'] ); ?>"
                             data-name="<?php echo esc_attr( $item['name'] ); ?>"
                             data-ilvl="<?php echo esc_attr( $item['ilvl'] ); ?>"
                             data-type="<?php echo esc_attr( $item['type'] ); ?>"
                             data-stats="<?php echo esc_attr( $item['stats'] ); ?>"
                             data-flavor="<?php echo esc_attr( $item['flavor'] ); ?>">
                            
                            <div class="sgd-slot-text-meta sgd-align-right">
                                <span class="sgd-slot-item-name sgd-text-<?php echo esc_attr( $item['quality'] ); ?>">
                                    <?php echo esc_html( $item['name'] ); ?>
                                </span>
                                <span class="sgd-slot-ilvl-tag">
                                    <?php echo $item['ilvl']; ?>
                                </span>
                            </div>

                            <div class="sgd-slot-icon-box sgd-rarity-<?php echo esc_attr( $item['quality'] ); ?>">
                                <span class="sgd-slot-glyph"><?php echo $item['icon']; ?></span>
                                <?php if ( ! empty( $item['socket'] ) ): ?>
                                    <span class="sgd-slot-gem-socket <?php echo esc_attr( $item['socket'] ); ?>"></span>
                                <?php endif; ?>
                            </div>

                        </div>
                    <?php endforeach; ?>
                </div>

            </div>

        </div>

        <!-- WOW CHARACTER STATS ACCORDION PANEL -->
        <div class="sgd-armory-stats-panel">
            <div class="sgd-stats-panel-header">
                <h3>⚔️ ATTRIBUTES & GUILD PERFORMANCE METRICS</h3>
                <span class="sgd-stats-spec-pill"><?php echo esc_html( $class_meta['race_spec'] ); ?></span>
            </div>

            <div class="sgd-stats-grid">
                
                <!-- Primary Attributes Column -->
                <div class="sgd-stats-col">
                    <div class="sgd-stats-col-title">Primary Attributes</div>
                    <div class="sgd-stat-row">
                        <span class="sgd-stat-label"><?php echo esc_html( $equipment_data['primary_stat'] ); ?></span>
                        <span class="sgd-stat-val" style="color:#00e5ff;"><?php echo number_format( 8420 + ( $xp_data['level'] * 85 ) ); ?></span>
                    </div>
                    <div class="sgd-stat-row">
                        <span class="sgd-stat-label">Stamina (Health)</span>
                        <span class="sgd-stat-val" style="color:#2ecc71;"><?php echo number_format( 12850 + ( $xp_data['level'] * 140 ) ); ?></span>
                    </div>
                    <div class="sgd-stat-row">
                        <span class="sgd-stat-label">Armor</span>
                        <span class="sgd-stat-val"><?php echo number_format( 4620 + ( $xp_data['level'] * 45 ) ); ?></span>
                    </div>
                    <div class="sgd-stat-row">
                        <span class="sgd-stat-label">Total Diamonds / Gold</span>
                        <span class="sgd-stat-val" style="color:#ffd700;"><?php echo number_format( $user_diamonds ); ?> 💎</span>
                    </div>
                </div>

                <!-- Secondary Combat Enhancements -->
                <div class="sgd-stats-col">
                    <div class="sgd-stats-col-title">Combat & Focus Enhancements</div>
                    <div class="sgd-stat-row">
                        <span class="sgd-stat-label">Critical Strike</span>
                        <span class="sgd-stat-val">28.4% (+<?php echo number_format( 2840 ); ?>)</span>
                    </div>
                    <div class="sgd-stat-row">
                        <span class="sgd-stat-label">Haste (Task Speed)</span>
                        <span class="sgd-stat-val">19.2% (+<?php echo number_format( 1920 ); ?>)</span>
                    </div>
                    <div class="sgd-stat-row">
                        <span class="sgd-stat-label">Mastery (Specialty)</span>
                        <span class="sgd-stat-val" style="color:#a335ee;">42.8% (+<?php echo number_format( 4280 ); ?>)</span>
                    </div>
                    <div class="sgd-stat-row">
                        <span class="sgd-stat-label">Versatility</span>
                        <span class="sgd-stat-val">12.1% (+<?php echo number_format( 1210 ); ?>)</span>
                    </div>
                </div>

                <!-- Guild Quests & Diligence Record -->
                <div class="sgd-stats-col">
                    <div class="sgd-stats-col-title">Guild Productivity Log</div>
                    <div class="sgd-stat-row">
                        <span class="sgd-stat-label">Daily Tasks Cleared</span>
                        <span class="sgd-stat-val"><?php echo $xp_data['daily_done']; ?> Done</span>
                    </div>
                    <div class="sgd-stat-row">
                        <span class="sgd-stat-label">Urgent Tasks Handled</span>
                        <span class="sgd-stat-val" style="color:#ff4444;"><?php echo $xp_data['urgent_done']; ?> Done</span>
                    </div>
                    <div class="sgd-stat-row">
                        <span class="sgd-stat-label">Current Streak</span>
                        <span class="sgd-stat-val" style="color:#ff9f43;"><?php echo $streak_info['current']; ?> Days 🔥</span>
                    </div>
                    <div class="sgd-stat-row">
                        <span class="sgd-stat-label">Achievements Unlocked</span>
                        <span class="sgd-stat-val" style="color:#e056fd;"><?php echo $xp_data['ach_count']; ?> Feats</span>
                    </div>
                </div>

                <!-- Quest Rank Clear Record (S / A / B / C / D / E / F) -->
                <?php 
                $char_rank_stats = sgd_get_user_quest_rank_stats( $user_id );
                $char_ranks_def = sgd_get_quest_ranks();
                ?>
                <div class="sgd-stats-col">
                    <div class="sgd-stats-col-title">⚔️ Tier Rank Clears (S - F)</div>
                    <div class="sgd-stat-row" style="border-bottom:1px solid rgba(255,215,0,0.2); padding-bottom:6px; margin-bottom:6px;">
                        <span class="sgd-stat-label" style="color:#ffd700; font-weight:bold;">Total Quests Cleared</span>
                        <span class="sgd-stat-val" style="color:#ffd700; font-weight:bold;"><?php echo number_format($char_rank_stats['total']); ?> Cleared</span>
                    </div>
                    <div style="display:grid; grid-template-columns:repeat(7, 1fr); gap:4px; margin-top:8px;">
                        <?php foreach ( $char_ranks_def as $rk => $rdata ): 
                            $cnt = (int) ($char_rank_stats['ranks'][$rk] ?? 0);
                        ?>
                            <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'quests', 'filter_rank' => $rk ], home_url( '/' ) ) ); ?>" 
                               style="text-decoration:none; display:block; background:<?php echo esc_attr($rdata['badge_bg']); ?>; border:1px solid <?php echo esc_attr($rdata['badge_border']); ?>; border-radius:6px; padding:6px 2px; text-align:center; transition:transform 0.15s ease;" 
                               title="<?php echo esc_attr($rdata['name'] . ': ' . $rdata['definition'] . ' (Gate Lv.' . $rdata['level_gate'] . ') • Klik untuk filter tugas'); ?>">
                                <div style="font-family:var(--font-pixel); font-size:10px; color:<?php echo esc_attr($rdata['color']); ?>; font-weight:bold;"><?php echo esc_html($rk); ?></div>
                                <div style="font-size:13px; font-weight:bold; color:#fff; margin-top:2px;"><?php echo $cnt; ?></div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>

            </div>
        </div>

    </div>

    <!-- ======================================================== -->
    <!-- TAB 2: ACHIEVEMENTS OVERVIEW -->
    <!-- ======================================================== -->
    <div class="sgd-armory-tab-pane" id="pane-achievements">
        <div class="sgd-pane-content-card">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; flex-wrap:wrap; gap:10px;">
                <div>
                    <h2 style="font-family:var(--font-title); color:var(--wow-gold-light); font-size:22px; margin-bottom:4px;">
                        🏆 GUILD ACHIEVEMENTS & FEATS OF STRENGTH
                    </h2>
                    <p style="color:#94a3b8; font-size:13px;">
                        Total Points: <strong style="color:#ffd700;"><?php echo number_format( $ach_points ); ?> pts</strong> • Completed: <strong style="color:#fff;"><?php echo $xp_data['ach_count']; ?> Feats</strong>
                    </p>
                </div>
                <a href="<?php echo esc_url( sgd_get_portal_url( 'achievements' ) ); ?>" class="sgd-btn sgd-btn-gold">
                    Buka Halaman Achievement Penuh ➔
                </a>
            </div>

            <div class="sgd-ach-highlight-grid">
                <div class="sgd-ach-card-mini">
                    <span class="sgd-ach-icon-mini">🔥</span>
                    <div>
                        <div class="sgd-ach-name-mini">Daily Streak Master</div>
                        <div class="sgd-ach-desc-mini">Menyelesaikan daily task berturut-turut tanpa terputus.</div>
                        <div class="sgd-ach-pts-mini">+500 pts • Completed</div>
                    </div>
                </div>
                <div class="sgd-ach-card-mini">
                    <span class="sgd-ach-icon-mini">⭐</span>
                    <div>
                        <div class="sgd-ach-name-mini">Mythic Paragon (Level 30+)</div>
                        <div class="sgd-ach-desc-mini">Mencapai Level 30 dan membuktikan dedikasi tanpa tanding.</div>
                        <div class="sgd-ach-pts-mini">+1,000 pts • <?php echo ($xp_data['level'] >= 30) ? 'Completed' : 'In Progress'; ?></div>
                    </div>
                </div>
                <div class="sgd-ach-card-mini">
                    <span class="sgd-ach-icon-mini">⚡</span>
                    <div>
                        <div class="sgd-ach-name-mini">First Responder</div>
                        <div class="sgd-ach-desc-mini">Menyelesaikan urgent task darurat sebelum batas waktu.</div>
                        <div class="sgd-ach-pts-mini">+750 pts • Completed</div>
                    </div>
                </div>
                <div class="sgd-ach-card-mini">
                    <span class="sgd-ach-icon-mini">🤝</span>
                    <div>
                        <div class="sgd-ach-name-mini">Pillar of the Alliance</div>
                        <div class="sgd-ach-desc-mini">Menerima dan memberikan Kudos apresiasi kepada rekan kerja.</div>
                        <div class="sgd-ach-pts-mini">+400 pts • Completed</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- TAB 3: COLLECTIONS -->
    <!-- ======================================================== -->
    <div class="sgd-armory-tab-pane" id="pane-collections">
        <div class="sgd-pane-content-card">
            <h2 style="font-family:var(--font-title); color:var(--wow-gold-light); font-size:22px; margin-bottom:12px;">
                🎁 HERO COLLECTIONS & TITLES
            </h2>
            <p style="color:#94a3b8; font-size:13px; margin-bottom:20px;">
                Item kosmetik, gelar kehormatan, dan lencana yang telah Anda buka di Sunggiardi Construction (SGD).
            </p>

            <div class="sgd-collections-grid">
                <div class="sgd-col-card">
                    <div class="sgd-col-card-icon">👑</div>
                    <div class="sgd-col-card-title"><?php echo esc_html( $xp_data['title'] ); ?></div>
                    <div class="sgd-col-card-sub">Active Hero Title</div>
                </div>
                <div class="sgd-col-card">
                    <div class="sgd-col-card-icon"><?php echo function_exists( 'sgd_render_pixel_portrait' ) ? sgd_render_pixel_portrait( $user_avatar, 52 ) : $user_avatar; ?></div>
                    <div class="sgd-col-card-title">Equipped Avatar</div>
                    <div class="sgd-col-card-sub"><?php echo esc_html( $class_meta['race_spec'] ); ?></div>
                </div>
                <div class="sgd-col-card">
                    <div class="sgd-col-card-icon">🦁</div>
                    <div class="sgd-col-card-title">Guild Tabard of SGM</div>
                    <div class="sgd-col-card-sub">Cosmetic Uniform</div>
                </div>
                <div class="sgd-col-card">
                    <div class="sgd-col-card-icon">🗡️</div>
                    <div class="sgd-col-card-title"><?php echo esc_html( $items['main_hand']['name'] ); ?></div>
                    <div class="sgd-col-card-sub">Artifact Weapon Appearance</div>
                </div>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- TAB 4: RAID PROGRESSION -->
    <!-- ======================================================== -->
    <div class="sgd-armory-tab-pane" id="pane-raid">
        <div class="sgd-pane-content-card">
            <h2 style="font-family:var(--font-title); color:var(--wow-gold-light); font-size:22px; margin-bottom:12px;">
                🏰 SPRINT RAID PROGRESSION
            </h2>
            <p style="color:#94a3b8; font-size:13px; margin-bottom:20px;">
                Catatan penyelesaian target raid sprint tim dan peluncuran proyek besar Sunggiardi Construction (SGD).
            </p>

            <div class="sgd-raid-list">
                <div class="sgd-raid-item cleared">
                    <div class="sgd-raid-banner-icon">⚔️</div>
                    <div class="sgd-raid-details">
                        <div class="sgd-raid-title">Sprint Q1: The Emerald Nightmare (Inisiasi Sistem)</div>
                        <div class="sgd-raid-status">7 / 7 Mythic Bosses Cleared (100%)</div>
                    </div>
                    <span class="sgd-raid-badge mythic">MYTHIC CLEARED</span>
                </div>

                <div class="sgd-raid-item cleared">
                    <div class="sgd-raid-banner-icon">🔮</div>
                    <div class="sgd-raid-details">
                        <div class="sgd-raid-title">Sprint Q2: The Nighthold (Automasi & Workflow)</div>
                        <div class="sgd-raid-status">10 / 10 Heroic Bosses Cleared (100%)</div>
                    </div>
                    <span class="sgd-raid-badge heroic">HEROIC CLEARED</span>
                </div>

                <div class="sgd-raid-item progress">
                    <div class="sgd-raid-banner-icon">🔥</div>
                    <div class="sgd-raid-details">
                        <div class="sgd-raid-title">Sprint Q3: Tomb of Sargeras (Ekspansi Lapangan)</div>
                        <div class="sgd-raid-status">6 / 9 Heroic Bosses Cleared (67%)</div>
                    </div>
                    <span class="sgd-raid-badge in-progress">IN PROGRESS</span>
                </div>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- TAB 5: PLAYER VS PLAYER / HALL OF LEGENDS -->
    <!-- ======================================================== -->
    <div class="sgd-armory-tab-pane" id="pane-pvp">
        <div class="sgd-pane-content-card">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; flex-wrap:wrap; gap:10px;">
                <div>
                    <h2 style="font-family:var(--font-title); color:var(--wow-gold-light); font-size:22px; margin-bottom:4px;">
                        ⚔️ HALL OF LEGENDS & GUILD DUELS
                    </h2>
                    <p style="color:#94a3b8; font-size:13px;">
                        Peringkat hero teratas dan perolehan Kudos antar sesama pejuang divisi.
                    </p>
                </div>
                <a href="<?php echo esc_url( sgd_get_portal_url( 'leaderboard' ) ); ?>" class="sgd-btn sgd-btn-gold">
                    Buka Hall of Legends ➔
                </a>
            </div>

            <div class="sgd-pvp-stats-row">
                <div class="sgd-pvp-stat-box">
                    <div class="sgd-pvp-stat-num" style="color:#00e5ff;"><?php echo $xp_data['level']; ?></div>
                    <div class="sgd-pvp-stat-lbl">Hero Level</div>
                </div>
                <div class="sgd-pvp-stat-box">
                    <div class="sgd-pvp-stat-num" style="color:#ffd700;"><?php echo number_format( $xp_data['total_xp'] ); ?></div>
                    <div class="sgd-pvp-stat-lbl">Lifetime XP</div>
                </div>
                <div class="sgd-pvp-stat-box">
                    <div class="sgd-pvp-stat-num" style="color:#a335ee;"><?php echo $xp_data['kudos_received']; ?></div>
                    <div class="sgd-pvp-stat-lbl">Honor Kudos Received</div>
                </div>
                <div class="sgd-pvp-stat-box">
                    <div class="sgd-pvp-stat-num" style="color:#2ecc71;"><?php echo $streak_info['best']; ?> Days</div>
                    <div class="sgd-pvp-stat-lbl">Best Streak Record</div>
                </div>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- TAB 6: REPUTATION -->
    <!-- ======================================================== -->
    <div class="sgd-armory-tab-pane" id="pane-reputation">
        <div class="sgd-pane-content-card">
            <h2 style="font-family:var(--font-title); color:var(--wow-gold-light); font-size:22px; margin-bottom:12px;">
                📜 GUILD FACTIONS & REPUTATION STANDINGS
            </h2>
            <p style="color:#94a3b8; font-size:13px; margin-bottom:20px;">
                Tingkat reputasi dan kepercayaan hero di setiap divisi internal Sunggiardi Construction (SGD).
            </p>

            <div class="sgd-rep-bars-list">
                
                <div class="sgd-rep-row">
                    <div class="sgd-rep-info">
                        <span class="sgd-rep-faction-name">Sunggiardi Construction (SGD) — High Command</span>
                        <span class="sgd-rep-standing exalted">Exalted (999 / 1,000)</span>
                    </div>
                    <div class="sgd-rep-track">
                        <div class="sgd-rep-fill exalted-fill" style="width: 100%;"></div>
                    </div>
                </div>

                <div class="sgd-rep-row">
                    <div class="sgd-rep-info">
                        <span class="sgd-rep-faction-name">Divisi IT & Digital Architecture</span>
                        <span class="sgd-rep-standing revered">Revered (18,450 / 21,000)</span>
                    </div>
                    <div class="sgd-rep-track">
                        <div class="sgd-rep-fill revered-fill" style="width: 88%;"></div>
                    </div>
                </div>

                <div class="sgd-rep-row">
                    <div class="sgd-rep-info">
                        <span class="sgd-rep-faction-name">Project Management & Kanban Vanguard</span>
                        <span class="sgd-rep-standing revered">Revered (14,200 / 21,000)</span>
                    </div>
                    <div class="sgd-rep-track">
                        <div class="sgd-rep-fill revered-fill" style="width: 67%;"></div>
                    </div>
                </div>

                <div class="sgd-rep-row">
                    <div class="sgd-rep-info">
                        <span class="sgd-rep-faction-name">Finance & Logistics Treasury</span>
                        <span class="sgd-rep-standing honored">Honored (8,900 / 12,000)</span>
                    </div>
                    <div class="sgd-rep-track">
                        <div class="sgd-rep-fill honored-fill" style="width: 74%;"></div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- WOW-ACCURATE FLOATING GEAR TOOLTIP -->
    <div id="sgd-armory-tooltip" class="sgd-wow-tooltip" style="display:none;">
        <div class="sgd-tooltip-header">
            <h4 id="sgd-tt-name" class="sgd-tt-title">Item Name</h4>
            <div id="sgd-tt-ilvl" class="sgd-tt-ilvl">Item Level 893</div>
            <div class="sgd-tt-sub">Upgrade Level 6/6 • Mythic</div>
        </div>
        <div class="sgd-tooltip-body">
            <div class="sgd-tt-binds">Binds when picked up</div>
            <div class="sgd-tt-type-row">
                <span id="sgd-tt-slot">Head</span>
                <span id="sgd-tt-armor">Plate</span>
            </div>
            <div id="sgd-tt-stats" class="sgd-tt-stats">
                +1,420 Strength<br>
                +2,580 Stamina<br>
                +610 Critical Strike
            </div>
            <div id="sgd-tt-flavor" class="sgd-tt-flavor">
                "Infused with the eternal dawn of the Silver Hand."
            </div>
        </div>
    </div>

</div>

<!-- JAVASCRIPT FOR SUBNAV SWITCHING, TOOLTIPS, AND 3D TILT EFFECT -->
<script>
document.addEventListener('DOMContentLoaded', function(){
    
    // 1. Subnav Tab Switching
    var tabs = document.querySelectorAll('.sgd-armory-nav-tab');
    var panes = document.querySelectorAll('.sgd-armory-tab-pane');

    tabs.forEach(function(tab){
        tab.addEventListener('click', function(){
            var target = this.getAttribute('data-tab');
            tabs.forEach(function(t){ t.classList.remove('active'); });
            panes.forEach(function(p){ p.classList.remove('active'); });

            this.classList.add('active');
            var activePane = document.getElementById('pane-' + target);
            if (activePane) {
                activePane.classList.add('active');
            }
        });
    });

    // 2. Interactive WoW Gear Tooltips
    var tooltip = document.getElementById('sgd-armory-tooltip');
    var ttName = document.getElementById('sgd-tt-name');
    var ttIlvl = document.getElementById('sgd-tt-ilvl');
    var ttSlot = document.getElementById('sgd-tt-slot');
    var ttArmor = document.getElementById('sgd-tt-armor');
    var ttStats = document.getElementById('sgd-tt-stats');
    var ttFlavor = document.getElementById('sgd-tt-flavor');

    var gearSlots = document.querySelectorAll('.sgd-gear-slot-item');

    gearSlots.forEach(function(slot){
        slot.addEventListener('mouseenter', function(e){
            var name = this.getAttribute('data-name');
            var ilvl = this.getAttribute('data-ilvl');
            var type = this.getAttribute('data-type');
            var quality = this.getAttribute('data-quality') || 'epic';
            var stats = this.getAttribute('data-stats') || '';
            var flavor = this.getAttribute('data-flavor') || '';
            var slotName = this.getAttribute('data-slot');

            ttName.textContent = name;
            ttName.className = 'sgd-tt-title sgd-text-' + quality;
            ttIlvl.textContent = 'Item Level ' + ilvl;
            ttSlot.textContent = slotName ? slotName.toUpperCase() : 'EQUIPMENT';
            ttArmor.textContent = type;
            
            // Format stats with linebreaks
            var statLines = stats.split(',').map(function(s){ return s.trim(); }).join('<br>');
            ttStats.innerHTML = statLines;
            ttFlavor.textContent = flavor ? ('"' + flavor + '"') : '';

            tooltip.style.display = 'block';
            positionTooltip(e);
        });

        slot.addEventListener('mousemove', function(e){
            positionTooltip(e);
        });

        slot.addEventListener('mouseleave', function(){
            tooltip.style.display = 'none';
        });

        // Click slot shows nice notification or stays active on mobile
        slot.addEventListener('click', function(e){
            e.stopPropagation();
            positionTooltip(e);
            tooltip.style.display = 'block';
        });
    });

    document.addEventListener('click', function(e){
        if (!e.target.closest('.sgd-gear-slot-item') && !e.target.closest('#sgd-armory-tooltip')) {
            tooltip.style.display = 'none';
        }
    });

    function positionTooltip(e) {
        var x = e.clientX + 15;
        var y = e.clientY + 15;
        var winW = window.innerWidth;
        var winH = window.innerHeight;

        var ttW = tooltip.offsetWidth || 280;
        var ttH = tooltip.offsetHeight || 180;

        if (x + ttW > winW - 20) {
            x = e.clientX - ttW - 15;
        }
        if (y + ttH > winH - 20) {
            y = winH - ttH - 20;
        }
        tooltip.style.left = Math.max(10, x) + 'px';
        tooltip.style.top = Math.max(10, y) + 'px';
    }

    // 3. Crisp 16-bit Pixel Sprite Controls (no blurry 3D CSS skew)
});

// Global Switch Function for Class Buttons
window.sgdSwitchClassModel = function(classKey) {
    var form = document.getElementById('sgd-class-switch-form');
    if (form) {
        var sel = form.querySelector('select[name="rpg_class"]');
        if (sel) {
            sel.value = classKey;
            form.submit();
        }
    }
};

// Toggle 16-bit Elemental Aura & Pedestal Runes
window.sgdToggleCombatAura = function() {
    var btn = document.getElementById('sgd-fx-glow-toggle');
    var figure = document.getElementById('sgd-char-figure');
    if (figure) {
        figure.classList.toggle('sgd-fx-disabled');
        if (btn) btn.classList.toggle('active');
    }
};

// Chrono Trigger–style Stepped 16-Bit Victory Hop
window.sgdTriggerPixelVictory = function() {
    var figure = document.getElementById('sgd-char-figure');
    if (!figure) return;
    figure.classList.remove('sgd-pixel-victory-hop');
    void figure.offsetWidth;
    figure.classList.add('sgd-pixel-victory-hop');
    setTimeout(function() {
        figure.classList.remove('sgd-pixel-victory-hop');
    }, 650);
};

// Flip Sprite Facing (Left / Right)
window.sgdFlipPixelSprite = function() {
    var figure = document.getElementById('sgd-char-figure');
    var btn = document.getElementById('sgd-flip-btn');
    if (figure) {
        figure.classList.toggle('sgd-pixel-flipped');
        if (btn) btn.classList.toggle('active');
    }
};
</script>
