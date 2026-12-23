<?php
/**
 * SGD Project Manager Engine
 *
 * Provides:
 * - Database schema & initial seed for wp_sgd_projects (linked 1-to-1 with sgd_quest_teams type='proyek')
 * - Hybrid Indonesian & global address geocoder (offline-ready + optional manual lat/lng)
 * - Dynamic Project Boss HP calculation scaled by task Quest Rank (S/A/B/C/D/E/F)
 * - RTS Construction Building stage progression (Stages 0..4)
 * - 16-bit Chrono Trigger Boss Raid Slash animation queue (all task members surrounding boss + finisher slash + HP drop)
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Only Direktur (and Administrator) can create/edit/delete projects and assign managers.
 */
function sgd_user_can_manage_projects( $user_id = 0 ) {
    if ( ! $user_id ) {
        $user_id = get_current_user_id();
    }
    if ( ! $user_id ) {
        return false;
    }
    if ( function_exists( 'sgd_user_can_create_project' ) ) {
        return sgd_user_can_create_project( $user_id );
    }
    return user_can( $user_id, 'administrator' ) || user_can( $user_id, 'direktur' );
}

/**
 * Return true if $user_id is the assigned Manager of the given project (or team).
 */
function sgd_user_is_assigned_project_manager( $project_or_team, $user_id = 0 ) {
    if ( ! $user_id ) {
        $user_id = get_current_user_id();
    }
    if ( ! $user_id || ! $project_or_team ) {
        return false;
    }
    $mgr_id = is_object( $project_or_team )
        ? (int) ( $project_or_team->manager_id ?? 0 )
        : (int) ( $project_or_team['manager_id'] ?? 0 );
    return $mgr_id > 0 && $mgr_id === (int) $user_id;
}

/**
 * Return true if $user_id can manage a specific project's team members, tasks, Kanban board, and approvals:
 * - Direktur / Administrator (all projects)
 * - Assigned Manager of THAT specific project
 */
function sgd_user_can_manage_project_team( $project, $user_id = 0 ) {
    if ( ! $user_id ) {
        $user_id = get_current_user_id();
    }
    if ( ! $user_id || ! $project ) {
        return false;
    }
    if ( sgd_user_can_manage_projects( $user_id ) ) {
        return true;
    }
    return sgd_user_is_assigned_project_manager( $project, $user_id );
}

/**
 * Get all WordPress users matching a canonical role tier ('direktur', 'manager', 'teknisi').
 * Supports multiple Directors, multiple Managers, and multiple Technicians.
 */
function sgd_get_users_by_role_tier( $tier = 'manager' ) {
    $all = get_users( [ 'orderby' => 'display_name', 'order' => 'ASC' ] );
    $out = [];
    foreach ( $all as $u ) {
        $u_tier = function_exists( 'sgd_get_user_role_tier' ) ? sgd_get_user_role_tier( $u->ID ) : 'teknisi';
        if ( $u_tier === $tier ) {
            $out[] = $u;
        }
    }
    return $out;
}

/**
 * Boss HP value contributed by a single task based on its Quest Rank (S/A/B/C/D/E/F).
 * Higher level tasks add significantly more HP to the Project Boss Avatar.
 */
function sgd_get_task_boss_hp_map() {
    return [
        'F' => 100,
        'E' => 200,
        'D' => 350,
        'C' => 550,
        'B' => 800,
        'A' => 1200,
        'S' => 2000,
    ];
}

function sgd_get_task_boss_hp( $quest_level = 'F' ) {
    $rank = function_exists( 'sgd_normalize_quest_rank' )
        ? sgd_normalize_quest_rank( $quest_level )
        : strtoupper( trim( (string) $quest_level ) );
    $map = sgd_get_task_boss_hp_map();
    return (int) ( $map[ $rank ] ?? 100 );
}

/**
 * Hybrid Address Geocoder:
 * Resolves real-world approximate (lat, lng) from an Indonesian or global address string.
 * If explicit lat/lng are provided (e.g. from map click or client-side Nominatim), preserves them.
 */
