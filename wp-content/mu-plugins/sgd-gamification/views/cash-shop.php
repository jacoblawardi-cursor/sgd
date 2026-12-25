<?php
if ( ! defined( 'ABSPATH' ) ) exit;

global $wpdb;
$user_id  = get_current_user_id();
$diamonds = sgd_get_diamonds( $user_id );
$catalog  = sgd_get_shop_catalog();
$ico      = function_exists( 'sgd_figma_icon' ) ? 'sgd_figma_icon' : null;

$table_redemptions = $wpdb->prefix . 'sgd_redemptions';
$my_redemptions    = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$table_redemptions` WHERE user_id = %d ORDER BY id DESC LIMIT 10", $user_id ) );

// Live Riwayat Pencapaian (Daily Quest & Verified Tasks)
$table_tasks = $wpdb->prefix . 'sgd_tasks';
$recent_achievements_rows = [];
$dq_verified_cnt = 0;
$dq_total_cnt    = 0;
if ( $user_id && $wpdb->get_var( "SHOW TABLES LIKE '$table_tasks'" ) === $table_tasks ) {
    $today_ymd = current_time( 'Y-m-d' );
    $dq_rows = (array) $wpdb->get_results( $wpdb->prepare(
        "SELECT id, title, status, category, reward_xp FROM `$table_tasks`
         WHERE type = 'daily' AND (assigned_to = %d OR assigned_to = 0)
           AND (scheduled_date IS NULL OR scheduled_date = '0000-00-00' OR scheduled_date <= %s)
         ORDER BY FIELD(status, 'completed', 'submitted', 'pending_verification', 'open') ASC, id DESC LIMIT 5",
        $user_id,
        $today_ymd
    ) );
    $dq_total_cnt = count( $dq_rows );
    foreach ( $dq_rows as $dr ) {
        if ( $dr->status === 'completed' ) {
            $dq_verified_cnt++;
        }
        $recent_achievements_rows[] = $dr;
    }
}
?>

<div class="sgd-fig-rewards-wrap">

    <!-- PAGE HEADER (FIGMA 61:1805 — REWARDS) -->
    <div class="sgd-fig-page-head" style="margin-bottom:0;">
        <div>
            <h1 class="sgd-fig-h1">Rewards</h1>
            <p class="sgd-fig-sub">Saldo SGD Gems, riwayat pencapaian, dan penukaran hadiah</p>
        </div>
    </div>

    <!-- HERO SALDO SGD GEMS CARD (#194E3C) -->
    <section class="sgd-fig-gems-hero">
        <div class="sgd-fig-gems-hero-top">
            <span class="sgd-fig-gems-hero-lbl">
                <?php echo $ico ? $ico( 'gem', 18 ) : '💎'; ?>
                <span>Saldo SGD Gems</span>
            </span>
            <span class="sgd-fig-gems-hero-tag">Aktif</span>
        </div>
        <div class="sgd-fig-gems-hero-val"><?php echo number_format( (int) $diamonds, 0, ',', '.' ); ?></div>
        <p class="sgd-fig-gems-hero-sub">Kumpulkan SGD Gems dari penyelesaian tugas terverifikasi dan tukarkan pada katalog di bawah.</p>
    </section>

    <!-- RIWAYAT PENCAPAIAN -->
    <section>
        <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">Riwayat pencapaian</h2>
        <div class="sgd-fig-list-card">
            <?php if ( empty( $recent_achievements_rows ) ): ?>
                <div class="sgd-fig-list-row">
                    <div>
                        <div class="sgd-fig-row-title">Belum ada aktivitas pencapaian hari ini</div>
                        <div class="sgd-fig-row-sub">Selesaikan Tugas Harian atau To Do List untuk mencatat pencapaian terverifikasi.</div>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ( $recent_achievements_rows as $ar ):
                    $ar_st = (string) ( $ar->status ?? 'open' );
                    $is_v  = ( $ar_st === 'completed' );
                    $is_p  = in_array( $ar_st, [ 'submitted', 'pending_verification' ], true );
                ?>
                    <div class="sgd-fig-list-row">
                        <div style="min-width:0;">
                            <div class="sgd-fig-row-title"><?php echo esc_html( $ar->title ); ?></div>
                            <div class="sgd-fig-row-sub"><?php echo esc_html( ! empty( $ar->category ) ? $ar->category : 'Aktivitas Daily Quest' ); ?></div>
                        </div>
                        <?php if ( $is_v ): ?>
                            <span class="sgd-fig-pill is-green">Terverifikasi</span>
                        <?php elseif ( $is_p ): ?>
                            <span class="sgd-fig-pill is-amber">Menunggu verifikasi</span>
                        <?php else: ?>
                            <span class="sgd-fig-pill is-neutral">Aktif</span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <div class="sgd-fig-list-row" style="padding-top:10px; padding-bottom:10px;">
                    <div class="sgd-fig-row-sub" style="margin:0;">
                        Daily Quest: <strong><?php echo (int) $dq_verified_cnt; ?>/<?php echo (int) $dq_total_cnt; ?></strong> terverifikasi hari ini. Reward diberikan setelah diverifikasi supervisor.
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- RIWAYAT TRANSAKSI -->
    <section>
        <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">Riwayat transaksi</h2>
        <div class="sgd-fig-list-card">
            <?php if ( empty( $my_redemptions ) ): ?>
                <div class="sgd-fig-list-row">
                    <div>
                        <div class="sgd-fig-row-title">Belum ada transaksi yang dicatat</div>
                        <div class="sgd-fig-row-sub">Penukaran katalog reward Anda akan tercatat otomatis di sini.</div>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ( $my_redemptions as $r ):
                    $r_st = strtolower( (string) ( $r->status ?? 'pending' ) );
                    $r_pill_cls = ( $r_st === 'approved' || $r_st === 'completed' ) ? 'is-green' : 'is-amber';
                    $r_st_lbl   = ( $r_st === 'approved' || $r_st === 'completed' ) ? 'Disetujui' : 'Diproses HR';
                ?>
                    <div class="sgd-fig-list-row">
                        <div style="min-width:0;">
                            <div class="sgd-fig-row-title"><?php echo esc_html( $r->item_name ); ?></div>
                            <div class="sgd-fig-row-sub">
                                <?php echo esc_html( date_i18n( 'd M Y · H:i', strtotime( $r->created_at ) ) ); ?> &middot;
                                <strong style="color:var(--fig-gold-ink);">-<?php echo number_format( (int) $r->diamonds_spent, 0, ',', '.' ); ?> Gems</strong>
                            </div>
                        </div>
                        <span class="sgd-fig-pill <?php echo esc_attr( $r_pill_cls ); ?>"><?php echo esc_html( $r_st_lbl ); ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

    <!-- KATALOG REWARD -->
    <section>
        <h2 class="sgd-fig-section-title" style="margin-bottom:8px;">Katalog</h2>
        <?php if ( empty( $catalog ) ): ?>
            <div class="sgd-fig-card" style="background:var(--fig-pill-bg); border-color:transparent;">
                <div class="sgd-fig-row-title">Katalog belum ditetapkan</div>
                <div class="sgd-fig-row-sub">Peralatan &amp; hadiah akan tersedia setelah aturan disetujui.</div>
            </div>
        <?php else: ?>
            <div class="sgd-fig-catalog-grid">
                <?php foreach ( $catalog as $item ):
                    $can_afford = ( $diamonds >= (int) $item['cost'] );
                ?>
                    <div class="sgd-fig-catalog-card">
                        <div>
                            <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:8px;">
                                <span style="font-size:26px; line-height:1;"><?php echo esc_html( $item['icon'] ); ?></span>
                                <span class="sgd-fig-pill is-gold"><?php echo number_format( (int) $item['cost'], 0, ',', '.' ); ?> Gems</span>
                            </div>
                            <div class="sgd-fig-row-title" style="font-size:15px;"><?php echo esc_html( $item['name'] ); ?></div>
                            <div class="sgd-fig-row-sub" style="margin-top:4px;"><?php echo esc_html( $item['description'] ); ?></div>
                        </div>

                        <div>
                            <?php if ( $can_afford ): ?>
                                <form method="post" style="margin:0;">
                                    <input type="hidden" name="sgd_action" value="sgd_redeem">
                                    <input type="hidden" name="item_id" value="<?php echo esc_attr( $item['id'] ); ?>">
                                    <button type="submit"
                                            class="sgd-btn sgd-btn-sm sgd-fig-btn-primary sgd-btn-redeem-trigger"
                                            style="width:100%; height:38px;"
                                            data-item-name="<?php echo esc_attr( $item['name'] ); ?>"
                                            data-item-cost="<?php echo number_format( (int) $item['cost'] ); ?>">
                                        Tukar Reward
                                    </button>
                                </form>
                            <?php else: ?>
                                <button type="button"
                                        class="sgd-btn sgd-btn-sm"
                                        style="width:100%; height:38px; background:var(--fig-pill-bg) !important; color:var(--fig-muted) !important; border:1px solid var(--fig-border) !important; cursor:not-allowed;"
                                        disabled>
                                    Kurang <?php echo number_format( (int) $item['cost'] - (int) $diamonds, 0, ',', '.' ); ?> Gems
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

</div>
