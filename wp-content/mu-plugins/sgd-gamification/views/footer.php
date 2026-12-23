<?php
if ( ! defined( 'ABSPATH' ) ) exit;
?>

</div><!-- .sgd-container -->

<?php
$current_user_id = get_current_user_id();
$pending_achievements = $current_user_id ? sgd_get_pending_achievement_alerts( $current_user_id ) : [];
$boss_raid = ( $current_user_id && function_exists( 'sgd_pop_boss_raid_animation' ) ) ? sgd_pop_boss_raid_animation( $current_user_id ) : null;
$boss_attack = ( ! $boss_raid && $current_user_id && function_exists( 'sgd_pop_boss_attack_animation' ) ) ? sgd_pop_boss_attack_animation( $current_user_id ) : null;
$slash_battle = ( ! $boss_raid && ! $boss_attack && $current_user_id && function_exists( 'sgd_pop_slash_animation' ) ) ? sgd_pop_slash_animation( $current_user_id ) : null;
if ( ! $slash_battle && $current_user_id && ! empty( $_GET['sgd_preview_slash'] ) && function_exists( 'sgd_get_user_rpg_class' ) ) {
    $preview_u = wp_get_current_user();
    $preview_xp = function_exists( 'sgd_get_user_xp_data' ) ? sgd_get_user_xp_data( $current_user_id ) : [ 'level' => 1 ];
    $slash_battle = [
        'hero_name'       => $preview_u ? $preview_u->display_name : 'Hero',
        'hero_class'      => sgd_get_user_rpg_class( $current_user_id ),
        'hero_avatar'     => function_exists( 'sgd_get_user_avatar' ) ? sgd_get_user_avatar( $current_user_id ) : '⚔️',
        'hero_level'      => (int) ( $preview_xp['level'] ?? 1 ),
        'task_title'      => sanitize_text_field( $_GET['sgd_preview_title'] ?? 'Guild Daily Quest' ),
        'task_icon'       => function_exists( 'sgd_sanitize_quest_icon' ) ? ( sgd_sanitize_quest_icon( $_GET['sgd_preview_icon'] ?? 'masamune' ) ?: 'masamune' ) : 'masamune',
        'task_type'       => 'daily',
        'reward_xp'       => 200,
        'reward_diamonds' => 100,
        'streak_count'    => 3,
        'damage'          => 9999,
    ];
}
?>

<?php if ( ! empty( $boss_raid ) && function_exists( 'sgd_render_project_boss_svg' ) && function_exists( 'sgd_render_pixel_hero_battle_svg' ) ):
    $br_finisher     = $boss_raid['finisher'] ?? [];
    $br_class        = $br_finisher['rpg_class'] ?? 'warrior';
    $br_party        = (array) ( $boss_raid['party_members'] ?? [] );
    $br_max_hp       = max( 1, (int) ( $boss_raid['max_hp'] ?? 100 ) );
    $br_hp_before    = max( 0, (int) ( $boss_raid['hp_before'] ?? $br_max_hp ) );
    $br_hp_after     = max( 0, (int) ( $boss_raid['hp_after'] ?? 0 ) );
    $br_pct_before   = max( 0, min( 100, round( ( $br_hp_before / $br_max_hp ) * 100, 1 ) ) );
    $br_pct_after    = max( 0, min( 100, round( ( $br_hp_after / $br_max_hp ) * 100, 1 ) ) );
    $br_dmg          = max( 1, (int) ( $boss_raid['damage'] ?? 100 ) );
    $br_stage_before = (int) ( $boss_raid['stage_before'] ?? 0 );
    $br_stage_after  = (int) ( $boss_raid['stage_after'] ?? 0 );
    $br_stage_up     = ( $br_stage_after > $br_stage_before );
    $br_defeated     = ! empty( $boss_raid['boss_defeated'] );

    // Position all task members in a tactical ring surrounding the center Project Boss (50%, 54%)
    $ally_slots = [
        [ 'x' => 81, 'y' => 64, 'flip' => true ],   // Right flank
        [ 'x' => 23, 'y' => 33, 'flip' => false ],  // Upper-left flank
        [ 'x' => 77, 'y' => 33, 'flip' => true ],   // Upper-right flank
        [ 'x' => 31, 'y' => 79, 'flip' => false ],  // Lower-left flank
        [ 'x' => 69, 'y' => 79, 'flip' => true ],   // Lower-right flank
        [ 'x' => 14, 'y' => 50, 'flip' => false ],  // Far-left flank
        [ 'x' => 86, 'y' => 50, 'flip' => true ],   // Far-right flank
    ];
    $ally_idx = 0;
