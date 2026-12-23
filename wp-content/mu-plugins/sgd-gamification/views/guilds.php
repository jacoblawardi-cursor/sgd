<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! is_user_logged_in() ) {
    echo '<div class="sgd-flash-banner sgd-flash-error">⚠️ Silakan masuk terlebih dahulu untuk mengakses halaman Guild.</div>';
    return;
}

$current_user_id = get_current_user_id();
$is_director     = function_exists( 'sgd_user_can_manage_guilds' ) && sgd_user_can_manage_guilds( $current_user_id );
$led_guilds      = function_exists( 'sgd_get_guilds_led_by_user' ) ? sgd_get_guilds_led_by_user( $current_user_id ) : [];
$is_guild_leader = ! empty( $led_guilds );

if ( ! $is_director && ! $is_guild_leader ) {
    echo '<div class="sgd-flash-banner sgd-flash-error">⛔ Akses Ditolak: Halaman <strong>Guild</strong> hanya dapat diakses oleh <strong>Direktur</strong> atau <strong>Guild Leader</strong> yang ditunjuk.</div>';
    return;
}

$all_guilds   = function_exists( 'sgd_get_guilds' ) ? sgd_get_guilds() : [];
$guilds       = $is_director ? $all_guilds : $led_guilds;
$icon_options = function_exists( 'sgd_get_guild_icon_options' ) ? sgd_get_guild_icon_options() : [ '🛡️' => 'Shield' ];
$all_users    = get_users( [ 'orderby' => 'display_name', 'order' => 'ASC' ] );
$users_by_id  = [];
foreach ( $all_users as $u ) {
    $users_by_id[ (int) $u->ID ] = $u;
}

// Map each user ID to their current guild title (from all guilds)
$user_guild_map = [];
$total_assigned = 0;
foreach ( $all_guilds as $g ) {
    foreach ( (array) ( $g->member_id_list ?? [] ) as $mid ) {
        $user_guild_map[ (int) $mid ] = $g->title;
        $total_assigned++;
    }
}

// Optional edit target (?edit_guild=ID) — Director only
$edit_guild_id = $is_director ? (int) ( $_GET['edit_guild'] ?? 0 ) : 0;
$edit_guild    = null;
if ( $edit_guild_id > 0 ) {
    foreach ( $all_guilds as $g ) {
        if ( (int) $g->id === $edit_guild_id ) {
            $edit_guild = $g;
            break;
        }
    }
}
$edit_icon       = $edit_guild ? (string) $edit_guild->icon : '🛡️';
$edit_leader_id  = $edit_guild ? (int) ( $edit_guild->leader_id ?? 0 ) : 0;
$edit_member_ids = $edit_guild ? (array) ( $edit_guild->member_id_list ?? [] ) : [];

$guild_nonce = wp_create_nonce( 'sgd_guild_action' );
$guild_url   = function_exists( 'sgd_get_portal_url' ) ? sgd_get_portal_url( 'guild' ) : home_url( '/?sgd_page=guild' );
?>

