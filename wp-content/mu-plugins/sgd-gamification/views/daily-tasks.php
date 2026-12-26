<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! is_user_logged_in() ) {
    echo '<div class="sgd-flash-banner sgd-flash-error">⚠️ Silakan masuk untuk melihat halaman Tugas Harian.</div>';
    return;
}

global $wpdb;
$table_tasks      = $wpdb->prefix . 'sgd_tasks';
$current_user_id  = get_current_user_id();
$is_admin         = current_user_can( 'administrator' );
$can_assign_daily = function_exists( 'sgd_user_can_assign_daily_task' ) ? sgd_user_can_assign_daily_task( $current_user_id ) : $is_admin;
$can_verify_daily = function_exists( 'sgd_is_supervisor_or_above' ) ? sgd_is_supervisor_or_above( $current_user_id ) : $is_admin;
$all_users        = get_users( [ 'orderby' => 'display_name', 'order' => 'ASC' ] );
$ico              = function_exists( 'sgd_figma_icon' ) ? 'sgd_figma_icon' : null;
$daily_url        = sgd_get_portal_url( 'daily' );

// Optional edit target (?edit_daily=ID) for Direktur / Manager / Admin
$edit_daily_id = $can_assign_daily ? (int) ( $_GET['edit_daily'] ?? 0 ) : 0;
$edit_daily    = null;

// Load all recurring daily tasks
if ( $can_assign_daily ) {
    $all_daily = (array) $wpdb->get_results(
        "SELECT * FROM `$table_tasks`
         WHERE type = 'daily' AND (category IS NULL OR category != 'Promotion Evaluation')
         ORDER BY (status = 'submitted') DESC, (status = 'needs_revision') DESC, (status = 'open') DESC, assigned_to ASC, id DESC"
    );
} else {
    $all_daily = (array) $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM `$table_tasks`
         WHERE type = 'daily'
           AND (category IS NULL OR category != 'Promotion Evaluation')
           AND (assigned_to = %d OR assigned_to = 0)
         ORDER BY (status = 'needs_revision') DESC, (status = 'open') DESC, (status = 'submitted') DESC, id DESC",
        $current_user_id
    ) );
}

if ( $edit_daily_id > 0 ) {
    foreach ( $all_daily as $row_chk ) {
        if ( (int) $row_chk->id === $edit_daily_id ) {
            $edit_daily = $row_chk;
            break;
        }
    }
}

$cnt_all     = count( $all_daily );
$cnt_mine    = 0;
$cnt_pending = 0;
$cnt_done    = 0;
foreach ( $all_daily as $r ) {
    if ( (int) $r->assigned_to === $current_user_id || (int) $r->assigned_to === 0 ) {
        $cnt_mine++;
    }
    if ( in_array( (string) $r->status, [ 'submitted', 'pending_verification' ], true ) ) {
        $cnt_pending++;
    } elseif ( (string) $r->status === 'completed' ) {
        $cnt_done++;
    }
}

$default_filter = $can_assign_daily ? 'all' : 'mine';
$req_filter     = sanitize_key( $_GET['filter'] ?? $default_filter );
$active_filter  = in_array( $req_filter, [ 'all', 'mine', 'pending', 'done' ], true ) ? $req_filter : $default_filter;
$page_streak    = function_exists( 'sgd_get_user_streak' ) ? sgd_get_user_streak( $current_user_id ) : [ 'current' => 0, 'bonus_percent' => 0, 'is_active_today' => false ];
$last_reset_at  = get_option( 'sgd_last_daily_reset', '' );
?>