?>
    <!-- 16-BIT CHRONO TRIGGER PROJECT BOSS RAID SLASH OVERLAY -->
    <div class="sgd-battle-slash-backdrop sgd-boss-raid-backdrop is-playing"
         id="sgd-boss-raid-overlay"
         role="dialog"
         aria-modal="true"
         aria-label="Project Boss Raid Slash"
         data-hp-before="<?php echo (int) $br_hp_before; ?>"
         data-hp-after="<?php echo (int) $br_hp_after; ?>"
         data-max-hp="<?php echo (int) $br_max_hp; ?>"
         data-pct-before="<?php echo esc_attr( $br_pct_before ); ?>"
         data-pct-after="<?php echo esc_attr( $br_pct_after ); ?>"
         data-defeated="<?php echo $br_defeated ? '1' : '0'; ?>">
        <div class="sgd-battle-slash-window sgd-boss-raid-window">
            <!-- Top SNES Chrono Trigger Tech Header -->
            <div class="sgd-ct-dialog-bar sgd-battle-tech-header">
                <div class="sgd-battle-tech-kicker">
                    ⚔️ PROJECT BOSS RAID • <?php echo count( $br_party ); ?> ANGGOTA TIM MENGEPUNG BOSS PROYEK!
                </div>
                <div class="sgd-battle-tech-title" style="color:<?php echo esc_attr( $br_finisher['primary'] ?? '#fff' ); ?>; text-shadow:0 0 12px <?php echo esc_attr( $br_finisher['trail'] ?? '#38bdf8' ); ?>;">
                    <?php echo esc_html( $br_finisher['name'] ?? 'Teknisi' ); ?> menebas Boss <span>« <?php echo esc_html( $boss_raid['project_name'] ?? 'Proyek' ); ?> »</span> dengan <?php echo esc_html( $br_finisher['tech'] ?? 'CYCLONE SLASH' ); ?>!
                </div>
            </div>

            <!-- 16-Bit Boss Surround Arena Stage -->
            <div class="sgd-battle-arena-stage sgd-boss-raid-stage" id="sgd-boss-raid-stage">
                <div class="sgd-battle-sky-stars"></div>
                <div class="sgd-battle-grid-floor"></div>
                <div class="sgd-battle-impact-flash"></div>

                <!-- Tactical Surround Magic Ring under the Boss -->
                <div class="sgd-raid-surround-ring"></div>

                <!-- ALL TASK MEMBERS SURROUNDING THE PROJECT BOSS AVATAR -->
                <?php foreach ( $br_party as $pm ):
                    $is_fin = ! empty( $pm['is_finisher'] );
                    if ( $is_fin ) {
                        $sx = 19;
                        $sy = 64;
                        $flip = false;
                    } else {
                        $slot = $ally_slots[ $ally_idx % count( $ally_slots ) ];
                        $sx = $slot['x'];
                        $sy = $slot['y'];
                        $flip = $slot['flip'];
                        $ally_idx++;
                    }
                ?>
                    <div class="sgd-raid-member-unit <?php echo $is_fin ? 'is-finisher' : 'is-ally'; ?> <?php echo $flip ? 'is-flipped' : ''; ?>"
                         style="left:<?php echo (int) $sx; ?>%; top:<?php echo (int) $sy; ?>%;">
                        <?php if ( $is_fin ): ?>
                            <span class="sgd-raid-finisher-tag">⚔️ PENEBAS</span>
                            <div class="sgd-raid-hero-afterimage">
                                <?php echo sgd_render_pixel_hero_battle_svg( $pm['rpg_class'] ?? 'warrior', 92 ); ?>
                            </div>
                        <?php endif; ?>
                        <div class="sgd-raid-member-sprite">
                            <?php echo sgd_render_pixel_hero_battle_svg( $pm['rpg_class'] ?? 'warrior', $is_fin ? 92 : 76 ); ?>
                        </div>
                        <div class="sgd-raid-member-shadow"></div>
                        <div class="sgd-raid-member-name">
                            <?php echo esc_html( $pm['name'] ?? 'Hero' ); ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <!-- CENTER: PROJECT BOSS AVATAR + RTS CONSTRUCTION BUILDING + LIVE HP BAR -->
                <div class="sgd-raid-boss-center <?php echo $br_defeated ? 'will-defeat' : ''; ?>"
                     id="sgd-raid-boss-center"
                     style="--hp-before:<?php echo esc_attr( $br_pct_before ); ?>%; --hp-after:<?php echo esc_attr( $br_pct_after ); ?>%;">
                    <!-- Boss Name & Live Draining HP Bar -->
                    <div class="sgd-raid-boss-hud">
                        <div class="sgd-raid-boss-name">
                            👹 <?php echo esc_html( $boss_raid['boss_name'] ?? 'Boss Proyek' ); ?>
                            <span class="sgd-raid-boss-proj">• <?php echo esc_html( wp_html_excerpt( $boss_raid['project_name'] ?? '', 26, '…' ) ); ?></span>
                        </div>
                        <div class="sgd-raid-hp-track">
                            <div class="sgd-raid-hp-ghost" id="sgd-raid-hp-ghost" style="width:<?php echo esc_attr( $br_pct_before ); ?>%;"></div>
                            <div class="sgd-raid-hp-fill" id="sgd-raid-hp-fill" style="width:<?php echo esc_attr( $br_pct_before ); ?>%;"></div>
                        </div>
                        <div class="sgd-raid-hp-readout">
                            <span>HP BOSS:</span>
                            <strong id="sgd-raid-hp-counter"><?php echo number_format( $br_hp_before ); ?></strong> / <?php echo number_format( $br_max_hp ); ?> HP
                        </div>
                    </div>

                    <!-- Boss Avatar + RTS Construction Building Stage -->
                    <div class="sgd-raid-boss-body">
                        <div class="sgd-raid-boss-sprites">
                            <!-- RTS Building behind/beside Boss (upgrades if stage increased!) -->
                            <div class="sgd-raid-building-badge <?php echo $br_stage_up ? 'is-upgrading' : ''; ?>">
                                <span class="sgd-raid-bldg-before">
                                    <?php echo function_exists( 'sgd_render_rts_building_svg' ) ? sgd_render_rts_building_svg( $br_stage_before, 68 ) : ''; ?>
                                </span>
                                <?php if ( $br_stage_up ): ?>
                                    <span class="sgd-raid-bldg-after">
                                        <?php echo function_exists( 'sgd_render_rts_building_svg' ) ? sgd_render_rts_building_svg( $br_stage_after, 68 ) : ''; ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <!-- 16-Bit Chrono Trigger Project Boss Avatar -->
                            <div class="sgd-raid-boss-avatar-wrap">
                                <?php echo sgd_render_project_boss_svg( $boss_raid['boss_style'] ?? 'iron_golem', 124 ); ?>
                            </div>
                        </div>

                        <!-- 16-Bit Diagonal Pixel Sword Slash Arc -->
                        <div class="sgd-battle-slash-fx-layer">
                            <?php echo sgd_render_pixel_slash_arc_svg( $br_class ); ?>
                        </div>

                        <!-- Pixel Impact Sparks -->
                        <div class="sgd-battle-sparks-burst">
                            <span class="sgd-bspark s1" style="background:<?php echo esc_attr( $br_finisher['primary'] ?? '#fff' ); ?>;"></span>
                            <span class="sgd-bspark s2" style="background:<?php echo esc_attr( $br_finisher['trail'] ?? '#38bdf8' ); ?>;"></span>
                            <span class="sgd-bspark s3" style="background:#ffd700;"></span>
                            <span class="sgd-bspark s4" style="background:<?php echo esc_attr( $br_finisher['primary'] ?? '#fff' ); ?>;"></span>
                            <span class="sgd-bspark s5" style="background:<?php echo esc_attr( $br_finisher['trail'] ?? '#38bdf8' ); ?>;"></span>
                            <span class="sgd-bspark s6" style="background:#ff6b35;"></span>
                            <span class="sgd-bspark s7" style="background:#ffd700;"></span>
                            <span class="sgd-bspark s8" style="background:#ffffff;"></span>
                        </div>

                        <!-- Floating SNES Damage Popup -->
                        <div class="sgd-battle-dmg-popup sgd-raid-dmg-popup">
                            <span class="sgd-battle-dmg-crit">RANK <?php echo esc_html( $boss_raid['quest_rank'] ?? 'F' ); ?> HIT!</span>
                            <span class="sgd-battle-dmg-num">-<?php echo number_format( $br_dmg ); ?> HP!</span>
                        </div>
                    </div>

                    <div class="sgd-battle-ground-shadow sgd-raid-boss-shadow"></div>
                </div>

                <!-- Post-Slash Banner (Boss Defeated OR Construction Stage Upgrade OR Solid Hit) -->
                <div class="sgd-battle-victory-banner sgd-raid-result-banner">
                    <?php if ( $br_defeated ): ?>
                        <div class="sgd-battle-victory-stamp">★ BOSS PROYEK DIKALAHKAN! GEDUNG 100% SELESAI! ★</div>
                    <?php elseif ( $br_stage_up ): ?>
                        <div class="sgd-battle-victory-stamp">🏗️ KONSTRUKSI NAIK TAHAP: <?php echo esc_html( strtoupper( $boss_raid['stage_after_lbl'] ?? 'TAHAP BARU' ) ); ?>!</div>
                    <?php else: ?>
                        <div class="sgd-battle-victory-stamp">⚔️ TEBASAN BERHASIL! BOSS -<?php echo number_format( $br_dmg ); ?> HP! ⚔️</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Bottom Chrono Trigger Party & Damage Summary HUD -->
            <div class="sgd-ct-dialog-bar sgd-battle-bottom-hud sgd-raid-bottom-hud">
                <div class="sgd-raid-party-strip">
                    <?php foreach ( $br_party as $pm ): ?>
                        <div class="sgd-raid-party-chip <?php echo ! empty( $pm['is_finisher'] ) ? 'is-finisher' : ''; ?>">
                            <span class="sgd-pixel-portrait-wrap">
                                <?php echo sgd_render_pixel_portrait( $pm['avatar'] ?? '⚔️', 34 ); ?>
                            </span>
                            <div>
                                <div class="sgd-raid-party-name">
                                    <?php echo esc_html( $pm['name'] ?? 'Hero' ); ?>
                                    <?php if ( ! empty( $pm['is_finisher'] ) ): ?>
                                        <span class="sgd-raid-fin-star">⚔️</span>
                                    <?php endif; ?>
                                </div>
                                <div class="sgd-raid-party-lv">LV.<?php echo (int) ( $pm['level'] ?? 1 ); ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="sgd-battle-rewards-strip">
                    <span class="sgd-battle-reward-chip streak">💥 -<?php echo number_format( $br_dmg ); ?> Boss HP</span>
                    <span class="sgd-battle-reward-chip xp">❤️ Sisa: <?php echo number_format( $br_hp_after ); ?> HP</span>
                </div>

                <div class="sgd-battle-controls">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" id="sgd-boss-raid-replay-btn" title="Putar Ulang Animasi Raid">
                        🔁 Replay
                    </button>
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-gold" id="sgd-boss-raid-close-btn">
                        ⚔️ Lanjutkan
                    </button>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ( ! empty( $boss_attack ) && function_exists( 'sgd_render_project_boss_svg' ) && function_exists( 'sgd_render_pixel_hero_battle_svg' ) ):
    $ba_hero       = $boss_attack['hero'] ?? [];
    $ba_class      = $ba_hero['rpg_class'] ?? 'warrior';
    $ba_max_hp     = max( 1, (int) ( $boss_attack['max_hp'] ?? 100 ) );
    $ba_hp_before  = max( 0, (int) ( $boss_attack['hp_before'] ?? $ba_max_hp ) );
    $ba_hp_after   = max( 0, (int) ( $boss_attack['hp_after'] ?? 0 ) );
    $ba_pct_before = max( 0, min( 100, round( ( $ba_hp_before / $ba_max_hp ) * 100, 1 ) ) );
    $ba_pct_after  = max( 0, min( 100, round( ( $ba_hp_after / $ba_max_hp ) * 100, 1 ) ) );
    $ba_dmg        = max( 1, (int) ( $boss_attack['damage'] ?? 25 ) );
    $ba_rank       = strtoupper( trim( (string) ( $boss_attack['quest_rank'] ?? 'D' ) ) );
    $ba_daily_dmg  = max( 1, (int) ( $boss_attack['daily_damage'] ?? $ba_dmg ) );
    $ba_days_hit   = max( 1, (int) ( $boss_attack['days_charged'] ?? 1 ) );
    $ba_total_days = max( $ba_days_hit, (int) ( $boss_attack['total_days_overdue'] ?? $ba_days_hit ) );
    $ba_task_cnt   = max( 1, (int) ( $boss_attack['task_count'] ?? 1 ) );
    $ba_is_ko      = ! empty( $boss_attack['is_ko'] );
    $ba_is_preview = ! empty( $boss_attack['is_preview'] );
