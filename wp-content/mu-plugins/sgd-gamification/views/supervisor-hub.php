<?php
/**
 * SGD Heroes 1.0 — Supervisor Hub
 * Handles:
 *  - ?sgd_page=bantuan-kendala (Figma 61:2950 Bantuan & Kendala + 61:3096 Tinjau Kendala)
 *  - ?sgd_page=tim             (Figma 61:2623 Supervisor — Tim)
 */
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! is_user_logged_in() ) {
    echo '<div class="sgd-flash-banner sgd-flash-error">⚠️ Silakan masuk terlebih dahulu.</div>';
    return;
}

global $wpdb;
$user_id    = get_current_user_id();
$can_manage = function_exists( 'sgd_user_can_manage_todo_list' ) ? sgd_user_can_manage_todo_list( $user_id ) : current_user_can( 'administrator' );
$page_mode  = sanitize_key( $_GET['sgd_page'] ?? 'bantuan-kendala' );
$ico        = function_exists( 'sgd_figma_icon' ) ? 'sgd_figma_icon' : null;
$todo_nonce = wp_create_nonce( 'sgd_todo_list_action' );
$hub_url    = function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( $page_mode ) : home_url( '/?sgd_page=' . $page_mode );
$todo_url   = function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( 'todo-list' ) : home_url( '/?sgd_page=todo-list' );

if ( function_exists( 'sgd_ensure_todo_list_schema' ) ) {
    sgd_ensure_todo_list_schema();
}

$t_todo = $wpdb->prefix . 'sgd_todo_list';
$t_proj = $wpdb->prefix . 'sgd_projects';