function sgd_geocode_project_address( $address, $manual_lat = null, $manual_lng = null ) {
    $addr_clean = trim( (string) $address );
    $lower      = strtolower( $addr_clean );

    // 1) Explicit cities / regencies / provinces outside Jakarta street names (checked first so e.g. "Jl. Gatot Subroto Medan" -> Medan!)
    $cities = [
        // Non-Jakarta Jabodetabek & Banten
        'bsd'              => [ -6.3019, 106.6527, 'Tangerang Selatan' ],
        'serpong'          => [ -6.2861, 106.6650, 'Tangerang Selatan' ],
        'alam sutera'      => [ -6.2248, 106.6584, 'Tangerang' ],
        'karawaci'         => [ -6.2259, 106.6095, 'Tangerang' ],
        'bintaro'          => [ -6.2785, 106.7262, 'Tangerang Selatan' ],
        'tangerang selatan'=> [ -6.2886, 106.7179, 'Tangerang Selatan' ],
        'tangerang'        => [ -6.1783, 106.6319, 'Tangerang' ],
        'cikarang'         => [ -6.2865, 107.1520, 'Cikarang / Bekasi' ],
        'jababeka'         => [ -6.2920, 107.1630, 'Cikarang / Bekasi' ],
        'karawang'         => [ -6.3227, 107.3376, 'Karawang' ],
        'bekasi'           => [ -6.2383, 106.9756, 'Bekasi' ],
        'depok'            => [ -6.4025, 106.7942, 'Depok' ],
        'cibinong'         => [ -6.4816, 106.8541, 'Bogor' ],
        'sentul'           => [ -6.5650, 106.8586, 'Bogor' ],
        'bogor'            => [ -6.5971, 106.8060, 'Bogor' ],
        'serang'           => [ -6.1200, 106.1503, 'Banten' ],
        'cilegon'          => [ -6.0025, 106.0112, 'Banten' ],

        // West Java
        'bandung'          => [ -6.9175, 107.6191, 'Bandung, Jawa Barat' ],
        'cimahi'           => [ -6.8722, 107.5425, 'Cimahi, Jawa Barat' ],
        'cirebon'          => [ -6.7320, 108.5523, 'Cirebon, Jawa Barat' ],
        'sukabumi'         => [ -6.9277, 106.9300, 'Sukabumi, Jawa Barat' ],
        'tasikmalaya'      => [ -7.3274, 108.2207, 'Tasikmalaya, Jawa Barat' ],
        'purwakarta'       => [ -6.5569, 107.4433, 'Purwakarta, Jawa Barat' ],
        'subang'           => [ -6.5716, 107.7587, 'Subang, Jawa Barat' ],

        // Central Java & DIY
        'semarang'         => [ -6.9667, 110.4167, 'Semarang, Jawa Tengah' ],
        'surakarta'        => [ -7.5755, 110.8243, 'Surakarta, Jawa Tengah' ],
        'solo'             => [ -7.5755, 110.8243, 'Surakarta, Jawa Tengah' ],
        'yogyakarta'       => [ -7.7956, 110.3695, 'DI Yogyakarta' ],
        'jogja'            => [ -7.7956, 110.3695, 'DI Yogyakarta' ],
        'sleman'           => [ -7.7156, 110.3556, 'DI Yogyakarta' ],
        'magelang'         => [ -7.4797, 110.2177, 'Magelang, Jawa Tengah' ],
        'purwokerto'       => [ -7.4244, 109.2302, 'Purwokerto, Jawa Tengah' ],
        'tegal'            => [ -6.8797, 109.1256, 'Tegal, Jawa Tengah' ],
        'cilacap'          => [ -7.7279, 109.0059, 'Cilacap, Jawa Tengah' ],

        // East Java
        'surabaya'         => [ -7.2575, 112.7521, 'Surabaya, Jawa Timur' ],
        'sidoarjo'         => [ -7.4478, 112.7183, 'Sidoarjo, Jawa Timur' ],
        'gresik'           => [ -7.1566, 112.6555, 'Gresik, Jawa Timur' ],
        'malang'           => [ -7.9666, 112.6326, 'Malang, Jawa Timur' ],
        'kediri'           => [ -7.8480, 112.0178, 'Kediri, Jawa Timur' ],
        'banyuwangi'       => [ -8.2192, 114.3691, 'Banyuwangi, Jawa Timur' ],
        'jember'           => [ -8.1845, 113.6681, 'Jember, Jawa Timur' ],
        'madiun'           => [ -7.6298, 111.5239, 'Madiun, Jawa Timur' ],

        // Bali & Nusa Tenggara
        'denpasar'         => [ -8.6705, 115.2126, 'Denpasar, Bali' ],
        'kuta'             => [ -8.7185, 115.1686, 'Badung, Bali' ],
        'ubud'             => [ -8.5069, 115.2625, 'Gianyar, Bali' ],
        'nusa dua'         => [ -8.8005, 115.2334, 'Badung, Bali' ],
        'bali'             => [ -8.4095, 115.1889, 'Bali' ],
        'mataram'          => [ -8.5833, 116.1167, 'Lombok, NTB' ],
        'lombok'           => [ -8.6500, 116.3249, 'Lombok, NTB' ],
        'kupang'           => [ -10.1772, 123.6070, 'Kupang, NTT' ],
        'labuan bajo'      => [ -8.4964, 119.8877, 'Manggarai Barat, NTT' ],

        // Sumatra
        'banda aceh'       => [ 5.5483, 95.3238, 'Aceh' ],
        'aceh'             => [ 5.5483, 95.3238, 'Aceh' ],
        'medan'            => [ 3.5952, 98.6722, 'Medan, Sumatera Utara' ],
        'padang'           => [ -0.9471, 100.4172, 'Padang, Sumatera Barat' ],
        'pekanbaru'        => [ 0.5071, 101.4478, 'Pekanbaru, Riau' ],
        'batam'            => [ 1.0456, 104.0305, 'Batam, Kep. Riau' ],
        'jambi'            => [ -1.6101, 103.6131, 'Jambi' ],
        'palembang'        => [ -2.9761, 104.7754, 'Palembang, Sumatera Selatan' ],
        'bengkulu'         => [ -3.7928, 102.2608, 'Bengkulu' ],
        'bandar lampung'   => [ -5.4500, 105.2667, 'Lampung' ],
        'lampung'          => [ -5.4500, 105.2667, 'Lampung' ],

        // Kalimantan
        'pontianak'        => [ -0.0263, 109.3425, 'Pontianak, Kalbar' ],
        'palangkaraya'     => [ -2.2136, 113.9108, 'Palangkaraya, Kalteng' ],
        'banjarmasin'      => [ -3.3194, 114.5908, 'Banjarmasin, Kalsel' ],
        'balikpapan'       => [ -1.2379, 116.8529, 'Balikpapan, Kaltim' ],
        'samarinda'        => [ -0.5022, 117.1536, 'Samarinda, Kaltim' ],
        'ikn'              => [ -0.9730, 116.7090, 'IKN Nusantara, Kaltim' ],
        'nusantara'        => [ -0.9730, 116.7090, 'IKN Nusantara, Kaltim' ],

        // Sulawesi, Maluku, Papua
        'makassar'         => [ -5.1477, 119.4327, 'Makassar, Sulsel' ],
        'manado'           => [ 1.4748, 124.8421, 'Manado, Sulut' ],
        'palu'             => [ -0.8917, 119.8707, 'Palu, Sulteng' ],
        'kendari'          => [ -3.9985, 122.5129, 'Kendari, Sultra' ],
        'ambon'            => [ -3.6954, 128.1814, 'Ambon, Maluku' ],
        'sorong'           => [ -0.8762, 131.2558, 'Sorong, Papua Barat' ],
        'jayapura'         => [ -2.5916, 140.6690, 'Jayapura, Papua' ],
        'papua'            => [ -4.2699, 138.0804, 'Papua' ],
    ];

    // 2) Jakarta Districts & Streets (matched when address is in Jakarta or doesn't name another city)
    $jakarta_districts = [
        'scbd'             => [ -6.2255, 106.8096, 'Jakarta Selatan' ],
        'sudirman'         => [ -6.2246, 106.8098, 'Jakarta Selatan' ],
        'thamrin'          => [ -6.1932, 106.8230, 'Jakarta Pusat' ],
        'kuningan'         => [ -6.2297, 106.8295, 'Jakarta Selatan' ],
        'rasuna said'      => [ -6.2215, 106.8327, 'Jakarta Selatan' ],
        'gatot subroto'    => [ -6.2312, 106.8180, 'Jakarta Selatan' ],
        'senayan'          => [ -6.2270, 106.7995, 'Jakarta Selatan' ],
        'kemang'           => [ -6.2615, 106.8133, 'Jakarta Selatan' ],
        'tb simatupang'    => [ -6.2923, 106.8087, 'Jakarta Selatan' ],
        'pondok indah'     => [ -6.2655, 106.7832, 'Jakarta Selatan' ],
        'kelapa gading'    => [ -6.1574, 106.9086, 'Jakarta Utara' ],
        'pluit'            => [ -6.1180, 106.7915, 'Jakarta Utara' ],
        'pantai indah'     => [ -6.1095, 106.7405, 'Jakarta Utara' ],
        'pik'              => [ -6.1095, 106.7405, 'Jakarta Utara' ],
        'tanjung priok'    => [ -6.1102, 106.8825, 'Jakarta Utara' ],
        'sunter'           => [ -6.1436, 106.8673, 'Jakarta Utara' ],
        'puri indah'       => [ -6.1875, 106.7336, 'Jakarta Barat' ],
        'grogol'           => [ -6.1669, 106.7897, 'Jakarta Barat' ],
        'slipi'            => [ -6.1912, 106.7975, 'Jakarta Barat' ],
        'cengkareng'       => [ -6.1489, 106.7347, 'Jakarta Barat' ],
        'cakung'           => [ -6.1832, 106.9437, 'Jakarta Timur' ],
        'pulogadung'       => [ -6.1920, 106.9012, 'Jakarta Timur' ],
        'cawang'           => [ -6.2458, 106.8712, 'Jakarta Timur' ],
        'menteng'          => [ -6.1950, 106.8364, 'Jakarta Pusat' ],
        'kemayoran'        => [ -6.1563, 106.8548, 'Jakarta Pusat' ],
        'jakarta selatan'  => [ -6.2615, 106.8106, 'Jakarta Selatan' ],
        'jakarta pusat'    => [ -6.1862, 106.8341, 'Jakarta Pusat' ],
        'jakarta utara'    => [ -6.1384, 106.8640, 'Jakarta Utara' ],
        'jakarta barat'    => [ -6.1674, 106.7637, 'Jakarta Barat' ],
        'jakarta timur'    => [ -6.2250, 106.9004, 'Jakarta Timur' ],
        'jakarta'          => [ -6.2088, 106.8456, 'DKI Jakarta' ],
    ];

    $matched_region = '';
    $found = null;
    $locations = array_merge( $cities, $jakarta_districts );
    foreach ( $locations as $keyword => $coords ) {
        if ( $lower !== '' && strpos( $lower, $keyword ) !== false ) {
            $found = $coords;
            $matched_region = $coords[2];
            break;
        }
    }

    // If caller supplied explicit valid coordinates (from map click or Nominatim), keep them
    if ( $manual_lat !== null && $manual_lng !== null && is_numeric( $manual_lat ) && is_numeric( $manual_lng ) ) {
        $lat_f = (float) $manual_lat;
        $lng_f = (float) $manual_lng;
        if ( $lat_f >= -85 && $lat_f <= 85 && $lng_f >= -180 && $lng_f <= 180 && ( abs( $lat_f ) > 0.0001 || abs( $lng_f ) > 0.0001 ) ) {
            return [
                'lat'          => round( $lat_f, 6 ),
                'lng'          => round( $lng_f, 6 ),
                'region_label' => $matched_region ?: ( $addr_clean ? wp_trim_words( $addr_clean, 3, '' ) : 'Lokasi Proyek' ),
            ];
        }
    }

    // Deterministic subtle jitter so multiple projects in the same city stay visually distinct on the map
    $hash = abs( crc32( $lower ?: 'sgd-project' ) );
    $jitter_lat = ( ( ( $hash % 100 ) / 100 ) - 0.5 ) * 0.045;
    $jitter_lng = ( ( ( (int) ( $hash / 100 ) % 100 ) / 100 ) - 0.5 ) * 0.045;

    if ( $found ) {
        return [
            'lat'          => round( $found[0] + $jitter_lat, 6 ),
            'lng'          => round( $found[1] + $jitter_lng, 6 ),
            'region_label' => $found[2],
        ];
    }

    // Default fallback: spread across Greater Jakarta / West Java corridor if unknown address
    $base_lat = -6.22 + ( ( ( $hash % 100 ) / 100 ) - 0.5 ) * 0.28;
    $base_lng = 106.85 + ( ( ( (int) ( $hash / 100 ) % 100 ) / 100 ) - 0.5 ) * 0.42;

    return [
        'lat'          => round( $base_lat, 6 ),
        'lng'          => round( $base_lng, 6 ),
        'region_label' => 'Area Jabodetabek',
    ];
}