?>
    <!-- 16-BIT PROJECT BOSS COUNTER-ATTACK (DAILY UNFINISHED TASK PENALTY SCALED BY QUEST RANK -> USER HP REDUCED!) -->
    <div class="sgd-battle-slash-backdrop sgd-boss-attack-backdrop is-playing"
         id="sgd-boss-attack-overlay"
         role="dialog"
         aria-modal="true"
         aria-label="Project Boss Counter-Attack"
         data-hp-before="<?php echo (int) $ba_hp_before; ?>"
         data-hp-after="<?php echo (int) $ba_hp_after; ?>"
         data-max-hp="<?php echo (int) $ba_max_hp; ?>"
         data-pct-before="<?php echo esc_attr( $ba_pct_before ); ?>"
         data-pct-after="<?php echo esc_attr( $ba_pct_after ); ?>"
         data-is-ko="<?php echo $ba_is_ko ? '1' : '0'; ?>">
        <div class="sgd-battle-slash-window sgd-boss-attack-window">
            <!-- Top Crimson SNES Warning Bar -->
            <div class="sgd-ct-dialog-bar sgd-battle-tech-header sgd-boss-atk-header">
                <div class="sgd-battle-tech-kicker" style="color:#fca5a5;">
                    👹 <?php echo $ba_is_preview
                        ? 'PREVIEW SERANGAN BOSS • PENALTI HARIAN RANK ' . esc_html( $ba_rank ) . ' (-' . $ba_daily_dmg . ' HP/HARI)'
                        : 'TUGAS BELUM SELESAI (HARI KE-' . $ba_total_days . ' • RANK ' . esc_html( $ba_rank ) . ') — BOSS PROYEK MENYERANG!'; ?>
                </div>
                <div class="sgd-battle-tech-title" style="color:#fecaca; text-shadow:0 0 14px rgba(239,68,68,0.85);">
                    <?php echo esc_html( $boss_attack['boss_name'] ?? 'Boss Proyek' ); ?> melancarkan <span>« <?php echo esc_html( $boss_attack['boss_tech'] ?? 'PENALTY STRIKE' ); ?> »</span> pada <?php echo esc_html( $ba_hero['name'] ?? 'Teknisi' ); ?>!
                </div>
            </div>

            <!-- 16-Bit Crimson Counter-Attack Arena -->
            <div class="sgd-battle-arena-stage sgd-boss-attack-stage" id="sgd-boss-attack-stage">
                <div class="sgd-battle-sky-stars"></div>
                <div class="sgd-battle-grid-floor sgd-boss-atk-floor"></div>
                <div class="sgd-boss-atk-flash"></div>

                <!-- LEFT: TARGETED USER HERO AVATAR + LIVE DRAINING HP BAR -->
                <div class="sgd-batk-hero-unit <?php echo $ba_is_ko ? 'will-ko' : ''; ?>">
                    <div class="sgd-batk-hero-hud">
                        <div class="sgd-batk-hero-name">
                            <?php echo esc_html( $ba_hero['name'] ?? 'Hero' ); ?>
                            <span class="sgd-batk-hero-lv">LV.<?php echo (int) ( $ba_hero['level'] ?? 1 ); ?></span>
                        </div>
                        <div class="sgd-batk-hp-track">
                            <div class="sgd-batk-hp-ghost" id="sgd-batk-hp-ghost" style="width:<?php echo esc_attr( $ba_pct_before ); ?>%;"></div>
                            <div class="sgd-batk-hp-fill" id="sgd-batk-hp-fill" style="width:<?php echo esc_attr( $ba_pct_before ); ?>%;"></div>
                        </div>
                        <div class="sgd-batk-hp-readout">
                            <span>❤️ HP ANDA:</span>
                            <strong id="sgd-batk-hp-counter"><?php echo (int) $ba_hp_before; ?></strong> / <?php echo (int) $ba_max_hp; ?>
                        </div>
                    </div>

                    <div class="sgd-batk-hero-body">
                        <div class="sgd-batk-hero-sprite">
                            <?php echo sgd_render_pixel_hero_battle_svg( $ba_class, 108 ); ?>
                        </div>
                        <!-- Crimson Boss Claw / Energy Slash FX across User Avatar -->
                        <div class="sgd-batk-claw-fx" aria-hidden="true">
                            <svg viewBox="0 0 120 120" width="126" height="126" shape-rendering="crispEdges">
                                <polygon points="102,12 114,22 26,108 14,98" fill="#ef4444" opacity="0.92"/>
                                <polygon points="96,18 104,24 24,102 18,96" fill="#fef08a"/>
                                <polygon points="82,6 92,14 14,88 6,80" fill="#dc2626" opacity="0.85"/>
                                <polygon points="110,32 118,40 42,114 34,106" fill="#b91c1c" opacity="0.85"/>
                            </svg>
                        </div>
                        <!-- Crimson Impact Sparks -->
                        <div class="sgd-batk-sparks">
                            <span class="sgd-bspark s1" style="background:#ef4444;"></span>
                            <span class="sgd-bspark s2" style="background:#fef08a;"></span>
                            <span class="sgd-bspark s3" style="background:#f97316;"></span>
                            <span class="sgd-bspark s4" style="background:#ffffff;"></span>
                            <span class="sgd-bspark s5" style="background:#dc2626;"></span>
                            <span class="sgd-bspark s6" style="background:#fde047;"></span>
                        </div>
                        <!-- Floating Red Damage Number -->
                        <div class="sgd-batk-dmg-popup">
                            <span class="sgd-batk-dmg-tag">⚔️ RANK <?php echo esc_html( $ba_rank ); ?> • <?php echo $ba_days_hit > 1 ? $ba_days_hit . ' HARI TERLEWAT!' : 'HARI KE-' . $ba_total_days . ' BELUM SELESAI!'; ?></span>
                            <span class="sgd-batk-dmg-num">-<?php echo (int) $ba_dmg; ?> HP!</span>
                        </div>
                    </div>
                    <div class="sgd-battle-ground-shadow"></div>
                </div>

                <!-- RIGHT: ATTACKING 16-BIT PROJECT BOSS AVATAR -->
                <div class="sgd-batk-boss-unit">
                    <div class="sgd-batk-boss-aura"></div>
                    <div class="sgd-batk-boss-afterimage">
                        <?php echo sgd_render_project_boss_svg( $boss_attack['boss_style'] ?? 'iron_golem', 142 ); ?>
                    </div>
                    <div class="sgd-batk-boss-sprite">
                        <?php echo sgd_render_project_boss_svg( $boss_attack['boss_style'] ?? 'iron_golem', 142 ); ?>
                    </div>
                    <div class="sgd-batk-boss-label">
                        👹 <?php echo esc_html( $boss_attack['boss_name'] ?? 'Boss Proyek' ); ?>
                        <small><?php echo esc_html( wp_html_excerpt( $boss_attack['project_name'] ?? '', 28, '…' ) ); ?></small>
                    </div>
                </div>

                <!-- Post-Attack Result Banner -->
                <div class="sgd-battle-victory-banner sgd-batk-result-banner">
                    <?php if ( $ba_is_ko ): ?>
                        <div class="sgd-battle-victory-stamp sgd-batk-stamp-ko">💀 KO! HP 0/<?php echo (int) $ba_max_hp; ?> — MANAGER ANDA TELAH DIBERITAHU! 💀</div>
                    <?php else: ?>
                        <div class="sgd-battle-victory-stamp sgd-batk-stamp-hit">👹 BOSS MENYERANG! HP ANDA -<?php echo (int) $ba_dmg; ?> HP (SISA <?php echo (int) $ba_hp_after; ?> HP)</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Bottom Summary HUD -->
            <div class="sgd-ct-dialog-bar sgd-battle-bottom-hud sgd-raid-bottom-hud">
                <div style="display:flex; align-items:center; gap:10px; min-width:0;">
                    <span class="sgd-pixel-portrait-wrap">
                        <?php echo sgd_render_pixel_portrait( $ba_hero['avatar'] ?? '⚔️', 38 ); ?>
                    </span>
                    <div style="min-width:0;">
                        <div style="font-size:12px; font-weight:800; color:#fecaca;">
                            Tugas (Rank <?php echo esc_html( $ba_rank ); ?>): <?php echo esc_html( wp_html_excerpt( $boss_attack['task_title'] ?? 'Tugas', 42, '…' ) ); ?><?php echo $ba_task_cnt > 1 ? ' (+' . ( $ba_task_cnt - 1 ) . ' tugas lainnya)' : ''; ?>
                        </div>
                        <div style="font-size:11px; color:#cbd5e1;">
                            <?php echo $ba_is_preview
                                ? 'Mode Preview — Rank ' . esc_html( $ba_rank ) . ' mengurangi -' . $ba_daily_dmg . ' HP setiap hari belum selesai (HP asli tidak dikurangi).'
                                : 'Rank ' . esc_html( $ba_rank ) . ' mengurangi -' . $ba_daily_dmg . ' HP setiap hari hingga tugas selesai/disubmit!'; ?>
                        </div>
                    </div>
                </div>

                <div class="sgd-battle-rewards-strip">
                    <span class="sgd-battle-reward-chip" style="background:rgba(127,29,29,0.55); border-color:#f87171; color:#fecaca;">⚔️ Rank <?php echo esc_html( $ba_rank ); ?> (-<?php echo (int) $ba_daily_dmg; ?>/hari)</span>
                    <span class="sgd-battle-reward-chip" style="background:rgba(220,38,38,0.28); border-color:#ef4444; color:#fecaca;">💥 -<?php echo (int) $ba_dmg; ?> User HP</span>
                    <span class="sgd-battle-reward-chip" style="background:rgba(15,23,42,0.7); border-color:#f87171; color:#ffffff;"><?php echo $ba_is_ko ? '💀 0 HP (KO)' : '❤️ Sisa: ' . (int) $ba_hp_after . '/' . (int) $ba_max_hp . ' HP'; ?></span>
                </div>

                <div class="sgd-battle-controls">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" id="sgd-boss-attack-replay-btn">
                        🔁 Replay
                    </button>
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-red" id="sgd-boss-attack-close-btn">
                        🛡️ Mengerti
                    </button>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ( ! empty( $slash_battle ) && function_exists( 'sgd_render_pixel_hero_battle_svg' ) ):
    $sb_class = $slash_battle['hero_class'] ?? 'warrior';
    $sb_tech  = function_exists( 'sgd_get_class_slash_tech' ) ? sgd_get_class_slash_tech( $sb_class ) : [ 'tech' => 'CYCLONE SLASH', 'primary' => '#fff', 'trail' => '#38bdf8', 'edge' => '#2563eb' ];
    $sb_icon  = ! empty( $slash_battle['task_icon'] ) ? $slash_battle['task_icon'] : 'scroll';
