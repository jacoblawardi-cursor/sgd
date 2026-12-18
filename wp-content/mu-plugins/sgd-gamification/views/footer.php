<?php
if ( ! defined( 'ABSPATH' ) ) exit;
?>

</div><!-- .sgd-container -->

<?php
$current_user_id = get_current_user_id();
$pending_achievements = $current_user_id ? sgd_get_pending_achievement_alerts( $current_user_id ) : [];
$slash_battle = ( $current_user_id && function_exists( 'sgd_pop_slash_animation' ) ) ? sgd_pop_slash_animation( $current_user_id ) : null;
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
            🌿 SINAR GRAHA MANDIRI (SGD) — PORTAL OPERASIONAL & KINERJA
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