<div class="sgd-guild-page-wrap">

    <!-- PAGE HEADER -->
    <div class="sgd-guild-header">
        <div>
            <?php if ( $is_director ): ?>
                <div class="sgd-guild-kicker">👑 DIRECTOR ONLY &middot; DEPARTMENT, LEADER &amp; SQUAD CONTROL</div>
                <h1 class="sgd-guild-heading">Guild Management</h1>
                <p class="sgd-guild-sub">
                    Buat, ubah, dan hapus Guild / Divisi, pilih ikon, tunjuk <strong>Guild Leader</strong>, serta kelola anggota tim. Guild Leader yang ditunjuk dapat memberikan <strong>Custom Title</strong> kepada anggota Guild-nya.
                </p>
            <?php else: ?>
                <div class="sgd-guild-kicker">👑 GUILD LEADER PANEL</div>
                <h1 class="sgd-guild-heading">My Guild &amp; Member Titles</h1>
                <p class="sgd-guild-sub">
                    Sebagai <strong>Guild Leader</strong>, Anda dapat memberikan <strong>Custom Title</strong> kepada setiap anggota Guild yang Anda pimpin. Title akan langsung tampil di profil, top HUD, dan papan peringkat.
                </p>
            <?php endif; ?>
        </div>

        <div class="sgd-guild-header-actions">
            <span class="sgd-guild-count-pill">
                🛡️ <?php echo count( $guilds ); ?> Guild
                <?php if ( $is_director ): ?>
                    &middot; 👥 <?php echo (int) $total_assigned; ?> Anggota
                <?php endif; ?>
            </span>
            <?php if ( $is_director ): ?>
                <button type="button"
                        class="sgd-btn sgd-btn-sm sgd-btn-green"
                        id="sgd-guild-toggle-form-btn"
                        onclick="(function(){var p=document.getElementById('sgd-guild-editor-panel');if(!p)return;p.style.display=(p.style.display==='none'?'':'none');})();">
                    <?php echo $edit_guild ? '✏️ Edit Guild #' . (int) $edit_guild->id : '➕ Buat Guild Baru'; ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- CREATE / EDIT GUILD PANEL (DIRECTOR ONLY) -->
    <?php if ( $is_director ): ?>
        <div class="sgd-guild-editor-panel sgd-add-task-sgd-theme" id="sgd-guild-editor-panel" style="<?php echo ( $edit_guild || empty( $guilds ) ) ? '' : 'display:none;'; ?>">
            <div class="sgd-guild-editor-head">
                <strong><?php echo $edit_guild ? '✏️ Edit Guild: ' . esc_html( $edit_guild->title ) : '➕ Buat Guild Baru'; ?></strong>
                <?php if ( $edit_guild ): ?>
                    <a href="<?php echo esc_url( $guild_url ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">✕ Batal Edit</a>
                <?php endif; ?>
            </div>

            <form method="post" action="<?php echo esc_url( $guild_url ); ?>">
                <input type="hidden" name="sgd_action" value="sgd_guild_save">
                <input type="hidden" name="sgd_guild_nonce" value="<?php echo esc_attr( $guild_nonce ); ?>">
                <?php if ( $edit_guild ): ?>
                    <input type="hidden" name="guild_id" value="<?php echo (int) $edit_guild->id; ?>">
                <?php endif; ?>

                <div class="sgd-guild-form-row sgd-guild-form-row-3">
                    <div class="sgd-form-group">
                        <label class="sgd-form-label" for="sgd-guild-title">Title (Nama Guild / Divisi) *</label>
                        <input type="text"
                               id="sgd-guild-title"
                               name="title"
                               class="sgd-form-input"
                               placeholder="Contoh: Divisi Finance, Tim Proyek Lapangan"
                               value="<?php echo esc_attr( $edit_guild ? $edit_guild->title : '' ); ?>"
                               required
                               maxlength="150">
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label" for="sgd-guild-desc">Short Description (Deskripsi Singkat)</label>
                        <input type="text"
                               id="sgd-guild-desc"
                               name="description"
                               class="sgd-form-input"
                               placeholder="Contoh: Pengelolaan anggaran, pajak, dan laporan keuangan SGD"
                               value="<?php echo esc_attr( $edit_guild ? $edit_guild->description : '' ); ?>"
                               maxlength="300">
                    </div>

                    <div class="sgd-form-group">
                        <label class="sgd-form-label" for="sgd-guild-leader">👑 Guild Leader (Ketua Guild)</label>
                        <select id="sgd-guild-leader" name="leader_id" class="sgd-form-select">
                            <option value="0">— Belum Ditunjuk —</option>
                            <?php foreach ( $all_users as $u ):
                                $u_tier = function_exists( 'sgd_get_user_role_tier' ) ? ucfirst( sgd_get_user_role_tier( $u->ID ) ) : 'Staff';
                            ?>
                                <option value="<?php echo (int) $u->ID; ?>" <?php selected( $edit_leader_id, (int) $u->ID ); ?>>
                                    👑 <?php echo esc_html( $u->display_name . ' [' . $u_tier . ']' ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- CHOICE OF ICONS -->
                <div class="sgd-form-group" style="margin-top:4px;">
                    <label class="sgd-form-label">Choice of Icons (Pilih Ikon Guild)</label>
                    <div class="sgd-guild-icon-grid" id="sgd-guild-icon-grid">
                        <?php foreach ( $icon_options as $ic_char => $ic_label ):
                            $is_sel = ( $edit_icon === $ic_char );
                        ?>
                            <label class="sgd-guild-icon-opt <?php echo $is_sel ? 'is-selected' : ''; ?>" title="<?php echo esc_attr( $ic_label ); ?>">
                                <input type="radio" name="icon" value="<?php echo esc_attr( $ic_char ); ?>" <?php checked( $is_sel ); ?>>
                                <span class="sgd-guild-icon-glyph"><?php echo esc_html( $ic_char ); ?></span>
                                <span class="sgd-guild-icon-lbl"><?php echo esc_html( $ic_label ); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- ASSIGN / REMOVE GUILD MEMBERS -->
                <div class="sgd-form-group" style="margin-top:8px;">
                    <label class="sgd-form-label">Assign / Remove Guild Members (Centang anggota untuk dimasukkan ke Guild ini)</label>
                    <div class="sgd-guild-member-picker">
                        <?php foreach ( $all_users as $u ):
                            $uid       = (int) $u->ID;
                            $is_in     = in_array( $uid, $edit_member_ids, true );
                            $u_tier    = function_exists( 'sgd_get_user_role_tier' ) ? ucfirst( sgd_get_user_role_tier( $uid ) ) : 'Staff';
                            $cur_gname = $user_guild_map[ $uid ] ?? '';
                        ?>
                            <label class="sgd-guild-member-opt <?php echo $is_in ? 'is-checked' : ''; ?>">
                                <input type="checkbox" name="member_ids[]" value="<?php echo $uid; ?>" <?php checked( $is_in ); ?>>
                                <div class="sgd-guild-member-opt-info">
                                    <span class="sgd-guild-member-opt-name"><?php echo esc_html( $u->display_name ); ?></span>
                                    <span class="sgd-guild-member-opt-meta">
                                        @<?php echo esc_html( $u->user_login ); ?> &middot; <?php echo esc_html( $u_tier ); ?>
                                        <?php if ( $cur_gname !== '' && ( ! $edit_guild || $cur_gname !== $edit_guild->title ) ): ?>
                                            &middot; <em>Saat ini: <?php echo esc_html( $cur_gname ); ?></em>
                                        <?php endif; ?>
                                    </span>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="sgd-todo-form-footer" style="margin-top:12px;">
                    <span class="sgd-excel-hint">ℹ️ Guild Leader yang dipilih akan otomatis masuk sebagai anggota Guild dan mendapat akses untuk memberikan Custom Title ke anggotanya.</span>
                    <div style="display:flex; gap:8px;">
                        <?php if ( $edit_guild ): ?>
                            <a href="<?php echo esc_url( $guild_url ); ?>" class="sgd-btn sgd-btn-sm sgd-btn-blue">Batal</a>
                        <?php else: ?>
                            <button type="button" class="sgd-btn sgd-btn-sm sgd-btn-blue" onclick="document.getElementById('sgd-guild-editor-panel').style.display='none';">Batal</button>
                        <?php endif; ?>
                        <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">
                            <?php echo $edit_guild ? '💾 Simpan Perubahan Guild' : '✅ Buat Guild'; ?>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- GUILDS LIST GRID -->
    <?php if ( empty( $guilds ) ): ?>
        <div class="sgd-mytask-empty">
            <span style="font-size:38px; display:block; margin-bottom:8px;">🛡️</span>
            <strong>Belum ada Guild yang dibuat.</strong>
            <p>Gunakan formulir di atas untuk membuat Guild / Divisi pertama, menunjuk Guild Leader, dan menugaskan anggotanya.</p>
        </div>
    <?php else: ?>
        <div class="sgd-guild-grid">
            <?php foreach ( $guilds as $g ):
                $m_ids       = (array) ( $g->member_id_list ?? [] );
                $leader_id   = (int) ( $g->leader_id ?? 0 );
                $leader_u    = ( $leader_id > 0 && isset( $users_by_id[ $leader_id ] ) ) ? $users_by_id[ $leader_id ] : null;
                $can_title   = function_exists( 'sgd_user_can_assign_guild_member_title' ) && sgd_user_can_assign_guild_member_title( $g, $current_user_id );
                $g_diamonds  = 0;
                $g_xp        = 0;
                foreach ( $m_ids as $mid ) {
                    if ( function_exists( 'sgd_get_diamonds' ) ) {
                        $g_diamonds += (int) sgd_get_diamonds( $mid );
                    }
                    if ( function_exists( 'sgd_get_user_xp_data' ) ) {
                        $ux = sgd_get_user_xp_data( $mid );
                        $g_xp += (int) ( $ux['total_xp'] ?? 0 );
                    }
                }
                $available_users = array_filter( $all_users, function( $u ) use ( $m_ids ) {
                    return ! in_array( (int) $u->ID, $m_ids, true );
                } );
            ?>
                <div class="sgd-guild-card">
                    <div class="sgd-guild-card-top">
                        <div class="sgd-guild-card-badge"><?php echo esc_html( $g->icon ?: '🛡️' ); ?></div>
                        <div class="sgd-guild-card-head-text">
                            <h3 class="sgd-guild-card-title"><?php echo esc_html( $g->title ); ?></h3>
                            <p class="sgd-guild-card-desc">
                                <?php echo $g->description !== '' ? esc_html( $g->description ) : '<em>Belum ada deskripsi singkat.</em>'; ?>
                            </p>
                        </div>
                        <?php if ( $is_director ): ?>
                            <div class="sgd-guild-card-btns">
                                <a href="<?php echo esc_url( add_query_arg( [ 'sgd_page' => 'guild', 'edit_guild' => (int) $g->id ], home_url( '/' ) ) ); ?>"
                                   class="sgd-btn sgd-btn-sm sgd-btn-blue"
                                   title="Edit Guild">
                                    ✏️ Edit
                                </a>
                                <form method="post"
                                      action="<?php echo esc_url( $guild_url ); ?>"
                                      style="display:inline;"
                                      onsubmit="return confirm('Hapus Guild \'<?php echo esc_js( $g->title ); ?>\'? Anggota tidak akan terhapus, hanya dilepas dari Guild ini.');">
                                    <input type="hidden" name="sgd_action" value="sgd_guild_delete">
                                    <input type="hidden" name="sgd_guild_nonce" value="<?php echo esc_attr( $guild_nonce ); ?>">
                                    <input type="hidden" name="guild_id" value="<?php echo (int) $g->id; ?>">
                                    <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-red" title="Hapus Guild">🗑️</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- GUILD LEADER BAR -->
                    <div class="sgd-guild-leader-bar">
                        <div class="sgd-guild-leader-info">
                            <span class="sgd-guild-leader-tag">👑 GUILD LEADER</span>
                            <?php if ( $leader_u ): ?>
                                <strong class="sgd-guild-leader-name"><?php echo esc_html( $leader_u->display_name ); ?></strong>
                            <?php else: ?>
                                <span class="sgd-guild-leader-empty">Belum ditunjuk</span>
                            <?php endif; ?>
                        </div>

                        <?php if ( $is_director ): ?>
                            <form method="post" action="<?php echo esc_url( $guild_url ); ?>" class="sgd-guild-leader-quick-form">
                                <input type="hidden" name="sgd_action" value="sgd_guild_set_leader">
                                <input type="hidden" name="sgd_guild_nonce" value="<?php echo esc_attr( $guild_nonce ); ?>">
                                <input type="hidden" name="guild_id" value="<?php echo (int) $g->id; ?>">
                                <select name="leader_id" class="sgd-form-select sgd-guild-leader-select" aria-label="Pilih Guild Leader">
                                    <option value="0">— Kosongkan —</option>
                                    <?php foreach ( $all_users as $u ): ?>
                                        <option value="<?php echo (int) $u->ID; ?>" <?php selected( $leader_id, (int) $u->ID ); ?>>
                                            <?php echo esc_html( $u->display_name ); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-achievement">👑 Set Leader</button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <!-- LIVE STATS BAR -->
                    <div class="sgd-guild-stats-bar">
                        <div class="sgd-guild-stat">
                            <span class="sgd-guild-stat-lbl">MEMBERS</span>
                            <strong class="sgd-guild-stat-val"><?php echo count( $m_ids ); ?></strong>
                        </div>
                        <div class="sgd-guild-stat">
                            <span class="sgd-guild-stat-lbl">TOTAL VAULT</span>
                            <strong class="sgd-guild-stat-val is-gold"><?php echo number_format( $g_diamonds ); ?> 💎</strong>
                        </div>
                        <div class="sgd-guild-stat">
                            <span class="sgd-guild-stat-lbl">GUILD XP</span>
                            <strong class="sgd-guild-stat-val is-forest"><?php echo number_format( $g_xp ); ?> XP</strong>
                        </div>
                    </div>

                    <!-- ASSIGNED MEMBERS + CUSTOM TITLE ASSIGNMENT (GUILD LEADER & DIRECTOR) -->
                    <div class="sgd-guild-members-section">
                        <div class="sgd-guild-members-label">
                            Anggota Guild &amp; Custom Title (<?php echo count( $m_ids ); ?>)
                        </div>

                        <?php if ( empty( $m_ids ) ): ?>
                            <div class="sgd-guild-members-empty">Belum ada anggota ditugaskan.</div>
                        <?php else: ?>
                            <div class="sgd-guild-member-rows">
                                <?php foreach ( $m_ids as $mid ):
                                    $mu = $users_by_id[ (int) $mid ] ?? null;
                                    if ( ! $mu ) continue;
                                    $is_this_leader = ( $leader_id > 0 && (int) $mid === $leader_id );
                                    $cur_title      = (string) get_user_meta( (int) $mid, 'sgd_hero_title', true );
                                    if ( $cur_title === '' && function_exists( 'sgd_get_user_xp_data' ) ) {
                                        $ux_t = sgd_get_user_xp_data( (int) $mid );
                                        $cur_title = (string) ( $ux_t['title'] ?? '' );
                                    }
                                ?>
                                    <div class="sgd-guild-member-row <?php echo $is_this_leader ? 'is-leader-row' : ''; ?>">
                                        <div class="sgd-guild-member-row-head">
                                            <div class="sgd-guild-member-identity">
                                                <span class="sgd-guild-member-name">
                                                    <?php echo $is_this_leader ? '👑' : '👤'; ?>
                                                    <?php echo esc_html( $mu->display_name ); ?>
                                                </span>
                                                <?php if ( $is_this_leader ): ?>
                                                    <span class="sgd-guild-leader-mini-badge">LEADER</span>
                                                <?php endif; ?>
                                                <?php if ( $cur_title !== '' ): ?>
                                                    <span class="sgd-guild-member-current-title">🏷️ <?php echo esc_html( $cur_title ); ?></span>
                                                <?php endif; ?>
                                            </div>

                                            <?php if ( $is_director ): ?>
                                                <form method="post" action="<?php echo esc_url( $guild_url ); ?>" style="display:inline; margin:0;">
                                                    <input type="hidden" name="sgd_action" value="sgd_guild_remove_member">
                                                    <input type="hidden" name="sgd_guild_nonce" value="<?php echo esc_attr( $guild_nonce ); ?>">
                                                    <input type="hidden" name="guild_id" value="<?php echo (int) $g->id; ?>">
                                                    <input type="hidden" name="member_id" value="<?php echo (int) $mid; ?>">
                                                    <button type="submit" class="sgd-guild-remove-x" title="Keluarkan <?php echo esc_attr( $mu->display_name ); ?> dari Guild">&times;</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>

                                        <?php if ( $can_title ): ?>
                                            <form method="post" action="<?php echo esc_url( $guild_url ); ?>" class="sgd-guild-title-form">
                                                <input type="hidden" name="sgd_action" value="sgd_guild_assign_member_title">
                                                <input type="hidden" name="sgd_guild_nonce" value="<?php echo esc_attr( $guild_nonce ); ?>">
                                                <input type="hidden" name="guild_id" value="<?php echo (int) $g->id; ?>">
                                                <input type="hidden" name="member_id" value="<?php echo (int) $mid; ?>">
                                                <input type="text"
                                                       name="custom_title"
                                                       class="sgd-form-input sgd-guild-title-input"
                                                       placeholder="Custom title (mis. Senior MEP Lead, Tax Paladin)..."
                                                       value="<?php echo esc_attr( $cur_title ); ?>"
                                                       maxlength="40"
                                                       required>
                                                <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">👑 Set Title</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- QUICK ASSIGN MEMBER BAR (DIRECTOR ONLY) -->
                    <?php if ( $is_director && ! empty( $available_users ) ): ?>
                        <form method="post" action="<?php echo esc_url( $guild_url ); ?>" class="sgd-guild-quick-assign">
                            <input type="hidden" name="sgd_action" value="sgd_guild_add_member">
                            <input type="hidden" name="sgd_guild_nonce" value="<?php echo esc_attr( $guild_nonce ); ?>">
                            <input type="hidden" name="guild_id" value="<?php echo (int) $g->id; ?>">
                            <select name="member_id" class="sgd-form-select sgd-guild-quick-select" required>
                                <option value="">+ Pilih user untuk ditambahkan...</option>
                                <?php foreach ( $available_users as $au ):
                                    $au_tier = function_exists( 'sgd_get_user_role_tier' ) ? ucfirst( sgd_get_user_role_tier( $au->ID ) ) : 'Staff';
                                    $au_cur  = $user_guild_map[ (int) $au->ID ] ?? '';
                                ?>
                                    <option value="<?php echo (int) $au->ID; ?>">
                                        <?php echo esc_html( $au->display_name . ' [' . $au_tier . ']' . ( $au_cur ? ' — pindah dari ' . $au_cur : '' ) ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="sgd-btn sgd-btn-sm sgd-btn-green">+ Assign</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
(function() {
    document.querySelectorAll('#sgd-guild-icon-grid .sgd-guild-icon-opt input[type="radio"]').forEach(function(rad) {
        rad.addEventListener('change', function() {
            document.querySelectorAll('#sgd-guild-icon-grid .sgd-guild-icon-opt').forEach(function(lbl) {
                lbl.classList.remove('is-selected');
            });
            if (rad.checked && rad.parentElement) {
                rad.parentElement.classList.add('is-selected');
            }
        });
    });

    document.querySelectorAll('.sgd-guild-member-opt input[type="checkbox"]').forEach(function(cb) {
        cb.addEventListener('change', function() {
            if (cb.parentElement) {
                cb.parentElement.classList.toggle('is-checked', cb.checked);
            }
        });
    });
})();
</script>