?>
    <!-- 16-BIT CHRONO TRIGGER HERO SLASHING QUEST VICTORY OVERLAY -->
    <div class="sgd-battle-slash-backdrop is-playing" id="sgd-battle-slash-overlay" role="dialog" aria-modal="true" aria-label="Quest Completed Battle Slash">
        <div class="sgd-battle-slash-window">
            <!-- Top SNES Chrono Trigger Tech Box -->
            <div class="sgd-ct-dialog-bar sgd-battle-tech-header">
                <div class="sgd-battle-tech-kicker">⚔️ TECH ACTIVATED • 16-BIT VICTORY FINISH</div>
                <div class="sgd-battle-tech-title" style="color:<?php echo esc_attr( $sb_tech['primary'] ); ?>; text-shadow:0 0 12px <?php echo esc_attr( $sb_tech['trail'] ); ?>;">
                    <?php echo esc_html( $slash_battle['hero_name'] ); ?> uses <span>« <?php echo esc_html( $sb_tech['tech'] ); ?> »</span>!
                </div>
            </div>

            <!-- 16-Bit Battle Arena Stage -->
            <div class="sgd-battle-arena-stage" id="sgd-battle-arena-stage">
                <!-- Retro SNES Starfield & Perspective Battle Floor -->
                <div class="sgd-battle-sky-stars"></div>
                <div class="sgd-battle-grid-floor"></div>
                <div class="sgd-battle-impact-flash"></div>

                <!-- LEFT: USER 16-BIT HERO AVATAR FIGHTER -->
                <div class="sgd-battle-hero-fighter" id="sgd-battle-hero-fighter">
                    <div class="sgd-battle-hero-afterimage">
                        <?php echo sgd_render_pixel_hero_battle_svg( $sb_class, 132 ); ?>
                    </div>
                    <div class="sgd-battle-hero-sprite-inner">
                        <?php echo sgd_render_pixel_hero_battle_svg( $sb_class, 132 ); ?>
                    </div>
                    <div class="sgd-battle-ground-shadow"></div>
                </div>

                <!-- RIGHT: QUEST / TASK 16-BIT AVATAR TARGET -->
                <div class="sgd-battle-quest-target" id="sgd-battle-quest-target">
                    <!-- Quest Boss Name & HP Bar -->
                    <div class="sgd-battle-target-hud">
                        <div class="sgd-battle-target-name" title="<?php echo esc_attr( $slash_battle['task_title'] ); ?>">
                            <?php echo esc_html( mb_strimwidth( $slash_battle['task_title'], 0, 34, '…' ) ); ?>
                        </div>
                        <div class="sgd-battle-hp-track">
                            <div class="sgd-battle-hp-fill"></div>
                        </div>
                    </div>

                    <!-- Quest 16-Bit Avatar Icon + Slash VFX -->
                    <div class="sgd-battle-target-body">
                        <div class="sgd-battle-quest-avatar-wrap">
                            <?php echo sgd_render_pixel_quest_icon( $sb_icon, 108, 'sgd-battle-quest-icon-svg' ); ?>
                        </div>

                        <!-- 16-Bit Diagonal Pixel Sword Slash Arc -->
                        <div class="sgd-battle-slash-fx-layer">
                            <?php echo sgd_render_pixel_slash_arc_svg( $sb_class ); ?>
                        </div>

                        <!-- Pixel Impact Sparks -->
                        <div class="sgd-battle-sparks-burst">
                            <span class="sgd-bspark s1" style="background:<?php echo esc_attr( $sb_tech['primary'] ); ?>;"></span>
                            <span class="sgd-bspark s2" style="background:<?php echo esc_attr( $sb_tech['trail'] ); ?>;"></span>
                            <span class="sgd-bspark s3" style="background:#ffd700;"></span>
                            <span class="sgd-bspark s4" style="background:<?php echo esc_attr( $sb_tech['primary'] ); ?>;"></span>
                            <span class="sgd-bspark s5" style="background:<?php echo esc_attr( $sb_tech['trail'] ); ?>;"></span>
                            <span class="sgd-bspark s6" style="background:#ff6b35;"></span>
                            <span class="sgd-bspark s7" style="background:#ffd700;"></span>
                            <span class="sgd-bspark s8" style="background:#ffffff;"></span>
                        </div>

                        <!-- Floating SNES Damage Popup -->
                        <div class="sgd-battle-dmg-popup">
                            <span class="sgd-battle-dmg-crit">CRITICAL!</span>
                            <span class="sgd-battle-dmg-num"><?php echo number_format( (int) ( $slash_battle['damage'] ?? 9999 ) ); ?>!</span>
                        </div>
                    </div>

                    <div class="sgd-battle-ground-shadow sgd-battle-target-shadow"></div>
                </div>

                <!-- Victory Banner Overlay (appears after quest shatters) -->
                <div class="sgd-battle-victory-banner">
                    <div class="sgd-battle-victory-stamp">★ QUEST VANQUISHED! ★</div>
                </div>
            </div>

            <!-- Bottom Chrono Trigger ATB Status & Reward Footer -->
            <div class="sgd-ct-dialog-bar sgd-battle-bottom-hud">
                <div class="sgd-battle-party-slot">
                    <span class="sgd-pixel-portrait-wrap">
                        <?php echo sgd_render_pixel_portrait( $slash_battle['hero_avatar'] ?? '⚔️', 44 ); ?>
                    </span>
                    <div class="sgd-battle-party-meta">
                        <div class="sgd-battle-party-name">
                            <?php echo esc_html( $slash_battle['hero_name'] ); ?>
                            <span class="sgd-battle-party-lv">LV.<?php echo (int) ( $slash_battle['hero_level'] ?? 1 ); ?></span>
                        </div>
                        <div class="sgd-battle-atb-row">
                            <span class="sgd-battle-atb-lbl">ATB</span>
                            <span class="sgd-battle-atb-track"><span class="sgd-battle-atb-fill"></span></span>
                            <span class="sgd-battle-atb-max">MAX</span>
                        </div>
                    </div>
                </div>

                <div class="sgd-battle-rewards-strip">
                    <?php if ( ! empty( $slash_battle['reward_xp'] ) ): ?>
                        <span class="sgd-battle-reward-chip xp">+<?php echo number_format( (int) $slash_battle['reward_xp'] ); ?> XP ⭐</span>
                    <?php endif; ?>
                    <?php if ( ! empty( $slash_battle['reward_diamonds'] ) ): ?>
                        <span class="sgd-battle-reward-chip gem">+<?php echo number_format( (int) $slash_battle['reward_diamonds'] ); ?> 💎</span>
                    <?php endif; ?>
                    <?php if ( ! empty( $slash_battle['streak_count'] ) && (int) $slash_battle['streak_count'] > 0 ): ?>
                        <span class="sgd-battle-reward-chip streak">🔥 <?php echo (int) $slash_battle['streak_count']; ?>d Streak</span>
                    <?php endif; ?>
                </div>

                <div class="sgd-battle-controls">
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" id="sgd-battle-replay-btn" title="Replay 16-Bit Slash Animation">
                        🔁 Replay
                    </button>
                    <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-gold" id="sgd-battle-close-btn">
                        ⚔️ Claim Victory
                    </button>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ( ! empty( $pending_achievements ) ): ?>
    <?php foreach ( $pending_achievements as $ach_alert ): ?>
        <!-- GILDED WORLD OF WARCRAFT ACHIEVEMENT UNLOCKED OVERLAY -->
        <div class="sgd-gilded-celebration-backdrop" id="sgd-gilded-alert-<?php echo esc_attr( $ach_alert->id ); ?>">
            <div class="sgd-gilded-sunburst"></div>
            <div class="sgd-gilded-sparks-container">
                <span class="sgd-spark spark-1">✨</span>
                <span class="sgd-spark spark-2">⭐</span>
                <span class="sgd-spark spark-3">✦</span>
                <span class="sgd-spark spark-4">🌟</span>
                <span class="sgd-spark spark-5">✧</span>
                <span class="sgd-spark spark-6">✨</span>
            </div>

            <div class="sgd-gilded-achievement-box">
                <!-- Ornate corner filigrees -->
                <div class="sgd-gilded-corner corner-tl">
                    <span class="sgd-theme-text-wow">⚜️</span>
                    <span class="sgd-theme-text-genshin">✦</span>
                    <span class="sgd-theme-text-hearthstone">🎴</span>
                </div>
                <div class="sgd-gilded-corner corner-tr">
                    <span class="sgd-theme-text-wow">⚜️</span>
                    <span class="sgd-theme-text-genshin">✦</span>
                    <span class="sgd-theme-text-hearthstone">🎴</span>
                </div>
                <div class="sgd-gilded-corner corner-bl">
                    <span class="sgd-theme-text-wow">⚜️</span>
                    <span class="sgd-theme-text-genshin">✦</span>
                    <span class="sgd-theme-text-hearthstone">🎴</span>
                </div>
                <div class="sgd-gilded-corner corner-br">
                    <span class="sgd-theme-text-wow">⚜️</span>
                    <span class="sgd-theme-text-genshin">✦</span>
                    <span class="sgd-theme-text-hearthstone">🎴</span>
                </div>

                <!-- Shield Crest Header -->
                <div class="sgd-gilded-shield-wrap">
                    <div class="sgd-gilded-crest-shield">
                        <span class="sgd-gilded-crest-icon"><?php echo esc_html( $ach_alert->icon ?: '🏆' ); ?></span>
                    </div>
                </div>

                <div class="sgd-gilded-badge-header">
                    <span class="sgd-theme-text-wow">★ GUILD FEAT OF STRENGTH ★</span>
                    <span class="sgd-theme-text-genshin">✦ WONDERS OF THE WORLD ✦</span>
                    <span class="sgd-theme-text-hearthstone">🎴 HALL OF FAME LEGENDARY FEAT 🎴</span>
                </div>

                <h2 class="sgd-gilded-main-title">
                    ✨ ACHIEVEMENT UNLOCKED! ✨
                </h2>

                <div class="sgd-gilded-divider"></div>

                <div class="sgd-gilded-ach-name">
                    « <?php echo esc_html( $ach_alert->title ); ?> »
                </div>

                <p class="sgd-gilded-ach-desc">
                    <?php echo esc_html( $ach_alert->description ); ?>
                </p>

                <?php if ( $ach_alert->reward_diamonds > 0 ): ?>
                    <div class="sgd-gilded-reward-pill">
                        <span class="sgd-theme-text-wow" style="font-size:18px;">💎</span>
                        <span class="sgd-theme-text-genshin" style="font-size:18px;">✦</span>
                        <span class="sgd-theme-text-hearthstone" style="font-size:18px;">💠</span>
                        <span>
                            +<?php echo number_format( $ach_alert->reward_diamonds ); ?> 
                            <span class="sgd-theme-text-wow">DIAMONDS</span>
                            <span class="sgd-theme-text-genshin">PRIMOGEMS</span>
                            <span class="sgd-theme-text-hearthstone">ARCANE MANA</span> AWARDED!
                        </span>
                        <span class="sgd-theme-text-wow" style="font-size:18px;">💎</span>
                        <span class="sgd-theme-text-genshin" style="font-size:18px;">✦</span>
                        <span class="sgd-theme-text-hearthstone" style="font-size:18px;">💠</span>
                    </div>
                <?php endif; ?>

                <div class="sgd-gilded-footer-actions">
                    <form method="post" class="sgd-gilded-dismiss-form">
                        <input type="hidden" name="sgd_action" value="sgd_dismiss_achievement_alert">
                        <input type="hidden" name="achievement_id" value="<?php echo esc_attr( $ach_alert->id ); ?>">
                        <input type="hidden" name="redirect_to" value="<?php echo esc_attr( sanitize_text_field( $_GET['sgd_page'] ?? '' ) ); ?>">
                        <button type="submit" class="sgd-gilded-claim-btn">
                            <span class="sgd-theme-text-wow">🏆 CLAIM GLORY & ACCEPT HONOR 🏆</span>
                            <span class="sgd-theme-text-genshin">✦ CLAIM PRIMOGEMS & PROCEED ✦</span>
                            <span class="sgd-theme-text-hearthstone">🎴 CLAIM MANA & ADD TO COLLECTION 🎴</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<!-- PHOTO PROOF UPLOAD MODAL FOR "SUBMIT WORK" -->