if ( $page_mode === 'tim' ) :
    // =========================================================================
    // FIGMA 61:2623 — SUPERVISOR TIM (TEAM HEALTH, HP & WORKLOAD)
    // =========================================================================
    $all_users = get_users( [ 'orderby' => 'display_name', 'order' => 'ASC' ] );
    $team_cards = [];
    $low_hp_cnt = 0;
    $active_total = 0;
    $blocked_total = 0;

    foreach ( $all_users as $u ) {
        $uid  = (int) $u->ID;
        $xp   = function_exists( 'sgd_get_user_xp_data' ) ? sgd_get_user_xp_data( $uid ) : [ 'level' => 1, 'faction' => 'SGD', 'percent' => 0 ];
        $hp   = function_exists( 'sgd_get_user_hp_data' ) ? sgd_get_user_hp_data( $uid ) : [ 'hp' => 100, 'max_hp' => 100, 'status' => 'healthy', 'percent' => 100 ];
        $tier = function_exists( 'sgd_get_user_role_tier' ) ? ucfirst( sgd_get_user_role_tier( $uid ) ) : 'Staff';
        $open_u = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$t_todo` WHERE assigned_to = %d AND status IN ('open', 'needs_revision')", $uid ) );
        $pend_u = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$t_todo` WHERE assigned_to = %d AND status = 'pending_verification'", $uid ) );
        $blk_u  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$t_todo` WHERE assigned_to = %d AND (status = 'blocked' OR (status IN ('open','needs_revision') AND help_status = 'requested'))", $uid ) );

        $hp_is_low = in_array( (string) ( $hp['status'] ?? 'healthy' ), [ 'warning', 'critical', 'ko' ], true );
        if ( $hp_is_low ) $low_hp_cnt++;
        $active_total  += $open_u;
        $blocked_total += $blk_u;

        $team_cards[] = [
            'user'     => $u,
            'initial'  => strtoupper( mb_substr( trim( $u->display_name ), 0, 1 ) ?: 'S' ),
            'tier'     => $tier,
            'level'    => (int) ( $xp['level'] ?? 1 ),
            'faction'  => (string) ( $xp['faction'] ?? '' ),
            'hp'       => (int) ( $hp['hp'] ?? 100 ),
            'max_hp'   => max( 1, (int) ( $hp['max_hp'] ?? 100 ) ),
            'hp_low'   => $hp_is_low,
            'hp_status'=> (string) ( $hp['status'] ?? 'healthy' ),
            'open'     => $open_u,
            'pending'  => $pend_u,
            'blocked'  => $blk_u,
        ];
    }
?>
<div class="sgd-fig-ops-wrap">
    <div class="sgd-fig-page-head" style="margin-bottom:0;">
        <div>
            <h1 class="sgd-fig-h1">Tim</h1>
            <p class="sgd-fig-sub">Pemantauan beban kerja, status HP, dan kendala anggota tim</p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="<?php echo esc_url( sgd_get_portal_url( 'bantuan-kendala' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">Bantuan &amp; Kendala</a>
            <a href="<?php echo esc_url( $todo_url ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">To Do List</a>
        </div>
    </div>

    <div class="sgd-fig-kpi-grid">
        <div class="sgd-fig-kpi-card">
            <div class="sgd-fig-kpi-top"><span class="sgd-fig-kpi-num"><?php echo count( $team_cards ); ?></span></div>
            <div class="sgd-fig-kpi-lbl">Anggota tim</div>
        </div>
        <div class="sgd-fig-kpi-card">
            <div class="sgd-fig-kpi-top"><span class="sgd-fig-kpi-num"><?php echo (int) $active_total; ?></span></div>
            <div class="sgd-fig-kpi-lbl">Tugas aktif</div>
        </div>
        <div class="sgd-fig-kpi-card">
            <div class="sgd-fig-kpi-top"><span class="sgd-fig-kpi-num" style="color:<?php echo $low_hp_cnt > 0 ? 'var(--fig-red-ink)' : 'var(--fig-forest)'; ?>;"><?php echo (int) $low_hp_cnt; ?></span></div>
            <div class="sgd-fig-kpi-lbl is-amber">HP rendah / KO</div>
        </div>
    </div>

    <div class="sgd-fig-team-grid">
        <?php foreach ( $team_cards as $tc ): ?>
            <div class="sgd-fig-card" style="display:flex; flex-direction:column; gap:10px;">
                <div style="display:flex; align-items:center; justify-content:space-between; gap:10px;">
                    <div style="display:flex; align-items:center; gap:10px; min-width:0;">
                        <span class="sgd-fig-monogram" style="width:38px; height:38px; font-size:16px; background:var(--fig-forest);"><?php echo esc_html( $tc['initial'] ); ?></span>
                        <div style="min-width:0;">
                            <div class="sgd-fig-row-title" style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?php echo esc_html( $tc['user']->display_name ); ?></div>
                            <div class="sgd-fig-row-sub">Lv.<?php echo (int) $tc['level']; ?> &middot; <?php echo esc_html( $tc['tier'] ); ?><?php echo $tc['faction'] !== '' ? ' · ' . esc_html( $tc['faction'] ) : ''; ?></div>
                        </div>
                    </div>
                    <span class="sgd-fig-pill <?php echo $tc['hp_low'] ? 'is-red' : 'is-green'; ?>">HP <?php echo (int) $tc['hp']; ?>/<?php echo (int) $tc['max_hp']; ?></span>
                </div>

                <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:6px; text-align:center; background:var(--fig-surface-soft); border-radius:9px; padding:7px 6px;">
                    <div>
                        <div style="font-size:15px; font-weight:700; color:var(--fig-ink);"><?php echo (int) $tc['open']; ?></div>
                        <div style="font-size:10.5px; color:var(--fig-muted);">Aktif</div>
                    </div>
                    <div>
                        <div style="font-size:15px; font-weight:700; color:var(--fig-amber-ink);"><?php echo (int) $tc['pending']; ?></div>
                        <div style="font-size:10.5px; color:var(--fig-muted);">Verifikasi</div>
                    </div>
                    <div>
                        <div style="font-size:15px; font-weight:700; color:<?php echo $tc['blocked'] > 0 ? 'var(--fig-red-ink)' : 'var(--fig-muted)'; ?>;"><?php echo (int) $tc['blocked']; ?></div>
                        <div style="font-size:10.5px; color:var(--fig-muted);">Kendala</div>
                    </div>
                </div>

                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                    <a href="<?php echo esc_url( $todo_url ); ?>" class="sgd-fig-link-cta">Lihat tugas <?php echo $ico ? $ico( 'chevron', 14 ) : '›'; ?></a>
                    <?php if ( $can_manage && $tc['hp_low'] ): ?>
                        <form method="post" style="margin:0;">
                            <input type="hidden" name="sgd_action" value="sgd_revive_user_hp">
                            <input type="hidden" name="target_user_id" value="<?php echo (int) $tc['user']->ID; ?>">
                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Pulihkan HP</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php
else :
    // =========================================================================
    // FIGMA 61:2950 — BANTUAN & KENDALA + 61:3096 TINJAU KENDALA
    // =========================================================================
    $cases = (array) $wpdb->get_results(
        "SELECT t.*, p.name AS project_name
         FROM `$t_todo` t
         LEFT JOIN `$t_proj` p ON t.project_id = p.id
         WHERE t.status = 'blocked'
            OR (t.status IN ('open', 'needs_revision') AND t.help_status IN ('requested', 'dispatched'))
         ORDER BY (t.status = 'blocked') DESC, (t.help_status = 'requested') DESC, t.updated_at DESC"
    );

    $bantuan_cases = [];
    $kendala_cases = [];
    foreach ( $cases as $c ) {
        $is_kendala = ( $c->status === 'blocked' || ! empty( $c->blocker_category ) );
        if ( $is_kendala ) {
            $kendala_cases[] = $c;
        } else {
            $bantuan_cases[] = $c;
        }
    }
?>
<div class="sgd-fig-ops-wrap">
    <div class="sgd-fig-page-head" style="margin-bottom:0;">
        <div>
            <h1 class="sgd-fig-h1">Bantuan &amp; Kendala</h1>
            <p class="sgd-fig-sub">Tinjau permintaan bantuan dan konfirmasi kendala terblokir dari tim lapangan</p>
        </div>
        <a href="<?php echo esc_url( sgd_get_portal_url( 'home' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">‹ Hari Ini</a>
    </div>

    <!-- 3-WAY FILTER (FIGMA 61:2950: Semua | Bantuan | Kendala) -->
    <div class="sgd-fig-seg-switch sgd-fig-seg-3" id="sgd-bk-seg">
        <button type="button" class="sgd-fig-seg-btn is-active" data-bk="all">Semua (<?php echo count( $cases ); ?>)</button>
        <button type="button" class="sgd-fig-seg-btn" data-bk="bantuan">Bantuan (<?php echo count( $bantuan_cases ); ?>)</button>
        <button type="button" class="sgd-fig-seg-btn" data-bk="kendala">Kendala (<?php echo count( $kendala_cases ); ?>)</button>
    </div>

    <?php if ( empty( $cases ) ): ?>
        <div class="sgd-fig-card" style="text-align:center; padding:28px 16px;">
            <strong style="display:block; font-size:15px; color:var(--fig-ink); margin-bottom:4px;">Tidak ada bantuan atau kendala aktif</strong>
            <p style="font-size:13px; color:var(--fig-muted); margin:0;">Laporan bantuan dan kendala dari teknisi akan langsung muncul di sini untuk ditinjau.</p>
        </div>
    <?php else: ?>
        <!-- BANTUAN GROUP -->
        <section id="sgd-bk-sec-bantuan" style="<?php echo empty( $bantuan_cases ) ? 'display:none;' : ''; ?>">
            <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
                <h2 class="sgd-fig-section-title">Bantuan</h2>
                <span style="font-size:12px; color:var(--fig-muted);"><?php echo count( $bantuan_cases ); ?> kasus &middot; tidak memblokir</span>
            </div>
            <div style="display:flex; flex-direction:column; gap:10px;">
                <?php foreach ( $bantuan_cases as $bc ):
                    $u_req = ! empty( $bc->help_requested_by ) ? get_user_by( 'id', (int) $bc->help_requested_by ) : ( ! empty( $bc->assigned_to ) ? get_user_by( 'id', (int) $bc->assigned_to ) : null );
                    $ts_f  = ! empty( $bc->help_requested_at ) ? date_i18n( 'd M · H.i', strtotime( $bc->help_requested_at ) ) . ' WIB' : '';
                ?>
                    <div class="sgd-fig-card" style="display:flex; flex-direction:column; gap:8px;">
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                            <span class="sgd-fig-pill is-green"><span class="sgd-fig-dot"></span> <?php echo $bc->help_status === 'dispatched' ? 'Bantuan dikirim' : 'Permintaan bantuan'; ?></span>
                            <span style="font-size:11.5px; color:var(--fig-muted);"><?php echo esc_html( $ts_f ); ?></span>
                        </div>
                        <div>
                            <div style="font-size:15.5px; font-weight:700; color:var(--fig-ink);"><?php echo esc_html( $bc->title ); ?></div>
                            <div style="font-size:12.5px; color:var(--fig-muted);"><?php echo esc_html( $u_req ? $u_req->display_name : 'Teknisi' ); ?> &middot; <?php echo esc_html( $bc->project_name ?: 'Umum' ); ?></div>
                        </div>
                        <div style="font-size:13px; color:var(--fig-ink);"><?php echo esc_html( $bc->help_notes ?: 'Membutuhkan bantuan teknis.' ); ?></div>
                        <?php if ( $can_manage ): ?>
                            <div class="sgd-fig-task-sep"></div>
                            <div style="display:flex; flex-wrap:wrap; gap:7px;">
                                <?php if ( $bc->help_status === 'requested' ): ?>
                                    <form method="post" action="<?php echo esc_url( $todo_url ); ?>" style="margin:0;">
                                        <input type="hidden" name="sgd_action" value="sgd_todo_update_help">
                                        <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                                        <input type="hidden" name="todo_id" value="<?php echo (int) $bc->id; ?>">
                                        <input type="hidden" name="help_status" value="dispatched">
                                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">Kirim Bantuan</button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" action="<?php echo esc_url( $todo_url ); ?>" style="margin:0;">
                                    <input type="hidden" name="sgd_action" value="sgd_todo_confirm_blocked">
                                    <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                                    <input type="hidden" name="todo_id" value="<?php echo (int) $bc->id; ?>">
                                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-amber">Konfirmasi Terblokir</button>
                                </form>
                                <form method="post" action="<?php echo esc_url( $todo_url ); ?>" style="margin:0;">
                                    <input type="hidden" name="sgd_action" value="sgd_todo_update_help">
                                    <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                                    <input type="hidden" name="todo_id" value="<?php echo (int) $bc->id; ?>">
                                    <input type="hidden" name="help_status" value="resolved">
                                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">Selesaikan</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- KENDALA GROUP -->
        <section id="sgd-bk-sec-kendala" style="<?php echo empty( $kendala_cases ) ? 'display:none;' : ''; ?>">
            <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
                <h2 class="sgd-fig-section-title">Kendala</h2>
                <span style="font-size:12px; color:var(--fig-muted);"><?php echo count( $kendala_cases ); ?> kasus</span>
            </div>
            <div style="display:flex; flex-direction:column; gap:10px;">
                <?php foreach ( $kendala_cases as $kc ):
                    $is_blk = ( $kc->status === 'blocked' );
                    $u_req  = ! empty( $kc->help_requested_by ) ? get_user_by( 'id', (int) $kc->help_requested_by ) : ( ! empty( $kc->assigned_to ) ? get_user_by( 'id', (int) $kc->assigned_to ) : null );
                    $u_pic  = ! empty( $kc->blocker_pic ) ? get_user_by( 'id', (int) $kc->blocker_pic ) : null;
                    $ts_f   = ! empty( $kc->blocked_at ) ? date_i18n( 'd M · H.i', strtotime( $kc->blocked_at ) ) . ' WIB' : ( ! empty( $kc->help_requested_at ) ? date_i18n( 'd M · H.i', strtotime( $kc->help_requested_at ) ) . ' WIB' : '' );
                ?>
                    <div class="sgd-fig-card" style="display:flex; flex-direction:column; gap:9px;">
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                            <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> <?php echo $is_blk ? 'Terblokir' : 'Kendala dilaporkan'; ?></span>
                            <span style="font-size:11.5px; color:var(--fig-muted);"><?php echo esc_html( $ts_f ); ?></span>
                        </div>
                        <div>
                            <div style="font-size:15.5px; font-weight:700; color:var(--fig-ink);"><?php echo esc_html( $kc->title ); ?></div>
                            <div style="font-size:12.5px; color:var(--fig-muted);"><?php echo esc_html( $u_req ? $u_req->display_name : 'Teknisi' ); ?> &middot; <?php echo esc_html( $kc->project_name ?: 'Umum' ); ?></div>
                        </div>
                        <div class="sgd-fig-rev-note">
                            <div class="sgd-fig-rev-title"><?php echo esc_html( $kc->blocker_category ?: 'Kendala lapangan' ); ?></div>
                            <div class="sgd-fig-rev-body" style="white-space:pre-line;"><?php echo esc_html( $kc->help_notes ?: '-' ); ?></div>
                            <?php if ( ! empty( $kc->blocker_impact ) ): ?>
                                <div style="font-size:12px; color:var(--fig-muted); margin-top:3px;">Dampak: <?php echo esc_html( $kc->blocker_impact ); ?></div>
                            <?php endif; ?>
                        </div>
                        <div style="display:flex; justify-content:space-between; align-items:center; font-size:12px;">
                            <span style="font-weight:600; color:var(--fig-forest);">PIC: <?php echo esc_html( $u_pic ? $u_pic->display_name : 'Belum ditetapkan' ); ?></span>
                            <span style="color:var(--fig-muted);"><?php echo $is_blk ? 'Dependensi terbuka' : 'Menunggu konfirmasi'; ?></span>
                        </div>
                        <?php if ( $can_manage ): ?>
                            <div class="sgd-fig-task-sep"></div>
                            <div style="display:flex; flex-wrap:wrap; gap:7px;">
                                <?php if ( ! $is_blk ): ?>
                                    <form method="post" action="<?php echo esc_url( $todo_url ); ?>" style="margin:0;">
                                        <input type="hidden" name="sgd_action" value="sgd_todo_confirm_blocked">
                                        <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                                        <input type="hidden" name="todo_id" value="<?php echo (int) $kc->id; ?>">
                                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-amber">⛔ Konfirmasi Terblokir</button>
                                    </form>
                                <?php else: ?>
                                    <form method="post" action="<?php echo esc_url( $todo_url ); ?>" style="margin:0;">
                                        <input type="hidden" name="sgd_action" value="sgd_todo_unblock">
                                        <input type="hidden" name="sgd_todo_nonce" value="<?php echo esc_attr( $todo_nonce ); ?>">
                                        <input type="hidden" name="todo_id" value="<?php echo (int) $kc->id; ?>">
                                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">🔓 Buka Blokir</button>
                                    </form>
                                <?php endif; ?>
                                <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'todo-list', 'filter' => 'sos' ], home_url( '/' ) ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">Buka di To Do List</a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</div>

<script>
(function(){
    var segs = document.querySelectorAll('#sgd-bk-seg .sgd-fig-seg-btn');
    var secB = document.getElementById('sgd-bk-sec-bantuan');
    var secK = document.getElementById('sgd-bk-sec-kendala');
    var hasB = <?php echo ! empty( $bantuan_cases ) ? 'true' : 'false'; ?>;
    var hasK = <?php echo ! empty( $kendala_cases ) ? 'true' : 'false'; ?>;
    segs.forEach(function(btn){
        btn.addEventListener('click', function(){
            segs.forEach(function(b){ b.classList.remove('is-active'); });
            btn.classList.add('is-active');
            var m = btn.getAttribute('data-bk');
            if (secB) secB.style.display = (hasB && (m === 'all' || m === 'bantuan')) ? '' : 'none';
            if (secK) secK.style.display = (hasK && (m === 'all' || m === 'kendala')) ? '' : 'none';
        });
    });
})();
</script>
<?php endif; ?>