/**
 * Create wp_sgd_projects table & seed realistic Indonesian projects on first run.
 */
function sgd_install_projects_database() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $table_projects = $wpdb->prefix . 'sgd_projects';
    $sql_projects = "CREATE TABLE IF NOT EXISTS $table_projects (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        team_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        manager_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        name VARCHAR(255) NOT NULL,
        address TEXT NOT NULL,
        description TEXT DEFAULT NULL,
        lat DECIMAL(10, 6) NOT NULL DEFAULT -6.208800,
        lng DECIMAL(10, 6) NOT NULL DEFAULT 106.845600,
        region_label VARCHAR(120) DEFAULT '',
        boss_style VARCHAR(40) NOT NULL DEFAULT 'iron_golem',
        created_by BIGINT UNSIGNED NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY team_idx (team_id),
        KEY manager_idx (manager_id)
    ) $charset_collate;";
    dbDelta( $sql_projects );

    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_projects'" ) != $table_projects ) {
        $wpdb->query( $sql_projects );
    }

    // Ensure manager_id column exists for existing installations
    $has_mgr_col = $wpdb->get_results( "SHOW COLUMNS FROM `$table_projects` LIKE 'manager_id'" );
    if ( empty( $has_mgr_col ) ) {
        $wpdb->query( "ALTER TABLE `$table_projects` ADD COLUMN `manager_id` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `team_id`" );
    }

    // One-time realistic seed if projects table is empty
    if ( ! get_option( 'sgd_projects_seeded_v1' ) ) {
        $existing_cnt = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table_projects`" );
        if ( $existing_cnt === 0 ) {
            sgd_seed_initial_projects();
        }
        update_option( 'sgd_projects_seeded_v1', 1 );
    }

    // One-time backfill: assign sample 'manager' user to existing projects lacking a manager_id and sync with sgd_quest_teams
    if ( ! get_option( 'sgd_projects_manager_backfill_v1' ) ) {
        $table_teams = $wpdb->prefix . 'sgd_quest_teams';
        $mgr_u = get_user_by( 'login', 'manager' );
        $default_mgr_id = $mgr_u ? (int) $mgr_u->ID : 0;
        $projs = $wpdb->get_results( "SELECT id, team_id, manager_id FROM `$table_projects`" );
        foreach ( (array) $projs as $pr ) {
            $resolved_mgr = (int) ( $pr->manager_id ?? 0 );
            if ( $resolved_mgr <= 0 && $default_mgr_id > 0 ) {
                $resolved_mgr = $default_mgr_id;
            } elseif ( $resolved_mgr <= 0 && ! empty( $pr->team_id ) ) {
                $resolved_mgr = (int) $wpdb->get_var( $wpdb->prepare( "SELECT manager_id FROM `$table_teams` WHERE id = %d", (int) $pr->team_id ) );
            }
            if ( $resolved_mgr > 0 ) {
                $wpdb->update( $table_projects, [ 'manager_id' => $resolved_mgr ], [ 'id' => (int) $pr->id ] );
                if ( ! empty( $pr->team_id ) ) {
                    $cur_mstr = (string) $wpdb->get_var( $wpdb->prepare( "SELECT member_ids FROM `$table_teams` WHERE id = %d", (int) $pr->team_id ) );
                    $m_arr = array_filter( array_map( 'intval', explode( ',', $cur_mstr ) ) );
                    if ( ! in_array( $resolved_mgr, $m_arr, true ) ) {
                        $m_arr[] = $resolved_mgr;
                    }
                    $wpdb->update( $table_teams, [
                        'manager_id' => $resolved_mgr,
                        'member_ids' => implode( ',', array_unique( $m_arr ) ),
                    ], [ 'id' => (int) $pr->team_id ] );
                }
            }
        }
        update_option( 'sgd_projects_manager_backfill_v1', 1 );
    }

    // One-time rebrand migration: standardize company name to "Sunggiardi Construction (SGD)"
    if ( ! get_option( 'sgd_rebrand_sunggiardi_v2' ) ) {
        $table_teams = $wpdb->prefix . 'sgd_quest_teams';
        $table_tasks = $wpdb->prefix . 'sgd_quest_tasks';
        $wpdb->query( "UPDATE `$table_projects` SET `name` = REPLACE(REPLACE(REPLACE(`name`, 'SGD (Sunggiardi Construction)', 'Sunggiardi Construction (SGD)'), 'Sinar Graha Mandiri', 'Sunggiardi Construction (SGD)'), 'Sinar Graha', 'Sunggiardi Construction (SGD)') WHERE `name` LIKE '%Sinar Graha%' OR `name` LIKE '%SGD (Sunggiardi Construction)%'" );
        $wpdb->query( "UPDATE `$table_teams` SET `name` = REPLACE(REPLACE(REPLACE(`name`, 'SGD (Sunggiardi Construction)', 'Sunggiardi Construction (SGD)'), 'Sinar Graha Mandiri', 'Sunggiardi Construction (SGD)'), 'Sinar Graha', 'Sunggiardi Construction (SGD)') WHERE `name` LIKE '%Sinar Graha%' OR `name` LIKE '%SGD (Sunggiardi Construction)%'" );
        $wpdb->query( "UPDATE `$table_tasks` SET `description` = REPLACE(REPLACE(REPLACE(`description`, 'SGD (Sunggiardi Construction)', 'Sunggiardi Construction (SGD)'), 'Sinar Graha Mandiri', 'Sunggiardi Construction (SGD)'), 'Sinar Graha', 'Sunggiardi Construction (SGD)') WHERE `description` LIKE '%Sinar Graha%' OR `description` LIKE '%SGD (Sunggiardi Construction)%'" );
        $wpdb->query( "UPDATE `{$wpdb->usermeta}` SET `meta_value` = REPLACE(REPLACE(REPLACE(`meta_value`, 'SGD (Sunggiardi Construction)', 'Sunggiardi Construction (SGD)'), 'Sinar Graha Mandiri', 'Sunggiardi Construction (SGD)'), 'Sinar Graha', 'Sunggiardi Construction (SGD)') WHERE `meta_key` = 'sgd_faction' AND (`meta_value` LIKE '%Sinar Graha%' OR `meta_value` LIKE '%SGD (Sunggiardi Construction)%')" );
        update_option( 'sgd_rebrand_sunggiardi_v2', 1 );
    }
}

/**
 * Seed initial projects across Indonesia with varied RTS building stages & multi-member tasks.
 */
function sgd_seed_initial_projects() {
    global $wpdb;
    $table_projects    = $wpdb->prefix . 'sgd_projects';
    $table_quest_teams = $wpdb->prefix . 'sgd_quest_teams';
    $table_quest_tasks = $wpdb->prefix . 'sgd_quest_tasks';

    $adm_u  = get_user_by( 'login', 'admin' );
    $emp1_u = get_user_by( 'login', 'employee' );
    $emp2_u = get_user_by( 'login', 'employee2' );
    $emp3_u = get_user_by( 'login', 'employee3' );
    $emp4_u = get_user_by( 'login', 'employee4' );

    $adm_id  = $adm_u ? (int) $adm_u->ID : 1;
    $emp1_id = $emp1_u ? (int) $emp1_u->ID : $adm_id;
    $emp2_id = $emp2_u ? (int) $emp2_u->ID : $adm_id;
    $emp3_id = $emp3_u ? (int) $emp3_u->ID : $emp1_id;
    $emp4_id = $emp4_u ? (int) $emp4_u->ID : $emp2_id;

    $all_members_str = implode( ',', array_unique( array_filter( [ $adm_id, $emp1_id, $emp2_id, $emp3_id, $emp4_id ] ) ) );
    $raid_duo_str    = implode( ',', array_unique( array_filter( [ $emp1_id, $emp3_id, $emp2_id ] ) ) );
    $raid_trio_str   = implode( ',', array_unique( array_filter( [ $emp1_id, $emp2_id, $emp3_id, $emp4_id ] ) ) );

    $now = current_time( 'mysql' );
    $today = current_time( 'Y-m-d' );

    // 1. Link existing 'Proyek Revitalisasi Konstruksi Alpha' if present
    $existing_proyek = $wpdb->get_row( "SELECT * FROM `$table_quest_teams` WHERE type = 'proyek' ORDER BY id ASC LIMIT 1" );
    if ( $existing_proyek ) {
        $wpdb->insert( $table_projects, [
            'team_id'      => (int) $existing_proyek->id,
            'name'         => $existing_proyek->name,
            'address'      => 'Jl. Jend. Sudirman Kav. 52, SCBD, Jakarta Selatan',
            'description'  => $existing_proyek->description ?: 'Revitalisasi konstruksi utama & pemeliharaan sistem gedung pusat.',
            'lat'          => -6.224600,
            'lng'          => 106.809800,
            'region_label' => 'Jakarta Selatan',
            'boss_style'   => 'iron_golem',
            'created_by'   => $adm_id,
            'created_at'   => $now,
            'updated_at'   => $now,
        ] );
        // Ensure employee (Teknisi) has at least one active multi-member task in this project
        $has_emp1_task = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `$table_quest_tasks` WHERE team_id = %d AND column_name NOT IN ('Selesai','Batal') AND FIND_IN_SET(%d, assigned_members)",
            $existing_proyek->id, $emp1_id
        ) );
        if ( $has_emp1_task === 0 ) {
            $wpdb->insert( $table_quest_tasks, [
                'team_id'          => (int) $existing_proyek->id,
                'column_name'      => 'Dikerjakan',
                'title'            => 'Kalibrasi Panel Listrik & Uji Beban Zona Utama',
                'icon'             => 'thunder_bolt',
                'description'      => '<p>Inspeksi jalur distribusi tegangan rendah dan pengujian beban panel utama gedung.</p>',
                'scheduled_date'   => $today,
                'assigned_members' => $raid_duo_str,
                'quest_level'      => 'C',
                'reward_type'      => 'both',
                'reward_xp'        => 350,
                'reward_gold'      => 120,
                'created_by'       => $emp2_id,
                'created_at'       => $now,
                'updated_at'       => $now,
            ] );
        }
    }

    // Helper to create a seeded project + linked team + tasks
    $seed_defs = [
        [
            'name'         => 'Menara Sunggiardi Construction (SGD) BSD',
            'address'      => 'Jl. BSD Boulevard Utara No. 18, Serpong, Tangerang Selatan',
            'description'  => 'Pembangunan gedung perkantoran & pusat operasional 6 lantai area BSD City.',
            'lat'          => -6.301900,
            'lng'          => 106.652700,
            'region_label' => 'Tangerang Selatan',
            'boss_style'   => 'sky_titan',
            'tasks'        => [
                [ 'title' => 'Pemasangan Perancah & Pengecoran Pondasi Bore Pile', 'rank' => 'B', 'col' => 'Dikerjakan', 'members' => $raid_trio_str, 'xp' => 500, 'gold' => 180 ],
                [ 'title' => 'Instalasi Pipa Hydrant & Pompa Basement', 'rank' => 'D', 'col' => 'To do list', 'members' => $raid_duo_str, 'xp' => 300, 'gold' => 90 ],
                [ 'title' => 'Survey Elevasi & Pengukuran Grid Struktur', 'rank' => 'E', 'col' => 'To do list', 'members' => $emp1_id . ',' . $emp3_id, 'xp' => 220, 'gold' => 70 ],
            ],
        ],
        [
            'name'         => 'Pabrik Logistik Jababeka Cikarang',
            'address'      => 'Kawasan Industri Jababeka II Blok C, Cikarang, Bekasi',
            'description'  => 'Konstruksi rangka baja gudang logistik dingin & instalasi sistem chiller.',
            'lat'          => -6.286500,
            'lng'          => 107.152000,
            'region_label' => 'Cikarang / Bekasi',
            'boss_style'   => 'mecha_crane',
            'tasks'        => [
                [ 'title' => 'Ereksi Kolom Baja WF & Kuda-Kuda Atap', 'rank' => 'B', 'col' => 'Selesai', 'members' => $raid_duo_str, 'xp' => 550, 'gold' => 180 ],
                [ 'title' => 'Pemasangan Panel Insulated Cold Storage', 'rank' => 'C', 'col' => 'Dikerjakan', 'members' => $raid_trio_str, 'xp' => 420, 'gold' => 140 ],
                [ 'title' => 'Testing & Commissioning Chiller Unit 1-2', 'rank' => 'D', 'col' => 'To do list', 'members' => $emp1_id . ',' . $emp4_id, 'xp' => 320, 'gold' => 100 ],
            ],
        ],
        [
            'name'         => 'Pusat Distribusi Sunggiardi Construction (SGD) Surabaya',
            'address'      => 'Jl. Basuki Rahmat No. 88, Genteng, Surabaya, Jawa Timur',
            'description'  => 'Renovasi total gedung cabang timur, fasad kaca, dan sistem otomasi HVAC.',
            'lat'          => -7.265400,
            'lng'          => 112.741800,
            'region_label' => 'Surabaya, Jawa Timur',
            'boss_style'   => 'citadel_dragon',
            'tasks'        => [
                [ 'title' => 'Struktur Atap Baja Ringan & Waterproofing Rooftop', 'rank' => 'A', 'col' => 'Selesai', 'members' => $raid_trio_str, 'xp' => 750, 'gold' => 250 ],
                [ 'title' => 'Instalasi Curtain Wall Kaca Fasad Utama', 'rank' => 'C', 'col' => 'Selesai', 'members' => $raid_duo_str, 'xp' => 400, 'gold' => 130 ],
                [ 'title' => 'Finalisasi Commissioning HVAC & Serah Terima', 'rank' => 'D', 'col' => 'Dikerjakan', 'members' => $raid_trio_str, 'xp' => 320, 'gold' => 100 ],
            ],
        ],
        [
            'name'         => 'Hub Operasional Sunggiardi Construction (SGD) Bandung',
            'address'      => 'Jl. Asia Afrika No. 45, Sumur Bandung, Bandung, Jawa Barat',
            'description'  => 'Gedung cabang operasional regional Jawa Barat — siap operasional penuh.',
            'lat'          => -6.921800,
            'lng'          => 107.607100,
            'region_label' => 'Bandung, Jawa Barat',
            'boss_style'   => 'citadel_dragon',
            'tasks'        => [
                [ 'title' => 'Renovasi Interior & Ruang Kontrol Utama', 'rank' => 'C', 'col' => 'Selesai', 'members' => $raid_duo_str, 'xp' => 380, 'gold' => 120 ],
                [ 'title' => 'Uji Kelayakan Listrik, Genset & Proteksi Petir', 'rank' => 'D', 'col' => 'Selesai', 'members' => $raid_trio_str, 'xp' => 300, 'gold' => 95 ],
            ],
        ],
    ];

    foreach ( $seed_defs as $sd ) {
        $wpdb->insert( $table_quest_teams, [
            'name'        => $sd['name'],
            'type'        => 'proyek',
            'description' => $sd['description'],
            'manager_id'  => $emp2_id,
            'member_ids'  => $all_members_str,
            'created_by'  => $adm_id,
            'created_at'  => $now,
            'updated_at'  => $now,
        ] );
        $new_team_id = (int) $wpdb->insert_id;

        $wpdb->insert( $table_projects, [
            'team_id'      => $new_team_id,
            'name'         => $sd['name'],
            'address'      => $sd['address'],
            'description'  => $sd['description'],
            'lat'          => $sd['lat'],
            'lng'          => $sd['lng'],
            'region_label' => $sd['region_label'],
            'boss_style'   => $sd['boss_style'],
            'created_by'   => $adm_id,
            'created_at'   => $now,
            'updated_at'   => $now,
        ] );

        foreach ( $sd['tasks'] as $idx => $tk ) {
            $is_done = ( $tk['col'] === 'Selesai' );
            $wpdb->insert( $table_quest_tasks, [
                'team_id'             => $new_team_id,
                'column_name'         => $tk['col'],
                'verification_status' => $is_done ? 'verified' : 'none',
                'work_verified'       => $is_done ? 1 : 0,
                'verified_by'         => $is_done ? $emp2_id : 0,
                'verified_at'         => $is_done ? $now : null,
                'title'               => $tk['title'],
                'icon'                => 'masamune',
                'description'         => '<p>Tugas proyek lapangan untuk ' . esc_html( $sd['name'] ) . '.</p>',
                'scheduled_date'      => $today,
                'assigned_members'    => $tk['members'],
                'sort_order'          => $idx + 1,
                'quest_level'         => $tk['rank'],
                'reward_type'         => 'both',
                'reward_xp'           => $tk['xp'],
                'reward_gold'         => $tk['gold'],
                'reward_awarded'      => $is_done ? 1 : 0,
                'completed_by'        => $is_done ? $emp1_id : 0,
                'completed_time'      => $is_done ? $now : null,
                'created_by'          => $emp2_id,
                'created_at'          => $now,
                'updated_at'          => $now,
            ] );
        }
    }
}

/**
 * Compute Boss HP, completion %, and RTS building construction stage (0..4) for a project's linked team.
 */
function sgd_compute_project_boss_stats( $team_id, $include_tasks = false ) {
    global $wpdb;
    $table_tasks = $wpdb->prefix . 'sgd_quest_tasks';
    $team_id = (int) $team_id;

    $rows = $team_id > 0
        ? $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM `$table_tasks` WHERE team_id = %d AND column_name != 'Batal' ORDER BY (column_name IN ('Selesai','Submitted')) ASC, id DESC",
            $team_id
        ) )
        : [];

    $max_hp            = 0;
    $dealt_hp          = 0;
    $verified_dealt_hp = 0;
    $submitted_hp      = 0;
    $total_tasks       = 0;
    $done_tasks        = 0;
    $submitted_tasks   = 0;
    $active_tasks      = 0;
    $member_id_set     = [];
    $hydrated_tasks    = [];

    foreach ( (array) $rows as $row ) {
        $total_tasks++;
        $hp_val = sgd_get_task_boss_hp( $row->quest_level ?? 'F' );
        $max_hp += $hp_val;

        $col = (string) ( $row->column_name ?? 'To do list' );
        if ( $col === 'Selesai' ) {
            $done_tasks++;
            $dealt_hp += $hp_val;
            $verified_dealt_hp += $hp_val;
        } elseif ( $col === 'Submitted' ) {
            $submitted_tasks++;
            $dealt_hp += $hp_val;
            $submitted_hp += $hp_val;
        } else {
            $active_tasks++;
        }

        $m_ids = array_filter( array_map( 'intval', explode( ',', (string) ( $row->assigned_members ?? '' ) ) ) );
        foreach ( $m_ids as $mid ) {
            $member_id_set[ $mid ] = $mid;
        }

        if ( $include_tasks ) {
            if ( function_exists( 'sgd_hydrate_task_workflow_meta' ) ) {
                sgd_hydrate_task_workflow_meta( $row );
            }
            $row->boss_hp = $hp_val;
            $row->assigned_ids = array_values( array_unique( $m_ids ) );
            $row->members_detail = [];
            foreach ( $row->assigned_ids as $mid ) {
                $u = get_user_by( 'id', $mid );
                if ( $u ) {
                    $row->members_detail[] = [
                        'id'           => $mid,
                        'display_name' => $u->display_name,
                        'avatar'       => function_exists( 'sgd_get_user_avatar' ) ? sgd_get_user_avatar( $mid ) : '⚔️',
                        'rpg_class'    => function_exists( 'sgd_get_user_rpg_class' ) ? sgd_get_user_rpg_class( $mid ) : 'warrior',
                        'job_class'    => function_exists( 'sgd_get_user_job_class' ) ? sgd_get_user_job_class( $mid ) : 'Teknisi',
                        'level'        => function_exists( 'sgd_get_user_xp_data' ) ? (int) ( sgd_get_user_xp_data( $mid )['level'] ?? 1 ) : 1,
                    ];
                }
            }
            // Attach uploaded proof photos/files so Manager can inspect proof before approving
            $att_table = $wpdb->prefix . 'sgd_quest_attachments';
            $att_rows  = $wpdb->get_results( $wpdb->prepare(
                "SELECT id, file_url, file_name, file_type, user_id, created_at FROM `$att_table` WHERE task_id = %d ORDER BY id DESC LIMIT 4",
                (int) $row->id
            ) );
            $row->proof_attachments = [];
            foreach ( (array) $att_rows as $ar ) {
                $row->proof_attachments[] = [
                    'file_url'   => (string) $ar->file_url,
                    'file_name'  => (string) $ar->file_name,
                    'file_type'  => (string) ( $ar->file_type ?? '' ),
                    'created_at' => (string) ( $ar->created_at ?? '' ),
                ];
            }
            $hydrated_tasks[] = $row;
        }
    }

    $current_hp       = max( 0, $max_hp - $dealt_hp );
    $hp_percent       = $max_hp > 0 ? (int) round( ( $current_hp / $max_hp ) * 100 ) : 0;
    $progress_percent = $max_hp > 0 ? (int) round( ( $dealt_hp / $max_hp ) * 100 ) : 0;
    $boss_defeated    = ( $total_tasks > 0 && $current_hp <= 0 );

    if ( $total_tasks === 0 || $progress_percent <= 0 ) {
        $stage = 0;
    } elseif ( $progress_percent < 35 ) {
        $stage = 1;
    } elseif ( $progress_percent < 65 ) {
        $stage = 2;
    } elseif ( $progress_percent < 100 ) {
        $stage = 3;
    } else {
        $stage = 4;
    }

    $stage_meta = function_exists( 'sgd_get_building_stage_meta' )
        ? sgd_get_building_stage_meta( $stage )
        : [ 'stage' => $stage, 'label' => 'Tahap ' . ( $stage + 1 ), 'short' => 'Tahap ' . ( $stage + 1 ), 'badge' => '🏗️', 'color' => '#d97706' ];

    return [
        'max_hp'            => $max_hp,
        'current_hp'        => $current_hp,
        'dealt_hp'          => $dealt_hp,
        'verified_dealt_hp' => $verified_dealt_hp,
        'submitted_hp'      => $submitted_hp,
        'hp_percent'        => $hp_percent,
        'progress_percent'  => $progress_percent,
        'total_tasks'       => $total_tasks,
        'done_tasks'        => $done_tasks,
        'submitted_tasks'   => $submitted_tasks,
        'active_tasks'      => $active_tasks,
        'boss_defeated'     => $boss_defeated,
        'building_stage'    => $stage,
        'building_meta'     => $stage_meta,
        'member_ids'        => array_values( $member_id_set ),
        'tasks'             => $hydrated_tasks,
    ];
}

/**
 * Hydrate a project DB row with live boss HP, building stage, and metadata.
 */
function sgd_hydrate_project( $project, $include_tasks = false ) {
    global $wpdb;
    if ( ! $project ) {
        return null;
    }
    $stats = sgd_compute_project_boss_stats( (int) $project->team_id, $include_tasks );
    foreach ( $stats as $k => $v ) {
        $project->$k = $v;
    }
    $boss_opts = function_exists( 'sgd_get_project_boss_options' ) ? sgd_get_project_boss_options() : [];
    $style_key = isset( $boss_opts[ $project->boss_style ] ) ? $project->boss_style : 'iron_golem';
    $project->boss_style = $style_key;
    $project->boss_meta  = $boss_opts[ $style_key ] ?? [
        'key' => 'iron_golem', 'name' => 'Golem Konstruksi', 'title' => 'Titan Baja', 'accent' => '#f59e0b',
    ];
    $creator = get_user_by( 'id', (int) $project->created_by );
    $project->creator_name = $creator ? $creator->display_name : 'Direktur';

    // Load linked Kanban team metadata (assigned manager & project team members)
    $team_row = ! empty( $project->team_id )
        ? $wpdb->get_row( $wpdb->prepare( "SELECT manager_id, member_ids FROM `{$wpdb->prefix}sgd_quest_teams` WHERE id = %d", (int) $project->team_id ) )
        : null;

    $mgr_id = (int) ( $project->manager_id ?? 0 );
    if ( $mgr_id <= 0 && $team_row && ! empty( $team_row->manager_id ) ) {
        $mgr_id = (int) $team_row->manager_id;
    }
    $project->manager_id = $mgr_id;
    $mgr_u = $mgr_id > 0 ? get_user_by( 'id', $mgr_id ) : null;
    $project->manager_name   = $mgr_u ? $mgr_u->display_name : 'Belum Ditugaskan';
    $project->manager_avatar = $mgr_u && function_exists( 'sgd_get_user_avatar' ) ? sgd_get_user_avatar( $mgr_id ) : '💼';

    $raw_team_mids = $team_row ? explode( ',', (string) ( $team_row->member_ids ?? '' ) ) : [];
    $team_mids = array_values( array_unique( array_filter( array_map( 'intval', $raw_team_mids ) ) ) );
    if ( $mgr_id > 0 && ! in_array( $mgr_id, $team_mids, true ) ) {
        array_unshift( $team_mids, $mgr_id );
    }
    $project->team_member_ids = $team_mids;
    $project->team_members    = [];
    foreach ( $team_mids as $tmid ) {
        $mu = get_user_by( 'id', $tmid );
        if ( ! $mu ) {
            continue;
        }
        $project->team_members[] = [
            'id'           => $tmid,
            'display_name' => $mu->display_name,
            'user_login'   => $mu->user_login,
            'avatar'       => function_exists( 'sgd_get_user_avatar' ) ? sgd_get_user_avatar( $tmid ) : '⚔️',
            'job_class'    => function_exists( 'sgd_get_user_job_class' ) ? sgd_get_user_job_class( $tmid ) : 'Teknisi',
            'role_tier'    => function_exists( 'sgd_get_user_role_tier' ) ? sgd_get_user_role_tier( $tmid ) : 'teknisi',
            'is_manager'   => ( $mgr_id > 0 && $tmid === $mgr_id ),
            'hp_data'      => function_exists( 'sgd_get_user_hp_data' ) ? sgd_get_user_hp_data( $tmid ) : [ 'hp' => 100, 'max_hp' => 100, 'percent' => 100, 'status' => 'healthy', 'is_ko' => false ],
        ];
    }

    return $project;
}

function sgd_get_projects( $include_tasks = false ) {
    global $wpdb;
    $table_projects = $wpdb->prefix . 'sgd_projects';
    $rows = $wpdb->get_results( "SELECT * FROM `$table_projects` ORDER BY id DESC" );
    $out = [];
    foreach ( (array) $rows as $r ) {
        $out[] = sgd_hydrate_project( $r, $include_tasks );
    }
    return $out;
}

function sgd_get_project( $project_id, $include_tasks = false ) {
    global $wpdb;
    $table_projects = $wpdb->prefix . 'sgd_projects';
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table_projects` WHERE id = %d", (int) $project_id ) );
    return $row ? sgd_hydrate_project( $row, $include_tasks ) : null;
}