<div class="sgd-modal-backdrop" id="sgd-finish-modal">
    <div class="sgd-modal-box">
        <div class="sgd-modal-header">
            <h3 class="sgd-modal-title">📤 Kirim Bukti Kerja (Submitted)</h3>
            <button type="button" class="sgd-modal-close">&times;</button>
        </div>

        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="sgd_action" value="sgd_finish_job">
            <input type="hidden" name="task_id" id="sgd-modal-task-id" value="0">

            <div class="sgd-modal-body">
                <div class="sgd-submit-summary-card">
                    <div style="font-size:11px; font-weight:700; letter-spacing:0.6px; text-transform:uppercase; color:var(--sgd-amber);">PEKERJAAN YANG DISUBMIT:</div>
                    <div id="sgd-modal-task-title" style="font-size:16px; font-weight:700; margin-top:3px;">
                        Judul Pekerjaan
                    </div>
                    <div style="font-size:12px; color:var(--sgd-gold); font-weight:600; margin-top:4px;">
                        Apresiasi setelah terverifikasi: <span id="sgd-modal-reward-display">+200 XP</span>
                    </div>
                    <div style="font-size:11px; color:var(--sgd-text-muted); margin-top:4px;">
                        ℹ️ Pengiriman bukti foto mengubah status menjadi <strong>Submitted</strong> (menunggu verifikasi supervisor — belum dihitung selesai).
                    </div>
                </div>

                <div class="sgd-form-group">
                    <label class="sgd-form-label">Lampirkan Foto Bukti Pengerjaan *</label>
                    <div class="sgd-upload-dropzone" id="sgd-upload-dropzone">
                        <div style="font-size:28px;">📷</div>
                        <div style="font-size:12px; font-weight:700; color:var(--sgd-forest); margin-top:6px;">
                            KLIK UNTUK UNGGAH ATAU SERET FOTO BUKTI KERJA
                        </div>
                        <div style="font-size:11px; color:var(--sgd-text-muted); margin-top:4px;">Mendukung PNG, JPG, JPEG, WebP</div>
                        <input type="file" name="proof_photo" id="sgd-proof-photo-input" accept="image/*" required>
                        <img id="sgd-proof-preview-img" class="sgd-preview-image" alt="Proof Preview">
                    </div>
                </div>

                <div class="sgd-form-group">
                    <label class="sgd-form-label">Catatan Pengerjaan / Kondisi Lapangan (Opsional)</label>
                    <textarea name="proof_notes" rows="2" class="sgd-form-textarea" placeholder="Contoh: Panel selesai dicek, tekanan normal, atau catatan kendala spare part..."></textarea>
                </div>

                <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:18px;">
                    <button type="button" class="sgd-btn sgd-btn-blue sgd-modal-cancel">Batal</button>
                    <button type="submit" class="sgd-btn sgd-btn-green">
                        📤 Kirim untuk Verifikasi (Submit)
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<footer class="sgd-footer">
    <div class="sgd-container">
        <div class="sgd-footer-brand">
            🌿 SUNGGIARDI CONSTRUCTION (SGD) — PORTAL OPERASIONAL & KINERJA
        </div>
        <div class="sgd-footer-sub">
            Hari Ini • Papan Kanban & Verifikasi Kerja • Pelacakan Blokir & Dependensi Part/Vendor • Apresiasi Tim
        </div>
    </div>
</footer>

<script src="<?php echo esc_url( SGD_PLUGIN_URL . '/assets/app.js' ); ?>?v=<?php echo time(); ?>"></script>
<?php wp_footer(); ?>
</body>
</html>
