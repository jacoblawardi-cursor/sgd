<?php
if ( ! defined( 'ABSPATH' ) ) exit;

require_once __DIR__ . '/header.php';

$default_page = is_user_logged_in() ? 'task' : 'home';
$page = sanitize_text_field( $_GET['sgd_page'] ?? $default_page );

switch ( $page ) {
    case 'character':
        require_once __DIR__ . '/character.php';
        break;
    case 'daily':
        require_once __DIR__ . '/daily-tasks.php';
        break;
    case 'laporan-harian':
        require_once __DIR__ . '/laporan-harian.php';
        break;
    case 'urgent':
        require_once __DIR__ . '/urgent-tasks.php';
        break;
    case 'achievements':
        require_once __DIR__ . '/achievements.php';
        break;
    case 'leaderboard':
        require_once __DIR__ . '/leaderboard.php';
        break;
    case 'wheel':
        require_once __DIR__ . '/wheel.php';
        break;
    case 'bounties':
        require_once __DIR__ . '/bounties.php';
        break;
    case 'shop':
        require_once __DIR__ . '/cash-shop.php';
        break;
    case 'admin':
        require_once __DIR__ . '/admin.php';
        break;
    case 'quests':
        require_once __DIR__ . '/quests.php';
        break;
    case 'todo-list':
    case 'todo':
        require_once __DIR__ . '/todo-list.php';
        break;
    case 'task':
    case 'my-tasks':
        require_once __DIR__ . '/my-tasks.php';
        break;
    case 'guild':
    case 'guilds':
        require_once __DIR__ . '/guilds.php';
        break;
    case 'project-manager':
    case 'projects':
        require_once __DIR__ . '/project-manager.php';
        break;
    case 'bantuan-kendala':
    case 'tim':
        require_once __DIR__ . '/supervisor-hub.php';
        break;
    case 'verifikasi':
    case 'antrean-verifikasi':
        require_once __DIR__ . '/antrean-verifikasi.php';
        break;
    case 'work-setup':
    case 'portofolio':
    case 'pmo':
    case 'finance':
    case 'management':
        require_once __DIR__ . '/operations-hub.php';
        break;
    case 'login':
        require_once __DIR__ . '/login.php';
        break;
    case 'home':
    case 'hari-ini':
    default:
        require_once __DIR__ . '/home.php';
        break;
}

require_once __DIR__ . '/footer.php';