<div class="sgd-fig-ops-wrap">
    <!-- PAGE HEADER -->
    <div class="sgd-fig-page-head">
        <div>
            <h1 class="sgd-fig-h1">Tugas Harian</h1>
            <p class="sgd-fig-sub">Tugas rutin yang otomatis berulang setiap hari (reset 00.00 WIB) untuk karyawan yang ditugaskan.</p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="<?php echo esc_url( sgd_get_portal_url( 'task' ) ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">
                <?php echo $ico ? $ico( 'tasks', 15 ) : ''; ?> Tugas Saya
            </a>
            <?php if ( $can_assign_daily ): ?>
                <button type="button"
                        class="sgd-btn sgd-btn-sm sgd-fig-btn-primary"
                        onclick="(function(){var el=document.getElementById('sgd-daily-editor-card');if(el)el.style.display=(el.style.display==='none'?'':'none');})();">
                    <?php echo $edit_daily ? 'Edit Tugas Harian #' . (int) $edit_daily->id : '+ Tambah Tugas Harian'; ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- STREAK & AUTO-RESET STATUS CARD -->
    <div class="sgd-fig-card" style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
        <div style="display:flex; align-items:center; gap:10px;">
            <span class="sgd-fig-pill is-gold">🔥 Streak <?php echo (int) $page_streak['current']; ?> hari<?php echo ! empty( $page_streak['bonus_percent'] ) ? ' · +' . (int) $page_streak['bonus_percent'] . '% XP' : ''; ?></span>
            <span style="font-size:12.5px; color:var(--fig-muted);">
                <?php echo ! empty( $page_streak['is_active_today'] ) ? 'Tugas harian hari ini sudah tercatat.' : 'Selesaikan tugas harian hari ini sebelum 00.00 WIB.'; ?>
            </span>
        </div>
        <span class="sgd-fig-pill is-green">🔄 Reset otomatis 00.00 WIB</span>
    </div>

    <!-- MANAGER / DIREKTUR / ADMIN CREATE & EDIT RECURRING DAILY TASK FORM -->
    <?php if ( $can_assign_daily ): ?>
        <section class="sgd-fig-form-card" id="sgd-daily-editor-card" style="<?php echo ( $edit_daily || empty( $all_daily ) ) ? '' : 'display:none;'; ?>">
            <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:10px;">
                <h2 class="sgd-fig-section-title">
                    <?php echo $edit_daily ? 'Edit Tugas Harian Berulang #' . (int) $edit_daily->id : '+ Tugaskan Tugas Harian Berulang'; ?>
                </h2>
                <span class="sgd-fig-pill is-green">🔄 Berulang setiap hari</span>
            </div>

            <form method="post" action="<?php echo esc_url( $daily_url ); ?>" style="display:flex; flex-direction:column; gap:10px;">
                <input type="hidden" name="sgd_action" value="sgd_admin_save_task">
                <input type="hidden" name="task_type" value="daily">
                <input type="hidden" name="is_recurring" value="1">
                <input type="hidden" name="redirect_to" value="daily">
                <?php if ( $edit_daily ): ?>
                    <input type="hidden" name="task_id" value="<?php echo (int) $edit_daily->id; ?>">
                <?php endif; ?>

                <div class="sgd-fig-form-grid-2">
                    <div class="sgd-form-group" style="margin:0;">
                        <label class="sgd-form-label" for="sgd-daily-title">Judul Tugas Harian *</label>
                        <input type="text"
                               id="sgd-daily-title"
                               name="title"
                               class="sgd-form-input"
                               placeholder="Contoh: Cek panel distribusi pagi & foto meteran"
                               value="<?php echo esc_attr( $edit_daily ? $edit_daily->title : '' ); ?>"
                               required>
                    </div>
                    <div class="sgd-form-group" style="margin:0;">
                        <label class="sgd-form-label" for="sgd-daily-assignee">Ditugaskan ke Karyawan *</label>
                        <select id="sgd-daily-assignee" name="assigned_to" class="sgd-form-select" required>
                            <?php foreach ( $all_users as $u ):
                                $u_tier = function_exists( 'sgd_get_user_role_tier' ) ? ucfirst( sgd_get_user_role_tier( $u->ID ) ) : 'Staff';
                            ?>
                                <option value="<?php echo (int) $u->ID; ?>" <?php selected( $edit_daily ? (int) $edit_daily->assigned_to : 0, (int) $u->ID ); ?>>
                                    <?php echo esc_html( $u->display_name . ' (' . $u_tier . ')' ); ?>
                                </option>
                            <?php endforeach; ?>
                            <option value="0" <?php selected( $edit_daily ? (int) $edit_daily->assigned_to : -1, 0 ); ?>>Semua Karyawan (Umum)</option>
                        </select>
                    </div>
                </div>

                <div class="sgd-fig-form-grid-2">
                    <div class="sgd-form-group" style="margin:0;">
                        <label class="sgd-form-label" for="sgd-daily-category">Kategori / Area</label>
                        <input type="text"
                               id="sgd-daily-category"
                               name="category"
                               class="sgd-form-input"
                               value="<?php echo esc_attr( $edit_daily ? $edit_daily->category : 'Rutin Harian' ); ?>"
                               placeholder="Contoh: Operasional, Kebersihan, Kelistrikan">
                    </div>
                    <div class="sgd-form-group" style="margin:0;">
                        <label class="sgd-form-label" for="sgd-daily-xp">Reward XP (per hari selesai)</label>
                        <input type="number"
                               id="sgd-daily-xp"
                               name="reward_xp"
                               class="sgd-form-input"
                               min="0"
                               step="50"
                               value="<?php echo esc_attr( $edit_daily ? (int) ( $edit_daily->reward_xp ?: 200 ) : 200 ); ?>">
                    </div>
                </div>

                <div class="sgd-form-group" style="margin:0;">
                    <label class="sgd-form-label" for="sgd-daily-desc">Instruksi &amp; Bukti Foto (Opsional)</label>
                    <textarea id="sgd-daily-desc"
                              name="description"
                              rows="2"
                              class="sgd-form-textarea"
                              placeholder="Jelaskan langkah rutin dan foto bukti yang diharapkan setiap hari..."><?php echo esc_textarea( $edit_daily ? $edit_daily->description : '' ); ?></textarea>
                </div>

                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                    <span style="font-size:12px; color:var(--fig-muted);">Tugas yang sama akan muncul kembali setiap pagi untuk karyawan yang dipilih.</span>
                    <div style="display:flex; gap:8px;">
                        <?php if ( $edit_daily ): ?>
                            <a href="<?php echo esc_url( $daily_url ); ?>" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">Batal</a>
                        <?php else: ?>
                            <button type="button" class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary" onclick="document.getElementById('sgd-daily-editor-card').style.display='none';">Tutup</button>
                        <?php endif; ?>
                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">
                            <?php echo $edit_daily ? 'Simpan Perubahan' : 'Simpan Tugas Harian'; ?>
                        </button>
                    </div>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <!-- FILTER PILLS -->
    <div class="sgd-todo-filter-pills" id="sgd-daily-filter-pills">
        <?php if ( $can_assign_daily ): ?>
            <button type="button" class="sgd-todo-pill <?php echo $active_filter === 'all' ? 'is-active' : ''; ?>" data-dfilter="all">
                Semua <span><?php echo (int) $cnt_all; ?></span>
            </button>
        <?php endif; ?>
        <button type="button" class="sgd-todo-pill <?php echo $active_filter === 'mine' ? 'is-active' : ''; ?>" data-dfilter="mine">
            Tugas Saya <span><?php echo (int) $cnt_mine; ?></span>
        </button>
        <button type="button" class="sgd-todo-pill <?php echo $active_filter === 'pending' ? 'is-active' : ''; ?>" data-dfilter="pending">
            Menunggu Verifikasi <span><?php echo (int) $cnt_pending; ?></span>
        </button>
        <button type="button" class="sgd-todo-pill <?php echo $active_filter === 'done' ? 'is-active' : ''; ?>" data-dfilter="done">
            Selesai Hari Ini <span><?php echo (int) $cnt_done; ?></span>
        </button>
    </div>

    <!-- RECURRING DAILY TASK CARDS -->
    <div style="display:flex; flex-direction:column; gap:10px;" id="sgd-daily-cards-list">
        <?php if ( empty( $all_daily ) ): ?>
            <div class="sgd-fig-card" style="text-align:center; padding:26px 16px;">
                <strong style="display:block; font-size:15px; color:var(--fig-ink); margin-bottom:4px;">Belum ada tugas harian berulang</strong>
                <p style="font-size:13px; color:var(--fig-muted); margin:0;">
                    <?php echo $can_assign_daily ? 'Klik "+ Tambah Tugas Harian" untuk membuat tugas rutin bagi karyawan.' : 'Belum ada tugas harian yang ditugaskan kepada Anda.'; ?>
                </p>
            </div>
        <?php else: ?>
            <?php foreach ( $all_daily as $task ):
                $st                = (string) ( $task->status ?? 'open' );
                $is_completed      = ( $st === 'completed' );
                $is_submitted      = in_array( $st, [ 'submitted', 'pending_verification' ], true );
                $is_needs_revision = ( $st === 'needs_revision' );
                $reward_xp         = ! empty( $task->reward_xp ) ? (int) $task->reward_xp : ( ! empty( $task->reward_diamonds ) ? (int) $task->reward_diamonds : 200 );
                $assigned_uid      = (int) ( $task->assigned_to ?? 0 );
                $assigned_user     = $assigned_uid > 0 ? get_user_by( 'id', $assigned_uid ) : null;
                $is_mine           = ( $assigned_uid === $current_user_id || $assigned_uid === 0 );
                $can_work_on_it    = ( $is_mine || $is_admin );
                $comp_user         = ! empty( $task->completed_by ) ? get_user_by( 'id', (int) $task->completed_by ) : null;
                $comp_at_fmt       = ( ! empty( $task->completed_time ) && function_exists( 'sgd_format_todo_completed_at' ) ) ? sgd_format_todo_completed_at( $task->completed_time ) : (string) ( $task->completed_time ?? '' );
                $dstatus_attr      = $is_completed ? 'done' : ( $is_submitted ? 'pending' : 'open' );
            ?>
                <article class="sgd-fig-card sgd-daily-item-card"
                         data-mine="<?php echo $is_mine ? '1' : '0'; ?>"
                         data-dstatus="<?php echo esc_attr( $dstatus_attr ); ?>"
                         style="display:flex; flex-direction:column; gap:10px;">
                    <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:10px;">
                        <div style="min-width:0; flex:1;">
                            <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-bottom:4px;">
                                <span class="sgd-fig-pill is-green">🔄 Rutin Harian</span>
                                <span class="sgd-fig-pill is-neutral">
                                    👤 <?php echo esc_html( $assigned_user ? $assigned_user->display_name : 'Semua Karyawan' ); ?>
                                </span>
                                <?php if ( ! empty( $task->category ) ): ?>
                                    <span style="font-size:11.5px; color:var(--fig-muted);"><?php echo esc_html( $task->category ); ?></span>
                                <?php endif; ?>
                            </div>
                            <h3 style="margin:0; font-size:15.5px; font-weight:700; color:var(--fig-ink); line-height:1.35;">
                                <?php echo esc_html( $task->title ); ?>
                            </h3>
                            <?php if ( ! empty( $task->description ) ): ?>
                                <p style="margin:4px 0 0 0; font-size:13px; color:var(--fig-muted); line-height:1.45;">
                                    <?php echo nl2br( esc_html( $task->description ) ); ?>
                                </p>
                            <?php endif; ?>
                        </div>
                        <span class="sgd-fig-pill is-gold">+<?php echo number_format( $reward_xp ); ?> XP</span>
                    </div>

                    <?php if ( $is_needs_revision && ! empty( $task->verification_notes ) ): ?>
                        <div class="sgd-fig-rev-note">
                            <div class="sgd-fig-rev-title">Catatan supervisor</div>
                            <div class="sgd-fig-rev-body"><?php echo esc_html( $task->verification_notes ); ?></div>
                        </div>
                    <?php endif; ?>

                    <?php if ( ( $is_completed || $is_submitted ) && ( ! empty( $task->proof_image_url ) || ! empty( $task->proof_notes ) ) ): ?>
                        <div style="display:flex; align-items:center; gap:10px; padding:10px; border-radius:10px; background:var(--fig-bg); border:1px solid var(--fig-border);">
                            <?php if ( ! empty( $task->proof_image_url ) ): ?>
                                <a href="<?php echo esc_url( $task->proof_image_url ); ?>" target="_blank" rel="noopener noreferrer" style="flex-shrink:0;">
                                    <img src="<?php echo esc_url( $task->proof_image_url ); ?>" alt="Bukti foto" style="width:58px; height:58px; object-fit:cover; border-radius:8px; border:1px solid var(--fig-border); display:block;">
                                </a>
                            <?php endif; ?>
                            <div style="min-width:0; flex:1; font-size:12.5px;">
                                <div style="font-weight:700; color:<?php echo $is_completed ? 'var(--fig-forest)' : 'var(--fig-amber-ink)'; ?>;">
                                    <?php echo $is_completed ? 'Terverifikasi hari ini' : 'Bukti terkirim · Menunggu verifikasi'; ?>
                                </div>
                                <div style="color:var(--fig-muted); margin-top:2px;">
                                    <?php echo esc_html( $comp_user ? $comp_user->display_name : 'Karyawan' ); ?><?php echo $comp_at_fmt !== '' ? ' · ' . esc_html( $comp_at_fmt ) : ''; ?>
                                </div>
                                <?php if ( ! empty( $task->proof_notes ) ): ?>
                                    <div style="color:var(--fig-ink); margin-top:2px;">"<?php echo esc_html( $task->proof_notes ); ?>"</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="sgd-fig-task-sep"></div>

                    <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                        <div>
                            <?php if ( $is_completed ): ?>
                                <span class="sgd-fig-pill is-green"><span class="sgd-fig-dot"></span> Terverifikasi (reset 00.00)</span>
                            <?php elseif ( $is_submitted ): ?>
                                <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Menunggu verifikasi</span>
                            <?php elseif ( $is_needs_revision ): ?>
                                <span class="sgd-fig-pill is-amber"><span class="sgd-fig-dot"></span> Perlu revisi</span>
                            <?php else: ?>
                                <span class="sgd-fig-pill is-green">Aktif hari ini</span>
                            <?php endif; ?>
                        </div>

                        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                            <?php if ( $is_submitted && $can_verify_daily ): ?>
                                <form method="post" action="<?php echo esc_url( $daily_url ); ?>" style="display:inline;">
                                    <input type="hidden" name="sgd_action" value="sgd_verify_daily_task">
                                    <input type="hidden" name="task_id" value="<?php echo (int) $task->id; ?>">
                                    <input type="hidden" name="redirect_to" value="daily">
                                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-fig-btn-primary">✅ Verifikasi</button>
                                </form>
                                <form method="post" action="<?php echo esc_url( $daily_url ); ?>" style="display:inline-flex; gap:5px; align-items:center; flex-wrap:wrap;">
                                    <input type="hidden" name="sgd_action" value="sgd_revise_daily_task">
                                    <input type="hidden" name="task_id" value="<?php echo (int) $task->id; ?>">
                                    <input type="hidden" name="redirect_to" value="daily">
                                    <input type="text" name="revision_notes" class="sgd-form-input" placeholder="Catatan revisi..." style="padding:5px 8px; font-size:12px; width:150px;" required>
                                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-amber">↩️ Revisi</button>
                                </form>
                            <?php elseif ( ! $is_completed && ! $is_submitted && $can_work_on_it ): ?>
                                <button type="button"
                                        class="sgd-btn sgd-btn-sm sgd-fig-btn-primary sgd-btn-finish-trigger"
                                        data-task-id="<?php echo (int) $task->id; ?>"
                                        data-task-title="<?php echo esc_attr( $task->title ); ?>"
                                        data-task-reward="+<?php echo (int) $reward_xp; ?> XP">
                                    <?php echo $is_needs_revision ? 'Kirim ulang bukti' : 'Kirim bukti'; ?>
                                </button>
                            <?php endif; ?>

                            <?php if ( $can_assign_daily ): ?>
                                <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'daily', 'edit_daily' => (int) $task->id ], home_url( '/' ) ) ); ?>"
                                   class="sgd-btn sgd-btn-sm sgd-fig-btn-secondary">
                                    Edit
                                </a>
                                <form method="post"
                                      action="<?php echo esc_url( $daily_url ); ?>"
                                      style="display:inline;"
                                      onsubmit="return confirm('Hapus tugas harian berulang ini?');">
                                    <input type="hidden" name="sgd_action" value="sgd_delete_daily_task">
                                    <input type="hidden" name="task_id" value="<?php echo (int) $task->id; ?>">
                                    <input type="hidden" name="redirect_to" value="daily">
                                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-red">Hapus</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script>
(function(){
    var activeF = '<?php echo esc_js( $active_filter ); ?>';
    var pills = document.querySelectorAll('#sgd-daily-filter-pills .sgd-todo-pill');
    var cards = document.querySelectorAll('#sgd-daily-cards-list .sgd-daily-item-card');

    function applyDailyFilter() {
        cards.forEach(function(c){
            var mine = c.getAttribute('data-mine') === '1';
            var st = c.getAttribute('data-dstatus') || 'open';
            var ok = true;
            if (activeF === 'mine' && !mine) ok = false;
            else if (activeF === 'pending' && st !== 'pending') ok = false;
            else if (activeF === 'done' && st !== 'done') ok = false;
            c.classList.toggle('is-filtered-out', !ok);
            c.style.display = ok ? '' : 'none';
        });
    }

    pills.forEach(function(p){
        p.addEventListener('click', function(){
            activeF = p.getAttribute('data-dfilter') || 'all';
            pills.forEach(function(x){ x.classList.toggle('is-active', x === p); });
            applyDailyFilter();
        });
    });
    applyDailyFilter();
})();
</script>