function sgd_get_project_by_team_id( $team_id, $include_tasks = false ) {
    global $wpdb;
    $team_id = (int) $team_id;
    if ( $team_id <= 0 ) {
        return null;
    }
    $table_projects = $wpdb->prefix . 'sgd_projects';
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table_projects` WHERE team_id = %d LIMIT 1", $team_id ) );
    return $row ? sgd_hydrate_project( $row, $include_tasks ) : null;
}

/**
 * Queue the 16-Bit Chrono Trigger Project Boss Raid Slash Animation for a user.
 * Shows ALL task members surrounding the Project Boss Avatar, the finisher dashing & slashing,
 * and the Boss HP reducing accordingly (plus building stage upgrade if triggered).
 */
function sgd_queue_boss_raid_animation( $recipient_user_id, $project_before, $project_after, $task, $finisher_user_id ) {
    $recipient_user_id = (int) $recipient_user_id;
    $finisher_user_id  = (int) ( $finisher_user_id ?: $recipient_user_id );
    if ( ! $recipient_user_id || ! $project_after || ! $task ) {
        return;
    }

    $assigned_ids = array_values( array_unique( array_filter( array_map( 'intval', explode( ',', (string) ( $task->assigned_members ?? '' ) ) ) ) ) );
    if ( ! in_array( $finisher_user_id, $assigned_ids, true ) ) {
        array_unshift( $assigned_ids, $finisher_user_id );
    }

    $party = [];
    foreach ( $assigned_ids as $uid ) {
        $u = get_user_by( 'id', $uid );
        if ( ! $u ) {
            continue;
        }
        $rpg_class = function_exists( 'sgd_get_user_rpg_class' ) ? sgd_get_user_rpg_class( $uid ) : 'warrior';
        $xp_info   = function_exists( 'sgd_get_user_xp_data' ) ? sgd_get_user_xp_data( $uid ) : [ 'level' => 1 ];
        $party[] = [
            'user_id'     => $uid,
            'name'        => $u->display_name,
            'rpg_class'   => $rpg_class,
            'avatar'      => function_exists( 'sgd_get_user_avatar' ) ? sgd_get_user_avatar( $uid ) : '⚔️',
            'level'       => (int) ( $xp_info['level'] ?? 1 ),
            'job_class'   => function_exists( 'sgd_get_user_job_class' ) ? sgd_get_user_job_class( $uid ) : 'Teknisi',
            'is_finisher' => ( $uid === $finisher_user_id ),
        ];
    }

    $finisher_user  = get_user_by( 'id', $finisher_user_id );
    $finisher_class = function_exists( 'sgd_get_user_rpg_class' ) ? sgd_get_user_rpg_class( $finisher_user_id ) : 'warrior';
    $finisher_tech  = function_exists( 'sgd_get_class_slash_tech' )
        ? sgd_get_class_slash_tech( $finisher_class )
        : [ 'tech' => 'CYCLONE SLASH', 'primary' => '#ffffff', 'trail' => '#38bdf8', 'edge' => '#2563eb' ];
    $finisher_xp    = function_exists( 'sgd_get_user_xp_data' ) ? sgd_get_user_xp_data( $finisher_user_id ) : [ 'level' => 1 ];

    $quest_rank = function_exists( 'sgd_normalize_quest_rank' ) ? sgd_normalize_quest_rank( $task->quest_level ?? 'F' ) : 'F';
    $damage     = sgd_get_task_boss_hp( $quest_rank );

    $max_hp    = max( $damage, (int) ( $project_after->max_hp ?? $damage ) );
    $hp_after  = max( 0, (int) ( $project_after->current_hp ?? 0 ) );
    $hp_before = $project_before ? max( $hp_after, (int) ( $project_before->current_hp ?? ( $hp_after + $damage ) ) ) : min( $max_hp, $hp_after + $damage );
    // Ensure a visible HP drop even on preview/replay
    if ( $hp_before <= $hp_after ) {
        $hp_before = min( $max_hp, $hp_after + $damage );
    }

    $stage_before = $project_before ? (int) ( $project_before->building_stage ?? 0 ) : max( 0, (int) ( $project_after->building_stage ?? 0 ) );
    $stage_after  = (int) ( $project_after->building_stage ?? 0 );

    $payload = [
        'project_id'       => (int) $project_after->id,
        'project_name'     => (string) $project_after->name,
        'project_address'  => (string) $project_after->address,
        'boss_style'       => (string) ( $project_after->boss_style ?? 'iron_golem' ),
        'boss_name'        => (string) ( $project_after->boss_meta['name'] ?? 'Boss Proyek' ),
        'stage_before'     => $stage_before,
        'stage_after'      => $stage_after,
        'stage_after_lbl'  => (string) ( $project_after->building_meta['label'] ?? '' ),
        'hp_before'        => $hp_before,
        'hp_after'         => $hp_after,
        'max_hp'           => $max_hp,
        'damage'           => $damage,
        'boss_defeated'    => ( $hp_after <= 0 && $max_hp > 0 ),
        'task_id'          => (int) $task->id,
        'task_title'       => (string) $task->title,
        'quest_rank'       => $quest_rank,
        'reward_xp'        => (int) ( $task->reward_xp ?? 200 ),
        'reward_gold'      => (int) ( $task->reward_gold ?? 50 ),
        'finisher'         => [
            'user_id'   => $finisher_user_id,
            'name'      => $finisher_user ? $finisher_user->display_name : 'Teknisi',
            'rpg_class' => $finisher_class,
            'avatar'    => function_exists( 'sgd_get_user_avatar' ) ? sgd_get_user_avatar( $finisher_user_id ) : '⚔️',
            'level'     => (int) ( $finisher_xp['level'] ?? 1 ),
            'tech'      => $finisher_tech['tech'],
            'primary'   => $finisher_tech['primary'],
            'trail'     => $finisher_tech['trail'],
            'edge'      => $finisher_tech['edge'],
        ],
        'party_members'    => $party,
        'queued_at'        => time(),
    ];

    // Prevent double overlay with generic single-icon quest slash
    delete_user_meta( $recipient_user_id, 'sgd_pending_slash_battle' );
    update_user_meta( $recipient_user_id, 'sgd_pending_boss_raid', $payload );
}

function sgd_pop_boss_raid_animation( $user_id ) {
    if ( ! $user_id ) {
        return null;
    }
    $data = get_user_meta( $user_id, 'sgd_pending_boss_raid', true );
    if ( empty( $data ) || ! is_array( $data ) ) {
        return null;
    }
    delete_user_meta( $user_id, 'sgd_pending_boss_raid' );
    if ( ! empty( $data['queued_at'] ) && ( time() - (int) $data['queued_at'] ) > 600 ) {
        return null;
    }
    return $data;
}

/**
 * Trigger the Project Boss Raid animation if the given task belongs to a Project
 * and transitioned from an active state into Submitted or Selesai.
 */
function sgd_maybe_trigger_project_boss_raid( $task_before, $finisher_user_id, $project_before = null ) {
    if ( ! $task_before || empty( $task_before->team_id ) ) {
        return false;
    }
    $prev_col = (string) ( $task_before->column_name ?? '' );
    // Do not double-slash if the task had already dealt its boss damage (was already Submitted or Selesai)
    if ( in_array( $prev_col, [ 'Submitted', 'Selesai' ], true ) ) {
        return false;
    }
    $project_after = sgd_get_project_by_team_id( (int) $task_before->team_id, false );
    if ( ! $project_after ) {
        return false;
    }
    $actor = (int) ( $finisher_user_id ?: get_current_user_id() );
    if ( $actor ) {
        sgd_queue_boss_raid_animation( $actor, $project_before, $project_after, $task_before, $actor );
    }
    return true;
}
